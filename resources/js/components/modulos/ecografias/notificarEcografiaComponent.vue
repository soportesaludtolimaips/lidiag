<template>
    <div>
        <!-- ============================================================== -->
        <!-- Bread crumb and right sidebar toggle -->
        <!-- ============================================================== -->
        <div class="row page-titles">
            <div class="col-md-5 align-self-center">
                <h3 class="text-themecolor">Ecografías</h3>
                <ol class="breadcrumb">
                    <li class="breadcrumb-item">
                        <a href="javascript:void(0)">Inicio</a>
                    </li>
                    <li class="breadcrumb-item">
                        <a href="javascript:void(0)">Ecografías</a>
                    </li>
                    <li class="breadcrumb-item active">Notificar Ecografías</li>
                </ol>
            </div>
            <div class="col-md-7 align-self-center text-right d-flex justify-content-end">
                <button
                    type="button"
                    class="btn btn-outline-secondary m-r-5"
                    @click="buscarEcografias"
                    title="Refrescar"
                    :disabled="loadingBuscar"
                >
                    <i class="fa fa-refresh" :class="{ 'fa-spin': loadingBuscar }"></i>
                    <span class="d-none d-sm-inline m-l-5">Refrescar</span>
                </button>
            </div>
        </div>

        <!-- ============================================================== -->
        <!-- Filtros -->
        <!-- ============================================================== -->
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center m-b-15">
                            <div>
                                <h4 class="card-title m-b-5">
                                    <i class="fa fa-filter text-info m-r-5"></i>
                                    Filtros de Búsqueda
                                    <span
                                        v-if="activeFiltersCount > 0"
                                        class="badge badge-info m-l-5"
                                    >
                                        {{ activeFiltersCount }}
                                        {{ activeFiltersCount === 1 ? "activo" : "activos" }}
                                    </span>
                                </h4>
                                <h6 class="card-subtitle m-t-5 m-b-0">
                                    Consulte ecografías en estado LEIDO para imprimir, notificar por
                                    correo o enviar al portal de pacientes.
                                </h6>
                            </div>
                            <button
                                type="button"
                                class="btn btn-sm btn-outline-secondary"
                                @click="toggleFiltros"
                            >
                                <i
                                    :class="
                                        mostrarFiltros ? 'fa fa-chevron-up' : 'fa fa-chevron-down'
                                    "
                                ></i>
                                {{ mostrarFiltros ? "Ocultar" : "Mostrar" }}
                            </button>
                        </div>

                        <div v-show="mostrarFiltros" class="row">
                            <div class="col-md-3 col-sm-6">
                                <div class="form-group">
                                    <label class="control-label"> # Documento o # Atención </label>
                                    <input
                                        v-model.trim="busqueda.bus_num_docu"
                                        type="text"
                                        class="form-control"
                                        placeholder="Ej: 1012345678"
                                        @keyup.enter="buscarEcografias"
                                    />
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6">
                                <div class="form-group">
                                    <label class="control-label">Nombres o Apellidos</label>
                                    <input
                                        v-model.trim="busqueda.bus_nom"
                                        type="text"
                                        class="form-control"
                                        placeholder="Nombre del paciente"
                                        @keyup.enter="buscarEcografias"
                                    />
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6">
                                <div class="form-group">
                                    <label class="control-label">Fecha Inicio</label>
                                    <input
                                        v-model="busqueda.bus_fech_ini"
                                        type="date"
                                        class="form-control"
                                    />
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6">
                                <div class="form-group">
                                    <label class="control-label">Fecha Fin</label>
                                    <input
                                        v-model="busqueda.bus_fecha_fin"
                                        type="date"
                                        class="form-control"
                                    />
                                </div>
                            </div>
                            <div class="col-12 text-right">
                                <button
                                    type="button"
                                    class="btn btn-secondary m-r-5"
                                    @click="btnLimpiar"
                                    :disabled="loadingBuscar"
                                >
                                    <i class="fa fa-eraser"></i> Limpiar
                                </button>
                                <button
                                    type="button"
                                    class="btn btn-success"
                                    @click="buscarEcografias"
                                    :disabled="loadingBuscar"
                                >
                                    <i v-if="loadingBuscar" class="fa fa-spinner fa-spin m-r-5"></i>
                                    <i v-else class="fa fa-search m-r-5"></i>
                                    Buscar
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ============================================================== -->
        <!-- Tabla de resultados -->
        <!-- ============================================================== -->
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center m-b-15">
                            <div>
                                <h4 class="card-title m-b-5">
                                    Listado de Ecografías Disponibles para Notificar
                                </h4>
                                <h6 class="card-subtitle m-t-5 m-b-0">
                                    Total registros encontrados:
                                    <strong>{{ registros.length }}</strong>
                                </h6>
                            </div>
                        </div>

                        <table-skeleton-loader :visible="loadingBuscar" :rows="6" :columns="7" />

                        <empty-state-component
                            v-if="!loadingBuscar && registros.length === 0"
                            icon="fa fa-folder-open-o"
                            title="No hay ecografías disponibles para notificar"
                            subtitle="Ajuste el documento, nombre o rango de fechas y presione Buscar."
                        />

                        <div v-show="!loadingBuscar && registros.length > 0">
                            <table
                                id="tablaNotificarEcografia"
                                class="display table table-hover table-striped table-bordered table-custom-compact"
                                style="width: 100%"
                            >
                                <thead>
                                    <tr>
                                        <th>Fec. Lectura</th>
                                        <th>Atención</th>
                                        <th>Documento</th>
                                        <th>Paciente</th>
                                        <th>Procedimiento</th>
                                        <th>Médico / Sede</th>
                                        <th class="text-center">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="item in registros"
                                        :key="item.ecografia_id || item.ecografia_producto_id"
                                    >
                                        <td class="text-nowrap">
                                            <div>
                                                <i class="fa fa-calendar text-info m-r-5"></i>
                                                {{
                                                    formatDateOnly(
                                                        item.fechor_lectura || item.fec_estudio
                                                    )
                                                }}
                                            </div>
                                            <small class="text-muted">
                                                <i class="fa fa-clock-o m-r-5"></i>
                                                {{
                                                    formatTimeOnly(
                                                        item.fechor_lectura || item.fec_estudio
                                                    )
                                                }}
                                            </small>
                                        </td>
                                        <td>
                                            <span class="badge badge-info">
                                                {{ item.atencion_id || "N/A" }}
                                            </span>
                                        </td>
                                        <td class="text-nowrap">
                                            <strong>{{ item.num_docu }}</strong>
                                            <div v-if="item.sexo">
                                                <span class="badge badge-secondary">
                                                    {{ item.sexo }}
                                                </span>
                                            </div>
                                        </td>
                                        <td class="col-wrap col-paciente">
                                            <div class="font-weight-bold paciente-nombre">
                                                {{ item.nom_pacien }}
                                            </div>
                                            <small
                                                v-if="item.email"
                                                class="text-muted d-block text-truncate"
                                                style="max-width: 200px"
                                                :title="item.email"
                                            >
                                                <i class="fa fa-envelope-o m-r-5 text-info"></i>
                                                {{ item.email }}
                                            </small>
                                            <small v-else class="text-warning">
                                                <i class="fa fa-exclamation-circle m-r-5"></i>
                                                Sin correo registrado
                                            </small>
                                        </td>
                                        <td class="col-wrap col-procedimiento">
                                            <div
                                                v-if="
                                                    Array.isArray(item.productos) &&
                                                    item.productos.length > 1
                                                "
                                                class="m-b-5"
                                            >
                                                <span class="badge badge-info">
                                                    {{ item.productos.length }} procedimientos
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
                                                    `${item.ecografia_id}-notif-${pIdx}`
                                                "
                                                :class="{
                                                    'p-b-5 m-b-5 border-bottom':
                                                        Array.isArray(item.productos) &&
                                                        pIdx < item.productos.length - 1,
                                                }"
                                            >
                                                <div class="examen-titulo font-weight-medium">
                                                    {{ prod.nom_produc }}
                                                </div>
                                                <div
                                                    class="m-t-5 d-flex flex-wrap align-items-center"
                                                    style="gap: 4px"
                                                >
                                                    <span
                                                        v-if="prod.cod_cups"
                                                        class="badge badge-primary"
                                                    >
                                                        CUPS: {{ prod.cod_cups }}
                                                    </span>
                                                    <small
                                                        v-if="
                                                            item.admin_salud &&
                                                            pIdx ===
                                                                (Array.isArray(item.productos) &&
                                                                item.productos.length > 0
                                                                    ? item.productos.length - 1
                                                                    : 0)
                                                        "
                                                        class="text-muted eps-subtitulo"
                                                    >
                                                        {{ item.admin_salud }}
                                                    </small>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="col-wrap col-medico">
                                            <div class="font-weight-medium">
                                                {{ item.medico_nombre || "Sin médico" }}
                                            </div>
                                            <small class="text-muted">{{ item.nom_sede }}</small>
                                        </td>
                                        <td class="text-center">
                                            <div class="acciones-grid">
                                                <button
                                                    type="button"
                                                    class="btn waves-effect waves-light btn-rounded btn-outline-info btn-sm"
                                                    title="Imprimir reporte PDF"
                                                    :disabled="
                                                        loadingImprimirEco ===
                                                        item.ecografia_producto_id
                                                    "
                                                    @click="imprimirReporteEco(item)"
                                                >
                                                    <i
                                                        v-if="
                                                            loadingImprimirEco ===
                                                            item.ecografia_producto_id
                                                        "
                                                        class="fa fa-spinner fa-spin"
                                                    ></i>
                                                    <i v-else class="fa fa-file-pdf-o"></i>
                                                </button>

                                                <button
                                                    v-if="item.study_iuid && item.url_oviyam"
                                                    type="button"
                                                    class="btn waves-effect waves-light btn-rounded btn-outline-primary btn-sm"
                                                    title="Ver imágenes DICOM"
                                                    :disabled="
                                                        loadingVerImagen ===
                                                        item.ecografia_producto_id
                                                    "
                                                    @click="
                                                        verImagen(
                                                            item.url_oviyam,
                                                            item.num_docu,
                                                            item.study_iuid,
                                                            item.tap_oviyam,
                                                            item.ecografia_producto_id
                                                        )
                                                    "
                                                >
                                                    <i
                                                        v-if="
                                                            loadingVerImagen ===
                                                            item.ecografia_producto_id
                                                        "
                                                        class="fa fa-spinner fa-spin"
                                                    ></i>
                                                    <i v-else class="fa fa-eye"></i>
                                                </button>

                                                <button
                                                    type="button"
                                                    class="btn waves-effect waves-light btn-rounded btn-outline-warning btn-sm"
                                                    title="Notificar lectura por correo electrónico"
                                                    @click="btnNotificar(item)"
                                                >
                                                    <i class="fa fa-envelope-o"></i>
                                                </button>

                                                <button
                                                    type="button"
                                                    class="btn waves-effect waves-light btn-rounded btn-outline-success btn-sm"
                                                    title="Enviar lectura al portal de pacientes"
                                                    :disabled="
                                                        loadingEnviarPortal ===
                                                        item.ecografia_producto_id
                                                    "
                                                    @click="enviarPortalPacientes(item)"
                                                >
                                                    <i
                                                        v-if="
                                                            loadingEnviarPortal ===
                                                            item.ecografia_producto_id
                                                        "
                                                        class="fa fa-spinner fa-spin"
                                                    ></i>
                                                    <i v-else class="fa fa-cloud-upload"></i>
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

        <!-- Backdrop -->
        <div
            v-if="sidebarVisible"
            class="sidebar-backdrop"
            aria-hidden="true"
            @click="btnCerrarModalForm()"
        ></div>

        <!-- .right-sidebar -->
        <div
            class="right-sidebar"
            :class="{ 'shw-rside': sidebarVisible }"
            style="overflow-x: hidden; overflow-y: scroll; height: 100%"
        >
            <div class="slimscrollright">
                <div class="rpanel-title">
                    <i class="fa fa-envelope-o m-r-5"></i>
                    Notificar Lectura de Ecografía
                    <span>
                        <i
                            class="ti-close right-side-toggle"
                            title="Cerrar"
                            @click="btnCerrarModalForm()"
                        ></i>
                    </span>
                </div>
                <div class="r-panel-body">
                    <div class="row">
                        <div class="col-md-12">
                            <datos-paciente-display :registro="registro" />

                            <h5 class="card-title text-info m-t-15">
                                <i class="fa fa-stethoscope"></i> Datos de la Ecografía
                            </h5>
                            <hr />
                            <div class="row">
                                <div class="col-md-4">
                                    <dl>
                                        <dt>Fec. Lectura / Estudio</dt>
                                        <dd>
                                            {{
                                                formatDateTime(
                                                    registro.fechor_lectura || registro.fec_estudio
                                                )
                                            }}
                                        </dd>
                                    </dl>
                                </div>
                                <div class="col-md-4">
                                    <dl>
                                        <dt>Procedimiento</dt>
                                        <dd>{{ registro.nom_produc || "" }}</dd>
                                    </dl>
                                </div>
                                <div class="col-md-4">
                                    <dl>
                                        <dt>Sede / Médico</dt>
                                        <dd>
                                            {{ registro.nom_sede || "" }}
                                            <span v-if="registro.medico_nombre">
                                                - {{ registro.medico_nombre }}
                                            </span>
                                        </dd>
                                    </dl>
                                </div>
                            </div>

                            <h5 class="card-title text-info m-t-10">
                                <i class="fa fa-paper-plane"></i> Destinatario de Notificación
                            </h5>
                            <hr />

                            <form @submit.prevent="notificar">
                                <div class="row">
                                    <div class="col-md-8">
                                        <div
                                            class="form-group"
                                            :class="{
                                                'has-danger': statusEmail.isInvalid,
                                                'has-success': statusEmail.isValid,
                                            }"
                                        >
                                            <label class="control-label">
                                                Correo Electrónico del Paciente
                                                <span class="text-danger">*</span>
                                            </label>
                                            <input
                                                v-model.trim="registro.email"
                                                type="email"
                                                class="form-control"
                                                :class="getInputClass('email', statusEmail)"
                                                placeholder="correo@paciente.com"
                                                @blur="touch('email')"
                                            />
                                            <small
                                                v-if="statusEmail.isInvalid"
                                                class="form-control-feedback text-danger"
                                            >
                                                {{ statusEmail.message }}
                                            </small>
                                        </div>
                                    </div>
                                    <div class="col-md-4 d-flex align-items-center">
                                        <div class="checkbox checkbox-info m-t-15">
                                            <input
                                                id="chkActualizarEmailEco"
                                                v-model="actualizarEmail"
                                                type="checkbox"
                                            />
                                            <label for="chkActualizarEmailEco">
                                                Guardar correo en paciente
                                            </label>
                                        </div>
                                    </div>
                                </div>

                                <div class="form-actions m-t-20 text-right">
                                    <button
                                        type="button"
                                        class="btn btn-inverse m-r-5"
                                        @click="btnCerrarModalForm()"
                                        :disabled="loadingNotificar"
                                    >
                                        <i class="fa fa-times"></i> Cancelar
                                    </button>
                                    <button
                                        type="submit"
                                        class="btn btn-info"
                                        :disabled="loadingNotificar"
                                    >
                                        <i
                                            v-if="loadingNotificar"
                                            class="fa fa-spinner fa-spin m-r-5"
                                        ></i>
                                        <i v-else class="fa fa-send m-r-5"></i>
                                        Enviar Notificación
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import axios from "axios";
import { computed, getCurrentInstance, nextTick, onBeforeUnmount, onMounted, ref } from "vue";
import DatosPacienteDisplay from "@/components/comunes/datosPacienteDisplayComponent.vue";
import { useEstudioHelpers } from "@/composables/useEstudioHelpers";
import { useFilterPersistence } from "@/composables/useFilterPersistence";
import { useFormValidation } from "@/composables/useFormValidation";
import { useKeyboardShortcuts } from "@/composables/useKeyboardShortcuts";
import { confirmAction, getUserSafeError, toastMessage } from "@/helpers/alerts.js";
import { safeDestroyDataTable, safeInitDataTable } from "@/helpers/datatables.js";

