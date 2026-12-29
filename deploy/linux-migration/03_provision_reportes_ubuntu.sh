#!/usr/bin/env bash
set -Eeuo pipefail

# ==============================================================================
# Aprovisionamiento de servidor Ubuntu/Debian para LIDiag Reportes
# Stack: Apache2 SSL directo + PHP-FPM (>=8.2) + MySQL 8 + Node 20 + Composer
# ==============================================================================

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
TEMPLATES_DIR="${SCRIPT_DIR}/templates"

DOMAIN="lidiag-reportes.com"
NEW_IP=""
LIDIAG_IP=""
APP_DIR="/var/www/lidiag-reportes"
PHP_VERSION="8.4"
NODE_MAJOR="20"
SKIP_UFW=false
DRY_RUN=false

log_info() { printf '[%s] INFO: %s\n' "$(date +'%Y-%m-%d %H:%M:%S')" "$*"; }
log_warn() { printf '[%s] WARN: %s\n' "$(date +'%Y-%m-%d %H:%M:%S')" "$*" >&2; }
log_error() { printf '[%s] ERROR: %s\n' "$(date +'%Y-%m-%d %H:%M:%S')" "$*" >&2; }

trap 'log_error "Fallo en linea $LINENO (comando: $BASH_COMMAND)"' ERR

run_cmd() {
    if [[ "$DRY_RUN" == "true" ]]; then
        printf '[DRY-RUN] %s\n' "$*"
        return 0
    fi
    "$@"
}

run_shell() {
    if [[ "$DRY_RUN" == "true" ]]; then
        printf '[DRY-RUN] bash -c %q\n' "$1"
        return 0
    fi
    bash -c "$1"
}

usage() {
    cat <<EOF
Uso: sudo $0 [OPCIONES]

Opciones:
    --domain DOMINIO          Dominio publico del portal (default: lidiag-reportes.com)
    --new-ip IP               Nueva IP interna/MPLS del servidor LIDiag Reportes
    --lidiag-ip IP            Nueva IP interna/MPLS del servidor LIDiag Central
    --app-dir RUTA            Directorio de la aplicacion (default: /var/www/lidiag-reportes)
    --php-version VER         Version PHP a instalar (default: 8.4; minimo soportado 8.2)
    --skip-ufw                No modificar reglas UFW
    --dry-run                 Simula comandos sin aplicar cambios
    -h, --help                Muestra esta ayuda
EOF
    exit "${1:-0}"
}

while [[ $# -gt 0 ]]; do
    case "$1" in
        --domain) DOMAIN="$2"; shift 2 ;;
        --new-ip) NEW_IP="$2"; shift 2 ;;
        --lidiag-ip) LIDIAG_IP="$2"; shift 2 ;;
        --app-dir) APP_DIR="$2"; shift 2 ;;
        --php-version) PHP_VERSION="$2"; shift 2 ;;
        --skip-ufw) SKIP_UFW=true; shift ;;
        --dry-run) DRY_RUN=true; shift ;;
        -h|--help) usage 0 ;;
        *) log_error "Opcion desconocida: $1"; usage 1 ;;
    esac
done

check_environment() {
    if [[ "${DRY_RUN}" != "true" && "${EUID}" -ne 0 ]]; then
        log_error "Este script debe ejecutarse como root (sudo)."
        exit 1
    fi
    if [[ ! -f /etc/os-release ]]; then
        log_error "No se encontro /etc/os-release. Este script requiere Ubuntu o Debian."
        exit 1
    fi
    # shellcheck source=/dev/null
    source /etc/os-release
    OS_ID="${ID:-unknown}"
    OS_CODENAME="${VERSION_CODENAME:-}"
    if [[ "${OS_ID}" != "ubuntu" && "${OS_ID}" != "debian" ]]; then
        log_error "SO no soportado: ${OS_ID}. Se requiere ubuntu o debian."
        exit 1
    fi
    log_info "Sistema detectado: ${OS_ID} (${OS_CODENAME})"
}

