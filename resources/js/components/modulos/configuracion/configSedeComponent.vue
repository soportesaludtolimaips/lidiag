<template>
    <div>
        <!-- ============================================================== -->
        <!-- Bread crumb and right sidebar toggle -->
        <!-- ============================================================== -->
        <div class="row page-titles">
            <div class="col-md-5 align-self-center">
                <h3 class="text-themecolor">Configuración</h3>
                <ol class="breadcrumb">
                    <li class="breadcrumb-item">
                        <button
                            type="button"
                            class="btn btn-link p-0"
                            style="vertical-align: baseline; text-decoration: none; color: inherit"
                        >
                            Inicio
                        </button>
                    </li>
                    <li class="breadcrumb-item">
                        <button
                            type="button"
                            class="btn btn-link p-0"
                            style="vertical-align: baseline; text-decoration: none; color: inherit"
                        >
                            Configuración
                        </button>
                    </li>
                    <li class="breadcrumb-item active">Sedes</li>
                </ol>
            </div>
            <div class="col-md-7 align-self-center text-right d-none d-md-block">
                <button
                    type="button"
                    class="btn btn-outline-secondary m-r-5"
                    @click="ListarDatos"
                    :disabled="loadingListar"
                    title="Actualizar listado"
                >
                    <i class="fa" :class="loadingListar ? 'fa-spinner fa-spin' : 'fa-refresh'"></i>
                    Refrescar
                </button>
                <button
                    type="button"
                    class="btn btn-info btnDesplegarRigthSidebar"
                    @click="
                        actualizar = false;
                        mostrarRegistro();
                    "
                >
                    <i class="fa fa-plus-circle m-r-5"></i> Nuevo registro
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
                        <h4 class="card-title">Listado de sedes</h4>
                        <h6 class="card-subtitle">
                            Administración de sedes para la distribución y asignación de estudios y
                            agenda de lecturas de imágenes diagnósticas.
                        </h6>
                        <table-skeleton-loader :visible="loadingListar" :rows="5" :columns="8" />
                        <empty-state-component
                            v-if="!loadingListar && registros.length === 0"
                            icon="fa fa-hospital-o"
                            title="No hay sedes registradas"
                            description="No se encontraron sedes configuradas en el sistema."
                            action-text="Nuevo registro"
                            action-icon="fa fa-plus"
                            @action="
                                actualizar = false;
                                mostrarRegistro();
                            "
                        />
                        <div
                            v-show="!loadingListar && registros.length > 0"
                            class="table-responsive m-t-40"
                        >
                            <table
                                id="tablaSedes"
                                ref="dt"
                                class="display nowrap table table-hover table-striped table-bordered"
                                cellspacing="0"
                                width="100%"
                            >
                                <thead>
                                    <tr>
                                        <th>Sede</th>
                                        <th>Ip Pacs</th>
                                        <th>BD Pacs</th>
                                        <th>Usuario Pacs</th>
                                        <th>Usuario Oviyam</th>
                                        <th>Url Oviyam</th>
                                        <th>Estado</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="item in registros" :key="item.id">
                                        <td>{{ item.nom_sede }}</td>
                                        <td>{{ item.ip_dcm }}</td>
                                        <td>{{ item.bd_dcm }}</td>
                                        <td>{{ item.usuario_dcm }}</td>
                                        <td>{{ item.usuario_oviyam }}</td>
                                        <td>{{ item.url_oviyam }}</td>
                                        <td>
                                            <span class="label label-success" v-if="item.estado"
                                                >Activo</span
                                            >
                                            <span class="label label-info" v-if="!item.estado"
                                                >Inactivo</span
                                            >
                                        </td>
                                        <td class="text-nowrap">
                                            <button
                                                type="button"
                                                class="btn waves-effect waves-light btn-rounded btn-outline-warning btn-sm m-r-5"
                                                @click="
                                                    actualizar = true;
                                                    mostrarRegistro(item);
                                                "
                                                title="Editar"
                                            >
                                                <i class="fa fa-pencil"></i>
                                            </button>
                                            <button
                                                type="button"
                                                class="btn waves-effect waves-light btn-rounded btn-outline-danger btn-sm"
                                                @click="eliminarRegistro(item.id)"
                                                :disabled="loadingEliminarId === item.id"
                                                title="Eliminar"
                                            >
                                                <i
                                                    class="fa"
                                                    :class="
                                                        loadingEliminarId === item.id
                                                            ? 'fa-spinner fa-spin'
                                                            : 'fa-trash'
                                                    "
                                                ></i>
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

        <!-- Backdrop overlay para cerrar al hacer clic afuera -->
        <div v-if="sidebarVisible" class="sidebar-backdrop" @click="cerrarSidebar()"></div>

        <!-- Right sidebar -->
        <div
            ref="sidebarRef"
            class="right-sidebar"
            :class="{ 'shw-rside': sidebarVisible }"
            style="overflow-x: hidden; overflow-y: auto; height: 100%"
        >
            <div class="slimscrollright">
                <div class="rpanel-title">
                    {{ tituloModal }}
                    <button
                        type="button"
                        class="right-side-toggle"
                        @click="cerrarSidebar()"
                        aria-label="Cerrar panel"
                    >
                        <i class="ti-close"></i>
                    </button>
                </div>
                <div class="r-panel-body">
                    <!-- ============================================================== -->
                    <!-- Contenido de los formularios -->
                    <!-- ============================================================== -->
                    <form action="#" @submit.prevent="guardarRegistro()">
                        <div class="form-body">
                            <div class="row p-t-20">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label class="control-label" for="nom_sede"
                                            >Sede <span class="text-danger">*</span></label
                                        >
                                        <input
                                            type="text"
                                            id="nom_sede"
                                            name="nom_sede"
                                            v-model="registro.nom_sede"
                                            class="form-control"
                                            placeholder="Ingrese el nombre de la sede"
                                        />
                                        <span class="text-danger" v-if="errores.nom_sede">{{
                                            errores.nom_sede[0]
                                        }}</span>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label class="control-label" for="email_repor"
                                            >Email Para Reportar</label
                                        >
                                        <input
                                            type="text"
                                            id="email_repor"
                                            name="email_repor"
                                            v-model="registro.email_repor"
                                            class="form-control"
                                            placeholder="Ingrese el email para reportar las lecturas"
                                        />
                                        <span class="text-danger" v-if="errores.email_repor">{{
                                            errores.email_repor[0]
                                        }}</span>
                                    </div>
                                </div>
                            </div>

                            <h5 class="card-title text-info">
                                <i class="fa fa-paperclip"></i> Datos de configuración de DCMCHEE
                            </h5>
                            <hr />

                            <div class="row">
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label class="control-label" for="ip_dcm"
                                            >Ip BD Dcm4chee</label
                                        >
                                        <input
                                            type="text"
                                            id="ip_dcm"
                                            name="ip_dcm"
                                            v-model="registro.ip_dcm"
                                            class="form-control"
                                            placeholder="Ip del Dcm4chee de la sede"
                                        />
                                        <span class="text-danger" v-if="errores.ip_dcm">{{
                                            errores.ip_dcm[0]
                                        }}</span>
                                    </div>
                                </div>

                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label class="control-label" for="bd_dcm"
                                            >BD DCM4CHEE</label
                                        >
                                        <input
                                            type="text"
                                            id="bd_dcm"
                                            name="bd_dcm"
                                            v-model="registro.bd_dcm"
                                            class="form-control"
                                            placeholder="Ingrese aquí el nombre de la BD"
                                        />
                                        <span class="text-danger" v-if="errores.bd_dcm">{{
                                            errores.bd_dcm[0]
                                        }}</span>
                                    </div>
                                </div>

                                <div class="col-md-2">
                                    <div class="form-group">
                                        <label class="control-label" for="usuario_dcm"
                                            >Usuario Bd</label
                                        >
                                        <input
                                            type="text"
                                            id="usuario_dcm"
                                            name="usuario_dcm"
                                            v-model="registro.usuario_dcm"
                                            class="form-control"
                                            placeholder="Usuario de la base de datos"
                                        />
                                        <span class="text-danger" v-if="errores.usuario_dcm">{{
                                            errores.usuario_dcm[0]
                                        }}</span>
                                    </div>
                                </div>

                                <div class="col-md-2">
                                    <div class="form-group">
                                        <label class="control-label" for="password_dcm"
                                            >Password</label
                                        >
                                        <input
                                            type="password"
                                            id="password_dcm"
                                            name="password_dcm"
                                            v-model="registro.password_dcm"
                                            class="form-control"
                                            :placeholder="
                                                actualizar
                                                    ? 'Dejar en blanco para conservar actual'
                                                    : 'Password de la base de datos'
                                            "
                                            autocomplete="new-password"
                                        />
                                        <span class="text-danger" v-if="errores.password_dcm">{{
                                            errores.password_dcm[0]
                                        }}</span>
                                    </div>
                                </div>

                                <div class="col-md-2">
                                    <div class="form-group">
                                        <label class="control-label" for="puerto_dcm">Puerto</label>
                                        <input
                                            type="number"
                                            id="puerto_dcm"
                                            name="puerto_dcm"
                                            v-model="registro.puerto_dcm"
                                            class="form-control"
                                            placeholder="Puerto de la base de datos"
                                        />
                                        <span class="text-danger" v-if="errores.puerto_dcm">{{
                                            errores.puerto_dcm[0]
                                        }}</span>
                                    </div>
                                </div>
                            </div>

                            <h5 class="card-title text-info">
                                <i class="fa fa-paperclip"></i> Datos de configuración de OVIYAM
                            </h5>
                            <hr />

                            <div class="row">
                                <div class="col-md-2">
                                    <div class="form-group">
                                        <label class="control-label" for="usuario_oviyam"
                                            >Usuario Oviyam</label
                                        >
                                        <input
                                            type="text"
                                            id="usuario_oviyam"
                                            name="usuario_oviyam"
                                            v-model="registro.usuario_oviyam"
                                            class="form-control"
                                            placeholder="Usuario del visor Oviyam"
                                        />
                                        <span class="text-danger" v-if="errores.usuario_oviyam">{{
                                            errores.usuario_oviyam[0]
                                        }}</span>
                                    </div>
                                </div>

                                <div class="col-md-2">
                                    <div class="form-group">
                                        <label class="control-label" for="password_oviyam"
                                            >Password Oviyam</label
                                        >
                                        <input
                                            type="password"
                                            id="password_oviyam"
                                            name="password_oviyam"
                                            v-model="registro.password_oviyam"
                                            class="form-control"
                                            :placeholder="
                                                actualizar
                                                    ? 'Dejar en blanco para conservar actual'
                                                    : 'Password del visor Oviyam'
                                            "
                                            autocomplete="new-password"
                                        />
                                        <span class="text-danger" v-if="errores.password_oviyam">{{
                                            errores.password_oviyam[0]
                                        }}</span>
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label class="control-label" for="url_oviyam"
                                            >Url Oviyam</label
                                        >
                                        <input
                                            type="text"
                                            id="url_oviyam"
                                            name="url_oviyam"
                                            v-model="registro.url_oviyam"
                                            class="form-control"
                                            placeholder="Url del visor Oviyam"
                                        />
                                        <span class="text-danger" v-if="errores.url_oviyam">{{
                                            errores.url_oviyam[0]
                                        }}</span>
                                    </div>
                                </div>
                                <div class="col-md-2">
                                    <div class="form-group">
                                        <label class="control-label" for="tap_oviyam"
                                            >Tab Oviyam</label
                                        >
                                        <input
                                            type="text"
                                            id="tap_oviyam"
                                            name="tap_oviyam"
                                            v-model="registro.tap_oviyam"
                                            class="form-control"
                                            placeholder="Pestaña Oviyam"
                                        />
                                        <span class="text-danger" v-if="errores.tap_oviyam">{{
                                            errores.tap_oviyam[0]
                                        }}</span>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-4">
                                    <h5 class="card-title text-info">
                                        <i class="fa fa-paperclip"></i> Datos de configuración de la
                                        plantilla
                                    </h5>
                                    <hr />
                                    <div class="row">
                                        <div class="col-md-12">
                                            <div class="form-group">
                                                <label
                                                    class="control-label"
                                                    for="exampleInputFileRx"
                                                    >Plantilla para Rx, Tomografía y
                                                    resonancia</label
                                                >
                                                <div
                                                    v-if="registro.plantilla_rx"
                                                    class="small text-muted mb-1"
                                                >
                                                    <i
                                                        class="fa fa-file-word-o text-primary mr-1"
                                                    ></i>
                                                    Actual:
                                                    <strong>{{ registro.plantilla_rx }}</strong>
                                                </div>
                                                <input
                                                    type="file"
                                                    class="form-control"
                                                    id="exampleInputFileRx"
                                                    aria-describedby="fileHelp"
                                                    @change="obtenerPlantillaRx"
                                                    accept=".doc, .docx"
                                                />
                                            </div>
                                            <div class="form-group">
                                                <label
                                                    class="control-label"
                                                    for="exampleInputFileEcografia"
                                                    >Plantilla para ecografías</label
                                                >
                                                <div
                                                    v-if="registro.plantilla_ecografia"
                                                    class="small text-muted mb-1"
                                                >
                                                    <i
                                                        class="fa fa-file-word-o text-success mr-1"
                                                    ></i>
                                                    Actual:
                                                    <strong>{{
                                                        registro.plantilla_ecografia
                                                    }}</strong>
                                                </div>
                                                <input
                                                    type="file"
                                                    class="form-control"
                                                    id="exampleInputFileEcografia"
                                                    aria-describedby="fileHelp"
                                                    @change="obtenerPlantillaEcografia"
                                                    accept=".doc, .docx"
                                                />
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-8">
                                    <h5 class="card-title text-info">
                                        <i class="fa fa-file-o"></i> Variables disponibles para la
                                        plantilla
                                    </h5>
                                    <hr />
                                    <div class="row">
                                        <div class="col-md-12">
                                            <div class="row">
                                                <div class="col-md-12">
                                                    <div class="form-group">
                                                        <label class="text-info">Paciente</label>:
                                                        <code>${nombre_paciente}</code> Nombres del
                                                        paciente, <code>${num_docu}</code> Número de
                                                        documento del paciente,
                                                        <code>${fec_naci}</code> Fecha de nacimiento
                                                        del paciente, <code>${sexo}</code> Sexo del
                                                        paciente, <code>${edad}</code> Edad del
                                                        paciente, <code>${dir}</code> Dirección de
                                                        residencia, <code>${tel}</code> Teléfono de
                                                        contacto, <code>${cel}</code> Celular de
                                                        contacto, <br /><br />

                                                        <label class="text-info">Estudio</label>:
                                                        <code>${fechor_estudio}</code> Fecha y Hora
                                                        del estudio,
                                                        <code>${fechor_lectura}</code> Fecha y Hora
                                                        de lectura,
                                                        <code>${fechor_transcipcion}</code> Fecha y
                                                        Hora de transcripción,
                                                        <code>${atencion}</code> Atención o número
                                                        de folio,
                                                        <code>${cod_producto}</code> Código del
                                                        producto,
                                                        <code>${nom_producto}</code> Nombre del
                                                        producto, <code>${lectura}</code>,
                                                        <code>${nom_sede}</code> Sede de la toma,
                                                        <code>${transcriptor}</code> Transcriptor y
                                                        lector del estudio,
                                                        <code>${fecha_hora_transcripcion}</code>
                                                        Fecha y Hora de transcripción,
                                                        <code>${quien_imprimio}</code> Usuario que
                                                        imprime el reporte,
                                                        <code>${fecha_hora_impresion}</code> Fecha y
                                                        Hora de impresión del reporte,
                                                        <code>${ubicacion}</code> Ubicación /
                                                        Servicio, <code>${cama}</code> Cama.
                                                        <br /><br />

                                                        <label class="text-info">Ecografías</label>:
                                                        <code>${tipo_estudio}</code> Tipo de
                                                        estudio, <code>${opinion}</code> Opinión del
                                                        estudio, <code>${productos}</code> Productos
                                                        de la lectura, <br /><br />

                                                        <label class="text-info"
                                                            >Administradora de salud</label
                                                        >: <code>${eps}</code> Eps del paciente,
                                                        <code>${contrato}</code> Contrato de
                                                        vinculación con la Eps.
                                                        <code>${nom_sede}</code> Nombre de la sede
                                                        <br /><br />

                                                        <label class="text-info">Médico</label>:
                                                        <code>${nombres_medico}</code>,
                                                        <code>${reg_medico}</code>,
                                                        <code>${num_docu_medico}</code>,
                                                        <code>${especialidad}</code>,
                                                        <code>${reg_medico}</code>,
                                                        <code>${num_docu_medico}</code>,
                                                        <code>${firma_medico}</code>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <div class="checkbox checkbox-success">
                                            <input
                                                type="checkbox"
                                                id="estado"
                                                name="estado"
                                                v-model="registro.estado"
                                                :true-value="1"
                                                :false-value="0"
                                            />
                                            <label for="estado"> Activo </label>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="form-actions mt-3">
                                <button
                                    type="button"
                                    class="btn btn-success m-r-5"
                                    @click="guardarRegistro()"
                                    v-if="!actualizar"
                                    :disabled="loadingGuardar"
                                >
                                    <i
                                        class="fa"
                                        :class="loadingGuardar ? 'fa-spinner fa-spin' : 'fa-check'"
                                    ></i>
                                    Guardar
                                </button>

                                <button
                                    type="button"
                                    class="btn btn-warning m-r-5"
                                    v-if="actualizar"
                                    @click="guardarRegistro()"
                                    :disabled="loadingGuardar"
                                >
                                    <i
                                        class="fa"
                                        :class="loadingGuardar ? 'fa-spinner fa-spin' : 'fa-pencil'"
                                    ></i>
                                    Actualizar
                                </button>

                                <button
                                    type="button"
                                    class="btn btn-inverse"
                                    @click="cerrarSidebar()"
                                >
                                    Cancelar
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <!-- ============================================================== -->
        <!-- End Right sidebar -->
        <!-- ============================================================== -->
    </div>
