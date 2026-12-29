<?php

namespace App\Http\Requests\Configuracion;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class ConfigEspecialidadRequest extends FormRequest
{
    /**
     * Autoriza la petición únicamente a usuarios autenticados.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-29
     */
    public function authorize(): bool
    {
        return Auth::check();
    }

    /**
     * Reglas de validación para especialidades médicas.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-29
     */
    public function rules(): array
    {
        $routeParam = $this->route('config_especialidade') ?? $this->route('id');
        $especialidadId = is_object($routeParam) ? $routeParam->id : $routeParam;
        $uniqueName = Rule::unique('config_especialidades', 'especialidad');

        if ($especialidadId) {
            $uniqueName->ignore($especialidadId);
        }

        return [
            'especialidad' => ['required', 'string', 'min:2', 'max:150', $uniqueName],
            'estado' => 'nullable|boolean',
        ];
    }

    /**
     * Mensajes en español para las reglas de validación.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-29
     */
    public function messages(): array
    {
        return [
            'especialidad.required' => 'El nombre de la especialidad es obligatorio.',
            'especialidad.unique' => 'Ya existe una especialidad con este nombre.',
            'especialidad.min' => 'La especialidad debe tener mínimo 2 caracteres.',
            'especialidad.max' => 'La especialidad debe tener máximo 150 caracteres.',
        ];
    }
}
