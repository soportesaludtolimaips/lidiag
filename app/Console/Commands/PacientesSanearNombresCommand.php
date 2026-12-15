<?php

namespace App\Console\Commands;

use App\Models\General\Paciente;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Comando Artisan para limpiar delimitadores DICOM (`^`), espacios múltiples
 * y duplicaciones de apellidos/segundo nombre en la tabla `pacientes`.
 *
 * Flujo del proceso:
 * 1. Recorre por lotes (`chunkById`) los registros candidatos de `pacientes` con `^`, espacios dobles o `pri_ape` diligenciado.
 * 2. Calcula los valores saneados para `pri_nom`, `seg_nom`, `pri_ape` y `seg_ape` (segmentando `APELLIDOS^NOMBRES` cuando `pri_ape` está vacío y el separador `^` es interior).
 * 3. En modo `--dry-run`, contabiliza y muestra ejemplos sin escribir en base de datos; en modo normal, actualiza por lote transaccional.
 *
 * @author Jhon Javer Lozano Arce
 *
 * @date 2026-12-15
 */
class PacientesSanearNombresCommand extends Command
{
    /**
     * Firma y opciones del comando de consola.
     *
     * @var string
     */
    protected $signature = "pacientes:sanear-nombres
        {--dry-run : Simula el saneamiento mostrando estadísticas y ejemplos sin modificar la base de datos}
        {--chunk=1000 : Tamaño del lote por iteración}";

    /**
     * Descripción del comando de consola.
     *
     * @var string
     */
    protected $description = "Sanea caracteres DICOM (^), espacios redundantes y nombres/apellidos duplicados en la tabla pacientes";

    /**
     * Partículas preposicionales compuestas habituales en apellidos hispanos.
     *
     * @var array<int, string>
     */
    private const PARTICULAS_APELLIDO = ["DE", "DEL", "LA", "LAS", "LOS", "SAN", "SANTA"];

