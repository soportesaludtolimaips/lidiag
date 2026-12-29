#!/usr/bin/env bash
set -Eeuo pipefail

# ==============================================================================
# Orquestador maestro de migracion: LIDiag + LIDiag Reportes (Windows -> Linux)
# Fases: preflight | provision | presync | cutover | verify | all
# ==============================================================================

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
LOGS_DIR="${SCRIPT_DIR}/logs"

CONFIG_FILE=""
PHASE=""
TARGET="both"
DRY_RUN=false

log_file=""
init_logging() {
    mkdir -p "${LOGS_DIR}"
    log_file="${LOGS_DIR}/migracion_$(date +'%Y%m%d_%H%M%S').log"
    touch "${log_file}"
}

log_msg() {
    local level="$1"
    shift
    local line
    line="[$(date +'%Y-%m-%d %H:%M:%S')] [${level}] $*"
    printf '%s\n' "${line}"
    if [[ -n "${log_file}" ]]; then
        printf '%s\n' "${line}" >> "${log_file}"
    fi
}

log_info() { log_msg "INFO" "$*"; }
log_warn() { log_msg "WARN" "$*" >&2; }
log_error() { log_msg "ERROR" "$*" >&2; }

trap 'log_error "Fallo en linea $LINENO (comando: $BASH_COMMAND)"' ERR

usage() {
    cat <<EOF
Uso: $0 --config migracion.conf --phase FASE [OPCIONES]

Fases disponibles:
    preflight     Valida configuracion, herramientas locales y conectividad SSH
    provision     Sube scripts, aprovisiona Ubuntu/Debian, crea BDs MySQL y clona repos
    presync       Sincronizacion en caliente de storage/ y carga/parcheo de .env (0 downtime)
    cutover       Delta final, sube dumps, despliega reportes -> lidiag y recarga servicios
    verify        Ejecuta 05_verificar_post_migracion.sh en reportes y lidiag
    all           Ejecuta preflight -> provision -> presync -> cutover -> verify

Opciones:
    --config RUTA        Archivo de configuracion (ver migracion.conf.example)
    --phase FASE         Fase a ejecutar
    --target OBJETIVO    both | lidiag | reportes (default: both)
    --dry-run            Simula todos los comandos sin modificar servidores remotos
    -h, --help           Muestra esta ayuda
EOF
    exit "${1:-0}"
}

while [[ $# -gt 0 ]]; do
    case "$1" in
        --config) CONFIG_FILE="$2"; shift 2 ;;
        --phase) PHASE="$2"; shift 2 ;;
        --target) TARGET="$2"; shift 2 ;;
        --dry-run) DRY_RUN=true; shift ;;
        -h|--help) usage 0 ;;
        *) printf 'ERROR: Opcion desconocida: %s\n' "$1" >&2; usage 1 ;;
    esac
done

if [[ -z "${CONFIG_FILE}" || -z "${PHASE}" ]]; then
    printf 'ERROR: --config y --phase son obligatorios.\n' >&2
    usage 1
fi

case "${PHASE}" in
    preflight|provision|presync|cutover|verify|all) ;;
    *) printf 'ERROR: Fase invalida: %s\n' "${PHASE}" >&2; usage 1 ;;
esac

case "${TARGET}" in
    both|lidiag|reportes) ;;
    *) printf 'ERROR: --target invalido: %s (usa both|lidiag|reportes)\n' "${TARGET}" >&2; usage 1 ;;
esac

if [[ ! -f "${CONFIG_FILE}" ]]; then
    printf 'ERROR: No existe el archivo de configuracion: %s\n' "${CONFIG_FILE}" >&2
    exit 1
fi

# Valores por defecto antes de cargar configuracion
OLD_LIDIAG_IP="10.35.47.4"
NEW_LIDIAG_IP=""
LIDIAG_DOMAIN="lidiag.com"
OLD_REPORTES_IP="10.35.47.5"
NEW_REPORTES_IP=""
REPORTES_DOMAIN="lidiag-reportes.com"

