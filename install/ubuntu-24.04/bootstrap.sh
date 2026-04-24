#!/usr/bin/env bash

set -Eeuo pipefail

INSTALLER_STATE_DIR="/var/lib/unified-hosting-installer"
INSTALLER_STATE_FILE="${INSTALLER_STATE_DIR}/bootstrap.state"
INSTALLER_CONFIG_FILE="${INSTALLER_STATE_DIR}/installer.env"
INSTALLER_WORK_DIR="/tmp/unified-hosting-installer"

APP_NAME_DEFAULT="Unified Hosting Platform"
APP_SYSTEM_USER_DEFAULT="unifiedhosting"
APP_INSTALL_PATH_DEFAULT="/opt/unified-hosting-platform"
GITHUB_BRANCH_DEFAULT="main"
GITHUB_REPO_DEFAULT="your-org/unified-hosting-platform"

log() {
    printf '[installer] %s\n' "$1"
}

fail() {
    printf '[installer] error: %s\n' "$1" >&2
    exit 1
}

require_root() {
    if [[ "${EUID}" -ne 0 ]]; then
        fail "run this installer as root"
    fi
}

ensure_state_dirs() {
    mkdir -p "${INSTALLER_STATE_DIR}" "${INSTALLER_WORK_DIR}"
    touch "${INSTALLER_STATE_FILE}"
}

step_done() {
    grep -Fxq "$1" "${INSTALLER_STATE_FILE}"
}

mark_step_done() {
    if ! step_done "$1"; then
        printf '%s\n' "$1" >> "${INSTALLER_STATE_FILE}"
    fi
}

prompt_value() {
    local variable_name="$1"
    local prompt_label="$2"
    local default_value="${3:-}"
    local current_value="${!variable_name:-}"

    if [[ -n "${current_value}" ]]; then
        return
    fi

    local prompt_suffix=""
    if [[ -n "${default_value}" ]]; then
        prompt_suffix=" [${default_value}]"
    fi

    read -r -p "${prompt_label}${prompt_suffix}: " current_value
    current_value="${current_value:-${default_value}}"

    if [[ -z "${current_value}" ]]; then
        fail "missing required value for ${variable_name}"
    fi

    printf -v "${variable_name}" '%s' "${current_value}"
}

prompt_secret() {
    local variable_name="$1"
    local prompt_label="$2"
    local current_value="${!variable_name:-}"

    if [[ -n "${current_value}" ]]; then
        return
    fi

    read -r -s -p "${prompt_label}: " current_value
    printf '\n'

    if [[ -z "${current_value}" ]]; then
        fail "missing required value for ${variable_name}"
    fi

    printf -v "${variable_name}" '%s' "${current_value}"
}

prompt_optional() {
    local variable_name="$1"
    local prompt_label="$2"
    local default_value="${3:-}"
    local current_value="${!variable_name:-}"

    if [[ -n "${current_value}" ]]; then
        return
    fi

    local prompt_suffix=""
    if [[ -n "${default_value}" ]]; then
        prompt_suffix=" [${default_value}]"
    fi

    read -r -p "${prompt_label}${prompt_suffix}: " current_value
    current_value="${current_value:-${default_value}}"
    printf -v "${variable_name}" '%s' "${current_value}"
}

detect_public_ip() {
    curl -fsSL https://api.ipify.org 2>/dev/null || true
}

load_saved_config() {
    if [[ -f "${INSTALLER_CONFIG_FILE}" ]]; then
        # shellcheck disable=SC1090
        source "${INSTALLER_CONFIG_FILE}"
    fi
}

