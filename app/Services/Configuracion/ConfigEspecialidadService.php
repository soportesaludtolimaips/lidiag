<?php

namespace App\Services\Configuracion;

use App\Helpers\AuditLogger;
use App\Models\Configuracion\ConfigEspecialidad;
use App\Services\BaseService;

class ConfigEspecialidadService extends BaseService
{
    /**
     * Retorna todas las especialidades ordenadas alfabéticamente.
     *
     * @return array<string, mixed>
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-29
     */
    public function all(): array
    {
        $items = ConfigEspecialidad::orderBy('especialidad')->get();

        return $this->success($items);
    }

    /**
     * Retorna únicamente las especialidades activas ordenadas alfabéticamente.
     *
     * @return array<string, mixed>
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-29
     */
    public function activas(): array
    {
        $items = ConfigEspecialidad::where('estado', true)
            ->orderBy('especialidad')
            ->get();

        return $this->success($items);
    }

    /**
     * Crea una nueva especialidad de configuración.
     *
     * @param  array<string, mixed>  $data  Datos validados.
     * @return array<string, mixed>
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-29
     */
    public function create(array $data): array
    {
        $item = ConfigEspecialidad::create($data);
        AuditLogger::crear($item, 'Especialidad creada: '.($data['especialidad'] ?? ''));

        return $this->created($item);
    }

    /**
     * Actualiza una especialidad existente.
     *
     * @param  int  $id  Identificador de la especialidad.
     * @param  array<string, mixed>  $data  Datos a actualizar.
     * @return array<string, mixed>
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-29
     */
    public function update(int $id, array $data): array
    {
        $item = ConfigEspecialidad::findOrFail($id);
        $original = $item->getOriginal();
        $item->update($data);
        AuditLogger::actualizar($item, $original, 'Especialidad actualizada: '.$item->especialidad);

        return $this->updated($item);
    }

    /**
     * Elimina una especialidad existente.
     *
     * @param  int  $id  Identificador de la especialidad.
     * @return array<string, mixed>
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-29
     */
    public function delete(int $id): array
    {
        $item = ConfigEspecialidad::findOrFail($id);
        $item->delete();
        AuditLogger::eliminar($item, 'Especialidad eliminada: '.$item->especialidad);

        return $this->deleted();
    }
}