install_packages() {
    export DEBIAN_FRONTEND=noninteractive
    log_info "Instalando paquetes base..."
    run_cmd apt-get update -y
    run_cmd apt-get install -y \
        ca-certificates curl gnupg lsb-release software-properties-common \
        git unzip zip rsync apache2 mysql-server certbot python3-certbot-apache ufw

    log_info "Agregando repositorio PHP ${PHP_VERSION}..."
    if [[ "${OS_ID}" == "ubuntu" ]]; then
        run_cmd add-apt-repository -y ppa:ondrej/php
    else
        run_shell "curl -sSLo /tmp/debsuryorg-archive-keyring.deb https://packages.sury.org/debsuryorg-archive-keyring.deb && dpkg -i /tmp/debsuryorg-archive-keyring.deb && echo \"deb [signed-by=/usr/share/keyrings/deb.sury.org-php.gpg] https://packages.sury.org/php/ ${OS_CODENAME} main\" > /etc/apt/sources.list.d/php.list && rm -f /tmp/debsuryorg-archive-keyring.deb"
    fi
    run_cmd apt-get update -y
    run_cmd apt-get install -y \
        "php${PHP_VERSION}" "php${PHP_VERSION}-fpm" "php${PHP_VERSION}-cli" \
        "php${PHP_VERSION}-mysql" "php${PHP_VERSION}-mbstring" "php${PHP_VERSION}-xml" \
        "php${PHP_VERSION}-bcmath" "php${PHP_VERSION}-curl" "php${PHP_VERSION}-zip" \
        "php${PHP_VERSION}-gd" "php${PHP_VERSION}-intl"
    run_cmd update-alternatives --set php "/usr/bin/php${PHP_VERSION}" || true

    if ! command -v node &>/dev/null || [[ "$(node -v | sed 's/^v//' | cut -d. -f1)" -lt "${NODE_MAJOR}" ]]; then
        log_info "Instalando Node.js ${NODE_MAJOR}.x..."
        run_shell "curl -fsSL https://deb.nodesource.com/setup_${NODE_MAJOR}.x | bash -"
        run_cmd apt-get install -y nodejs
    fi
    if ! command -v composer &>/dev/null; then
        log_info "Instalando Composer..."
        run_shell "curl -fsSL https://getcomposer.org/installer -o /tmp/composer-setup.php && php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer && rm -f /tmp/composer-setup.php"
    fi
}

configure_php_and_apache() {
    local ini_file
    for sapi in fpm cli; do
        ini_file="/etc/php/${PHP_VERSION}/${sapi}/conf.d/99-lidiag-reportes.ini"
        if [[ "${DRY_RUN}" == "true" ]]; then
            printf '[DRY-RUN] escribir %s\n' "${ini_file}"
            continue
        fi
        cat > "${ini_file}" <<'EOF'
upload_max_filesize = 128M
post_max_size = 128M
max_execution_time = 120
memory_limit = 512M
date.timezone = America/Bogota
EOF
    done
    run_cmd systemctl enable "php${PHP_VERSION}-fpm" mysql apache2
    run_cmd systemctl restart "php${PHP_VERSION}-fpm"

    run_cmd mkdir -p "${APP_DIR}"
    run_cmd chown www-data:www-data "${APP_DIR}"

    log_info "Configurando Apache2 SSL directo (sin reverse proxy externo; TRUSTED_PROXIES debe quedar VACIO)..."
    run_cmd a2enmod proxy_fcgi setenvif rewrite ssl headers
    run_cmd a2enconf "php${PHP_VERSION}-fpm"

    local vhost_src="${TEMPLATES_DIR}/apache-reportes.conf"
    local vhost_dst="/etc/apache2/sites-available/lidiag-reportes.conf"
    if [[ -f "${vhost_src}" ]]; then
        if [[ "${DRY_RUN}" == "true" ]]; then
            printf '[DRY-RUN] renderizar %s -> %s\n' "${vhost_src}" "${vhost_dst}"
        else
            sed \
                -e "s|__DOMAIN__|${DOMAIN}|g" \
                -e "s|__APP_DIR__|${APP_DIR}|g" \
                -e "s|__PHP_VERSION__|${PHP_VERSION}|g" \
                "${vhost_src}" > "${vhost_dst}"
            a2ensite lidiag-reportes.conf
            a2dissite 000-default.conf || true
        fi
    fi
    run_cmd systemctl reload apache2 || run_cmd systemctl restart apache2
}

configure_ufw() {
    if [[ "${SKIP_UFW}" == "true" ]]; then
        log_info "Omitiendo configuracion UFW (--skip-ufw)."
        return 0
    fi
    log_info "Configurando reglas UFW sugeridas..."
    run_cmd ufw allow OpenSSH
    run_cmd ufw allow 80/tcp
    run_cmd ufw allow 443/tcp
    log_warn "Recuerda habilitar UFW manualmente tras validar SSH: sudo ufw enable"
    log_warn "Importante: En .env de lidiag-reportes deja TRUSTED_PROXIES= vacio y SESSION_SECURE_COOKIE=true."
}

main() {
    check_environment
    log_info "Aprovisionando LIDiag Reportes (domain=${DOMAIN}, new_ip=${NEW_IP:-N/D}, lidiag_ip=${LIDIAG_IP:-N/D})"
    install_packages
    configure_php_and_apache
    configure_ufw
    log_info "Aprovisionamiento finalizado. Siguiente paso: clonar repo, configurar .env y ejecutar 04_importar_y_aplicar_linux.sh --role reportes"
}

main