persist_config() {
    cat > "${INSTALLER_CONFIG_FILE}" <<EOF
INSTALLER_GITHUB_REPO=$(printf '%q' "${INSTALLER_GITHUB_REPO}")
INSTALLER_GITHUB_BRANCH=$(printf '%q' "${INSTALLER_GITHUB_BRANCH}")
INSTALLER_APP_NAME=$(printf '%q' "${INSTALLER_APP_NAME}")
INSTALLER_HOSTNAME=$(printf '%q' "${INSTALLER_HOSTNAME}")
INSTALLER_APP_URL=$(printf '%q' "${INSTALLER_APP_URL}")
INSTALLER_INSTALL_PATH=$(printf '%q' "${INSTALLER_INSTALL_PATH}")
INSTALLER_SYSTEM_USER=$(printf '%q' "${INSTALLER_SYSTEM_USER}")
INSTALLER_DB_HOST=$(printf '%q' "${INSTALLER_DB_HOST}")
INSTALLER_DB_PORT=$(printf '%q' "${INSTALLER_DB_PORT}")
INSTALLER_DB_NAME=$(printf '%q' "${INSTALLER_DB_NAME}")
INSTALLER_DB_USER=$(printf '%q' "${INSTALLER_DB_USER}")
INSTALLER_DB_PASS=$(printf '%q' "${INSTALLER_DB_PASS}")
INSTALLER_MAIL_HOST=$(printf '%q' "${INSTALLER_MAIL_HOST}")
INSTALLER_MAIL_IP=$(printf '%q' "${INSTALLER_MAIL_IP}")
INSTALLER_MAIL_IMAP_PORT=$(printf '%q' "${INSTALLER_MAIL_IMAP_PORT}")
INSTALLER_MAIL_POP_PORT=$(printf '%q' "${INSTALLER_MAIL_POP_PORT}")
INSTALLER_MAIL_SMTP_PORT=$(printf '%q' "${INSTALLER_MAIL_SMTP_PORT}")
INSTALLER_MAIL_SECURITY=$(printf '%q' "${INSTALLER_MAIL_SECURITY}")
INSTALLER_MAIL_DKIM_PUBLIC_KEY=$(printf '%q' "${INSTALLER_MAIL_DKIM_PUBLIC_KEY}")
INSTALLER_MAIL_FROM_ADDRESS=$(printf '%q' "${INSTALLER_MAIL_FROM_ADDRESS}")
INSTALLER_MAIL_FROM_NAME=$(printf '%q' "${INSTALLER_MAIL_FROM_NAME}")
INSTALLER_NOTIFICATION_EMAIL_TRANSPORT=$(printf '%q' "${INSTALLER_NOTIFICATION_EMAIL_TRANSPORT}")
INSTALLER_OPERATOR_ALERT_EMAIL=$(printf '%q' "${INSTALLER_OPERATOR_ALERT_EMAIL}")
INSTALLER_BACKUP_DAILY_ENABLED=$(printf '%q' "${INSTALLER_BACKUP_DAILY_ENABLED}")
INSTALLER_BACKUP_OFFSITE_ENABLED=$(printf '%q' "${INSTALLER_BACKUP_OFFSITE_ENABLED}")
INSTALLER_BACKUP_OFFSITE_ENCRYPTION_KEY=$(printf '%q' "${INSTALLER_BACKUP_OFFSITE_ENCRYPTION_KEY}")
INSTALLER_BACKUP_OFFSITE_SFTP_HOST=$(printf '%q' "${INSTALLER_BACKUP_OFFSITE_SFTP_HOST}")
INSTALLER_BACKUP_OFFSITE_SFTP_PORT=$(printf '%q' "${INSTALLER_BACKUP_OFFSITE_SFTP_PORT}")
INSTALLER_BACKUP_OFFSITE_SFTP_USER=$(printf '%q' "${INSTALLER_BACKUP_OFFSITE_SFTP_USER}")
INSTALLER_BACKUP_OFFSITE_SFTP_PASSWORD=$(printf '%q' "${INSTALLER_BACKUP_OFFSITE_SFTP_PASSWORD}")
INSTALLER_BACKUP_OFFSITE_SFTP_REMOTE_PATH=$(printf '%q' "${INSTALLER_BACKUP_OFFSITE_SFTP_REMOTE_PATH}")
INSTALLER_SSL_RENEWAL_WINDOW_DAYS=$(printf '%q' "${INSTALLER_SSL_RENEWAL_WINDOW_DAYS}")
INSTALLER_SSL_PROVIDER=$(printf '%q' "${INSTALLER_SSL_PROVIDER}")
INSTALLER_SSL_WILDCARD_ENABLED=$(printf '%q' "${INSTALLER_SSL_WILDCARD_ENABLED}")
INSTALLER_SSL_ACME_EMAIL=$(printf '%q' "${INSTALLER_SSL_ACME_EMAIL}")
INSTALLER_SSL_ACME_SERVER=$(printf '%q' "${INSTALLER_SSL_ACME_SERVER}")
INSTALLER_SSL_CERTBOT_BIN=$(printf '%q' "${INSTALLER_SSL_CERTBOT_BIN}")
INSTALLER_SSL_DNS_CREDENTIALS_FILE=$(printf '%q' "${INSTALLER_SSL_DNS_CREDENTIALS_FILE}")
INSTALLER_SSL_DNS_PROPAGATION_SECONDS=$(printf '%q' "${INSTALLER_SSL_DNS_PROPAGATION_SECONDS}")
INSTALLER_SSL_FORCE_RENEWAL=$(printf '%q' "${INSTALLER_SSL_FORCE_RENEWAL}")
INSTALLER_DNS_RUNTIME_MODE=$(printf '%q' "${INSTALLER_DNS_RUNTIME_MODE}")
INSTALLER_DNS_NAMESERVERS=$(printf '%q' "${INSTALLER_DNS_NAMESERVERS}")
INSTALLER_DNS_BIND_ZONE_DIR=$(printf '%q' "${INSTALLER_DNS_BIND_ZONE_DIR}")
INSTALLER_DNS_BIND_RELOAD_COMMAND=$(printf '%q' "${INSTALLER_DNS_BIND_RELOAD_COMMAND}")
INSTALLER_DNS_SOA_MNAME=$(printf '%q' "${INSTALLER_DNS_SOA_MNAME}")
INSTALLER_DNS_SOA_RNAME=$(printf '%q' "${INSTALLER_DNS_SOA_RNAME}")
INSTALLER_DNS_DEFAULT_TTL=$(printf '%q' "${INSTALLER_DNS_DEFAULT_TTL}")
INSTALLER_STRIPE_SECRET_KEY=$(printf '%q' "${INSTALLER_STRIPE_SECRET_KEY}")
INSTALLER_STRIPE_WEBHOOK_SECRET=$(printf '%q' "${INSTALLER_STRIPE_WEBHOOK_SECRET}")
INSTALLER_REGISTRAR_PROVIDER=$(printf '%q' "${INSTALLER_REGISTRAR_PROVIDER}")
INSTALLER_REGISTRAR_API_KEY=$(printf '%q' "${INSTALLER_REGISTRAR_API_KEY}")
INSTALLER_REGISTRAR_API_SECRET=$(printf '%q' "${INSTALLER_REGISTRAR_API_SECRET}")
INSTALLER_REGISTRAR_NAMESILO_ENDPOINT=$(printf '%q' "${INSTALLER_REGISTRAR_NAMESILO_ENDPOINT}")
INSTALLER_ADMIN_NAME=$(printf '%q' "${INSTALLER_ADMIN_NAME}")
INSTALLER_ADMIN_EMAIL=$(printf '%q' "${INSTALLER_ADMIN_EMAIL}")
INSTALLER_ADMIN_PASSWORD=$(printf '%q' "${INSTALLER_ADMIN_PASSWORD}")
INSTALLER_CUSTOMER_NAME=$(printf '%q' "${INSTALLER_CUSTOMER_NAME}")
INSTALLER_CUSTOMER_EMAIL=$(printf '%q' "${INSTALLER_CUSTOMER_EMAIL}")
INSTALLER_CUSTOMER_PASSWORD=$(printf '%q' "${INSTALLER_CUSTOMER_PASSWORD}")
EOF
}