LIDIAG_SSH_USER="root"
LIDIAG_SSH_PORT="22"
LIDIAG_SSH_KEY=""
REPORTES_SSH_USER="root"
REPORTES_SSH_PORT="22"
REPORTES_SSH_KEY=""

LIDIAG_APP_DIR="/var/www/lidiag"
LIDIAG_BACKUP_DIR="/var/backups/lidiag"
LIDIAG_GIT_REPO=""
LIDIAG_GIT_BRANCH="main"
REPORTES_APP_DIR="/var/www/lidiag-reportes"
REPORTES_GIT_REPO=""
REPORTES_GIT_BRANCH="main"

LOCAL_LIDIAG_DUMP=""
LOCAL_LIDIAG_STORAGE_APP=""
LOCAL_LIDIAG_MICRODICOM=""
LOCAL_LIDIAG_ENV=""
LOCAL_REPORTES_DUMP=""
LOCAL_REPORTES_STORAGE_APP=""
LOCAL_REPORTES_ENV=""
LOCAL_EXPORT_DIR=""

LIDIAG_DB_NAME="lidiag"
LIDIAG_DB_USER="lidiag_app"
LIDIAG_DB_PASS=""
REPORTES_DB_NAME="lidiag_reportes"
REPORTES_DB_USER="lidiag_reportes_app"
REPORTES_DB_PASS=""

LIDIAG_PHP_VERSION="8.4"
REPORTES_PHP_VERSION="8.2"
LIDIAG_MYSQL_84="true"
RSYNC_COMPRESS="false"
SKIP_BUILD="false"
SKIP_UFW="false"
SKIP_WHISPER="false"
CHECK_SAHI="true"
CHECK_PACS="true"
RUN_BACKUP_TEST="false"

# shellcheck source=/dev/null
source "${CONFIG_FILE}"
init_logging

includes_target() {
    local name="$1"
    [[ "${TARGET}" == "both" || "${TARGET}" == "${name}" ]]
}

ssh_opts_for() {
    local role="$1"
    local port key
    if [[ "${role}" == "lidiag" ]]; then
        port="${LIDIAG_SSH_PORT}"
        key="${LIDIAG_SSH_KEY}"
    else
        port="${REPORTES_SSH_PORT}"
        key="${REPORTES_SSH_KEY}"
    fi
    local -a opts=(-p "${port}" -o BatchMode=yes -o ConnectTimeout=15 -o StrictHostKeyChecking=accept-new)
    if [[ -n "${key}" ]]; then
        opts+=(-i "${key}")
    fi
    printf '%s\n' "${opts[@]}"
}

ssh_dest_for() {
    local role="$1"
    if [[ "${role}" == "lidiag" ]]; then
        printf '%s@%s' "${LIDIAG_SSH_USER}" "${NEW_LIDIAG_IP}"
    else
        printf '%s@%s' "${REPORTES_SSH_USER}" "${NEW_REPORTES_IP}"
    fi
}

ssh_exec() {
    local role="$1"
    shift
    local remote_cmd="$*"
    local dest
    dest="$(ssh_dest_for "${role}")"
    local -a opts
    mapfile -t opts < <(ssh_opts_for "${role}")

    if [[ "${DRY_RUN}" == "true" ]]; then
        log_info "[DRY-RUN] ssh ${dest}: ${remote_cmd}"
        return 0
    fi
    ssh "${opts[@]}" "${dest}" "${remote_cmd}"
}

