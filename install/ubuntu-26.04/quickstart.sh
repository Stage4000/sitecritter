#!/usr/bin/env bash
# Source-only candidate: run only from a reviewed release on a fresh supported VM.
set -Eeuo pipefail
set +x
set +a
umask 077
# The shared verifier derives its script paths from the sourced core path.
CORE="$(cd -P -- "$(dirname -- "${BASH_SOURCE[0]}")/../ubuntu-24.04" && pwd -P)"
source "$CORE/bootstrap.sh"

# Bind inherited core render/identity PHP calls to the chosen distro CLI.
php() { /usr/bin/php8.5 "$@"; }

check_ubuntu_release() {
    [[ -f /etc/os-release ]] || fail "missing OS identity"
    # shellcheck disable=SC1091
    source /etc/os-release
    [[ "${ID:-}" == ubuntu && "${VERSION_ID:-}" == 26.04 ]] || fail "this companion targets Ubuntu26.04 only"
}

# Keep the existing immutable release, lock, symlink and interrupted-DDL gates.
# The quick path never calls the legacy multi-prompt config or demo seed entrypoint.
quick_host_prerequisites() {
    require_root
    check_ubuntu_release
    local command
    for command in python3 tar flock stat od tr runuser apt-get systemctl ss; do
        command -v "$command" >/dev/null || fail "missing Ubuntu base prerequisite: $command"
    done
    [[ -t 0 && -t 1 && -d /run/systemd/system ]] || fail "use a terminal on a systemd-booted Ubuntu26.04 host"
    [[ ! -e /etc/apache2/sites-available/unified-hosting-platform.conf ]] || fail "existing platform Apache config requires reviewed recovery, not quickstart"
    [[ ! -e /etc/systemd/system/unified-hosting-worker.service ]] || fail "existing platform services require reviewed recovery"
    # Never adopt an unrelated system account or database installation.
    if [[ ! -f /var/lib/unified-hosting-installer/quickstart-owned ]]; then
        ! id unifiedhosting >/dev/null 2>&1 || fail "system account unifiedhosting already exists"
        [[ ! -d /var/lib/mysql/mysql ]] || fail "existing MariaDB installation requires the advanced reviewed path"
        [[ ! -d /etc/php/8.5/fpm ]] || fail "existing PHP-FPM configuration requires reviewed recovery"
        [[ ! -d /etc/apache2/sites-enabled ]] || fail "existing Apache installation requires the advanced reviewed path"
    fi
}

collect_configuration() {
    # Explicit constants prevent inherited environment from silently opening listeners
    # or selecting production/external providers.
    INSTALLER_GITHUB_REPO=Stage4000/sitecritter
    INSTALLER_APP_NAME=SiteCritter
    INSTALLER_HOSTNAME=localhost
    INSTALLER_APP_URL=http://127.0.0.1:8080
    INSTALLER_INSTALL_PATH=/opt/unified-hosting-platform
    INSTALLER_SYSTEM_USER=unifiedhosting
    INSTALLER_DB_HOST=127.0.0.1
    INSTALLER_DB_PORT=3306
    INSTALLER_DB_NAME=sitecritter
    INSTALLER_DB_USER=sitecritter
    INSTALLER_ADMIN_NAME='SiteCritter Administrator'
    INSTALLER_ADMIN_EMAIL=''
    INSTALLER_ADMIN_PASSWORD=''
    INSTALLER_CUSTOMER_NAME=''; INSTALLER_CUSTOMER_EMAIL=''; INSTALLER_CUSTOMER_PASSWORD=''
    INSTALLER_MAIL_HOST=localhost; INSTALLER_MAIL_IP=127.0.0.1
    INSTALLER_QUICKSTART=1
    export INSTALLER_QUICKSTART_PHP_BACKEND=fpm85
    # Renderer uses defaults for optional integrations. Force all providers inactive.
    export INSTALLER_QUICKSTART INSTALLER_NOTIFICATION_EMAIL_TRANSPORT=log
    export INSTALLER_SSL_PROVIDER=simulated INSTALLER_DNS_RUNTIME_MODE=simulated
    export INSTALLER_REGISTRAR_PROVIDER=simulated INSTALLER_BACKUP_OFFSITE_ENABLED=0
    export INSTALLER_STRIPE_SECRET_KEY='' INSTALLER_STRIPE_WEBHOOK_SECRET=''
    export INSTALLER_REGISTRAR_API_KEY='' INSTALLER_REGISTRAR_API_SECRET=''
    export INSTALLER_BACKUP_OFFSITE_ENCRYPTION_KEY='' INSTALLER_BACKUP_OFFSITE_SFTP_PASSWORD=''
    local secret="${INSTALLER_STATE_DIR}/quickstart-db-secret"
    [[ ! -L "$secret" ]] || fail "linked database secret refused"
    if [[ -f "$secret" ]]; then
        [[ "$(stat -c %u "$secret")" == 0 && "$(stat -c %a "$secret")" == 600 ]] || fail "database secret permissions invalid"
        INSTALLER_DB_PASS="$(cat "$secret")"
        [[ "$INSTALLER_DB_PASS" =~ ^[a-f0-9]{64}$ ]] || fail "invalid saved database secret"
    else
        INSTALLER_DB_PASS="$(od -An -N32 -tx1 /dev/urandom | tr -d ' \n')"
        [[ "$INSTALLER_DB_PASS" =~ ^[a-f0-9]{64}$ ]] || fail "random generation failed"
        printf '%s' "$INSTALLER_DB_PASS" > "$secret"; chmod 600 "$secret"
    fi
    validate_configuration
    assert_fresh_installation
}

