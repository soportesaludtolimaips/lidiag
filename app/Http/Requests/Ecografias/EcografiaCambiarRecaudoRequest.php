<?php

namespace App\Http\Requests\Ecografias;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class EcografiaCambiarRecaudoRequest extends FormRequest
{
    /**
     * Determina si el usuario está autorizado para realizar esta solicitud.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-30
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Reglas de validación para actualizar la forma de recaudo de una ecografía.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-30
     */
    public function rules(): array
    {
        return [
            'tipo_recaudo_id' => 'required|integer|exists:config_tipos_recaudo,id',
        ];
    }

    /**
     * Mensajes descriptivos en español para las reglas de validación.
     *
     * @return array<string, string>
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-30
     */
    public function messages(): array
    {
        return [
            'tipo_recaudo_id.required' => 'La forma de recaudo es obligatoria.',
            'tipo_recaudo_id.integer' => 'El identificador de la forma de recaudo debe ser un número entero.',
            'tipo_recaudo_id.exists' => 'La forma de recaudo seleccionada no existe en la configuración.',
        ];
    }
}
