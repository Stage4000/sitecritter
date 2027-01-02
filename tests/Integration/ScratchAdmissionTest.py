import importlib.util
import json
import multiprocessing
import os
import subprocess
import sys
import tempfile
import unittest
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
from types import SimpleNamespace

MODULE = Path(__file__).resolve().parents[2] / "bin" / "test-scratch-admission.py"
spec = importlib.util.spec_from_file_location("test_scratch_admission", MODULE)
admission = importlib.util.module_from_spec(spec)
spec.loader.exec_module(admission)
HEAD = "a" * 40


class ScratchAdmissionTest(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        parent = Path(self.tmp.name).resolve()
        self.root = parent / "scratch"
        self.registry = parent / "ledger"
        self.root.mkdir(mode=0o700)
        self.registry.mkdir(mode=0o700)
        self.measure = lambda _: SimpleNamespace(f_bavail=1000, f_frsize=1, f_favail=100)
        self.ledger = self.make()
        self.ledger.initialize()

    def make(self, reserve_bytes=200, reserve_inodes=20):
        return admission.Ledger(self.registry, self.root, reserve_bytes, reserve_inodes, measure=self.measure)

    def test_two_concurrent_jobs_cannot_spend_same_space(self):
        def attempt(job):
            try:
                self.make().reserve(job, HEAD, 450, 30)
                return True
            except admission.AdmissionError:
                return False
        with ThreadPoolExecutor(max_workers=2) as pool:
            result = list(pool.map(attempt, ["first", "second"]))
        self.assertEqual(result.count(True), 1)
        state = self.make().inspect()
        self.assertEqual(state["reserved_bytes"], 450)
        self.assertEqual(len(state["jobs"]), 1)

    def test_independent_processes_share_same_lock(self):
        ctx = multiprocessing.get_context("fork")
        start = ctx.Event()
        outcomes = ctx.Queue()

        def attempt(job):
            start.wait()
            try:
                self.make().reserve(job, HEAD, 450, 30)
                outcomes.put("admitted")
            except admission.AdmissionError:
                outcomes.put("refused")

        jobs = [ctx.Process(target=attempt, args=(name,)) for name in ("first", "second")]
        try:
            for job in jobs:
                job.start()
            start.set()
            self.assertCountEqual([outcomes.get(timeout=5), outcomes.get(timeout=5)],
                                  ["admitted", "refused"])
            self.assertEqual(len(self.make().inspect()["jobs"]), 1)
        finally:
            for job in jobs:
                if job.is_alive():
                    job.terminate()
                job.join(timeout=5)
            outcomes.close()
            outcomes.join_thread()

    def test_aggregate_inodes_also_block(self):
        self.ledger.reserve("first", HEAD, 100, 50)
        with self.assertRaises(admission.AdmissionError):
            self.ledger.reserve("second", HEAD, 100, 31)
        self.assertEqual(self.ledger.inspect()["reserved_inodes"], 50)

    def test_failed_or_abandoned_fixture_keeps_reservation(self):
        self.ledger.reserve("abandoned", HEAD, 500, 30)
        fixture = self.root / "abandoned"
        fixture.mkdir()
        data = fixture / "database"
        data.write_bytes(b"private synthetic fixture")
        # A new caller (restart) still sees the ledger and cannot release active files.
        with self.assertRaises(admission.AdmissionError):
            self.make().release("abandoned", HEAD, inactive_verified=True)
        with self.assertRaises(admission.AdmissionError):
            self.make().reserve("other", HEAD, 350, 20)
        self.assertEqual(data.read_bytes(), b"private synthetic fixture")
        self.assertEqual(self.make().inspect()["reserved_bytes"], 500)
        with self.assertRaises(admission.AdmissionError):
            self.make().release("abandoned", HEAD, inactive_verified=False)

    def test_release_only_exact_verified_inactive_empty_fixture(self):
        self.ledger.reserve("job", HEAD, 500, 30)
        (self.root / "job").mkdir()
        with self.assertRaises(admission.AdmissionError):
            self.ledger.release("job", "b" * 40, inactive_verified=True)
        with self.assertRaises(admission.AdmissionError):
            self.ledger.release("job", HEAD, inactive_verified=False)
        self.assertTrue(self.ledger.release("job", HEAD, inactive_verified=True)["released"])
        self.assertTrue((self.root / "job").is_dir())
        self.assertEqual(self.ledger.inspect()["reserved_bytes"], 0)

    def test_headroom_refusal_does_not_touch_files(self):
        other = self.root / "active"
        other.mkdir()
        keep = other / "fixture"
        keep.write_text("untouched")
        with self.assertRaises(admission.AdmissionError):
            self.ledger.reserve("too-large", HEAD, 801, 1)
        self.assertEqual(keep.read_text(), "untouched")
        self.assertFalse((self.root / "too-large").exists())
        self.assertFalse(self.ledger.inspect()["jobs"])

    def test_missing_and_corrupt_ledger_fail_closed(self):
        state = self.registry / admission.STATE
        state.unlink()
        with self.assertRaises(admission.AdmissionError):
            self.ledger.reserve("one", HEAD, 100, 5)
        state.write_text("{bad")
        state.chmod(0o600)
        with self.assertRaises(admission.AdmissionError):
            self.ledger.reserve("two", HEAD, 100, 5)

    def test_no_implicit_policy_change_or_reinitialize(self):
        with self.assertRaises(admission.AdmissionError):
            self.make(100, 20).reserve("job", HEAD, 100, 5)
        with self.assertRaises(admission.AdmissionError):
            self.ledger.initialize()

    def test_no_traversal_symlink_or_nonempty_target(self):
        with self.assertRaises(admission.AdmissionError):
            self.ledger.reserve("../ledger", HEAD, 10, 1)
        (self.root / "link").symlink_to(self.registry, target_is_directory=True)
        with self.assertRaises(admission.AdmissionError):
            self.ledger.reserve("link", HEAD, 10, 1)
        existing = self.root / "existing"
        existing.mkdir()
        (existing / "data").write_text("keep")
        with self.assertRaises(admission.AdmissionError):
            self.ledger.reserve("existing", HEAD, 10, 1)

    def test_exact_head_and_budget_required(self):
        for args in [("short", 1, 1), (HEAD, 0, 1), (HEAD, 1, 0), (HEAD, True, 1)]:
            with self.subTest(args=args), self.assertRaises(admission.AdmissionError):
                self.ledger.reserve("job", *args)

    def test_cli_round_trip_does_not_allocate_or_remove_fixture_files(self):
        # The real statvfs call observes only this disposable test runner.
        # Tiny fixture budgets here are not a recommended shared-host reserve.
        registry = self.registry.parent / "cli-ledger"
        scratch = self.root.parent / "cli-scratch"
        registry.mkdir(mode=0o700)
        scratch.mkdir(mode=0o700)
        command = [sys.executable, str(MODULE), "--registry", str(registry),
                   "--scratch-root", str(scratch), "--service-bytes", "1",
                   "--service-inodes", "1"]

        def invoke(*args, success=True):
            result = subprocess.run(command + list(args), capture_output=True, text=True)
            self.assertEqual(result.returncode, 0 if success else 1, result.stderr)
            return json.loads(result.stdout) if success else result.stderr

        self.assertTrue(invoke("initialize")["initialized"])
        admission_result = invoke("reserve", "--job", "sample", "--head", HEAD,
                                  "--peak-bytes", "100", "--peak-inodes", "1")
        fixture = Path(admission_result["scratch"])
        self.assertEqual(fixture, scratch / "sample")
        self.assertFalse(fixture.exists())
        self.assertEqual(invoke("inspect")["jobs"]["sample"]["head"], HEAD)
        fixture.mkdir()
        marker = fixture / "owned"
        marker.write_text("fixture evidence")
        self.assertIn("not empty", invoke("release", "--job", "sample", "--head", HEAD,
                                        "--inactive-verified", success=False))
        self.assertEqual(marker.read_text(), "fixture evidence")
        marker.unlink()  # Only the disposable file created by this test.
        self.assertTrue(invoke("release", "--job", "sample", "--head", HEAD,
                               "--inactive-verified")["released"])
        self.assertTrue(fixture.is_dir())
        self.assertFalse(invoke("inspect")["jobs"])

    def test_cli_errors_without_measured_reserve(self):
        result = subprocess.run([sys.executable, str(MODULE), "--registry", str(self.registry),
                                 "--scratch-root", str(self.root), "--service-bytes", "0",
                                 "--service-inodes", "20", "inspect"], capture_output=True, text=True)
        self.assertEqual(result.returncode, 1)
        self.assertIn("positive measured value", result.stderr)


if __name__ == "__main__":
    unittest.main()
