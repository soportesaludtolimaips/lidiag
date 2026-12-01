<?php

namespace App\Exports;

use App\Exports\Sheets\ProduccionDetalladaEcografiasDetalleSheet;
use App\Exports\Sheets\ProduccionDetalladaEcografiasEstadisticasSheet;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Exportador institucional de Excel para el reporte de Producción Detallada de Ecografías.
 *
 * Flujo del proceso:
 * 1. Recibe los filtros de fechas, sede, usuario asignador y médico ecografista.
 * 2. Consulta los registros de ecografías admitidas y realizadas incluyendo ubicación y cama hospitalaria.
 * 3. Genera un libro Excel con 2 hojas: Estadísticas Ejecutivas y Detalle de Ecografías.
 * 4. Aplica gráficos nativos y estilos corporativos Salud Tolima.
 *
 * @author Jhon Javer Lozano Arce
 *
 * @date 2026-10-13
 */
class ProduccionDetalladaEcografiasExport implements WithMultipleSheets
{
    protected mixed $fechaInicio;

    protected mixed $fechaFin;

    protected mixed $sedeId;

    protected mixed $quienAsignoId;

    protected mixed $medicoId;

    /**
     * Cache de registros de ecografías.
     */
    protected ?Collection $cachedData = null;

    /**
     * Recibe los filtros del reporte de producción de ecografías.
     *
     * @param  mixed  $fechaInicio
     * @param  mixed  $fechaFin
     * @param  mixed  $sedeId
     * @param  mixed  $quienAsignoId
     * @param  mixed  $medicoId
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    public function __construct($fechaInicio, $fechaFin, $sedeId, $quienAsignoId, $medicoId)
    {
        $this->fechaInicio = $fechaInicio;
        $this->fechaFin = $fechaFin;
        $this->sedeId = $sedeId;
        $this->quienAsignoId = $quienAsignoId;
        $this->medicoId = $medicoId;
    }

    /**
     * Retorna las hojas del reporte.
     *
     * @return array<int, mixed>
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-04
     */
    public function sheets(): array
    {
        $data = $this->getData();

        return [
            new ProduccionDetalladaEcografiasEstadisticasSheet(
                $data,
                $this->fechaInicio ? (string) $this->fechaInicio : null,
                $this->fechaFin ? (string) $this->fechaFin : null
            ),
            new ProduccionDetalladaEcografiasDetalleSheet($data),
        ];
    }

