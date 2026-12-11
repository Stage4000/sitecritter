import subprocess
import sys
import unittest
from unittest.mock import patch

sys.dont_write_bytecode = True
import FpmRuntimePreflight as preflight


class FpmRuntimePreflightTest(unittest.TestCase):
    files = {
        "fpm": (preflight.FPM_BINARY, 0o755),
        "mysqlnd": ("/fixture/mysqlnd.so", 0o644),
        "pdo": ("/fixture/pdo.so", 0o644),
        "pdo_mysql": ("/fixture/pdo_mysql.so", 0o644),
    }

    def read(self, path, mode, limit):
        self.assertIn((path, mode), self.files.values())
        self.assertEqual(preflight.MAX_ARTIFACT_BYTES, limit)
        return path.encode()

    def test_fixed_nonserving_arguments_and_module_aliases(self):
        output = b"[PHP Modules]\nMySQLnd\nPDO\nPDO_MYSQL\nZend OPcache\n\n[Zend Modules]\nZend OPcache\n"
        result = subprocess.CompletedProcess([], 0, output, b"")
        with patch.object(preflight.subprocess, "run", return_value=result) as run:
            self.assertEqual(
                {b"mysqlnd", b"pdo", b"pdo_mysql", b"zend opcache"},
                preflight.module_inventory(("/fixture/mysqlnd.so", "/fixture/pdo.so")),
            )
        run.assert_called_once_with(
            [preflight.FPM_BINARY, "-n", "-d", "extension=/fixture/mysqlnd.so", "-d", "extension=/fixture/pdo.so", "-m"],
            env={"PATH": "/usr/sbin:/usr/bin", "LANG": "C", "LC_ALL": "C"},
            stdin=subprocess.DEVNULL,
            capture_output=True,
            timeout=5,
        )

    def test_startup_warnings_in_either_output_stream_are_refused(self):
        clean = b"[PHP Modules]\nPDO\n\n[Zend Modules]\n"
        warning = b"Warning: PHP Startup: Unable to load dynamic library in Unknown on line 0\n"
        for stdout, stderr in (
            (warning + clean, b""),
            (clean + warning, b""),
            (clean.replace(b"PDO\n", b"PDO\n" + warning), b""),
            (clean, warning),
        ):
            with self.subTest(stdout=stdout, stderr=stderr):
                noisy = subprocess.CompletedProcess([], 0, stdout, stderr)
                with patch.object(preflight.subprocess, "run", return_value=noisy):
                    with self.assertRaises(preflight.ModuleStartupDiagnostic):
                        preflight.module_inventory()

    def test_bare_missing_driver_and_ordered_explicit_load_are_distinct(self):
        calls = []

        def probe(paths):
            calls.append(paths)
            return {b"mysqlnd", b"pdo", b"pdo_mysql"} if paths else set()

        report = preflight.inventory(self.files, self.read, probe)
        self.assertEqual([(), ("/fixture/mysqlnd.so", "/fixture/pdo.so", "/fixture/pdo_mysql.so")], calls)
        self.assertEqual(
            {"status": "observed", "mysqlnd": False, "pdo": False, "pdo_mysql": False},
            report["bare_profile"],
        )
        self.assertEqual(
            {"status": "observed", "mysqlnd": True, "pdo": True, "pdo_mysql": True},
            report["explicit_module_probe"],
        )
        for unmet in ("tenant_sql_socket", "tenant_sql_grants", "managed_http"):
            self.assertEqual("unverified", report[unmet])
        self.assertEqual(64, len(report["artifacts"]["fpm"]["sha256"]))
        self.assertEqual(64, len(report["artifacts"]["mysqlnd"]["sha256"]))

    def test_existing_modules_are_not_reloaded_and_startup_diagnostics_are_classified(self):
        calls = []

        def probe(paths):
            calls.append(paths)
            if paths:
                raise preflight.ModuleStartupDiagnostic()
            return {b"pdo", b"mysqlnd"}

        report = preflight.inventory(self.files, self.read, probe)
        self.assertEqual([(), ("/fixture/pdo_mysql.so",)], calls)
        self.assertEqual(
            {"status": "unverified", "reason": "fpm_startup_diagnostic"},
            report["explicit_module_probe"],
        )

    def test_untrusted_artifacts_are_not_executed(self):
        calls = []

        def read(path, mode, limit):
            if path == "/fixture/pdo.so":
                raise FileNotFoundError("must not publish OS diagnostics")
            if path == "/fixture/pdo_mysql.so":
                raise PermissionError("must not publish OS diagnostics")
            return self.read(path, mode, limit)

        def probe(paths):
            calls.append(paths)
            return set()

        report = preflight.inventory(self.files, read, probe)
        self.assertEqual([()], calls)
        self.assertEqual("missing", report["artifacts"]["pdo"]["status"])
        self.assertEqual("untrusted_or_unreadable", report["artifacts"]["pdo_mysql"]["status"])
        self.assertEqual("required_module_file_unavailable", report["explicit_module_probe"]["reason"])

        def read_without_fpm(path, mode, limit):
            raise FileNotFoundError

        report = preflight.inventory(self.files, read_without_fpm, probe)
        self.assertEqual([()], calls)
        self.assertEqual("fpm_binary_unavailable", report["bare_profile"]["reason"])

    def test_artifact_changes_discard_positive_observations(self):
        changed = False

        def read(path, mode, limit):
            return self.read(path, mode, limit) + (b"changed" if changed else b"")

        def probe(paths):
            nonlocal changed
            changed = True
            return {b"pdo", b"pdo_mysql"}

        report = preflight.inventory(self.files, read, probe)
        self.assertEqual({}, report["artifacts"])
        self.assertEqual(
            {"status": "unverified", "reason": "artifact_changed_during_diagnostic"},
            report["bare_profile"],
        )
        self.assertEqual(report["bare_profile"], report["explicit_module_probe"])

    def test_resolute_uses_only_fixed_php85_binary_and_matching_modules(self):
        calls, observed = [], []

        def read(path, mode, limit):
            observed.append((path,mode,limit))
            if path == preflight.OS_RELEASE:
                return b'ID=ubuntu\nVERSION_ID="26.04"\n'
            return path.encode()

        def probe(paths, *, binary):
            calls.append((binary,paths))
            return {b"mysqlnd",b"pdo",b"pdo_mysql"} if paths else set()

        report = preflight.collect_inventory(read,probe)
        self.assertEqual('ubuntu-26.04-php8.5',report['runtime_profile'])
        self.assertEqual('observed',report['explicit_module_probe']['status'])
        paths=tuple(f'/usr/lib/php/20250925/{name}.so' for name in preflight.MODULES)
        self.assertEqual([(preflight.RESOLUTE_FPM_BINARY,()),(preflight.RESOLUTE_FPM_BINARY,paths)],calls)
        self.assertNotIn((preflight.FPM_BINARY,0o755,preflight.MAX_ARTIFACT_BYTES),observed)
        self.assertEqual('unverified',report['managed_http'])

    def test_noble_selects_noble_and_unknown_release_executes_nothing(self):
        report = preflight.collect_inventory(lambda path,*_,**__: b'ID=ubuntu\nVERSION_ID=24.04\n',
                                             lambda _,binary: self.assertEqual(preflight.FPM_BINARY,binary)
                                             or {b"mysqlnd",b"pdo",b"pdo_mysql"})
        self.assertEqual('ubuntu-24.04-php8.3',report['runtime_profile'])
        for release in (b'ID=debian\nVERSION_ID=26.04\n',b'ID=ubuntu\nVERSION_ID=24.04\nVERSION_ID=26.04\n',
                        b'ID=ubuntu\nVERSION_ID=30.04\n', b'ID=ubuntu\nVERSION_ID=$(fake)\n'):
            observed=[]
            def read(path,mode,limit):
                observed.append(path)
                return release
            bad=preflight.collect_inventory(read,lambda *_,**__: self.fail('wrong runtime was probed'))
            self.assertEqual([preflight.OS_RELEASE],observed)
            self.assertIsNone(bad['runtime_profile'])
            self.assertEqual('unsupported_or_untrusted_ubuntu_release',bad['bare_profile']['reason'])

    def test_release_drift_revokes_both_diagnostic_observations(self):
        releases=iter([b'ID=ubuntu\nVERSION_ID=26.04\n',b'ID=ubuntu\nVERSION_ID=24.04\n'])
        report=preflight.collect_inventory(
            lambda path,*_,**__: next(releases) if path==preflight.OS_RELEASE else path.encode(),
            lambda *_,**__: {b"mysqlnd",b"pdo",b"pdo_mysql"})
        self.assertIsNone(report['runtime_profile'])
        self.assertEqual({},report['artifacts'])
        self.assertEqual('release_changed_during_diagnostic',report['bare_profile']['reason'])


if __name__ == "__main__":
    unittest.main(verbosity=2)
