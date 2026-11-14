#!/usr/bin/env python3
"""Exercise both quickstarts with mocked package and service launchers."""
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


class Packages(unittest.TestCase):
    def run_install(self, release, apt_failure=""):
        return subprocess.run(
            [SHELL, "-c", MOCK_INSTALL, "quickstart-test", f"install/ubuntu-{release}/quickstart.sh"],
            cwd=ROOT,
            env={**os.environ, "QUICKSTART_TEST_APT_FAILURE": apt_failure},
            text=True,
            capture_output=True,
            timeout=20,
        )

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


if __name__ == "__main__":
    unittest.main(verbosity=2)