    /**
     * Consulta y devuelve las ecografías del reporte según los filtros aplicados.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    public function getData(): Collection
    {
        if ($this->cachedData !== null) {
            return $this->cachedData;
        }

        try {
            $hasEpValProduc = Schema::hasColumn("ecografias_productos", "val_produc");

            $rawRows = DB::table("ecografias_productos as ep")
                ->join("ecografias as e", "ep.ecografia_id", "=", "e.id")
                ->join("pacientes as p", "e.paciente_id", "=", "p.id")
                ->join("users as u_reg", "e.usua_regis_id", "=", "u_reg.id")
                ->leftJoin("users as u_med", "e.medico_id", "=", "u_med.id")
                ->leftJoin("config_admin_salud as cas", "e.admin_salud_id", "=", "cas.id")
                ->join("config_productos as cp", "ep.producto_id", "=", "cp.id")
                ->whereNull("e.deleted_at")
                ->whereNull("ep.deleted_at")
                ->when($this->fechaInicio, fn ($q) => $q->whereBetween(DB::raw("DATE(ep.fechor_lectura)"), [$this->fechaInicio, $this->fechaFin]))
                ->when($this->quienAsignoId, fn ($q) => $q->where("e.usua_regis_id", $this->quienAsignoId))
                ->when($this->medicoId, fn ($q) => $q->where("e.medico_id", $this->medicoId))
                ->select(
                    "ep.id",
                    "e.sede_id",
                    "e.tipo_recaudo_id",
                    "ep.producto_id",
                    $hasEpValProduc ? "ep.val_produc" : DB::raw("0 as val_produc"),
                    "e.fec_cita_sahi",
                    "e.fec_regis_cita_sahi",
                    "ep.fechor_lectura",
                    "e.atencion_id",
                    "u_reg.name as quien_registro",
                    "u_med.name as medico",
                    "p.num_docu as documento_paciente",
                    "p.nombres as paciente_nombres",
                    "p.seg_nom as paciente_seg_nom",
                    "p.pri_ape as paciente_pri_ape",
                    "p.seg_ape as paciente_seg_ape",
                    "p.sexo as paciente_sexo",
                    "p.fec_naci as paciente_fec_naci",
                    "cp.cod_cups",
                    "cp.nom_produc",
                    "cas.nom_admin_salud as eps",
                    "e.contrato",
                    "e.plan",
                    "e.quien_ordena",
                    "e.ubicacion",
                    "e.cama",
                    "ep.lectura",
                    "ep.opinion"
                )
                ->orderByDesc("ep.fechor_lectura")
                ->get();

            $sedeIds = $rawRows->pluck("sede_id")->filter()->unique()->values()->all();
            $tarifas = $this->obtenerMapaTarifasEcografias($sedeIds);

            $atencionIds = $rawRows->pluck("atencion_id")
                ->map(static fn ($id): string => trim((string) $id))
                ->filter(static fn (string $id): bool => $id !== "" && ctype_digit($id))
                ->unique()
                ->map(static fn (string $id): int => (int) $id)
                ->values()
                ->all();
            $facturasSahi = $this->obtenerMapaFacturasSahi($atencionIds);
            $citasSahi = $this->obtenerMapaCitasSahi($atencionIds);

            $ecografias = $rawRows->map(function ($row) use ($tarifas, $facturasSahi, $citasSahi) {
                $row->nombre_paciente = $this->formatearNombrePaciente(
                    $row->paciente_nombres ?? null,
                    $row->paciente_seg_nom ?? null,
                    $row->paciente_pri_ape ?? null,
                    $row->paciente_seg_ape ?? null
                );
                $row->sexo_paciente = $this->formatearSexoPaciente($row->paciente_sexo ?? null);
                $row->edad_paciente = $this->calcularEdadPaciente(
                    $row->paciente_fec_naci ?? null,
                    $row->fechor_lectura ?? null
                );

                $sedeId = (int) ($row->sede_id ?? 0);
                $productoId = (int) ($row->producto_id ?? 0);
                $codCups = trim((string) ($row->cod_cups ?? ""));
                $atencionStr = trim((string) ($row->atencion_id ?? ""));

                if ($atencionStr !== "" && ctype_digit($atencionStr)) {
                    $keyCupsFact = $codCups !== "" ? "{$atencionStr}|{$codCups}" : "";
                    $row->num_factura_sahi = ($keyCupsFact !== "" ? ($facturasSahi["por_cups"][$keyCupsFact] ?? null) : null)
                        ?? ($keyCupsFact !== "" ? ($facturasSahi["ordenes_por_cups"][$keyCupsFact] ?? null) : null)
                        ?? ($facturasSahi["por_atencion"][$atencionStr] ?? null)
                        ?? ($facturasSahi["ordenes_por_atencion"][$atencionStr] ?? null);

                    $infoCita = $citasSahi[$atencionStr] ?? null;
                    if (empty($row->fec_cita_sahi) && ! empty($infoCita["fec_cita"])) {
                        $row->fec_cita_sahi = $infoCita["fec_cita"];
                    }
                    if (empty($row->fec_regis_cita_sahi) && ! empty($infoCita["fec_reg"])) {
                        $row->fec_regis_cita_sahi = $infoCita["fec_reg"];
                    }
                } else {
                    $row->num_factura_sahi = null;
                }

                $valDirecto = (float) ($row->val_produc ?? 0);
                $valSahi = ($atencionStr !== "" && ctype_digit($atencionStr) && $codCups !== "")
                    ? (float) ($facturasSahi["valores_por_cups"]["{$atencionStr}|{$codCups}"] ?? 0)
                    : 0.0;
                $valPorProd = (float) ($tarifas["por_producto"]["{$sedeId}|{$productoId}"] ?? 0);
                $valPorCups = $codCups !== "" ? (float) ($tarifas["por_cups"]["{$sedeId}|{$codCups}"] ?? 0) : 0.0;

                if ((int) ($row->tipo_recaudo_id ?? 0) === 3 && $valDirecto <= 0) {
                    $row->valor_producto = 0.0;
                } elseif ($valDirecto > 0) {
                    $row->valor_producto = $valDirecto;
                } elseif ($valSahi > 0) {
                    $row->valor_producto = $valSahi;
                } elseif ($valPorProd > 0) {
                    $row->valor_producto = $valPorProd;
                } elseif ($valPorCups > 0) {
                    $row->valor_producto = $valPorCups;
                } else {
                    $row->valor_producto = 0.0;
                }

                return $row;
            });
        } catch (\Throwable $e) {
            Log::error("ProduccionDetalladaEcografiasExport.getData failed", [
                "error" => $e->getMessage(),
            ]);
            $ecografias = collect();
        }

        $this->cachedData = $ecografias;

        return $this->cachedData;
    }

    /**
     * Compatibilidad con colecciones directas.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    public function collection(): Collection
    {
        return $this->getData();
    }

    /**
     * Formatea el nombre completo del paciente tolerando registros separados (nombres, seg_nom, pri_ape, seg_ape)
     * y registros legados/DICOM que ya incluyen apellidos y separadores '^' dentro de `nombres`.
     *
     * Flujo del proceso:
     * 1. Normaliza cada segmento reemplazando '^' por espacio y colapsando espacios múltiples.
     * 2. Detecta si `nombres` ya es compuesto e incluye el primer apellido para evitar duplicaciones.
     * 3. Si `nombres` coincide exactamente con los apellidos y existe segundo nombre, lo concatena al final.
     * 4. Para el formato estándar separado, concatena las partes no vacías en orden natural.
     *
     * @param  string|null  $nombres  Primer nombre o cadena completa heredada.
     * @param  string|null  $segNom  Segundo nombre.
     * @param  string|null  $priApe  Primer apellido.
     * @param  string|null  $segApe  Segundo apellido.
     *
     * @returns string Nombre completo normalizado o "N/A" si todos los campos están vacíos.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-30
     */
    protected function formatearNombrePaciente(?string $nombres, ?string $segNom, ?string $priApe, ?string $segApe): string
    {
        $limpiar = static function (?string $valor): string {
            $texto = str_replace("^", " ", (string) $valor);

            return trim((string) preg_replace('/\s+/', " ", $texto));
        };

        $nom = $limpiar($nombres);
        $seg = $limpiar($segNom);
        $ap1 = $limpiar($priApe);
        $ap2 = $limpiar($segApe);

        if ($nom !== "" && $ap1 !== "" && str_contains($nom, " ") && preg_match("/(?:^|\s)".preg_quote($ap1, "/")."(?:\s|$)/iu", $nom)) {
            $soloApellidos = trim(implode(" ", array_filter([$ap1, $ap2])));
            if ($soloApellidos !== "" && mb_strtolower($nom) === mb_strtolower($soloApellidos) && $seg !== "") {
                return trim("{$nom} {$seg}");
            }

            return $nom;
        }

        $partes = array_values(array_filter([$nom, $seg, $ap1, $ap2], static fn (string $p): bool => $p !== ""));

        return ! empty($partes) ? implode(" ", $partes) : "N/A";
    }