rsync_to() {
    local role="$1"
    local src="$2"
    local dst="$3"
    local extra="${4:-}"
    local dest port key
    dest="$(ssh_dest_for "${role}")"
    if [[ "${role}" == "lidiag" ]]; then
        port="${LIDIAG_SSH_PORT}"
        key="${LIDIAG_SSH_KEY}"
    else
        port="${REPORTES_SSH_PORT}"
        key="${REPORTES_SSH_KEY}"
    fi
    local ssh_rsh="ssh -p ${port} -o BatchMode=yes -o StrictHostKeyChecking=accept-new"
    if [[ -n "${key}" ]]; then
        ssh_rsh="${ssh_rsh} -i ${key}"
    fi

    if [[ "${DRY_RUN}" == "true" ]]; then
        log_info "[DRY-RUN] rsync ${extra} '${src}' -> '${dest}:${dst}'"
        return 0
    fi

    if command -v rsync &>/dev/null; then
        local rsync_flags="-av --partial"
        [[ "${RSYNC_COMPRESS}" == "true" ]] && rsync_flags="-avz --partial"
        # shellcheck disable=SC2086
        rsync ${rsync_flags} ${extra} -e "${ssh_rsh}" "${src}" "${dest}:${dst}"
    else
        local -a scp_opts=(-P "${port}" -o BatchMode=yes -o StrictHostKeyChecking=accept-new)
        [[ -n "${key}" ]] && scp_opts+=(-i "${key}")
        log_warn "rsync no disponible localmente; usando scp recursivo (sin delta incremental)."
        scp -r "${scp_opts[@]}" "${src}" "${dest}:${dst}"
    fi
}

resolve_latest_dump() {
    local explicit="$1"
    local role="$2"
    if [[ -n "${explicit}" ]]; then
        printf '%s' "${explicit}"
        return 0
    fi
    if [[ -n "${LOCAL_EXPORT_DIR}" && -d "${LOCAL_EXPORT_DIR}/${role}" ]]; then
        find "${LOCAL_EXPORT_DIR}/${role}" -maxdepth 1 -name "dump_${role}_*_clean.sql" -type f 2>/dev/null | sort | tail -n 1 || true
    fi
}

# ==============================================================================
# FASE 1: PREFLIGHT
# ==============================================================================
run_preflight() {
    log_info "=== FASE: PREFLIGHT (target=${TARGET}, dry_run=${DRY_RUN}) ==="
    local -a required_cmds=(ssh scp)
    local cmd
    for cmd in "${required_cmds[@]}"; do
        if ! command -v "${cmd}" &>/dev/null; then
            log_error "Falta herramienta local requerida: ${cmd}"
            return 1
        fi
    done

    if ! command -v rsync &>/dev/null; then
        log_warn "rsync no esta instalado localmente; presync/cutover usaran scp (mas lento)."
    fi

    if includes_target "lidiag"; then
        [[ -n "${NEW_LIDIAG_IP}" ]] || { log_error "NEW_LIDIAG_IP esta vacia en ${CONFIG_FILE}"; return 1; }
        log_info "Probando SSH hacia LIDiag (${LIDIAG_SSH_USER}@${NEW_LIDIAG_IP}:${LIDIAG_SSH_PORT})..."
        ssh_exec "lidiag" "echo SSH_OK_LIDIAG && uname -a"
    fi

    if includes_target "reportes"; then
        [[ -n "${NEW_REPORTES_IP}" ]] || { log_error "NEW_REPORTES_IP esta vacia en ${CONFIG_FILE}"; return 1; }
        log_info "Probando SSH hacia LIDiag Reportes (${REPORTES_SSH_USER}@${NEW_REPORTES_IP}:${REPORTES_SSH_PORT})..."
        ssh_exec "reportes" "echo SSH_OK_REPORTES && uname -a"
    fi

    if [[ "${PHASE}" == "cutover" || "${PHASE}" == "all" ]]; then
        if includes_target "lidiag"; then
            local ld
            ld="$(resolve_latest_dump "${LOCAL_LIDIAG_DUMP}" "lidiag")"
            if [[ -z "${ld}" || ( "${DRY_RUN}" != "true" && ! -f "${ld}" ) ]]; then
                log_warn "LOCAL_LIDIAG_DUMP no encontrado (${ld:-vacio}); asegurate de ejecutar -Phase export antes del cutover."
            else
                log_info "Dump LIDiag detectado: ${ld}"
            fi
        fi
        if includes_target "reportes"; then
            local rd
            rd="$(resolve_latest_dump "${LOCAL_REPORTES_DUMP}" "reportes")"
            if [[ -z "${rd}" || ( "${DRY_RUN}" != "true" && ! -f "${rd}" ) ]]; then
                log_warn "LOCAL_REPORTES_DUMP no encontrado (${rd:-vacio}); asegurate de ejecutar -Phase export antes del cutover."
            else
                log_info "Dump Reportes detectado: ${rd}"
            fi
        fi
    fi

    log_info "PREFLIGHT completado correctamente."
}