/**
 * Componente para consultar ecografías leídas, imprimir el PDF de lectura,
 * notificar por correo electrónico y enviar informes al portal de pacientes.
 *
 * @author Jhon Javer Lozano Arce
 * @date 2026-12-01
 */
const props = defineProps({
    usuarioactual: {
        type: Object,
        default: null,
    },
});

const { loadingVerImagen, verImagen } = useEstudioHelpers();
const { appContext } = getCurrentInstance();
const emitter = appContext.config.globalProperties.emitter;

const registros = ref([]);
const loadingBuscar = ref(false);
const loadingNotificar = ref(false);
const loadingImprimirEco = ref(null);
const loadingEnviarPortal = ref(null);
const sidebarVisible = ref(false);
const actualizarEmail = ref(true);
const dt = ref(null);

const hoy = new Date().toISOString().slice(0, 10);

const {
    filters: busqueda,
    clearFiltersStorage: resetFiltros,
    guardarFiltros,
    filtrosVisible: mostrarFiltros,
    toggleFiltros,
} = useFilterPersistence(
    "notificar-ecografia-filtros",
    {
        sede_id: sessionStorage.getItem("ST-sede") || localStorage.getItem("ST-sede") || "",
        bus_num_docu: "",
        bus_nom: "",
        bus_fech_ini: hoy,
        bus_fecha_fin: hoy,
    },
    ["sede_id"]
);