</template>

<script setup>
/**
 * Componente de Gestión y Configuración de Sedes LIDiag.
 *
 * Flujo del proceso:
 * 1. Lista las sedes configuradas desde /api/config-sedes e inicializa DataTables de forma segura.
 * 2. Gestiona parámetros de conexión para DCM4CHEE (PACS) y Visor Oviyam.
 * 3. Permite la carga de plantillas Word (.doc, .docx) para Rx y Ecografías.
 * 4. Soporta atajos clínicos accesibles (Ctrl+S para guardar, Esc para cerrar).
 *
 * @author Jhon Javer Lozano Arce
 * @date 2026-11-18
 */
import { nextTick, onBeforeUnmount, onMounted, ref } from "vue";
import { safeDestroyDataTable, safeInitDataTable } from "@/helpers/datatables.js";
import { alertError, alertSuccess, confirmAction, toastMessage } from "@/helpers/alerts.js";
import { useKeyboardShortcuts } from "@/composables/useKeyboardShortcuts";
import axios from "axios";

const dt = ref(null);
const registros = ref([]);
const registro = ref({
    id: null,
    nom_sede: "",
    email_repor: "",
    ip_dcm: "",
    bd_dcm: "",
    puerto_dcm: "",
    usuario_dcm: "",
    password_dcm: "",
    usuario_oviyam: "",
    password_oviyam: "",
    url_oviyam: "",
    tap_oviyam: "",
    plantilla: "",
    plantilla_rx: "",
    plantilla_ecografia: "",
    estado: 1,
});
const tituloModal = ref("Nuevo registro");
const actualizar = ref(false);
const plantillaRx = ref(null);
const plantillaEcografia = ref(null);
const errores = ref({});
const loadingListar = ref(false);
const loadingGuardar = ref(false);
const loadingEliminarId = ref(null);
const sidebarVisible = ref(false);
const sidebarRef = ref(null);