# ==============================================================================
# FASE 2: PROVISION
# ==============================================================================
provision_one() {
    local role="$1"
    local app_dir git_repo git_branch db_name db_user db_pass
    local extra_flags=""
    [[ "${SKIP_UFW}" == "true" ]] && extra_flags="${extra_flags} --skip-ufw"
    [[ "${DRY_RUN}" == "true" ]] && extra_flags="${extra_flags} --dry-run"

    if [[ "${role}" == "lidiag" ]]; then
        app_dir="${LIDIAG_APP_DIR}"
        git_repo="${LIDIAG_GIT_REPO}"
        git_branch="${LIDIAG_GIT_BRANCH}"
        db_name="${LIDIAG_DB_NAME}"
        db_user="${LIDIAG_DB_USER}"
        db_pass="${LIDIAG_DB_PASS}"
        [[ "${SKIP_WHISPER}" == "true" ]] && extra_flags="${extra_flags} --skip-whisper"
    else
        app_dir="${REPORTES_APP_DIR}"
        git_repo="${REPORTES_GIT_REPO}"
        git_branch="${REPORTES_GIT_BRANCH}"
        db_name="${REPORTES_DB_NAME}"
        db_user="${REPORTES_DB_USER}"
        db_pass="${REPORTES_DB_PASS}"
    fi

    log_info "Subiendo paquete de scripts hacia ${role}:/root/lidiag-migration/ ..."
    ssh_exec "${role}" "mkdir -p /root/lidiag-migration"
    rsync_to "${role}" "${SCRIPT_DIR}/" "/root/lidiag-migration/" "--exclude=logs --exclude=migracion.conf"

    if [[ "${role}" == "lidiag" ]]; then
        local mysql84_flag=""
        [[ "${LIDIAG_MYSQL_84}" == "true" ]] && mysql84_flag="--mysql-84"
        log_info "Ejecutando 02_provision_lidiag_ubuntu.sh en ${NEW_LIDIAG_IP}..."
        ssh_exec "lidiag" "bash /root/lidiag-migration/02_provision_lidiag_ubuntu.sh --domain '${LIDIAG_DOMAIN}' --new-ip '${NEW_LIDIAG_IP}' --reportes-ip '${NEW_REPORTES_IP}' --app-dir '${app_dir}' --backup-dir '${LIDIAG_BACKUP_DIR}' ${mysql84_flag} ${extra_flags}"
    else
        log_info "Ejecutando 03_provision_reportes_ubuntu.sh en ${NEW_REPORTES_IP}..."
        ssh_exec "reportes" "bash /root/lidiag-migration/03_provision_reportes_ubuntu.sh --domain '${REPORTES_DOMAIN}' --new-ip '${NEW_REPORTES_IP}' --lidiag-ip '${NEW_LIDIAG_IP}' --app-dir '${app_dir}' --php-version '${REPORTES_PHP_VERSION}' ${extra_flags}"
    fi

    if [[ -n "${db_pass}" ]]; then
        log_info "Creando base de datos '${db_name}' y usuario '${db_user}' en ${role}..."
        ssh_exec "${role}" "mysql -e \"CREATE DATABASE IF NOT EXISTS \\\`${db_name}\\\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; CREATE USER IF NOT EXISTS '${db_user}'@'localhost' IDENTIFIED BY '${db_pass}'; CREATE USER IF NOT EXISTS '${db_user}'@'127.0.0.1' IDENTIFIED BY '${db_pass}'; GRANT ALL PRIVILEGES ON \\\`${db_name}\\\`.* TO '${db_user}'@'localhost'; GRANT ALL PRIVILEGES ON \\\`${db_name}\\\`.* TO '${db_user}'@'127.0.0.1'; FLUSH PRIVILEGES;\""
    else
        log_warn "DB_PASS vacio para ${role}; omitiendo creacion automatica de usuario MySQL."
    fi

    if [[ -n "${git_repo}" ]]; then
        log_info "Clonando/actualizando repositorio (${git_branch}) en ${role}:${app_dir}..."
        ssh_exec "${role}" "if [[ -d '${app_dir}/.git' ]]; then git -C '${app_dir}' fetch origin && git -C '${app_dir}' checkout '${git_branch}' && git -C '${app_dir}' pull --ff-only origin '${git_branch}'; else rm -rf '${app_dir}' && git clone -b '${git_branch}' '${git_repo}' '${app_dir}'; fi && chown -R www-data:www-data '${app_dir}'"

        if [[ "${role}" == "lidiag" && "${SKIP_WHISPER}" != "true" ]]; then
            local whisper_dry_flag=""
            local whisper_mysql_flag=""
            [[ "${DRY_RUN}" == "true" ]] && whisper_dry_flag="--dry-run"
            [[ "${LIDIAG_MYSQL_84}" == "true" ]] && whisper_mysql_flag="--mysql-84"
            log_info "Asegurando venv Python CPU-only para Whisper en ${role}..."
            ssh_exec "lidiag" "if [[ -f '${app_dir}/storage/app_lidiag/transcriptor/requirements.txt' && ! -x '${app_dir}/storage/app_lidiag/transcriptor/venv/bin/uvicorn' ]]; then bash /root/lidiag-migration/02_provision_lidiag_ubuntu.sh --domain '${LIDIAG_DOMAIN}' --new-ip '${NEW_LIDIAG_IP}' --reportes-ip '${NEW_REPORTES_IP}' --app-dir '${app_dir}' --backup-dir '${LIDIAG_BACKUP_DIR}' --skip-ufw ${whisper_mysql_flag} ${whisper_dry_flag}; fi"
        fi
    fi
}