const registro = ref({
    ecografia_id: null,
    ecografia_producto_id: null,
    sede_id: null,
    medico_id: null,
    num_docu: "",
    nom_pacien: "",
    sexo: "",
    fec_naci: "",
    edad: "",
    direccion: "",
    dir: "",
    tel: "",
    cel: "",
    email: "",
    cod_cups: "",
    nom_produc: "",
    nom_sede: "",
    medico_nombre: "",
    fec_estudio: "",
    fechor_lectura: "",
    lectura: "",
    opinion: "",
    atencion_id: "",
    admin_salud: "",
    contrato: "",
    ubicacion: "",
    cama: "",
    quien_ordena: "",
    study_iuid: "",
    url_oviyam: "",
    tap_oviyam: "",
    tipo_estudio: "ECOGRAFIA",
});

const activeFiltersCount = computed(() => {
    let count = 0;
    if (busqueda.value.bus_num_docu) count++;
    if (busqueda.value.bus_nom) count++;
    if (busqueda.value.bus_fech_ini && busqueda.value.bus_fecha_fin) count++;
    return count;
});

const { touch, getFieldStatus, getInputClass, validators, resetTouched } = useFormValidation();

const statusEmail = computed(() =>
    getFieldStatus("email", registro.value.email, [validators.required, validators.email])
);

