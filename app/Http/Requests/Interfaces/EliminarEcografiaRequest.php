<?php

namespace App\Http\Requests\Interfaces;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class EliminarEcografiaRequest extends FormRequest
{
    /**
     * Determina si el usuario está autorizado para realizar esta solicitud.
     *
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
     * Reglas de validación para eliminar un estudio de ecografía en SAHI.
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
            "ecografia_producto_id" => ["required", "integer", "exists:ecografias_productos,id"],
            "motivo" => ["sometimes", "nullable", "string", "max:500"],
        ];
    }

    /**
     * Mensajes de validación personalizados.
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
            "ecografia_producto_id.required" => "El identificador del producto de ecografía es obligatorio.",
            "ecografia_producto_id.integer" => "El identificador del producto debe ser un número entero.",
            "ecografia_producto_id.exists" => "El producto de ecografía no existe en el sistema.",
            "motivo.max" => "El motivo no puede exceder los 500 caracteres.",
        ];
    }
}