check_ubuntu_release() {
    if [[ ! -f /etc/os-release ]]; then
        fail "/etc/os-release is missing"
    fi

    # shellcheck disable=SC1091
    source /etc/os-release

    if [[ "${ID:-}" != "ubuntu" || "${VERSION_ID:-}" != "24.04" ]]; then
        fail "this installer targets Ubuntu 24.04 LTS"
    fi
}

collect_configuration() {
    load_saved_config

    local detected_public_ip
    detected_public_ip="$(detect_public_ip)"

    prompt_value INSTALLER_GITHUB_REPO "GitHub repository slug" "${GITHUB_REPO_DEFAULT}"
    prompt_value INSTALLER_GITHUB_BRANCH "GitHub branch" "${GITHUB_BRANCH_DEFAULT}"
    prompt_value INSTALLER_APP_NAME "Application name" "${APP_NAME_DEFAULT}"
    prompt_value INSTALLER_HOSTNAME "Primary application hostname" ""
    prompt_value INSTALLER_APP_URL "Application URL" "https://${INSTALLER_HOSTNAME}"
    prompt_value INSTALLER_INSTALL_PATH "Install path" "${APP_INSTALL_PATH_DEFAULT}"
    prompt_value INSTALLER_SYSTEM_USER "System user" "${APP_SYSTEM_USER_DEFAULT}"
    prompt_value INSTALLER_DB_HOST "Database host" "127.0.0.1"
    prompt_value INSTALLER_DB_PORT "Database port" "3306"
    prompt_value INSTALLER_DB_NAME "Database name" "unified_hosting"
    prompt_value INSTALLER_DB_USER "Database user" "unified_hosting"
    prompt_secret INSTALLER_DB_PASS "Database password"
    prompt_value INSTALLER_MAIL_HOST "Mail hostname" "mail.${INSTALLER_HOSTNAME}"
    prompt_value INSTALLER_MAIL_IP "Public mail IP" "${detected_public_ip}"
    prompt_value INSTALLER_MAIL_IMAP_PORT "IMAP port" "993"
    prompt_value INSTALLER_MAIL_POP_PORT "POP port" "995"
    prompt_value INSTALLER_MAIL_SMTP_PORT "SMTP port" "465"
    prompt_value INSTALLER_MAIL_SECURITY "Mail security label" "SSL/TLS"
    prompt_value INSTALLER_MAIL_DKIM_PUBLIC_KEY "DKIM public key (placeholder allowed)" "replace-with-public-key"
    prompt_optional INSTALLER_MAIL_FROM_ADDRESS "Transactional from address" "no-reply@${INSTALLER_HOSTNAME}"
    prompt_optional INSTALLER_MAIL_FROM_NAME "Transactional from name" "${INSTALLER_APP_NAME}"
    prompt_optional INSTALLER_NOTIFICATION_EMAIL_TRANSPORT "Transactional email transport (log|mail)" "log"
    prompt_optional INSTALLER_OPERATOR_ALERT_EMAIL "Operator alert email (optional)" ""
    prompt_optional INSTALLER_BACKUP_DAILY_ENABLED "Enable daily backups (1|0)" "1"
    prompt_optional INSTALLER_BACKUP_OFFSITE_ENABLED "Enable offsite SFTP replication (1|0)" "0"
    prompt_optional INSTALLER_BACKUP_OFFSITE_ENCRYPTION_KEY "Offsite encryption key (required when offsite enabled)" ""
    prompt_optional INSTALLER_BACKUP_OFFSITE_SFTP_HOST "Offsite SFTP host (required when offsite enabled)" ""
    prompt_optional INSTALLER_BACKUP_OFFSITE_SFTP_PORT "Offsite SFTP port" "22"
    prompt_optional INSTALLER_BACKUP_OFFSITE_SFTP_USER "Offsite SFTP username (required when offsite enabled)" ""
    prompt_optional INSTALLER_BACKUP_OFFSITE_SFTP_PASSWORD "Offsite SFTP password (required when offsite enabled)" ""
    prompt_optional INSTALLER_BACKUP_OFFSITE_SFTP_REMOTE_PATH "Offsite SFTP remote base path" "/unified-hosting-backups"
    prompt_value INSTALLER_SSL_RENEWAL_WINDOW_DAYS "SSL renewal window (days)" "30"
    prompt_optional INSTALLER_SSL_PROVIDER "SSL provider (simulated|acme_dns01)" "simulated"
    prompt_optional INSTALLER_SSL_WILDCARD_ENABLED "Enable wildcard SAN coverage (1|0)" "1"
    prompt_optional INSTALLER_SSL_ACME_EMAIL "ACME account email (required for acme_dns01 provider)" "admin@${INSTALLER_HOSTNAME}"
    prompt_optional INSTALLER_SSL_ACME_SERVER "ACME directory URL (optional)" ""
    prompt_optional INSTALLER_SSL_CERTBOT_BIN "Certbot binary path" "certbot"
    prompt_optional INSTALLER_SSL_DNS_CREDENTIALS_FILE "RFC2136 credentials file path (required for acme_dns01 provider)" ""
    prompt_optional INSTALLER_SSL_DNS_PROPAGATION_SECONDS "DNS propagation wait seconds for ACME DNS-01" "30"
    prompt_optional INSTALLER_SSL_FORCE_RENEWAL "Force certbot renewal attempts (1|0)" "0"
    prompt_optional INSTALLER_DNS_RUNTIME_MODE "Authoritative DNS runtime mode (simulated|bind)" "simulated"
    prompt_value INSTALLER_DNS_NAMESERVERS "Authoritative nameservers (comma-separated)" "ns1.${INSTALLER_HOSTNAME},ns2.${INSTALLER_HOSTNAME}"
    prompt_optional INSTALLER_DNS_BIND_ZONE_DIR "BIND zone directory (used in bind runtime mode)" "/etc/bind/zones/platform"
    prompt_optional INSTALLER_DNS_BIND_RELOAD_COMMAND "BIND reload command (used in bind runtime mode)" "rndc reload"
    prompt_optional INSTALLER_DNS_SOA_MNAME "SOA mname override (optional)" "ns1.${INSTALLER_HOSTNAME}"
    prompt_optional INSTALLER_DNS_SOA_RNAME "SOA rname override (optional)" "hostmaster.${INSTALLER_HOSTNAME}"
    prompt_optional INSTALLER_DNS_DEFAULT_TTL "Default DNS TTL seconds" "3600"
    prompt_optional INSTALLER_STRIPE_SECRET_KEY "Stripe secret key (optional)" ""
    prompt_optional INSTALLER_STRIPE_WEBHOOK_SECRET "Stripe webhook secret (optional)" ""
    prompt_optional INSTALLER_REGISTRAR_PROVIDER "Registrar provider" "simulated"
    prompt_optional INSTALLER_REGISTRAR_API_KEY "Registrar API key (optional)" ""
    prompt_optional INSTALLER_REGISTRAR_API_SECRET "Registrar API secret (optional)" ""
    prompt_optional INSTALLER_REGISTRAR_NAMESILO_ENDPOINT "Namesilo API endpoint" "https://www.namesilo.com/api"
    prompt_value INSTALLER_ADMIN_NAME "Initial admin name" "Platform Admin"
    prompt_value INSTALLER_ADMIN_EMAIL "Initial admin email" ""
    prompt_secret INSTALLER_ADMIN_PASSWORD "Initial admin password"
    prompt_optional INSTALLER_CUSTOMER_NAME "Sample customer name (optional)" ""
    prompt_optional INSTALLER_CUSTOMER_EMAIL "Sample customer email (optional)" ""
    prompt_optional INSTALLER_CUSTOMER_PASSWORD "Sample customer password (optional)" ""

    if [[ "${INSTALLER_BACKUP_OFFSITE_ENABLED}" == "1" ]]; then
        [[ -n "${INSTALLER_BACKUP_OFFSITE_ENCRYPTION_KEY}" ]] || fail "INSTALLER_BACKUP_OFFSITE_ENCRYPTION_KEY is required when offsite replication is enabled"
        [[ -n "${INSTALLER_BACKUP_OFFSITE_SFTP_HOST}" ]] || fail "INSTALLER_BACKUP_OFFSITE_SFTP_HOST is required when offsite replication is enabled"
        [[ -n "${INSTALLER_BACKUP_OFFSITE_SFTP_USER}" ]] || fail "INSTALLER_BACKUP_OFFSITE_SFTP_USER is required when offsite replication is enabled"
        [[ -n "${INSTALLER_BACKUP_OFFSITE_SFTP_PASSWORD}" ]] || fail "INSTALLER_BACKUP_OFFSITE_SFTP_PASSWORD is required when offsite replication is enabled"
    fi

    if [[ "${INSTALLER_SSL_PROVIDER}" == "acme_dns01" ]]; then
        [[ -n "${INSTALLER_SSL_ACME_EMAIL}" ]] || fail "INSTALLER_SSL_ACME_EMAIL is required for acme_dns01 mode"
        [[ -n "${INSTALLER_SSL_DNS_CREDENTIALS_FILE}" ]] || fail "INSTALLER_SSL_DNS_CREDENTIALS_FILE is required for acme_dns01 mode"
    fi

    persist_config
}

