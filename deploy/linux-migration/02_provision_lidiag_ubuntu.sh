#!/usr/bin/env bash
set -Eeuo pipefail

# ==============================================================================
# Aprovisionamiento de servidor Ubuntu/Debian para LIDiag Central
# Stack: Apache2 + PHP 8.4-FPM + sqlsrv/pdo_sqlsrv + MySQL 8 + Node 20 +
#        Composer + patch + FFmpeg + LibreOffice + Python venv (Whisper CPU)
# ==============================================================================

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
TEMPLATES_DIR="${SCRIPT_DIR}/templates"

DOMAIN="lidiag.com"
NEW_IP=""
REPORTES_IP=""
APP_DIR="/var/www/lidiag"
BACKUP_DIR="/var/backups/lidiag"
PHP_VERSION="8.4"
NODE_MAJOR="20"
SKIP_UFW=false
SKIP_WHISPER=false
INSTALL_MYSQL_84=false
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
    --domain DOMINIO          Dominio publico principal (default: lidiag.com)
    --new-ip IP               Nueva IP interna/MPLS del servidor LIDiag
    --reportes-ip IP          Nueva IP interna/MPLS del servidor LIDiag Reportes
    --app-dir RUTA            Directorio de la aplicacion (default: /var/www/lidiag)
    --backup-dir RUTA         Directorio de backups (default: /var/backups/lidiag)
    --skip-ufw                No modificar reglas UFW
    --skip-whisper            Omitir creacion de venv Python / Whisper
    --mysql-84                Instalar MySQL 8.4 LTS desde repo.mysql.com (paridad con prod 8.4.3)
    --dry-run                 Simula comandos sin aplicar cambios
    -h, --help                Muestra esta ayuda
EOF
    exit "${1:-0}"
}

while [[ $# -gt 0 ]]; do
    case "$1" in
        --domain) DOMAIN="$2"; shift 2 ;;
        --new-ip) NEW_IP="$2"; shift 2 ;;
        --reportes-ip) REPORTES_IP="$2"; shift 2 ;;
        --app-dir) APP_DIR="$2"; shift 2 ;;
        --backup-dir) BACKUP_DIR="$2"; shift 2 ;;
        --skip-ufw) SKIP_UFW=true; shift ;;
        --skip-whisper) SKIP_WHISPER=true; shift ;;
        --mysql-84) INSTALL_MYSQL_84=true; shift ;;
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
    OS_VERSION_ID="${VERSION_ID:-}"
    OS_CODENAME="${VERSION_CODENAME:-}"

    if [[ "${OS_ID}" != "ubuntu" && "${OS_ID}" != "debian" ]]; then
        log_error "SO no soportado: ${OS_ID}. Se requiere ubuntu o debian."
        exit 1
    fi
    log_info "Sistema detectado: ${OS_ID} ${OS_VERSION_ID} (${OS_CODENAME})"
}

install_base_packages() {
    log_info "Actualizando indices apt e instalando utilidades base..."
    export DEBIAN_FRONTEND=noninteractive
    run_cmd apt-get update -y
    run_cmd apt-get install -y \
        ca-certificates curl gnupg lsb-release software-properties-common \
        apt-transport-https build-essential pkg-config git unzip zip rsync patch \
        ffmpeg libreoffice-writer libreoffice-common \
        fonts-liberation fonts-dejavu fonts-crosextra-carlito fonts-crosextra-caladea \
        python3 python3-venv python3-pip \
        apache2 certbot python3-certbot-apache ufw cron unixodbc unixodbc-dev

    if [[ "${INSTALL_MYSQL_84}" == "true" ]]; then
        log_info "Configurando repositorio oficial MySQL 8.4 LTS (paridad con produccion Windows 8.4.3)..."
        run_shell "curl -fsSL https://dev.mysql.com/get/mysql-apt-config_0.8.32-1_all.deb -o /tmp/mysql-apt-config.deb && DEBIAN_FRONTEND=noninteractive dpkg -i /tmp/mysql-apt-config.deb && rm -f /tmp/mysql-apt-config.deb"
        run_shell "printf 'mysql-apt-config mysql-apt-config/select-server select mysql-8.4-lts\n' | debconf-set-selections"
        run_shell "DEBIAN_FRONTEND=noninteractive dpkg-reconfigure mysql-apt-config"
        run_cmd apt-get update -y
        run_cmd apt-get install -y mysql-server
    else
        log_info "Instalando mysql-server desde repositorios del SO..."
        run_cmd apt-get install -y mysql-server
    fi
}

