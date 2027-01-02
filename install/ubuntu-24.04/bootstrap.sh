#!/usr/bin/env bash

set -Eeuo pipefail

# Never inherit tracing when prompts/environment contain secrets.
set +x
set +a
# Retired account seeds must not leak through inherited subprocess environments.
unset INSTALLER_ADMIN_PASSWORD INSTALLER_CUSTOMER_PASSWORD SEED_ADMIN_PASSWORD SEED_CUSTOMER_PASSWORD
umask 077

INSTALLER_STATE_DIR="/var/lib/unified-hosting-installer"
INSTALLER_STATE_FILE="${INSTALLER_STATE_DIR}/bootstrap.state"
INSTALLER_CONFIG_FILE="${INSTALLER_STATE_DIR}/installer.env"
INSTALLER_WORK_DIR="${INSTALLER_STATE_DIR}/work"
INSTALLER_STATUS_FILE="${INSTALLER_STATE_DIR}/status.json"
INSTALLER_MIGRATION_MARKER="${INSTALLER_STATE_DIR}/migration-pending"
INSTALLER_SYSTEMD_DIR="/etc/systemd/system"
INSTALLER_TARGET=""
INSTALLER_ARCHIVE=""
INSTALLER_ARCHIVE_SHA256=""
INSTALLER_STAGE="preflight"
INSTALLER_CURRENT="none"
INSTALLER_MODE="install"
INSTALLER_ROLLBACK="not_started"
INSTALLER_RELEASE_PATH=""
INSTALLER_ACK_REPAIR=0
INSTALLER_STATUS_STARTED=0

APP_NAME_DEFAULT="Unified Hosting Platform"
APP_SYSTEM_USER_DEFAULT="unifiedhosting"
APP_INSTALL_PATH_DEFAULT="/opt/unified-hosting-platform"
GITHUB_REPO_DEFAULT="Stage4000/sitecritter"

log() {
    printf '[installer] %s\n' "$1"
}

fail() {
    printf '[installer] error: %s\n' "$1" >&2
    if [[ "${INSTALLER_STATUS_STARTED}" == 1 ]]; then on_error; fi
    exit 1
}

install_quickstart_packages() {
    export DEBIAN_FRONTEND=noninteractive
    log 'Checking Ubuntu package sources'
    apt-get --error-on=any update ||
        fail 'Ubuntu package lists could not be refreshed. Check network access and the Ubuntu package sources, then rerun the installer.'
    apt-get --simulate --no-remove install "$@" ||
        fail 'Ubuntu could not prepare the required packages without removing installed software. Check the APT output above and verify that main and universe are enabled for this Ubuntu release, then rerun the installer.'
    log 'Installing required Ubuntu packages'
    apt-get --no-remove --assume-yes install "$@" ||
        fail 'Ubuntu could not finish installing the required packages. Review the APT output above and resolve the error before rerunning the installer.'
}

check_quickstart_login() {
    local response code body
    response="$(curl --disable --noproxy '*' --connect-timeout 2 --max-time 10 \
        --max-filesize 262144 --silent --show-error --write-out $'\n%{http_code}' http://127.0.0.1:8080/login)" ||
        fail 'The local sign-in page did not respond. Check that Apache is running and review the installer status before retrying.'
    code="${response##*$'\n'}"
    [[ "$code" == 200 ]] ||
        fail "The local sign-in page returned HTTP $code. Review the Apache and SiteCritter logs before retrying."
    body="${response%$'\n'*}"
    # Check one complete form independently of layout classes or attribute order.
    # Keep the response and its token off the command line and out of logs.
    printf '%s' "$body" | python3 -ISB -c '
from html.parser import HTMLParser
import re
import sys

class LoginProbe(HTMLParser):
    def __init__(self):
        super().__init__()
        self.in_login = False
        self.complete = False
        self.fields = {}
        self.templates = 0

    def handle_starttag(self, tag, attrs):
        if tag == "template":
            self.templates += 1
        if self.templates:
            return
        values = dict(attrs)
        if tag == "form":
            if self.in_login:
                raise ValueError
            if values.get("action") == "/login" and (values.get("method") or "").lower() == "post":
                if self.complete or len(values) != len(attrs):
                    raise ValueError
                self.in_login = True
        elif self.in_login and tag in ("input", "button"):
            kind = (values.get("type") or "").lower()
            name = "submit" if kind == "submit" else values.get("name")
            if name not in ("email", "password", "_csrf", "submit"):
                return
            if name in self.fields or len(values) != len(attrs) or "form" in values or "disabled" in values:
                raise ValueError
            if name == "submit" and ("formaction" in values or "formmethod" in values):
                raise ValueError
            if name != "submit" and tag != "input":
                raise ValueError
            if name == "_csrf" and not re.fullmatch("[0-9a-f]{64}", values.get("value") or ""):
                raise ValueError
            self.fields[name] = kind

    def handle_endtag(self, tag):
        if self.templates:
            if tag == "template":
                self.templates -= 1
            return
        if self.in_login and tag == "form":
            self.in_login = False
            self.complete = True

try:
    probe = LoginProbe()
    probe.feed(sys.stdin.buffer.read().decode("utf-8"))
    probe.close()
    valid = probe.complete and probe.fields == {
        "email": "email", "password": "password", "_csrf": "hidden", "submit": "submit",
    }
except (ValueError, AssertionError):
    valid = False
sys.exit(0 if valid else 1)
' || fail 'The local endpoint did not return the SiteCritter sign-in form. Check the active Apache configuration and PHP handler before retrying.'
}

