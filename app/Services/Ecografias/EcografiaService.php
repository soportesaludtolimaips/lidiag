<?php

namespace App\Services\Ecografias;

use App\Models\Configuracion\ConfigAdminSalud;
use App\Models\Configuracion\ConfigProducto;
use App\Models\Configuracion\ConfigTipoRecaudo;
use App\Models\Consentimientos\EcografiaConsentimiento;
use App\Models\Ecografias\Ecografia;
use App\Models\Ecografias\EcografiaProducto;
use App\Models\General\Paciente;
use App\Models\User;
use App\Models\Worklist\WorklistOrden;
use App\Services\BaseService;
use App\Services\Dcm4chee\WorklistService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class EcografiaService extends BaseService
{
    /**
     * Lista las ecografías aplicando filtros de búsqueda y enmascarando datos sensibles.
     *
     * @param  array  $filters  Filtros de búsqueda (bus_nom_num_docu, bus_fech_ini, bus_fecha_fin).
     *
     * @returns {array}
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-07-14
     */
    public function all(array $filters = []): array
    {
        $query = Ecografia::with(['paciente', 'usuarioRegistrador', 'adminSalud', 'medico']);

        if (! empty($filters['sede_id'])) {
            $query->where('ecografias.sede_id', (int) $filters['sede_id']);
        }

        if (! empty($filters['bus_nom_num_docu'])) {
            $query->whereHas('paciente', function ($q) use ($filters) {
                $q->where('num_docu', 'like', '%'.$filters['bus_nom_num_docu'].'%')
                    ->orWhere('pri_nom', 'like', '%'.$filters['bus_nom_num_docu'].'%')
                    ->orWhere('seg_nom', 'like', '%'.$filters['bus_nom_num_docu'].'%')
                    ->orWhere('pri_ape', 'like', '%'.$filters['bus_nom_num_docu'].'%')
                    ->orWhere('seg_ape', 'like', '%'.$filters['bus_nom_num_docu'].'%');
            });
        }

        if (! empty($filters['bus_fech_ini']) && ! empty($filters['bus_fecha_fin'])) {
            $query->whereBetween('created_at', [
                $filters['bus_fech_ini'].' 00:00:00',
                $filters['bus_fecha_fin'].' 23:59:59',
            ]);
        }

        $ecografias = $query->get();

        $ecografias->transform(function ($eco) {
            if ($eco->relationLoaded('paciente') && $eco->paciente) {
                $eco->paciente->num_docu = maskData($eco->paciente->num_docu ?? '', 'document');
                $eco->paciente->direccion = maskData($eco->paciente->direccion ?? '', 'address');
                $eco->paciente->tel = maskData($eco->paciente->tel ?? '', 'phone');
                $eco->paciente->cel = maskData($eco->paciente->cel ?? '', 'phone');
            }

            return $eco;
        });

        return $this->success($ecografias);
    }

    /**
     * Filtra las ecografías con sus productos según criterios de búsqueda, agrupadas por `ecografia_id`.
     *
     * Flujo del proceso:
     * 1. Consulta ecografías activas uniendo `ecografias_productos` y `config_productos` (excluyendo eliminados lógicos).
     * 2. Aplica los filtros opcionales por sede, documento/atención/nombre y rango de fechas.
     * 3. Carga órdenes Worklist activas asociadas a los productos.
     * 4. Agrupa las filas por `ecografia_id`, consolidando el arreglo `productos[]`, valor total, CUPS y estado SAHI del informe conjunto.
     *
     * @param  array  $filters  Filtros de búsqueda (bus_nom_num_docu, bus_fech_ini, bus_fecha_fin).
     *
     * @returns {array}
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-07
     */
    public function filtarEcografias(array $filters = []): array
    {
        $hasEpValProduc = Schema::hasColumn('ecografias_productos', 'val_produc');
        $hasCpValProduc = Schema::hasColumn('config_productos', 'val_produc');
        $colValProduc = $hasEpValProduc
            ? ($hasCpValProduc ? DB::raw('COALESCE(NULLIF(ep.val_produc, 0), p.val_produc, 0) as ValProduc') : 'ep.val_produc as ValProduc')
            : ($hasCpValProduc ? 'p.val_produc as ValProduc' : DB::raw('0 as ValProduc'));

        $query = Ecografia::select(
            'ecografias.*',
            'ep.id as ecografia_producto_id',
            'ep.producto_id',
            'ep.estado as estado_producto',
            'ep.lectura',
            'ep.opinion',
            'ep.fechor_lectura',
            'ep.estado_envio_sahi',
            'ep.fechor_envio_sahi',
            'ep.sahi_esquema_149',
            'ep.sahi_esquema_150',
            'ep.error_envio_sahi',
            'p.nom_produc',
            'p.cod_cups',
            $colValProduc
        )->with(['paciente', 'usuarioRegistrador', 'adminSalud', 'medico', 'tipoRecaudo'])
            ->join('ecografias_productos as ep', 'ep.ecografia_id', '=', 'ecografias.id')
            ->join('config_productos as p', 'p.id', '=', 'ep.producto_id')
            ->whereNull('ecografias.deleted_at')
            ->whereNull('ep.deleted_at');

        if (! empty($filters['sede_id'])) {
            $query->where('ecografias.sede_id', (int) $filters['sede_id']);
        }

        if (! empty($filters['bus_nom_num_docu'])) {
            $valor = $filters['bus_nom_num_docu'];
            $query->where(function ($q) use ($valor) {
                $q->where('ecografias.atencion_id', 'like', "%{$valor}%")
                    ->orWhereHas('paciente', function ($p) use ($valor) {
                        $p->where('num_docu', 'like', "%{$valor}%")
                            ->orWhere('pri_nom', 'like', "%{$valor}%")
                            ->orWhere('seg_nom', 'like', "%{$valor}%")
                            ->orWhere('pri_ape', 'like', "%{$valor}%")
                            ->orWhere('seg_ape', 'like', "%{$valor}%");
                    });
            });
        }

        if (! empty($filters['bus_fech_ini']) && ! empty($filters['bus_fecha_fin'])) {
            $query->whereBetween('ecografias.created_at', [
                "{$filters['bus_fech_ini']} 00:00:00",
                "{$filters['bus_fecha_fin']} 23:59:59",
            ]);
        }

        $items = $query
            ->orderByDesc('ecografias.id')
            ->orderBy('ep.id')
            ->get();

        // Mapear órdenes de Worklist activas para cada ecografía/producto
        $ecografiaProductoIds = $items->pluck('ecografia_producto_id')->filter()->all();
        $ordenesWorklist = [];

        if (! empty($ecografiaProductoIds)) {
            $ordenesWorklist = WorklistOrden::whereIn('ecografia_producto_id', $ecografiaProductoIds)
                ->whereIn('estado', ['PENDIENTE', 'ADQUIRIDO', 'COMPLETADO'])
                ->orderBy('id', 'desc')
                ->get()
                ->keyBy('ecografia_producto_id');
        }

        $agrupadas = $items->groupBy('id')->map(function ($grupo) use ($ordenesWorklist) {
            $principal = clone $grupo->first();

            $productos = $grupo->map(function ($row) use ($ordenesWorklist) {
                return [
                    'ecografia_producto_id' => (int) $row->ecografia_producto_id,
                    'producto_id' => (int) $row->producto_id,
                    'cod_cups' => $row->cod_cups,
                    'CodProducto' => $row->cod_cups,
                    'nom_produc' => $row->nom_produc,
                    'ValProduc' => (float) ($row->ValProduc ?? 0),
                    'estado_producto' => $row->estado_producto,
                    'lectura' => $row->lectura,
                    'opinion' => $row->opinion,
                    'fechor_lectura' => $row->fechor_lectura,
                    'estado_envio_sahi' => $row->estado_envio_sahi,
                    'fechor_envio_sahi' => $row->fechor_envio_sahi,
                    'sahi_esquema_149' => $row->sahi_esquema_149,
                    'sahi_esquema_150' => $row->sahi_esquema_150,
                    'error_envio_sahi' => $row->error_envio_sahi,
                    'orden_worklist' => $ordenesWorklist[$row->ecografia_producto_id] ?? null,
                ];
            })->values()->all();

            $conLectura = $grupo->first(fn ($r) => ! empty(trim(strip_tags((string) $r->lectura))));
            if ($conLectura) {
                $principal->lectura = $conLectura->lectura;
                $principal->opinion = $conLectura->opinion;
                $principal->fechor_lectura = $conLectura->fechor_lectura;
            }

            $conSahi = $grupo->first(fn ($r) => $r->estado_envio_sahi === 'ENVIANDO')
                ?? $grupo->first(fn ($r) => $r->estado_envio_sahi === 'ENVIADO')
                ?? $grupo->first(fn ($r) => ! empty($r->estado_envio_sahi))
                ?? $grupo->first();

            $principal->ecografia_producto_id = (int) $conSahi->ecografia_producto_id;
            $principal->estado_envio_sahi = $conSahi->estado_envio_sahi;
            $principal->fechor_envio_sahi = $conSahi->fechor_envio_sahi;
            $principal->sahi_esquema_149 = $conSahi->sahi_esquema_149;
            $principal->sahi_esquema_150 = $conSahi->sahi_esquema_150;
            $principal->error_envio_sahi = $conSahi->error_envio_sahi;

            $principal->productos = $productos;
            $principal->total_productos = count($productos);
            $principal->valor_total = $grupo->sum(fn ($r) => (float) ($r->ValProduc ?? 0));
            $principal->ValProduc = $principal->valor_total;
            $principal->nom_produc = $grupo->pluck('nom_produc')->filter()->unique()->implode(' / ');
            $principal->cod_cups = $grupo->pluck('cod_cups')->filter()->unique()->implode(' / ');
            $principal->CodProducto = $principal->cod_cups;

            $ordenPrincipal = $grupo
                ->map(fn ($r) => $ordenesWorklist[$r->ecografia_producto_id] ?? null)
                ->first(fn ($o) => $o !== null);
            $principal->orden_worklist = $ordenPrincipal;

            return $principal;
        })->values();

        return $this->success($agrupadas);
    }

    /**
     * Busca una ecografía por su identificador.
     *
     * @param  int  $id  Identificador de la ecografía.
     *
     * @returns {array}
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-07-14
     */
    public function find(int $id): array
    {
        $ecografia = Ecografia::with(['paciente', 'usuarioRegistrador', 'adminSalud'])->find($id);

        if (! $ecografia) {
            return $this->notFound('Ecografía no encontrada');
        }

        return $this->success($ecografia);
    }

    /**
     * Crea una ecografía, su paciente, administradora y productos asociados.
     *
     * @param  array  $data  Datos de la ecografía y productos de la agenda.
     *
     * @returns {array}
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-07-14
     */
    public function create(array $data): array
    {
        return DB::transaction(function () use ($data) {
            $segNom = isset($data['seg_nom']) ? (Paciente::limpiarTextoNombre((string) $data['seg_nom']) ?: null) : null;
            $priApe = isset($data['pri_ape']) ? (Paciente::limpiarTextoNombre((string) $data['pri_ape']) ?: null) : null;
            $segApe = isset($data['seg_ape']) ? (Paciente::limpiarTextoNombre((string) $data['seg_ape']) ?: null) : null;
            $priNomRaw = (string) ($data['pri_nom'] ?? $data['nombres'] ?? '');
            $priNom = Paciente::sanearPrimerNombre($priNomRaw, $segNom, $priApe, $segApe);

            $paciente = Paciente::updateOrCreate(
                ['num_docu' => $data['num_docu']],
                [
                    'tipo_documento_id' => $data['tipo_documento_id'] ?? null,
                    'num_docu' => $data['num_docu'],
                    'pri_nom' => $priNom,
                    'seg_nom' => $segNom,
                    'pri_ape' => $priApe,
                    'seg_ape' => $segApe,
                    'sexo' => $data['sexo'] ?? null,
                    'fec_naci' => $data['fec_naci'] ?? null,
                    'direccion' => $data['direccion'] ?? null,
                    'tel' => $data['tel'] ?? null,
                    'cel' => $data['cel'] ?? null,
                    'email' => $data['email'] ?? null,
                ]
            );

            $adminSalud = ConfigAdminSalud::firstOrCreate(
                ['nom_admin_salud' => $data['admin_salud'] ?? ''],
                ['estado' => true]
            );

            $tipoRecaudoId = ! empty($data['tipo_recaudo_id']) ? (int) $data['tipo_recaudo_id'] : null;
            $atencionId = ! empty($data['atencion_id']) ? (string) $data['atencion_id'] : '';
            if ($atencionId === '') {
                if ($tipoRecaudoId === 2) {
                    $atencionId = 'PARTICULAR';
                } elseif ($tipoRecaudoId === 3) {
                    $atencionId = 'CORTESIA';
                } else {
                    $atencionId = 'SIN-ATENCION';
                }
            }

            $ecografia = Ecografia::create([
                'sede_id' => ! empty($data['sede_id']) ? (int) $data['sede_id'] : null,
                'medico_id' => $data['medico_id'],
                'paciente_id' => $paciente->id,
                'tipo_recaudo_id' => $tipoRecaudoId,
                'usua_regis_id' => auth()->id(),
                'admin_salud_id' => $adminSalud->id ?? null,
                'atencion_id' => $atencionId,
                'fec_cita_sahi' => $data['fec_cita_sahi'] ?? null,
                'fec_regis_cita_sahi' => $data['fec_regis_cita_sahi'] ?? null,
                'contrato' => $data['contrato'] ?? null,
                'plan' => $data['plan'] ?? null,
                'quien_ordena' => $data['quien_ordeno'] ?? $data['quien_ordena'] ?? null,
                'ubicacion' => $data['ubicacion'] ?? null,
                'cama' => $data['cama'] ?? null,
                'estado' => 'EN PROCESO',
            ]);

            $hasValProduc = Schema::hasColumn('config_productos', 'val_produc');
            $hasEpValProduc = Schema::hasColumn('ecografias_productos', 'val_produc');

            foreach ($data['productosAgenda'] as $producto) {
                $idProducto = $producto['IdProducto'] ?? $producto['id'] ?? null;
                $configProductoId = $producto['config_producto_id'] ?? null;
                $nomProducto = $producto['NomProducto'] ?? $producto['nom_produc'] ?? 'PRODUCTO';
                $codCups = trim((string) ($producto['CodProducto'] ?? $producto['CodLegal'] ?? $producto['cod_cups'] ?? ''));
                $valorProducto = (float) ($producto['ValProduc'] ?? $producto['val_produc'] ?? 0);

                $crearData = [
                    'nom_produc' => $nomProducto,
                    'cod_cups' => $codCups,
                    'modulo_id' => 2,
                    'requi_lectura' => true,
                    'estado' => true,
                ];
                if ($hasValProduc) {
                    $crearData['val_produc'] = $valorProducto;
                }

                $productoExistente = null;
                if ($configProductoId) {
                    $productoExistente = ConfigProducto::find((int) $configProductoId);
                }

                if (! $productoExistente && $codCups !== '') {
                    $productoExistente = ConfigProducto::query()
                        ->where('cod_cups', $codCups)
                        ->orderByRaw('CASE WHEN modulo_id = 2 THEN 0 ELSE 1 END')
                        ->orderBy('id')
                        ->first();

                    if (! $productoExistente) {
                        $productoExistente = ConfigProducto::create($crearData);
                    }
                } elseif (! $productoExistente && $idProducto) {
                    $productoExistente = ConfigProducto::firstOrCreate(
                        ['id' => $idProducto],
                        $crearData
                    );
                } elseif (! $productoExistente) {
                    $productoExistente = ConfigProducto::create($crearData);
                }

                $epPayload = [
                    'usua_regis_id' => auth()->id(),
                    'ecografia_id' => $ecografia->id,
                    'medico_id' => $producto['medico_id'] ?? $ecografia->medico_id,
                    'producto_id' => $productoExistente->id,
                    'lectura' => $producto['lectura'] ?? null,
                    'opinion' => $producto['opinion'] ?? null,
                    'estado' => 'EN PROCESO',
                ];
                if ($hasEpValProduc) {
                    $epPayload['val_produc'] = $valorProducto;
                }

                EcografiaProducto::create($epPayload);
            }

            $ecografia->load(['paciente', 'ecografiaProductos.configProducto']);

            return $this->created($ecografia, 'Ecografía y productos guardados correctamente.');
        });
    }

    /**
     * Actualiza los datos de una ecografía existente.
     *
     * @param  int  $id  Identificador de la ecografía.
     * @param  array  $data  Datos a actualizar.
     *
     * @returns {array}
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-07-14
     */
    public function update(int $id, array $data): array
    {
        $ecografia = Ecografia::find($id);

        if (! $ecografia) {
            return $this->notFound('Ecografía no encontrada');
        }

        $ecografia->update($data);

        return $this->updated($ecografia);
    }

    /**
     * Actualiza la forma de recaudo de una ecografía.
     *
     * Flujo del proceso:
     * 1. Busca la ecografía por su identificador primario.
     * 2. Verifica la existencia de la ecografía; retorna 404 si no existe.
     * 3. Busca y verifica que el tipo de recaudo exista en la configuración.
     * 4. Actualiza tipo_recaudo_id en el modelo.
     * 5. Carga la relación tipoRecaudo y retorna respuesta exitosa.
     *
     * @param  int  $id  Identificador de la ecografía.
     * @param  int  $tipoRecaudoId  Identificador del nuevo tipo de recaudo.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-30
     */
    public function cambiarTipoRecaudo(int $id, int $tipoRecaudoId): array
    {
        $ecografia = Ecografia::find($id);

        if (! $ecografia) {
            return $this->notFound('Ecografía no encontrada.');
        }

        $tipoRecaudo = ConfigTipoRecaudo::find($tipoRecaudoId);
        if (! $tipoRecaudo) {
            return $this->notFound('Tipo de recaudo no encontrado.');
        }

        $ecografia->update([
            'tipo_recaudo_id' => $tipoRecaudoId,
        ]);

        $ecografia->load('tipoRecaudo');

        return $this->success($ecografia, "Forma de recaudo actualizada a '{$tipoRecaudo->nombre}' correctamente.");
    }

    /**
     * Reasigna una ecografía pendiente de lectura a otro médico radiólogo activo.
     *
     * Flujo del proceso:
     * 1. Bloquea la fila de la ecografía dentro de una transacción para evitar condiciones de carrera con lecturas o envíos.
     * 2. Verifica que la ecografía exista y permanezca en estado 'EN PROCESO' (sin lectura definitiva ni anulación).
     * 3. Valida que ninguno de sus productos tenga lectura cerrada ('LEIDO') o transmisión en curso/completada hacia SAHI.
     * 4. Verifica que no exista un consentimiento informado vigente ya firmado completamente por el médico anterior.
     * 5. Valida que el nuevo médico exista, esté activo, posea el rol 'Medico' y no sea el mismo ya asignado.
     * 6. Actualiza atómicamente `medico_id` en la cabecera (`ecografias`) y en los productos no anulados (`ecografias_productos`), registrando trazabilidad en logs.
     *
     * @param  int  $id  Identificador de la ecografía.
     * @param  int  $medicoId  Identificador del nuevo médico lector.
     * @param  string|null  $motivo  Motivo opcional de la reasignación.
     *
     * @returns array Respuesta estructurada con la ecografía actualizada y su nuevo médico.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-01
     */
    /**
     * Reasigna una ecografía pendiente de lectura a otro médico radiólogo activo,
     * retirando cualquier orden previa activa en la Modality Worklist para evitar captura bajo el médico anterior.
     *
     * Flujo del proceso:
     * 1. Bloquea la ecografía dentro de una transacción (`lockForUpdate`) y valida estado `EN PROCESO`.
     * 2. Impide la reasignación si ya existe lectura cerrada (`LEIDO`), envío a SAHI (`ENVIADO`/`ENVIANDO`)
     *    o consentimiento informado firmado por el médico anterior (`COMPLETO`).
     * 3. Valida que el nuevo médico exista, esté activo, posea rol `Medico` y sea distinto al actual.
     * 4. Verifica y elimina cualquier orden activa en la Worklist (Dcm4chee `mwl_item` y `worklist_ordenes`).
     *    Si la orden ya fue adquirida o iniciada en consola PACS, aborta antes de reasignar.
     * 5. Actualiza `medico_id` en `ecografias` y en `ecografias_productos` activos conservando trazabilidad.
     * 6. Registra evento de auditoría en logs del sistema y retorna la ecografía actualizada con su relación `medico`.
     *
     * @param  int  $id  Identificador de la ecografía.
     * @param  int  $medicoId  Identificador del nuevo médico asignado.
     * @param  string|null  $motivo  Motivo opcional de la reasignación.
     * @return array<string, mixed>
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-01
     */
    public function reasignarMedico(int $id, int $medicoId, ?string $motivo = null): array
    {
        return DB::transaction(function () use ($id, $medicoId, $motivo) {
            $ecografia = Ecografia::with(['medico:id,name', 'ecografiaProductos'])
                ->lockForUpdate()
                ->find($id);

            if (! $ecografia) {
                return $this->notFound('Ecografía no encontrada.');
            }

            if ($ecografia->estado !== 'EN PROCESO') {
                return $this->error("No es posible reasignar una ecografía en estado {$ecografia->estado}.", 422);
            }

            $productos = $ecografia->ecografiaProductos;
            if ($productos->contains(fn (EcografiaProducto $p): bool => $p->estado === 'LEIDO')) {
                return $this->error('No es posible reasignar un estudio que ya tiene lectura registrada.', 422);
            }

            if ($productos->contains(fn (EcografiaProducto $p): bool => in_array($p->estado_envio_sahi, ['ENVIADO', 'ENVIANDO'], true))) {
                return $this->error('No es posible reasignar una ecografía enviada o en proceso de envío a SAHI.', 422);
            }

            $ecoProductoIds = $productos->pluck('id')->filter()->values()->all();
            if (! empty($ecoProductoIds)) {
                $tieneConsentimientoCompleto = EcografiaConsentimiento::query()
                    ->whereIn('ecografia_producto_id', $ecoProductoIds)
                    ->where('vigente', true)
                    ->where('estado', 'COMPLETO')
                    ->exists();

                if ($tieneConsentimientoCompleto) {
                    return $this->error('El estudio cuenta con un consentimiento informado firmado completamente por el médico anterior. Anule ese consentimiento antes de reasignar.', 422);
                }
            }

            $nuevoMedico = User::find($medicoId);
            if (! $nuevoMedico || (int) $nuevoMedico->estado !== 1) {
                return $this->error('El médico seleccionado no existe o se encuentra inactivo.', 422);
            }

            if (! $nuevoMedico->hasRole('Medico')) {
                return $this->error('El usuario seleccionado no posee el rol de Médico.', 422);
            }

            if ((int) $ecografia->medico_id === $medicoId) {
                return $this->error('La ecografía ya se encuentra asignada a este médico.', 422);
            }

            $motivoLimpio = $motivo !== null && trim($motivo) !== '' ? trim($motivo) : null;
            $motivoWorklist = "Reasignación de ecografía #{$id} a {$nuevoMedico->name}".($motivoLimpio ? " ({$motivoLimpio})" : '');

            $worklistResult = $this->retirarOrdenesWorklistActivas(
                $id,
                $ecoProductoIds,
                $motivoWorklist,
                'reasignar la ecografía'
            );

            if (! $worklistResult['ok']) {
                return $worklistResult['response'];
            }

            $medicoAnteriorId = $ecografia->medico_id;
            $medicoAnteriorNombre = $ecografia->medico?->name;

            $ecografia->medico_id = $medicoId;
            $ecografia->save();

            foreach ($productos as $prod) {
                if ($prod->estado !== 'ANULADO') {
                    $prod->medico_id = $medicoId;
                    $prod->save();
                }
            }

            Log::info('Ecografía reasignada a otro médico', [
                'ecografia_id' => $ecografia->id,
                'atencion_id' => $ecografia->atencion_id,
                'medico_anterior_id' => $medicoAnteriorId,
                'medico_anterior_nombre' => $medicoAnteriorNombre,
                'medico_nuevo_id' => $nuevoMedico->id,
                'medico_nuevo_nombre' => $nuevoMedico->name,
                'worklist_retiradas' => $worklistResult['retiradas'],
                'usuario_reasigna_id' => auth()->id(),
                'motivo' => $motivoLimpio,
            ]);

            $ecografia->load('medico:id,name');

            $mensaje = "Estudio reasignado a {$nuevoMedico->name} correctamente.";
            if ($worklistResult['retiradas'] > 0) {
                $mensaje .= ' La orden previa fue retirada de la Worklist.';
            }

            return $this->success($ecografia, $mensaje);
        });
    }

    /**
     * Elimina una ecografía existente.
     *
     * @param  int  $id  Identificador de la ecografía.
     *
     * @returns {array}
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-07-14
     */
    public function delete(int $id): array
    {
        $ecografia = Ecografia::find($id);

        if (! $ecografia) {
            return $this->notFound('Ecografía no encontrada');
        }

        $ecografia->delete();

        return $this->deleted('Ecografía eliminada correctamente');
    }

    /**
     * Anula una ecografía registrando el motivo y el usuario que anula, verificando y eliminando
     * cualquier orden activa asociada en la Modality Worklist (Dcm4chee y LIDiag).
     *
     * Flujo del proceso:
     * 1. Bloquea la ecografía dentro de una transacción (`lockForUpdate`) y verifica su existencia.
     * 2. Valida que permanezca en estado 'EN PROCESO', sin productos con lectura cerrada ('LEIDO')
     *    ni transmisiones enviadas o en curso hacia SAHI.
     * 3. Consulta órdenes activas en `worklist_ordenes` por `ecografia_id` o `ecografia_producto_id` y delega
     *    su verificación y eliminación remota en Dcm4chee (`mwl_item`) a `WorklistService::cancelarOrdenWorklist()`.
     *    Si alguna orden ya fue adquirida o procesada en PACS, aborta antes de mutar la ecografía.
     * 4. Actualiza el estado de la ecografía y sus productos a 'ANULADO', registrando motivo, usuario y fecha/hora.
     * 5. Retorna respuesta exitosa indicando si se retiraron órdenes de la Worklist.
     *
     * @param  int  $id  Identificador de la ecografía.
     * @param  string  $motivo  Motivo de la anulación.
     *
     * @returns array
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-01
     */
    public function anular(int $id, string $motivo): array
    {
        return DB::transaction(function () use ($motivo, $id) {
            $ecografia = Ecografia::with('ecografiaProductos')
                ->lockForUpdate()
                ->find($id);

            if (! $ecografia) {
                return $this->notFound('Ecografía no encontrada');
            }

            if ($ecografia->estado !== 'EN PROCESO') {
                return $this->error("No es posible anular una ecografía en estado {$ecografia->estado}.", 422);
            }

            $productos = $ecografia->ecografiaProductos;
            if ($productos->contains(fn (EcografiaProducto $p): bool => $p->estado === 'LEIDO')) {
                return $this->error('No es posible anular un estudio que ya tiene lectura registrada.', 422);
            }

            if ($productos->contains(fn (EcografiaProducto $p): bool => in_array($p->estado_envio_sahi, ['ENVIADO', 'ENVIANDO'], true))) {
                return $this->error('No es posible anular una ecografía enviada o en proceso de envío a SAHI. Elimínela primero de SAHI.', 422);
            }

            $productoIds = $productos->pluck('id')->filter()->values()->all();
            $worklistResult = $this->retirarOrdenesWorklistActivas(
                $id,
                $productoIds,
                "Anulación de ecografía #{$id}: {$motivo}",
                'anular la ecografía'
            );

            if (! $worklistResult['ok']) {
                return $worklistResult['response'];
            }

            $ecografia->estado = 'ANULADO';
            $ecografia->motivo_anula = $motivo;
            $ecografia->usua_anula_id = auth()->id();
            $ecografia->fechor_anula = now();
            $ecografia->save();

            foreach ($productos as $prod) {
                if ($prod->estado !== 'ANULADO') {
                    $prod->estado = 'ANULADO';
                    $prod->save();
                }
            }

            $mensaje = $worklistResult['retiradas'] > 0
                ? 'Ecografía anulada y orden retirada de la Worklist correctamente'
                : 'Ecografía anulada correctamente';

            return $this->success(null, $mensaje);
        });
    }

    /**
     * Consulta las órdenes activas de Modality Worklist asociadas a una ecografía o a sus productos
     * y las retira tanto en el PACS Dcm4chee (`mwl_item`) como en `worklist_ordenes`.
     *
     * @param  int  $ecografiaId  Identificador de la ecografía.
     * @param  array<int>  $productoIds  Identificadores de los registros en `ecografias_productos`.
     * @param  string  $motivo  Justificación registrada en observaciones y auditoría de Worklist.
     * @param  string  $accionDescripcion  Descripción de la acción para mensajes de error en español.
     * @return array{ok: bool, retiradas?: int, response?: array<string, mixed>}
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-01
     */
    private function retirarOrdenesWorklistActivas(
        int $ecografiaId,
        array $productoIds,
        string $motivo,
        string $accionDescripcion
    ): array {
        $ordenesWorklist = WorklistOrden::query()
            ->where(function ($q) use ($ecografiaId, $productoIds) {
                $q->where('ecografia_id', $ecografiaId);
                if (! empty($productoIds)) {
                    $q->orWhereIn('ecografia_producto_id', $productoIds);
                }
            })
            ->where('estado', '!=', 'CANCELADO')
            ->lockForUpdate()
            ->get();

        $retiradas = 0;
        if ($ordenesWorklist->isNotEmpty()) {
            $worklistService = app(WorklistService::class);
            $usuarioId = (int) (auth()->id() ?: 0);

            foreach ($ordenesWorklist as $orden) {
                $cancelRes = $worklistService->cancelarOrdenWorklist(
                    $orden->id,
                    $usuarioId,
                    $motivo
                );

                if (($cancelRes['status'] ?? 500) >= 400) {
                    return [
                        'ok' => false,
                        'response' => $this->error(
                            $cancelRes['message'] ?? "No es posible {$accionDescripcion} porque la orden Worklist '{$orden->accession_no}' no pudo retirarse.",
                            (int) ($cancelRes['status'] ?? 422)
                        ),
                    ];
                }

                $retiradas++;
            }
        }

        return [
            'ok' => true,
            'retiradas' => $retiradas,
        ];
    }
}