    /**
     * Carga en lote las tarifas contratadas vigentes (`contratos_productos.valor_contrato`)
     * para evitar multiplicación de filas en JOIN y resolver tarifas tanto por `producto_id`
     * como por `cod_cups` dentro de cada sede.
     *
     * @param  array<int, int>  $sedeIds  IDs de sedes presentes en la consulta.
     *
     * @returns array{por_producto: array<string, float>, por_cups: array<string, float>}
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-30
     */
    protected function obtenerMapaTarifasEcografias(array $sedeIds): array
    {
        $porProducto = [];
        $porCups = [];

        if (empty($sedeIds)) {
            return ["por_producto" => $porProducto, "por_cups" => $porCups];
        }

        $tarifas = DB::table("contratos as c")
            ->join("contratos_productos as cp", function ($join) {
                $join->on("c.id", "=", "cp.contrato_id")
                    ->where("cp.estado", "=", 1);
            })
            ->join("config_productos as p", "p.id", "=", "cp.producto_id")
            ->where("c.estado", "=", 1)
            ->whereIn("c.sede_id", $sedeIds)
            ->where("cp.valor_contrato", ">", 0)
            ->select("c.sede_id", "cp.producto_id", "p.cod_cups", "cp.valor_contrato")
            ->orderByDesc("c.id")
            ->get();

        foreach ($tarifas as $t) {
            $sedeId = (int) $t->sede_id;
            $productoId = (int) $t->producto_id;
            $cups = trim((string) ($t->cod_cups ?? ""));
            $valor = (float) $t->valor_contrato;

            $keyProd = "{$sedeId}|{$productoId}";
            if (! isset($porProducto[$keyProd])) {
                $porProducto[$keyProd] = $valor;
            }

            if ($cups !== "") {
                $keyCups = "{$sedeId}|{$cups}";
                if (! isset($porCups[$keyCups]) || $valor > $porCups[$keyCups]) {
                    $porCups[$keyCups] = $valor;
                }
            }
        }

        return ["por_producto" => $porProducto, "por_cups" => $porCups];
    }