useKeyboardShortcuts({
    onSave: () => notificar(),
    onEscape: () => btnCerrarModalForm(),
    isActive: () => sidebarVisible.value,
    isLoading: loadingNotificar,
});

function formatDateOnly(value) {
    if (!value) return "N/A";
    const str = String(value).replace(" ", "T");
    const parsed = new Date(str);
    if (Number.isNaN(parsed.getTime())) {
        return String(value).slice(0, 10);
    }
    return parsed.toLocaleDateString("es-CO", {
        year: "numeric",
        month: "2-digit",
        day: "2-digit",
    });
}

function formatTimeOnly(value) {
    if (!value) return "";
    const str = String(value).replace(" ", "T");
    const parsed = new Date(str);
    if (Number.isNaN(parsed.getTime())) return "";
    return parsed.toLocaleTimeString("es-CO", {
        hour: "2-digit",
        minute: "2-digit",
    });
}

function formatDateTime(value) {
    if (!value) return "N/A";
    return `${formatDateOnly(value)} ${formatTimeOnly(value)}`.trim();
}

function initDataTable() {
    safeInitDataTable(dt.value || "#tablaNotificarEcografia", {
        dom: "Bfrtip",
        buttons: ["copy", "csv", "excel", "pdf", "print"],
        order: [[0, "desc"]],
        autoWidth: false,
        responsive: false,
        columnDefs: [{ orderable: false, targets: 6 }],
    });
}

