import axios from "axios";

/**
 * Parsea un valor (numérico o texto con posibles separadores regionales) a un número flotante puro.
 *
 * Flujo del proceso:
 * 1. Valida si el valor es nulo, indefinido o cadena vacía, retornando 0.
 * 2. Limpia espacios en blanco.
 * 3. Normaliza separadores de miles y decimales si viene con formato regional latino/europeo (coma como decimal).
 * 4. Convierte a Number y valida contra isNaN retornando 0 si no es válido.
 *
 * @param {number|string|null|undefined} valor Valor a parsear.
 * @returns {number}
 *
 * @author Jhon Javer Lozano Arce
 * @date 2026-11-30
 */
export function parsearNumero(valor) {
    if (valor === null || valor === undefined || valor === "") return 0;
    const cleanStr = String(valor).trim().replace(/\s+/g, "");
    let normalized = cleanStr;
    if (cleanStr.includes(",") && cleanStr.includes(".")) {
        // Formato con miles y decimales, ej: 1.234,56
        normalized = cleanStr.replace(/\./g, "").replace(",", ".");
    } else if (cleanStr.includes(",")) {
        // Formato con coma como decimal, ej: 407800,0
        normalized = cleanStr.replace(",", ".");
    }
    const num = Number(normalized);
    return isNaN(num) ? 0 : num;
}

/**
 * Formatea un valor numérico como moneda colombiana (COP) sin decimales y con separadores de miles.
 * Retorna la cifra formateada (ej: "407.800" o "815.600"), sin anteponer el signo de moneda para
 * permitir que las plantillas Vue mantengan el prefijo "$" nativo sin duplicaciones.
 *
 * Flujo del proceso:
 * 1. Valida valores vacíos o nulos retornando "0".
 * 2. Parsea y redondea el valor numérico con Math.round para eliminar cualquier residuo decimal (,0 o .00).
 * 3. Aplica toLocaleString con configuración regional es-CO forzando 0 dígitos decimales.
 *
 * @param {number|string|null|undefined} value Valor numérico o texto a formatear.
 * @returns {string}
 *
 * @author Jhon Javer Lozano Arce
 * @date 2026-11-30
 */
export function formatoMoneda(value) {
    if (value === null || value === undefined || value === "") return "0";
    const num = Math.round(parsearNumero(value));
    return num.toLocaleString("es-CO", {
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    });
}

/**
 * Calcula el valor total de una línea de examen multiplicando la cantidad por el valor unitario.
 *
 * Flujo del proceso:
 * 1. Valida la existencia del objeto item.
 * 2. Extrae el valor unitario parseando ValProduc o val_produc.
 * 3. Extrae la cantidad parseando Cantidad o cantidad (fallback a 1 si es 0 o inexistente).
 * 4. Retorna el producto de valor unitario por cantidad.
 *
 * @param {Object} item Registro de atención o producto.
 * @returns {number}
 *
 * @author Jhon Javer Lozano Arce
 * @date 2026-11-30
 */
export function calcularValorTotal(item) {
    if (!item) return 0;
    const valorUnitario = parsearNumero(item.ValProduc ?? item.val_produc ?? 0);
    const cantidad = parsearNumero(item.Cantidad ?? item.cantidad ?? 1) || 1;
    return valorUnitario * cantidad;
}

/**
 * Formatea la cantidad para mostrar un número entero sin decimales innecesarios (ej: "2" en vez de "2.0").
 *
 * Flujo del proceso:
 * 1. Valida valores vacíos o nulos retornando "1".
 * 2. Parsea el número numérico.
 * 3. Si es entero retorna su representación simple en string, de lo contrario formatea con es-CO.
 *
 * @param {number|string|null|undefined} cantidad
 * @returns {string}
 *
 * @author Jhon Javer Lozano Arce
 * @date 2026-11-30
 */
export function formatearCantidad(cantidad) {
    if (cantidad === null || cantidad === undefined || cantidad === "") return "1";
    const num = parsearNumero(cantidad);
    return Number.isInteger(num) ? String(num) : num.toLocaleString("es-CO");
}

/**
 * Limpia delimitadores DICOM (`^`) y espacios múltiples en un fragmento de nombre.
 *
 * @param {string|null|undefined} val Texto original.
 * @returns {string}
 *
 * @author Jhon Javer Lozano Arce
 * @date 2026-12-15
 */
export function limpiarTextoNombrePaciente(val) {
    return String(val || "")
        .replace(/\^/g, " ")
        .replace(/\s+/g, " ")
        .trim();
}

