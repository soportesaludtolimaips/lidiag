#!/usr/bin/env bash
set -Eeuo pipefail

# ==============================================================================
# Importacion de BD, restauracion opcional de storage y despliegue final en Linux
# Soporta --role lidiag y --role reportes
# ==============================================================================

ROLE=""
APP_DIR=""
SQL_DUMP=""
STORAGE_ARCHIVE=""
SKIP_BUILD=false
DRY_RUN=false
TMPDIR_WORK=""

log_info() { printf '[%s] INFO: %s\n' "$(date +'%Y-%m-%d %H:%M:%S')" "$*"; }
log_warn() { printf '[%s] WARN: %s\n' "$(date +'%Y-%m-%d %H:%M:%S')" "$*" >&2; }
log_error() { printf '[%s] ERROR: %s\n' "$(date +'%Y-%m-%d %H:%M:%S')" "$*" >&2; }

cleanup() {
    if [[ -n "${TMPDIR_WORK}" && -d "${TMPDIR_WORK}" ]]; then
        rm -rf -- "${TMPDIR_WORK}"
    fi
}
trap cleanup EXIT
trap 'log_error "Fallo en linea $LINENO (comando: $BASH_COMMAND)"' ERR

run_cmd() {
    if [[ "$DRY_RUN" == "true" ]]; then
        printf '[DRY-RUN] %s\n' "$*"
        return 0
    fi
    "$@"
}

usage() {
    cat <<EOF
Uso: sudo $0 --role lidiag|reportes [OPCIONES]

Opciones:
    --role ROL                 Obligatorio: lidiag | reportes
    --app-dir RUTA             Directorio de la app (default segun rol)
    --sql-dump RUTA            Archivo dump .sql a importar
    --storage-archive RUTA     Archivo .tar.gz/.zip opcional con storage/app
    --skip-build               Omitir npm ci && npm run build
    --dry-run                  Simula sin ejecutar cambios
    -h, --help                 Muestra esta ayuda
EOF
    exit "${1:-0}"
}

while [[ $# -gt 0 ]]; do
    case "$1" in
        --role) ROLE="$2"; shift 2 ;;
        --app-dir) APP_DIR="$2"; shift 2 ;;
        --sql-dump) SQL_DUMP="$2"; shift 2 ;;
        --storage-archive) STORAGE_ARCHIVE="$2"; shift 2 ;;
        --skip-build) SKIP_BUILD=true; shift ;;
        --dry-run) DRY_RUN=true; shift ;;
        -h|--help) usage 0 ;;
        *) log_error "Opcion desconocida: $1"; usage 1 ;;
    esac
done

if [[ "${ROLE}" != "lidiag" && "${ROLE}" != "reportes" ]]; then
    log_error "Debes especificar --role lidiag o --role reportes."
    usage 1
fi

if [[ -z "${APP_DIR}" ]]; then
    APP_DIR="$([[ "${ROLE}" == "lidiag" ]] && echo "/var/www/lidiag" || echo "/var/www/lidiag-reportes")"
fi

if [[ "${DRY_RUN}" != "true" && "${EUID}" -ne 0 ]]; then
    log_error "Ejecuta este script como root (sudo)."
    exit 1
fi

