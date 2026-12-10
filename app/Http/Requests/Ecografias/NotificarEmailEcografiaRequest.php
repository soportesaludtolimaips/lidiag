<?php

namespace App\Http\Requests\Ecografias;

use Illuminate\Foundation\Http\FormRequest;

class NotificarEmailEcografiaRequest extends FormRequest
{
    /**
     * Autoriza la petición de notificación de ecografía por correo electrónico.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-01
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
     * Reglas de validación para generar el PDF, sincronizar al portal y notificar por correo.
     *
     * @return array<string, string>
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-01
     */
    public function rules(): array
    {
        return [
            "sede_id" => "required|integer|exists:config_sedes,id",
            "ecografia_id" => "required|integer|exists:ecografias,id",
            "ecografia_producto_id" => "required|integer|exists:ecografias_productos,id",
            "medico_id" => "nullable|integer",
            "email_paciente" => "required|email:rfc|max:255",
            "study_iuid" => "nullable|string|max:255",
            "num_docu" => "required|string|max:50",
            "nom_pacien" => "required|string|max:255",
            "tipo_estudio" => "nullable|string|max:100",
            "lectura" => "nullable|string",
            "opinion" => "nullable|string",
            "fec_estudio" => "nullable|string|max:50",
            "fechor_lectura" => "nullable|string|max:50",
            "fec_naci" => "nullable|string|max:50",
            "sexo" => "nullable|string|max:5",
            "edad" => "nullable|string|max:20",
            "dir" => "nullable|string|max:255",
            "tel" => "nullable|string|max:50",
            "cel" => "nullable|string|max:50",
            "atencion" => "nullable|string|max:50",
            "admin_salud" => "nullable|string|max:255",
            "contrato" => "nullable|string|max:255",
            "ubicacion" => "nullable|string|max:255",
            "cama" => "nullable|string|max:100",
            "quien_ordena" => "nullable|string|max:255",
            "cod_cups" => "nullable|string|max:50",
            "nom_produc" => "nullable|string|max:255",
            "nom_sede" => "nullable|string|max:255",
            "url_oviyam" => "nullable|string|max:500",
            "tap_oviyam" => "nullable|string|max:100",
            "actualizar_email" => "sometimes|boolean",
        ];
    }

    /**
     * Mensajes personalizados de validación en español.
     *
     * @return array<string, string>
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-01
     */
    public function messages(): array
    {
        return [
            "sede_id.required" => "La sede es obligatoria.",
            "sede_id.exists" => "La sede seleccionada no es válida.",
            "ecografia_id.required" => "La ecografía es obligatoria.",
            "ecografia_id.exists" => "La ecografía indicada no existe.",
            "ecografia_producto_id.required" => "El producto de la ecografía es obligatorio.",
            "ecografia_producto_id.exists" => "El producto de la ecografía indicado no existe.",
            "email_paciente.required" => "El correo electrónico del paciente es obligatorio.",
            "email_paciente.email" => "El correo electrónico del paciente no tiene un formato válido.",
            "num_docu.required" => "El número de documento del paciente es obligatorio.",
            "num_docu.string" => "El número de documento del paciente debe ser una cadena de texto válida.",
            "nom_pacien.required" => "El nombre del paciente es obligatorio.",
            "nom_pacien.string" => "El nombre del paciente debe ser una cadena de texto válida.",
            "tel.string" => "El teléfono debe ser una cadena de texto válida.",
            "tel.max" => "El teléfono no debe superar los 50 caracteres.",
            "cel.string" => "El número de celular debe ser una cadena de texto válida.",
            "cel.max" => "El número de celular no debe superar los 50 caracteres.",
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
            "ecografia_id" => "ecografía",
            "ecografia_producto_id" => "producto de la ecografía",
            "medico_id" => "médico",
            "email_paciente" => "correo electrónico del paciente",
            "num_docu" => "número de documento",
            "nom_pacien" => "nombre del paciente",
            "tel" => "teléfono",
            "cel" => "celular",
            "dir" => "dirección",
            "edad" => "edad",
            "atencion" => "número de atención",
            "admin_salud" => "administradora de salud",
            "contrato" => "contrato",
            "ubicacion" => "ubicación",
            "cama" => "cama",
            "quien_ordena" => "médico ordenante",
            "cod_cups" => "código CUPS",
            "actualizar_email" => "actualizar correo electrónico",
        ];
    }
}