install_php_stack() {
    log_info "Agregando repositorio PHP ${PHP_VERSION}..."
    if [[ "${OS_ID}" == "ubuntu" ]]; then
        run_cmd add-apt-repository -y ppa:ondrej/php
    else
        run_shell "curl -sSLo /tmp/debsuryorg-archive-keyring.deb https://packages.sury.org/debsuryorg-archive-keyring.deb && dpkg -i /tmp/debsuryorg-archive-keyring.deb && echo \"deb [signed-by=/usr/share/keyrings/deb.sury.org-php.gpg] https://packages.sury.org/php/ ${OS_CODENAME} main\" > /etc/apt/sources.list.d/php.list && rm -f /tmp/debsuryorg-archive-keyring.deb"
    fi
    run_cmd apt-get update -y
    run_cmd apt-get install -y \
        "php${PHP_VERSION}" "php${PHP_VERSION}-fpm" "php${PHP_VERSION}-cli" \
        "php${PHP_VERSION}-common" "php${PHP_VERSION}-mysql" "php${PHP_VERSION}-mbstring" \
        "php${PHP_VERSION}-xml" "php${PHP_VERSION}-bcmath" "php${PHP_VERSION}-curl" \
        "php${PHP_VERSION}-zip" "php${PHP_VERSION}-gd" "php${PHP_VERSION}-intl" \
        "php${PHP_VERSION}-soap" "php${PHP_VERSION}-dev" php-pear

    run_cmd update-alternatives --set php "/usr/bin/php${PHP_VERSION}" || true
}

install_sqlsrv_drivers() {
    log_info "Instalando Microsoft ODBC Driver 18 for SQL Server (msodbcsql18)..."
    local ms_repo_url
    if [[ "${OS_ID}" == "ubuntu" ]]; then
        ms_repo_url="https://packages.microsoft.com/config/ubuntu/${OS_VERSION_ID}/packages-microsoft-prod.deb"
    else
        ms_repo_url="https://packages.microsoft.com/config/debian/${OS_VERSION_ID%%.*}/packages-microsoft-prod.deb"
    fi
    run_shell "curl -fsSL '${ms_repo_url}' -o /tmp/packages-microsoft-prod.deb && dpkg -i /tmp/packages-microsoft-prod.deb && rm -f /tmp/packages-microsoft-prod.deb"
    run_cmd apt-get update -y
    run_shell "ACCEPT_EULA=Y DEBIAN_FRONTEND=noninteractive apt-get install -y msodbcsql18 mssql-tools18"

    log_info "Compilando e instalando extensiones PECL sqlsrv y pdo_sqlsrv para PHP ${PHP_VERSION}..."
    run_shell "pecl -d php_suffix=${PHP_VERSION} config-set php_ini /etc/php/${PHP_VERSION}/cli/php.ini" || true
    if [[ "${DRY_RUN}" == "true" ]]; then
        printf '[DRY-RUN] pecl install sqlsrv pdo_sqlsrv && habilitacion en mods-available\n'
        return 0
    fi

    if ! php -m | grep -qi '^sqlsrv$'; then
        yes '' | pecl install sqlsrv
    else
        log_info "Extension sqlsrv ya esta cargada."
    fi
    if ! php -m | grep -qi '^pdo_sqlsrv$'; then
        yes '' | pecl install pdo_sqlsrv
    else
        log_info "Extension pdo_sqlsrv ya esta cargada."
    fi

    printf '; priority=20\nextension=sqlsrv.so\n' > "/etc/php/${PHP_VERSION}/mods-available/sqlsrv.ini"
    printf '; priority=30\nextension=pdo_sqlsrv.so\n' > "/etc/php/${PHP_VERSION}/mods-available/pdo_sqlsrv.ini"
    phpenmod -v "${PHP_VERSION}" sqlsrv pdo_sqlsrv
}

