<template>
    <div>
        <!-- ============================================================== -->
        <!-- Bread crumb and right sidebar toggle -->
        <!-- ============================================================== -->
        <div class="row page-titles">
            <div class="col-md-5 align-self-center">
                <h3 class="text-themecolor">Ecografias</h3>
                <ol class="breadcrumb">
                    <li class="breadcrumb-item">
                        <button type="button" class="btn btn-link p-0 breadcrumb-btn">
                            Inicio
                        </button>
                    </li>
                    <li class="breadcrumb-item">
                        <button type="button" class="btn btn-link p-0 breadcrumb-btn">
                            Ecografias
                        </button>
                    </li>
                    <li class="breadcrumb-item active">Ecografías admisionadas</li>
                </ol>
            </div>
            <div class="col-md-7 align-self-center text-right d-none d-md-block">
                <button
                    type="button"
                    class="btn btn-info waves-effect waves-light"
                    @click="listarAtenciones()"
                    :disabled="isBuscandoAdmisionadas"
                    title="Actualizar listado de ecografías admisionadas"
                >
                    <i
                        class="fa mr-1"
                        :class="isBuscandoAdmisionadas ? 'fa-spinner fa-spin' : 'fa-refresh'"
                    ></i>
                    Refrescar
                </button>
            </div>
        </div>
        <!-- ============================================================== -->
        <!-- End Bread crumb and right sidebar toggle -->
        <!-- ============================================================== -->

        <!-- ============================================================== -->
        <!-- Start Page Content -->
        <!-- ============================================================== -->
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h4 class="card-title text-themecolor mb-0">
                                <i class="fa fa-filter"></i> Filtros para búsqueda de ecografías
                                admisionadas
                                <span
                                    v-if="filtrosActivosCount > 0"
                                    class="badge badge-pill badge-info ml-2"
                                >
                                    {{ filtrosActivosCount }}
                                    {{
                                        filtrosActivosCount === 1
                                            ? "filtro activo"
                                            : "filtros activos"
                                    }}
                                </span>
                            </h4>
                            <button
                                type="button"
                                class="btn btn-sm btn-outline-secondary"
                                @click="toggleFiltros()"
                                :title="filtrosVisible ? 'Ocultar filtros' : 'Mostrar filtros'"
                            >
                                <i
                                    :class="
                                        filtrosVisible ? 'fa fa-chevron-up' : 'fa fa-chevron-down'
                                    "
                                ></i>
                                {{ filtrosVisible ? "Ocultar filtros" : "Mostrar filtros" }}
                            </button>
                        </div>
                        <transition name="fade-collapse">
                            <form
                                v-show="filtrosVisible"
                                action="#"
                                autocomplete="off"
                                @submit.prevent="listarAtenciones()"
                            >
                                <div class="form-body">
                                    <div class="row p-t-2">
                                        <div class="col-md-3">
                                            <div class="form-group">
                                                <label class="control-label" for="bus_nom_num_docu">
                                                    # de atención, # de documento ó Nombres de
                                                    paciente
                                                </label>
                                                <input
                                                    type="text"
                                                    id="bus_nom_num_docu"
                                                    name="bus_nom_num_docu"
                                                    v-model="busqueda.bus_nom_num_docu"
                                                    class="form-control"
                                                    placeholder="Atención, Nombres de paciente o # de documento"
                                                    autocomplete="off"
                                                    @keyup.enter="buscarStudy()"
                                                />
                                            </div>
                                        </div>
                                        <div class="col-md-2">
                                            <div class="form-group">
                                                <label class="control-label" for="bus_fech_ini"
                                                    >Fecha Inicio</label
                                                >
                                                <input
                                                    type="date"
                                                    id="bus_fech_ini"
                                                    name="bus_fech_ini"
                                                    v-model="busqueda.bus_fech_ini"
                                                    class="form-control"
                                                    autocomplete="off"
                                                    @keyup.enter="buscarStudy()"
                                                />
                                            </div>
                                        </div>
                                        <div class="col-md-2">
                                            <div class="form-group">
                                                <label class="control-label" for="bus_fecha_fin"
                                                    >Fecha Fin</label
                                                >
                                                <input
                                                    type="date"
                                                    id="bus_fecha_fin"
                                                    name="bus_fecha_fin"
                                                    v-model="busqueda.bus_fecha_fin"
                                                    class="form-control"
                                                    autocomplete="off"
                                                    @keyup.enter="buscarStudy()"
                                                />
                                            </div>
                                        </div>
                                    </div>

                                    <div class="form-actions mt-3">
                                        <button
                                            type="button"
                                            class="btn btn-success waves-effect waves-light m-r-5"
                                            @click="listarAtenciones()"
                                            :disabled="isBuscandoAdmisionadas"
                                        >
                                            <i
                                                class="fa mr-1"
                                                :class="
                                                    isBuscandoAdmisionadas
                                                        ? 'fa-spinner fa-spin'
                                                        : 'fa-search'
                                                "
                                            ></i>
                                            {{ isBuscandoAdmisionadas ? "Buscando..." : "Buscar" }}
                                        </button>

                                        <button
                                            type="button"
                                            class="btn btn-inverse waves-effect waves-light"
                                            @click="btnLimpiar()"
                                        >
                                            <i class="fa fa-refresh mr-1"></i> Limpiar
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </transition>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <h4 class="card-title">Listado de atenciones disponibles.</h4>
                        <h6 class="card-subtitle text-info">
                            Asigne los médicos para su respectiva lectura.
                        </h6>
                        <table-skeleton-loader
                            :visible="isBuscandoAdmisionadas"
                            :rows="6"
                            :columns="11"
                        />
                        <empty-state-component
                            v-if="!isBuscandoAdmisionadas && registros.length === 0"
                            icon="fa fa-etsy"
                            title="No hay ecografías para mostrar"
                            description="No se encontraron ecografías admisionadas que coincidan con los filtros ingresados."
                            action-text="Limpiar filtros"
                            action-icon="fa fa-refresh"
                            @action="btnLimpiar()"
                        />
                        <div
                            v-show="!isBuscandoAdmisionadas && registros.length > 0"
                            class="table-responsive"
                        >
                            <table
                                id="tablaEcografiasAdmisionadas"
                                ref="dt"
                                class="table table-hover table-bordered table-custom-compact"
                                cellspacing="0"
                                width="100%"
                            >
                                <thead class="thead-light">
                                    <tr>
                                        <th style="width: 6%" class="text-center">Atención</th>
                                        <th style="width: 8%">Fecha / Hora</th>
                                        <th style="width: 14%">Paciente</th>
                                        <th style="width: 16%">Examen / Procedimiento</th>
                                        <th style="width: 7%" class="text-center">Recaudo</th>
                                        <th style="width: 13%">Aseguramiento / EPS</th>
                                        <th style="width: 9%">Ubicación & Cama</th>
                                        <th style="width: 10%">Médico</th>
                                        <th style="width: 5%" class="text-center">Estado</th>
                                        <th style="width: 5%" class="text-center">SAHI</th>
                                        <th style="width: 7%; min-width: 78px" class="text-center">
                                            Acciones
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="(item, index) in registros"
                                        :key="
                                            item.id ||
                                            (item.atencion_id
                                                ? `${item.atencion_id}-${item.ecografia_producto_id || index}`
                                                : index)
                                        "
                                    >
                                        <!-- 0. Atención -->
                                        <td class="text-center align-middle font-weight-bold">
                                            <span
                                                v-if="item.atencion_id || item.IdAtencion"
                                                class="badge badge-light border text-dark font-weight-bold"
                                                style="font-size: 12px"
                                            >
                                                {{ item.atencion_id || item.IdAtencion }}
                                            </span>
                                            <span v-else class="text-muted">—</span>
                                        </td>

                                        <!-- 1. Fecha / Hora -->
                                        <td class="align-middle">
                                            <div
                                                class="font-weight-bold text-dark"
                                                style="font-size: 13px"
                                            >
                                                <i class="fa fa-calendar-o text-muted mr-1"></i>
                                                {{ formatearFecha(item.created_at) }}
                                            </div>
                                            <small
                                                class="text-muted d-block"
                                                style="font-size: 11px"
                                            >
                                                <i class="fa fa-clock-o mr-1"></i
                                                >{{ formatearHora(item.created_at) }}
                                            </small>
                                        </td>

                                        <!-- 2. Paciente + Documento -->
                                        <td class="align-middle">
                                            <div class="paciente-nombre font-weight-bold text-dark">
                                                {{ formatearNombrePaciente(item.paciente) }}
                                            </div>
                                            <div
                                                class="text-primary mt-1"
                                                style="font-size: 12px; font-weight: 600"
                                            >
                                                <i class="fa fa-id-card-o mr-1"></i>
                                                {{ item.paciente?.num_docu }}
                                            </div>
                                        </td>

                                        <!-- 3. Examen / Procedimiento + Valor -->
                                        <td class="align-middle">
                                            <div
                                                v-if="
                                                    Array.isArray(item.productos) &&
                                                    item.productos.length > 1
                                                "
                                                class="mb-1 d-flex flex-wrap align-items-center"
                                            >
                                                <span
                                                    class="badge badge-primary mr-2"
                                                    style="font-size: 10.5px"
                                                >
                                                    {{ item.productos.length }} procedimientos
                                                </span>
                                                <span
                                                    class="badge badge-light border text-dark font-weight-bold"
                                                    style="font-size: 11px"
                                                >
                                                    Total: ${{
                                                        formatearMoneda(
                                                            item.valor_total ?? item.ValProduc
                                                        )
                                                    }}
                                                </span>
                                            </div>
                                            <div
                                                v-for="(prod, pIdx) in Array.isArray(
                                                    item.productos
                                                ) && item.productos.length > 0
                                                    ? item.productos
                                                    : [item]"
                                                :key="
                                                    prod.ecografia_producto_id ||
                                                    `${item.id}-adm-${pIdx}`
                                                "
                                                :class="{
                                                    'pb-1 mb-1 border-bottom':
                                                        Array.isArray(item.productos) &&
                                                        pIdx < item.productos.length - 1,
                                                }"
                                            >
                                                <div
                                                    class="examen-titulo font-weight-bold text-dark"
                                                    :title="prod.nom_produc"
                                                >
                                                    {{ prod.nom_produc }}
                                                </div>
                                                <div
                                                    class="mt-1 d-flex flex-wrap align-items-center"
                                                >
                                                    <span
                                                        class="badge badge-light border text-muted mr-2"
                                                        style="font-size: 11px"
                                                    >
                                                        Valor: ${{
                                                            formatearMoneda(prod.ValProduc)
                                                        }}
                                                    </span>
                                                    <small
                                                        v-if="prod.CodProducto || prod.cod_cups"
                                                        class="text-muted mr-2"
                                                        style="font-size: 11px"
                                                    >
                                                        Cód: {{ prod.CodProducto || prod.cod_cups }}
                                                    </small>
                                                    <small
                                                        v-if="
                                                            prod.orden_worklist?.estado ===
                                                            'PENDIENTE'
                                                        "
                                                        class="badge badge-primary"
                                                        style="font-size: 10px"
                                                        :title="`En Worklist (${prod.orden_worklist.station_aet || 'Ecógrafo'}) - Acc: ${prod.orden_worklist.accession_no}`"
                                                    >
                                                        <i class="fa fa-television"></i>
                                                        {{
                                                            prod.orden_worklist.station_aet ||
                                                            "Worklist"
                                                        }}
                                                    </small>
                                                </div>
                                            </div>
                                        </td>

                                        <!-- 4. Recaudo -->
                                        <td class="text-center align-middle">
                                            <span
                                                v-if="item.tipo_recaudo || item.tipoRecaudo"
                                                class="badge font-weight-bold py-1 px-2 cursor-pointer shadow-sm"
                                                style="cursor: pointer"
                                                :class="{
                                                    'badge-primary':
                                                        (item.tipo_recaudo?.codigo ||
                                                            item.tipoRecaudo?.codigo) ===
                                                            'PARTICULAR' ||
                                                        item.tipo_recaudo_id == 2,
                                                    'badge-warning text-white':
                                                        (item.tipo_recaudo?.codigo ||
                                                            item.tipoRecaudo?.codigo) ===
                                                            'CORTESIA' || item.tipo_recaudo_id == 3,
                                                    'badge-info':
                                                        (item.tipo_recaudo?.codigo ||
                                                            item.tipoRecaudo?.codigo) ===
                                                            'ATENCION' ||
                                                        item.tipo_recaudo_id == 1 ||
                                                        !item.tipo_recaudo_id,
                                                }"
                                                :title="
                                                    'Clic para cambiar forma de recaudo. Actual: ' +
                                                    (item.tipo_recaudo?.nombre ||
                                                        item.tipoRecaudo?.nombre ||
                                                        (item.tipo_recaudo_id == 2
                                                            ? 'Particular'
                                                            : item.tipo_recaudo_id == 3
                                                              ? 'Cortesía'
                                                              : 'Por Atención'))
                                                "
                                                @click="abrirModalCambiarRecaudo(item)"
                                            >
                                                {{
                                                    item.tipo_recaudo?.nombre ||
                                                    item.tipoRecaudo?.nombre ||
                                                    (item.tipo_recaudo_id == 2
                                                        ? "Particular"
                                                        : item.tipo_recaudo_id == 3
                                                          ? "Cortesía"
                                                          : "Por Atención")
                                                }}
                                                <i
                                                    class="fa fa-pencil ml-1"
                                                    style="font-size: 10px"
                                                ></i>
                                            </span>
                                            <span
                                                v-else
                                                class="badge badge-info py-1 px-2 cursor-pointer shadow-sm"
                                                style="cursor: pointer"
                                                title="Clic para cambiar forma de recaudo"
                                                @click="abrirModalCambiarRecaudo(item)"
                                            >
                                                {{
                                                    item.tipo_recaudo_id == 2
                                                        ? "Particular"
                                                        : item.tipo_recaudo_id == 3
                                                          ? "Cortesía"
                                                          : "Por Atención"
                                                }}
                                                <i
                                                    class="fa fa-pencil ml-1"
                                                    style="font-size: 10px"
                                                ></i>
                                            </span>
                                        </td>

                                        <!-- 5. Aseguramiento / EPS + Contrato + Plan -->
                                        <td class="align-middle">
                                            <div
                                                class="font-weight-bold text-dark text-truncate"
                                                style="max-width: 170px"
                                                :title="
                                                    item.admin_salud?.nom_admin_salud ||
                                                    'Particular / Directo'
                                                "
                                            >
                                                {{
                                                    item.admin_salud?.nom_admin_salud ||
                                                    (item.tipo_recaudo_id == 2
                                                        ? "PARTICULAR"
                                                        : item.tipo_recaudo_id == 3
                                                          ? "CORTESÍA"
                                                          : "Sin EPS")
                                                }}
                                            </div>
                                            <div
                                                v-if="item.contrato || item.plan"
                                                class="small text-muted mt-1"
                                                style="font-size: 11px; line-height: 1.3"
                                            >
                                                <div
                                                    v-if="item.contrato"
                                                    class="text-truncate"
                                                    style="max-width: 170px"
                                                    :title="'Contrato: ' + item.contrato"
                                                >
                                                    <strong>C:</strong> {{ item.contrato }}
                                                </div>
                                                <div
                                                    v-if="item.plan"
                                                    class="text-truncate"
                                                    style="max-width: 170px"
                                                    :title="'Plan: ' + item.plan"
                                                >
                                                    <strong>P:</strong> {{ item.plan }}
                                                </div>
                                            </div>
                                        </td>

                                        <!-- 6. Ubicación & Cama -->
                                        <td class="align-middle">
                                            <div
                                                class="text-truncate"
                                                style="max-width: 120px"
                                                :title="item.ubicacion || 'Sin ubicación'"
                                            >
                                                <i class="fa fa-hospital-o text-muted mr-1"></i>
                                                <span style="font-size: 12px">{{
                                                    item.ubicacion || "Sin ubicación"
                                                }}</span>
                                            </div>
                                            <div class="mt-1">
                                                <span
                                                    v-if="item.cama"
                                                    class="badge badge-light border text-dark font-weight-bold"
                                                    style="font-size: 10px"
                                                >
                                                    Cama: {{ item.cama }}
                                                </span>
                                                <span
                                                    v-else
                                                    class="text-muted font-italic"
                                                    style="font-size: 10px"
                                                >
                                                    Sin cama
                                                </span>
                                            </div>
                                        </td>

                                        <!-- 7. Médico -->
                                        <td class="align-middle">
                                            <div
                                                v-if="item.medico?.name"
                                                class="font-weight-bold text-dark text-truncate"
                                                style="max-width: 135px; font-size: 12px"
                                                :title="item.medico.name"
                                            >
                                                <i class="fa fa-user-md text-info mr-1"></i>
                                                {{ item.medico.name }}
                                            </div>
                                            <span
                                                v-else
                                                class="text-muted font-italic"
                                                style="font-size: 12px"
                                            >
                                                Sin asignar
                                            </span>
                                        </td>

                                        <!-- 8. Estado -->
                                        <td class="text-center align-middle">
                                            <span
                                                class="badge badge-info"
                                                v-if="item.estado === 'EN PROCESO'"
                                                >{{ item.estado }}</span
                                            >
                                            <span
                                                class="badge badge-success"
                                                v-if="item.estado === 'LEIDO'"
                                                >{{ item.estado }}</span
                                            >
                                            <span
                                                class="badge badge-danger"
                                                v-if="item.estado === 'ANULADO'"
                                                >{{ item.estado }}</span
                                            >
                                        </td>

                                        <!-- 9. SAHI -->
                                        <td class="text-center align-middle">
                                            <template v-if="sedeInterface">
                                                <span
                                                    v-if="item.estado_envio_sahi"
                                                    class="badge"
                                                    :class="{
                                                        'badge-success':
                                                            item.estado_envio_sahi === 'ENVIADO',
                                                        'badge-warning text-white':
                                                            item.estado_envio_sahi === 'ENVIANDO' ||
                                                            item.estado_envio_sahi === 'PENDIENTE',
                                                        'badge-danger':
                                                            item.estado_envio_sahi === 'ERROR',
                                                        'badge-secondary': !item.estado_envio_sahi,
                                                    }"
                                                >
                                                    {{ item.estado_envio_sahi }}
                                                </span>
                                                <span v-else class="text-muted">—</span>

                                                <div class="mt-1">
                                                    <button
                                                        type="button"
                                                        class="btn btn-info btn-xs mr-1"
                                                        @click="consultarEstadoSahi(item)"
                                                        :disabled="
                                                            isConsultandoSahi[
                                                                item.ecografia_producto_id
                                                            ]
                                                        "
                                                        title="Consultar estado SAHI"
                                                        aria-label="Consultar estado SAHI"
                                                    >
                                                        <i
                                                            class="fa"
                                                            :class="
                                                                isConsultandoSahi[
                                                                    item.ecografia_producto_id
                                                                ]
                                                                    ? 'fa-spinner fa-spin'
                                                                    : 'fa-refresh'
                                                            "
                                                        ></i>
                                                    </button>

                                                    <button
                                                        v-if="
                                                            item.estado_envio_sahi === 'ERROR' ||
                                                            item.estado_envio_sahi === 'ENVIADO' ||
                                                            !item.estado_envio_sahi
                                                        "
                                                        type="button"
                                                        class="btn btn-xs"
                                                        :class="
                                                            item.estado_envio_sahi === 'ENVIADO'
                                                                ? 'btn-outline-success'
                                                                : 'btn-warning'
                                                        "
                                                        @click="reenviarASahi(item)"
                                                        :disabled="
                                                            isEnviandoSahi[
                                                                item.ecografia_producto_id
                                                            ] ||
                                                            item.estado_envio_sahi === 'ENVIANDO'
                                                        "
                                                        :title="
                                                            item.estado_envio_sahi === 'ENVIADO'
                                                                ? 'Forzar reenvío a SAHI'
                                                                : 'Enviar / Reenviar a SAHI'
                                                        "
                                                        :aria-label="
                                                            item.estado_envio_sahi === 'ENVIADO'
                                                                ? 'Forzar reenvío a SAHI'
                                                                : 'Enviar / Reenviar a SAHI'
                                                        "
                                                    >
                                                        <i
                                                            class="fa"
                                                            :class="
                                                                isEnviandoSahi[
                                                                    item.ecografia_producto_id
                                                                ]
                                                                    ? 'fa-spinner fa-spin'
                                                                    : item.estado_envio_sahi ===
                                                                        'ENVIADO'
                                                                      ? 'fa-paper-plane'
                                                                      : 'fa-repeat'
                                                            "
                                                        ></i>
                                                    </button>

                                                    <button
                                                        v-if="
                                                            item.estado_envio_sahi === 'ENVIADO' &&
                                                            can('ecografias.eliminar_sahi')
                                                        "
                                                        type="button"
                                                        class="btn btn-outline-danger btn-xs ml-1"
                                                        @click="eliminarEstudioDeSahi(item)"
                                                        :disabled="
                                                            isEliminandoSahi[
                                                                item.ecografia_producto_id
                                                            ]
                                                        "
                                                        title="Eliminar estudio de SAHI"
                                                        aria-label="Eliminar estudio de SAHI"
                                                    >
                                                        <i
                                                            class="fa"
                                                            :class="
                                                                isEliminandoSahi[
                                                                    item.ecografia_producto_id
                                                                ]
                                                                    ? 'fa-spinner fa-spin'
                                                                    : 'fa-trash'
                                                            "
                                                        ></i>
                                                    </button>
                                                </div>

                                                <small
                                                    v-if="
                                                        item.estado_envio_sahi === 'ERROR' &&
                                                        item.error_envio_sahi
                                                    "
                                                    class="text-danger d-block mt-1"
                                                    style="
                                                        font-size: 10px;
                                                        max-width: 100px;
                                                        overflow: hidden;
                                                        text-overflow: ellipsis;
                                                        white-space: nowrap;
                                                    "
                                                    :title="item.error_envio_sahi"
                                                >
                                                    {{ item.error_envio_sahi }}
                                                </small>
                                            </template>
                                            <template v-else>
                                                <span class="text-muted">—</span>
                                            </template>
                                        </td>

                                        <!-- 10. Acciones -->
                                        <td class="text-center align-middle">
                                            <div class="acciones-grid">
                                                <button
                                                    type="button"
                                                    class="btn waves-effect waves-light btn-rounded btn-outline-info btn-sm"
                                                    @click="abrirModalWorklist(item)"
                                                    title="Enviar a Worklist DICOM"
                                                    aria-label="Enviar a Worklist DICOM"
                                                >
                                                    <i class="fa fa-television"></i>
                                                </button>

                                                <button
                                                    type="button"
                                                    class="btn waves-effect waves-light btn-rounded btn-outline-warning btn-sm"
                                                    @click="abrirModalCambiarRecaudo(item)"
                                                    title="Cambiar forma de recaudo"
                                                    aria-label="Cambiar forma de recaudo"
                                                >
                                                    <i class="fa fa-money"></i>
                                                </button>

                                                <button
                                                    v-if="
                                                        item.estado === 'EN PROCESO' &&
                                                        can('ecografias.reasignar') &&
                                                        item.estado_envio_sahi !== 'ENVIADO' &&
                                                        item.estado_envio_sahi !== 'ENVIANDO'
                                                    "
                                                    type="button"
                                                    class="btn waves-effect waves-light btn-rounded btn-outline-success btn-sm"
                                                    @click="abrirDrawerReasignarMedico(item)"
                                                    title="Reasignar médico para lectura"
                                                    aria-label="Reasignar médico para lectura"
                                                >
                                                    <i class="fa fa-user-md"></i>
                                                </button>

                                                <button
                                                    v-if="
                                                        item.estado === 'EN PROCESO' &&
                                                        can('ecografias.anular') &&
                                                        item.estado_envio_sahi !== 'ENVIADO' &&
                                                        item.estado_envio_sahi !== 'ENVIANDO'
                                                    "
                                                    type="button"
                                                    class="btn waves-effect waves-light btn-rounded btn-outline-danger btn-sm"
                                                    @click="
                                                        actualizar = false;
                                                        registroParaAnular(item);
                                                    "
                                                    title="Anular ecografía"
                                                    aria-label="Anular ecografía"
                                                >
                                                    <i class="fa fa-trash"></i>
                                                </button>

                                                <button
                                                    type="button"
                                                    class="btn waves-effect waves-info btn-rounded btn-outline-primary btn-sm"
                                                    @click="imprimirReporte(item)"
                                                    title="Imprimir reporte"
                                                    aria-label="Imprimir reporte"
                                                    v-if="item.estado === 'LEIDO'"
                                                    :disabled="isImprimiendoReporte[item.id]"
                                                >
                                                    <i
                                                        class="fa"
                                                        :class="
                                                            isImprimiendoReporte[item.id]
                                                                ? 'fa-spinner fa-spin'
                                                                : 'fa-print'
                                                        "
                                                    ></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <!-- ============================================================== -->
        <!-- End Page Content -->
        <!-- ============================================================== -->

        <div
            v-if="modalAnularVisible"
            id="responsive-modal"
            class="modal show"
            tabindex="-1"
            role="dialog"
            aria-labelledby="myModalLabel"
            aria-hidden="true"
            style="display: block; background: rgba(0, 0, 0, 0.5)"
            @click.self="cerrarModalAnular()"
        >
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h4 class="modal-title" id="myModalLabel">Anular Agenda</h4>
                        <button
                            type="button"
                            class="close"
                            aria-label="Cerrar modal"
                            :disabled="isAnulandoAdmisionada"
                            @click="cerrarModalAnular()"
                        >
                            ×
                        </button>
                    </div>
                    <div class="modal-body">
                        <form @submit.prevent="anularEcografia()">
                            <div class="form-group">
                                <label for="message-text" class="control-label"
                                    >Motivo de anulación: <span class="text-danger">*</span></label
                                >
                                <textarea
                                    class="form-control"
                                    id="message-text"
                                    v-model="registroAnular.motivo_anula"
                                    rows="3"
                                    placeholder="Especifique el motivo de la anulación..."
                                ></textarea>
                            </div>
                        </form>
                    </div>
                    <div class="modal-footer">
                        <button
                            type="button"
                            class="btn btn-default waves-effect"
                            id="btnCerrarModalAunular"
                            :disabled="isAnulandoAdmisionada"
                            @click="cerrarModalAnular()"
                            title="Cancelar y cerrar modal"
                        >
                            Cancelar
                        </button>
                        <button
                            type="button"
                            class="btn btn-danger waves-effect waves-light"
                            v-if="can('ecografias.anular')"
                            @click="anularEcografia()"
                            :disabled="
                                isAnulandoAdmisionada ||
                                !(registroAnular.motivo_anula && registroAnular.motivo_anula.trim())
                            "
                            title="Confirmar anulación"
                        >
                            <i
                                class="fa"
                                :class="isAnulandoAdmisionada ? 'fa-spinner fa-spin' : 'fa-trash'"
                            ></i>
                            {{ isAnulandoAdmisionada ? "Anulando..." : "Anular" }}
                            <span
                                class="badge badge-light text-dark ml-1 d-none d-md-inline"
                                style="font-size: 10px; opacity: 0.9"
                                >Ctrl+S</span
                            >
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- ============================================================== -->
        <!-- Modal Confirmación: Eliminar Lectura de SAHI                   -->
        <!-- ============================================================== -->
        <div
            v-if="modalEliminarSahiVisible"
            id="modalEliminarSahi"
            class="modal show"
            tabindex="-1"
            role="dialog"
            aria-labelledby="tituloModalEliminarSahi"
            aria-hidden="true"
            style="display: block; background: rgba(0, 0, 0, 0.5); z-index: 1050"
            @click.self="cerrarModalEliminarSahi()"
        >
            <div class="modal-dialog modal-dialog-centered" role="document">
                <div class="modal-content">
                    <div class="modal-header bg-danger text-white">
                        <h4 class="modal-title font-weight-bold" id="tituloModalEliminarSahi">
                            <i class="fa fa-exclamation-triangle mr-2"></i>
                            Confirmar Eliminación en SAHI
                        </h4>
                        <button
                            type="button"
                            class="close text-white"
                            aria-label="Cerrar modal"
                            :disabled="isEliminandoSahiModal"
                            @click="cerrarModalEliminarSahi()"
                        >
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-danger py-2 px-3 mb-3">
                            <i class="fa fa-warning mr-1"></i>
                            Esta acción eliminará permanentemente los registros de lectura enviados
                            a la Historia Clínica Electrónica (SAHI) y no se puede deshacer.
                        </div>

                        <div class="p-3 mb-3 border rounded">
                            <div class="font-weight-bold">
                                {{ registroEliminarSahi.pacienteNombre }}
                            </div>
                            <small class="text-muted d-block mt-1">
                                <strong>Documento:</strong>
                                {{ registroEliminarSahi.numDocu || "N/A" }}
                                <span class="mx-1">|</span>
                                <strong>Atención:</strong>
                                {{ registroEliminarSahi.atencionId || "N/A" }}
                            </small>
                            <small class="text-muted d-block mt-1">
                                <strong>Procedimiento:</strong>
                                {{ registroEliminarSahi.nomProduc || "Ecografía" }}
                            </small>
                            <small
                                v-if="
                                    registroEliminarSahi.esquema149 ||
                                    registroEliminarSahi.esquema150
                                "
                                class="text-info d-block mt-1"
                            >
                                <strong>Esquemas SAHI:</strong>
                                149: {{ registroEliminarSahi.esquema149 || "—" }} / 150:
                                {{ registroEliminarSahi.esquema150 || "—" }}
                            </small>
                        </div>

                        <form @submit.prevent="confirmarEliminarSahi()">
                            <div class="form-group mb-0">
                                <label
                                    for="motivo-eliminar-sahi"
                                    class="control-label font-weight-bold"
                                >
                                    Motivo de eliminación en SAHI:
                                    <span class="text-danger">*</span>
                                </label>
                                <textarea
                                    id="motivo-eliminar-sahi"
                                    v-model="registroEliminarSahi.motivo"
                                    class="form-control"
                                    rows="3"
                                    placeholder="Indique el motivo por el cual se elimina el resultado de SAHI..."
                                    :disabled="isEliminandoSahiModal"
                                ></textarea>
                            </div>
                        </form>
                    </div>
                    <div class="modal-footer">
                        <button
                            type="button"
                            class="btn btn-default waves-effect"
                            :disabled="isEliminandoSahiModal"
                            @click="cerrarModalEliminarSahi()"
                        >
                            Cancelar
                        </button>
                        <button
                            v-if="can('ecografias.eliminar_sahi')"
                            type="button"
                            class="btn btn-danger waves-effect waves-light"
                            :disabled="
                                isEliminandoSahiModal ||
                                !(registroEliminarSahi.motivo && registroEliminarSahi.motivo.trim())
                            "
                            @click="confirmarEliminarSahi()"
                        >
                            <i
                                class="fa mr-1"
                                :class="isEliminandoSahiModal ? 'fa-spinner fa-spin' : 'fa-trash'"
                            ></i>
                            {{
                                isEliminandoSahiModal ? "Eliminando de SAHI..." : "Eliminar de SAHI"
                            }}
                            <span
                                class="badge badge-light text-dark ml-1 d-none d-md-inline"
                                style="font-size: 10px; opacity: 0.9"
                                >Ctrl+S</span
                            >
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- ============================================================== -->
        <!-- Modal: Cambiar Forma de Recaudo                                -->
        <!-- ============================================================== -->
        <div
            v-if="modalRecaudoVisible"
            id="modal-cambiar-recaudo"
            class="modal show"
            tabindex="-1"
            role="dialog"
            aria-labelledby="modalCambiarRecaudoLabel"
            aria-hidden="true"
            style="display: block; background: rgba(0, 0, 0, 0.5); z-index: 1050"
            @click.self="cerrarModalRecaudo()"
        >
            <div class="modal-dialog modal-dialog-centered" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h4 class="modal-title font-weight-bold" id="modalCambiarRecaudoLabel">
                            <i class="fa fa-money text-warning mr-2"></i> Cambiar Forma de Recaudo
                        </h4>
                        <button
                            type="button"
                            class="close"
                            aria-label="Cerrar modal"
                            @click="cerrarModalRecaudo()"
                        >
                            ×
                        </button>
                    </div>
                    <div class="modal-body">
                        <!-- Resumen del paciente y estudio -->
                        <div class="card bg-light border mb-3">
                            <div class="card-body p-2" style="font-size: 13px">
                                <div class="row">
                                    <div class="col-sm-6">
                                        <strong>Paciente:</strong> {{ recaudoData.pacienteNombre }}
                                    </div>
                                    <div class="col-sm-6">
                                        <strong>Documento:</strong> {{ recaudoData.numDocu || "—" }}
                                    </div>
                                    <div class="col-sm-6 mt-1">
                                        <strong>Atención:</strong>
                                        <span
                                            class="badge badge-light border font-weight-bold ml-1"
                                        >
                                            {{ recaudoData.atencionId || "—" }}
                                        </span>
                                    </div>
                                    <div class="col-sm-6 mt-1">
                                        <strong>Examen:</strong> {{ recaudoData.nomProduc || "—" }}
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Selector de forma de recaudo -->
                        <div class="form-group mb-3">
                            <label for="select-tipo-recaudo" class="control-label font-weight-bold">
                                Nueva Forma de Recaudo: <span class="text-danger">*</span>
                            </label>
                            <select
                                id="select-tipo-recaudo"
                                class="form-control custom-select"
                                v-model="recaudoForm.tipo_recaudo_id"
                            >
                                <option value="" disabled>
                                    Seleccione una forma de recaudo...
                                </option>
                                <option v-for="tr in tiposRecaudo" :key="tr.id" :value="tr.id">
                                    {{ tr.nombre }} ({{ tr.codigo }})
                                </option>
                            </select>
                        </div>

                        <!-- Nota contextual según recaudo seleccionado -->
                        <div
                            v-if="recaudoSeleccionadoObj"
                            class="alert"
                            :class="
                                recaudoSeleccionadoObj.envia_sahi ? 'alert-info' : 'alert-warning'
                            "
                            style="font-size: 12px; margin-bottom: 0"
                        >
                            <i
                                class="fa mr-1"
                                :class="
                                    recaudoSeleccionadoObj.envia_sahi
                                        ? 'fa-info-circle'
                                        : 'fa-exclamation-triangle'
                                "
                            ></i>
                            <span v-if="recaudoSeleccionadoObj.envia_sahi">
                                <strong>Transmite a SAHI:</strong> Al configurar este recaudo, la
                                lectura será elegible para su envío a la historia clínica de SAHI
                                (SQL Server) una vez sea firmada.
                            </span>
                            <span v-else>
                                <strong>Exclusivo Portal Paciente:</strong> Este tipo de recaudo no
                                transmite al HIS/SAHI. La ecografía estará disponible exclusivamente
                                para el paciente en el portal institucional.
                            </span>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button
                            type="button"
                            class="btn btn-secondary waves-effect"
                            @click="cerrarModalRecaudo()"
                            :disabled="isActualizandoRecaudo"
                        >
                            Cancelar
                        </button>
                        <button
                            type="button"
                            class="btn btn-warning waves-effect waves-light text-white font-weight-bold"
                            @click="guardarCambioRecaudo()"
                            :disabled="isActualizandoRecaudo || !recaudoForm.tipo_recaudo_id"
                        >
                            <i
                                class="fa mr-1"
                                :class="isActualizandoRecaudo ? 'fa-spinner fa-spin' : 'fa-check'"
                            ></i>
                            Guardar Cambios
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- ============================================================== -->
        <!-- Modal Enviar a Worklist (Dispositivos / Ecógrafo)               -->
        <!-- ============================================================== -->
        <div
            v-if="modalWorklistVisible"
            class="modal fade show"
            tabindex="-1"
            role="dialog"
            aria-labelledby="modalWorklistLabel"
            aria-hidden="true"
            style="display: block; background: rgba(0, 0, 0, 0.5); z-index: 1050"
            @click.self="cerrarModalWorklist()"
        >
            <div class="modal-dialog modal-dialog-centered" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h4 class="modal-title font-weight-bold" id="modalWorklistLabel">
                            <i class="fa fa-television text-info mr-2"></i> Enviar Ecografía a
                            Worklist
                        </h4>
                        <button
                            type="button"
                            class="close"
                            @click="cerrarModalWorklist()"
                            :disabled="loadingWorklist"
                            aria-label="Cerrar modal"
                        >
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <div class="card card-outline-info p-3 mb-3 bg-light">
                            <h5 class="card-title text-info mb-1 font-weight-bold">
                                <i class="fa fa-user mr-1"></i> {{ worklistData.pacienteNombre }}
                            </h5>
                            <div class="text-muted small">
                                <strong># Documento:</strong>
                                <span class="text-primary font-weight-bold ml-1">
                                    <i class="fa fa-id-card-o mr-1"></i>{{ worklistData.numDocu }}
                                </span>
                                <span class="mx-2" v-if="worklistData.atencionId">|</span>
                                <strong v-if="worklistData.atencionId">Atención:</strong>
                                <span v-if="worklistData.atencionId">
                                    {{ worklistData.atencionId }}</span
                                >
                            </div>
                        </div>

                        <form action="#" @submit.prevent="confirmarEnvioWorklist()">
                            <div class="form-group">
                                <label class="control-label font-weight-bold" for="wl_adm_producto">
                                    Examen / Procedimiento <span class="text-danger">*</span>
                                </label>
                                <select
                                    v-if="
                                        Array.isArray(worklistData.productos) &&
                                        worklistData.productos.length > 1
                                    "
                                    id="wl_adm_producto"
                                    v-model="worklistForm.ecografia_producto_id"
                                    class="form-control"
                                    @change="onWorklistProductoChange"
                                    required
                                >
                                    <option
                                        v-for="prod in worklistData.productos"
                                        :key="prod.ecografia_producto_id"
                                        :value="prod.ecografia_producto_id"
                                    >
                                        {{ prod.nom_produc }} (CUPS: {{ prod.cod_cups }})
                                    </option>
                                </select>
                                <input
                                    v-else
                                    type="text"
                                    id="wl_adm_producto"
                                    class="form-control"
                                    :value="worklistData.nomProduc"
                                    readonly
                                />
                            </div>

                            <div class="form-group">
                                <label class="control-label font-weight-bold" for="wl_adm_acc">
                                    Accession Number <span class="text-danger">*</span>
                                </label>
                                <div class="input-group">
                                    <input
                                        type="text"
                                        id="wl_adm_acc"
                                        v-model="worklistForm.accession_no"
                                        class="form-control font-weight-bold"
                                        required
                                    />
                                    <div class="input-group-append">
                                        <button
                                            type="button"
                                            class="btn btn-secondary"
                                            @click="generarAccessionSugerido()"
                                            title="Regenerar sugerido"
                                        >
                                            <i class="fa fa-refresh"></i>
                                        </button>
                                    </div>
                                </div>
                                <small class="form-text text-muted">
                                    Identificador único DICOM generado automáticamente.
                                </small>
                            </div>

                            <WorklistDispositivoSelect
                                v-model="worklistForm.station_aet"
                                :dispositivos="dispositivosWorklist"
                                :loading="loadingDispositivos"
                                input-id="wl_adm_dispositivo"
                                label="Ecógrafo / Dispositivo de Destino"
                                select-placeholder="-- Seleccione el ecógrafo / sala --"
                                manual-placeholder="AE Title del equipo (Ej: VOLUSON, LOGIQ)"
                                loading-message="Cargando dispositivos configurados..."
                                empty-message="No hay ecógrafos activos registrados en esta sede. Ingrese el AE Title manualmente."
                            />

                            <div class="form-group mb-0">
                                <label class="control-label" for="wl_adm_obs"
                                    >Observaciones (Opcional)</label
                                >
                                <textarea
                                    id="wl_adm_obs"
                                    v-model="worklistForm.observaciones"
                                    class="form-control"
                                    rows="2"
                                    placeholder="Indicaciones para el ecógrafo o consola..."
                                ></textarea>
                            </div>
                        </form>
                    </div>
                    <div class="modal-footer">
                        <button
                            type="button"
                            class="btn btn-inverse"
                            @click="cerrarModalWorklist()"
                            :disabled="loadingWorklist"
                        >
                            Cancelar
                        </button>
                        <button
                            type="button"
                            class="btn btn-success"
                            @click="confirmarEnvioWorklist()"
                            :disabled="
                                loadingWorklist ||
                                !worklistForm.producto_id ||
                                !worklistForm.accession_no ||
                                !worklistForm.station_aet
                            "
                        >
                            <i
                                class="fa mr-1"
                                :class="loadingWorklist ? 'fa-spinner fa-spin' : 'fa-send'"
                            ></i>
                            {{ loadingWorklist ? "Enviando a Worklist..." : "Enviar a Worklist" }}
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- ============================================================== -->
        <!-- Backdrop y Drawer Lateral (.right-sidebar): Reasignar Médico   -->
        <!-- ============================================================== -->
        <transition name="fade">
            <div
                v-if="drawerReasignarVisible"
                class="sidebar-backdrop"
                @click="cerrarDrawerReasignar()"
                aria-hidden="true"
            ></div>
        </transition>

        <div
            id="drawerReasignarMedico"
            class="right-sidebar right-sidebar-sm sidebar-scroll"
            role="dialog"
            aria-labelledby="tituloDrawerReasignarMedico"
            :class="{ 'shw-rside': drawerReasignarVisible }"
        >
            <div class="slimscrollright">
                <div class="rpanel-title" id="tituloDrawerReasignarMedico">
                    <i class="fa fa-user-md mr-2" aria-hidden="true"></i>
                    Reasignar Médico para Lectura
                    <button
                        type="button"
                        class="right-side-toggle"
                        @click="cerrarDrawerReasignar()"
                        :disabled="isReasignandoMedico"
                        aria-label="Cerrar panel de reasignación"
                    >
                        <i class="ti-close" aria-hidden="true"></i>
                    </button>
                </div>
                <div class="r-panel-body p-3">
                    <!-- Resumen del estudio -->
                    <div class="card bg-light border mb-3">
                        <div class="card-body p-3" style="font-size: 13px">
                            <div class="mb-2">
                                <strong>Paciente:</strong>
                                <div class="text-dark font-weight-bold">
                                    {{ reasignarData.pacienteNombre }}
                                </div>
                                <small class="text-primary font-weight-bold">
                                    <i class="fa fa-id-card-o mr-1"></i>
                                    {{ reasignarData.numDocu || "—" }}
                                </small>
                            </div>
                            <div class="mb-2">
                                <strong>Atención:</strong>
                                <span class="badge badge-light border font-weight-bold ml-1">
                                    {{ reasignarData.atencionId || "—" }}
                                </span>
                            </div>
                            <div class="mb-2">
                                <strong>Examen / Procedimiento:</strong>
                                <div class="text-dark">{{ reasignarData.nomProduc || "—" }}</div>
                            </div>
                            <div>
                                <strong>Médico Actual:</strong>
                                <span class="badge badge-info ml-1">
                                    <i class="fa fa-user-md mr-1"></i>
                                    {{ reasignarData.medicoActualNombre || "Sin asignar" }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <form @submit.prevent="guardarReasignacionMedico()">
                        <div class="form-group">
                            <label
                                for="select-reasignar-medico"
                                class="control-label font-weight-bold"
                            >
                                Nuevo Médico Lector <span class="text-danger">*</span>
                            </label>
                            <div v-if="loadingMedicos" class="py-2 text-muted">
                                <i class="fa fa-spinner fa-spin mr-1"></i> Cargando médicos
                                disponibles...
                            </div>
                            <select
                                v-else
                                id="select-reasignar-medico"
                                class="form-control custom-select"
                                v-model="reasignarForm.medico_id"
                                :class="{ 'is-invalid': erroresReasignar.medico_id }"
                                required
                            >
                                <option value="" disabled>
                                    -- Seleccione el médico destino --
                                </option>
                                <option
                                    v-for="med in medicos"
                                    :key="med.id"
                                    :value="String(med.id)"
                                    :disabled="
                                        Number(med.id) === Number(reasignarData.medicoActualId)
                                    "
                                >
                                    {{ med.name
                                    }}{{
                                        Number(med.id) === Number(reasignarData.medicoActualId)
                                            ? " (Médico actual)"
                                            : ""
                                    }}
                                </option>
                            </select>
                            <span class="text-danger small" v-if="erroresReasignar.medico_id">
                                {{ erroresReasignar.medico_id[0] }}
                            </span>
                        </div>

                        <div class="form-group">
                            <label
                                for="motivo-reasignar-medico"
                                class="control-label font-weight-bold"
                            >
                                Motivo de Reasignación (Opcional)
                            </label>
                            <textarea
                                id="motivo-reasignar-medico"
                                v-model="reasignarForm.motivo"
                                class="form-control"
                                rows="3"
                                maxlength="255"
                                placeholder="Ej: Cambio de turno, incapacidad o redistribución de carga..."
                                :class="{ 'is-invalid': erroresReasignar.motivo }"
                            ></textarea>
                            <span class="text-danger small" v-if="erroresReasignar.motivo">
                                {{ erroresReasignar.motivo[0] }}
                            </span>
                        </div>

                        <div class="alert alert-info" style="font-size: 12px">
                            <i class="fa fa-info-circle mr-1"></i>
                            Al reasignar, el estudio desaparecerá de la bandeja de lectura del
                            médico anterior y quedará disponible inmediatamente para el nuevo médico
                            seleccionado.
                        </div>

                        <div class="form-actions mt-4 d-flex justify-content-end">
                            <button
                                type="button"
                                class="btn btn-inverse waves-effect mr-2"
                                @click="cerrarDrawerReasignar()"
                                :disabled="isReasignandoMedico"
                            >
                                Cancelar
                            </button>
                            <button
                                type="submit"
                                class="btn btn-success waves-effect waves-light"
                                :disabled="
                                    isReasignandoMedico ||
                                    !reasignarForm.medico_id ||
                                    Number(reasignarForm.medico_id) ===
                                        Number(reasignarData.medicoActualId)
                                "
                            >
                                <i
                                    class="fa mr-1"
                                    :class="isReasignandoMedico ? 'fa-spinner fa-spin' : 'fa-check'"
                                ></i>
                                {{ isReasignandoMedico ? "Reasignando..." : "Reasignar Médico" }}
                                <span
                                    class="badge badge-light text-dark ml-1 d-none d-md-inline"
                                    style="font-size: 10px; opacity: 0.9"
                                    >Ctrl+S</span
                                >
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</template>
<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, getCurrentInstance } from "vue";

