#!/usr/bin/env python3
"""Exercise both quickstarts with mocked package, service, and HTTP commands."""
import os
from pathlib import Path
import subprocess
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]
SHELL = os.environ.get("QUICKSTART_TEST_BASH", "bash")
MOCK_INSTALL = r"""
source "$1"
apt-get() {
    printf 'APT: %s\n' "$*"
    if [[ "$1" == "$QUICKSTART_TEST_APT_FAILURE" ]]; then
        return 100
    fi
}
a2enmod() { printf 'MODULE: %s\n' "$*"; }
systemctl() { printf 'SERVICE: %s\n' "$*"; }
php-fpm8.5() { printf 'FPM: %s\n' "$*"; }
mark_step_done() { printf 'COMPLETE: %s\n' "$*"; }
install_packages
"""
MOCK_LOGIN = r"""
source "$1"
INSTALLER_STATUS_STARTED=1
INSTALLER_STAGE=acceptance
write_status() { printf 'STATE: %s\n' "$1"; }
curl() {
    printf 'PROBE: %s\n' "$*" >&2
    if [[ "$QUICKSTART_TEST_CURL_EXIT" != 0 ]]; then
        return "$QUICKSTART_TEST_CURL_EXIT"
    fi
    printf '%s\n%s' "$QUICKSTART_TEST_HTTP_BODY" "$QUICKSTART_TEST_HTTP_STATUS"
}
check_quickstart_login
printf 'LOGIN: reachable\n'
"""
MOCK_ACTIVATION = r"""
source "$1"
INSTALLER_TARGET=synthetic-commit
INSTALLER_INSTALL_PATH="/sitecritter-fixture/${BASHPID}"
INSTALLER_RELEASE_PATH="$INSTALLER_INSTALL_PATH/releases/$INSTALLER_TARGET"
ln() { :; }
mv() { :; }
a2dissite() { :; }
a2ensite() { :; }
apache2ctl() { printf 'CONFIG: %s\n' "$*"; return "$QUICKSTART_TEST_CONFIG_EXIT"; }
systemctl() { printf 'SERVICE: %s\n' "$*"; return "$QUICKSTART_TEST_ENABLE_EXIT"; }
activate_release
printf 'ACTIVATION: complete\n'
"""
MOCK_BOOT_HEALTH = r"""
source "$1"
INSTALLER_STATUS_STARTED=1
INSTALLER_STAGE=acceptance
write_status() { printf 'STATE: %s\n' "$1"; }
run_health_check() { printf 'APP: reached\n'; }
systemctl() {
    printf 'SERVICE: %s\n' "$*" >&2
    case "$1" in
        is-active) [[ "$3" != "$QUICKSTART_TEST_INACTIVE_UNIT" ]] ;;
        is-enabled)
            if [[ "$2" == "$QUICKSTART_TEST_DISABLED_UNIT" ]]; then
                printf '%s\n' "$QUICKSTART_TEST_UNIT_STATE"
                return "$QUICKSTART_TEST_BOOT_EXIT"
            fi
            printf 'enabled\n'
            ;;
        show)
            printf '%s\n' "$QUICKSTART_TEST_TIMER_STATE"
            return "$QUICKSTART_TEST_TIMER_EXIT"
            ;;
        *) return 21 ;;
    esac
}
if [[ "$QUICKSTART_TEST_ONLY_UNITS" == 1 ]]; then
    if [[ "$1" == */ubuntu-26.04/* ]]; then
        check_quickstart_services php8.5-fpm.service
    else
        check_quickstart_services
    fi
    printf 'UNITS: accepted\n'
else
    quick_health_check
fi
"""
LOGIN_FORM = (
    '<form method="post" action="/login">\n'
    '<input type="hidden" name="_csrf" value="' + 'ab' * 32 + '">\n'
    '</form>'
)
BOOT_UNITS = ("apache2.service", "mariadb.service", "unified-hosting-worker.service", "unified-hosting-scheduler.timer")