/**
 * Normaliza texto a mayúsculas sin tildes para comparación tolerante a diacríticos.
 *
 * @param {string|null|undefined} val Texto a normalizar.
 * @returns {string}
 *
 * @author Jhon Javer Lozano Arce
 * @date 2026-12-15
 */
function normalizarComparacionNombre(val) {
    return limpiarTextoNombrePaciente(val)
        .normalize("NFD")
        .replace(/[\u0300-\u036f]/g, "")
        .toUpperCase();
}

/**
 * Evalúa si un fragmento (apellido o segundo nombre) ya existe como palabra completa en el texto base.
 *
 * @param {string} baseNorm Texto base ya normalizado.
 * @param {string|null|undefined} fragmento Fragmento a buscar.
 * @returns {boolean}
 *
 * @author Jhon Javer Lozano Arce
 * @date 2026-12-15
 */
function contieneTokenNombre(baseNorm, fragmento) {
    const fragNorm = normalizarComparacionNombre(fragmento);
    if (!baseNorm || !fragNorm) return false;
    const escaped = fragNorm.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
    return new RegExp(`(?:^|\\s)${escaped}(?:\\s|$)`, "i").test(baseNorm);
}

/**
 * Sanea el campo `pri_nom` eliminando delimitadores `^` y removiendo apellidos/segundo nombre
 * incrustados cuando existen como campos separados (`pri_ape`, `seg_ape`, `seg_nom`).
 *
 * @param {string|null|undefined} priNom Primer nombre o nombre crudo de PACS.
 * @param {string|null|undefined} segNom Segundo nombre separado.
 * @param {string|null|undefined} priApe Primer apellido separado.
 * @param {string|null|undefined} segApe Segundo apellido separado.
 * @returns {string}
 *
 * @author Jhon Javer Lozano Arce
 * @date 2026-12-15
 */
export function sanearPrimerNombrePaciente(priNom, segNom = "", priApe = "", segApe = "") {
    const limpio = limpiarTextoNombrePaciente(priNom);
    if (!limpio || !limpio.includes(" ")) return limpio;

    const baseNorm = normalizarComparacionNombre(limpio);
    if (!priApe || !contieneTokenNombre(baseNorm, priApe)) {
        return limpio;
    }

    let palabras = limpio.split(" ");
    for (const token of [priApe, segApe, segNom]) {
        const tokNorm = normalizarComparacionNombre(token);
        if (!tokNorm) continue;
        const tokPartes = tokNorm.split(" ");
        for (let i = 0; i <= palabras.length - tokPartes.length; i++) {
            const segmento = palabras
                .slice(i, i + tokPartes.length)
                .map((w) => normalizarComparacionNombre(w));
            if (segmento.every((w, idx) => w === tokPartes[idx])) {
                palabras.splice(i, tokPartes.length);
                break;
            }
        }
    }

    const resultado = palabras.join(" ").trim();
    return resultado || limpio;
}

/**
 * Formatea y normaliza el nombre completo de un paciente tolerando registros separados
 * (`pri_nom`, `seg_nom`, `pri_ape`, `seg_ape`) y registros legados/DICOM o sincronizaciones
 * donde el campo `pri_nom` ya incluye los apellidos completos o separadores `^`.
 *
 * Flujo del proceso:
 * 1. Si no hay objeto paciente, retorna `fallback`.
 * 2. Limpia caracteres de escape DICOM `^` y colapsa espacios múltiples en cada parte.
 * 3. Evalúa (ignorando tildes) si `pri_nom` ya contiene el primer apellido `pri_ape`. En caso afirmativo,
 *    retorna `pri_nom` limpio para evitar duplicar apellidos en la visualización.
 * 4. Si `pri_nom` ya contiene `seg_nom`, evita duplicar el segundo nombre y concatena los segmentos no vacíos.
 *
 * @param {Object|null|undefined} pac Objeto paciente con `pri_nom`, `seg_nom`, `pri_ape`, `seg_ape`.
 * @param {string} fallback Texto por defecto si el paciente no tiene nombre.
 * @returns {string}
 *
 * @author Jhon Javer Lozano Arce
 * @date 2026-12-15
 */