run_provision() {
    log_info "=== FASE: PROVISION (target=${TARGET}) ==="
    if includes_target "reportes"; then
        provision_one "reportes"
    fi
    if includes_target "lidiag"; then
        provision_one "lidiag"
    fi
    log_info "PROVISION completado."
}

# ==============================================================================
# FASE 3: PRESYNC (en caliente, 0 downtime)
# ==============================================================================
patch_remote_env() {
    local role="$1"
    local app_dir="$2"
    local env_path="${app_dir}/.env"
    log_info "Ajustando variables Linux e IPs nuevas en ${role}:${env_path}..."

    if [[ "${role}" == "lidiag" ]]; then
        ssh_exec "lidiag" "python3 - '${env_path}' '${NEW_LIDIAG_IP}' '${NEW_REPORTES_IP}' '${LIDIAG_DOMAIN}' '${REPORTES_DOMAIN}' '${LIDIAG_BACKUP_DIR}' '${LIDIAG_DB_NAME}' '${LIDIAG_DB_USER}' '${LIDIAG_DB_PASS}' <<'PY'
import sys, re
path, new_li, new_re, dom_li, dom_re, bkp_dir, db_name, db_user, db_pass = sys.argv[1:]
with open(path, 'r', encoding='utf-8', errors='replace') as f:
    text = f.read().replace('\r\n', '\n')

updates = {
    'APP_ENV': 'production',
    'APP_DEBUG': 'false',
    'APP_URL': f'https://{dom_li}',
    'MPLS_CENTRAL_HOST': new_li,
    'URL_API_REPORTES': f'https://{new_re}',
    'URL_PORTAL_REPORTES': f'https://{dom_re}/',
    'SANCTUM_STATEFUL_DOMAINS': f'{dom_li},{dom_li}:443,{new_li}',
    'TRUSTED_HOSTS': f'{dom_li},{new_li}',
    'CORS_ALLOWED_ORIGINS': f'https://{dom_li},https://{dom_li}:443',
    'LIBREOFFICE_PATH': '/usr/bin/soffice',
    'FFMPEG_BINARIES': '/usr/bin/ffmpeg',
    'FFPROBE_BINARIES': '/usr/bin/ffprobe',
    'MYSQLDUMP_PATH': '/usr/bin/mysqldump',
    'BACKUP_DESTINATION_PATH': bkp_dir,
    'BACKUP_DCM_DESTINATION_PATH': f'{bkp_dir}/dcm_sedes',
    'TRANSCRIPTOR_SERVICE_URL': 'http://127.0.0.1:8001',
    'SESSION_SECURE_COOKIE': 'true',
}
if db_name:
    updates['DB_HOST'] = '127.0.0.1'
    updates['DB_DATABASE'] = db_name
    updates['DB_USERNAME'] = db_user
if db_pass:
    updates['DB_PASSWORD'] = db_pass

for k, v in updates.items():
    pat = re.compile(rf'^\s*{re.escape(k)}\s*=.*$', re.MULTILINE)
    if pat.search(text):
        text = pat.sub(f'{k}={v}', text)
    else:
        text = text.rstrip('\n') + f'\n{k}={v}\n'

with open(path, 'w', encoding='utf-8', newline='\n') as f:
    f.write(text)
print('ENV_LIDIAG_PATCHED_OK')
PY
chown www-data:www-data '${env_path}' && chmod 640 '${env_path}'"
    else
        ssh_exec "reportes" "python3 - '${env_path}' '${NEW_LIDIAG_IP}' '${REPORTES_DOMAIN}' '${REPORTES_DB_NAME}' '${REPORTES_DB_USER}' '${REPORTES_DB_PASS}' <<'PY'
import sys, re
path, new_li, dom_re, db_name, db_user, db_pass = sys.argv[1:]
with open(path, 'r', encoding='utf-8', errors='replace') as f:
    text = f.read().replace('\r\n', '\n')

updates = {
    'APP_ENV': 'production',
    'APP_DEBUG': 'false',
    'APP_URL': f'https://{dom_re}',
    'TRUSTED_PROXIES': '',
    'SESSION_SECURE_COOKIE': 'true',
    'CORS_ALLOWED_ORIGINS': f'https://{dom_re},https://{new_li}',
}
if db_name:
    updates['DB_HOST'] = '127.0.0.1'
    updates['DB_DATABASE'] = db_name
    updates['DB_DATABASE_REPORTES'] = db_name
    updates['DB_USERNAME'] = db_user
if db_pass:
    updates['DB_PASSWORD'] = db_pass

for k, v in updates.items():
    pat = re.compile(rf'^\s*{re.escape(k)}\s*=.*$', re.MULTILINE)
    if pat.search(text):
        text = pat.sub(f'{k}={v}', text)
    else:
        text = text.rstrip('\n') + f'\n{k}={v}\n'

with open(path, 'w', encoding='utf-8', newline='\n') as f:
    f.write(text)
print('ENV_REPORTES_PATCHED_OK')
PY
chown www-data:www-data '${env_path}' && chmod 640 '${env_path}'"
    fi
}