import usePermissions from "@/helpers/permissions.js";
import { formatearNombrePaciente, formatoMoneda } from "@/helpers/funciones.js";
import { alertError, alertSuccess, confirmAction, toastMessage } from "@/helpers/alerts.js";
import { safeDestroyDataTable, safeInitDataTable } from "@/helpers/datatables.js";
import WorklistDispositivoSelect from "@/components/comunes/WorklistDispositivoSelect.vue";
import { useSede } from "@/composables/useSede.js";
import { useSahiInterface } from "@/composables/useSahiInterface.js";
import { useKeyboardShortcuts } from "@/composables/useKeyboardShortcuts.js";
import { useWorklistDispositivos } from "@/composables/useWorklistDispositivos.js";
import axios from "axios";

const props = defineProps({
    usuarioactual: { type: Object, default: () => ({}) },
    permisos: { type: Array, default: () => [] },
    rolesusuario: { type: String, default: "" },
});
const { can } = usePermissions(props.permisos);
const { sedeInterface, establecerSede: establecerSedeComposable } = useSede();
const { consultarEstado, enviarEcografiaProducto, eliminarDeSahi } = useSahiInterface();

const { proxy } = getCurrentInstance();
const emitter = proxy.emitter;

const dt = ref(null);
const actualizar = ref(false);

