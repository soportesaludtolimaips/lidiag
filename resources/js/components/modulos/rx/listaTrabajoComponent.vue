<template>
    <div>
        <!-- ============================================================== -->
        <!-- Bread crumb and right sidebar toggle -->
        <!-- ============================================================== -->
        <div class="row page-titles">
            <div class="col-md-5 align-self-center">
                <h3 class="text-themecolor">Rayos X</h3>
                <ol class="breadcrumb">
                    <li class="breadcrumb-item">
                        <button type="button" class="btn btn-link p-0 breadcrumb-btn">
                            Inicio
                        </button>
                    </li>
                    <li class="breadcrumb-item">
                        <button type="button" class="btn btn-link p-0 breadcrumb-btn">
                            Rayos X
                        </button>
                    </li>
                    <li class="breadcrumb-item active">Admisionar Paciente</li>
                </ol>
            </div>
            <div class="col-md-7 align-self-center text-right d-none d-md-block">
                <button
                    type="button"
                    class="btn btn-primary waves-effect waves-light m-r-5"
                    @click="abrirAdmisionDirecta('PARTICULAR')"
                    title="Admisionar paciente particular directamente sin requerir atención previa de SAHI"
                >
                    <i class="fa fa-user-plus mr-1"></i>
                    + Particular
                </button>
                <button
                    type="button"
                    class="btn btn-warning text-white waves-effect waves-light m-r-5"
                    @click="abrirAdmisionDirecta('CORTESIA')"
                    title="Admisionar paciente de cortesía directamente sin requerir atención previa de SAHI"
                >
                    <i class="fa fa-gift mr-1"></i>
                    + Cortesía
                </button>
                <button
                    type="button"
                    class="btn btn-info waves-effect waves-light"
                    @click="listarAtenciones()"
                    :disabled="isBuscandoAtenciones"
                    title="Actualizar listado de atenciones"
                >
                    <i
                        class="fa mr-1"
                        :class="isBuscandoAtenciones ? 'fa-spinner fa-spin' : 'fa-refresh'"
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
                        <h4 class="card-title text-themecolor">
                            <i class="fa fa-filter"></i> Filtros para búsqueda de atención
                        </h4>
                        <search>
                            <form action="#" @submit.prevent="listarAtenciones()">
                                <div class="form-body">
                                    <div class="row p-t-2">
                                        <div class="col-md-4">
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
                                                    autocorrect="off"
                                                    autocapitalize="none"
                                                    spellcheck="false"
                                                    @keydown.enter="onEnterBusqueda($event)"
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
                                                />
                                            </div>
                                        </div>
                                    </div>

                                    <div class="form-actions mt-3">
                                        <button
                                            type="button"
                                            class="btn btn-success waves-effect waves-light m-r-5"
                                            @click="listarAtenciones()"
                                            :disabled="isBuscandoAtenciones"
                                        >
                                            <i
                                                class="fa mr-1"
                                                :class="
                                                    isBuscandoAtenciones
                                                        ? 'fa-spinner fa-spin'
                                                        : 'fa-search'
                                                "
                                            ></i>
                                            {{ isBuscandoAtenciones ? "Buscando..." : "Buscar" }}
                                        </button>

                                        <button
                                            type="button"
                                            class="btn btn-inverse waves-effect waves-light"
                                            @click="btnLimpiar()"
                                            :disabled="isBuscandoAtenciones || isGuardandoAdmision"
                                        >
                                            <i class="fa fa-refresh mr-1"></i> Limpiar
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </search>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <h4 class="card-title" id="headingTablaAdmisionesRx">
                            Listado de atenciones disponibles (Rayos X)
                        </h4>
                        <h6 class="card-subtitle text-info">
                            Últimas atenciones de SAHI para admisión y envío a la Worklist de Rayos
                            X.
                        </h6>
                        <table-skeleton-loader
                            :visible="isBuscandoAtenciones"
                            :rows="6"
                            :columns="8"
                        />
                        <empty-state-component
                            v-if="!isBuscandoAtenciones && registros.length === 0"
                            icon="fa fa-heartbeat"
                            title="No hay atenciones para mostrar"
                            description="No se encontraron atenciones con los criterios de búsqueda seleccionados."
                            action-text="Limpiar filtros"
                            action-icon="fa fa-refresh"
                            @action="btnLimpiar()"
                        />
                        <div
                            class="table-responsive"
                            v-show="!isBuscandoAtenciones && registros.length > 0"
                            tabindex="0"
                            role="region"
                            aria-labelledby="headingTablaAdmisionesRx"
                        >
                            <table
                                id="tablaAdmisionesRx"
                                ref="dt"
                                class="table table-hover table-bordered table-custom-compact"
                                cellspacing="0"
                                width="100%"
                            >
                                <thead class="thead-light">
                                    <tr>
                                        <th scope="col" style="width: 10%">Fecha / Ingreso</th>
                                        <th scope="col" style="width: 18%">Paciente</th>
                                        <th scope="col" style="width: 24%">
                                            Examen / Procedimiento
                                        </th>
                                        <th scope="col" style="width: 6%" class="text-center">
                                            Cant.
                                        </th>
                                        <th scope="col" style="width: 18%">Aseguramiento / EPS</th>
                                        <th scope="col" style="width: 12%">Ubicación & Cama</th>
                                        <th scope="col" style="width: 6%" class="text-center">
                                            Estado
                                        </th>
                                        <th scope="col" style="width: 6%" class="text-center">
                                            Acciones
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="(item, index) in registros"
                                        :key="
                                            item.IdAtencion
                                                ? `${item.IdAtencion}-${item.IdProducto || index}`
                                                : index
                                        "
                                    >
                                        <!-- 1. Fecha / Ingreso -->
                                        <td class="align-middle">
                                            <div
                                                class="font-weight-bold text-dark"
                                                style="font-size: 13px"
                                            >
                                                <i class="fa fa-calendar-o text-muted mr-1"></i>
                                                {{ formatearFecha(item.FecIngreso) }}
                                            </div>
                                            <small
                                                class="text-muted d-block"
                                                style="font-size: 11px"
                                            >
                                                <i class="fa fa-clock-o mr-1"></i>
                                                {{ formatearHora(item.FecIngreso) }}
                                            </small>
                                            <small
                                                v-if="item.IdAtencion"
                                                class="badge badge-light border text-muted mt-1"
                                                style="font-size: 10px"
                                            >
                                                Aten: {{ item.IdAtencion }}
                                            </small>
                                        </td>

                                        <!-- 2. Paciente + Documento -->
                                        <td class="align-middle">
                                            <div class="paciente-nombre font-weight-bold text-dark">
                                                {{ item.PrimerNombre }} {{ item.SegundoNombre }}
                                                {{ item.PrimerApellido }} {{ item.SegundoApellido }}
                                            </div>
                                            <div
                                                class="text-primary mt-1"
                                                style="font-size: 12px; font-weight: 600"
                                            >
                                                <i class="fa fa-id-card-o mr-1"></i>
                                                {{ item.NumDocumento }}
                                                <span
                                                    v-if="item.IdSexo"
                                                    class="badge badge-light border ml-1 text-dark"
                                                    style="font-size: 10px"
                                                >
                                                    {{ item.IdSexo }}
                                                </span>
                                            </div>
                                        </td>

                                        <!-- 3. Examen / Procedimiento + Valor -->
                                        <td class="align-middle">
                                            <div
                                                class="examen-titulo font-weight-bold text-dark"
                                                :title="item.NomProducto"
                                            >
                                                {{ item.NomProducto }}
                                            </div>
                                            <div class="mt-1 d-flex flex-wrap align-items-center">
                                                <span
                                                    class="badge badge-light border text-muted mr-2"
                                                    style="font-size: 11px"
                                                >
                                                    Valor: ${{
                                                        formatoMoneda(calcularValorTotal(item))
                                                    }}
                                                </span>
                                                <small
                                                    v-if="item.CodProducto"
                                                    class="text-muted mr-2"
                                                    style="font-size: 11px"
                                                >
                                                    Cód: {{ item.CodProducto }}
                                                </small>
                                                <span
                                                    v-if="item.es_modulo_rx"
                                                    class="badge badge-info"
                                                    style="font-size: 10px"
                                                >
                                                    Rayos X
                                                </span>
                                            </div>
                                        </td>

                                        <!-- 4. Cantidad -->
                                        <td
                                            class="text-center align-middle font-weight-bold"
                                            style="font-size: 13px"
                                        >
                                            {{ formatearCantidad(item.Cantidad) }}
                                        </td>

                                        <!-- 5. Aseguramiento / EPS + Contrato + Plan -->
                                        <td class="align-middle">
                                            <div
                                                class="font-weight-bold text-dark text-truncate"
                                                style="max-width: 220px"
                                                :title="item.NomTercero || 'Particular / Directo'"
                                            >
                                                {{ item.NomTercero || "Sin Administradora" }}
                                            </div>
                                            <div
                                                v-if="item.DesContrato || item.DesPlan"
                                                class="small text-muted mt-1"
                                                style="font-size: 11px; line-height: 1.3"
                                            >
                                                <div
                                                    v-if="item.DesContrato"
                                                    class="text-truncate"
                                                    style="max-width: 220px"
                                                    :title="'Contrato: ' + item.DesContrato"
                                                >
                                                    <strong>C:</strong> {{ item.DesContrato }}
                                                </div>
                                                <div
                                                    v-if="item.DesPlan"
                                                    class="text-truncate"
                                                    style="max-width: 220px"
                                                    :title="'Plan: ' + item.DesPlan"
                                                >
                                                    <strong>P:</strong> {{ item.DesPlan }}
                                                </div>
                                            </div>
                                        </td>

                                        <!-- 6. Ubicación & Cama + Ordenó -->
                                        <td class="align-middle">
                                            <div
                                                class="text-truncate"
                                                style="max-width: 140px"
                                                :title="
                                                    item.NomUbicacion ||
                                                    item.ubicacion ||
                                                    'Sin ubicación'
                                                "
                                            >
                                                <i class="fa fa-hospital-o text-muted mr-1"></i>
                                                <span style="font-size: 12px">{{
                                                    item.NomUbicacion ||
                                                    item.ubicacion ||
                                                    "Sin ubicación"
                                                }}</span>
                                            </div>
                                            <div class="mt-1">
                                                <span
                                                    v-if="item.Cama || item.cama"
                                                    class="badge badge-light border text-dark font-weight-bold"
                                                    style="font-size: 10px"
                                                >
                                                    Cama: {{ item.Cama || item.cama }}
                                                </span>
                                                <span
                                                    v-else
                                                    class="text-muted font-italic"
                                                    style="font-size: 10px"
                                                >
                                                    Sin cama
                                                </span>
                                            </div>
                                            <div
                                                v-if="item.quien_ordeno"
                                                class="small text-muted mt-1 text-truncate"
                                                style="max-width: 140px; font-size: 10px"
                                                :title="'Ordenó: ' + item.quien_ordeno"
                                            >
                                                <i class="fa fa-user-md text-info mr-1"></i>
                                                {{ item.quien_ordeno }}
                                            </div>
                                        </td>

                                        <!-- 7. Estado -->
                                        <td class="text-center align-middle">
                                            <span
                                                class="badge"
                                                :class="{
                                                    'badge-info':
                                                        item.estado_admision === 'ADMISIONADO',
                                                    'badge-warning text-white':
                                                        item.estado_admision === 'TOMANDO ESTUDIO',
                                                    'badge-primary':
                                                        item.estado_admision ===
                                                        'PENDIENTE LECTURA',
                                                    'badge-success':
                                                        item.estado_admision === 'ASIGNADO',
                                                    'badge-secondary': !item.estado_admision,
                                                }"
                                            >
                                                {{ item.estado_admision || "DISPONIBLE" }}
                                            </span>
                                            <div
                                                v-if="
                                                    item.orden_worklist &&
                                                    item.orden_worklist.estado === 'PENDIENTE'
                                                "
                                                class="mt-1"
                                            >
                                                <span
                                                    class="badge badge-primary"
                                                    :title="`En lista de trabajo (${item.orden_worklist.station_aet || 'Equipo RX'}) - Acc: ${item.orden_worklist.accession_no}`"
                                                >
                                                    <i class="fa fa-television"></i>
                                                    {{
                                                        item.orden_worklist.station_aet ||
                                                        "Worklist"
                                                    }}
                                                </span>
                                            </div>
                                        </td>

                                        <!-- 8. Acciones -->
                                        <td class="text-center align-middle text-nowrap">
                                            <button
                                                v-if="
                                                    item.orden_worklist &&
                                                    item.orden_worklist.estado === 'PENDIENTE'
                                                "
                                                type="button"
                                                class="btn waves-effect waves-light btn-rounded btn-outline-danger btn-sm mr-1"
                                                @click="retirarDeWorklist(item)"
                                                :title="`Retirar de Worklist (${item.orden_worklist.station_aet || 'Equipo RX'})`"
                                                :aria-label="`Retirar orden ${item.orden_worklist.accession_no} de la Worklist`"
                                            >
                                                <i class="fa fa-times"></i>
                                            </button>

                                            <button
                                                type="button"
                                                class="btn waves-effect waves-light btn-rounded btn-outline-primary btn-sm mr-1"
                                                @click="mostrarRegistro(item)"
                                                title="Admisionar paciente para Rayos X"
                                                :aria-label="`Admisionar al paciente ${item.PrimerNombre} ${item.PrimerApellido}`"
                                            >
                                                <i class="fa fa-check"></i>
                                            </button>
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

        <!-- ============================================================== -->
        <!-- Right sidebar (Drawer nativo AdminWrap) -->
        <!-- ============================================================== -->
        <transition name="fade">
            <div
                v-if="sidebarVisible"
                class="sidebar-backdrop"
                @click="cerrarSidebar()"
                aria-hidden="true"
            ></div>
        </transition>

        <div
            id="drawerAdmisionarRx"
            class="right-sidebar sidebar-scroll"
            :class="{ 'shw-rside': sidebarVisible }"
            role="dialog"
            aria-labelledby="tituloModalDrawer"
        >
            <div class="slimscrollright">
                <div class="rpanel-title">
                    <span id="tituloModalDrawer">{{ tituloModal }}</span>
                    <button
                        type="button"
                        class="right-side-toggle"
                        @click="cerrarSidebar()"
                        aria-label="Cerrar panel"
                    >
                        <i class="ti-close" id="btnCerrarModalForm"></i>
                    </button>
                </div>
                <div class="r-panel-body">
                    <form action="#" @submit.prevent="guardarRegistro()">
                        <div class="card-body p-0">
                            <!-- Contexto Clínico de SAHI si proviene de atención -->
                            <div
                                v-if="
                                    registro.atencion_id ||
                                    registro.admin_salud ||
                                    registro.quien_ordeno
                                "
                                class="card bg-light border p-3 mb-3"
                            >
                                <h6 class="font-weight-bold text-dark mb-2">
                                    <i class="fa fa-hospital-o text-info mr-1"></i> Contexto
                                    Asistencial (SAHI)
                                </h6>
                                <div class="row">
                                    <div class="col-md-4" v-if="registro.atencion_id">
                                        <strong># Atención:</strong>
                                        <div class="text-primary font-weight-bold">
                                            {{ registro.atencion_id }}
                                        </div>
                                    </div>
                                    <div class="col-md-8" v-if="registro.admin_salud">
                                        <strong>Asegurador / EPS:</strong>
                                        <div class="text-dark">
                                            {{ registro.admin_salud }}
                                        </div>
                                    </div>
                                    <div
                                        class="col-md-6 mt-2"
                                        v-if="registro.contrato || registro.plan"
                                    >
                                        <strong>Contrato / Plan:</strong>
                                        <div class="text-dark small">
                                            {{ registro.contrato }}
                                            {{ registro.plan ? "— " + registro.plan : "" }}
                                        </div>
                                    </div>
                                    <div class="col-md-6 mt-2" v-if="registro.quien_ordeno">
                                        <strong>Médico que ordenó:</strong>
                                        <div class="text-dark small">
                                            {{ registro.quien_ordeno }}
                                        </div>
                                    </div>
                                    <div class="col-md-6 mt-2" v-if="registro.ubicacion">
                                        <strong>Ubicación:</strong>
                                        <div class="text-dark small">
                                            {{ registro.ubicacion }}
                                        </div>
                                    </div>
                                    <div class="col-md-6 mt-2" v-if="registro.cama">
                                        <strong>Cama:</strong>
                                        <div class="text-dark small">
                                            {{ registro.cama }}
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Datos del Paciente -->
                            <h5 class="card-title text-info">
                                <i class="fa fa-user"></i> Datos del Paciente
                            </h5>
                            <hr />

                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label
                                            class="control-label font-weight-bold"
                                            for="rx_tipo_doc"
                                            >Tipo documento</label
                                        >
                                        <select
                                            id="rx_tipo_doc"
                                            v-model="registro.tipo_documento_id"
                                            class="form-control"
                                        >
                                            <option value="">-- Seleccionar --</option>
                                            <option
                                                v-for="td in tipoDocumentos"
                                                :key="td.id"
                                                :value="td.id"
                                            >
                                                {{ td.codigo }} — {{ td.tipo_documento }}
                                            </option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label
                                            class="control-label font-weight-bold"
                                            for="rx_num_docu"
                                            ># Documento <span class="text-danger">*</span></label
                                        >
                                        <input
                                            type="text"
                                            id="rx_num_docu"
                                            v-model="registro.num_docu"
                                            class="form-control"
                                            placeholder="# Documento"
                                            required
                                        />
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label
                                            class="control-label font-weight-bold"
                                            for="rx_nombres"
                                            >Primer Nombre <span class="text-danger">*</span></label
                                        >
                                        <input
                                            type="text"
                                            id="rx_nombres"
                                            v-model="registro.nombres"
                                            class="form-control"
                                            placeholder="Primer nombre"
                                            required
                                        />
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label class="control-label" for="rx_seg_nom"
                                            >Segundo Nombre</label
                                        >
                                        <input
                                            type="text"
                                            id="rx_seg_nom"
                                            v-model="registro.seg_nom"
                                            class="form-control"
                                            placeholder="Segundo nombre"
                                        />
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label
                                            class="control-label font-weight-bold"
                                            for="rx_pri_ape"
                                            >Primer Apellido
                                            <span class="text-danger">*</span></label
                                        >
                                        <input
                                            type="text"
                                            id="rx_pri_ape"
                                            v-model="registro.pri_ape"
                                            class="form-control"
                                            placeholder="Primer apellido"
                                            required
                                        />
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label class="control-label" for="rx_seg_ape"
                                            >Segundo Apellido</label
                                        >
                                        <input
                                            type="text"
                                            id="rx_seg_ape"
                                            v-model="registro.seg_ape"
                                            class="form-control"
                                            placeholder="Segundo apellido"
                                        />
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label class="control-label font-weight-bold" for="rx_sexo"
                                            >Género / Sexo <span class="text-danger">*</span></label
                                        >
                                        <select
                                            id="rx_sexo"
                                            v-model="registro.sexo"
                                            class="form-control"
                                            required
                                        >
                                            <option value="">—</option>
                                            <option value="M">Masculino (M)</option>
                                            <option value="F">Femenino (F)</option>
                                            <option value="O">Otro (O)</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-8">
                                    <div class="form-group">
                                        <label class="control-label" for="rx_fec_naci"
                                            >Fecha Nacimiento</label
                                        >
                                        <input
                                            type="date"
                                            id="rx_fec_naci"
                                            v-model="registro.fec_naci"
                                            class="form-control"
                                        />
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label class="control-label" for="rx_tel">Teléfono</label>
                                        <input
                                            type="text"
                                            id="rx_tel"
                                            v-model="registro.tel"
                                            class="form-control"
                                            placeholder="Teléfono"
                                        />
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label class="control-label" for="rx_direccion"
                                            >Dirección</label
                                        >
                                        <input
                                            type="text"
                                            id="rx_direccion"
                                            v-model="registro.direccion"
                                            class="form-control"
                                            placeholder="Dirección"
                                        />
                                    </div>
                                </div>
                            </div>

                            <!-- Procedimiento de Rayos X -->
                            <h5 class="card-title text-info mt-3">
                                <i class="fa fa-desktop"></i> Equipo / Dispositivo Worklist
                            </h5>
                            <hr />

                            <div class="form-group">
                                <label
                                    class="control-label font-weight-bold"
                                    for="rx_dispositivo_sel"
                                >
                                    Dispositivo de Rayos X <span class="text-danger">*</span>
                                </label>
                                <div v-if="loadingDispositivos" class="py-2 text-muted">
                                    <i class="fa fa-spinner fa-spin mr-1"></i> Cargando equipos...
                                </div>
                                <select
                                    v-else
                                    id="rx_dispositivo_sel"
                                    v-model="registro.station_aet"
                                    class="form-control"
                                    required
                                >
                                    <option value="" disabled>-- Seleccione Dispositivo --</option>
                                    <option
                                        v-for="disp in dispositivosWorklist"
                                        :key="disp.aet"
                                        :value="disp.aet"
                                    >
                                        {{ disp.nombre }}
                                    </option>
                                </select>
                            </div>

                            <div class="form-group">
                                <label class="control-label" for="rx_observaciones"
                                    >Observaciones clínicas</label
                                >
                                <textarea
                                    id="rx_observaciones"
                                    v-model="registro.observaciones"
                                    class="form-control"
                                    rows="2"
                                    placeholder="Indicaciones para el tecnólogo o consola..."
                                ></textarea>
                            </div>
                        </div>

                        <div class="form-actions mt-4 text-right">
                            <button
                                type="button"
                                class="btn btn-inverse m-r-5"
                                @click="cerrarSidebar()"
                                :disabled="isGuardandoAdmision"
                            >
                                Cancelar
                            </button>
                            <button
                                type="submit"
                                class="btn btn-success waves-effect waves-light"
                                :disabled="
                                    isGuardandoAdmision ||
                                    !registro.station_aet ||
                                    !registro.num_docu
                                "
                            >
                                <i
                                    class="fa mr-1"
                                    :class="isGuardandoAdmision ? 'fa-spinner fa-spin' : 'fa-check'"
                                ></i>
                                {{ isGuardandoAdmision ? "Procesando..." : "Proceder a Worklist" }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- ============================================================== -->
        <!-- Modal: Enviar a Modality Worklist DICOM -->
        <!-- ============================================================== -->
        <div
            v-if="modalWorklistVisible"
            class="modal-backdrop fade show"
            style="z-index: 1040"
            @click="cerrarModalWorklist()"
        ></div>

        <div
            v-if="modalWorklistVisible"
            class="modal fade show d-block"
            tabindex="-1"
            role="dialog"
            style="z-index: 1050"
            aria-labelledby="tituloModalWl"
        >
            <div class="modal-dialog modal-dialog-centered" role="document">
                <div class="modal-content border-0 shadow-lg">
                    <div class="modal-header bg-info text-white">
                        <h5 class="modal-title font-weight-bold" id="tituloModalWl">
                            <i class="fa fa-television mr-2"></i> Enviar a Modality Worklist (Rayos
                            X)
                        </h5>
                        <button
                            type="button"
                            class="close text-white"
                            @click="cerrarModalWorklist()"
                            :disabled="loadingWorklist"
                            aria-label="Cerrar"
                        >
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="alert alert-info py-2 px-3 mb-3">
                            <div class="font-weight-bold">{{ worklistData.pacienteNombre }}</div>
                            <small>
                                Doc: {{ worklistData.numDocu }}
                                <span
                                    v-if="worklistForm.numero_atencion"
                                    class="ml-2 font-weight-bold"
                                >
                                    | Atención: {{ worklistForm.numero_atencion }}
                                </span>
                            </small>
                        </div>

                        <form action="#" @submit.prevent="confirmarEnvioWorklist()">
                            <div class="form-group">
                                <label class="control-label font-weight-bold" for="wl_producto_sel">
                                    Examen / Procedimiento <span class="text-danger">*</span>
                                </label>
                                <select
                                    id="wl_producto_sel"
                                    v-model="worklistForm.producto_id"
                                    class="form-control"
                                    required
                                >
                                    <option :value="null" disabled>-- Seleccione Examen --</option>
                                    <option
                                        v-for="prod in productosRx"
                                        :key="prod.id"
                                        :value="prod.id"
                                    >
                                        {{ prod.nom_produc }} (CUPS: {{ prod.cod_cups }})
                                    </option>
                                </select>
                            </div>

                            <div class="form-group">
                                <label class="control-label font-weight-bold" for="wl_accession_no">
                                    Accession Number <span class="text-danger">*</span>
                                </label>
                                <div class="input-group">
                                    <input
                                        type="text"
                                        id="wl_accession_no"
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

                            <div class="form-group">
                                <label class="control-label font-weight-bold" for="wl_equipo_sel">
                                    Equipo / Sala de Rayos X de Destino
                                    <span class="text-danger">*</span>
                                </label>
                                <div v-if="loadingDispositivos" class="py-2 text-muted">
                                    <i class="fa fa-spinner fa-spin mr-1"></i> Cargando equipos
                                    configurados...
                                </div>
                                <select
                                    v-else-if="dispositivosWorklist.length > 0"
                                    id="wl_equipo_sel"
                                    v-model="worklistForm.station_aet"
                                    class="form-control"
                                    required
                                >
                                    <option value="" disabled>
                                        -- Seleccione el equipo / sala --
                                    </option>
                                    <option
                                        v-for="disp in dispositivosWorklist"
                                        :key="disp.aet"
                                        :value="disp.aet"
                                    >
                                        {{ disp.nombre }}
                                    </option>
                                </select>
                                <div v-else>
                                    <input
                                        type="text"
                                        id="wl_equipo_sel"
                                        v-model="worklistForm.station_aet"
                                        class="form-control"
                                        placeholder="AE Title del equipo (Ej: RXSALA01, CARESTREAM)"
                                        required
                                    />
                                    <small class="text-warning d-block mt-1">
                                        <i class="fa fa-exclamation-triangle mr-1"></i>
                                        No hay equipos activos registrados en esta sede. Ingrese el
                                        AE Title manualmente.
                                    </small>
                                </div>
                            </div>

                            <div class="form-group mb-0">
                                <label class="control-label" for="wl_observaciones"
                                    >Observaciones para el Tecnólogo</label
                                >
                                <textarea
                                    id="wl_observaciones"
                                    v-model="worklistForm.observaciones"
                                    class="form-control"
                                    rows="2"
                                    placeholder="Indicaciones para la consola o sala de RX..."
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
                            Omitir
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
    </div>
</template>

<script setup>
import { nextTick, onMounted, ref } from "vue";
import { calcularValorTotal, formatearCantidad, formatoMoneda } from "@/helpers/funciones.js";
import { alertError, confirmAction, toastMessage } from "@/helpers/alerts.js";
import { safeDestroyDataTable, safeInitDataTable } from "@/helpers/datatables.js";
import { useSede } from "@/composables/useSede.js";
import { useKeyboardShortcuts } from "@/composables/useKeyboardShortcuts";
import axios from "axios";

const props = defineProps({
    usuarioactual: { type: Object, default: () => ({}) },
    permisos: { type: Array, default: () => [] },
});

const { sedeActual, sedeInterface, establecerSede } = useSede();

const dt = ref(null);
const tituloModal = ref("Admisionar Paciente — Rayos X");

const busqueda = ref({
    sede_id: sedeActual,
    bus_nom_num_docu: "",
    bus_fech_ini: "",
    bus_fecha_fin: "",
});

const registros = ref([]);
const registro = ref({
    paciente_id: "",
    tipo_documento_id: "",
    num_docu: "",
    nombres: "",
    seg_nom: "",
    pri_ape: "",
    seg_ape: "",
    sexo: "",
    fec_naci: "",
    direccion: "",
    tel: "",
    sede_id: sedeActual,
    quien_registro_id: props.usuarioactual.id,
    atencion_id: null,
    tipo_recaudo_id: 1, // 1 = Por Atención, 2 = Particular, 3 = Cortesía
    producto_id: null,
    station_aet: "",
    contrato: null,
    plan: null,
    admin_salud: null,
    quien_ordeno: null,
    ubicacion: "",
    cama: "",
    observaciones: "",
});

const tipoDocumentos = ref([]);
const productosRx = ref([]);
const isBuscandoAtenciones = ref(false);
const isGuardandoAdmision = ref(false);
const sidebarVisible = ref(false);

// Modal de envío a Worklist
const modalWorklistVisible = ref(false);
const loadingWorklist = ref(false);
const loadingDispositivos = ref(false);
const dispositivosWorklist = ref([]);
const worklistData = ref({
    pacienteId: null,
    pacienteNombre: "",
    numDocu: "",
});
const worklistForm = ref({
    paciente_id: null,
    sede_id: null,
    producto_id: null,
    accession_no: "",
    modality: "DX",
    station_aet: "",
    numero_atencion: "",
    atencion: "",
    sexo: "M",
    ubicacion: "",
    cama: "",
    medico_ordena: "",
    observaciones: "",
});

useKeyboardShortcuts({
    onSearch: () => {
        if (!sidebarVisible.value) {
            listarAtenciones();
        }
    },
    onSave: guardarRegistro,
    onEscape: cerrarSidebar,
    isActive: () => true,
    isLoading: isGuardandoAdmision,
});

function onEnterBusqueda(event) {
    if (event.isComposing) return;
    listarAtenciones();
}

function btnLimpiar() {
    busqueda.value.bus_nom_num_docu = "";
    busqueda.value.bus_fech_ini = "";
    busqueda.value.bus_fecha_fin = "";

    safeDestroyDataTable(dt.value || "#tablaAdmisionesRx");
    registros.value = [];
    limpiarFormulario();
}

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

function formatearHora(fecha) {
    if (!fecha) return "";
    try {
        const d = new Date(fecha);
        if (isNaN(d.getTime())) return "";
        let horas = d.getHours();
        const minutos = String(d.getMinutes()).padStart(2, "0");
        const ampm = horas >= 12 ? "PM" : "AM";
        horas = horas % 12;
        horas = horas ? horas : 12;
        return `${String(horas).padStart(2, "0")}:${minutos} ${ampm}`;
    } catch {
        return "";
    }
}

function safeInitDataTableCustom(selector = "#tablaAdmisionesRx") {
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
 * Consulta las últimas 20 atenciones de SAHI con sus productos para Rayos X.
 *
 * @returns {Promise<void>}
 * @author Jhon Javer Lozano Arce
 * @date 2026-11-30
 */
async function listarAtenciones() {
    try {
        isBuscandoAtenciones.value = true;

        const sedeActiva =
            sessionStorage.getItem("ST-sede") ||
            localStorage.getItem("ST-sede") ||
            busqueda.value.sede_id;
        if (sedeActiva) {
            busqueda.value.sede_id = String(sedeActiva);
        }

        const res = await axios.post(
            "/api/interface-sahi-rx/listar/productos/atencion",
            busqueda.value
        );

        if (res.status === 200) {
            safeDestroyDataTable(dt.value || "#tablaAdmisionesRx");
            registros.value = res.data.data || [];

            if (res.data?.message && registros.value.length === 0 && !sedeInterface.value) {
                toastMessage({
                    heading: "Modo Local",
                    text: res.data.message,
                    icon: "info",
                });
            }

            safeInitDataTableCustom(dt.value || "#tablaAdmisionesRx");
        }
    } catch (error) {
        toastMessage({
            heading: "Error",
            text:
                error?.response?.data?.message ||
                "No fue posible consultar las atenciones de SAHI.",
            icon: "error",
        });
    } finally {
        isBuscandoAtenciones.value = false;
    }
}

/**
 * Carga el registro seleccionado en el drawer lateral para admisionar.
 *
 * @param {Object} data Registro de la atención.
 */
function mostrarRegistro(data = {}) {
    tituloModal.value = `Admisionar Paciente: ${data.PrimerNombre || ""} ${data.PrimerApellido || ""}`;

    registro.value.paciente_id = data.paciente_id || "";
    registro.value.num_docu = data.NumDocumento || "";
    registro.value.nombres = data.PrimerNombre || "";
    registro.value.seg_nom = data.SegundoNombre || "";
    registro.value.pri_ape = data.PrimerApellido || "";
    registro.value.seg_ape = data.SegundoApellido || "";

    // Homologación de género (M / F / O)
    const rawSexo = String(data.IdSexo ?? data.sexo ?? "")
        .trim()
        .toUpperCase();
    if (rawSexo === "1" || rawSexo === "M" || rawSexo === "MASCULINO") {
        registro.value.sexo = "M";
    } else if (rawSexo === "2" || rawSexo === "F" || rawSexo === "FEMENINO") {
        registro.value.sexo = "F";
    } else {
        registro.value.sexo = "O";
    }

    registro.value.fec_naci = data.FecNacimiento || "";
    registro.value.direccion = data.DirCasa || "";
    registro.value.tel = data.TelCasa || "";
    registro.value.atencion_id = data.IdAtencion || null;
    registro.value.contrato = data.DesContrato || null;
    registro.value.plan = data.DesPlan || null;
    registro.value.admin_salud = data.NomTercero || null;
    registro.value.quien_ordeno = data.quien_ordeno || null;
    registro.value.ubicacion = data.NomUbicacion || data.ubicacion || "";
    registro.value.cama = data.Cama || data.cama || "";
    registro.value.tipo_recaudo_id = 1;

    // Vincular producto de RX automáticamente si existe en el catálogo local
    if (data.config_producto_id) {
        registro.value.producto_id = data.config_producto_id;
    } else if (data.CodProducto) {
        const prodMatch = productosRx.value.find(
            (p) => String(p.cod_cups).trim() === String(data.CodProducto).trim()
        );
        registro.value.producto_id = prodMatch ? prodMatch.id : null;
    } else {
        registro.value.producto_id = null;
    }

    sidebarVisible.value = true;
}

function abrirAdmisionDirecta(tipo) {
    limpiarFormulario();
    tituloModal.value =
        tipo === "PARTICULAR" ? "Nueva Admisión — Particular" : "Nueva Admisión — Cortesía";
    registro.value.tipo_recaudo_id = tipo === "PARTICULAR" ? 2 : 3;
    sidebarVisible.value = true;
}

function cerrarSidebar() {
    sidebarVisible.value = false;
}

function limpiarFormulario() {
    registro.value.paciente_id = "";
    registro.value.tipo_documento_id = "";
    registro.value.num_docu = "";
    registro.value.nombres = "";
    registro.value.seg_nom = "";
    registro.value.pri_ape = "";
    registro.value.seg_ape = "";
    registro.value.sexo = "";
    registro.value.fec_naci = "";
    registro.value.direccion = "";
    registro.value.tel = "";
    registro.value.atencion_id = null;
    registro.value.producto_id = null;
    registro.value.contrato = null;
    registro.value.plan = null;
    registro.value.admin_salud = null;
    registro.value.quien_ordeno = null;
    registro.value.ubicacion = "";
    registro.value.cama = "";
    registro.value.observaciones = "";
}

/**
 * Valida los datos y abre la confirmación de despacho hacia la Modality Worklist.
 */
async function guardarRegistro() {
    if (!registro.value.num_docu || !registro.value.nombres || !registro.value.pri_ape) {
        toastMessage({
            heading: "Datos Incompletos",
            text: "El número de documento, primer nombre y primer apellido son obligatorios.",
            icon: "warning",
        });
        return;
    }

    if (!registro.value.station_aet) {
        toastMessage({
            heading: "Dispositivo Requerido",
            text: "Debe seleccionar un dispositivo de Rayos X.",
            icon: "warning",
        });
        return;
    }

    cerrarSidebar();
    await prepararModalWorklist(registro.value);
}

/**
 * Prepara los datos del modal de envío a Worklist precargando Accession y equipos de RX.
 */
async function prepararModalWorklist(data) {
    worklistData.value = {
        pacienteId: data.paciente_id || null,
        pacienteNombre:
            `${data.nombres} ${data.seg_nom || ""} ${data.pri_ape} ${data.seg_ape || ""}`.trim(),
        numDocu: data.num_docu,
    };

    worklistForm.value.paciente_id = data.paciente_id || null;
    worklistForm.value.sede_id =
        sessionStorage.getItem("ST-sede") ||
        localStorage.getItem("ST-sede") ||
        busqueda.value.sede_id;
    worklistForm.value.producto_id = data.producto_id;
    worklistForm.value.numero_atencion = data.atencion_id ? String(data.atencion_id) : "";
    worklistForm.value.atencion = data.atencion_id ? String(data.atencion_id) : "";
    worklistForm.value.sexo = data.sexo || "M";
    worklistForm.value.ubicacion = data.ubicacion || "";
    worklistForm.value.cama = data.cama || "";
    worklistForm.value.medico_ordena = data.quien_ordeno || "";
    worklistForm.value.observaciones = data.observaciones || "";
    worklistForm.value.station_aet = data.station_aet || "";
    worklistForm.value.modality = "DX";

    modalWorklistVisible.value = true;

    await Promise.all([generarAccessionSugerido(), cargarEquiposWorklist()]);
}

async function generarAccessionSugerido() {
    try {
        const idSede = worklistForm.value.sede_id || sessionStorage.getItem("ST-sede");
        const res = await axios.get("/api/pacientes/accession-sugerido", {
            params: { sede_id: idSede, modality: "DX" },
        });

        if (res.data?.data?.accession_no) {
            worklistForm.value.accession_no = res.data.data.accession_no;
        }
    } catch {
        const hoy = new Date().toISOString().slice(0, 10).replace(/-/g, "");
        worklistForm.value.accession_no = `RX-${hoy}-0001`;
    }
}

async function cargarEquiposWorklist() {
    loadingDispositivos.value = true;
    try {
        const idSede = worklistForm.value.sede_id || sessionStorage.getItem("ST-sede");
        const res = await axios.get("/api/config-worklist-dispositivos", {
            params: { sede_id: idSede, modulo_id: 1 }, // Módulo 1 = Rayos X
        });

        const dispositivos = res.data?.data || [];
        dispositivosWorklist.value = dispositivos.map((d) => ({
            aet: d.ae_title || d.codigo,
            nombre: `${d.nombre} (${d.ae_title || d.codigo}) — ${d.ubicacion || "Sala RX"}`,
        }));

        if (dispositivosWorklist.value.length > 0) {
            if (!registro.value.station_aet) {
                registro.value.station_aet = dispositivosWorklist.value[0].aet;
            }
            if (!worklistForm.value.station_aet) {
                worklistForm.value.station_aet = dispositivosWorklist.value[0].aet;
            }
        }
    } catch {
        dispositivosWorklist.value = [];
    } finally {
        loadingDispositivos.value = false;
    }
}

function cerrarModalWorklist() {
    modalWorklistVisible.value = false;
}

/**
 * Despacha la admisión hacia la Modality Worklist DICOM de Rayos X.
 *
 * @returns {Promise<void>}
 * @author Jhon Javer Lozano Arce
 * @date 2026-11-30
 */
async function confirmarEnvioWorklist() {
    if (loadingWorklist.value) return;
    loadingWorklist.value = true;

    try {
        const payload = {
            paciente_id: worklistForm.value.paciente_id || null,
            paciente_interfaz: worklistForm.value.paciente_id
                ? null
                : {
                      tipo_documento_id: registro.value.tipo_documento_id || null,
                      num_docu: registro.value.num_docu,
                      nombres: registro.value.nombres,
                      seg_nom: registro.value.seg_nom,
                      pri_ape: registro.value.pri_ape,
                      seg_ape: registro.value.seg_ape,
                      sexo: worklistForm.value.sexo,
                      fec_naci: registro.value.fec_naci,
                      direccion: registro.value.direccion,
                      tel: registro.value.tel,
                  },
            sede_id: worklistForm.value.sede_id,
            producto_id: worklistForm.value.producto_id,
            accession_no: worklistForm.value.accession_no,
            modality: "DX",
            station_aet: worklistForm.value.station_aet,
            numero_atencion: worklistForm.value.numero_atencion || null,
            atencion: worklistForm.value.numero_atencion || null,
            sexo: worklistForm.value.sexo,
            ubicacion: worklistForm.value.ubicacion || null,
            cama: worklistForm.value.cama || null,
            medico_ordena: worklistForm.value.medico_ordena || null,
            observaciones: worklistForm.value.observaciones || null,
        };

        const res = await axios.post("/api/pacientes/enviar-worklist", payload);

        toastMessage({
            heading: "¡Enviado a Worklist!",
            text:
                res.data?.message ||
                "Paciente y estudio cargados en la consola de Rayos X exitosamente.",
            icon: "success",
        });

        cerrarModalWorklist();
        limpiarFormulario();
        listarAtenciones();
    } catch (err) {
        toastMessage({
            heading: "Error en Worklist",
            text:
                err.response?.data?.message ||
                "No fue posible enviar la orden a la consola de Rayos X.",
            icon: "error",
        });
    } finally {
        loadingWorklist.value = false;
    }
}

/**
 * Retira una orden activa de la Worklist DICOM de Rayos X.
 *
 * @param {Object} item Registro de atención con orden activa.
 */
async function retirarDeWorklist(item) {
    const orden = item.orden_worklist;
    if (!orden) return;

    const acc = orden.accession_no || "asignada";
    const aet = orden.station_aet ? ` (${orden.station_aet})` : "";
    const confirmado = await confirmAction({
        title: "¿Retirar de Worklist?",
        text: `¿Desea retirar la orden ${acc}${aet} de la lista de trabajo del equipo de Rayos X? El equipo ya no mostrará al paciente en su consola.`,
        icon: "warning",
    });

    if (!confirmado) return;

    try {
        const res = await axios.post("/api/pacientes/cancelar-worklist", {
            orden_id: orden.id,
            accession_no: orden.accession_no,
        });

        toastMessage({
            heading: "Orden Retirada",
            text: res.data?.message || "La orden fue retirada del equipo de Rayos X exitosamente.",
            icon: "info",
        });

        listarAtenciones();
    } catch (err) {
        alertError(
            "Error al retirar",
            err.response?.data?.message || "Error retirando orden de la Worklist."
        );
        listarAtenciones();
    }
}

async function cargarCatalogos() {
    try {
        const [resTiposDoc, resProductos] = await Promise.all([
            axios.get("/api/config-tipos-documentos/listar/activos"),
            axios.get("/api/config-productos", { params: { modulo_id: 1 } }), // Módulo 1 = Rayos X
        ]);

        tipoDocumentos.value = resTiposDoc.data?.data || [];
        productosRx.value = resProductos.data?.data || [];
    } catch {
        // Fallback en caso de error
    }
}

onMounted(async () => {
    await establecerSede();
    await Promise.all([cargarCatalogos(), cargarEquiposWorklist()]);
    await listarAtenciones();
});
</script>

<style scoped>
.breadcrumb-btn {
    vertical-align: baseline;
    text-decoration: none;
    color: inherit;
}
.table-custom-compact td,
.table-custom-compact th {
    padding: 0.45rem 0.6rem;
    vertical-align: middle;
}
.sidebar-backdrop {
    position: fixed;
    top: 0;
    left: 0;
    width: 100vw;
    height: 100vh;
    background: rgba(0, 0, 0, 0.4);
    z-index: 1040;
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
    width: 55% !important;
    max-width: 780px;
    right: -55%;
    z-index: 1100;
    height: 100%;
    overflow-x: hidden;
    overflow-y: auto;
}
.right-sidebar.shw-rside {
    right: 0 !important;
}
@media (max-width: 767px) {
    .right-sidebar {
        width: 100% !important;
        max-width: 100%;
        right: -100%;
    }
}
</style>