install_node_and_composer() {
    if ! command -v node &>/dev/null || [[ "$(node -v | sed 's/^v//' | cut -d. -f1)" -lt "${NODE_MAJOR}" ]]; then
        log_info "Instalando Node.js ${NODE_MAJOR}.x..."
        run_shell "curl -fsSL https://deb.nodesource.com/setup_${NODE_MAJOR}.x | bash -"
        run_cmd apt-get install -y nodejs
    else
        log_info "Node.js ya instalado: $(node -v)"
    fi

    if ! command -v composer &>/dev/null; then
        log_info "Instalando Composer globalmente..."
        run_shell "curl -fsSL https://getcomposer.org/installer -o /tmp/composer-setup.php && php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer && rm -f /tmp/composer-setup.php"
    else
        log_info "Composer ya instalado: $(composer --version | head -n1)"
    fi
}

configure_php_ini() {
    log_info "Configurando limites de php.ini (FPM y CLI)..."
    local ini_file
    for sapi in fpm cli; do
        ini_file="/etc/php/${PHP_VERSION}/${sapi}/conf.d/99-lidiag.ini"
        if [[ "${DRY_RUN}" == "true" ]]; then
            printf '[DRY-RUN] escribir %s\n' "${ini_file}"
            continue
        fi
        cat > "${ini_file}" <<'EOF'
upload_max_filesize = 2048M
post_max_size = 2048M
max_execution_time = 600
max_input_time = 600
memory_limit = 1024M
max_input_vars = 5000
date.timezone = America/Bogota
EOF
    done
    run_cmd systemctl enable "php${PHP_VERSION}-fpm"
    run_cmd systemctl restart "php${PHP_VERSION}-fpm"
}

configure_mysql() {
    local cnf_src="${TEMPLATES_DIR}/mysqld-lidiag.cnf"
    local cnf_dst="/etc/mysql/mysql.conf.d/99-lidiag.cnf"
    if [[ -f "${cnf_src}" ]]; then
        log_info "Instalando configuracion MySQL ${cnf_dst}..."
        log_warn "NOTA: Si necesitas lower_case_table_names=1 en MySQL 8, DEBE configurarse ANTES de inicializar el datadir (/var/lib/mysql)."
        run_cmd cp "${cnf_src}" "${cnf_dst}"
    fi
    run_cmd systemctl enable mysql
    run_cmd systemctl restart mysql
}

configure_directories_and_apache() {
    log_info "Preparando directorios de aplicacion y backups..."
    run_cmd mkdir -p "${APP_DIR}" "${BACKUP_DIR}/dcm_sedes" "/var/www/.cache"
    run_cmd chown -R www-data:www-data "${BACKUP_DIR}" "/var/www/.cache"
    run_cmd chmod -R 775 "${BACKUP_DIR}"

    if [[ -d "${APP_DIR}" ]]; then
        run_cmd chown www-data:www-data "${APP_DIR}"
    fi

    log_info "Habilitando modulos Apache2 y cargando VirtualHost..."
    run_cmd a2enmod proxy_fcgi setenvif rewrite ssl headers expires deflate
    run_cmd a2enconf "php${PHP_VERSION}-fpm"

    local vhost_src="${TEMPLATES_DIR}/apache-lidiag.conf"
    local vhost_dst="/etc/apache2/sites-available/lidiag.conf"
    if [[ -f "${vhost_src}" ]]; then
        if [[ "${DRY_RUN}" == "true" ]]; then
            printf '[DRY-RUN] renderizar %s -> %s (dominio=%s, app_dir=%s)\n' "${vhost_src}" "${vhost_dst}" "${DOMAIN}" "${APP_DIR}"
        else
            sed \
                -e "s|__DOMAIN__|${DOMAIN}|g" \
                -e "s|__APP_DIR__|${APP_DIR}|g" \
                -e "s|__PHP_VERSION__|${PHP_VERSION}|g" \
                "${vhost_src}" > "${vhost_dst}"
            a2ensite lidiag.conf
            a2dissite 000-default.conf || true
        fi
    else
        log_warn "No se encontro plantilla ${vhost_src}; omitiendo VirtualHost."
    fi
    run_cmd systemctl enable apache2
    run_cmd systemctl reload apache2 || run_cmd systemctl restart apache2
}

