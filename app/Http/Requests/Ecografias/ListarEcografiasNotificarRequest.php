<?php

namespace App\Http\Requests\Ecografias;

use Illuminate\Foundation\Http\FormRequest;

class ListarEcografiasNotificarRequest extends FormRequest
{
    /**
     * Autoriza la petición de listado de ecografías leídas para notificar.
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
     * Reglas de validación para los filtros de búsqueda de ecografías leídas.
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
            "sede_id" => "nullable|integer|exists:config_sedes,id",
            "bus_num_docu" => "nullable|string|max:50",
            "bus_nom" => "nullable|string|max:150",
            "bus_fech_ini" => "nullable|date",
            "bus_fecha_fin" => "nullable|date|after_or_equal:bus_fech_ini",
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
            "sede_id.integer" => "La sede debe ser un identificador numérico válido.",
            "sede_id.exists" => "La sede seleccionada no existe.",
            "bus_fech_ini.date" => "La fecha inicial debe ser una fecha válida.",
            "bus_fecha_fin.date" => "La fecha final debe ser una fecha válida.",
            "bus_fecha_fin.after_or_equal" => "La fecha final debe ser posterior o igual a la fecha inicial.",
        ];
    }
}