class Packages(unittest.TestCase):
    def run_quickstart(self, release, script, **variables):
        return subprocess.run(
            [SHELL, "-c", script, "quickstart-test", f"install/ubuntu-{release}/quickstart.sh"],
            cwd=ROOT,
            env={**os.environ, **variables},
            text=True,
            capture_output=True,
            timeout=20,
        )

    def run_install(self, release, apt_failure=""):
        return self.run_quickstart(release, MOCK_INSTALL, QUICKSTART_TEST_APT_FAILURE=apt_failure)

    def run_boot_health(self, release, **variables):
        defaults = {
            "QUICKSTART_TEST_INACTIVE_UNIT": "", "QUICKSTART_TEST_DISABLED_UNIT": "",
            "QUICKSTART_TEST_UNIT_STATE": "disabled", "QUICKSTART_TEST_BOOT_EXIT": "1",
            "QUICKSTART_TEST_ONLY_UNITS": "0",
            "QUICKSTART_TEST_TIMER_STATE": "waiting", "QUICKSTART_TEST_TIMER_EXIT": "0",
        }
        return self.run_quickstart(release, MOCK_BOOT_HEALTH, **{**defaults, **variables})

    def test_plan_matches_install_and_requires_the_correct_php_backend(self):
        for release in ("24.04", "26.04"):
            with self.subTest(release=release):
                run = self.run_install(release)
                self.assertEqual(run.returncode, 0, run.stderr)
                update, plan, install = [line for line in run.stdout.splitlines() if line.startswith("APT:")]
                self.assertEqual(update, "APT: --error-on=any update")
                self.assertTrue(plan.startswith("APT: --simulate --no-remove install "))
                packages = plan.split()[4:]
                self.assertEqual(install, "APT: --no-remove --assume-yes install " + " ".join(packages))
                self.assertIn("mariadb-server", packages)
                self.assertLess(run.stdout.index(install), run.stdout.index("MODULE:"))
                self.assertIn("COMPLETE: packages", run.stdout)
                self.assertIn("SERVICE: enable --now mariadb.service", run.stdout)
                if release == "26.04":
                    self.assertIn("php8.5-cli", packages)
                    self.assertIn("php8.5-fpm", packages)
                    self.assertNotIn("libapache2-mod-php", packages)
                    self.assertIn("MODULE: rewrite headers proxy_fcgi setenvif", run.stdout)
                    self.assertIn("FPM: --test", run.stdout)
                    self.assertIn("SERVICE: enable --now php8.5-fpm.service", run.stdout)
                else:
                    self.assertIn("libapache2-mod-php", packages)
                    self.assertNotIn("php8.5-fpm", packages)
                    self.assertNotIn("FPM:", run.stdout)

    def test_refresh_failure_stops_before_the_plan_or_install(self):
        for release in ("24.04", "26.04"):
            with self.subTest(release=release):
                run = self.run_install(release, "--error-on=any")
                self.assertEqual(run.returncode, 1)
                self.assertIn("Check network access and the Ubuntu package sources", run.stderr)
                self.assertNotIn("APT: --simulate", run.stdout)
                self.assertNotIn("APT: --no-remove", run.stdout)
                self.assertNotIn("SERVICE:", run.stdout)

    def test_failed_plan_stops_before_installing_or_enabling_services(self):
        for release in ("24.04", "26.04"):
            with self.subTest(release=release):
                run = self.run_install(release, "--simulate")
                self.assertEqual(run.returncode, 1)
                self.assertIn("verify that main and universe are enabled", run.stderr)
                self.assertNotIn("APT: --no-remove", run.stdout)
                self.assertNotIn("SERVICE:", run.stdout)
                self.assertNotIn("COMPLETE:", run.stdout)

    def test_install_failure_does_not_enable_services_or_mark_packages_complete(self):
        for release in ("24.04", "26.04"):
            with self.subTest(release=release):
                run = self.run_install(release, "--no-remove")
                self.assertEqual(run.returncode, 1)
                self.assertIn("Ubuntu could not finish installing the required packages", run.stderr)
                self.assertIn("APT: --simulate", run.stdout)
                self.assertNotIn("SERVICE:", run.stdout)
                self.assertNotIn("COMPLETE:", run.stdout)

    def test_login_probe_uses_a_bounded_direct_loopback_request(self):
        for release in ("24.04", "26.04"):
            with self.subTest(release=release):
                run = self.run_quickstart(
                    release, MOCK_LOGIN, QUICKSTART_TEST_CURL_EXIT="0", QUICKSTART_TEST_HTTP_STATUS="200",
                    QUICKSTART_TEST_HTTP_BODY=LOGIN_FORM,
                )
                self.assertEqual(run.returncode, 0, run.stderr)
                self.assertIn("PROBE: --disable --noproxy * --connect-timeout 2 --max-time 10 --max-filesize 262144", run.stderr)
                self.assertIn("%{http_code} http://127.0.0.1:8080/login", run.stderr)
                self.assertEqual(run.stdout, "LOGIN: reachable\n")
                self.assertNotIn('ab' * 32, run.stdout + run.stderr)

    def test_failed_login_probe_records_stage_and_explains_recovery(self):
        failures = (
            ("28", "000", "Check that Apache is running and review the installer status before retrying."),
            ("0", "503", "returned HTTP 503. Review the Apache and SiteCritter logs before retrying."),
        )
        for release in ("24.04", "26.04"):
            for curl_exit, http_status, guidance in failures:
                with self.subTest(release=release, curl_exit=curl_exit, http_status=http_status):
                    run = self.run_quickstart(
                        release,
                        MOCK_LOGIN,
                        QUICKSTART_TEST_CURL_EXIT=curl_exit,
                        QUICKSTART_TEST_HTTP_STATUS=http_status,
                        QUICKSTART_TEST_HTTP_BODY=LOGIN_FORM,
                    )
                    self.assertEqual(run.returncode, 1, run.stderr)
                    self.assertIn(guidance, run.stderr)
                    self.assertIn("failed at stage acceptance", run.stderr)
                    self.assertEqual(run.stdout, "STATE: failed\n")

    def test_http_200_without_rendered_login_form_fails_acceptance(self):
        invalid_bodies = {
            'unrelated page': '<h1>Apache default page</h1>',
            'unrendered form': LOGIN_FORM.replace('ab' * 32, 'static-placeholder'),
            'form on another route': LOGIN_FORM.replace('action="/login"', 'action="/register"'),
        }
        for release in ("24.04", "26.04"):
            for case, body in invalid_bodies.items():
                with self.subTest(release=release, response=case):
                    run = self.run_quickstart(
                        release, MOCK_LOGIN, QUICKSTART_TEST_CURL_EXIT="0", QUICKSTART_TEST_HTTP_STATUS="200",
                        QUICKSTART_TEST_HTTP_BODY=body,
                    )
                    self.assertEqual(run.returncode, 1, run.stderr)
                    self.assertIn("did not return the SiteCritter sign-in form", run.stderr)
                    self.assertIn("failed at stage acceptance", run.stderr)
                    self.assertEqual(run.stdout, "STATE: failed\n")
                    self.assertNotIn(body, run.stdout + run.stderr)

    def test_activation_enables_apache_only_after_a_valid_config_and_requires_success(self):
        for release in ("24.04", "26.04"):
            for config_exit, enable_exit in (("0", "0"), ("1", "0"), ("0", "1")):
                with self.subTest(release=release, config_exit=config_exit, enable_exit=enable_exit):
                    run = self.run_quickstart(
                        release, MOCK_ACTIVATION, QUICKSTART_TEST_CONFIG_EXIT=config_exit,
                        QUICKSTART_TEST_ENABLE_EXIT=enable_exit,
                    )
                    lines = ["CONFIG: configtest"]
                    if config_exit == "0":
                        lines.append("SERVICE: enable --now apache2.service")
                    if config_exit == enable_exit == "0":
                        lines.append("ACTIVATION: complete")
                    self.assertEqual(run.stdout.splitlines(), lines)
                    self.assertEqual(run.returncode, int(config_exit != "0" or enable_exit != "0"), run.stderr)

    def test_boot_health_checks_each_required_service_and_timer(self):
        for release in ("24.04", "26.04"):
            units = BOOT_UNITS + (("php8.5-fpm.service",) if release == "26.04" else ())
            with self.subTest(release=release):
                run = self.run_boot_health(release, QUICKSTART_TEST_ONLY_UNITS="1")
                self.assertEqual(run.returncode, 0, run.stderr)
                self.assertEqual(run.stdout, "UNITS: accepted\n")
                self.assertEqual(run.stderr.splitlines(), [
                    command for unit in units for command in (
                        f"SERVICE: is-active --quiet {unit}", f"SERVICE: is-enabled {unit}",
                    )
                ] + ["SERVICE: show unified-hosting-scheduler.timer --property=SubState --value"])
            for unit in units:
                with self.subTest(release=release, inactive_unit=unit):
                    run = self.run_boot_health(release, QUICKSTART_TEST_INACTIVE_UNIT=unit)
                    self.assertEqual(run.returncode, 1)
                    self.assertIn(f"required systemd unit is not active: {unit}", run.stderr)
                    self.assertEqual(run.stdout, "STATE: failed\n")
                with self.subTest(release=release, disabled_unit=unit):
                    run = self.run_boot_health(release, QUICKSTART_TEST_DISABLED_UNIT=unit)
                    self.assertEqual(run.returncode, 1)
                    self.assertIn(f"required systemd unit is not enabled for boot: {unit}", run.stderr)
                    self.assertEqual(run.stdout, "STATE: failed\n")

    def test_boot_health_rejects_runtime_and_static_enablement_even_when_systemctl_succeeds(self):
        for release in ("24.04", "26.04"):
            for state in ("enabled-runtime", "static", "alias", ""):
                with self.subTest(release=release, state=state):
                    run = self.run_boot_health(
                        release, QUICKSTART_TEST_DISABLED_UNIT="apache2.service",
                        QUICKSTART_TEST_UNIT_STATE=state, QUICKSTART_TEST_BOOT_EXIT="0",
                    )
                    self.assertEqual(run.returncode, 1)
                    self.assertIn("required systemd unit is not enabled for boot: apache2.service", run.stderr)
                    self.assertEqual(run.stdout, "STATE: failed\n")

    def test_boot_health_requires_a_pending_or_running_scheduler_invocation(self):
        for release in ("24.04", "26.04"):
            for state in ("waiting", "running", "elapsed", "dead", ""):
                with self.subTest(release=release, timer_state=state):
                    run = self.run_boot_health(release, QUICKSTART_TEST_ONLY_UNITS="1",
                                               QUICKSTART_TEST_TIMER_STATE=state)
                    self.assertEqual(run.returncode, 0 if state in ("waiting", "running") else 1, run.stderr)
                    if state not in ("waiting", "running"):
                        self.assertIn("scheduler timer has no pending or running invocation", run.stderr)
                        self.assertEqual(run.stdout, "STATE: failed\n")
            run = self.run_boot_health(release, QUICKSTART_TEST_ONLY_UNITS="1",
                                       QUICKSTART_TEST_TIMER_EXIT="1")
            self.assertEqual(run.returncode, 1)
            self.assertIn("unable to check scheduler timer scheduling state", run.stderr)


