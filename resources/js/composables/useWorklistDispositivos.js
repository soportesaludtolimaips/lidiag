import { ref } from "vue";
import axios from "axios";

/**
 * Composable centralizado para consultar los dispositivos de Modality Worklist configurados por sede y módulo,
 * con fallback automático a las estaciones DICOM registradas en el PACS.
 *
 * Flujo del proceso:
 * 1. Resuelve la sede activa desde parámetro o almacenamiento de sesión/local.
 * 2. Consulta `/api/config-worklist-dispositivos` filtrando los equipos activos del módulo.
 * 3. Si no hay dispositivos activos configurados en BD local, consulta `/api/pacientes/worklist-estaciones`
 *    usando la modalidad DICOM indicada (`DX` para Rayos X, `US` para Ecografías).
 * 4. Expone utilitario `resolverStationAet()` para conservar una selección válida o elegir la primera estación.
 *
 * @param {Object} [options={}] Opciones de configuración del módulo.
 * @param {number} [options.moduloId=1] ID del módulo (`1` = Rayos X, `2` = Ecografías).
 * @param {string} [options.modality="DX"] Modalidad DICOM para fallback PACS (`DX` o `US`).
 * @param {string} [options.ubicacionFallback="Consultorio"] Etiqueta de ubicación por defecto si falta.
 * @returns {Object} Refs reactivos y funciones de carga de dispositivos Worklist.
 *
 * @author Jhon Javer Lozano Arce
 * @date 2026-12-03
 */
export function useWorklistDispositivos({
    moduloId = 1,
    modality = "DX",
    ubicacionFallback = "Consultorio",
} = {}) {
    const dispositivosWorklist = ref([]);
    const loadingDispositivos = ref(false);

    function resolverSedeId(sedeId = null) {
        return (
            sedeId || sessionStorage.getItem("ST-sede") || localStorage.getItem("ST-sede") || null
        );
    }

    function resolverStationAet(valorActual = "") {
        if (dispositivosWorklist.value.length === 0) {
            return "";
        }

        const existe =
            Boolean(valorActual) &&
            dispositivosWorklist.value.some((disp) => disp.aet === valorActual);

        return existe ? valorActual : dispositivosWorklist.value[0].aet;
    }

    async function cargarDispositivosWorklist(sedeId = null) {
        loadingDispositivos.value = true;
        dispositivosWorklist.value = [];

        try {
            const idSede = resolverSedeId(sedeId);
            if (!idSede) {
                return [];
            }

            const res = await axios.get("/api/config-worklist-dispositivos", {
                params: { sede_id: idSede, modulo_id: moduloId },
            });

            const items = res.data?.data || res.data || [];
            const activos = Array.isArray(items)
                ? items
                      .filter((d) => Boolean(d.estado))
                      .map((d) => ({
                          aet: d.ae_title || d.codigo,
                          nombre: `${d.nombre} (${d.ae_title || d.codigo}) — ${d.ubicacion || ubicacionFallback}`,
                          station_name: d.nombre,
                          ip: d.ip_address || "",
                      }))
                      .filter((d) => Boolean(d.aet))
                : [];

            if (activos.length > 0) {
                dispositivosWorklist.value = activos;
                return dispositivosWorklist.value;
            }

            const resPacs = await axios.get("/api/pacientes/worklist-estaciones", {
                params: { sede_id: idSede, modality },
            });

            if (resPacs.data?.status === 200 && Array.isArray(resPacs.data?.data)) {
                dispositivosWorklist.value = resPacs.data.data
                    .map((e) => ({
                        aet: e.aet,
                        nombre: e.nombre || e.aet,
                        station_name: e.station_name || e.aet,
                        ip: e.hostname || "",
                    }))
                    .filter((d) => Boolean(d.aet));
            }
        } catch {
            dispositivosWorklist.value = [];
        } finally {
            loadingDispositivos.value = false;
        }

        return dispositivosWorklist.value;
    }

    return {
        dispositivosWorklist,
        loadingDispositivos,
        cargarDispositivosWorklist,
        resolverStationAet,
    };
}