sync_storage_for() {
    local role="$1"
    if [[ "${role}" == "lidiag" ]]; then
        if [[ -n "${LOCAL_LIDIAG_STORAGE_APP}" ]]; then
            log_info "Sincronizando storage/app hacia LIDiag..."
            ssh_exec "lidiag" "mkdir -p '${LIDIAG_APP_DIR}/storage/app'"
            rsync_to "lidiag" "${LOCAL_LIDIAG_STORAGE_APP%/}/" "${LIDIAG_APP_DIR}/storage/app/" "--exclude=backup-temp --exclude=audios/tmp"
        fi
        if [[ -n "${LOCAL_LIDIAG_MICRODICOM}" ]]; then
            log_info "Sincronizando storage/app_lidiag/microdicom hacia LIDiag..."
            ssh_exec "lidiag" "mkdir -p '${LIDIAG_APP_DIR}/storage/app_lidiag/microdicom'"
            rsync_to "lidiag" "${LOCAL_LIDIAG_MICRODICOM%/}/" "${LIDIAG_APP_DIR}/storage/app_lidiag/microdicom/"
        fi
    else
        if [[ -n "${LOCAL_REPORTES_STORAGE_APP}" ]]; then
            log_info "Sincronizando storage/app hacia LIDiag Reportes..."
            ssh_exec "reportes" "mkdir -p '${REPORTES_APP_DIR}/storage/app'"
            rsync_to "reportes" "${LOCAL_REPORTES_STORAGE_APP%/}/" "${REPORTES_APP_DIR}/storage/app/"
        fi
    fi
}

