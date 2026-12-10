<?php

namespace App\Http\Requests\Ecografias;

use Illuminate\Foundation\Http\FormRequest;

class EcografiaGenerarReporteRequest extends FormRequest
{
    /**
     * Autoriza la petición (sin restricciones adicionales).
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normaliza campos escalares numéricos a cadena de texto antes de validar.
     *
     * Flujo del proceso:
     * 1. Recorre los campos de texto que pueden llegar como números desde SAHI o el frontend.
     * 2. Los convierte a string y los fusiona en el request antes de ejecutar rules().
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-10
     */
    protected function prepareForValidation(): void
    {
        $fields = ["num_docu", "tel", "cel", "edad", "atencion", "cod_cups", "cama", "contrato"];
        $updates = [];

        foreach ($fields as $field) {
            if ($this->has($field)) {
                $val = $this->input($field);
                if (is_int($val) || is_float($val)) {
                    $updates[$field] = (string) $val;
                }
            }
        }

        if (! empty($updates)) {
            $this->merge($updates);
        }
    }

    /**
     * Reglas de validación para generar el reporte de ecografía.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    public function rules(): array
    {
        return [
            "sede_id" => "required|integer|exists:config_sedes,id",
            "medico_id" => "required|integer",
            "num_docu" => "required|string",
            "nom_pacien" => "required|string",
            "tipo_estudio" => "nullable|string",
            "lectura" => "nullable|string",
            "opinion" => "nullable|string",
            "fec_estudio" => "nullable|date",
            "fechor_lectura" => "nullable|date",
            "fechor_trascrito" => "nullable|date",
            "fehor_lectura" => "nullable|date",
            "fehor_trascrito" => "nullable|date",
            "cod_cups" => "nullable|string",
            "nom_produc" => "nullable|string",
            "nom_sede" => "nullable|string",
            "fec_naci" => "nullable|date",
            "sexo" => "nullable|string|max:1",
            "edad" => "nullable|string",
            "dir" => "nullable|string",
            "tel" => "nullable|string",
            "cel" => "nullable|string",
            "atencion" => "nullable|string",
            "admin_salud" => "nullable|string",
            "contrato" => "nullable|string",
            "ubicacion" => "nullable|string",
            "cama" => "nullable|string",
            "quien_ordena" => "nullable|string",
        ];
    }

    /**
     * Mensajes personalizados en español para las reglas de validación.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    public function messages(): array
    {
        return [
            "sede_id.required" => "La sede es obligatoria.",
            "sede_id.integer" => "La sede seleccionada no es válida.",
            "sede_id.exists" => "La sede seleccionada no es válida.",
            "medico_id.required" => "El médico es obligatorio.",
            "medico_id.integer" => "El médico seleccionado no es válido.",
            "num_docu.required" => "El número de documento es obligatorio.",
            "num_docu.string" => "El número de documento debe ser una cadena de texto válida.",
            "nom_pacien.required" => "El nombre del paciente es obligatorio.",
            "nom_pacien.string" => "El nombre del paciente debe ser una cadena de texto válida.",
            "fec_estudio.date" => "La fecha del estudio debe ser una fecha válida.",
            "fechor_lectura.date" => "La fecha de lectura debe ser una fecha válida.",
            "fechor_trascrito.date" => "La fecha de transcripción debe ser una fecha válida.",
            "fehor_lectura.date" => "La fecha de lectura debe ser una fecha válida.",
            "fehor_trascrito.date" => "La fecha de transcripción debe ser una fecha válida.",
            "fec_naci.date" => "La fecha de nacimiento debe ser una fecha válida.",
            "sexo.max" => "El sexo no debe exceder 1 carácter.",
            "tel.string" => "El teléfono debe ser una cadena de texto válida.",
            "cel.string" => "El número de celular debe ser una cadena de texto válida.",
            "edad.string" => "La edad debe ser una cadena de texto válida.",
            "dir.string" => "La dirección debe ser una cadena de texto válida.",
            "atencion.string" => "El número de atención debe ser una cadena de texto válida.",
            "cod_cups.string" => "El código CUPS debe ser una cadena de texto válida.",
            "admin_salud.string" => "La administradora de salud debe ser una cadena de texto válida.",
            "contrato.string" => "El contrato debe ser una cadena de texto válida.",
            "ubicacion.string" => "La ubicación debe ser una cadena de texto válida.",
            "cama.string" => "La cama debe ser una cadena de texto válida.",
            "quien_ordena.string" => "El médico ordenante debe ser una cadena de texto válida.",
        ];
    }

    /**
     * Nombres personalizados de atributos en español para mensajes de error.
     *
     * @return array<string, string>
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-10
     */
    public function attributes(): array
    {
        return [
            "sede_id" => "sede",
            "medico_id" => "médico",
            "num_docu" => "número de documento",
            "nom_pacien" => "nombre del paciente",
            "tipo_estudio" => "tipo de estudio",
            "lectura" => "lectura",
            "opinion" => "opinión",
            "fec_estudio" => "fecha del estudio",
            "fechor_lectura" => "fecha de lectura",
            "fechor_trascrito" => "fecha de transcripción",
            "cod_cups" => "código CUPS",
            "nom_produc" => "nombre del procedimiento",
            "nom_sede" => "nombre de la sede",
            "fec_naci" => "fecha de nacimiento",
            "sexo" => "sexo",
            "edad" => "edad",
            "dir" => "dirección",
            "tel" => "teléfono",
            "cel" => "celular",
            "atencion" => "número de atención",
            "admin_salud" => "administradora de salud",
            "contrato" => "contrato",
            "ubicacion" => "ubicación",
            "cama" => "cama",
            "quien_ordena" => "médico ordenante",
        ];
    }
}