    /**
     * Ejecuta el saneamiento por lotes sobre la tabla `pacientes`.
     *
     * Flujo del proceso:
     * 1. Filtra registros con `^`, espacios múltiples o `pri_ape` poblado con `pri_nom` compuesto.
     * 2. Evalúa cada fila mediante `calcularCamposSaneados()` y detecta diferencias reales.
     * 3. Imprime resumen estadístico, tabla de muestras y aplica actualizaciones si no es `--dry-run`.
     *
     * @return int Código de salida del comando.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-15
     */
    public function handle(): int
    {
        $dryRun = (bool) $this->option("dry-run");
        $chunkSize = max(100, (int) $this->option("chunk"));

        $this->info($dryRun
            ? "Iniciando simulación (--dry-run) de saneamiento en tabla pacientes..."
            : "Iniciando saneamiento de nombres en tabla pacientes...");

        $query = DB::table("pacientes")
            ->select(["id", "num_docu", "pri_nom", "seg_nom", "pri_ape", "seg_ape"])
            ->where(function ($q) {
                $q->where("pri_nom", "like", "%^%")
                    ->orWhere("seg_nom", "like", "%^%")
                    ->orWhere("pri_ape", "like", "%^%")
                    ->orWhere("seg_ape", "like", "%^%")
                    ->orWhere("pri_nom", "like", "%  %")
                    ->orWhere(function ($sub) {
                        $sub->whereNotNull("pri_ape")
                            ->where("pri_ape", "!=", "")
                            ->where("pri_nom", "like", "% %");
                    });
            });

        $totalCandidatos = (clone $query)->count();
        $this->line("Registros candidatos a evaluar: {$totalCandidatos}");

        if ($totalCandidatos === 0) {
            $this->info("No se encontraron registros pendientes de saneamiento.");

            return Command::SUCCESS;
        }

        $bar = $this->output->createProgressBar($totalCandidatos);
        $bar->start();

        $actualizados = 0;
        $limpiadosCaret = 0;
        $segmentadosDicom = 0;
        $deduplicados = 0;
        $muestras = [];

        $query->orderBy("id")->chunkById($chunkSize, function ($filas) use (
            $dryRun,
            $bar,
            &$actualizados,
            &$limpiadosCaret,
            &$segmentadosDicom,
            &$deduplicados,
            &$muestras
        ) {
            $cambiosLote = [];

            foreach ($filas as $fila) {
                $resultado = $this->calcularCamposSaneados($fila);
                $bar->advance();

                if ($resultado === null) {
                    continue;
                }

                $actualizados++;
                if ($resultado["tenia_caret"]) {
                    $limpiadosCaret++;
                }
                if ($resultado["segmentado_dicom"]) {
                    $segmentadosDicom++;
                }
                if ($resultado["deduplicado"]) {
                    $deduplicados++;
                }

                if (count($muestras) < 12) {
                    $muestras[] = [
                        (string) $fila->id,
                        (string) $fila->num_docu,
                        (string) $fila->pri_nom,
                        (string) ($resultado["campos"]["pri_nom"] ?? ""),
                        (string) ($resultado["campos"]["seg_nom"] ?? ""),
                        (string) ($resultado["campos"]["pri_ape"] ?? ""),
                        (string) ($resultado["campos"]["seg_ape"] ?? ""),
                    ];
                }

                $cambiosLote[(int) $fila->id] = $resultado["campos"];
            }

            if (! $dryRun && ! empty($cambiosLote)) {
                DB::transaction(function () use ($cambiosLote) {
                    foreach ($cambiosLote as $id => $campos) {
                        DB::table("pacientes")->where("id", $id)->update($campos);
                    }
                });
            }
        });

        $bar->finish();
        $this->newLine(2);

        if (! empty($muestras)) {
            $this->table(
                ["ID", "Documento", "pri_nom (Antes)", "pri_nom", "seg_nom", "pri_ape", "seg_ape"],
                $muestras
            );
        }

        $this->info("Resumen de saneamiento".($dryRun ? " (DRY-RUN, sin cambios en BD)" : "").":");
        $this->line("  • Registros modificados : {$actualizados}");
        $this->line("  • Con carácter '^'      : {$limpiadosCaret}");
        $this->line("  • Segmentados DICOM PN  : {$segmentadosDicom}");
        $this->line("  • Deduplicados apellidos: {$deduplicados}");

        return Command::SUCCESS;
    }