useKeyboardShortcuts({
    onSearch: () => {
        if (!sidebarVisible.value) {
            ListarDatos();
        }
    },
    onSave: () => {
        if (sidebarVisible.value) {
            guardarRegistro();
        }
    },
    onEscape: cerrarSidebar,
    isActive: () => true,
    isLoading: loadingGuardar,
});

function abrirSidebar() {
    sidebarVisible.value = true;
    nextTick(() => {
        document.getElementById("nom_sede")?.focus();
    });
}

function cerrarSidebar() {
    sidebarVisible.value = false;
    errores.value = {};
}

async function ListarDatos() {
    if (loadingListar.value) return;
    loadingListar.value = true;
    try {
        const res = await axios.get("/api/config-sedes");
        safeDestroyDataTable(dt.value || "#tablaSedes");
        registros.value = res.data?.data || res.data || [];
        nextTick(() => {
            safeInitDataTable(dt.value || "#tablaSedes", {
                dom: "Bfrtip",
                buttons: ["copy", "csv", "excel", "pdf", "print"],
            });
        });
    } catch (error) {
        registros.value = [];
        toastMessage({
            heading: "Error",
            text: error?.response?.data?.message || "No fue posible cargar las sedes.",
            icon: "error",
        });
    } finally {
        loadingListar.value = false;
    }
}