    /**
     * Normaliza el sexo del paciente combinando códigos SAHI ('1'/'2') y letras ('M'/'F').
     *
     * @param  string|null  $sexo  Valor almacenado en pacientes.sexo.
     *
     * @returns string Etiqueta legible ('Masculino', 'Femenino', valor normalizado o 'N/A').
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-30
     */
    protected function formatearSexoPaciente(?string $sexo): string
    {
        $raw = mb_strtoupper(trim((string) $sexo));

        return match ($raw) {
            "" => "N/A",
            "1", "M", "MASCULINO" => "Masculino",
            "2", "F", "FEMENINO" => "Femenino",
            default => $raw,
        };
    }

    /**
     * Calcula la edad del paciente en años cumplidos respecto a la fecha del estudio o fecha actual.
     *
     * @param  string|null  $fecNaci  Fecha de nacimiento (pacientes.fec_naci).
     * @param  string|null  $fechaReferencia  Fecha de lectura/atención como referencia.
     *
     * @returns int|string Edad en años enteros o 'N/A' si la fecha es inválida/futura.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-30
     */
    protected function calcularEdadPaciente(?string $fecNaci, ?string $fechaReferencia = null): int|string
    {
        $rawNac = trim((string) $fecNaci);
        if ($rawNac === "") {
            return "N/A";
        }

        try {
            $nac = Carbon::parse($rawNac);
            $ref = ! empty($fechaReferencia) ? Carbon::parse($fechaReferencia) : Carbon::now();

            if ($nac->greaterThan($ref)) {
                return "N/A";
            }

            return (int) $nac->diffInYears($ref);
        } catch (\Throwable) {
            return "N/A";
        }
    }

