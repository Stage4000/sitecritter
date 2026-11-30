#!/usr/bin/env python3
"""Exercise both quickstarts with mocked package, service, and HTTP commands."""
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
LOGIN_FORM = (
    '<form method="post" action="/login">\n'
    '<input type="hidden" name="_csrf" value="' + 'ab' * 32 + '">\n'
    '</form>'
)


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
                if release == "26.04":
                    self.assertIn("php8.5-cli", packages)
                    self.assertIn("php8.5-fpm", packages)
                    self.assertNotIn("libapache2-mod-php", packages)
                    self.assertIn("MODULE: rewrite headers proxy_fcgi setenvif", run.stdout)
                    self.assertIn("FPM: --test", run.stdout)
                    self.assertIn("SERVICE: enable --now php8.5-fpm", run.stdout)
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


if __name__ == "__main__":
    unittest.main(verbosity=2)