install_packages() {
    install_quickstart_packages \
        apache2 mariadb-server php8.5-cli php8.5-fpm php8.5-mysql php8.5-curl php8.5-mbstring \
        php8.5-xml php8.5-zip php8.5-gd curl ca-certificates python3 tar util-linux iproute2
    a2enmod rewrite headers proxy_fcgi setenvif
    php-fpm8.5 --test
    systemctl enable --now php8.5-fpm.service
    systemctl enable --now mariadb.service
    mark_step_done packages
}

collect_identity() {
    local email password confirmation hash helper identity
    # Bash local variables inherit export attributes from an inherited environment.
    export -n email password confirmation hash helper identity
    # Refuse interrupted identity state before collecting fresh credentials.
    identity="${INSTALLER_STATE_DIR}/initial-admin.json"
    [[ ! -e "$identity" && ! -L "$identity" ]] || fail 'private identity already exists; inspect interrupted installation'
    helper="${INSTALLER_RELEASE_PATH}/bin/install-initial-admin.php"
    [[ -f "$helper" && ! -L "$helper" ]] || fail "release lacks secure initial-admin helper"
    while true; do
        read -r -p 'Admin email (your sign-in name): ' email
        if email="$(printf '%s' "$email" | php "$helper" validate-email)"; then break; fi
        log "enter a valid email address"
    done
    while true; do
        read -r -s -p 'Admin password (14–72 bytes): ' password; printf '\n'
        read -r -s -p 'Confirm password: ' confirmation; printf '\n'
        if [[ "$password" != "$confirmation" ]]; then unset password confirmation; log 'passwords did not match'; continue; fi
        if hash="$(printf '%s' "$password" | php "$helper" hash)"; then unset password confirmation; break; fi
        unset password confirmation; log 'password must be14–72 bytes'
    done
    # Recheck after prompting before opening the identity output.
    [[ ! -e "$identity" && ! -L "$identity" ]] || fail 'private identity already exists; inspect interrupted installation'
    printf '%s\n%s' "$email" "$hash" | php -r '$email=rtrim(fgets(STDIN),"\n");$hash=stream_get_contents(STDIN);echo json_encode(["email"=>$email,"password_hash"=>$hash],JSON_THROW_ON_ERROR);' > "$identity"
    chmod 600 "$identity"
    INSTALLER_ADMIN_EMAIL="$email"
    unset hash
}

configure_database() {
    log 'creating a new isolated application database; existing names are never adopted'
    # No IF NOT EXISTS: collision fails closed rather than migrating someone else's DB.
    env -i PATH=/usr/bin:/bin /usr/bin/mariadb --no-defaults --protocol=SOCKET --socket=/run/mysqld/mysqld.sock --user=root <<SQL
CREATE DATABASE sitecritter CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'sitecritter'@'127.0.0.1' IDENTIFIED BY '${INSTALLER_DB_PASS}';
GRANT ALL PRIVILEGES ON sitecritter.* TO 'sitecritter'@'127.0.0.1';
SQL
    mark_step_done database
}

application_php() {
    # Never let caller DB_DSN/provider environment override the generated private .env.
    runuser -u "$INSTALLER_SYSTEM_USER" -- env -i PATH=/usr/bin:/bin HOME="/var/lib/$INSTALLER_SYSTEM_USER" /usr/bin/php8.5 "$@"
}