const busqueda = ref({
    sede_id: "",
    medico_id: "",
    bus_nom_num_docu: "",
    bus_fech_ini: "",
    bus_fecha_fin: "",
});

const filtrosVisible = ref(true);
function toggleFiltros() {
    filtrosVisible.value = !filtrosVisible.value;
}

const filtrosActivosCount = computed(() => {
    let count = 0;
    if (busqueda.value.bus_nom_num_docu) count++;
    if (busqueda.value.bus_fech_ini) count++;
    if (busqueda.value.bus_fecha_fin) count++;
    return count;
});

const registros = ref([]);
const registroAnular = ref({
    ecografia_id: "",
    atencion_id: "",
    quien_anulo_id: props.usuarioactual.id,
    motivo_anula: "",
});
const erroresBusqueda = ref({});
const isBuscandoAdmisionadas = ref(false);
const isImprimiendoReporte = ref({});
const isAnulandoAdmisionada = ref(false);
const isConsultandoSahi = ref({});
const isEnviandoSahi = ref({});
const isEliminandoSahi = ref({});
const modalEliminarSahiVisible = ref(false);
const isEliminandoSahiModal = ref(false);
const registroEliminarSahi = ref({
    item: null,
    ecografia_producto_id: null,
    pacienteNombre: "",
    numDocu: "",
    atencionId: "",
    nomProduc: "",
    esquema149: null,
    esquema150: null,
    motivo: "",
});
const modalAnularVisible = ref(false);