check_scheduler_service() {
    # A timer can be waiting for its next tick even after a failed run.
    # Do not start the scheduler here. A fresh installation can still be
    # waiting for its first run, which needs separate post-install evidence.
    local properties
    # A waiting timer can still be using a previous version of its unit.
    properties="$(systemctl show unified-hosting-scheduler.timer --property=Id --property=Unit \
        --property=LoadState --property=ActiveState --property=NeedDaemonReload)" ||
        fail 'unable to check the scheduler timer configuration'
    awk '
        /^Id=unified-hosting-scheduler[.]timer$/     { timer++ }
        /^Unit=unified-hosting-scheduler[.]service$/ { target++ }
        /^LoadState=loaded$/                         { loaded++ }
        /^ActiveState=active$/                       { active++ }
        /^NeedDaemonReload=no$/                      { current++ }
        END { exit !(NR == 5 && timer && target && loaded && active && current) }
    ' <<< "$properties" ||
        fail 'Review the loaded scheduler timer and its target before recovery. The installed configuration could not be confirmed.'

    properties="$(systemctl show unified-hosting-scheduler.service --property=LoadState \
        --property=ActiveState --property=Type --property=NeedDaemonReload --property=Result --property=Id)" ||
        fail 'unable to check the scheduler service'
    # Properties have no guaranteed order. A running oneshot is activating.
    awk '
        /^Id=unified-hosting-scheduler[.]service$/ { service++ }
        /^LoadState=loaded$/                  { loaded++ }
        /^ActiveState=(inactive|activating)$/ { ready++ }
        /^Type=oneshot$/                      { oneshot++ }
        /^NeedDaemonReload=no$/               { current++ }
        /^Result=success$/                    { healthy++ }
        END { exit !(NR == 6 && service && loaded && ready && oneshot && current && healthy) }
    ' <<< "$properties" ||
        fail 'scheduler service failed or could not be verified. Review unified-hosting-scheduler.service before recovery.'
}

check_quickstart_services() {
    local unit boot_state timer_state
    for unit in apache2.service mariadb.service unified-hosting-worker.service unified-hosting-scheduler.timer "$@"; do
        systemctl is-active --quiet "$unit" || fail "required systemd unit is not active: $unit"
        # is-enabled can also succeed for static or runtime-only units.
        if ! boot_state="$(systemctl is-enabled "$unit")" || [[ "$boot_state" != enabled ]]; then
            fail "required systemd unit is not enabled for boot: $unit"
        fi
    done
    timer_state="$(systemctl show unified-hosting-scheduler.timer --property=SubState --value)" ||
        fail 'unable to check scheduler timer scheduling state'
    [[ "$timer_state" == waiting || "$timer_state" == running ]] ||
        fail 'scheduler timer has no pending or running invocation'
    check_scheduler_service
}

require_root() {
    if [[ "${EUID}" -ne 0 ]]; then
        fail "run this installer as root"
    fi
}

