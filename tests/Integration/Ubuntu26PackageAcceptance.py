#!/usr/bin/env python3
"""Exercise the advanced installer and both quickstarts with mocked package, service, and HTTP commands."""
import os
from pathlib import Path
import subprocess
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
            case "$2 $3" in
                'unified-hosting-scheduler.timer --property=SubState')
                    printf '%s\n' "$QUICKSTART_TEST_TIMER_STATE"
                    return "$QUICKSTART_TEST_TIMER_EXIT" ;;
                'unified-hosting-scheduler.timer --property=Id')
                    printf '%s\n' "$QUICKSTART_TEST_TIMER_CONFIG"
                    return "$QUICKSTART_TEST_TARGET_EXIT" ;;
                'unified-hosting-scheduler.service --property=LoadState')
                    printf '%s\n' "$QUICKSTART_TEST_SERVICE"
                    return "$QUICKSTART_TEST_SERVICE_EXIT" ;;
                *) return 22 ;;
            esac
            ;;
        *) return 21 ;;
    esac
}
if [[ "$1" == */bootstrap.sh || -n "$QUICKSTART_TEST_STOP_DURING_PROBE" ]]; then
    activate_release() { :; }
    enable_runtime_services() { :; }
    complete_installation() { printf 'COMPLETE: accepted\n'; }
    if [[ -n "$QUICKSTART_TEST_STOP_DURING_PROBE" ]]; then
        run_health_check() {
            printf 'APP: reached\n'
            QUICKSTART_TEST_INACTIVE_UNIT="$QUICKSTART_TEST_STOP_DURING_PROBE"
        }
        quick_panel_check() { run_health_check; }
    fi
    if [[ "$1" == */bootstrap.sh ]]; then
        finish_release_activation check_activated_installation
    else
        finish_release_activation quick_health_check
    fi
elif [[ "$QUICKSTART_TEST_ONLY_UNITS" == 1 ]]; then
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
    '<input name="email" type="email"><input name="password" type="password">\n'
    '<button type="submit">Sign in</button>\n'
    '</form>'
)
BOOT_UNITS = ("apache2.service", "mariadb.service", "unified-hosting-worker.service", "unified-hosting-scheduler.timer")

TIMER = (
    "NeedDaemonReload=no\nActiveState=active\nId=unified-hosting-scheduler.timer\n"
    "LoadState=loaded\nUnit=unified-hosting-scheduler.service"
)
SCHEDULER = (
    "Type=oneshot\nResult=success\nLoadState=loaded\nNeedDaemonReload=no\n"
    "ActiveState=inactive\nId=unified-hosting-scheduler.service"
)