async function guardarRegistro() {
    if (loadingGuardar.value) return;
    loadingGuardar.value = true;
    try {
        const formData = new FormData();
        const reg = { ...registro.value };
        if (reg.puerto_dcm === "" || reg.puerto_dcm === null || reg.puerto_dcm === undefined) {
            reg.puerto_dcm = null;
        } else {
            reg.puerto_dcm = Number(reg.puerto_dcm);
        }
        if (actualizar.value) {
            if (!reg.password_dcm || reg.password_dcm.trim() === "") {
                delete reg.password_dcm;
            }
            if (!reg.password_oviyam || reg.password_oviyam.trim() === "") {
                delete reg.password_oviyam;
            }
        }
        formData.append("registro", JSON.stringify(reg));
        if (registro.value && registro.value.id) {
            formData.append("id", String(registro.value.id));
        }
        if (plantillaRx.value) {
            formData.append("plantilla_rx", plantillaRx.value);
        }
        if (plantillaEcografia.value) {
            formData.append("plantilla_ecografia", plantillaEcografia.value);
        }

        if (actualizar.value === false) {
            const res = await axios.post("/api/config-sedes", formData, {
                headers: { "Content-Type": "multipart/form-data" },
            });

            if (res.status >= 200 && res.status < 300) {
                toastMessage({
                    heading: "Completado",
                    text:
                        res.data?.data?.message ||
                        res.data?.message ||
                        "Sede creada correctamente.",
                    icon: "success",
                });

                ListarDatos();
                cerrarSidebar();
                limpiar();
            }
        } else {
            const res = await axios.post("/config/sedes/updateWitchPlantillas", formData, {
                headers: { "Content-Type": "multipart/form-data" },
            });

            if (res.status >= 200 && res.status < 300) {
                toastMessage({
                    heading: "Completado",
                    text:
                        res.data?.data?.message ||
                        res.data?.message ||
                        "Sede actualizada correctamente.",
                    icon: "success",
                });

                ListarDatos();
                cerrarSidebar();
                limpiar();
            }
        }
    } catch (error) {
        errores.value = error?.response?.data?.errors || {};
        if (error?.response?.status !== 422) {
            toastMessage({
                heading: "Error",
                text: error?.response?.data?.message || "No fue posible guardar la sede.",
                icon: "error",
            });
        }
    } finally {
        loadingGuardar.value = false;
    }
}