run_health_check() {
    application_php "$INSTALLER_RELEASE_PATH/bin/install-healthcheck.php"
}

run_application_bootstrap() {
    log 'applying schema; interrupted DDL requires inspection before retry'
    application_php "$INSTALLER_RELEASE_PATH/bin/migrate.php"
    application_php "$INSTALLER_RELEASE_PATH/bin/install-initial-admin.php" create < "$INSTALLER_STATE_DIR/initial-admin.json"
    rm -- "$INSTALLER_STATE_DIR/initial-admin.json"
    application_php "$INSTALLER_RELEASE_PATH/bin/seed-catalog.php" --builder-only
    mark_step_done app-bootstrap
}

quick_health_check() {
    check_quickstart_services php8.5-fpm.service
    run_health_check
    php-fpm8.5 --test
    [[ -S /run/php/php8.5-fpm.sock ]] || fail "PHP-FPM socket absent"
    [[ "$(stat -c %U:%G /run/php/php8.5-fpm.sock)" == www-data:www-data ]] || fail "unexpected FPM socket ownership"
    apache2ctl configtest
    # Require the actual listening socket to be loopback-only, not merely the rendered file.
    local sockets
    sockets="$(ss -H -ltn '( sport = :8080 )' | awk '{print $4}')"
    [[ "$sockets" == '127.0.0.1:8080' ]] || fail 'panel listener is absent or not exclusively127.0.0.1:8080'
    check_quickstart_login
}

# Run the installation host gates without prompts, package operations, or writes.
quick_check_host() {
    quick_preflight
    [[ ! -L "$INSTALLER_STATE_DIR" ]] || fail 'installer state directory must not be a symlink'
    [[ ! -e "$INSTALLER_MIGRATION_MARKER" && ! -L "$INSTALLER_MIGRATION_MARKER" ]] ||
        fail 'interrupted schema installation: reviewed recovery required'
    local identity="$INSTALLER_STATE_DIR/initial-admin.json"
    [[ ! -e "$identity" && ! -L "$identity" ]] ||
        fail 'private identity already exists; inspect interrupted installation'
    log 'Ubuntu 26.04 quickstart host prerequisites passed. Nothing was installed or started.'
    log 'Release archive verification, package availability and post-install checks have not run.'
}

quick_main() {
    if [[ "${1:-}" == '--check-host' ]]; then
        [[ $# -eq 1 ]] || fail 'run --check-host by itself; it does not accept installation arguments'
        quick_check_host
        return
    fi
    parse_arguments "$@"
    quick_preflight
    [[ -n "$INSTALLER_ARCHIVE" ]] || fail "quickstart requires the reviewed local release archive and SHA256 (private repository is not fetched anonymously)"
    # Verify local release artifacts before any package/service/account changes.
    local_artifact_tool verify --archive="$INSTALLER_ARCHIVE" --commit="$INSTALLER_TARGET" --sha256="$INSTALLER_ARCHIVE_SHA256" --check-installer-scripts --check-quickstart --check-quickstart26
    ensure_state_dirs
    [[ ! -e "$INSTALLER_MIGRATION_MARKER" ]] || fail 'interrupted schema installation: reviewed recovery required'
    INSTALLER_STATUS_STARTED=1; trap on_error ERR INT TERM
    touch "$INSTALLER_STATE_DIR/quickstart-owned"; chmod 600 "$INSTALLER_STATE_DIR/quickstart-owned"
    stage configuration; collect_configuration
    stage packages; install_packages
    stage system_user; ensure_system_user
    stage directories; prepare_directories
    stage release; download_release
    stage identity; collect_identity
    stage maintenance
    # A listener may have appeared while packages or the identity prompt were running.
    require_free_quickstart_port
    quiesce_application
    stage configuration_files; render_application_files; install_runtime_startup_gate
    prepare_application_database
    stage migrations; run_application_bootstrap
    stage health_check; run_health_check
    run_runtime_acceptance quick_health_check
    log 'Secure initial access: ssh -L8080:127.0.0.1:8080 your-user@your-server'
    log 'Then open http://127.0.0.1:8080/login on your computer.'
    log 'Domain, HTTPS, DNS, outbound mail, NameSilo and hosting runtime are NOT configured or production-accepted.'
    log 'No firewall changes or public administrator bootstrap were made.'
}
if [[ "${BASH_SOURCE[0]}" == "$0" ]]; then quick_main "$@"; fi