function destroyDataTable() {
    safeDestroyDataTable(dt.value || "#tablaNotificarEcografia");
}

function construirPayloadReporte(item) {
    return {
        ecografia_id: item.ecografia_id,
        ecografia_producto_id: item.ecografia_producto_id,
        sede_id:
            item.sede_id ||
            busqueda.value.sede_id ||
            sessionStorage.getItem("ST-sede") ||
            localStorage.getItem("ST-sede"),
        medico_id: item.medico_id || props.usuarioactual?.id || null,
        num_docu: String(item.num_docu || ""),
        nom_pacien: String(item.nom_pacien || "Paciente"),
        tipo_estudio: item.tipo_estudio || "ECOGRAFIA",
        lectura: item.lectura || "",
        opinion: item.opinion || "",
        fec_estudio: item.fechor_lectura || item.fec_estudio || item.created_at || null,
        fechor_lectura: item.fechor_lectura || null,
        fec_naci: item.fec_naci || null,
        sexo: item.sexo || "",
        edad: String(item.edad || ""),
        dir: item.dir || item.direccion || "",
        tel: item.tel || "",
        cel: item.cel || "",
        atencion: String(item.atencion_id || ""),
        admin_salud: item.admin_salud || "",
        contrato: item.contrato || "",
        ubicacion: item.ubicacion || "",
        cama: item.cama || "",
        quien_ordena: item.quien_ordena || "",
        cod_cups: item.cod_cups || "",
        nom_produc: item.nom_produc || "",
        nom_sede: item.nom_sede || "",
        study_iuid: item.study_iuid || "",
        url_oviyam: item.url_oviyam || "",
        tap_oviyam: item.tap_oviyam || "",
    };
}

