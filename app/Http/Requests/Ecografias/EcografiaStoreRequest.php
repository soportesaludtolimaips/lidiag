<?php

namespace App\Http\Requests\Ecografias;

use App\Models\Configuracion\ConfigTipoRecaudo;
use Illuminate\Foundation\Http\FormRequest;

class EcografiaStoreRequest extends FormRequest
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
     * 1. Verifica campos demográficos y asistenciales que pueden provenir de SAHI como números.
     * 2. Convierte enteros o flotantes a string y los fusiona en el request.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-10
     */
    protected function prepareForValidation(): void
    {
        $fields = ["num_docu", "tel", "cel", "atencion_id", "cama", "contrato", "plan"];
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
     * Reglas de validación para registrar una ecografía.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    public function rules(): array
    {
        $tipoRecaudoId = $this->input("tipo_recaudo_id");
        $tipoRecaudo = $tipoRecaudoId ? ConfigTipoRecaudo::find($tipoRecaudoId) : null;
        $requiereAtencion = ! $tipoRecaudo || (bool) $tipoRecaudo->envia_sahi;

        return [
            "num_docu" => "required|string",
            "nombres" => "required|string",
            "seg_nom" => "sometimes|nullable|string",
            "pri_ape" => "nullable|string",
            "seg_ape" => "sometimes|nullable|string",
            "sexo" => "sometimes|nullable|string",
            "fec_naci" => "sometimes|nullable|string",
            "direccion" => "sometimes|nullable|string",
            "tel" => "sometimes|nullable|string",
            "cel" => "sometimes|nullable|string",
            "email" => "sometimes|nullable|string",
            "sede_id" => "required|integer",
            "atencion_id" => $requiereAtencion ? "required|string|max:20" : "sometimes|nullable|string|max:20",
            "medico_id" => "required|integer",
            "tipo_recaudo_id" => "sometimes|nullable|integer|exists:config_tipos_recaudo,id",
            "productosAgenda" => "required|array",
            "contrato" => "sometimes|nullable|string",
            "plan" => "sometimes|nullable|string",
            "admin_salud" => "sometimes|nullable|string",
            "quien_ordeno" => "sometimes|nullable|string",
            "ubicacion" => "sometimes|nullable|string|max:150",
            "cama" => "sometimes|nullable|string|max:50",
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
            "num_docu.required" => "El número de documento es obligatorio.",
            "num_docu.string" => "El número de documento debe ser una cadena de texto válida.",
            "nombres.required" => "El primer nombre del paciente es obligatorio.",
            "nombres.string" => "El primer nombre debe ser una cadena de texto válida.",
            "seg_nom.string" => "El segundo nombre debe ser una cadena de texto válida.",
            "pri_ape.string" => "El primer apellido debe ser una cadena de texto válida.",
            "seg_ape.string" => "El segundo apellido debe ser una cadena de texto válida.",
            "sexo.string" => "El sexo debe ser una cadena de texto válida.",
            "fec_naci.string" => "La fecha de nacimiento debe tener un formato de texto válido.",
            "direccion.string" => "La dirección debe ser una cadena de texto válida.",
            "tel.string" => "El teléfono debe ser una cadena de texto válida.",
            "cel.string" => "El número de celular debe ser una cadena de texto válida.",
            "email.string" => "El correo electrónico debe ser una cadena de texto válida.",
            "sede_id.required" => "La sede es obligatoria.",
            "sede_id.integer" => "La sede seleccionada no es válida.",
            "atencion_id.required" => "El número de atención es obligatorio.",
            "atencion_id.string" => "El número de atención debe ser una cadena de texto válida.",
            "atencion_id.max" => "El número de atención no debe superar los 20 caracteres.",
            "medico_id.required" => "El médico es obligatorio.",
            "medico_id.integer" => "El médico seleccionado no es válido.",
            "tipo_recaudo_id.integer" => "El tipo de recaudo debe ser válido.",
            "tipo_recaudo_id.exists" => "El tipo de recaudo seleccionado no existe.",
            "productosAgenda.required" => "Debe agregar al menos un producto a la ecografía.",
            "productosAgenda.array" => "El listado de productos seleccionados no tiene un formato válido.",
            "contrato.string" => "El contrato debe ser una cadena de texto válida.",
            "plan.string" => "El plan debe ser una cadena de texto válida.",
            "admin_salud.string" => "La administradora de salud debe ser una cadena de texto válida.",
            "quien_ordeno.string" => "El profesional que ordena debe ser una cadena de texto válida.",
            "ubicacion.string" => "La ubicación debe ser una cadena de texto válida.",
            "ubicacion.max" => "La ubicación no debe superar los 150 caracteres.",
            "cama.string" => "La cama debe ser una cadena de texto válida.",
            "cama.max" => "La cama no debe superar los 50 caracteres.",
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
            "num_docu" => "número de documento",
            "nombres" => "primer nombre",
            "seg_nom" => "segundo nombre",
            "pri_ape" => "primer apellido",
            "seg_ape" => "segundo apellido",
            "sexo" => "sexo",
            "fec_naci" => "fecha de nacimiento",
            "direccion" => "dirección",
            "tel" => "teléfono",
            "cel" => "celular",
            "email" => "correo electrónico",
            "sede_id" => "sede",
            "atencion_id" => "número de atención",
            "medico_id" => "médico",
            "tipo_recaudo_id" => "tipo de recaudo",
            "productosAgenda" => "productos de la ecografía",
            "contrato" => "contrato",
            "plan" => "plan",
            "admin_salud" => "administradora de salud",
            "quien_ordeno" => "médico ordenante",
            "ubicacion" => "ubicación",
            "cama" => "cama",
        ];
    }
}