run_presync() {
    log_info "=== FASE: PRESYNC EN CALIENTE (target=${TARGET}) ==="
    if includes_target "reportes"; then
        sync_storage_for "reportes"
        if [[ -n "${LOCAL_REPORTES_ENV}" ]]; then
            log_info "Subiendo .env base hacia LIDiag Reportes..."
            rsync_to "reportes" "${LOCAL_REPORTES_ENV}" "${REPORTES_APP_DIR}/.env"
            patch_remote_env "reportes" "${REPORTES_APP_DIR}"
        fi
    fi
    if includes_target "lidiag"; then
        sync_storage_for "lidiag"
        if [[ -n "${LOCAL_LIDIAG_ENV}" ]]; then
            log_info "Subiendo .env base hacia LIDiag..."
            rsync_to "lidiag" "${LOCAL_LIDIAG_ENV}" "${LIDIAG_APP_DIR}/.env"
            patch_remote_env "lidiag" "${LIDIAG_APP_DIR}"
        fi
    fi
    log_info "PRESYNC completado."
}

# ==============================================================================
# FASE 4: CUTOVER (ventana de corte)
# Orden critico: primero reportes -> luego lidiag
# ==============================================================================
cutover_one() {
    local role="$1"
    local app_dir dump_path
    if [[ "${role}" == "lidiag" ]]; then
        app_dir="${LIDIAG_APP_DIR}"
        dump_path="$(resolve_latest_dump "${LOCAL_LIDIAG_DUMP}" "lidiag")"
    else
        app_dir="${REPORTES_APP_DIR}"
        dump_path="$(resolve_latest_dump "${LOCAL_REPORTES_DUMP}" "reportes")"
    fi

    sync_storage_for "${role}"

    local remote_dump_arg=""
    if [[ -n "${dump_path}" && ( "${DRY_RUN}" == "true" || -f "${dump_path}" ) ]]; then
        local dump_name
        dump_name="$(basename -- "${dump_path}")"
        log_info "Transfiriendo dump ${dump_name} hacia ${role}:/tmp/migracion_lidiag/ ..."
        ssh_exec "${role}" "mkdir -p /tmp/migracion_lidiag"
        rsync_to "${role}" "${dump_path}" "/tmp/migracion_lidiag/${dump_name}"
        if [[ -f "${dump_path}.sha256" ]]; then
            rsync_to "${role}" "${dump_path}.sha256" "/tmp/migracion_lidiag/${dump_name}.sha256"
        fi
        remote_dump_arg="--sql-dump '/tmp/migracion_lidiag/${dump_name}'"
    else
        log_warn "No se encontro dump para ${role}; se ejecutara 04_importar_y_aplicar_linux.sh sin --sql-dump."
    fi

    local extra_flags=""
    [[ "${SKIP_BUILD}" == "true" ]] && extra_flags="${extra_flags} --skip-build"
    [[ "${DRY_RUN}" == "true" ]] && extra_flags="${extra_flags} --dry-run"

    log_info "Ejecutando 04_importar_y_aplicar_linux.sh en ${role}..."
    ssh_exec "${role}" "bash /root/lidiag-migration/04_importar_y_aplicar_linux.sh --role '${role}' --app-dir '${app_dir}' ${remote_dump_arg} ${extra_flags}"
    local role_php_ver="${LIDIAG_PHP_VERSION}"
    [[ "${role}" == "reportes" ]] && role_php_ver="${REPORTES_PHP_VERSION}"
    ssh_exec "${role}" "systemctl reload 'php${role_php_ver}-fpm' apache2 || systemctl restart 'php${role_php_ver}-fpm' apache2"
}

