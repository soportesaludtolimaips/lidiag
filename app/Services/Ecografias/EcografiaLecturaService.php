<?php

namespace App\Services\Ecografias;

use App\Models\Ecografias\Ecografia;
use App\Models\Ecografias\EcografiaProducto;
use App\Models\User;
use App\Services\BaseService;
use Illuminate\Support\Facades\DB;

class EcografiaLecturaService extends BaseService
{
    /**
     * Procesa la acción de lectura de una ecografía (guardar borrador, imprimir lectura o terminar lectura),
     * replicando la lectura, opinión y estado del informe en todos los productos activos asociados a la ecografía.
     *
     * Flujo del proceso:
     * 1. Verifica que existan productos activos (no anulados) asociados a la ecografía indicada.
     * 2. Según la acción (`GUARDAR_BORRADOR`, `IMPRIMIR_LECTURA` o `TERMINAR_LECTURA`), actualiza conjuntamente todos los productos activos del informe.
     * 3. Si la acción es `TERMINAR_LECTURA`, marca también la cabecera `ecografias` como `LEIDO`.
     *
     * @param  array  $data  Datos validados de la solicitud que incluyen la acción a realizar y el registro de lectura y opinión.
     * @param  int  $id  Identificador de la ecografía sobre la cual se ejecuta la acción de lectura.
     *
     * @returns array Resultado de la operación con el estado, mensajes y datos relacionados a la lectura de la ecografía.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-07
     */
    public function leer(array $data, int $id): array
    {
        $accion = (string) ($data['accion'] ?? '');

        return DB::transaction(function () use ($data, $id, $accion) {
            $productosActivos = EcografiaProducto::where('ecografia_id', $id)
                ->where('estado', '!=', 'ANULADO')
                ->get();

            if ($productosActivos->isEmpty()) {
                $existeAnulado = EcografiaProducto::where('ecografia_id', $id)
                    ->where('estado', 'ANULADO')
                    ->exists();

                if ($existeAnulado) {
                    return $this->error('No es posible registrar lectura sobre una ecografía anulada.', 422);
                }

                return $this->notFound('No se encontraron productos activos para la ecografía.');
            }

            $lectura = $data['registro']['lectura'] ?? null;
            $opinion = $data['registro']['opinion'] ?? null;
            $usuarioId = auth()->id();

            if ($accion === 'GUARDAR_BORRADOR') {
                EcografiaProducto::where('ecografia_id', $id)
                    ->where('estado', '!=', 'ANULADO')
                    ->update([
                        'lectura' => $lectura,
                        'opinion' => $opinion,
                        'usua_regis_id' => $usuarioId,
                    ]);

                return $this->success(['message' => 'Borrador guardado exitosamente']);
            }

            if ($accion === 'IMPRIMIR_LECTURA') {
                EcografiaProducto::where('ecografia_id', $id)
                    ->where('estado', '!=', 'ANULADO')
                    ->update([
                        'lectura' => $lectura,
                        'opinion' => $opinion,
                        'usua_regis_id' => $usuarioId,
                        'fechor_lectura' => now(),
                    ]);

                return $this->created(['message' => 'Lectura guardada exitosamente']);
            }

            if ($accion === 'TERMINAR_LECTURA') {
                EcografiaProducto::where('ecografia_id', $id)
                    ->where('estado', '!=', 'ANULADO')
                    ->update([
                        'lectura' => $lectura,
                        'opinion' => $opinion,
                        'usua_regis_id' => $usuarioId,
                        'fechor_lectura' => now(),
                        'estado' => 'LEIDO',
                    ]);

                Ecografia::where('id', $id)->update([
                    'estado' => 'LEIDO',
                ]);

                return $this->created(['message' => 'Lectura guardada exitosamente']);
            }

            return $this->validationError(null, 'Acción no soportada.');
        });
    }