install_packages() {
    if step_done "packages"; then
        return
    fi

    export DEBIAN_FRONTEND=noninteractive

    log "installing Ubuntu packages"
    apt-get update
    apt-get install -y \
        apache2 \
        mariadb-server \
        php \
        php-cli \
        libapache2-mod-php \
        php-mysql \
        php-curl \
        php-mbstring \
        php-xml \
        php-zip \
        curl \
        jq \
        unzip \
        tar \
        bind9 \
        certbot \
        python3-certbot-apache \
        postfix \
        dovecot-imapd \
        dovecot-pop3d \
        opendkim \
        opendkim-tools

    a2enmod rewrite ssl headers
    systemctl enable apache2 mariadb bind9 postfix dovecot opendkim

    mark_step_done "packages"
}

ensure_system_user() {
    if step_done "system-user"; then
        return
    fi

    if ! id -u "${INSTALLER_SYSTEM_USER}" >/dev/null 2>&1; then
        useradd --system --create-home --home-dir "/var/lib/${INSTALLER_SYSTEM_USER}" --shell /usr/sbin/nologin "${INSTALLER_SYSTEM_USER}"
    fi

    usermod -a -G www-data "${INSTALLER_SYSTEM_USER}"
    mark_step_done "system-user"
}

prepare_directories() {
    if step_done "directories"; then
        return
    fi

    mkdir -p \
        "${INSTALLER_INSTALL_PATH}/releases" \
        "${INSTALLER_INSTALL_PATH}/shared/storage/sites" \
        "${INSTALLER_INSTALL_PATH}/shared/storage/mail" \
        "${INSTALLER_INSTALL_PATH}/shared/storage/backups" \
        "${INSTALLER_INSTALL_PATH}/shared/storage/imports" \
        "${INSTALLER_INSTALL_PATH}/shared/public/uploads"

    chown -R "${INSTALLER_SYSTEM_USER}:www-data" "${INSTALLER_INSTALL_PATH}"
    chmod -R 775 "${INSTALLER_INSTALL_PATH}/shared"

    mark_step_done "directories"
}