run_cutover() {
    log_info "=== FASE: CUTOVER (orden: reportes -> lidiag) ==="
    if includes_target "reportes"; then
        cutover_one "reportes"
    fi
    if includes_target "lidiag"; then
        cutover_one "lidiag"
    fi
    log_info "CUTOVER completado. Acciones manuales finales:"
    log_info "  1. Cambiar registros DNS/NAT: ${LIDIAG_DOMAIN} -> ${NEW_LIDIAG_IP:-<NEW_LIDIAG_IP>}, ${REPORTES_DOMAIN} -> ${NEW_REPORTES_IP:-<NEW_REPORTES_IP>}"
    log_info "  2. Emitir TLS si aun no se emitio: sudo certbot --apache -d ${LIDIAG_DOMAIN} / -d ${REPORTES_DOMAIN}"
    log_info "  3. Actualizar mpls_host='${NEW_LIDIAG_IP:-<NEW_LIDIAG_IP>}' en config.json de todas las sedes PACS"
}

# ==============================================================================
# FASE 5: VERIFY
# ==============================================================================
run_verify() {
    log_info "=== FASE: VERIFY (target=${TARGET}) ==="
    local rc=0
    if includes_target "reportes"; then
        log_info "Verificando LIDiag Reportes (${NEW_REPORTES_IP})..."
        if ! ssh_exec "reportes" "bash /root/lidiag-migration/05_verificar_post_migracion.sh --role reportes --app-dir '${REPORTES_APP_DIR}' --url 'https://${REPORTES_DOMAIN}'"; then
            log_error "Verificacion FAILED en lidiag-reportes"
            rc=1
        fi
    fi
    if includes_target "lidiag"; then
        local vflags="--role lidiag --app-dir '${LIDIAG_APP_DIR}' --url 'https://${LIDIAG_DOMAIN}' --reportes-url 'https://${NEW_REPORTES_IP}'"
        [[ "${CHECK_SAHI}" == "true" ]] && vflags="${vflags} --check-sahi"
        [[ "${CHECK_PACS}" == "true" ]] && vflags="${vflags} --check-pacs"
        [[ "${RUN_BACKUP_TEST}" == "true" ]] && vflags="${vflags} --run-backup-test"
        log_info "Verificando LIDiag Central (${NEW_LIDIAG_IP})..."
        if ! ssh_exec "lidiag" "bash /root/lidiag-migration/05_verificar_post_migracion.sh ${vflags}"; then
            log_error "Verificacion FAILED en lidiag"
            rc=1
        fi
    fi
    if [[ "${rc}" -eq 0 ]]; then
        log_info "VERIFY completado sin fallos criticos. Log: ${log_file}"
    else
        log_error "VERIFY finalizo con fallos. Revisa el log: ${log_file}"
    fi
    return "${rc}"
}

main() {
    log_info "Orquestador iniciado | phase=${PHASE} | target=${TARGET} | dry_run=${DRY_RUN} | config=${CONFIG_FILE}"
    case "${PHASE}" in
        preflight) run_preflight ;;
        provision) run_provision ;;
        presync)   run_presync ;;
        cutover)   run_cutover ;;
        verify)    run_verify ;;
        all)
            run_preflight
            run_provision
            run_presync
            run_cutover
            run_verify
            ;;
    esac
    log_info "Orquestacion finalizada (${PHASE}). Log guardado en: ${log_file}"
}

main