class PanelPort(unittest.TestCase):
    """Drive quick_main without inspecting the runner or touching its services."""

    def run_entry(self, release, scenario, *args):
        script = r"""
source "$1"
INSTALLER_STATE_DIR="$2"
INSTALLER_STATUS_FILE="$2/status.json"
INSTALLER_MIGRATION_MARKER="$2/migration-pending"
APP_INSTALL_PATH_DEFAULT="$2/application"
scenario="$3"
shift 3
quick_host_prerequisites() { :; }
ss() {
    [[ "$#" == 3 && "$1" == -H && "$2" == -ltn && "$3" == '( sport = :8080 )' ]] || return 96
    case "$scenario" in
        busy) echo 'LISTEN 0 64 private-fixture:8080 *:*' ;;
        unknown) echo 'private-fixture diagnostic' >&2; return 1 ;;
        diagnostic) echo 'private-fixture diagnostic' >&2 ;;
    esac
}
parse_arguments() { INSTALLER_ARCHIVE=fixture; }
local_artifact_tool() { echo archive; }
ensure_state_dirs() { echo installer-state; }
write_status() { echo "$1 $INSTALLER_STAGE"; }
stage() { INSTALLER_STAGE="$1"; }
collect_configuration() { :; }
install_packages() { echo packages; }
ensure_system_user() { :; }
prepare_directories() { :; }
download_release() { :; }
collect_identity() { if [[ "$scenario" == late ]]; then scenario=busy; fi; }
quiesce_application() { echo maintenance; }
render_application_files() { :; }
install_runtime_startup_gate() { :; }
configure_database() { echo database; }
run_application_bootstrap() { echo migrations; exit 0; }
quick_main "$@"
"""
        with tempfile.TemporaryDirectory() as state:
            run = subprocess.run(
                [SHELL, "-c", script, "panel-port", f"install/ubuntu-{release}/quickstart.sh", state, scenario, *args],
                cwd=ROOT, env={"PATH": os.environ["PATH"]}, text=True, capture_output=True, timeout=10,
            )
            self.assertNotIn("private-fixture", run.stdout + run.stderr)
            return run, {p.name for p in Path(state).iterdir()}

    def test_unavailable_or_unconfirmed_port_stops_before_setup(self):
        for release in ("24.04", "26.04"):
            for scenario in ("busy", "unknown", "diagnostic"):
                with self.subTest(release=release, scenario=scenario):
                    run, files = self.run_entry(release, scenario)
                    self.assertEqual(run.returncode, 1, run.stderr)
                    self.assertIn("8080", run.stderr)
                    self.assertEqual(run.stdout, "")
                    self.assertEqual(files, set())

    def test_port_taken_during_prompts_stops_before_maintenance_or_database(self):
        for release in ("24.04", "26.04"):
            with self.subTest(release=release):
                run, files = self.run_entry(release, "late")
                self.assertEqual(run.returncode, 1, run.stderr)
                self.assertIn("8080", run.stderr)
                self.assertEqual(run.stdout.splitlines(), ["archive", "installer-state", "packages", "failed maintenance"])
                self.assertEqual(files, {"quickstart-owned"})
                run, files = self.run_entry(release, "free")
                self.assertEqual(run.returncode, 0, run.stderr)
                self.assertEqual(run.stdout.splitlines()[-3:], ["maintenance", "database", "migrations"])
                self.assertIn("migration-pending", files)

    def test_companion_host_check_is_read_only_when_panel_port_is_busy_or_free(self):
        for scenario in ("busy", "free"):
            with self.subTest(scenario=scenario):
                run, files = self.run_entry("26.04", scenario, "--check-host")
                self.assertEqual(run.returncode, 1 if scenario == "busy" else 0, run.stderr)
                self.assertEqual(files, set())
                self.assertEqual("prerequisites passed" in run.stdout, scenario == "free")


if __name__ == "__main__":
    unittest.main(verbosity=2)