export function formatearNombrePaciente(pac, fallback = "—") {
    if (!pac) return fallback;

    const nom = limpiarTextoNombrePaciente(pac.pri_nom || pac.PrimerNombre || pac.nombres);
    let seg = limpiarTextoNombrePaciente(pac.seg_nom || pac.SegundoNombre);
    const ap1 = limpiarTextoNombrePaciente(pac.pri_ape || pac.PrimerApellido);
    const ap2 = limpiarTextoNombrePaciente(pac.seg_ape || pac.SegundoApellido);

    const nomNorm = normalizarComparacionNombre(nom);

    if (nom !== "" && ap1 !== "" && nom.includes(" ") && contieneTokenNombre(nomNorm, ap1)) {
        const soloApellidos = normalizarComparacionNombre([ap1, ap2].filter(Boolean).join(" "));
        if (soloApellidos !== "" && nomNorm === soloApellidos && seg !== "") {
            return `${nom} ${seg}`.trim();
        }
        return nom;
    }

    if (seg !== "" && nom.includes(" ") && contieneTokenNombre(nomNorm, seg)) {
        seg = "";
    }

    const partes = [nom, seg, ap1, ap2].filter(Boolean);
    return partes.length > 0 ? partes.join(" ") : fallback;
}

/**
 * Extrae el mensaje legible desde una respuesta de error Axios con responseType "blob".
 *
 * @param {unknown} error Error capturado por Axios.
 * @param {string} fallbackMensaje Mensaje por defecto si no se logra extraer texto.
 * @returns {Promise<string>}
 *
 * @author Jhon Javer Lozano Arce
 * @date 2026-11-30
 */
async function extraerMensajeErrorBlob(error, fallbackMensaje) {
    const data = error?.response?.data;
    if (data instanceof Blob) {
        try {
            const rawText = (await data.text()).trim();
            if (rawText) {
                try {
                    const parsed = JSON.parse(rawText);
                    if (typeof parsed === "string" && parsed.trim()) {
                        return parsed.trim();
                    }
                    if (parsed?.message && typeof parsed.message === "string") {
                        return parsed.message;
                    }
                } catch (_jsonErr) {
                    if (!rawText.startsWith("<")) {
                        return rawText;
                    }
                }
            }
        } catch (_readErr) {
            // Ignorar errores leyendo el blob y caer al fallback
        }
    }

    if (typeof data === "string" && data.trim() && !data.trim().startsWith("<")) {
        return data.trim();
    }

    if (typeof data?.message === "string" && data.message.trim()) {
        return data.message.trim();
    }

    return fallbackMensaje;
}

/**
 * Descarga un archivo binario vía Axios (responseType: "blob") evitando pestañas en blanco
 * ante errores del servidor y lanzando un Error con el mensaje JSON legible del backend.
 *
 * @param {string} url Endpoint de descarga.
 * @param {Object} params Parámetros query a enviar.
 * @param {string} [defaultFilename] Nombre sugerido si no llega Content-Disposition.
 * @param {string} [fallbackError] Mensaje por defecto en caso de fallo.
 * @returns {Promise<void>}
 *
 * @author Jhon Javer Lozano Arce
 * @date 2026-11-30
 */
export async function descargarArchivoBlob(
    url,
    params = {},
    defaultFilename = "reporte.xlsx",
    fallbackError = "No fue posible generar el reporte."
) {
    try {
        const response = await axios.get(url, {
            params,
            responseType: "blob",
            headers: {
                Accept: "application/json, application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, */*",
            },
        });

        const contentType = String(response?.headers?.["content-type"] || "").toLowerCase();
        if (contentType.includes("application/json") || contentType.includes("text/html")) {
            const msg = await extraerMensajeErrorBlob(
                { response: { data: response.data } },
                fallbackError
            );
            throw new Error(msg);
        }

        let filename = defaultFilename;
        const disposition = response?.headers?.["content-disposition"] || "";
        const utf8Match = disposition.match(/filename\*=UTF-8''([^;]+)/i);
        const asciiMatch = disposition.match(/filename="?([^";]+)"?/i);
        if (utf8Match?.[1]) {
            filename = decodeURIComponent(utf8Match[1].trim());
        } else if (asciiMatch?.[1]) {
            filename = asciiMatch[1].trim();
        }

        const blobUrl = window.URL.createObjectURL(new Blob([response.data]));
        const link = document.createElement("a");
        link.href = blobUrl;
        link.setAttribute("download", filename);
        document.body.appendChild(link);
        link.click();
        link.remove();
        setTimeout(() => window.URL.revokeObjectURL(blobUrl), 1000);
    } catch (error) {
        if (error?.response) {
            const msg = await extraerMensajeErrorBlob(error, fallbackError);
            throw new Error(msg);
        }
        throw error instanceof Error ? error : new Error(fallbackError);
    }
}
