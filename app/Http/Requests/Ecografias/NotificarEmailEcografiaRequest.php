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
     * Mensajes de validación en español.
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
            "nom_pacien.required" => "El nombre del paciente es obligatorio.",
        ];
    }
}