ensure_state_dirs() {
    [[ ! -L "${INSTALLER_STATE_DIR}" ]] || fail "installer state directory must not be a symlink"
    local item mode
    for item in "${INSTALLER_WORK_DIR}" "${INSTALLER_STATE_FILE}" "${INSTALLER_CONFIG_FILE}" "${INSTALLER_STATUS_FILE}" "${INSTALLER_MIGRATION_MARKER}" "${INSTALLER_STATE_DIR}/installer.lock"; do
        [[ ! -L "$item" ]] || fail "installer state entries must not be symlinks"
    done
    if [[ -d "${INSTALLER_STATE_DIR}" ]]; then
        [[ "$(stat -c %u "${INSTALLER_STATE_DIR}")" == 0 ]] || fail "existing installer state must be root-owned"
    fi
    for item in "${INSTALLER_CONFIG_FILE}" "${INSTALLER_STATE_FILE}"; do
        [[ ! -e "$item" || "$(stat -c %u "$item")" == 0 ]] || fail "existing installer state files must be root-owned"
    done
    for item in "${INSTALLER_STATE_DIR}" "${INSTALLER_WORK_DIR}" "${INSTALLER_CONFIG_FILE}" "${INSTALLER_STATE_FILE}"; do
        if [[ -e "$item" ]]; then
            [[ "$(stat -c %u "$item")" == 0 ]] || fail "installer state must be root-owned"
            mode="$(stat -c %a "$item")"
            (( (8#$mode & 0022) == 0 )) || fail "existing installer state must not be group/world writable; repair it offline first"
        fi
    done
    mkdir -p "${INSTALLER_STATE_DIR}" "${INSTALLER_WORK_DIR}"
    chown root:root "${INSTALLER_STATE_DIR}" "${INSTALLER_WORK_DIR}"
    chmod 700 "${INSTALLER_STATE_DIR}" "${INSTALLER_WORK_DIR}"
    touch "${INSTALLER_STATE_FILE}"
    chmod 600 "${INSTALLER_STATE_FILE}"
    if [[ -f "${INSTALLER_CONFIG_FILE}" ]]; then chmod 600 "${INSTALLER_CONFIG_FILE}"; fi
    acquire_installer_lock
}

acquire_installer_lock() {
    exec 9>"${INSTALLER_STATE_DIR}/installer.lock"
    flock -n 9 || fail "another installer/update is running; inspect --status"
}

write_status() {
    local status="$1" temporary
    temporary="$(mktemp "${INSTALLER_STATE_DIR}/.status.XXXXXX")"
    printf '{"mode":"%s","current_version":"%s","target_version":"%s","stage":"%s","state":"%s","rollback":"%s","updated_at":"%s","recovery_evidence":"not_recorded","update_automation":"blocked_pending_recovery"}\n' \
        "${INSTALLER_MODE}" "${INSTALLER_CURRENT}" "${INSTALLER_TARGET}" "${INSTALLER_STAGE}" "$status" "${INSTALLER_ROLLBACK}" "$(date -u +%FT%TZ)" > "$temporary"
    chmod 600 "$temporary"
    mv -f "$temporary" "${INSTALLER_STATUS_FILE}"
}

stage() {
    INSTALLER_STAGE="$1"
    write_status running
    log "stage: $1 | current: ${INSTALLER_CURRENT} | target: ${INSTALLER_TARGET}"
}

on_error() {
    trap - ERR INT TERM
    write_status failed || true
    printf '[installer] failed at stage %s. Status: %s\n' "${INSTALLER_STAGE}" "${INSTALLER_STATUS_FILE}" >&2
    printf '[installer] rollback: %s. No automatic database or file rollback was attempted.\n' "${INSTALLER_ROLLBACK}" >&2
    exit 1
}

parse_arguments() {
    while (($#)); do
        case "$1" in
            --target) [[ $# -ge 2 ]] || fail "--target requires a reviewed 40-character commit"; INSTALLER_TARGET="$2"; shift 2 ;;
            --archive) [[ $# -ge 2 ]] || fail "--archive requires an absolute local archive path"; INSTALLER_ARCHIVE="$2"; shift 2 ;;
            --sha256) [[ $# -ge 2 ]] || fail "--sha256 requires the independently expected archive digest"; INSTALLER_ARCHIVE_SHA256="$2"; shift 2 ;;
            --status) require_root; [[ -f "${INSTALLER_STATUS_FILE}" ]] || fail "no installer status recorded"; cat "${INSTALLER_STATUS_FILE}"; exit 0 ;;
            --acknowledge-migration-repair) INSTALLER_ACK_REPAIR=1; shift ;;
            *) fail "usage: bootstrap.sh --target <40-character-commit> [--archive /absolute/release.tar.gz --sha256 <64-character-digest>] [--acknowledge-migration-repair] | --status" ;;
        esac
    done
    [[ "${INSTALLER_TARGET}" =~ ^[a-f0-9]{40}$ ]] || fail "--target must be an immutable reviewed lowercase 40-character commit"
    if [[ -n "${INSTALLER_ARCHIVE}" || -n "${INSTALLER_ARCHIVE_SHA256}" ]]; then
        [[ "${INSTALLER_ARCHIVE}" == /* && "${INSTALLER_ARCHIVE_SHA256}" =~ ^[a-f0-9]{64}$ ]] || fail "local release requires --archive /absolute/path and --sha256 <expected-lowercase-digest>"
    fi
}

local_artifact_tool() {
    local tool
    tool="$(dirname -- "${BASH_SOURCE[0]}")/release-artifact.py"
    [[ -f "$tool" && ! -L "$tool" ]] || fail "the reviewed release-artifact.py must be beside bootstrap.sh"
    python3 "$tool" "$@"
}

validate_local_artifact() {
    if [[ -n "${INSTALLER_ARCHIVE}" ]]; then
        command -v python3 >/dev/null || fail "local artifacts require Python 3; provision it before installation"
        local_artifact_tool verify --archive="${INSTALLER_ARCHIVE}" --commit="${INSTALLER_TARGET}" --sha256="${INSTALLER_ARCHIVE_SHA256}" --check-installer-scripts
    fi
}

check_prerequisites() {
    local command
    for command in bash curl tar flock mktemp readlink stat; do
        command -v "$command" >/dev/null || fail "missing prerequisite: $command; install curl, ca-certificates, tar and util-linux first"
    done
    [[ -d /run/systemd/system ]] || fail "a systemd-booted Ubuntu 24.04 host is required (not a container/chroot)"
    [[ -t 0 ]] || fail "interactive terminal required for installation/update configuration prompts"
}

check_recovery_state() {
    if [[ -f "${INSTALLER_MIGRATION_MARKER}" ]]; then
        INSTALLER_ROLLBACK="manual_recovery_required"
        [[ "${INSTALLER_ACK_REPAIR}" == 1 ]] || fail "previous migration/activation was interrupted; inspect database and backups, repair it, then use --acknowledge-migration-repair"
        [[ "$(cat "${INSTALLER_MIGRATION_MARKER}")" == "${INSTALLER_TARGET}" ]] || fail "recovery must use the same interrupted target; inspect the pending marker"
    fi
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

prompt_optional_secret() {
    local variable_name="$1"
    local current_value="${!variable_name:-}"
    if [[ -z "$current_value" ]]; then
        read -r -s -p "$2: " current_value
        printf '\n'
        printf -v "$variable_name" '%s' "$current_value"
    fi
}

detect_public_ip() {
    curl -fsSL https://api.ipify.org 2>/dev/null || true
}

reject_legacy_admin_config() {
    [[ ! -L "${INSTALLER_CONFIG_FILE}" ]] || fail "installer configuration must not be a symlink"
    if [[ -f "${INSTALLER_CONFIG_FILE}" ]] && grep -Eq '^INSTALLER_(ADMIN|CUSTOMER)_PASSWORD=' "${INSTALLER_CONFIG_FILE}"; then
        fail "legacy account-password configuration refused before loading; preserve it privately and follow docs/installer-secret-retirement.md for reviewed offline recovery. No file was erased"
    fi
}

load_saved_config() {
    reject_legacy_admin_config
    [[ ! -L "${INSTALLER_CONFIG_FILE}" ]] || fail "installer configuration must not be a symlink"
    if [[ -f "${INSTALLER_CONFIG_FILE}" ]]; then
        # shellcheck disable=SC1090
        source "${INSTALLER_CONFIG_FILE}"
    fi
}

persist_config() {
    [[ ! -L "${INSTALLER_CONFIG_FILE}" ]] || fail "installer configuration must not be a symlink"
    cat > "${INSTALLER_CONFIG_FILE}" <<EOF
INSTALLER_GITHUB_REPO=$(printf '%q' "${INSTALLER_GITHUB_REPO}")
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
INSTALLER_MAIL_OUTBOUND_DOMAIN=$(printf '%q' "${INSTALLER_MAIL_OUTBOUND_DOMAIN}")
INSTALLER_MAIL_OUTBOUND_IPV4=$(printf '%q' "${INSTALLER_MAIL_OUTBOUND_IPV4}")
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
INSTALLER_CUSTOMER_NAME=$(printf '%q' "${INSTALLER_CUSTOMER_NAME}")
INSTALLER_CUSTOMER_EMAIL=$(printf '%q' "${INSTALLER_CUSTOMER_EMAIL}")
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

collect_outbound_sender() {
    case "$INSTALLER_NOTIFICATION_EMAIL_TRANSPORT" in
        log)
            INSTALLER_MAIL_OUTBOUND_DOMAIN=''
            INSTALLER_MAIL_OUTBOUND_IPV4=''
            return
            ;;
        mail) ;;
        *) fail "transactional email transport must be log or mail" ;;
    esac

    # Neither the panel address nor the inbound MX proves how the final relay sends.
    prompt_value INSTALLER_MAIL_OUTBOUND_DOMAIN "Verified relay sender domain (must match From)"
    prompt_value INSTALLER_MAIL_OUTBOUND_IPV4 "Verified relay outbound IPv4"
    [[ "${INSTALLER_MAIL_FROM_ADDRESS,,}" == *@"${INSTALLER_MAIL_OUTBOUND_DOMAIN,,}" ]] ||
        fail "relay sender domain must match the From address"
    python3 -I - "$INSTALLER_MAIL_OUTBOUND_IPV4" <<'PY' || fail "relay outbound IPv4 is invalid"
import ipaddress, sys
try:
    ipaddress.IPv4Address(sys.argv[1])
except ValueError:
    sys.exit(1)
PY
}

collect_configuration() {
    load_saved_config

    local detected_public_ip
    detected_public_ip="$(detect_public_ip)"

    prompt_value INSTALLER_GITHUB_REPO "GitHub repository slug" "${GITHUB_REPO_DEFAULT}"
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
    collect_outbound_sender
    prompt_optional INSTALLER_OPERATOR_ALERT_EMAIL "Operator alert email (optional)" ""
    prompt_optional INSTALLER_BACKUP_DAILY_ENABLED "Enable daily backups (1|0)" "1"
    prompt_optional INSTALLER_BACKUP_OFFSITE_ENABLED "Enable offsite SFTP replication (1|0)" "0"
    prompt_optional_secret INSTALLER_BACKUP_OFFSITE_ENCRYPTION_KEY "Offsite encryption key (required when offsite enabled)"
    prompt_optional INSTALLER_BACKUP_OFFSITE_SFTP_HOST "Offsite SFTP host (required when offsite enabled)" ""
    prompt_optional INSTALLER_BACKUP_OFFSITE_SFTP_PORT "Offsite SFTP port" "22"
    prompt_optional INSTALLER_BACKUP_OFFSITE_SFTP_USER "Offsite SFTP username (required when offsite enabled)" ""
    prompt_optional_secret INSTALLER_BACKUP_OFFSITE_SFTP_PASSWORD "Offsite SFTP password (required when offsite enabled)"
    prompt_optional INSTALLER_BACKUP_OFFSITE_SFTP_REMOTE_PATH "Offsite SFTP remote base path" "/unified-hosting-backups"
    prompt_value INSTALLER_SSL_RENEWAL_WINDOW_DAYS "SSL renewal window (auto or days before expiry)" "auto"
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
    prompt_optional_secret INSTALLER_STRIPE_SECRET_KEY "Stripe secret key (optional)"
    prompt_optional_secret INSTALLER_STRIPE_WEBHOOK_SECRET "Stripe webhook secret (optional)"
    prompt_optional INSTALLER_REGISTRAR_PROVIDER "Registrar provider" "simulated"
    prompt_optional_secret INSTALLER_REGISTRAR_API_KEY "Registrar API key (optional)"
    prompt_optional_secret INSTALLER_REGISTRAR_API_SECRET "Registrar API secret (optional)"
    prompt_optional INSTALLER_REGISTRAR_NAMESILO_ENDPOINT "Namesilo API endpoint" "https://www.namesilo.com/api"
    prompt_value INSTALLER_ADMIN_NAME "Initial admin name" "Platform Admin"
    INSTALLER_ADMIN_EMAIL=''
    unset INSTALLER_ADMIN_PASSWORD INSTALLER_CUSTOMER_PASSWORD
    INSTALLER_CUSTOMER_NAME=""
    INSTALLER_CUSTOMER_EMAIL=""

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

    validate_configuration
    assert_fresh_installation
    persist_config
}

# Fail closed until complete backup and restore acceptance exists. This runs
# before saved configuration or any application/shared state can be rewritten.
assert_fresh_installation() {
    [[ ! -e "${INSTALLER_INSTALL_PATH}/current" && ! -L "${INSTALLER_INSTALL_PATH}/current" ]] || fail "updates are disabled pending verified backup and recovery acceptance; existing installation was not changed"
    [[ ! -e "${INSTALLER_INSTALL_PATH}/shared" && ! -L "${INSTALLER_INSTALL_PATH}/shared" ]] || fail "existing shared state requires reviewed offline backup and recovery; this installer accepts an empty fresh destination only"
    [[ ! -e "${INSTALLER_MIGRATION_MARKER}" && ! -L "${INSTALLER_MIGRATION_MARKER}" ]] || fail "interrupted migration recovery is disabled pending verified backup and recovery acceptance; use a reviewed offline recovery procedure"
    [[ ! -e "${INSTALLER_STATE_DIR}/runtime-accepted" && ! -L "${INSTALLER_STATE_DIR}/runtime-accepted" ]] || fail "existing runtime acceptance requires reviewed offline recovery"
}

validate_configuration() {
    [[ "${INSTALLER_GITHUB_REPO}" =~ ^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$ ]] || fail "repository must be owner/name"
    [[ "${INSTALLER_INSTALL_PATH}" =~ ^/opt/[A-Za-z0-9_/-]+$ && "${INSTALLER_INSTALL_PATH}" != *..* ]] || fail "install path must be a contained absolute path below /opt"
    local path parent mode
    for path in "${INSTALLER_INSTALL_PATH}" "${INSTALLER_INSTALL_PATH}/releases" "${INSTALLER_INSTALL_PATH}/shared" "${INSTALLER_INSTALL_PATH}/shared/public"; do
        [[ ! -L "$path" ]] || fail "installer-managed directories must not be symlinks"
        if [[ -e "$path" ]]; then
            [[ -d "$path" && "$(stat -c %u "$path")" == 0 ]] || fail "existing managed parents must be root-owned; repair legacy ownership offline"
            mode="$(stat -c %a "$path")"
            (( (8#$mode & 0022) == 0 )) || fail "existing managed parents must not be group/world writable; repair legacy ownership offline"
        fi
    done
    if [[ -d "${INSTALLER_INSTALL_PATH}" ]]; then
        [[ "$(readlink -f "${INSTALLER_INSTALL_PATH}")" == "${INSTALLER_INSTALL_PATH}" ]] || fail "install path must not contain linked parent directories"
    fi
    parent="$(dirname "${INSTALLER_INSTALL_PATH}")"
    while [[ "$parent" != / ]]; do
        [[ "$(stat -c %u "$parent")" == 0 ]] || fail "install path parents must be root-owned"
        mode="$(stat -c %a "$parent")"
        (( (8#$mode & 0022) == 0 )) || fail "install path parents must not be group/world writable"
        parent="$(dirname "$parent")"
    done
    [[ "${INSTALLER_SYSTEM_USER}" =~ ^[a-z_][a-z0-9_-]*$ ]] || fail "invalid system user"
    [[ "${INSTALLER_DB_NAME}" =~ ^[A-Za-z][A-Za-z0-9_]*$ && "${INSTALLER_DB_USER}" =~ ^[A-Za-z][A-Za-z0-9_]*$ ]] || fail "database name/user must contain letters, digits and underscores"
    [[ "${INSTALLER_DB_HOST}" == "127.0.0.1" && "${INSTALLER_DB_PORT}" == "3306" ]] || fail "this appliance installer supports local MariaDB at 127.0.0.1:3306 only"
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
    mkdir -p \
        "${INSTALLER_INSTALL_PATH}/releases" \
        "${INSTALLER_INSTALL_PATH}/shared/storage/sites" \
        "${INSTALLER_INSTALL_PATH}/shared/storage/mail" \
        "${INSTALLER_INSTALL_PATH}/shared/storage/backups" \
        "${INSTALLER_INSTALL_PATH}/shared/storage/imports" \
        "${INSTALLER_INSTALL_PATH}/shared/public/uploads"

    # Executable release code/parents must never be writable by the web/worker identity.
    chown root:root "${INSTALLER_INSTALL_PATH}" "${INSTALLER_INSTALL_PATH}/releases"
    chmod 755 "${INSTALLER_INSTALL_PATH}" "${INSTALLER_INSTALL_PATH}/releases"
    chown root:www-data "${INSTALLER_INSTALL_PATH}/shared" "${INSTALLER_INSTALL_PATH}/shared/public"
    chmod 750 "${INSTALLER_INSTALL_PATH}/shared" "${INSTALLER_INSTALL_PATH}/shared/public"
    local path
    for path in storage storage/sites storage/mail storage/backups storage/imports public/uploads; do
        chown "${INSTALLER_SYSTEM_USER}:www-data" "${INSTALLER_INSTALL_PATH}/shared/$path"
        chmod 775 "${INSTALLER_INSTALL_PATH}/shared/$path"
    done

    mark_step_done "directories"
}

download_release() {
    local tarball_url archive_path
    INSTALLER_RELEASE_PATH="${INSTALLER_INSTALL_PATH}/releases/${INSTALLER_TARGET}"
    archive_path="${INSTALLER_WORK_DIR}/release-${INSTALLER_TARGET}.tar.gz"
    [[ ! -e "${INSTALLER_RELEASE_PATH}" && ! -L "${INSTALLER_RELEASE_PATH}" ]] || fail "target release directory already exists; inspect it and move it aside before retrying (it may contain a partial candidate)"
    if [[ -n "${INSTALLER_ARCHIVE}" ]]; then
        # Reverify the same immutable identities during extraction, not only at
        # preflight. The helper snapshots bytes and never extracts tar links.
        local_artifact_tool extract --archive="${INSTALLER_ARCHIVE}" --commit="${INSTALLER_TARGET}" --sha256="${INSTALLER_ARCHIVE_SHA256}" --destination="${INSTALLER_RELEASE_PATH}" --check-installer-scripts
    else
        tarball_url="https://github.com/${INSTALLER_GITHUB_REPO}/archive/${INSTALLER_TARGET}.tar.gz"
        mkdir -p "${INSTALLER_RELEASE_PATH}"
        curl --proto '=https' --tlsv1.2 --fail --show-error --location "${tarball_url}" -o "${archive_path}"
        tar -xzf "${archive_path}" -C "${INSTALLER_RELEASE_PATH}" --strip-components=1 --no-same-owner --no-same-permissions
    fi
    [[ -f "${INSTALLER_RELEASE_PATH}/bin/install-render.php" && -f "${INSTALLER_RELEASE_PATH}/bin/migrate.php" ]] || fail "release is incomplete"
    rm -rf "${INSTALLER_RELEASE_PATH}/storage" "${INSTALLER_RELEASE_PATH}/public/uploads"
    ln -s "${INSTALLER_INSTALL_PATH}/shared/storage" "${INSTALLER_RELEASE_PATH}/storage"
    ln -s "${INSTALLER_INSTALL_PATH}/shared/public/uploads" "${INSTALLER_RELEASE_PATH}/public/uploads"
    ln -s "${INSTALLER_INSTALL_PATH}/shared/.env" "${INSTALLER_RELEASE_PATH}/.env"
    printf '%s\n' "${INSTALLER_TARGET}" > "${INSTALLER_RELEASE_PATH}/.release-version"
    chown -R --no-dereference root:root "${INSTALLER_RELEASE_PATH}"
    find "${INSTALLER_RELEASE_PATH}" -type d -exec chmod 755 {} +
    find "${INSTALLER_RELEASE_PATH}" -type f -exec chmod 644 {} +
}

render_application_files() {
    export INSTALLER_GITHUB_REPO INSTALLER_APP_NAME INSTALLER_HOSTNAME INSTALLER_APP_URL
    export INSTALLER_INSTALL_PATH INSTALLER_SYSTEM_USER INSTALLER_DB_HOST INSTALLER_DB_PORT INSTALLER_DB_NAME
    export INSTALLER_DB_USER INSTALLER_DB_PASS INSTALLER_MAIL_HOST INSTALLER_MAIL_IP INSTALLER_MAIL_IMAP_PORT
    export INSTALLER_MAIL_POP_PORT INSTALLER_MAIL_SMTP_PORT INSTALLER_MAIL_SECURITY INSTALLER_MAIL_DKIM_PUBLIC_KEY
    export INSTALLER_MAIL_OUTBOUND_DOMAIN INSTALLER_MAIL_OUTBOUND_IPV4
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
    export INSTALLER_ADMIN_NAME INSTALLER_ADMIN_EMAIL
    unset INSTALLER_ADMIN_PASSWORD INSTALLER_CUSTOMER_PASSWORD
    export INSTALLER_CUSTOMER_NAME INSTALLER_CUSTOMER_EMAIL

    # Keep the accepted environment intact if rendering/validation fails.
    local env_candidate="${INSTALLER_STATE_DIR}/.env-candidate"
    php "${INSTALLER_RELEASE_PATH}/bin/install-render.php" env > "$env_candidate"
    chown "${INSTALLER_SYSTEM_USER}:www-data" "$env_candidate"
    chmod 640 "$env_candidate"
    mv -f "$env_candidate" "${INSTALLER_INSTALL_PATH}/shared/.env"
    php "${INSTALLER_RELEASE_PATH}/bin/install-render.php" apache-vhost > /etc/apache2/sites-available/unified-hosting-platform.conf
    php "${INSTALLER_RELEASE_PATH}/bin/install-render.php" worker-service > /etc/systemd/system/unified-hosting-worker.service
    php "${INSTALLER_RELEASE_PATH}/bin/install-render.php" scheduler-service > /etc/systemd/system/unified-hosting-scheduler.service
    php "${INSTALLER_RELEASE_PATH}/bin/install-render.php" scheduler-timer > /etc/systemd/system/unified-hosting-scheduler.timer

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
    local occupied
    occupied="$(env -i PATH=/usr/bin:/bin /usr/bin/mysql --no-defaults --protocol=SOCKET --socket=/run/mysqld/mysqld.sock --user=root --batch --skip-column-names -e "SELECT (SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name='${db_name}') + (SELECT COUNT(*) FROM mysql.user WHERE User='${db_user}' AND Host='${db_host}');")"
    [[ "$occupied" == 0 ]] || fail "database or account name already exists; fresh installer will not adopt it"
    env -i PATH=/usr/bin:/bin /usr/bin/mysql --no-defaults --protocol=SOCKET --socket=/run/mysqld/mysqld.sock --user=root <<SQL
SET SESSION sql_mode = 'NO_BACKSLASH_ESCAPES';
CREATE DATABASE \`${db_name}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER '${db_user}'@'${db_host}' IDENTIFIED BY '${db_pass}';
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

collect_initial_identity() {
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
    # PHP variables must remain literal; identity values enter only through stdin.
    # shellcheck disable=SC2016
    printf '%s\n%s' "$email" "$hash" | php -r '$email=rtrim(fgets(STDIN),"\n");$hash=stream_get_contents(STDIN);echo json_encode(["email"=>$email,"password_hash"=>$hash],JSON_THROW_ON_ERROR);' > "$identity"
    chmod 600 "$identity"
    INSTALLER_ADMIN_EMAIL="$email"
    unset hash
}

application_php() {
    runuser -u "${INSTALLER_SYSTEM_USER}" -- env -i PATH=/usr/bin:/bin HOME="/var/lib/${INSTALLER_SYSTEM_USER}" /usr/bin/php "$@"
}

prepare_application_database() {
    INSTALLER_ROLLBACK="manual_recovery_required"
    stage database
    # Database and account creation can commit before the application migrations.
    printf '%s\n' "${INSTALLER_TARGET}" > "${INSTALLER_MIGRATION_MARKER}"
    sync -f "${INSTALLER_MIGRATION_MARKER}"
    configure_database
}

run_application_bootstrap() {
    log "running migrations; DDL may partially commit. Automatic rollback is unavailable"
    application_php "${INSTALLER_RELEASE_PATH}/bin/migrate.php"
    if [[ "${INSTALLER_MODE}" == "install" ]]; then
        application_php "${INSTALLER_RELEASE_PATH}/bin/install-initial-admin.php" create < "${INSTALLER_STATE_DIR}/initial-admin.json"
        rm -- "${INSTALLER_STATE_DIR}/initial-admin.json"
        application_php "${INSTALLER_RELEASE_PATH}/bin/seed-catalog.php"
    else
        application_php "${INSTALLER_RELEASE_PATH}/bin/seed-catalog.php" --builder-only
    fi

    mark_step_done "app-bootstrap"
}

install_runtime_startup_gate() {
    local gate=sitecritter-installer-startup-gate.service unit directory path
    local -a protected_units=(apache2.service unified-hosting-worker.service
        unified-hosting-scheduler.timer unified-hosting-scheduler.service)
    for path in "${INSTALLER_SYSTEMD_DIR}/${gate}" \
        "${INSTALLER_STATE_DIR}/runtime-startup-gate" "${INSTALLER_STATE_DIR}/runtime-acceptance.lock"; do
        [[ ! -e "$path" && ! -L "$path" ]] || fail "existing startup gate requires reviewed offline recovery: $path"
    done
    for unit in "${protected_units[@]}"; do
        directory="${INSTALLER_SYSTEMD_DIR}/${unit}.d"
        [[ ! -L "$directory" ]] || fail "linked systemd configuration directory refused: $directory"
        path="$directory/50-sitecritter-installer-startup-gate.conf"
        [[ ! -e "$path" && ! -L "$path" ]] || fail "existing startup gate drop-in requires reviewed offline recovery: $path"
    done

    : > "${INSTALLER_STATE_DIR}/runtime-acceptance.lock"
    cat > "${INSTALLER_STATE_DIR}/runtime-startup-gate" <<'GATE'
set -euo pipefail
state="$1"
pending="$state/migration-pending"
accepted="$state/runtime-accepted"
lock="$state/runtime-acceptance.lock"
ready=0

while :; do
    if [[ -f "$pending" && ! -L "$pending" && -f "$lock" && ! -L "$lock" ]]; then
        lock_status=0
        flock --nonblock --conflict-exit-code 42 "$lock" true || lock_status=$?
        if [[ "$lock_status" == 42 ]]; then
            if (( ! ready )); then
                systemd-notify --ready
                ready=1
            fi
            sleep 0.2
            continue
        fi
    fi
    # The installer atomically renames pending to accepted before releasing its lock.
    if [[ -f "$accepted" && ! -L "$accepted" && ! -e "$pending" && ! -L "$pending" ]] \
        && read -r target < "$accepted" && [[ "$target" =~ ^[0-9a-f]{40}$ ]]; then
        if (( ! ready )); then systemd-notify --ready; fi
        exit 0
    fi
    printf 'SiteCritter startup requires completed or live installer acceptance.\n' >&2
    exit 1
done
GATE
    cat > "${INSTALLER_SYSTEMD_DIR}/${gate}" <<UNIT
[Unit]
Description=SiteCritter installation startup gate
RequiresMountsFor=${INSTALLER_STATE_DIR}

[Service]
Type=notify
NotifyAccess=all
RemainAfterExit=yes
TimeoutStartSec=10s
Environment=PATH=/usr/sbin:/usr/bin:/sbin:/bin
ExecStart=/bin/bash ${INSTALLER_STATE_DIR}/runtime-startup-gate ${INSTALLER_STATE_DIR}
UNIT
    chmod 644 "${INSTALLER_SYSTEMD_DIR}/${gate}"
    for unit in "${protected_units[@]}"; do
        directory="${INSTALLER_SYSTEMD_DIR}/${unit}.d"
        if [[ ! -d "$directory" ]]; then
            mkdir -m 755 -- "$directory"
        fi
        cat > "$directory/50-sitecritter-installer-startup-gate.conf" <<UNIT
[Unit]
BindsTo=$gate
After=$gate
UNIT
        chmod 644 "$directory/50-sitecritter-installer-startup-gate.conf"
    done
    sync -f "${INSTALLER_SYSTEMD_DIR}" "${INSTALLER_STATE_DIR}"
    systemctl daemon-reload
}

enable_runtime_services() {
    systemctl enable --now unified-hosting-worker.service
    systemctl enable --now unified-hosting-scheduler.timer

    mark_step_done "runtime-services"
}

run_health_check() {
    log "running application health check"
    application_php "${INSTALLER_RELEASE_PATH}/bin/install-healthcheck.php"
}

quiesce_application() {
    # Maintenance outage is deliberate. Never restart old code automatically after DDL.
    systemctl stop apache2
    if [[ -f /etc/systemd/system/unified-hosting-worker.service ]]; then
        systemctl stop unified-hosting-worker.service
    fi
    if [[ -f /etc/systemd/system/unified-hosting-scheduler.timer ]]; then
        systemctl stop unified-hosting-scheduler.timer unified-hosting-scheduler.service
    fi
}

activate_release() {
    local pending="${INSTALLER_INSTALL_PATH}/.current-${INSTALLER_TARGET}"
    [[ ! -e "$pending" && ! -L "$pending" ]] || fail "pending activation link already exists; inspect before retrying"
    ln -s "${INSTALLER_RELEASE_PATH}" "$pending"
    mv -Tf "$pending" "${INSTALLER_INSTALL_PATH}/current"
    a2dissite 000-default.conf >/dev/null 2>&1 || true
    a2ensite unified-hosting-platform.conf
    apache2ctl configtest
    systemctl enable --now apache2.service
}

complete_installation() {
    mv -Tf "${INSTALLER_MIGRATION_MARKER}" "${INSTALLER_STATE_DIR}/runtime-accepted"
    sync -f "${INSTALLER_STATE_DIR}/runtime-accepted"
    INSTALLER_ROLLBACK="not_available"
    INSTALLER_STAGE="complete"
    write_status completed
    log "control-plane installation/update complete; target: ${INSTALLER_TARGET}"
    log "application URL: ${INSTALLER_APP_URL}"
    log "admin login: ${INSTALLER_ADMIN_EMAIL} (password is not printed)"
    log "status: sudo bash bootstrap.sh --status"
    log "Hosting runtime is unavailable by default; control-plane installed does not mean hosting is production ready"
    log "Accepted Linux backend, TLS, DNS/mail delivery, runtime isolation and complete recovery still require deployment acceptance"
}

# A worker can stop or a timer can fail while PHP and the sign-in page
# are responding. Validate the same units on both sides of the probe.
check_quickstart_services_and_panel() {
    local probe="$1"
    shift
    check_quickstart_services "$@"
    "$probe"
    check_quickstart_services "$@"
}

# Unlike the quickstarts, the configurable vhost has no fixed loopback login URL.
check_activated_installation() {
    check_quickstart_services_and_panel run_health_check "$@"
}

finish_release_activation() {
    (($#)) || fail "missing runtime acceptance check"
    stage activation; activate_release
    stage services; enable_runtime_services
    stage acceptance; "$@"
    complete_installation
}

run_runtime_acceptance() {
    # The installer alone holds this descriptor. Descendants cannot keep the gate
    # open after the installer exits during activation or the HTTP acceptance probe.
    exec 8<> "${INSTALLER_STATE_DIR}/runtime-acceptance.lock"
    flock -n 8 || fail "another installer owns runtime acceptance"
    finish_release_activation "$@" 8>&-
    exec 8>&-
}

main() {
    parse_arguments "$@"
    require_root
    check_ubuntu_release
    check_prerequisites
    [[ -n "$INSTALLER_ARCHIVE" ]] || fail "secure fresh installation requires a reviewed local --archive and --sha256; remote-only bootstrap is retired"
    validate_local_artifact
    reject_legacy_admin_config
    ensure_state_dirs
    # Reject an unsafe rerun before taking ownership of the last status receipt.
    check_recovery_state
    INSTALLER_STATUS_STARTED=1
    trap on_error ERR INT TERM
    stage configuration
    collect_configuration
    stage packages; install_packages
    stage system_user; ensure_system_user
    stage directories; prepare_directories
    stage download; download_release
    stage identity; collect_initial_identity
    stage maintenance; quiesce_application
    stage configuration_files; render_application_files; install_runtime_startup_gate
    prepare_application_database
    stage migrations; run_application_bootstrap
    stage health_check; run_health_check
    run_runtime_acceptance check_activated_installation
}

# Sourcing exposes component functions without executing a privileged installation.
# Direct file/stdin execution retains every root, platform and recovery gate.
if [[ "${BASH_SOURCE[0]:-$0}" == "$0" ]]; then
    main "$@"
fi
