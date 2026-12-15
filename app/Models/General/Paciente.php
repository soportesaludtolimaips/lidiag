<?php

namespace App\Models\General;

use App\Models\Admisiones\AdminAdmision;
use App\Models\Configuracion\ConfigTipoDocumento;
use App\Models\Ecografias\Ecografia;
use App\Models\Estudio\Estudio;
use App\Models\Worklist\WorklistOrden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Paciente extends Model
{
    use HasFactory;

    protected $table = 'pacientes';

    protected $fillable = ['tipo_documento_id', 'num_docu', 'pri_nom', 'seg_nom', 'pri_ape', 'seg_ape', 'direccion', 'sexo', 'fec_naci', 'tel', 'cel', 'email'];

    /**
     * Tipo de documento del paciente.
     *
     * @returns \Illuminate\Database\Eloquent\Relations\BelongsTo
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    public function tipoDocumento()
    {
        return $this->belongsTo(ConfigTipoDocumento::class, 'tipo_documento_id');
    }

    /**
     * Estudios del paciente.
     *
     * @returns \Illuminate\Database\Eloquent\Relations\HasMany
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    public function estudios()
    {
        return $this->hasMany(Estudio::class);
    }

    /**
     * Ecografías del paciente.
     *
     * @returns \Illuminate\Database\Eloquent\Relations\HasMany
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    public function ecografias()
    {
        return $this->hasMany(Ecografia::class);
    }

    /**
     * Órdenes de Worklist del paciente.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-21
     */
    public function worklistOrdenes()
    {
        return $this->hasMany(WorklistOrden::class, 'paciente_id');
    }

    /**
     * Registros de admisiones clínicas del paciente.
     *
     * @return HasMany
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-27
     */
    public function admisiones()
    {
        return $this->hasMany(AdminAdmision::class, 'paciente_id');
    }

    /**
     * Limpia delimitadores DICOM (`^`) y espacios redundantes en un fragmento de nombre.
     *
     * Flujo del proceso:
     * 1. Reemplaza secuencias de delimitadores `^` por espacios simples.
     * 2. Colapsa múltiples espacios consecutivos y recorta extremos.
     *
     * @param  string|null  $valor  Cadena original del nombre o apellido.
     * @return string Cadena limpia sin caracteres `^`.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-15
     */
    public static function limpiarTextoNombre(?string $valor): string
    {
        if ($valor === null) {
            return '';
        }

        $limpio = str_replace('^', ' ', $valor);

        return trim((string) preg_replace('/\s+/', ' ', $limpio));
    }

    /**
     * Normaliza una cadena a mayúsculas ASCII sin tildes para comparación tolerante a diacríticos.
     *
     * Flujo del proceso:
     * 1. Limpia caracteres `^` y espacios redundantes.
     * 2. Convierte vocales acentuadas y `ñ` a su equivalente base en mayúsculas.
     *
     * @param  string|null  $valor  Texto a normalizar.
     * @return string Texto en mayúsculas sin tildes.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-15
     */
    public static function normalizarComparacion(?string $valor): string
    {
        $limpio = mb_strtoupper(self::limpiarTextoNombre($valor), 'UTF-8');

        return strtr($limpio, [
            'Á' => 'A',
            'À' => 'A',
            'Ä' => 'A',
            'Â' => 'A',
            'É' => 'E',
            'È' => 'E',
            'Ë' => 'E',
            'Ê' => 'E',
            'Í' => 'I',
            'Ì' => 'I',
            'Ï' => 'I',
            'Î' => 'I',
            'Ó' => 'O',
            'Ò' => 'O',
            'Ö' => 'O',
            'Ô' => 'O',
            'Ú' => 'U',
            'Ù' => 'U',
            'Ü' => 'U',
            'Û' => 'U',
            'Ñ' => 'N',
        ]);
    }

    /**
     * Verifica si una palabra o frase completa ya está contenida como token dentro de un nombre base.
     *
     * Flujo del proceso:
     * 1. Normaliza ambos textos sin tildes ni `^`.
     * 2. Comprueba coincidencia por límites de palabra para evitar falsos positivos parciales.
     *
     * @param  string  $baseNorm  Texto base ya normalizado.
     * @param  string|null  $fragmento  Apellido o segundo nombre a buscar.
     * @return bool `true` si el fragmento ya aparece completo en el texto base.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-15
     */
    public static function contieneTokenNombre(string $baseNorm, ?string $fragmento): bool
    {
        $fragNorm = self::normalizarComparacion($fragmento);
        if ($baseNorm === '' || $fragNorm === '') {
            return false;
        }

        return (bool) preg_match('/(?:^|\s)'.preg_quote($fragNorm, '/').'(?:\s|$)/u', $baseNorm);
    }

    /**
     * Formatea el nombre completo de un paciente sin caracteres `^` ni duplicación de apellidos/segundo nombre.
     *
     * Flujo del proceso:
     * 1. Limpia `pri_nom`, `seg_nom`, `pri_ape` y `seg_ape` eliminando cualquier `^` heredado del PACS.
     * 2. Si `pri_nom` ya contiene el `pri_ape` (registro histórico proveniente de DICOM `APELLIDOS^NOMBRES`), retorna `pri_nom` limpio.
     * 3. Si `pri_nom` ya incluye `seg_nom`, omite repetir `seg_nom`.
     * 4. Retorna el nombre concatenado en el orden solicitado (`nombres_primero` o `apellidos_primero`).
     *
     * @param  string|null  $priNom  Primer nombre (o nombre completo heredado de PACS).
     * @param  string|null  $segNom  Segundo nombre.
     * @param  string|null  $priApe  Primer apellido.
     * @param  string|null  $segApe  Segundo apellido.
     * @param  bool  $apellidosPrimero  Si es `true`, ordena `pri_ape seg_ape pri_nom seg_nom`.
     * @param  string  $fallback  Valor por defecto si todos los campos están vacíos.
     * @return string Nombre completo limpio y sin duplicados.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-15
     */
    public static function formatearNombreCompleto(
        ?string $priNom,
        ?string $segNom = null,
        ?string $priApe = null,
        ?string $segApe = null,
        bool $apellidosPrimero = false,
        string $fallback = ''
    ): string {
        $n1 = self::limpiarTextoNombre($priNom);
        $n2 = self::limpiarTextoNombre($segNom);
        $a1 = self::limpiarTextoNombre($priApe);
        $a2 = self::limpiarTextoNombre($segApe);

        $n1Norm = self::normalizarComparacion($n1);

        if ($n1 !== '' && $a1 !== '' && str_contains($n1, ' ') && self::contieneTokenNombre($n1Norm, $a1)) {
            return $n1;
        }

        if ($n2 !== '' && str_contains($n1, ' ') && self::contieneTokenNombre($n1Norm, $n2)) {
            $n2 = '';
        }

        $partes = $apellidosPrimero
            ? [$a1, $a2, $n1, $n2]
            : [$n1, $n2, $a1, $a2];

        $resultado = implode(' ', array_filter($partes, fn (string $p) => $p !== ''));

        return $resultado !== '' ? $resultado : $fallback;
    }

    /**
     * Sanea `pri_nom` antes de persistir para evitar guardar `^` o duplicar apellidos/segundo nombre cuando vienen separados.
     *
     * Flujo del proceso:
     * 1. Limpia `^` y espacios redundantes en `pri_nom`.
     * 2. Si existen `pri_ape`, `seg_ape` o `seg_nom` separados y `pri_nom` los trae incrustados por arrastre PACS, los remueve respetando el primer nombre.
     * 3. Si al remover quedara vacío, conserva el `pri_nom` limpio sin `^`.
     *
     * @param  string|null  $priNom  Valor recibido para `pri_nom`.
     * @param  string|null  $segNom  Segundo nombre separado.
     * @param  string|null  $priApe  Primer apellido separado.
     * @param  string|null  $segApe  Segundo apellido separado.
     * @return string Primer nombre saneado listo para guardar en `pacientes.pri_nom`.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-15
     */
    public static function sanearPrimerNombre(
        ?string $priNom,
        ?string $segNom = null,
        ?string $priApe = null,
        ?string $segApe = null
    ): string {
        $limpio = self::limpiarTextoNombre($priNom);
        if ($limpio === '' || ! str_contains($limpio, ' ')) {
            return $limpio;
        }

        $n1Norm = self::normalizarComparacion($limpio);
        $tieneApellidoIncrustado = ($priApe !== null && trim($priApe) !== '' && self::contieneTokenNombre($n1Norm, $priApe));

        if (! $tieneApellidoIncrustado) {
            return $limpio;
        }

        $candidato = $limpio;
        foreach ([$priApe, $segApe, $segNom] as $tokenRemover) {
            $tok = self::limpiarTextoNombre($tokenRemover);
            if ($tok === '') {
                continue;
            }
            $patron = '/(?:^|\s)'.preg_quote($tok, '/').'(?=\s|$)/iu';
            $candidato = trim((string) preg_replace('/\s+/', ' ', (string) preg_replace($patron, ' ', $candidato, 1)));
        }

        return $candidato !== '' ? $candidato : $limpio;
    }
}