class Packages(unittest.TestCase):
    def run_installer(self, release, script, *, entry="quickstart.sh", **variables):
        return subprocess.run(
            [SHELL, "-c", script, "quickstart-test", f"install/ubuntu-{release}/{entry}"],
            cwd=ROOT,
            env={**os.environ, **variables},
            text=True,
            capture_output=True,
            timeout=20,
        )

    def run_install(self, release, apt_failure=""):
        return self.run_installer(release, MOCK_INSTALL, QUICKSTART_TEST_APT_FAILURE=apt_failure)

    def run_boot_health(self, release, *, entry="quickstart.sh", **variables):
        defaults = {
            "QUICKSTART_TEST_INACTIVE_UNIT": "", "QUICKSTART_TEST_DISABLED_UNIT": "",
            "QUICKSTART_TEST_UNIT_STATE": "disabled", "QUICKSTART_TEST_BOOT_EXIT": "1",
            "QUICKSTART_TEST_ONLY_UNITS": "0", "QUICKSTART_TEST_STOP_DURING_PROBE": "",
            "QUICKSTART_TEST_TIMER_STATE": "waiting", "QUICKSTART_TEST_TIMER_EXIT": "0",
            "QUICKSTART_TEST_TIMER_CONFIG": TIMER, "QUICKSTART_TEST_TARGET_EXIT": "0",
            "QUICKSTART_TEST_SERVICE": SCHEDULER, "QUICKSTART_TEST_SERVICE_EXIT": "0",
        }
        return self.run_installer(release, MOCK_BOOT_HEALTH, entry=entry, **{**defaults, **variables})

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

    def test_probe_accepts_the_rendered_application_login(self):
        # Render the view in a fresh PHP process. Never put the generated token in a failure message.
        page = subprocess.run(
            ["php", "-r", 'require "tests/bootstrap.php"; $_SESSION=[]; require "views/auth/login.php";'],
            cwd=ROOT, capture_output=True, text=True, timeout=15, check=True,
        ).stdout
        for release in ("24.04", "26.04"):
            with self.subTest(release=release):
                run = self.run_installer(
                    release, MOCK_LOGIN, QUICKSTART_TEST_CURL_EXIT="0", QUICKSTART_TEST_HTTP_STATUS="200",
                    QUICKSTART_TEST_HTTP_BODY=page,
                )
                self.assertEqual(run.returncode, 0)
                self.assertNotIn('name="_csrf"', run.stdout + run.stderr)
                self.assertEqual(run.stdout, "LOGIN: reachable\n")

    def test_login_probe_uses_a_bounded_direct_loopback_request(self):
        for release in ("24.04", "26.04"):
            with self.subTest(release=release):
                run = self.run_installer(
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
                    run = self.run_installer(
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
            'wrong method': LOGIN_FORM.replace('method="post"', 'method="get"'),
            'no password': LOGIN_FORM.replace('type="password"', 'type="text"'),
            'disabled email': LOGIN_FORM.replace('name="email"', 'name="email" disabled'),
            'no submit': LOGIN_FORM.replace('type="submit"', 'type="button"'),
            'truncated response': LOGIN_FORM.replace('</form>', ''),
            'two sign-in forms': LOGIN_FORM * 2,
            'inert template': '<template>' + LOGIN_FORM + '</template>',
            'submit overrides action': LOGIN_FORM.replace('<button', '<button formaction="/register"'),
            'comment only': '<!--' + LOGIN_FORM + '-->',
            'token in a different form': LOGIN_FORM.replace('<input type="hidden"', '</form><form action="/other"><input type="hidden"'),
            'unrendered form': LOGIN_FORM.replace('ab' * 32, 'static-placeholder'),
            'form on another route': LOGIN_FORM.replace('action="/login"', 'action="/register"'),
        }
        for release in ("24.04", "26.04"):
            for case, body in invalid_bodies.items():
                with self.subTest(release=release, response=case):
                    run = self.run_installer(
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
                    run = self.run_installer(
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

    def test_advanced_install_checks_boot_health_before_recording_acceptance(self):
        def activate(**variables):
            return self.run_boot_health("24.04", entry="bootstrap.sh", **variables)

        healthy = activate()
        self.assertEqual(healthy.returncode, 0, healthy.stderr)
        self.assertEqual(healthy.stdout.splitlines()[-2:], ["APP: reached", "COMPLETE: accepted"])
        for unit in BOOT_UNITS:
            self.assertIn(f"SERVICE: is-active --quiet {unit}\n", healthy.stderr)
            self.assertIn(f"SERVICE: is-enabled {unit}\n", healthy.stderr)

        for failure in (
            {"QUICKSTART_TEST_INACTIVE_UNIT": "unified-hosting-worker.service"},
            {"QUICKSTART_TEST_DISABLED_UNIT": "apache2.service",
             "QUICKSTART_TEST_UNIT_STATE": "enabled-runtime", "QUICKSTART_TEST_BOOT_EXIT": "0"},
            {"QUICKSTART_TEST_TIMER_STATE": "elapsed"},
            {"QUICKSTART_TEST_TIMER_EXIT": "1"},
        ):
            with self.subTest(failure=failure):
                run = activate(**failure)
                self.assertEqual(run.returncode, 1, run.stderr)
                self.assertIn("failed at stage acceptance", run.stderr)
                self.assertTrue(run.stdout.endswith("STATE: failed\n"))
                self.assertNotIn("APP: reached", run.stdout)
                self.assertNotIn("COMPLETE: accepted", run.stdout)

    def test_required_unit_stops_during_successful_application_probe(self):
        for release, entry in (("24.04", "bootstrap.sh"), ("24.04", "quickstart.sh"), ("26.04", "quickstart.sh")):
            units = BOOT_UNITS + (("php8.5-fpm.service",) if release == "26.04" else ())
            healthy = self.run_boot_health(release, entry=entry, QUICKSTART_TEST_STOP_DURING_PROBE="unrelated.service")
            self.assertEqual(healthy.returncode, 0, healthy.stderr)
            self.assertEqual(healthy.stdout.splitlines()[-2:], ["APP: reached", "COMPLETE: accepted"])
            for unit in units:
                with self.subTest(release=release, entry=entry, stopped=unit):
                    run = self.run_boot_health(release, entry=entry, QUICKSTART_TEST_STOP_DURING_PROBE=unit)
                    self.assertEqual(run.returncode, 1, run.stderr)
                    self.assertIn("APP: reached", run.stdout)
                    self.assertIn(f"required systemd unit is not active: {unit}", run.stderr)
                    self.assertIn("failed at stage acceptance", run.stderr)
                    self.assertTrue(run.stdout.endswith("STATE: failed\n"))
                    self.assertNotIn("COMPLETE: accepted", run.stdout)

    def test_missing_acceptance_check_stops_before_switching_the_release(self):
        run = self.run_installer("24.04", r'''
source "$1"
stage() { printf 'STAGE: %s\n' "$1"; }
activate_release() { exit 70; }
enable_runtime_services() { exit 71; }
complete_installation() { exit 72; }
finish_release_activation
''', entry="bootstrap.sh")
        self.assertEqual(run.returncode, 1)
        self.assertIn("missing runtime acceptance check", run.stderr)
        self.assertEqual(run.stdout, "")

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
                ] + [
                    "SERVICE: show unified-hosting-scheduler.timer --property=SubState --value",
                    "SERVICE: show unified-hosting-scheduler.timer --property=Id --property=Unit "
                    "--property=LoadState --property=ActiveState --property=NeedDaemonReload",
                    "SERVICE: show unified-hosting-scheduler.service --property=LoadState --property=ActiveState "
                    "--property=Type --property=NeedDaemonReload --property=Result --property=Id",
                ])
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

    def test_waiting_timer_cannot_hide_failed_or_unverified_scheduler(self):
        for release, entry in (("24.04", "bootstrap.sh"), ("24.04", "quickstart.sh"), ("26.04", "quickstart.sh")):
            for failure in (
                {"QUICKSTART_TEST_TIMER_CONFIG": TIMER.replace("scheduler.service", "other.service")},
                {"QUICKSTART_TEST_TIMER_CONFIG": TIMER.replace("scheduler.timer", "other.timer")},
                {"QUICKSTART_TEST_TIMER_CONFIG": TIMER.replace("loaded", "not-found")},
                {"QUICKSTART_TEST_TIMER_CONFIG": TIMER.replace("=active", "=inactive")},
                {"QUICKSTART_TEST_TIMER_CONFIG": TIMER.replace("Reload=no", "Reload=yes")},
                {"QUICKSTART_TEST_TIMER_CONFIG": TIMER.replace("NeedDaemonReload=no\n", "")},
                {"QUICKSTART_TEST_TIMER_CONFIG": TIMER + "\nNeedDaemonReload=yes"},
                {"QUICKSTART_TEST_SERVICE": SCHEDULER.replace("scheduler.service", "other.service")},
                {"QUICKSTART_TEST_TARGET_EXIT": "1"},
                {"QUICKSTART_TEST_SERVICE_EXIT": "1"},
                {"QUICKSTART_TEST_SERVICE": SCHEDULER.replace("inactive", "failed")},
                {"QUICKSTART_TEST_SERVICE": SCHEDULER.replace("success", "exit-code")},
                {"QUICKSTART_TEST_SERVICE": SCHEDULER.replace("loaded", "not-found")},
                {"QUICKSTART_TEST_SERVICE": SCHEDULER.replace("oneshot", "simple")},
                {"QUICKSTART_TEST_SERVICE": SCHEDULER.replace("Reload=no", "Reload=yes")},
                {"QUICKSTART_TEST_SERVICE": SCHEDULER.replace("Result=success\n", "")},
                {"QUICKSTART_TEST_SERVICE": SCHEDULER + "\nResult=timeout"},
            ):
                with self.subTest(release=release, entry=entry, failure=failure):
                    run = self.run_boot_health(release, entry=entry, **failure)
                    self.assertEqual(run.returncode, 1, run.stderr)
                    self.assertIn("failed at stage acceptance", run.stderr)
                    self.assertNotIn("APP: reached", run.stdout)
                    self.assertNotIn("COMPLETE: accepted", run.stdout)
                    self.assertIn("STATE: failed", run.stdout)

            running = self.run_boot_health(release, entry=entry, QUICKSTART_TEST_ONLY_UNITS="1",
                                           QUICKSTART_TEST_TIMER_STATE="running",
                                           QUICKSTART_TEST_SERVICE=SCHEDULER.replace("inactive", "activating"))
            self.assertEqual(running.returncode, 0, running.stderr)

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


if __name__ == "__main__":
    unittest.main(verbosity=2)
