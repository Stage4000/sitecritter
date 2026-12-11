"""Fail-closed collector checks. No application/runtime fixture is started here."""
import importlib.util
import contextlib
import json
import os
from pathlib import Path
import tempfile
import unittest
from unittest import mock

spec = importlib.util.spec_from_file_location("pilot_evidence", Path(__file__).with_name("NativePilotEvidence.py"))
pilot = importlib.util.module_from_spec(spec)
spec.loader.exec_module(pilot)


class NativePilotEvidenceTest(unittest.TestCase):
    def test_all_component_passes_still_block_protected_native_acceptance(self):
        result = pilot.decision([{"status": "pass", "pass": 134}], True)
        self.assertTrue(result["safe_fixture_checks_passed"])
        self.assertFalse(result["pilot_accepted"])
        self.assertEqual(3, result["exit_code"])
        self.assertIn("application_suspend_reactivate_delivery", result["protected_gates"])
        self.assertIn("custom_site_native_recovery_integration", result["protected_gates"])

    def test_missing_components_or_empty_run_are_never_success(self):
        for suites in ([], [{"status": "unavailable"}], [{"status": "unverified"}]):
            result = pilot.decision(suites, True)
            self.assertFalse(result["safe_fixture_checks_passed"])
            self.assertFalse(result["pilot_accepted"])
            self.assertEqual(3, result["exit_code"])

    def test_failure_timeout_or_source_drift_cannot_be_hidden_by_passes(self):
        for suites, unchanged in (([{"status": "fail"}], True), ([{"status": "fail", "reason": "fixture_timeout"}], True),
                                  ([{"status": "pass", "pass": 134}], False)):
            result = pilot.decision(suites, unchanged)
            self.assertEqual(1, result["exit_code"])
            self.assertFalse(result["pilot_accepted"])
            self.assertFalse(result["safe_fixture_checks_passed"])

    def test_exact_python_result_requires_real_positive_count_and_exit(self):
        self.assertEqual("pass", pilot.classify("", "Ran 10 tests in 0.2s\n\nOK\n", 0, 10, "unittest")["status"])
        for text, rc in (("", 0), ("Ran 0 tests in 0s\nOK\n", 0), ("Ran 9 tests in 0s\nOK\n", 0),
                         ("Ran 10 tests in 0s\nOK\n", 1), ("Ran 10 tests in 0s\nFAILED\n", 0)):
            self.assertNotEqual("pass", pilot.classify("", text, rc, 10, "unittest")["status"])

    def test_skip_and_unverified_are_not_passes_even_with_zero_exit(self):
        for text in ("Ran 10 tests in 0s\nOK (skipped=1)\n", "[UNVERIFIED] missing binary\nRan 10 tests in 0s\nOK\n"):
            self.assertEqual("unverified", pilot.classify("", text, 0, 10, "unittest")["status"])

    def test_ambiguous_or_duplicate_python_summaries_refuse(self):
        text = "Ran 10 tests in 0s\nOK\nRan 10 tests in 0s\nOK\n"
        self.assertEqual("fail", pilot.classify("", text, 0, 10, "unittest")["status"])

    def test_php_result_is_exact_and_not_a_boolean_or_forged_empty_summary(self):
        good = {"tests": 11, "pass": 11, "fail": 0, "skipped": 0}
        self.assertEqual("pass", pilot.classify("NATIVE_PILOT_FIXTURE_RESULT=" + json.dumps(good), "", 0, 11, "php")["status"])
        for value in ({}, {**good, "fail": 1}, {**good, "skipped": False}, {**good, "extra": 1}):
            self.assertEqual("fail", pilot.classify("NATIVE_PILOT_FIXTURE_RESULT=" + json.dumps(value), "", 0, 11, "php")["status"])

    def test_existing_evidence_is_never_overwritten(self):
        with tempfile.TemporaryDirectory() as parent:
            path = Path(parent) / "previous"
            path.mkdir()
            sentinel = path / "receipt.json"
            sentinel.write_text("keep")
            with self.assertRaises(pilot.Refused):
                pilot.output_directory(path)
            self.assertEqual("keep", sentinel.read_text())

    def test_symlink_or_writable_parent_refuses(self):
        with tempfile.TemporaryDirectory() as parent:
            path = Path(parent)
            real = path / "real"
            real.mkdir()
            alias = path / "alias"
            alias.symlink_to(real, target_is_directory=True)
            with self.assertRaises(pilot.Refused):
                pilot.output_directory(alias / "new")
            real.chmod(0o777)
            with self.assertRaises(pilot.Refused):
                pilot.output_directory(real / "new")
            self.assertFalse((real / "new").exists())

    def test_new_report_directory_is_private(self):
        with tempfile.TemporaryDirectory() as parent:
            path = pilot.output_directory(Path(parent) / "new")
            self.assertEqual(0o700, path.stat().st_mode & 0o777)

    def test_root_is_refused_before_any_source_or_fixture_execution(self):
        with mock.patch.object(pilot.os, "geteuid", return_value=0), mock.patch.object(pilot, "reviewed_source") as source, \
                mock.patch.object(pilot.subprocess, "Popen") as process:
            with self.assertRaises(pilot.Refused):
                pilot.collect("/unused")
            source.assert_not_called()
            process.assert_not_called()

    def test_dirty_source_is_refused_before_fixture_launch(self):
        with mock.patch.object(pilot, "git", return_value=b" M native/request_admission.py\n"), \
                mock.patch.object(pilot.subprocess, "Popen") as process:
            with self.assertRaisesRegex(pilot.Refused, "clean local commit"):
                pilot.reviewed_source()
            process.assert_not_called()

    def test_changed_reviewed_blob_is_refused_even_in_clean_commit(self):
        with tempfile.TemporaryDirectory() as parent:
            root = Path(parent)
            (root / "fixture.py").write_bytes(b"changed")
            oid = pilot.hashlib.sha1(b"blob 8\0reviewed").hexdigest()
            def git(*args):
                if "--ignored" in args:
                    return b""
                return b"" if args[0] == "status" else ("100644 blob " + oid + "\tfixture.py\0").encode()
            with mock.patch.object(pilot, "ROOT", root), mock.patch.object(pilot, "git", side_effect=git), \
                    mock.patch.object(pilot.subprocess, "Popen") as process:
                with self.assertRaisesRegex(pilot.Refused, "Reviewed baseline changed"):
                    pilot.reviewed_source()
                process.assert_not_called()

    def test_symlinked_reviewed_input_is_refused(self):
        with tempfile.TemporaryDirectory() as parent:
            root = Path(parent)
            (root / "other").write_bytes(b"reviewed")
            (root / "fixture.py").symlink_to(root / "other")
            def git(*args):
                if "--ignored" in args:
                    return b""
                return b"" if args[0] == "status" else b"100644 blob aaaaa\tfixture.py\0"
            with mock.patch.object(pilot, "ROOT", root), mock.patch.object(pilot, "git", side_effect=git):
                with self.assertRaisesRegex(pilot.Refused, "regular repository files"):
                    pilot.reviewed_source()

    def test_extra_committed_execution_input_cannot_extend_reviewed_closure(self):
        with tempfile.TemporaryDirectory() as parent:
            root = Path(parent)
            (root / "fixture.py").write_bytes(b"reviewed")
            oid = pilot.hashlib.sha1(b"blob 8\0reviewed").hexdigest()
            def git(*args):
                if "--ignored" in args:
                    return b""
                if args[0] == "status":
                    return b""
                if args[0] == "ls-tree":
                    return ("100644 blob " + oid + "\tfixture.py\0").encode()
                return ("fixture.py\0" + "\0".join(pilot.OWN_FILES) + "\0unreviewed.py\0").encode()
            with mock.patch.object(pilot, "ROOT", root), mock.patch.object(pilot, "git", side_effect=git):
                with self.assertRaisesRegex(pilot.Refused, "reviewed source inventory"):
                    pilot.reviewed_source()

    def test_committed_collector_handoff_preserves_reviewed_fixture_bytes(self):
        with tempfile.TemporaryDirectory() as parent:
            root = Path(parent)
            fixture = root / "fixture.py"
            fixture.write_bytes(b"reviewed")
            for relative in pilot.OWN_FILES:
                path = root / relative
                path.parent.mkdir(parents=True, exist_ok=True)
                path.write_bytes(b"updated handoff")
            baseline = {"fixture.py": b"reviewed"}
            baseline.update({relative: b"original handoff" for relative in pilot.OWN_FILES})
            def row(relative, data):
                oid = pilot.hashlib.sha1(b"blob " + str(len(data)).encode() + b"\0" + data).hexdigest()
                return ("100644 blob " + oid + "\t" + relative + "\0").encode()
            def git(*args):
                if args[0] == "status" or "--ignored" in args:
                    return b""
                if args[0] == "ls-tree":
                    return b"".join(row(name, data) for name, data in baseline.items())
                if args[0] == "ls-files":
                    return ("\0".join(baseline) + "\0").encode()
                if args[0] == "rev-parse":
                    return b"reviewed-revision\n"
                raise AssertionError(args)
            with mock.patch.object(pilot, "ROOT", root), mock.patch.object(pilot, "git", side_effect=git):
                source = pilot.reviewed_source()
            self.assertEqual(pilot.sha(b"reviewed"), source["files"]["fixture.py"])
            for relative in pilot.OWN_FILES:
                self.assertEqual(pilot.sha(b"updated handoff"), source["files"][relative])

    def test_registry_contains_only_reviewed_existing_fixture_paths(self):
        paths = [row[1] for row in pilot.PYTHON_SUITES]
        self.assertEqual(6, len(paths))
        self.assertNotIn("TenantPhpDatabaseAcceptance.py", paths)
        self.assertNotIn("TenantSqlSocketAcceptance.py", paths)
        self.assertNotIn("NativeMariaDbRecovery.sh", paths)
        self.assertNotIn("MariaDbRecoveryTest.py", paths)
        self.assertEqual(134, sum(x[2] for x in pilot.PYTHON_SUITES) + 12 + 17)

    def test_php_commands_only_invoke_existing_approved_closure_arrays(self):
        command = pilot.php_command("/usr/bin/php")
        self.assertIn("tests/Unit/ApacheAdmissionConfigTest.php", command[-1])
        self.assertNotIn("bootstrap/app.php", command[-1])
        self.assertNotIn("migrate.php", command[-1])
        self.assertNotIn("systemctl", command[-1])

    def test_isolated_python_entrypoint_adds_only_the_reviewed_sibling_directory(self):
        command = pilot.python_command("FastCgiAdmissionTest.py")
        self.assertEqual(["-I", "-S", "-B", "-c"], command[1:5])
        self.assertIn('"tests"/"Integration"', command[5])
        self.assertIn('sys.argv=[str(script),"-v"]', command[5])
        self.assertEqual("FastCgiAdmissionTest.py", command[-1])
        self.assertNotIn("PYTHONPATH", command[5])

    def test_source_is_rechecked_and_refusals_are_not_stale_success(self):
        with mock.patch.object(pilot, "reviewed_source", return_value={"revision": "new"}):
            self.assertFalse(pilot.unchanged_source({"revision": "old"}))
        with mock.patch.object(pilot, "reviewed_source", side_effect=pilot.Refused("changed")):
            self.assertFalse(pilot.unchanged_source({"revision": "old"}))

    def test_ignored_extra_import_is_refused_before_execution(self):
        def git(*args):
            if args == ("status", "--porcelain", "--untracked-files=all"):
                return b""
            self.assertEqual(("ls-files", "--others", "--ignored", "--exclude-standard", "-z"), args)
            return b"native/uuid.py\0"
        with mock.patch.object(pilot, "git", side_effect=git), mock.patch.object(pilot.subprocess, "Popen") as child:
            with self.assertRaisesRegex(pilot.Refused, "Ignored extra files"):
                pilot.reviewed_source()
            child.assert_not_called()

    def fake_capture(self, out=b"", err=b"", running=False):
        """Owned pipes, no executable/application process or listener."""
        child = mock.Mock(pid=987654321, returncode=None if running else 0)
        child.poll.side_effect = lambda: child.returncode
        for name, data in (("stdout", out), ("stderr", err)):
            read, write = os.pipe()
            if data:
                os.write(write, data)
            if running:
                self.addCleanup(os.close, write)
            else:
                os.close(write)
            stream = os.fdopen(read, "rb", buffering=0)
            self.addCleanup(stream.close)
            setattr(child, name, stream)
        return child

    def captured(self, child, **patches):
        parent = tempfile.TemporaryDirectory()
        self.addCleanup(parent.cleanup)
        out = Path(parent.name)
        (out / "logs").mkdir()
        with mock.patch.object(pilot.subprocess, "Popen", return_value=child) as spawned, \
                mock.patch.object(pilot, "owned_group_exists", return_value=False), \
                mock.patch.object(pilot, "stop_owned_group", return_value=True), \
                (mock.patch.multiple(pilot, **patches) if patches else contextlib.nullcontext()):
            result = pilot.run_suite(out, {"PATH": os.defpath}, "selftest", ["fixed-selftest"], 1, "owned pipes only")
        self.assertTrue(spawned.call_args.kwargs["start_new_session"])
        self.assertEqual(pilot.subprocess.DEVNULL, spawned.call_args.kwargs["stdin"])
        return out, result

    def test_live_log_capture_caps_prefix_and_never_accepts_truncated_success(self):
        child = self.fake_capture(b"x" * 128, b"Ran 1 test in 0s\nOK\n")
        out, result = self.captured(child, LOG_LIMIT=32)
        self.assertEqual("fixture_output_exceeds_bound", result["reason"])
        self.assertEqual(b"x" * 32, (out / "logs/selftest.stdout.log").read_bytes())
        self.assertLessEqual(max(result["retained_log_bytes"]), 32)
        self.assertTrue(result["owned_process_group_removed"])
        self.assertEqual(pilot.sha(b"x" * 32), result["logs"]["logs/selftest.stdout.log"])

    def test_stderr_capture_is_bounded_independently(self):
        child = self.fake_capture(b"okay", b"e" * 128)
        out, result = self.captured(child, LOG_LIMIT=32)
        self.assertEqual("fixture_output_exceeds_bound", result["reason"])
        self.assertEqual(b"e" * 32, (out / "logs/selftest.stderr.log").read_bytes())
        self.assertLessEqual(max(result["retained_log_bytes"]), 32)

    def test_owned_pipe_capture_preserves_exact_success(self):
        child = self.fake_capture(b"fixture stdout\n", b"Ran 1 test in 0s\n\nOK\n")
        _, result = self.captured(child)
        self.assertEqual("pass", result["status"])
        self.assertEqual(1, result["pass"])

    def test_timeout_is_bounded_and_never_passes(self):
        child = self.fake_capture(running=True)
        _, result = self.captured(child, TIMEOUT=0.01)
        self.assertEqual("fixture_timeout", result["reason"])
        self.assertEqual("fail", result["status"])

    def test_descendant_after_leader_exit_is_cleaned_and_not_success(self):
        child = self.fake_capture(b"Ran 1 test in 0s\nOK\n")
        with tempfile.TemporaryDirectory() as parent:
            out = Path(parent)
            (out / "logs").mkdir()
            with mock.patch.object(pilot.subprocess, "Popen", return_value=child), \
                    mock.patch.object(pilot, "owned_group_exists", return_value=True), \
                    mock.patch.object(pilot, "stop_owned_group", return_value=True) as cleanup:
                result = pilot.run_suite(out, {}, "selftest", ["fixed-selftest"], 1, "owned pipes only")
            self.assertEqual("fixture_descendants_after_exit", result["reason"])
            cleanup.assert_called_once_with(child)

    def test_unknown_cleanup_overrides_even_valid_count(self):
        child = self.fake_capture(b"Ran 1 test in 0s\nOK\n")
        with tempfile.TemporaryDirectory() as parent:
            out = Path(parent)
            (out / "logs").mkdir()
            with mock.patch.object(pilot.subprocess, "Popen", return_value=child), \
                    mock.patch.object(pilot, "owned_group_exists", return_value=False), \
                    mock.patch.object(pilot, "stop_owned_group", return_value=False):
                result = pilot.run_suite(out, {}, "selftest", ["fixed-selftest"], 1, "owned pipes only")
            self.assertEqual("fixture_cleanup_unconfirmed", result["reason"])
            self.assertFalse(result["owned_process_group_removed"])

    def test_interruption_cleans_owned_group_and_closes_capture_pipes(self):
        for interruption in (KeyboardInterrupt(), pilot.CollectionInterrupted(pilot.signal.SIGTERM)):
            with self.subTest(interruption=type(interruption).__name__), tempfile.TemporaryDirectory() as parent:
                out = Path(parent)
                (out / "logs").mkdir()
                child = self.fake_capture(running=True)
                selected = mock.MagicMock()
                selected.__enter__.return_value = selected
                selected.get_map.return_value = {1: True}
                selected.select.side_effect = interruption
                with mock.patch.object(pilot.subprocess, "Popen", return_value=child), \
                        mock.patch.object(pilot.selectors, "DefaultSelector", return_value=selected), \
                        mock.patch.object(pilot, "stop_owned_group", return_value=True) as cleanup:
                    with self.assertRaises(type(interruption)):
                        pilot.run_suite(out, {}, "selftest", ["fixed-selftest"], 1, "owned pipes only")
                cleanup.assert_called_once_with(child)
                self.assertTrue(child.stdout.closed)
                self.assertTrue(child.stderr.closed)

    def test_cli_signal_interruption_is_nonzero_and_restores_handlers(self):
        for sig in (pilot.signal.SIGINT, pilot.signal.SIGTERM):
            with self.subTest(sig=sig), mock.patch.object(pilot, "collect", side_effect=pilot.CollectionInterrupted(sig)), \
                    mock.patch.object(pilot.signal, "getsignal", return_value="previous"), \
                    mock.patch.object(pilot.signal, "signal") as handlers, mock.patch.object(pilot.sys, "stderr"):
                self.assertEqual(128 + sig, pilot.main(["--output", "/unused-selftest"]))
            self.assertIn(mock.call(sig, pilot.interrupt_collection), handlers.call_args_list)
            self.assertEqual([mock.call(pilot.signal.SIGINT, "previous"), mock.call(pilot.signal.SIGTERM, "previous")],
                             handlers.call_args_list[-2:])

    def test_uncertain_cleanup_stops_later_suites_and_runtime_probe(self):
        with tempfile.TemporaryDirectory() as parent:
            out = Path(parent)
            with mock.patch.object(pilot, "reviewed_source", return_value={"revision": "selftest"}), \
                    mock.patch.object(pilot, "unchanged_source", return_value=True), \
                    mock.patch.object(pilot, "output_directory", return_value=out), \
                    mock.patch.object(pilot.shutil, "which", return_value="/usr/bin/php"), \
                    mock.patch.object(pilot, "run_suite", return_value={"status": "fail", "reason": "fixture_cleanup_unconfirmed",
                        "owned_process_group_removed": False}) as suite, \
                    mock.patch.object(pilot.subprocess, "run") as probe:
                _, result = pilot.collect("/unused-selftest")
            suite.assert_called_once()
            probe.assert_not_called()
            self.assertEqual(1, result["exit_code"])
            self.assertFalse(result["pilot_accepted"])

    def test_group_cleanup_escalates_after_leader_already_exited(self):
        child = mock.Mock(pid=987654321)
        child.poll.return_value = 0
        alive = True
        def killpg(group, sig):
            nonlocal alive
            self.assertEqual(child.pid, group)
            if not alive:
                raise ProcessLookupError()
            if sig == pilot.signal.SIGKILL:
                alive = False
        ticks = iter(x / 10 for x in range(100))
        with mock.patch.object(pilot.os, "killpg", side_effect=killpg) as signals, \
                mock.patch.object(pilot.time, "monotonic", side_effect=lambda: next(ticks)), \
                mock.patch.object(pilot.time, "sleep"), mock.patch.object(pilot, "CLEANUP_GRACE", 0.2):
            self.assertTrue(pilot.stop_owned_group(child))
        effects = [c.args for c in signals.call_args_list if c.args[1] != 0]
        self.assertEqual([(child.pid, pilot.signal.SIGTERM), (child.pid, pilot.signal.SIGKILL)], effects)

    def test_ambiguous_or_own_group_cleanup_refuses_without_signalling(self):
        for pid in (0, 1, os.getpgrp()):
            with self.subTest(pid=pid), mock.patch.object(pilot.os, "killpg") as signals:
                self.assertFalse(pilot.stop_owned_group(mock.Mock(pid=pid)))
                signals.assert_not_called()
        with mock.patch.object(pilot.os, "killpg", side_effect=PermissionError()) as signals:
            self.assertFalse(pilot.stop_owned_group(mock.Mock(pid=987654321)))
            self.assertEqual([mock.call(987654321, 0)], signals.call_args_list)

    def test_group_still_present_after_kill_is_not_confirmed_cleanup(self):
        child = mock.Mock(pid=987654321)
        child.poll.return_value = 0
        ticks = iter(x / 10 for x in range(100))
        with mock.patch.object(pilot.os, "killpg"), \
                mock.patch.object(pilot.time, "monotonic", side_effect=lambda: next(ticks)), \
                mock.patch.object(pilot.time, "sleep"), mock.patch.object(pilot, "CLEANUP_GRACE", 0.2):
            self.assertFalse(pilot.stop_owned_group(child))

    def test_log_hash_streams_without_whole_file_read(self):
        with tempfile.TemporaryDirectory() as parent:
            path = Path(parent) / "bounded.log"
            content = b"a" * 100000
            path.write_bytes(content)
            with mock.patch.object(Path, "read_bytes", side_effect=AssertionError("whole read forbidden")):
                self.assertEqual(pilot.sha(content), pilot.file_sha(path))


if __name__ == "__main__":
    unittest.main()