// Estado y variables para modal de Cambiar Forma de Recaudo
const tiposRecaudo = ref([]);
const modalRecaudoVisible = ref(false);
const isActualizandoRecaudo = ref(false);
const recaudoData = ref({
    id: null,
    pacienteNombre: "",
    numDocu: "",
    atencionId: "",
    nomProduc: "",
    tipoRecaudoActualId: null,
});
const recaudoForm = ref({ tipo_recaudo_id: "" });
const recaudoSeleccionadoObj = computed(
    () =>
        tiposRecaudo.value.find(
            (tr) => Number(tr.id) === Number(recaudoForm.value.tipo_recaudo_id)
        ) || null
);

// Estado y variables para drawer lateral de Reasignar Médico
const medicos = ref([]);
const loadingMedicos = ref(false);
const drawerReasignarVisible = ref(false);
const isReasignandoMedico = ref(false);
const erroresReasignar = ref({});
const reasignarData = ref({
    id: null,
    pacienteNombre: "",
    numDocu: "",
    atencionId: "",
    nomProduc: "",
    medicoActualId: null,
    medicoActualNombre: "",
});
const reasignarForm = ref({
    medico_id: "",
    motivo: "",
});

// Estado y variables para modal de Enviar a Worklist
const modalWorklistVisible = ref(false);
const {
    dispositivosWorklist,
    loadingDispositivos,
    cargarDispositivosWorklist: cargarDispositivosWorklistComposable,
    resolverStationAet,
} = useWorklistDispositivos({
    moduloId: 2,
    modality: "US",
    ubicacionFallback: "Consultorio",
});
const loadingWorklist = ref(false);
const worklistData = ref({
    pacienteId: null,
    pacienteNombre: "",
    numDocu: "",
    atencionId: "",
    nomProduc: "",
    ecografiaId: null,
    ecografiaProductoId: null,
});
const worklistForm = ref({
    paciente_id: null,
    sede_id: null,
    producto_id: null,
    accession_no: "",
    modality: "US",
    station_aet: "",
    ecografia_id: null,
    ecografia_producto_id: null,
    observaciones: "",
});