    /**
     * Consulta en lote los números de factura habilitados (`facFactura.NumFactura`), números de orden/movimiento
     * (`facMovimiento.NumMovimiento`) y valores reales en SAHI (`facFacturaDet.ValTotal` / `facMovimientoDet.ValVenta`)
     * para las atenciones numéricas de ecografía, priorizando cruce por CUPS y con respaldo por atención.
     * Si el enlace SQL Server no está disponible, registra advertencia y devuelve mapas vacíos sin fallar.
     *
     * @param  array<int, int>  $atencionIds  IDs numéricos de atención (admAtencion.IdAtencion).
     *
     * @returns array{
     *     por_cups: array<string, string>,
     *     por_atencion: array<string, string>,
     *     ordenes_por_cups: array<string, string>,
     *     ordenes_por_atencion: array<string, string>,
     *     valores_por_cups: array<string, float>
     * }
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-30
     */
    protected function obtenerMapaFacturasSahi(array $atencionIds): array
    {
        $porCups = [];
        $porAtencion = [];
        $ordenesPorCups = [];
        $ordenesPorAtencion = [];
        $valoresPorCups = [];

        if (empty($atencionIds)) {
            return [
                "por_cups" => $porCups,
                "por_atencion" => $porAtencion,
                "ordenes_por_cups" => $ordenesPorCups,
                "ordenes_por_atencion" => $ordenesPorAtencion,
                "valores_por_cups" => $valoresPorCups,
            ];
        }

        try {
            foreach (array_chunk($atencionIds, 500) as $chunk) {
                $facturasAtencion = DB::connection("sqlsrv")
                    ->table("facFactura")
                    ->whereIn("IdDestino", $chunk)
                    ->where("IndHabilitado", 1)
                    ->whereNotNull("NumFactura")
                    ->select("IdDestino", "NumFactura")
                    ->orderByDesc("IdFactura")
                    ->get();

                foreach ($facturasAtencion as $f) {
                    $atencionKey = trim((string) $f->IdDestino);
                    $numFactura = trim((string) ($f->NumFactura ?? ""));
                    if ($atencionKey !== "" && $numFactura !== "" && ! isset($porAtencion[$atencionKey])) {
                        $porAtencion[$atencionKey] = $numFactura;
                    }
                }

                $facturasDetalle = DB::connection("sqlsrv")
                    ->table("facFactura as f")
                    ->join("facFacturaDet as fd", "fd.IdFactura", "=", "f.IdFactura")
                    ->join("proProducto as p", "p.IdProducto", "=", "fd.IdProducto")
                    ->whereIn("f.IdDestino", $chunk)
                    ->where("f.IndHabilitado", 1)
                    ->where("fd.Cantidad", ">", 0)
                    ->whereNotNull("f.NumFactura")
                    ->where(function ($q) {
                        $q->where("p.CodLegal", "like", "88%")
                            ->orWhere("p.CodProducto", "like", "88%");
                    })
                    ->select("f.IdDestino", "f.NumFactura", "p.CodLegal", "p.CodProducto", "fd.ValTotal")
                    ->orderByDesc("f.IdFactura")
                    ->get();

                foreach ($facturasDetalle as $d) {
                    $atencionKey = trim((string) $d->IdDestino);
                    $numFactura = trim((string) ($d->NumFactura ?? ""));
                    $valTotal = (float) ($d->ValTotal ?? 0);
                    if ($atencionKey === "") {
                        continue;
                    }

                    foreach ([$d->CodLegal ?? "", $d->CodProducto ?? ""] as $codigoRaw) {
                        $cod = trim((string) $codigoRaw);
                        if ($cod === "") {
                            continue;
                        }
                        $keyCups = "{$atencionKey}|{$cod}";
                        if ($numFactura !== "" && ! isset($porCups[$keyCups])) {
                            $porCups[$keyCups] = $numFactura;
                        }
                        if ($valTotal > 0 && ! isset($valoresPorCups[$keyCups])) {
                            $valoresPorCups[$keyCups] = $valTotal;
                        }
                    }
                }

                // Respaldo de números de orden (NumMovimiento) y valores reales desde facMovimientoDet
                $movimientosDetalle = DB::connection("sqlsrv")
                    ->table("facMovimiento as m")
                    ->join("facMovimientoDet as md", "md.IdMovimiento", "=", "m.IdMovimiento")
                    ->join("proProducto as p", "p.IdProducto", "=", "md.IdProducto")
                    ->whereIn("m.IdDestino", $chunk)
                    ->where("m.IndHabilitado", 1)
                    ->where("md.Cantidad", ">", 0)
                    ->where(function ($q) {
                        $q->where("p.CodLegal", "like", "88%")
                            ->orWhere("p.CodProducto", "like", "88%");
                    })
                    ->select("m.IdDestino", "m.NumMovimiento", "p.CodLegal", "p.CodProducto", "md.ValVenta")
                    ->orderByDesc("m.IdMovimiento")
                    ->get();

                foreach ($movimientosDetalle as $mv) {
                    $atencionKey = trim((string) $mv->IdDestino);
                    $numMov = trim((string) ($mv->NumMovimiento ?? ""));
                    $valVenta = (float) ($mv->ValVenta ?? 0);
                    if ($atencionKey === "") {
                        continue;
                    }

                    if ($numMov !== "" && ! isset($ordenesPorAtencion[$atencionKey])) {
                        $ordenesPorAtencion[$atencionKey] = "Orden #{$numMov}";
                    }

                    foreach ([$mv->CodLegal ?? "", $mv->CodProducto ?? ""] as $codigoRaw) {
                        $cod = trim((string) $codigoRaw);
                        if ($cod === "") {
                            continue;
                        }
                        $keyCups = "{$atencionKey}|{$cod}";
                        if ($numMov !== "" && ! isset($ordenesPorCups[$keyCups])) {
                            $ordenesPorCups[$keyCups] = "Orden #{$numMov}";
                        }
                        if ($valVenta > 0 && ! isset($valoresPorCups[$keyCups])) {
                            $valoresPorCups[$keyCups] = $valVenta;
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning("ProduccionDetalladaEcografiasExport.obtenerMapaFacturasSahi unavailable", [
                "error" => $e->getMessage(),
            ]);
        }

        return [
            "por_cups" => $porCups,
            "por_atencion" => $porAtencion,
            "ordenes_por_cups" => $ordenesPorCups,
            "ordenes_por_atencion" => $ordenesPorAtencion,
            "valores_por_cups" => $valoresPorCups,
        ];
    }

    /**
     * Consulta y mapea en lote la Fecha Cita y Fecha Registro asociadas a cada atención desde SAHI (SQL Server).
     *
     * Flujo del proceso:
     * 1. Consulta la tabla de citas (`citCita`) filtrando por `Idatencion` para obtener `FecCita` y `Feccita_reg` (fecha de registro de la cita).
     * 2. Como fallback asistencial para atenciones sin cita agendada en `citCita`, consulta `admAtencion` para rescatar `FecIngreso`.
     * 3. Para la fecha en que se registró la atención en SAHI (`fec_reg`), si no proviene de `citCita`, consulta el primer movimiento contable/admisión en `facMovimiento.FecRegistro`. Si aún no registra movimiento, utiliza como fallback la fecha de ingreso (`FecIngreso`).
     * 4. Retorna un mapa indexado por `atencion_id` con formato consistente de fechas.
     *
     * @param  array<int, int>  $atencionIds  Lista de identificadores de atención numéricos.
     * @return array<string, array{fec_cita: ?string, fec_reg: ?string}> Mapa indexado por `atencion_id`.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-30
     */
    protected function obtenerMapaCitasSahi(array $atencionIds): array
    {
        $mapaCitas = [];

        if (empty($atencionIds)) {
            return $mapaCitas;
        }

        try {
            foreach (array_chunk($atencionIds, 500) as $chunk) {
                // 1. Priorizar tabla citCita (cita agendada con fecha de asignación y fecha en que se registró en SAHI)
                $citas = DB::connection("sqlsrv")
                    ->table("citCita")
                    ->whereIn("Idatencion", $chunk)
                    ->select("Idatencion", "FecCita", "Feccita_reg")
                    ->orderByDesc("IdCita")
                    ->get();

                foreach ($citas as $c) {
                    $atencionKey = trim((string) $c->Idatencion);
                    if ($atencionKey === "" || isset($mapaCitas[$atencionKey])) {
                        continue;
                    }

                    $fecCitaStr = ! empty($c->FecCita) ? Carbon::parse($c->FecCita)->format("Y-m-d H:i:s") : null;
                    $fecRegStr = ! empty($c->Feccita_reg) ? Carbon::parse($c->Feccita_reg)->format("Y-m-d H:i:s") : null;

                    $mapaCitas[$atencionKey] = [
                        "fec_cita" => $fecCitaStr,
                        "fec_reg" => $fecRegStr,
                    ];
                }

                // 2. Fallback con admAtencion (ingreso asistencial directo a urgencias/hospitalización)
                $faltantes = array_values(array_filter($chunk, static fn (int $id): bool => ! isset($mapaCitas[(string) $id])));
                if (! empty($faltantes)) {
                    $atenciones = DB::connection("sqlsrv")
                        ->table("admAtencion")
                        ->whereIn("IdAtencion", $faltantes)
                        ->select("IdAtencion", "FecIngreso")
                        ->get();

                    foreach ($atenciones as $a) {
                        $atencionKey = trim((string) $a->IdAtencion);
                        if ($atencionKey === "" || isset($mapaCitas[$atencionKey])) {
                            continue;
                        }

                        $fecIngresoStr = ! empty($a->FecIngreso) ? Carbon::parse($a->FecIngreso)->format("Y-m-d H:i:s") : null;

                        $mapaCitas[$atencionKey] = [
                            "fec_cita" => $fecIngresoStr,
                            "fec_reg" => null,
                        ];
                    }

                    // 3. Rescatar la fecha de registro en SAHI desde facMovimiento para atenciones sin citCita
                    $movimientos = DB::connection("sqlsrv")
                        ->table("facMovimiento")
                        ->whereIn("IdDestino", $faltantes)
                        ->whereNotNull("FecRegistro")
                        ->select("IdDestino", "FecRegistro")
                        ->orderBy("IdMovimiento")
                        ->get();

                    foreach ($movimientos as $m) {
                        $atencionKey = trim((string) $m->IdDestino);
                        if (isset($mapaCitas[$atencionKey]) && empty($mapaCitas[$atencionKey]["fec_reg"]) && ! empty($m->FecRegistro)) {
                            $mapaCitas[$atencionKey]["fec_reg"] = Carbon::parse($m->FecRegistro)->format("Y-m-d H:i:s");
                        }
                    }

                    // 4. Si aún no cuenta con fecha de registro específica, usar la fecha de ingreso asistencial
                    foreach ($faltantes as $faltanteId) {
                        $atencionKey = (string) $faltanteId;
                        if (isset($mapaCitas[$atencionKey]) && empty($mapaCitas[$atencionKey]["fec_reg"]) && ! empty($mapaCitas[$atencionKey]["fec_cita"])) {
                            $mapaCitas[$atencionKey]["fec_reg"] = $mapaCitas[$atencionKey]["fec_cita"];
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning("ProduccionDetalladaEcografiasExport.obtenerMapaCitasSahi unavailable", [
                "error" => $e->getMessage(),
            ]);
        }

        return $mapaCitas;
    }
}