download_release() {
    local tarball_url
    tarball_url="https://github.com/${INSTALLER_GITHUB_REPO}/archive/refs/heads/${INSTALLER_GITHUB_BRANCH}.tar.gz"
    local release_id
    release_id="$(date +%Y%m%d%H%M%S)"
    local release_path="${INSTALLER_INSTALL_PATH}/releases/${release_id}"
    local archive_path="${INSTALLER_WORK_DIR}/release.tar.gz"

    if [[ -L "${INSTALLER_INSTALL_PATH}/current" && -d "$(readlink -f "${INSTALLER_INSTALL_PATH}/current")" ]]; then
        log "existing release detected, downloading a fresh copy from ${INSTALLER_GITHUB_REPO}@${INSTALLER_GITHUB_BRANCH}"
    fi

    rm -rf "${release_path}"
    mkdir -p "${release_path}"
    curl -fsSL "${tarball_url}" -o "${archive_path}"
    tar -xzf "${archive_path}" -C "${release_path}" --strip-components=1

    rm -rf "${release_path}/storage" "${release_path}/public/uploads"
    ln -sfn "${INSTALLER_INSTALL_PATH}/shared/storage" "${release_path}/storage"
    ln -sfn "${INSTALLER_INSTALL_PATH}/shared/public/uploads" "${release_path}/public/uploads"
    ln -sfn "${INSTALLER_INSTALL_PATH}/shared/.env" "${release_path}/.env"
    ln -sfn "${release_path}" "${INSTALLER_INSTALL_PATH}/current"

    chown -h "${INSTALLER_SYSTEM_USER}:www-data" "${INSTALLER_INSTALL_PATH}/current"
    chown -R "${INSTALLER_SYSTEM_USER}:www-data" "${release_path}"
}