function cerrarModalAnular() {
    if (isAnulandoAdmisionada.value) return;
    modalAnularVisible.value = false;
    registroAnular.value.motivo_anula = "";
}

/**
 * Formatea una fecha ISO a DD/MM/YYYY.
 *
 * @param {string} fecha Fecha en formato ISO o string.
 * @returns {string} Fecha formateada o guion si no existe.
 */
function formatearFecha(fecha) {
    if (!fecha) return "—";
    try {
        const d = new Date(fecha);
        if (isNaN(d.getTime())) return fecha;
        const dia = String(d.getDate()).padStart(2, "0");
        const mes = String(d.getMonth() + 1).padStart(2, "0");
        const anio = d.getFullYear();
        return `${dia}/${mes}/${anio}`;
    } catch {
        return fecha;
    }
}

/**
 * Formatea una fecha ISO para obtener la hora en formato HH:mm (12h o 24h).
 *
 * @param {string} fecha Fecha en formato ISO o string.
 * @returns {string} Hora formateada o guion.
 */
function formatearHora(fecha) {
    if (!fecha) return "";
    try {
        const d = new Date(fecha);
        if (isNaN(d.getTime())) return "";
        let horas = d.getHours();
        const minutos = String(d.getMinutes()).padStart(2, "0");
        const ampm = horas >= 12 ? "PM" : "AM";
        horas = horas % 12;
        horas = horas ? horas : 12; // Hora '0' se muestra como '12'
        return `${String(horas).padStart(2, "0")}:${minutos} ${ampm}`;
    } catch {
        return "";
    }
}

/**
 * Formatea valores numéricos a formato de moneda con separador de miles.
 *
 * @param {number|string} valor Monto a formatear.
 * @returns {string} Valor formateado con separadores de miles.
 */
function formatearMoneda(valor) {
    return formatoMoneda(valor);
}

useKeyboardShortcuts({
    onSave: () => {
        if (drawerReasignarVisible.value) {
            guardarReasignacionMedico();
            return;
        }
        if (modalEliminarSahiVisible.value && can("ecografias.eliminar_sahi")) {
            confirmarEliminarSahi();
            return;
        }
        if (modalAnularVisible.value && can("ecografias.anular")) {
            anularEcografia();
        }
    },
    onEscape: () => {
        if (drawerReasignarVisible.value) {
            cerrarDrawerReasignar();
            return;
        }
        if (modalEliminarSahiVisible.value) {
            cerrarModalEliminarSahi();
            return;
        }
        if (modalAnularVisible.value) {
            cerrarModalAnular();
        }
    },
    isActive: () =>
        modalAnularVisible.value || drawerReasignarVisible.value || modalEliminarSahiVisible.value,
    isLoading: computed(
        () =>
            isAnulandoAdmisionada.value || isReasignandoMedico.value || isEliminandoSahiModal.value
    ),
});

/**
 * Permite disparar la búsqueda de atenciones al presionar Enter en el campo de texto, delegando en listarAtenciones.
 *
 * @returns {Promise<void>}
 *
 * @author Jhon Javer Lozano Arce
 *
 * @date 2025-11-18
 */
function buscarStudy() {
    // Soporte para Enter en el input de búsqueda
    return listarAtenciones();
}
/**
 * Restablece los criterios de búsqueda (manteniendo sede y médico del contexto) y vacía el listado de registros.
 *
 * @returns {void}
 *
 * @author Jhon Javer Lozano Arce
 *
 * @date 2025-11-18
 */
function btnLimpiar() {
    busqueda.value.bus_nom_num_docu = "";
    busqueda.value.bus_fech_ini = "";
    busqueda.value.bus_fecha_fin = "";
    try {
        sessionStorage.removeItem("lidiag_filters_ecografias_admisionadas");
        sessionStorage.removeItem("lidiag_filters_ecografias_admisionadas_visible");
    } catch {
        // best-effort
    }
    erroresBusqueda.value = {};

    safeDestroyDataTable(dt.value || "#tablaEcografiasAdmisionadas");
    registros.value = [];
}
/**
 * Inicializa la sede actual a partir de la sesión y la establece en el composable correspondiente.
 *
 * @returns {Promise<void>}
 *
 * @author Jhon Javer Lozano Arce
 *
 * @date 2025-11-18
 */
async function initSede() {
    const sede = sessionStorage.getItem("ST-sede") || localStorage.getItem("ST-sede");
    if (sede != null) {
        busqueda.value.sede_id = sede;
        if (!sessionStorage.getItem("ST-sede")) {
            sessionStorage.setItem("ST-sede", String(sede));
        }
    } else if (emitter) {
        emitter.emit("solicitarSedeActiva");
    }
    await establecerSedeComposable();
}
/**
 * Inicializa de forma segura un DataTable con botones de exportación en el selector indicado.
 *
 * @param {string|HTMLElement} selector Selector jQuery del DataTable a inicializar.
 *
 * @returns {void}
 *
 * @author Jhon Javer Lozano Arce
 *
 * @date 2025-11-18
 */
function safeInitDataTableCustom(selector = "#tablaEcografiasAdmisionadas") {
    nextTick(() => {
        safeInitDataTable(selector, {
            dom: "Bfrtip",
            buttons: ["copy", "csv", "excel", "pdf", "print"],
            language: {
                emptyTable: "No se encontraron registros",
                zeroRecords: "No se encontraron registros",
            },
        });
    });
}
/**
 * Consulta al backend las ecografías admisionadas según los filtros y puebla la tabla de resultados.
 *
 * @returns {Promise<void>}
 *
 * @author Jhon Javer Lozano Arce
 *
 * @date 2025-11-18
 */