function btnLimpiar() {
    const sedeActual = sessionStorage.getItem("ST-sede") || localStorage.getItem("ST-sede") || "";
    resetFiltros();
    busqueda.value.sede_id = sedeActual;
    busqueda.value.bus_fech_ini = hoy;
    busqueda.value.bus_fecha_fin = hoy;
    registros.value = [];
    destroyDataTable();
}

async function buscarEcografias() {
    if (
        !busqueda.value.bus_num_docu &&
        !busqueda.value.bus_nom &&
        (!busqueda.value.bus_fech_ini || !busqueda.value.bus_fecha_fin)
    ) {
        toastMessage({
            heading: "Atención",
            text: "Debe indicar documento, atención, nombre o un rango de fechas para la búsqueda.",
            icon: "warning",
        });
        return;
    }

    const sedeActual =
        sessionStorage.getItem("ST-sede") ||
        localStorage.getItem("ST-sede") ||
        busqueda.value.sede_id ||
        null;
    busqueda.value.sede_id = sedeActual || "";

    guardarFiltros();
    loadingBuscar.value = true;
    destroyDataTable();

    try {
        const res = await axios.post("/api/listar.ecografias.notificaciones", {
            sede_id: sedeActual,
            bus_num_docu: busqueda.value.bus_num_docu || null,
            bus_nom: busqueda.value.bus_nom || null,
            bus_fech_ini: busqueda.value.bus_fech_ini || null,
            bus_fecha_fin: busqueda.value.bus_fecha_fin || null,
        });
        registros.value = res.data?.data || [];
        await nextTick();
        if (registros.value.length > 0) {
            initDataTable();
        }
    } catch (error) {
        registros.value = [];
        toastMessage({
            heading: "Error",
            text: getUserSafeError(error, "Error al consultar las ecografías leídas."),
            icon: "error",
        });
    } finally {
        loadingBuscar.value = false;
    }
}

async function imprimirReporteEco(item) {
    if (!item?.ecografia_id) return;
    loadingImprimirEco.value = item.ecografia_producto_id || item.ecografia_id;

    try {
        const payload = construirPayloadReporte(item);
        const res = await axios.post(
            `/api/ecografia-generar-reporte/${item.ecografia_id}`,
            payload
        );
        const url = res?.data?.data?.plantilla || res?.data?.plantilla || res?.data?.url;
        if (url) {
            const sep = url.includes("?") ? "&" : "?";
            window.open(`${url}${sep}t=${Date.now()}`, "_blank", "noopener,noreferrer");
        } else {
            toastMessage({
                heading: "Advertencia",
                text: res?.data?.message || "No fue posible generar el reporte PDF.",
                icon: "warning",
            });
        }
    } catch (error) {
        toastMessage({
            heading: "Error",
            text: getUserSafeError(error, "No fue posible generar el reporte PDF."),
            icon: "error",
        });
    } finally {
        loadingImprimirEco.value = null;
    }
}

function btnNotificar(item) {
    registro.value = {
        ...item,
        email: item.email || "",
        direccion: item.direccion || item.dir || "",
        dir: item.dir || item.direccion || "",
    };
    actualizarEmail.value = true;
    resetTouched();
    sidebarVisible.value = true;
}

function btnCerrarModalForm() {
    sidebarVisible.value = false;
    resetTouched();
}