render_application_files() {
    download_release

    export INSTALLER_GITHUB_REPO INSTALLER_GITHUB_BRANCH INSTALLER_APP_NAME INSTALLER_HOSTNAME INSTALLER_APP_URL
    export INSTALLER_INSTALL_PATH INSTALLER_SYSTEM_USER INSTALLER_DB_HOST INSTALLER_DB_PORT INSTALLER_DB_NAME
    export INSTALLER_DB_USER INSTALLER_DB_PASS INSTALLER_MAIL_HOST INSTALLER_MAIL_IP INSTALLER_MAIL_IMAP_PORT
    export INSTALLER_MAIL_POP_PORT INSTALLER_MAIL_SMTP_PORT INSTALLER_MAIL_SECURITY INSTALLER_MAIL_DKIM_PUBLIC_KEY
    export INSTALLER_MAIL_FROM_ADDRESS INSTALLER_MAIL_FROM_NAME INSTALLER_NOTIFICATION_EMAIL_TRANSPORT INSTALLER_OPERATOR_ALERT_EMAIL
    export INSTALLER_BACKUP_DAILY_ENABLED INSTALLER_BACKUP_OFFSITE_ENABLED INSTALLER_BACKUP_OFFSITE_ENCRYPTION_KEY
    export INSTALLER_BACKUP_OFFSITE_SFTP_HOST INSTALLER_BACKUP_OFFSITE_SFTP_PORT INSTALLER_BACKUP_OFFSITE_SFTP_USER
    export INSTALLER_BACKUP_OFFSITE_SFTP_PASSWORD INSTALLER_BACKUP_OFFSITE_SFTP_REMOTE_PATH
    export INSTALLER_SSL_RENEWAL_WINDOW_DAYS INSTALLER_SSL_PROVIDER INSTALLER_SSL_WILDCARD_ENABLED
    export INSTALLER_SSL_ACME_EMAIL INSTALLER_SSL_ACME_SERVER INSTALLER_SSL_CERTBOT_BIN
    export INSTALLER_SSL_DNS_CREDENTIALS_FILE INSTALLER_SSL_DNS_PROPAGATION_SECONDS INSTALLER_SSL_FORCE_RENEWAL
    export INSTALLER_DNS_RUNTIME_MODE INSTALLER_DNS_NAMESERVERS INSTALLER_DNS_BIND_ZONE_DIR
    export INSTALLER_DNS_BIND_RELOAD_COMMAND INSTALLER_DNS_SOA_MNAME INSTALLER_DNS_SOA_RNAME
    export INSTALLER_DNS_DEFAULT_TTL INSTALLER_STRIPE_SECRET_KEY
    export INSTALLER_STRIPE_WEBHOOK_SECRET INSTALLER_REGISTRAR_PROVIDER INSTALLER_REGISTRAR_API_KEY
    export INSTALLER_REGISTRAR_API_SECRET INSTALLER_REGISTRAR_NAMESILO_ENDPOINT
    export INSTALLER_ADMIN_NAME INSTALLER_ADMIN_EMAIL INSTALLER_ADMIN_PASSWORD
    export INSTALLER_CUSTOMER_NAME INSTALLER_CUSTOMER_EMAIL INSTALLER_CUSTOMER_PASSWORD

    php "${INSTALLER_INSTALL_PATH}/current/bin/install-render.php" env > "${INSTALLER_INSTALL_PATH}/shared/.env"
    php "${INSTALLER_INSTALL_PATH}/current/bin/install-render.php" apache-vhost > /etc/apache2/sites-available/unified-hosting-platform.conf
    php "${INSTALLER_INSTALL_PATH}/current/bin/install-render.php" worker-service > /etc/systemd/system/unified-hosting-worker.service
    php "${INSTALLER_INSTALL_PATH}/current/bin/install-render.php" scheduler-service > /etc/systemd/system/unified-hosting-scheduler.service
    php "${INSTALLER_INSTALL_PATH}/current/bin/install-render.php" scheduler-timer > /etc/systemd/system/unified-hosting-scheduler.timer

    chown "${INSTALLER_SYSTEM_USER}:www-data" "${INSTALLER_INSTALL_PATH}/shared/.env"
    chmod 640 "${INSTALLER_INSTALL_PATH}/shared/.env"

    mark_step_done "application-files"
}