async function listarAtenciones() {
    if (
        busqueda.value.bus_nom_num_docu == "" &&
        busqueda.value.bus_fech_ini == "" &&
        busqueda.value.bus_fecha_fin == ""
    ) {
        toastMessage({
            heading: "¡Atención!",
            text: "Debe ingresar almenos un criterio de busqueda.",
            icon: "warning",
        });
        return;
    }

    try {
        isBuscandoAdmisionadas.value = true;

        const sedeActiva =
            sessionStorage.getItem("ST-sede") ||
            localStorage.getItem("ST-sede") ||
            busqueda.value.sede_id;
        if (sedeActiva) {
            busqueda.value.sede_id = String(sedeActiva);
        }

        const res = await axios.post("/api/ecografias-filtar", busqueda.value);

        if (res.status == 200) {
            safeDestroyDataTable(dt.value || "#tablaEcografiasAdmisionadas");

            registros.value = res.data.data;

            safeInitDataTableCustom(dt.value || "#tablaEcografiasAdmisionadas");
        }
    } catch (error) {
        erroresBusqueda.value = error?.response?.data?.errors || {};
        toastMessage({
            heading: "Error",
            text: error.response?.data?.message || "No fue posible buscar las ecografías.",
            icon: "error",
        });
    } finally {
        isBuscandoAdmisionadas.value = false;
    }
}
/**
 * Genera el reporte PDF de la ecografía indicada y lo abre en una nueva pestaña del navegador.
 *
 * @param {number} id Identificador de la ecografía de la cual se genera el reporte.
 *
 * @returns {Promise<void>}
 *
 * @author Jhon Javer Lozano Arce
 *
 * @date 2025-11-18
 */
async function imprimirReporte(item) {
    if (!item?.id) return;
    if (item.estado !== "LEIDO") {
        toastMessage({
            heading: "Atención",
            text: "Solo es posible imprimir reportes de ecografías que ya se encuentren en estado LEIDO.",
            icon: "warning",
        });
        return;
    }
    try {
        isImprimiendoReporte.value[item.id] = true;
        const nombrePaciente = formatearNombrePaciente(
            item.paciente || {
                nombres: item.PrimerNombre,
                seg_nom: item.SegundoNombre,
                pri_ape: item.PrimerApellido,
                seg_ape: item.SegundoApellido,
            },
            "Paciente"
        );

        const payload = {
            sede_id:
                item.sede_id ||
                busqueda.value.sede_id ||
                sessionStorage.getItem("ST-sede") ||
                localStorage.getItem("ST-sede"),
            medico_id: item.medico_id || item.medico?.id || props.usuarioactual?.id,
            num_docu: String(item.paciente?.num_docu || item.NumDocumento || ""),
            nom_pacien: nombrePaciente || "Paciente",
            tipo_estudio: item.tipo_estudio || "ECOGRAFIA",
            lectura: item.lectura || "",
            opinion: item.opinion || "",
            fec_estudio:
                item.fechor_lectura ||
                item.created_at ||
                item.fec_cita_sahi ||
                item.FecIngreso ||
                null,
            fechor_lectura: item.fechor_lectura || null,
            cod_cups: item.cod_cups || "",
            nom_produc: item.nom_produc || item.NomProducto || "",
            nom_sede: item.nom_sede || "",
            fec_naci: item.paciente?.fec_naci || null,
            sexo: item.paciente?.sexo || "",
            edad: String(item.paciente?.edad || ""),
            dir: item.paciente?.direccion || item.DirCasa || "",
            tel: item.paciente?.tel || item.TelCasa || "",
            cel: item.paciente?.cel || item.TelCelular || "",
            atencion: String(item.atencion_id || item.IdAtencion || ""),
            admin_salud: item.admin_salud?.nom_admin_salud || item.NomTercero || "",
            contrato: item.contrato || item.DesContrato || "",
            ubicacion: item.ubicacion || "",
            cama: item.cama || "",
            quien_ordena: item.quien_ordena || "",
        };

        const res = await axios.post(`/api/ecografia-generar-reporte/${item.id}`, payload);
        const url = res?.data?.data?.plantilla || res?.data?.plantilla || res?.data?.url;
        if (url) {
            const sep = url.includes("?") ? "&" : "?";
            window.open(`${url}${sep}t=${Date.now()}`, "_blank", "noopener,noreferrer");
        } else {
            toastMessage({
                heading: "Advertencia",
                text:
                    res?.data?.message ||
                    res?.data?.data?.message ||
                    "No fue posible generar el reporte.",
                icon: "warning",
            });
        }
    } catch (error) {
        toastMessage({
            heading: "Error",
            text: error.response?.data?.message || "No fue posible generar el reporte.",
            icon: "error",
        });
    } finally {
        isImprimiendoReporte.value[item.id] = false;
    }
}
/**
 * Prepara el registro seleccionado para ser anulado, guardando su id de ecografía y de atención.
 *
 * @param {Object} data Objeto de la fila seleccionada con la información de la ecografía.
 *
 * @returns {void}
 *
 * @author Jhon Javer Lozano Arce
 *
 * @date 2025-11-18
 */
function registroParaAnular(data) {
    registroAnular.value.ecografia_id = data.id;
    registroAnular.value.atencion_id = data?.atencion_id ?? data?.IdAtencion ?? "";
    registroAnular.value.motivo_anula = "";
    modalAnularVisible.value = true;
    nextTick(() => {
        const textarea = document.getElementById("message-text");
        if (textarea && typeof textarea.focus === "function") {
            textarea.focus();
        }
    });
}
/**
 * Valida el motivo de anulación, solicita confirmación y envía la petición para anular la ecografía seleccionada.
 *
 * @returns {Promise<void>}
 *
 * @author Jhon Javer Lozano Arce
 *
 * @date 2026-10-19
 */
async function anularEcografia() {
    if (!registroAnular.value.motivo_anula || !registroAnular.value.motivo_anula.trim()) {
        toastMessage({
            heading: "¡Atención!",
            text: "Debe ingresar el motivo de anulación.",
            icon: "warning",
        });
        return;
    }

    const ok = await confirmAction({
        title: "¿Estás seguro de anular la ecografía?",
        text: "¡No podrás recuperar este registro!",
        icon: "warning",
    });
    if (!ok) return;
    if (isAnulandoAdmisionada.value) return;
    isAnulandoAdmisionada.value = true;
    try {
        const response = await axios.post(
            `/api/ecografia-anular/${registroAnular.value.ecografia_id}`,
            registroAnular.value
        );
        alertSuccess("Ok!", response?.data?.message || "Ecografía anulada.", "success");
        isAnulandoAdmisionada.value = false;
        cerrarModalAnular();
        await listarAtenciones();
    } catch (error) {
        alertError(
            "Error",
            error?.response?.data?.message || "No fue posible anular la ecografía.",
            "error"
        );
    } finally {
        isAnulandoAdmisionada.value = false;
    }
}
/**
 * Consulta el estado de envío a SAHI de una ecografía producto y actualiza la información en la fila correspondiente.
 *
 * @param {Object} item Registro de la ecografía producto sobre el cual se consulta el estado SAHI.
 *
 * @returns {Promise<void>}
 *
 * @author Jhon Javer Lozano Arce
 *
 * @date 2025-11-18
 */
async function consultarEstadoSahi(item) {
    if (!sedeInterface.value) return;
    if (!item?.ecografia_producto_id) return;

    const id = item.ecografia_producto_id;
    try {
        isConsultandoSahi.value[id] = true;
        const estado = await consultarEstado(id);

        item.estado_envio_sahi = estado.estado_envio_sahi ?? item.estado_envio_sahi;
        item.fechor_envio_sahi = estado.fechor_envio_sahi ?? item.fechor_envio_sahi;
        item.error_envio_sahi = estado.error_envio_sahi ?? null;
        item.sahi_esquema_149 = estado.sahi_esquema_149 ?? item.sahi_esquema_149;
        item.sahi_esquema_150 = estado.sahi_esquema_150 ?? item.sahi_esquema_150;

        safeDestroyDataTable(dt.value || "#tablaEcografiasAdmisionadas");
        safeInitDataTableCustom(dt.value || "#tablaEcografiasAdmisionadas");
    } catch (error) {
        toastMessage({
            heading: "SAHI",
            text: error.response?.data?.message || "No se pudo consultar el estado SAHI.",
            icon: "warning",
        });
    } finally {
        isConsultandoSahi.value[id] = false;
    }
}
/**
 * Reintenta el envío a SAHI de una ecografía producto que previamente falló o está pendiente.
 *
 * @param {Object} item Registro de la ecografía producto que se desea reenviar a SAHI.
 *
 * @returns {Promise<void>}
 *
 * @author Jhon Javer Lozano Arce
 *
 * @date 2025-11-18
 */
async function reenviarASahi(item) {
    if (!sedeInterface.value) return;
    if (!item?.ecografia_producto_id) return;
    if (item.estado !== "LEIDO" && !item.lectura) {
        toastMessage({
            heading: "SAHI",
            text: "Solo es posible enviar a SAHI ecografías que ya tengan lectura registrada (estado LEIDO).",
            icon: "warning",
        });
        return;
    }

    const id = item.ecografia_producto_id;
    const estadoAnterior = item.estado_envio_sahi || null;
    const force = estadoAnterior === "ENVIADO" || estadoAnterior === "ENVIANDO";
    try {
        isEnviandoSahi.value[id] = true;
        item.estado_envio_sahi = "ENVIANDO";
        item.error_envio_sahi = null;

        const res = await enviarEcografiaProducto(id, force);
        const resData = res?.data?.data || {};
        const mensaje = res?.data?.message || "Ecografía enviada a SAHI correctamente.";

        if (resData.omitido_sahi) {
            item.estado_envio_sahi = estadoAnterior;
            toastMessage({
                heading: "SAHI",
                text: mensaje,
                icon: "warning",
                hideAfter: 5000,
            });
            return;
        }

        item.estado_envio_sahi = "ENVIADO";
        if (resData.IdEsquemaEncabezado149 || resData.sahi_esquema_149) {
            item.sahi_esquema_149 = resData.IdEsquemaEncabezado149 || resData.sahi_esquema_149;
        }
        if (resData.IdEsquemaEncabezado150 || resData.sahi_esquema_150) {
            item.sahi_esquema_150 = resData.IdEsquemaEncabezado150 || resData.sahi_esquema_150;
        }
        if (resData.fechor_envio_sahi) {
            item.fechor_envio_sahi = resData.fechor_envio_sahi;
        }
        item.error_envio_sahi = null;

        toastMessage({ heading: "SAHI", text: mensaje, icon: "success" });

        safeDestroyDataTable(dt.value || "#tablaEcografiasAdmisionadas");
        safeInitDataTableCustom(dt.value || "#tablaEcografiasAdmisionadas");
    } catch (error) {
        item.estado_envio_sahi = "ERROR";
        item.error_envio_sahi = error.response?.data?.message || "No se pudo reenviar a SAHI.";
        toastMessage({
            heading: "SAHI",
            text: item.error_envio_sahi,
            icon: "error",
            hideAfter: 5500,
        });
    } finally {
        isEnviandoSahi.value[id] = false;
    }
}

