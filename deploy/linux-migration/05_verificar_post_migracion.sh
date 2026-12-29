#!/usr/bin/env bash
set -Eeuo pipefail

# ==============================================================================
# Verificacion integral post-migracion para LIDiag y LIDiag Reportes en Linux
# ==============================================================================

ROLE=""
APP_DIR=""
APP_URL=""
REPORTES_URL=""
CHECK_SAHI=false
CHECK_PACS=false
RUN_BACKUP_TEST=false

PASS_COUNT=0
WARN_COUNT=0
FAIL_COUNT=0
TMPDIR_WORK=""

cleanup() {
    if [[ -n "${TMPDIR_WORK}" && -d "${TMPDIR_WORK}" ]]; then
        rm -rf -- "${TMPDIR_WORK}"
    fi
}
trap cleanup EXIT

pass() { PASS_COUNT=$((PASS_COUNT + 1)); printf '[PASS] %s\n' "$*"; }
warn() { WARN_COUNT=$((WARN_COUNT + 1)); printf '[WARN] %s\n' "$*"; }
fail() { FAIL_COUNT=$((FAIL_COUNT + 1)); printf '[FAIL] %s\n' "$*" >&2; }

usage() {
    cat <<EOF
Uso: sudo $0 --role lidiag|reportes [OPCIONES]

Opciones:
    --role ROL               Obligatorio: lidiag | reportes
    --app-dir RUTA           Directorio de la app (default segun rol)
    --url URL                URL local/publica de la app a probar
    --reportes-url URL       URL API de lidiag-reportes (para validar desde lidiag)
    --check-sahi             Probar conectividad TCP hacia SAHI SQL Server (1433)
    --check-pacs             Probar conectividad TCP hacia sedes PACS activas
    --run-backup-test        Ejecutar php artisan lidiag:backup --only-db (solo lidiag)
    -h, --help               Muestra esta ayuda
EOF
    exit "${1:-0}"
}

while [[ $# -gt 0 ]]; do
    case "$1" in
        --role) ROLE="$2"; shift 2 ;;
        --app-dir) APP_DIR="$2"; shift 2 ;;
        --url) APP_URL="$2"; shift 2 ;;
        --reportes-url) REPORTES_URL="$2"; shift 2 ;;
        --check-sahi) CHECK_SAHI=true; shift ;;
        --check-pacs) CHECK_PACS=true; shift ;;
        --run-backup-test) RUN_BACKUP_TEST=true; shift ;;
        -h|--help) usage 0 ;;
        *) printf 'Opcion desconocida: %s\n' "$1" >&2; usage 1 ;;
    esac
done

if [[ "${ROLE}" != "lidiag" && "${ROLE}" != "reportes" ]]; then
    usage 1
fi
if [[ -z "${APP_DIR}" ]]; then
    APP_DIR="$([[ "${ROLE}" == "lidiag" ]] && echo "/var/www/lidiag" || echo "/var/www/lidiag-reportes")"
fi

