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