/**
 * Abre el modal de confirmación para eliminar de SAHI la lectura de un producto de ecografía.
 *
 * @param {Object} item Registro de la ecografía producto que se desea eliminar de SAHI.
 *
 * @returns {void}
 *
 * @author Jhon Javer Lozano Arce
 * @date 2026-12-03
 */
function eliminarEstudioDeSahi(item) {
    if (!sedeInterface.value) return;
    if (!item?.ecografia_producto_id) return;

    const nombrePaciente = formatearNombrePaciente(
        item.paciente || {
            nombres: item.PrimerNombre,
            seg_nom: item.SegundoNombre,
            pri_ape: item.PrimerApellido,
            seg_ape: item.SegundoApellido,
        },
        "Paciente"
    );

    registroEliminarSahi.value = {
        item,
        ecografia_producto_id: item.ecografia_producto_id,
        pacienteNombre: nombrePaciente || "Paciente",
        numDocu: String(item.paciente?.num_docu || item.NumDocumento || ""),
        atencionId: String(item.atencion_id || item.IdAtencion || ""),
        nomProduc: item.nom_produc || item.NomProducto || "Ecografía",
        esquema149: item.sahi_esquema_149 || null,
        esquema150: item.sahi_esquema_150 || null,
        motivo: "",
    };
    modalEliminarSahiVisible.value = true;

    nextTick(() => {
        const textarea = document.getElementById("motivo-eliminar-sahi");
        if (textarea && typeof textarea.focus === "function") {
            textarea.focus();
        }
    });
}

/**
 * Cierra el modal de confirmación de eliminación en SAHI y limpia su estado.
 *
 * @returns {void}
 *
 * @author Jhon Javer Lozano Arce
 * @date 2026-12-03
 */
function cerrarModalEliminarSahi() {
    if (isEliminandoSahiModal.value) return;
    modalEliminarSahiVisible.value = false;
    registroEliminarSahi.value = {
        item: null,
        ecografia_producto_id: null,
        pacienteNombre: "",
        numDocu: "",
        atencionId: "",
        nomProduc: "",
        esquema149: null,
        esquema150: null,
        motivo: "",
    };
}

/**
 * Ejecuta la eliminación en SAHI tras confirmar el motivo en el modal y actualiza la fila en tabla.
 *
 * @returns {Promise<void>}
 *
 * @author Jhon Javer Lozano Arce
 * @date 2026-12-03
 */
async function confirmarEliminarSahi() {
    const id = registroEliminarSahi.value.ecografia_producto_id;
    const item = registroEliminarSahi.value.item;
    const motivo = String(registroEliminarSahi.value.motivo || "").trim();

    if (!id || !motivo) {
        toastMessage({
            heading: "Motivo requerido",
            text: "Indique el motivo por el cual elimina la lectura de SAHI.",
            icon: "warning",
        });
        return;
    }

    try {
        isEliminandoSahiModal.value = true;
        isEliminandoSahi.value[id] = true;

        const resp = await eliminarDeSahi(id, motivo);

        if (item) {
            item.estado_envio_sahi = null;
            item.fechor_envio_sahi = null;
            item.sahi_esquema_149 = null;
            item.sahi_esquema_150 = null;
            item.error_envio_sahi = null;
        }

        toastMessage({
            heading: "SAHI",
            text: resp?.message || "Estudio eliminado de SAHI correctamente.",
            icon: "success",
        });

        isEliminandoSahiModal.value = false;
        cerrarModalEliminarSahi();

        safeDestroyDataTable(dt.value || "#tablaEcografiasAdmisionadas");
        safeInitDataTableCustom(dt.value || "#tablaEcografiasAdmisionadas");
    } catch (error) {
        toastMessage({
            heading: "Error SAHI",
            text: error.response?.data?.message || "No se pudo eliminar el estudio de SAHI.",
            icon: "error",
            hideAfter: 5000,
        });
    } finally {
        isEliminandoSahiModal.value = false;
        isEliminandoSahi.value[id] = false;
    }
}

function onSedeSeleccionada(data) {
    const nuevaSede =
        data?.idSede ?? sessionStorage.getItem("ST-sede") ?? localStorage.getItem("ST-sede");
    if (!nuevaSede) return;
    const cambioSede = String(busqueda.value.sede_id || "") !== String(nuevaSede);
    busqueda.value.sede_id = String(nuevaSede);
    initSede();
    if (cambioSede) {
        safeDestroyDataTable();
        registros.value = [];
    }
}

function onMedicoSeleccionado(data) {
    if (data?.idMedico) {
        busqueda.value.medico_id = String(data.idMedico);
    }
    registros.value = [];
}

/**
 * Abre el modal para enviar la ecografía seleccionada a la Modality Worklist DICOM.
 *
 * @param {Object} item Fila seleccionada de la tabla con los datos del paciente y ecografía.
 *
 * @returns {Promise<void>}
 *
 * @author Jhon Javer Lozano Arce
 * @date 2026-11-18
 */
async function abrirModalWorklist(item) {
    const sedeIdActual =
        busqueda.value.sede_id ||
        sessionStorage.getItem("ST-sede") ||
        localStorage.getItem("ST-sede");

    const pac = item.paciente || {};
    const nombreCompleto = formatearNombrePaciente(pac, "Paciente");

    const productosLista =
        Array.isArray(item.productos) && item.productos.length > 0
            ? item.productos
            : [
                  {
                      ecografia_producto_id: item.ecografia_producto_id || null,
                      producto_id: item.producto_id || null,
                      cod_cups: item.cod_cups || item.CodProducto || "",
                      nom_produc: item.nom_produc || "Ecografía",
                  },
              ];
    const primerProd = productosLista[0];

    worklistData.value = {
        pacienteId: pac.id || item.paciente_id || null,
        pacienteNombre: nombreCompleto || "Paciente",
        numDocu: pac.num_docu || "",
        atencionId: item.atencion_id || "",
        nomProduc: item.nom_produc || "Ecografía",
        ecografiaId: item.id || null,
        ecografiaProductoId: primerProd?.ecografia_producto_id || null,
        productos: productosLista,
    };

    worklistForm.value = {
        paciente_id: pac.id || item.paciente_id || null,
        sede_id: sedeIdActual || null,
        producto_id: primerProd?.producto_id || item.producto_id || null,
        accession_no: "",
        modality: "US",
        station_aet: "",
        ecografia_id: item.id || null,
        ecografia_producto_id:
            primerProd?.ecografia_producto_id || item.ecografia_producto_id || null,
        observaciones: "",
    };

    modalWorklistVisible.value = true;

    await Promise.all([generarAccessionSugerido(), cargarDispositivosWorklist(sedeIdActual)]);
}

/**
 * Actualiza el producto_id del formulario Worklist cuando el usuario elige otro estudio de la ecografía agrupada.
 *
 * @returns {void}
 *
 * @author Jhon Javer Lozano Arce
 * @date 2026-12-07
 */
function onWorklistProductoChange() {
    const sel = (worklistData.value.productos || []).find(
        (p) => Number(p.ecografia_producto_id) === Number(worklistForm.value.ecografia_producto_id)
    );
    if (sel) {
        worklistForm.value.producto_id = sel.producto_id;
    }
}

/**
 * Consulta los dispositivos configurados para el módulo de ecografías en la sede activa.
 *
 * @param {number|string} sedeId Identificador de la sede.
 *
 * @returns {Promise<void>}
 *
 * @author Jhon Javer Lozano Arce
 * @date 2026-11-18
 */
async function cargarDispositivosWorklist(sedeId) {
    await cargarDispositivosWorklistComposable(sedeId);
    worklistForm.value.station_aet = resolverStationAet(worklistForm.value.station_aet);
}

/**
 * Genera el Accession Number sugerido para la modalidad de ecografía (US).
 *
 * @returns {Promise<void>}
 *
 * @author Jhon Javer Lozano Arce
 * @date 2026-11-18
 */
async function generarAccessionSugerido() {
    try {
        const idSede =
            worklistForm.value.sede_id ||
            sessionStorage.getItem("ST-sede") ||
            localStorage.getItem("ST-sede");

        const res = await axios.get("/api/pacientes/accession-sugerido", {
            params: { sede_id: idSede, modality: "US" },
        });

        if (res.data?.data?.accession_no) {
            worklistForm.value.accession_no = res.data.data.accession_no;
        }
    } catch {
        const hoy = new Date().toISOString().slice(0, 10).replace(/-/g, "");
        worklistForm.value.accession_no = `US-${hoy}-0001`;
    }
}

/**
 * Cierra el modal de envío a Worklist.
 *
 * @returns {void}
 *
 * @author Jhon Javer Lozano Arce
 * @date 2026-11-18
 */
function cerrarModalWorklist() {
    modalWorklistVisible.value = false;
}

/**
 * Confirma el envío de la orden de ecografía a la Modality Worklist DICOM de la sede.
 *
 * @returns {Promise<void>}
 *
 * @author Jhon Javer Lozano Arce
 * @date 2026-11-18
 */
async function confirmarEnvioWorklist() {
    if (loadingWorklist.value) return;
    loadingWorklist.value = true;

    try {
        const payload = {
            paciente_id: worklistForm.value.paciente_id,
            sede_id: worklistForm.value.sede_id,
            producto_id: worklistForm.value.producto_id,
            accession_no: worklistForm.value.accession_no,
            modality: "US",
            station_aet: worklistForm.value.station_aet,
            ecografia_id: worklistForm.value.ecografia_id,
            ecografia_producto_id: worklistForm.value.ecografia_producto_id || null,
            observaciones: worklistForm.value.observaciones || null,
        };

        const res = await axios.post("/api/pacientes/enviar-worklist", payload);

        if (res.data?.data && worklistForm.value.ecografia_id) {
            registros.value.forEach((r) => {
                if (Number(r.id) === Number(worklistForm.value.ecografia_id)) {
                    r.orden_worklist = res.data.data;
                    if (Array.isArray(r.productos)) {
                        const prodTarget = r.productos.find(
                            (p) =>
                                Number(p.ecografia_producto_id) ===
                                Number(worklistForm.value.ecografia_producto_id)
                        );
                        if (prodTarget) {
                            prodTarget.orden_worklist = res.data.data;
                        }
                    }
                }
            });
        }

        toastMessage({
            heading: "¡Enviado a Worklist!",
            text:
                res.data?.message ||
                "Paciente y procedimiento cargados en la consola del ecógrafo exitosamente.",
            icon: "success",
        });

        cerrarModalWorklist();
    } catch (err) {
        toastMessage({
            heading: "Error en Worklist",
            text:
                err.response?.data?.message ||
                "No fue posible enviar la orden a la consola del ecógrafo. Verifique la conexión con el PACS.",
            icon: "error",
        });
    } finally {
        loadingWorklist.value = false;
    }
}

/**
 * Consulta la lista de tipos de recaudo activos configurados en el sistema.
 *
 * @returns {Promise<void>}
 *
 * @author Jhon Javer Lozano Arce
 * @date 2026-11-30
 */
async function listarTiposRecaudo() {
    try {
        const res = await axios.get("/api/config-tipos-recaudo/listar/activos");
        tiposRecaudo.value = res.data?.data || res.data || [];
    } catch {
        tiposRecaudo.value = [];
    }
}

/**
 * Abre el modal para cambiar la forma de recaudo de una ecografía admisionada.
 *
 * @param {Object} item Registro de la ecografía seleccionada.
 *
 * @author Jhon Javer Lozano Arce
 * @date 2026-11-30
 */