read_env_var() {
    local key="$1"
    local env_file="${APP_DIR}/.env"
    local val
    val="$(grep -E "^[[:space:]]*${key}[[:space:]]*=" "${env_file}" | tail -n 1 | cut -d '=' -f2- || true)"
    val="${val#"${val%%[![:space:]]*}"}"
    val="${val%"${val##*[![:space:]]}"}"
    val="${val%\"}"
    val="${val#\"}"
    val="${val%\'}"
    val="${val#\'}"
    printf '%s' "${val}"
}

validate_prereqs() {
    [[ -d "${APP_DIR}" ]] || { log_error "No existe APP_DIR: ${APP_DIR}"; exit 1; }
    [[ -f "${APP_DIR}/artisan" ]] || { log_error "No se encontro artisan en ${APP_DIR}"; exit 1; }
    [[ -f "${APP_DIR}/.env" ]] || { log_error "No se encontro ${APP_DIR}/.env"; exit 1; }

    if [[ -n "${SQL_DUMP}" && ! -f "${SQL_DUMP}" ]]; then
        log_error "No existe el dump SQL: ${SQL_DUMP}"
        exit 1
    fi
    if [[ -n "${STORAGE_ARCHIVE}" && ! -f "${STORAGE_ARCHIVE}" ]]; then
        log_error "No existe el archivo de storage: ${STORAGE_ARCHIVE}"
        exit 1
    fi
}

import_database() {
    if [[ -z "${SQL_DUMP}" ]]; then
        log_warn "No se indico --sql-dump; omitiendo importacion de BD."
        return 0
    fi

    if [[ -f "${SQL_DUMP}.sha256" ]]; then
        log_info "Verificando integridad SHA-256 de ${SQL_DUMP}..."
        local dump_dir
        dump_dir="$(dirname -- "${SQL_DUMP}")"
        if [[ "${DRY_RUN}" != "true" ]]; then
            (cd -- "${dump_dir}" && sha256sum -c "$(basename -- "${SQL_DUMP}.sha256")")
        fi
    else
        log_warn "No se encontro ${SQL_DUMP}.sha256; continuando sin verificacion de hash."
    fi

    local db_host db_port db_name db_user db_pass
    db_host="$(read_env_var DB_HOST)"; db_host="${db_host:-127.0.0.1}"
    db_port="$(read_env_var DB_PORT)"; db_port="${db_port:-3306}"
    if [[ "${ROLE}" == "reportes" ]]; then
        db_name="$(read_env_var DB_DATABASE_REPORTES)"
        [[ -n "${db_name}" ]] || db_name="$(read_env_var DB_DATABASE)"
    else
        db_name="$(read_env_var DB_DATABASE)"
    fi
    db_user="$(read_env_var DB_USERNAME)"
    db_pass="$(read_env_var DB_PASSWORD)"

    [[ -n "${db_name}" && -n "${db_user}" ]] || { log_error "DB_DATABASE o DB_USERNAME vacios en .env"; exit 1; }

    TMPDIR_WORK="$(mktemp -d)"
    local clean_sql="${TMPDIR_WORK}/import_clean.sql"
    log_info "Saneando clausulas DEFINER residuales hacia archivo temporal..."
    if [[ "${DRY_RUN}" == "true" ]]; then
        printf '[DRY-RUN] sed sanitize DEFINER %s -> %s\n' "${SQL_DUMP}" "${clean_sql}"
        printf '[DRY-RUN] mysql importar %s en %s@%s:%s/%s\n' "${clean_sql}" "${db_user}" "${db_host}" "${db_port}" "${db_name}"
        return 0
    fi

    sed -E \
        -e 's/DEFINER=`[^`]+`@`[^`]+`[[:space:]]*//g' \
        -e 's/\/\*!50013[[:space:]]+DEFINER=`[^`]+`@`[^`]+`[[:space:]]+SQL SECURITY DEFINER[[:space:]]*\*\///g' \
        -e 's/SQL SECURITY DEFINER/SQL SECURITY INVOKER/g' \
        "${SQL_DUMP}" > "${clean_sql}"

    log_info "Importando BD '${db_name}' en ${db_host}:${db_port}..."
    MYSQL_PWD="${db_pass}" mysql \
        --protocol=tcp \
        --host="${db_host}" \
        --port="${db_port}" \
        --user="${db_user}" \
        --default-character-set=utf8mb4 \
        "${db_name}" < "${clean_sql}"

    log_info "Verificando conteo de tablas y vistas en '${db_name}'..."
    MYSQL_PWD="${db_pass}" mysql --protocol=tcp --host="${db_host}" --port="${db_port}" --user="${db_user}" -N -e \
        "SELECT TABLE_TYPE, COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='${db_name}' GROUP BY TABLE_TYPE;"

    if [[ "${ROLE}" == "lidiag" ]]; then
        local v
        for v in v_dashboard_pendientes_lectura_top_base v_dashboard_pendientes_top_base v_dashboard_pendientes_transcripcion_top_base view_reporte_ecografias; do
            if MYSQL_PWD="${db_pass}" mysql --protocol=tcp --host="${db_host}" --port="${db_port}" --user="${db_user}" -N -e "SELECT 1 FROM \`${db_name}\`.\`${v}\` LIMIT 1;" >/dev/null; then
                log_info "Vista OK: ${v}"
            else
                log_warn "No se pudo consultar la vista: ${v}"
            fi
        done
    fi
}

restore_storage() {
    if [[ -n "${STORAGE_ARCHIVE}" ]]; then
        log_info "Extrayendo archivo de storage: ${STORAGE_ARCHIVE}"
        if [[ "${DRY_RUN}" == "true" ]]; then
            printf '[DRY-RUN] extraer %s en %s\n' "${STORAGE_ARCHIVE}" "${APP_DIR}"
        elif [[ "${STORAGE_ARCHIVE}" == *.tar.gz || "${STORAGE_ARCHIVE}" == *.tgz ]]; then
            tar -xzf "${STORAGE_ARCHIVE}" -C "${APP_DIR}"
        elif [[ "${STORAGE_ARCHIVE}" == *.zip ]]; then
            unzip -o "${STORAGE_ARCHIVE}" -d "${APP_DIR}"
        else
            log_error "Formato no soportado para --storage-archive: ${STORAGE_ARCHIVE}"
            exit 1
        fi
    fi

    log_info "Asegurando subdirectorios de storage y permisos www-data..."
    if [[ "${ROLE}" == "lidiag" ]]; then
        run_cmd mkdir -p \
            "${APP_DIR}/storage/app/audios/tmp" \
            "${APP_DIR}/storage/app/avatars" \
            "${APP_DIR}/storage/app/backup-temp" \
            "${APP_DIR}/storage/app/citas_soportes" \
            "${APP_DIR}/storage/app/files_consentimientos" \
            "${APP_DIR}/storage/app/files_help_desk" \
            "${APP_DIR}/storage/app/firmas_consntimientos" \
            "${APP_DIR}/storage/app/firmas_medicos" \
            "${APP_DIR}/storage/app/img_dicom" \
            "${APP_DIR}/storage/app/logos" \
            "${APP_DIR}/storage/app/plantillas" \
            "${APP_DIR}/storage/app/plantillas_lecturas" \
            "${APP_DIR}/storage/app/public" \
            "${APP_DIR}/storage/app/reporte_lecturas" \
            "${APP_DIR}/storage/app/reporte_lecturas_ecografias" \
            "${APP_DIR}/storage/app/soportes_hc" \
            "${APP_DIR}/storage/app_lidiag/lo_profile" \
            "${APP_DIR}/storage/app_lidiag/microdicom" \
            "${APP_DIR}/storage/app_lidiag/transcriptor/uploads" \
            /var/backups/lidiag/dcm_sedes
        run_cmd chown -R www-data:www-data /var/backups/lidiag
    else
        run_cmd mkdir -p \
            "${APP_DIR}/storage/app/reporte_lecturas" \
            "${APP_DIR}/storage/app/public"
    fi

    run_cmd mkdir -p "${APP_DIR}/storage/framework/cache/data" "${APP_DIR}/storage/framework/sessions" "${APP_DIR}/storage/framework/views" "${APP_DIR}/storage/logs" "${APP_DIR}/bootstrap/cache"
    run_cmd chown -R www-data:www-data "${APP_DIR}/storage" "${APP_DIR}/bootstrap/cache"
    run_cmd chmod -R ug+rwX "${APP_DIR}/storage" "${APP_DIR}/bootstrap/cache"
}

deploy_app() {
    log_info "Instalando dependencias Composer (--no-dev --optimize-autoloader)..."
    run_cmd sudo -u www-data env HOME=/var/www COMPOSER_HOME=/var/www/.composer composer install --working-dir="${APP_DIR}" --no-dev --optimize-autoloader --no-interaction

    if [[ "${SKIP_BUILD}" != "true" ]]; then
        log_info "Compilando assets frontend (npm ci && npm run build)..."
        if [[ "${DRY_RUN}" == "true" ]]; then
            printf '[DRY-RUN] cd %s && npm ci && npm run build\n' "${APP_DIR}"
        else
            (cd -- "${APP_DIR}" && sudo -u www-data env HOME=/var/www npm ci && sudo -u www-data env HOME=/var/www npm run build)
        fi
    else
        log_info "Omitiendo compilacion frontend (--skip-build)."
    fi

    log_info "Creando enlaces simbolicos storage:link y ejecutando migraciones..."
    run_cmd sudo -u www-data php "${APP_DIR}/artisan" storage:link --force || true
    run_cmd sudo -u www-data php "${APP_DIR}/artisan" migrate --force

    if [[ "${ROLE}" == "lidiag" ]]; then
        log_info "Limpiando cache de permisos Spatie y generando caches Laravel..."
        run_cmd sudo -u www-data php "${APP_DIR}/artisan" permissions:cache-reset || true
        run_cmd sudo -u www-data php "${APP_DIR}/artisan" config:cache
        run_cmd sudo -u www-data php "${APP_DIR}/artisan" route:cache
        run_cmd sudo -u www-data php "${APP_DIR}/artisan" view:cache

        local unit
        for unit in lidiag-transcriptor.service lidiag-telegram-bot.service; do
            if systemctl list-unit-files | grep -q "^${unit}"; then
                log_info "Reiniciando servicio ${unit}..."
                run_cmd systemctl restart "${unit}" || log_warn "No se pudo reiniciar ${unit}; revisa journalctl -u ${unit}"
            fi
        done
    else
        log_info "Limpiando config/view/route cache (OBLIGATORIO en lidiag-reportes por fec_lectura)..."
        run_cmd sudo -u www-data php "${APP_DIR}/artisan" config:clear
        run_cmd sudo -u www-data php "${APP_DIR}/artisan" view:clear
        run_cmd sudo -u www-data php "${APP_DIR}/artisan" route:clear
        run_cmd sudo -u www-data php "${APP_DIR}/artisan" about
    fi
}

main() {
    validate_prereqs
    import_database
    restore_storage
    deploy_app
    log_info "Despliegue completado para ${ROLE} en ${APP_DIR}."
}

main