async function eliminarRegistro(id) {
    const ok = await confirmAction({
        title: "¿Estas seguro?",
        text: "No podrás recuperar este registro!",
        icon: "warning",
    });
    if (!ok) return;

    try {
        if (loadingEliminarId.value) return;
        loadingEliminarId.value = id;
        const response = await axios.delete("/api/config-sedes/" + id);
        alertSuccess("Ok!", response?.data?.message || "Registro eliminado.", "success");
        ListarDatos();
    } catch {
        alertError("Error", "No fue posible eliminar el registro.", "error");
    } finally {
        loadingEliminarId.value = null;
    }
}

function obtenerPlantillaRx(e) {
    plantillaRx.value = e.target.files[0] || null;
}

function obtenerPlantillaEcografia(e) {
    plantillaEcografia.value = e.target.files[0] || null;
}

function resetFileInputs() {
    plantillaRx.value = null;
    plantillaEcografia.value = null;
    const inputRx = document.getElementById("exampleInputFileRx");
    if (inputRx) inputRx.value = "";
    const inputEco = document.getElementById("exampleInputFileEcografia");
    if (inputEco) inputEco.value = "";
}

function mostrarRegistro(data = {}) {
    resetFileInputs();
    if (actualizar.value) {
        tituloModal.value = "Actualizar el registro: " + (data.nom_sede || "");
        registro.value.id = data.id || null;
        registro.value.nom_sede = data.nom_sede || "";
        registro.value.email_repor = data.email_repor || "";
        registro.value.ip_dcm = data.ip_dcm || "";
        registro.value.bd_dcm = data.bd_dcm || "";
        registro.value.puerto_dcm = data.puerto_dcm ?? "";
        registro.value.usuario_dcm = data.usuario_dcm || "";
        registro.value.password_dcm = "";
        registro.value.usuario_oviyam = data.usuario_oviyam || "";
        registro.value.password_oviyam = "";
        registro.value.url_oviyam = data.url_oviyam || "";
        registro.value.tap_oviyam = data.tap_oviyam || "";
        registro.value.plantilla = data.plantilla_rx || "";
        registro.value.plantilla_rx = data.plantilla_rx || "";
        registro.value.plantilla_ecografia = data.plantilla_ecografia || "";
        registro.value.estado = data.estado !== undefined ? Number(data.estado) : 1;

        abrirSidebar();
        errores.value = {};
    } else {
        actualizar.value = false;
        tituloModal.value = "Nuevo registro";
        registro.value.id = 0;
        registro.value.nom_sede = "";
        registro.value.email_repor = "";
        registro.value.ip_dcm = "";
        registro.value.bd_dcm = "";
        registro.value.puerto_dcm = "";
        registro.value.usuario_dcm = "";
        registro.value.password_dcm = "";
        registro.value.usuario_oviyam = "";
        registro.value.password_oviyam = "";
        registro.value.url_oviyam = "";
        registro.value.tap_oviyam = "";
        registro.value.plantilla = "";
        registro.value.plantilla_rx = "";
        registro.value.plantilla_ecografia = "";
        registro.value.estado = 1;

        abrirSidebar();
        errores.value = {};
    }
}