function abrirModalCambiarRecaudo(item) {
    if (!item?.id) return;
    const nombrePac = formatearNombrePaciente(
        item.paciente || {
            nombres: item.PrimerNombre,
            seg_nom: item.SegundoNombre,
            pri_ape: item.PrimerApellido,
            seg_ape: item.SegundoApellido,
        },
        "Paciente"
    );
    recaudoData.value = {
        id: item.id,
        pacienteNombre: nombrePac || "Paciente",
        numDocu: String(item.paciente?.num_docu || item.NumDocumento || ""),
        atencionId: String(item.atencion_id || item.IdAtencion || ""),
        nomProduc: item.nom_produc || item.NomProducto || "",
        tipoRecaudoActualId: item.tipo_recaudo_id || item.tipo_recaudo?.id || 1,
    };
    recaudoForm.value.tipo_recaudo_id = recaudoData.value.tipoRecaudoActualId;
    modalRecaudoVisible.value = true;
}

/**
 * Cierra el modal de cambio de forma de recaudo y limpia el formulario.
 *
 * @author Jhon Javer Lozano Arce
 * @date 2026-11-30
 */
function cerrarModalRecaudo() {
    modalRecaudoVisible.value = false;
    recaudoForm.value.tipo_recaudo_id = "";
}

/**
 * Guarda la nueva forma de recaudo para la ecografía admisionada.
 *
 * @returns {Promise<void>}
 *
 * @author Jhon Javer Lozano Arce
 * @date 2026-11-30
 */
async function guardarCambioRecaudo() {
    if (!recaudoData.value.id || !recaudoForm.value.tipo_recaudo_id) return;
    try {
        isActualizandoRecaudo.value = true;
        const res = await axios.post(`/api/ecografia-cambiar-recaudo/${recaudoData.value.id}`, {
            tipo_recaudo_id: recaudoForm.value.tipo_recaudo_id,
        });

        const ecoActualizada = res.data?.data;
        const idx = registros.value.findIndex((r) => r.id === recaudoData.value.id);
        if (idx !== -1 && ecoActualizada) {
            registros.value[idx].tipo_recaudo_id = ecoActualizada.tipo_recaudo_id;
            registros.value[idx].tipo_recaudo =
                ecoActualizada.tipo_recaudo || ecoActualizada.tipoRecaudo;
            registros.value[idx].tipoRecaudo =
                ecoActualizada.tipoRecaudo || ecoActualizada.tipo_recaudo;
        }

        toastMessage({
            heading: "Éxito",
            text: res.data?.message || "Forma de recaudo actualizada correctamente.",
            icon: "success",
        });

        cerrarModalRecaudo();
        safeDestroyDataTable(dt.value || "#tablaEcografiasAdmisionadas");
        safeInitDataTableCustom(dt.value || "#tablaEcografiasAdmisionadas");
    } catch (error) {
        toastMessage({
            heading: "Error",
            text: error.response?.data?.message || "No fue posible actualizar la forma de recaudo.",
            icon: "error",
        });
    } finally {
        isActualizandoRecaudo.value = false;
    }
}

/**
 * Consulta los usuarios activos con rol de médico habilitados para el módulo de ecografías.
 *
 * @returns {Promise<void>}
 *
 * @author Jhon Javer Lozano Arce
 * @date 2026-12-01
 */
async function listarMedicos() {
    try {
        loadingMedicos.value = true;
        const res = await axios.get("/api/user.listarUsuarios/Medico/2");
        medicos.value = res.data?.data || [];
    } catch {
        medicos.value = [];
    } finally {
        loadingMedicos.value = false;
    }
}

/**
 * Abre el cajón lateral para reasignar el médico lector de una ecografía en proceso.
 *
 * @param {Object} item Registro de la tabla de ecografías admisionadas.
 *
 * @author Jhon Javer Lozano Arce
 * @date 2026-12-01
 */
async function abrirDrawerReasignarMedico(item) {
    if (!item?.id) return;
    if (!medicos.value.length) {
        await listarMedicos();
    }

    const nombrePac = formatearNombrePaciente(
        item.paciente || {
            nombres: item.PrimerNombre,
            seg_nom: item.SegundoNombre,
            pri_ape: item.PrimerApellido,
            seg_ape: item.SegundoApellido,
        },
        "Paciente"
    );

    reasignarData.value = {
        id: item.id,
        pacienteNombre: nombrePac || "Paciente",
        numDocu: String(item.paciente?.num_docu || item.NumDocumento || ""),
        atencionId: String(item.atencion_id || item.IdAtencion || ""),
        nomProduc: item.nom_produc || item.NomProducto || "",
        medicoActualId: item.medico_id || item.medico?.id || null,
        medicoActualNombre: item.medico?.name || "Sin asignar",
    };
    reasignarForm.value = {
        medico_id: "",
        motivo: "",
    };
    erroresReasignar.value = {};
    drawerReasignarVisible.value = true;
}

/**
 * Cierra el cajón lateral de reasignación de médico y limpia su estado.
 *
 * @author Jhon Javer Lozano Arce
 * @date 2026-12-01
 */
function cerrarDrawerReasignar() {
    if (isReasignandoMedico.value) return;
    drawerReasignarVisible.value = false;
    erroresReasignar.value = {};
    reasignarForm.value = { medico_id: "", motivo: "" };
}

/**
 * Envía al backend la reasignación del estudio hacia el nuevo médico y actualiza la tabla local.
 *
 * @returns {Promise<void>}
 *
 * @author Jhon Javer Lozano Arce
 * @date 2026-12-01
 */
async function guardarReasignacionMedico() {
    if (!reasignarData.value.id || !reasignarForm.value.medico_id) return;
    if (Number(reasignarForm.value.medico_id) === Number(reasignarData.value.medicoActualId)) {
        toastMessage({
            heading: "Atención",
            text: "Seleccione un médico diferente al asignado actualmente.",
            icon: "warning",
        });
        return;
    }

    try {
        isReasignandoMedico.value = true;
        erroresReasignar.value = {};
        const res = await axios.post(`/api/ecografia-reasignar-medico/${reasignarData.value.id}`, {
            medico_id: Number(reasignarForm.value.medico_id),
            motivo: reasignarForm.value.motivo || null,
        });

        const ecoActualizada = res.data?.data;
        const ecoIdReasignada = Number(reasignarData.value.id);
        let itemReasignado = null;

        if (ecoActualizada) {
            safeDestroyDataTable(dt.value || "#tablaEcografiasAdmisionadas");
            registros.value.forEach((r) => {
                if (Number(r.id) === ecoIdReasignada) {
                    r.medico_id = ecoActualizada.medico_id;
                    r.medico = ecoActualizada.medico || r.medico;
                    r.orden_worklist = null;
                    itemReasignado = r;
                }
            });
            safeInitDataTableCustom(dt.value || "#tablaEcografiasAdmisionadas");
        } else {
            itemReasignado = registros.value.find((r) => Number(r.id) === ecoIdReasignada) || null;
        }

        toastMessage({
            heading: "Éxito",
            text: res.data?.message || "Médico reasignado correctamente.",
            icon: "success",
        });

        isReasignandoMedico.value = false;
        cerrarDrawerReasignar();

        if (itemReasignado) {
            await nextTick();
            await abrirModalWorklist(itemReasignado);
        }
    } catch (error) {
        erroresReasignar.value = error.response?.data?.errors || error.response?.data?.data || {};
        toastMessage({
            heading: "Error",
            text:
                error.response?.data?.message ||
                "No fue posible reasignar la ecografía al médico seleccionado.",
            icon: "error",
        });
    } finally {
        isReasignandoMedico.value = false;
    }
}

/**
 * Hook de ciclo de vida que inicializa la sede y sincroniza los eventos globales al montar el componente.
 *
 * @returns {void}
 *
 * @author Jhon Javer Lozano Arce
 *
 * @date 2025-11-18
 */
onMounted(async () => {
    try {
        sessionStorage.removeItem("lidiag_filters_ecografias_admisionadas");
        sessionStorage.removeItem("lidiag_filters_ecografias_admisionadas_visible");
    } catch {
        // best-effort
    }
    await initSede();
    await listarTiposRecaudo();
    await listarMedicos();
    emitter.on("sedeSeleccionada", onSedeSeleccionada);
    emitter.on("medicoSeleccionado", onMedicoSeleccionado);
});

onBeforeUnmount(() => {
    emitter.off("sedeSeleccionada", onSedeSeleccionada);
    emitter.off("medicoSeleccionado", onMedicoSeleccionado);
});
</script>
<style scoped>
.sidebar-backdrop {
    position: fixed;
    top: 0;
    left: 0;
    width: 100vw;
    height: 100vh;
    background: rgba(0, 0, 0, 0.5);
    z-index: 1090;
    cursor: pointer;
}

.fade-enter-active,
.fade-leave-active {
    transition: opacity 0.25s ease;
}

.fade-enter-from,
.fade-leave-to {
    opacity: 0;
}

.right-sidebar {
    position: fixed;
    right: -80%;
    width: 80%;
    display: none;
    z-index: 1100;
    background: #ffffff;
    top: 0px;
    padding-bottom: 20px;
    height: 100%;
    -webkit-box-shadow: 5px 1px 40px rgba(0, 0, 0, 0.1);
    box-shadow: 5px 1px 40px rgba(0, 0, 0, 0.1);
    -webkit-transition: all 0.3s ease;
    -o-transition: all 0.3s ease;
    transition: all 0.3s ease;
    overflow-y: auto;
}

.right-sidebar-sm {
    right: -500px;
    width: 480px;
    max-width: 95%;
}

@media (max-width: 767px) {
    .right-sidebar,
    .right-sidebar-sm {
        right: -100%;
        width: 100%;
        max-width: 100%;
    }
}

.shw-rside {
    right: 0px;
    width: 80%;
    display: block;
}

.right-sidebar-sm.shw-rside {
    right: 0px !important;
    width: 480px;
    max-width: 95%;
    display: block;
}

@media (max-width: 767px) {
    .shw-rside,
    .right-sidebar-sm.shw-rside {
        width: 100% !important;
        max-width: 100% !important;
    }
}

.audio {
    width: 50px;
    height: 5px;
}

.breadcrumb-btn {
    vertical-align: baseline;
}

/* ============================================================== */
/* Estilos compactos para tabla de ecografías admisionadas        */
/* ============================================================== */
.table-custom-compact {
    font-size: 13px;
    margin-bottom: 0;
}

.table-custom-compact thead th {
    background-color: #f8fafc;
    color: #495057;
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    padding: 10px 8px !important;
    vertical-align: middle !important;
    border-bottom: 2px solid #e9ecef;
}

.table-custom-compact tbody td {
    padding: 8px 8px !important;
    vertical-align: middle !important;
}

.paciente-nombre {
    font-size: 13px;
    line-height: 1.25;
    color: #2b3035;
}

:global(body.theme-dark) .paciente-nombre,
:global(html.theme-dark) .paciente-nombre {
    color: #ffffff !important;
}

.examen-titulo {
    font-size: 12.5px;
    line-height: 1.3;
    max-width: 210px;
    word-break: break-word;
    color: #1a202c;
}

.acciones-grid {
    display: inline-flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 4px;
    max-width: 76px;
}

:global(body.theme-dark) .examen-titulo,
:global(html.theme-dark) .examen-titulo {
    color: #f1f5f9 !important;
}

.table-hover tbody tr:hover {
    background-color: #f1f7ff;
}

:global(body.theme-dark) .table-hover tbody tr:hover {
    background-color: rgba(56, 189, 248, 0.08) !important;
}
</style>