async function notificar() {
    touch("email");
    if (statusEmail.value.isInvalid) {
        toastMessage({
            heading: "Atención",
            text: statusEmail.value.message || "Ingrese un correo electrónico válido.",
            icon: "warning",
        });
        return;
    }

    loadingNotificar.value = true;
    try {
        toastMessage({
            heading: "Procesando...",
            text: "Generando reporte PDF y enviando correo electrónico, por favor espere.",
            icon: "info",
        });

        const payload = {
            ...construirPayloadReporte(registro.value),
            email_paciente: registro.value.email,
            actualizar_email: actualizarEmail.value,
        };

        const res = await axios.post("/api/ecografias-notificar-email", payload);
        if (res.status === 200) {
            toastMessage({
                heading: "Completado",
                text:
                    res.data?.message ||
                    "La notificación por correo electrónico se envió correctamente.",
                icon: "success",
            });

            const idx = registros.value.findIndex(
                (r) => r.ecografia_producto_id === registro.value.ecografia_producto_id
            );
            if (idx !== -1 && (actualizarEmail.value || !registros.value[idx].email)) {
                registros.value[idx].email = registro.value.email;
            }
            btnCerrarModalForm();
        }
    } catch (error) {
        toastMessage({
            heading: "Error",
            text: getUserSafeError(error, "No fue posible enviar la notificación por correo."),
            icon: "error",
        });
    } finally {
        loadingNotificar.value = false;
    }
}

async function enviarPortalPacientes(item) {
    const confirmed = await confirmAction({
        title: "Enviar al portal de pacientes",
        text: `¿Desea generar el PDF y enviar la lectura de ${item.nom_pacien} al portal de pacientes?`,
        icon: "info",
    });

    if (!confirmed) return;

    loadingEnviarPortal.value = item.ecografia_producto_id || item.ecografia_id;
    try {
        const payload = construirPayloadReporte(item);
        const res = await axios.post("/api/ecografias-enviar-portal-pacientes", payload);
        if (res.status === 200) {
            toastMessage({
                heading: "Completado",
                text: res.data?.message || "Lectura enviada al portal de pacientes.",
                icon: "success",
            });
        }
    } catch (error) {
        toastMessage({
            heading: "Error",
            text: getUserSafeError(
                error,
                "No fue posible enviar la lectura al portal de pacientes."
            ),
            icon: "error",
        });
    } finally {
        loadingEnviarPortal.value = null;
    }
}

function handleSedeCambiada(nuevaSede) {
    busqueda.value.sede_id = nuevaSede || "";
    buscarEcografias();
}

onMounted(() => {
    if (emitter) {
        emitter.on("sede-cambiada", handleSedeCambiada);
    }
    buscarEcografias();
});

onBeforeUnmount(() => {
    if (emitter) {
        emitter.off("sede-cambiada", handleSedeCambiada);
    }
    destroyDataTable();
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

.right-sidebar {
    position: fixed;
    right: -80%;
    width: 80%;
    display: none;
    top: 0;
    background: #ffffff;
    z-index: 1100;
    height: 100%;
    padding-bottom: 20px;
    box-shadow: 5px 1px 40px rgba(0, 0, 0, 0.15);
    transition: all 0.3s ease;
    overflow-y: auto;
}

.right-sidebar.shw-rside {
    right: 0;
    display: block;
}

@media (max-width: 767px) {
    .right-sidebar,
    .right-sidebar.shw-rside {
        right: -100%;
        width: 100%;
    }
    .right-sidebar.shw-rside {
        right: 0;
    }
}

.table-custom-compact {
    font-size: 13px;
    margin-bottom: 0;
}

.table-custom-compact thead th {
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    padding: 10px 8px !important;
    vertical-align: middle !important;
}

.table-custom-compact tbody td {
    padding: 8px 8px !important;
    vertical-align: middle !important;
}

.col-wrap {
    white-space: normal !important;
    word-break: break-word;
    overflow-wrap: anywhere;
}

.col-paciente {
    min-width: 170px;
    max-width: 220px;
}

.col-procedimiento {
    min-width: 210px;
    max-width: 270px;
}

.col-medico {
    min-width: 140px;
    max-width: 195px;
}

.paciente-nombre {
    font-size: 13px;
    line-height: 1.25;
}

.examen-titulo {
    font-size: 12.5px;
    line-height: 1.3;
    word-break: break-word;
}

.eps-subtitulo {
    line-height: 1.25;
    word-break: break-word;
}

.acciones-grid {
    display: inline-flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 4px;
    max-width: 76px;
}
</style>