sql_escape() {
    printf '%s' "${1//\'/\'\'}"
}

configure_database() {
    if step_done "database"; then
        return
    fi

    log "configuring MariaDB database and user"
    local db_name db_user db_host db_pass
    db_name="$(sql_escape "${INSTALLER_DB_NAME}")"
    db_user="$(sql_escape "${INSTALLER_DB_USER}")"
    db_host="$(sql_escape "${INSTALLER_DB_HOST}")"
    db_pass="$(sql_escape "${INSTALLER_DB_PASS}")"
    mysql <<SQL
CREATE DATABASE IF NOT EXISTS \`${db_name}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${db_user}'@'${db_host}' IDENTIFIED BY '${db_pass}';
GRANT ALL PRIVILEGES ON \`${db_name}\`.* TO '${db_user}'@'${db_host}';
FLUSH PRIVILEGES;
SQL

    mark_step_done "database"
}

configure_apache() {
    if step_done "apache"; then
        return
    fi

    a2dissite 000-default.conf >/dev/null 2>&1 || true
    a2ensite unified-hosting-platform.conf
    systemctl reload apache2

    mark_step_done "apache"
}

run_application_bootstrap() {
    log "running migrations and seeds"
    runuser -u "${INSTALLER_SYSTEM_USER}" -- php "${INSTALLER_INSTALL_PATH}/current/bin/migrate.php"
    runuser -u "${INSTALLER_SYSTEM_USER}" -- php "${INSTALLER_INSTALL_PATH}/current/bin/seed.php"

    mark_step_done "app-bootstrap"
}

enable_runtime_services() {
    if step_done "runtime-services"; then
        return
    fi

    systemctl daemon-reload
    systemctl enable --now unified-hosting-worker.service
    systemctl enable --now unified-hosting-scheduler.timer

    mark_step_done "runtime-services"
}

run_health_check() {
    log "running application health check"
    php "${INSTALLER_INSTALL_PATH}/current/bin/install-healthcheck.php"
}

main() {
    require_root
    ensure_state_dirs
    check_ubuntu_release
    collect_configuration
    install_packages
    ensure_system_user
    prepare_directories
    render_application_files
    configure_database
    configure_apache
    run_application_bootstrap
    enable_runtime_services
    run_health_check
    log "installation complete"
    log "application URL: ${INSTALLER_APP_URL}"
    log "admin login: ${INSTALLER_ADMIN_EMAIL}"
}

main "$@"