    /**
     * Calcula los campos demográficos saneados para una fila de `pacientes`.
     *
     * Flujo del proceso:
     * 1. Si el paciente no tiene `pri_ape` y `pri_nom` contiene un separador interior `APELLIDOS^NOMBRES`, segmenta apellidos y nombres.
     * 2. Limpia caracteres `^` y espacios redundantes en `seg_nom`, `pri_ape` y `seg_ape`.
     * 3. Aplica `Paciente::sanearPrimerNombre()` para eliminar apellidos o segundo nombre duplicados dentro de `pri_nom`.
     * 4. Retorna `null` si ningún campo cambia respecto al estado actual en base de datos.
     *
     * @param  object  $fila  Registro crudo de la tabla `pacientes`.
     * @return array<string, mixed>|null Cambios calculados y banderas de clasificación, o `null` si no requiere actualización.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-15
     */
    private function calcularCamposSaneados(object $fila): ?array
    {
        $rawPriNom = (string) ($fila->pri_nom ?? "");
        $rawSegNom = $fila->seg_nom !== null ? (string) $fila->seg_nom : null;
        $rawPriApe = $fila->pri_ape !== null ? (string) $fila->pri_ape : null;
        $rawSegApe = $fila->seg_ape !== null ? (string) $fila->seg_ape : null;

        $teniaCaret = str_contains($rawPriNom, "^")
            || str_contains((string) $rawSegNom, "^")
            || str_contains((string) $rawPriApe, "^")
            || str_contains((string) $rawSegApe, "^");

        $segNom = $rawSegNom !== null ? (Paciente::limpiarTextoNombre($rawSegNom) ?: null) : null;
        $priApe = $rawPriApe !== null ? (Paciente::limpiarTextoNombre($rawPriApe) ?: null) : null;
        $segApe = $rawSegApe !== null ? (Paciente::limpiarTextoNombre($rawSegApe) ?: null) : null;

        $segmentadoDicom = false;
        $deduplicado = false;

        // Caso DICOM clásico APELLIDOS^NOMBRES cuando pri_ape aún no estaba poblado
        if ($priApe === null && str_contains($rawPriNom, "^")) {
            $partesCaret = explode("^", $rawPriNom, 2);
            $bloqueApellidos = Paciente::limpiarTextoNombre($partesCaret[0] ?? "");
            $bloqueNombres = Paciente::limpiarTextoNombre($partesCaret[1] ?? "");

            if ($bloqueApellidos !== "" && $bloqueNombres !== "") {
                [$ap1Calc, $ap2Calc] = $this->dividirTokensCompuestos($bloqueApellidos);
                [$nom1Calc, $nom2Calc] = $this->dividirTokensCompuestos($bloqueNombres);

                if ($ap1Calc !== "" && $nom1Calc !== "") {
                    $priNom = $nom1Calc;
                    $segNom = $segNom ?? ($nom2Calc !== "" ? $nom2Calc : null);
                    $priApe = $ap1Calc;
                    $segApe = $segApe ?? ($ap2Calc !== "" ? $ap2Calc : null);
                    $segmentadoDicom = true;
                }
            }
        }

        if (! $segmentadoDicom) {
            $soloLimpio = Paciente::limpiarTextoNombre($rawPriNom);
            $priNom = Paciente::sanearPrimerNombre($rawPriNom, $segNom, $priApe, $segApe);
            if ($priNom !== $soloLimpio) {
                $deduplicado = true;
            }
            if ($priNom === "") {
                $priNom = $soloLimpio !== "" ? $soloLimpio : $rawPriNom;
            }
        }

        $sinCambios = $priNom === $rawPriNom
            && $segNom === $fila->seg_nom
            && $priApe === $fila->pri_ape
            && $segApe === $fila->seg_ape;

        if ($sinCambios) {
            return null;
        }

        return [
            "campos" => [
                "pri_nom" => $priNom,
                "seg_nom" => $segNom,
                "pri_ape" => $priApe,
                "seg_ape" => $segApe,
            ],
            "tenia_caret" => $teniaCaret,
            "segmentado_dicom" => $segmentadoDicom,
            "deduplicado" => $deduplicado,
        ];
    }

    /**
     * Divide un bloque de apellidos o nombres en dos segmentos respetando partículas preposicionales (`DE`, `DEL`, `DE LA`, etc.).
     *
     * Flujo del proceso:
     * 1. Separa el texto limpio por espacios.
     * 2. Agrupa partículas preposicionales con la palabra sustantiva siguiente (`DE CASTRO`, `DE LA CRUZ`).
     * 3. Retorna el primer grupo como primario y el resto unido como secundario.
     *
     * @param  string  $bloque  Cadena de nombres o apellidos limpia.
     * @return array{0: string, 1: string} Tupla `[primario, secundario]`.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-15
     */
    private function dividirTokensCompuestos(string $bloque): array
    {
        $palabras = array_values(array_filter(explode(" ", trim($bloque)), fn ($w) => $w !== ""));
        if (empty($palabras)) {
            return ["", ""];
        }
        if (count($palabras) === 1) {
            return [$palabras[0], ""];
        }

        $grupos = [];
        $prefijo = [];

        foreach ($palabras as $palabra) {
            $upper = mb_strtoupper($palabra, "UTF-8");
            if (in_array($upper, self::PARTICULAS_APELLIDO, true)) {
                $prefijo[] = $palabra;
            } else {
                $prefijo[] = $palabra;
                $grupos[] = implode(" ", $prefijo);
                $prefijo = [];
            }
        }

        if (! empty($prefijo)) {
            if (! empty($grupos)) {
                $grupos[count($grupos) - 1] .= " ".implode(" ", $prefijo);
            } else {
                $grupos[] = implode(" ", $prefijo);
            }
        }

        $primario = $grupos[0] ?? "";
        $secundario = count($grupos) > 1 ? implode(" ", array_slice($grupos, 1)) : "";

        return [$primario, $secundario];
    }
}