    /**
     * Lista las ecografías en estado "EN PROCESO" asociadas a un médico agrupadas por admisión (`ecografia_id`),
     * consolidando todos los productos relacionados del informe conjunto, consentimientos y datos enmascarados del paciente.
     *
     * Flujo del proceso:
     * 1. Valida la existencia del médico solicitado.
     * 2. Consulta los productos activos en estado `EN PROCESO` de ecografías asignadas al médico.
     * 3. Agrupa las filas por `ecografia_id` anexando `productos[]`, resumen de nombres/CUPS y estado consolidado de consentimientos.
     * 4. Enmascara documento y dirección del paciente antes de retornar la colección.
     *
     * @param  int  $idMedico  Identificador del médico cuyas ecografías pendientes de lectura se desean consultar.
     *
     * @returns array Resultado con la lista agrupada de ecografías pendientes de lectura y el estado de la operación.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-07
     */
    public function listarPendientesPorLectura(int $idMedico): array
    {
        $medico = User::find($idMedico);
        if (! $medico) {
            return $this->notFound('El medico no se encontro');
        }

        $moduloEcografiasId = 2;

        $filas = Ecografia::select(
            'ecografias.*',
            'ep.id as ecografia_producto_id',
            'ep.lectura',
            'ep.opinion',
            'ep.fechor_lectura',
            'ep.estado_envio_sahi',
            'ep.fechor_envio_sahi',
            'ep.sahi_esquema_149',
            'ep.sahi_esquema_150',
            'ep.error_envio_sahi',
            'p.id as producto_id',
            'p.nom_produc',
            'p.cod_cups',
            'c.id as consentimiento_id',
            'c.estado as consentimiento_estado',
            'c.firma_paciente_at as consentimiento_firma_paciente_at',
            'c.firma_medico_at as consentimiento_firma_medico_at',
            DB::raw('CASE WHEN cp.id IS NULL THEN 0 ELSE 1 END as tiene_plantilla_consentimiento')
        )
            ->join('ecografias_productos as ep', 'ep.ecografia_id', '=', 'ecografias.id')
            ->join('config_productos as p', 'p.id', '=', 'ep.producto_id')
            ->leftJoin('consentimiento_plantillas as cp', function ($join) use ($moduloEcografiasId) {
                $join->on('cp.producto_id', '=', 'p.id')
                    ->where('cp.config_modulo_id', '=', $moduloEcografiasId)
                    ->where('cp.vigente', '=', 1);
            })
            ->leftJoin('ecografias_consentimientos as c', function ($join) {
                $join->on('c.ecografia_producto_id', '=', 'ep.id')
                    ->where('c.vigente', '=', 1);
            })
            ->where(function ($q) use ($idMedico) {
                $q->where('ecografias.medico_id', $idMedico)
                    ->orWhere('ep.medico_id', $idMedico);
            })
            ->where('ecografias.estado', '=', 'EN PROCESO')
            ->where('ep.estado', '=', 'EN PROCESO')
            ->whereNull('ecografias.deleted_at')
            ->whereNull('ep.deleted_at')
            ->with(['paciente', 'usuarioRegistrador', 'adminSalud', 'medico'])
            ->orderByDesc('ecografias.id')
            ->orderBy('ep.id')
            ->get();

        $ecografiasAgrupadas = $filas->groupBy('id')->map(function ($grupo) {
            $principal = clone $grupo->first();

            $productos = $grupo->map(function ($row) {
                return [
                    'ecografia_producto_id' => (int) $row->ecografia_producto_id,
                    'producto_id' => (int) $row->producto_id,
                    'cod_cups' => $row->cod_cups,
                    'nom_produc' => $row->nom_produc,
                    'lectura' => $row->lectura,
                    'opinion' => $row->opinion,
                    'consentimiento_id' => $row->consentimiento_id ? (int) $row->consentimiento_id : null,
                    'consentimiento_estado' => $row->consentimiento_estado,
                    'tiene_plantilla_consentimiento' => (bool) $row->tiene_plantilla_consentimiento,
                ];
            })->values()->all();

            // Si algún producto hermano ya tenía borrador guardado, rescatar lectura/opinión compartida
            $conLectura = $grupo->first(fn ($r) => ! empty(trim(strip_tags((string) $r->lectura))));
            if ($conLectura) {
                $principal->lectura = $conLectura->lectura;
                $principal->opinion = $conLectura->opinion;
            }

            $bloqueaConsentimiento = $grupo->contains(function ($r) {
                return (bool) $r->tiene_plantilla_consentimiento
                    && (empty($r->consentimiento_estado) || $r->consentimiento_estado === 'PENDIENTE_PACIENTE');
            });

            $consentimientoMedico = $grupo->first(function ($r) {
                return ! empty($r->consentimiento_id) && $r->consentimiento_estado === 'PENDIENTE_MEDICO';
            });

            $principal->productos = $productos;
            $principal->total_productos = count($productos);
            $principal->nom_produc = $grupo->pluck('nom_produc')->filter()->unique()->implode(' / ');
            $principal->cod_cups = $grupo->pluck('cod_cups')->filter()->unique()->implode(' / ');
            $principal->tiene_plantilla_consentimiento = $bloqueaConsentimiento ? 1 : (int) $principal->tiene_plantilla_consentimiento;
            $principal->bloquea_consentimiento_paciente = $bloqueaConsentimiento;

            if ($consentimientoMedico) {
                $principal->consentimiento_id = (int) $consentimientoMedico->consentimiento_id;
                $principal->consentimiento_estado = 'PENDIENTE_MEDICO';
            }

            if (isset($principal->num_docu)) {
                $principal->num_docu = maskData($principal->num_docu, 'document');
            }
            if (isset($principal->direccion)) {
                $principal->direccion = maskData($principal->direccion, 'address');
            }

            return $principal;
        })->values();

        return $this->success(['ecografias' => $ecografiasAgrupadas]);
    }
}