read_env_var() {
    local key="$1"
    local val
    val="$(grep -E "^[[:space:]]*${key}[[:space:]]*=" "${APP_DIR}/.env" 2>/dev/null | tail -n 1 | cut -d '=' -f2- || true)"
    val="${val#"${val%%[![:space:]]*}"}"
    val="${val%"${val##*[![:space:]]}"}"
    val="${val%\"}"; val="${val#\"}"
    val="${val%\'}"; val="${val#\'}"
    printf '%s' "${val}"
}

check_php_ext() {
    local ext="$1"
    if php -m | grep -qi "^${ext}$"; then
        pass "Extension PHP cargada: ${ext}"
    else
        fail "Falta extension PHP: ${ext}"
    fi
}

check_tcp() {
    local host="$1"
    local port="$2"
    local label="$3"
    if timeout 5 bash -c "exec 3<>/dev/tcp/${host}/${port}" 2>/dev/null; then
        pass "TCP OK hacia ${label} (${host}:${port})"
    else
        fail "Sin conectividad TCP hacia ${label} (${host}:${port})"
    fi
}

verify_lidiag() {
    local php_ver
    php_ver="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
    if php -r 'exit(version_compare(PHP_VERSION, "8.4.0", ">=") ? 0 : 1);'; then
        pass "Version PHP OK: ${php_ver}"
    else
        fail "PHP debe ser >= 8.4 (actual: ${php_ver})"
    fi

    local ext
    for ext in pdo_mysql sqlsrv pdo_sqlsrv mbstring fileinfo curl openssl zip gd intl xml bcmath; do
        check_php_ext "${ext}"
    done

    # Binarios externos
    local bin
    for bin in ffmpeg ffprobe mysqldump; do
        if command -v "${bin}" &>/dev/null; then
            pass "Binario disponible: ${bin} ($(command -v "${bin}"))"
        else
            fail "Binario faltante: ${bin}"
        fi
    done

    local soffice=""
    if command -v soffice &>/dev/null; then
        soffice="$(command -v soffice)"
    elif command -v libreoffice &>/dev/null; then
        soffice="$(command -v libreoffice)"
    fi
    if [[ -n "${soffice}" ]]; then
        pass "LibreOffice disponible: ${soffice}"
        TMPDIR_WORK="$(mktemp -d)"
        chmod 777 "${TMPDIR_WORK}"
        printf 'Prueba de conversion PDF LIDiag\n' > "${TMPDIR_WORK}/smoke.txt"
        if sudo -u www-data HOME="${APP_DIR}/storage/app_lidiag/lo_profile" "${soffice}" \
            "-env:UserInstallation=file:///${APP_DIR#/}/storage/app_lidiag/lo_profile" \
            --headless --norestore --convert-to pdf --outdir "${TMPDIR_WORK}" "${TMPDIR_WORK}/smoke.txt" >/dev/null 2>&1 \
            && [[ -s "${TMPDIR_WORK}/smoke.pdf" ]]; then
            pass "Conversion LibreOffice headless a PDF OK (${TMPDIR_WORK}/smoke.pdf)"
        else
            fail "Fallo la conversion LibreOffice headless a PDF bajo www-data"
        fi
    else
        fail "LibreOffice (soffice) no encontrado"
    fi

    # Base de datos, vistas y columna pri_nom
    local db_host db_port db_name db_user db_pass
    db_host="$(read_env_var DB_HOST)"; db_host="${db_host:-127.0.0.1}"
    db_port="$(read_env_var DB_PORT)"; db_port="${db_port:-3306}"
    db_name="$(read_env_var DB_DATABASE)"
    db_user="$(read_env_var DB_USERNAME)"
    db_pass="$(read_env_var DB_PASSWORD)"

    if MYSQL_PWD="${db_pass}" mysql --protocol=tcp -h "${db_host}" -P "${db_port}" -u "${db_user}" -N -e "SELECT 1;" "${db_name}" >/dev/null 2>&1; then
        pass "Conexion MySQL OK (${db_user}@${db_host}:${db_port}/${db_name})"
        local v
        for v in v_dashboard_pendientes_lectura_top_base v_dashboard_pendientes_top_base v_dashboard_pendientes_transcripcion_top_base view_reporte_ecografias; do
            if MYSQL_PWD="${db_pass}" mysql --protocol=tcp -h "${db_host}" -P "${db_port}" -u "${db_user}" -N -e "SELECT COUNT(*) FROM \`${v}\`;" "${db_name}" >/dev/null 2>&1; then
                pass "Vista SQL operativa: ${v}"
            else
                fail "Vista SQL rota o faltante: ${v}"
            fi
        done
        local has_pri_nom
        has_pri_nom="$(MYSQL_PWD="${db_pass}" mysql --protocol=tcp -h "${db_host}" -P "${db_port}" -u "${db_user}" -N -e "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='${db_name}' AND TABLE_NAME='pacientes' AND COLUMN_NAME='pri_nom';" 2>/dev/null || echo 0)"
        if [[ "${has_pri_nom}" == "1" ]]; then
            pass "Columna pacientes.pri_nom presente"
        else
            fail "Columna pacientes.pri_nom ausente"
        fi
    else
        fail "No se pudo conectar a MySQL (${db_user}@${db_host}:${db_port}/${db_name})"
    fi

    # Whisper FastAPI
    if systemctl is-active --quiet lidiag-transcriptor.service; then
        pass "Servicio systemd activo: lidiag-transcriptor.service"
    else
        warn "Servicio lidiag-transcriptor.service no activo"
    fi
    local health_json
    if health_json="$(curl -sf --max-time 10 http://127.0.0.1:8001/health 2>/dev/null)"; then
        if grep -q '"status":"ok"' <<<"${health_json}" && grep -q '"model_loaded":true' <<<"${health_json}"; then
            pass "Whisper /health OK: ${health_json}"
        else
            warn "Whisper responde pero sin modelo cargado: ${health_json}"
        fi
    else
        fail "Whisper no responde en http://127.0.0.1:8001/health"
    fi

    # Telegram Bot & Cron
    if systemctl is-active --quiet lidiag-telegram-bot.service; then
        pass "Servicio systemd activo: lidiag-telegram-bot.service"
    else
        warn "Servicio lidiag-telegram-bot.service no activo"
    fi
    if [[ -f /etc/cron.d/lidiag-scheduler ]]; then
        pass "Cron scheduler presente: /etc/cron.d/lidiag-scheduler"
    else
        fail "Falta /etc/cron.d/lidiag-scheduler"
    fi

    # Permisos y symlinks
    local d
    for d in "${APP_DIR}/storage/app/audios" "${APP_DIR}/storage/app/firmas_medicos" "${APP_DIR}/storage/app/reporte_lecturas" "${APP_DIR}/storage/app_lidiag/lo_profile" /var/backups/lidiag /var/backups/lidiag/dcm_sedes; do
        if [[ -d "${d}" ]] && sudo -u www-data test -w "${d}"; then
            pass "Escritura www-data OK: ${d}"
        else
            fail "Sin permiso de escritura www-data o no existe: ${d}"
        fi
    done
    local lnk
    for lnk in "${APP_DIR}/public/storage" "${APP_DIR}/public/microdicom"; do
        if [[ -L "${lnk}" && -e "${lnk}" ]]; then
            pass "Symlink valido: ${lnk}"
        else
            warn "Symlink ausente o roto: ${lnk}"
        fi
    done

    # Conectividad HTTP
    local target_url="${APP_URL:-$(read_env_var APP_URL)}"
    if [[ -n "${target_url}" ]]; then
        local code
        code="$(curl -sk -o /dev/null -w '%{http_code}' --max-time 10 "${target_url%/}/up" || echo 000)"
        if [[ "${code}" == "200" ]]; then
            pass "Healthcheck HTTP OK: ${target_url%/}/up (HTTP ${code})"
        else
            warn "Healthcheck HTTP devolvio ${code} en ${target_url%/}/up"
        fi
    fi

    local rep_url="${REPORTES_URL:-$(read_env_var URL_API_REPORTES)}"
    if [[ -n "${rep_url}" ]]; then
        local rcode
        rcode="$(curl -sk -o /dev/null -w '%{http_code}' --max-time 10 -X POST "${rep_url%/}/api/almacenarLectura" || echo 000)"
        if [[ "${rcode}" == "401" || "${rcode}" == "403" || "${rcode}" == "422" ]]; then
            pass "Conectividad hacia LIDiag Reportes OK (${rep_url%/}/api/almacenarLectura -> HTTP ${rcode} sin firma)"
        else
            fail "Respuesta inesperada desde LIDiag Reportes (${rep_url%/}/api/almacenarLectura -> HTTP ${rcode})"
        fi
    else
        warn "URL_API_REPORTES no definida en .env"
    fi

    if [[ "${CHECK_SAHI}" == "true" ]]; then
        local sahi_host sahi_port
        sahi_host="$(read_env_var DB_HOST_SQLSRV)"
        sahi_port="$(read_env_var DB_PORT_SQLSRV)"; sahi_port="${sahi_port:-1433}"
        if [[ -n "${sahi_host}" ]]; then
            check_tcp "${sahi_host}" "${sahi_port}" "SAHI SQL Server (.env)"
        fi
    fi

    if [[ "${CHECK_PACS}" == "true" ]]; then
        local rows
        rows="$(MYSQL_PWD="${db_pass}" mysql --protocol=tcp -h "${db_host}" -P "${db_port}" -u "${db_user}" -N -e "SELECT nom_sede, ip_dcm, IFNULL(puerto_dcm, 3306) FROM config_sedes WHERE estado=1 AND ip_dcm IS NOT NULL AND ip_dcm!='';" "${db_name}" 2>/dev/null || true)"
        if [[ -n "${rows}" ]]; then
            while IFS=$'\t' read -r sede_nom ip_dcm port_dcm; do
                check_tcp "${ip_dcm}" "${port_dcm}" "PACS ${sede_nom}"
            done <<< "${rows}"
        else
            warn "No se encontraron sedes PACS activas con ip_dcm."
        fi
    fi

    if [[ "${RUN_BACKUP_TEST}" == "true" ]]; then
        if sudo -u www-data php "${APP_DIR}/artisan" lidiag:backup --only-db; then
            pass "Backup de prueba lidiag:backup --only-db OK"
        else
            fail "Fallo backup de prueba lidiag:backup --only-db"
        fi
    fi
}

verify_reportes() {
    local php_ver
    php_ver="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
    if php -r 'exit(version_compare(PHP_VERSION, "8.2.0", ">=") ? 0 : 1);'; then
        pass "Version PHP OK: ${php_ver}"
    else
        fail "PHP debe ser >= 8.2 (actual: ${php_ver})"
    fi

    local ext
    for ext in pdo_mysql mbstring xml gd zip curl openssl; do
        check_php_ext "${ext}"
    done

    local tp sec dbg hmac
    tp="$(read_env_var TRUSTED_PROXIES)"
    sec="$(read_env_var SESSION_SECURE_COOKIE)"
    dbg="$(read_env_var APP_DEBUG)"
    hmac="$(read_env_var API_HMAC_SECRET)"

    if [[ -z "${tp}" ]]; then
        pass "TRUSTED_PROXIES vacio (correcto para Apache directo)"
    elif [[ "${tp}" == "*" ]]; then
        fail "TRUSTED_PROXIES='*' es inseguro (permite evadir rate limit del login)"
    else
        warn "TRUSTED_PROXIES configurado (${tp}); confirma que hay un reverse proxy real delante"
    fi

    if [[ "${sec,,}" != "false" ]]; then
        pass "SESSION_SECURE_COOKIE seguro (${sec:-default true})"
    else
        warn "SESSION_SECURE_COOKIE=false; debe ser true en HTTPS"
    fi

    if [[ "${dbg,,}" == "false" ]]; then
        pass "APP_DEBUG=false"
    else
        warn "APP_DEBUG=${dbg}; debe ser false en produccion"
    fi

    if [[ -n "${hmac}" ]]; then
        pass "API_HMAC_SECRET definido"
    else
        fail "API_HMAC_SECRET vacio en .env"
    fi

    local db_host db_port db_name db_user db_pass
    db_host="$(read_env_var DB_HOST)"; db_host="${db_host:-127.0.0.1}"
    db_port="$(read_env_var DB_PORT)"; db_port="${db_port:-3306}"
    db_name="$(read_env_var DB_DATABASE_REPORTES)"; [[ -n "${db_name}" ]] || db_name="$(read_env_var DB_DATABASE)"
    db_user="$(read_env_var DB_USERNAME)"
    db_pass="$(read_env_var DB_PASSWORD)"

    if MYSQL_PWD="${db_pass}" mysql --protocol=tcp -h "${db_host}" -P "${db_port}" -u "${db_user}" -N -e "SELECT 1;" "${db_name}" >/dev/null 2>&1; then
        pass "Conexion MySQL OK (${db_user}@${db_host}:${db_port}/${db_name})"
        local col_fec col_login
        col_fec="$(MYSQL_PWD="${db_pass}" mysql --protocol=tcp -h "${db_host}" -P "${db_port}" -u "${db_user}" -N -e "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='${db_name}' AND TABLE_NAME='lecturas' AND COLUMN_NAME='fec_lectura';" 2>/dev/null || echo 0)"
        col_login="$(MYSQL_PWD="${db_pass}" mysql --protocol=tcp -h "${db_host}" -P "${db_port}" -u "${db_user}" -N -e "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='${db_name}' AND TABLE_NAME='users' AND COLUMN_NAME='login';" 2>/dev/null || echo 0)"
        [[ "${col_fec}" == "1" ]] && pass "Columna lecturas.fec_lectura presente" || fail "Columna lecturas.fec_lectura ausente"
        [[ "${col_login}" == "1" ]] && pass "Columna users.login presente" || fail "Columna users.login ausente"
    else
        fail "No se pudo conectar a MySQL (${db_user}@${db_host}:${db_port}/${db_name})"
    fi

    if [[ -d "${APP_DIR}/storage/app/reporte_lecturas" ]] && sudo -u www-data test -w "${APP_DIR}/storage/app/reporte_lecturas"; then
        pass "Escritura www-data OK: ${APP_DIR}/storage/app/reporte_lecturas"
    else
        fail "Sin escritura www-data en ${APP_DIR}/storage/app/reporte_lecturas"
    fi

    if [[ -L "${APP_DIR}/public/storage" && -e "${APP_DIR}/public/storage" ]]; then
        pass "Symlink public/storage valido"
    else
        warn "Symlink public/storage ausente o roto"
    fi

    local target_url="${APP_URL:-$(read_env_var APP_URL)}"
    if [[ -n "${target_url}" ]]; then
        local login_code api_code
        login_code="$(curl -sk -o /dev/null -w '%{http_code}' --max-time 10 "${target_url%/}/login" || echo 000)"
        api_code="$(curl -sk -o /dev/null -w '%{http_code}' --max-time 10 -X POST "${target_url%/}/api/almacenarLectura" || echo 000)"
        [[ "${login_code}" == "200" ]] && pass "GET /login OK (HTTP ${login_code})" || warn "GET /login devolvio HTTP ${login_code}"
        if [[ "${api_code}" == "401" || "${api_code}" == "403" || "${api_code}" == "422" ]]; then
            pass "POST /api/almacenarLectura sin firma protegido (HTTP ${api_code})"
        else
            fail "POST /api/almacenarLectura sin firma devolvio HTTP ${api_code}"
        fi
    fi
}

main() {
    printf '=== Verificacion post-migracion (%s | %s) ===\n' "${ROLE}" "${APP_DIR}"
    if [[ "${ROLE}" == "lidiag" ]]; then
        verify_lidiag
    else
        verify_reportes
    fi
    printf '\n=== Resumen: PASS=%d WARN=%d FAIL=%d ===\n' "${PASS_COUNT}" "${WARN_COUNT}" "${FAIL_COUNT}"
    if [[ "${FAIL_COUNT}" -gt 0 ]]; then
        exit 1
    fi
    exit 0
}

main