function limpiar() {
    resetFileInputs();
    actualizar.value = false;
    tituloModal.value = "Nuevo registro";
    registro.value.id = 0;
    registro.value.nom_sede = "";
    registro.value.email_repor = "";
    registro.value.ip_dcm = "";
    registro.value.bd_dcm = "";
    registro.value.puerto_dcm = "";
    registro.value.usuario_dcm = "";
    registro.value.password_dcm = "";
    registro.value.usuario_oviyam = "";
    registro.value.password_oviyam = "";
    registro.value.url_oviyam = "";
    registro.value.tap_oviyam = "";
    registro.value.plantilla = "";
    registro.value.plantilla_rx = "";
    registro.value.plantilla_ecografia = "";
    registro.value.estado = 1;

    cerrarSidebar();
    errores.value = {};
}

onMounted(() => {
    ListarDatos();
});

onBeforeUnmount(() => {
    safeDestroyDataTable(dt.value || "#tablaSedes");
});
</script>

<style scoped>
.sidebar-backdrop {
    position: fixed;
    top: 0;
    left: 0;
    width: 100vw;
    height: 100vh;
    background-color: rgba(0, 0, 0, 0.5);
    z-index: 1090;
}

.right-sidebar {
    position: fixed;
    right: -50%;
    width: 50%;
    z-index: 1100;
    background: #ffffff;
    top: 0px;
    padding-bottom: 20px;
    height: 100%;
    box-shadow: -5px 0 25px rgba(0, 0, 0, 0.15);
    transition:
        right 0.35s cubic-bezier(0.16, 1, 0.3, 1),
        visibility 0.35s;
    visibility: hidden;
    pointer-events: none;
    overflow-y: auto;
}

.shw-rside {
    right: 0px !important;
    visibility: visible !important;
    pointer-events: auto !important;
}

@media (max-width: 767px) {
    .right-sidebar {
        width: 100% !important;
        right: -100% !important;
    }
}
</style>