install_services_and_cron() {
    log_info "Instalando unidades systemd y cron scheduler..."
    local svc
    for svc in lidiag-transcriptor.service lidiag-telegram-bot.service; do
        if [[ -f "${TEMPLATES_DIR}/${svc}" ]]; then
            if [[ "${DRY_RUN}" == "true" ]]; then
                printf '[DRY-RUN] instalar /etc/systemd/system/%s\n' "${svc}"
            else
                sed -e "s|__APP_DIR__|${APP_DIR}|g" "${TEMPLATES_DIR}/${svc}" > "/etc/systemd/system/${svc}"
            fi
        fi
    done

    if [[ -f "${TEMPLATES_DIR}/lidiag-scheduler.cron" ]]; then
        if [[ "${DRY_RUN}" == "true" ]]; then
            printf '[DRY-RUN] instalar /etc/cron.d/lidiag-scheduler\n'
        else
            sed -e "s|__APP_DIR__|${APP_DIR}|g" "${TEMPLATES_DIR}/lidiag-scheduler.cron" > /etc/cron.d/lidiag-scheduler
            chmod 644 /etc/cron.d/lidiag-scheduler
        fi
    fi

    run_cmd systemctl daemon-reload
    run_cmd systemctl enable cron
}

setup_whisper_venv() {
    if [[ "${SKIP_WHISPER}" == "true" ]]; then
        log_info "Omitiendo configuracion de Whisper (--skip-whisper)."
        return 0
    fi
    local trans_dir="${APP_DIR}/storage/app_lidiag/transcriptor"
    if [[ ! -f "${trans_dir}/requirements.txt" ]]; then
        log_warn "No existe ${trans_dir}/requirements.txt todavia. Vuelve a ejecutar el paso de Whisper despues de desplegar el codigo."
        return 0
    fi
    log_info "Configurando venv Python CPU-only para Whisper en ${trans_dir}/venv ..."
    run_cmd mkdir -p "${trans_dir}/uploads"
    run_cmd chown -R www-data:www-data "${trans_dir}"
    run_shell "sudo -u www-data python3 -m venv '${trans_dir}/venv'"
    run_shell "sudo -u www-data '${trans_dir}/venv/bin/pip' install --upgrade pip wheel"
    run_shell "sudo -u www-data '${trans_dir}/venv/bin/pip' install torch torchaudio --index-url https://download.pytorch.org/whl/cpu"
    run_shell "sudo -u www-data '${trans_dir}/venv/bin/pip' install fastapi uvicorn openai-whisper python-multipart numpy ffmpeg-python"
    log_info "Precargando modelo Whisper 'base' bajo usuario www-data..."
    run_shell "sudo -u www-data HOME=/var/www '${trans_dir}/venv/bin/python' -c 'import whisper; whisper.load_model(\"base\", device=\"cpu\")'"
    run_cmd systemctl enable lidiag-transcriptor.service
}

configure_ufw() {
    if [[ "${SKIP_UFW}" == "true" ]]; then
        log_info "Omitiendo configuracion UFW (--skip-ufw)."
        return 0
    fi
    log_info "Configurando reglas basicas UFW..."
    run_cmd ufw allow OpenSSH
    run_cmd ufw allow 80/tcp
    run_cmd ufw allow 443/tcp
    run_cmd ufw deny 8001/tcp
    log_warn "Puerto 8001 (Whisper) bloqueado hacia el exterior; solo accesible desde 127.0.0.1."
    log_warn "Recuerda habilitar UFW manualmente cuando confirmes SSH: sudo ufw enable"
}

main() {
    check_environment
    log_info "Iniciando aprovisionamiento LIDiag (domain=${DOMAIN}, new_ip=${NEW_IP:-N/D}, reportes_ip=${REPORTES_IP:-N/D})"
    install_base_packages
    install_php_stack
    install_sqlsrv_drivers
    install_node_and_composer
    configure_php_ini
    configure_mysql
    configure_directories_and_apache
    install_services_and_cron
    setup_whisper_venv
    configure_ufw
    log_info "Aprovisionamiento finalizado. Siguiente paso: clonar repo, configurar .env y ejecutar 04_importar_y_aplicar_linux.sh --role lidiag"
}

main
