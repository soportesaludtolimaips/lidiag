<?php

namespace App\Http\Requests\Ecografias;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class EcografiaReasignarMedicoRequest extends FormRequest
{
    /**
     * Determina si el usuario está autorizado para realizar esta solicitud.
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
     * Reglas de validación para reasignar una ecografía a otro médico lector.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-01
     */
    public function rules(): array
    {
        return [
            'medico_id' => 'required|integer|exists:users,id',
            'motivo' => 'nullable|string|max:255',
        ];
    }

    /**
     * Mensajes descriptivos en español para las reglas de validación.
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
            'medico_id.required' => 'Debe seleccionar el nuevo médico para la lectura.',
            'medico_id.integer' => 'El identificador del médico debe ser un número entero.',
            'medico_id.exists' => 'El médico seleccionado no existe en el sistema.',
            'motivo.string' => 'El motivo de reasignación debe ser texto.',
            'motivo.max' => 'El motivo de reasignación no puede exceder los 255 caracteres.',
        ];
    }
}
