from concurrent.futures import ThreadPoolExecutor
from dataclasses import asdict, replace
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile
from threading import Barrier
import unittest

sys.dont_write_bytecode = True
NATIVE = Path(__file__).resolve().parents[2] / "native"
sys.path.insert(0, str(NATIVE))

from raw_restore_target import RestoreBinding, RestoreTargetDenied, SiteIdentity, reserve_target

SOURCE = SiteIdentity(10, 20, 5020, "/sites/source", "scdb20")
TARGET = SiteIdentity(10, 21, 5021, "/sites/recovery", "scdb21")
AUTHORITY = RestoreBinding(SOURCE, TARGET, "a" * 64, 31, "b" * 64, "c" * 64)


class RestoreTargetTest(unittest.TestCase):
    def setUp(self):
        scratch = tempfile.TemporaryDirectory()
        self.addCleanup(scratch.cleanup)
        self.path = Path(scratch.name)
        self.fd = os.open(scratch.name, os.O_RDONLY | os.O_DIRECTORY)
        self.addCleanup(os.close, self.fd)

    def reserve(self, authority=AUTHORITY, request=None, readback=lambda *_: True):
        reserve_target(self.fd, authority, authority if request is None else request, readback)

    def test_protected_binding_and_exact_private_receipt(self):
        readings = []

        def readback(target, generation):
            readings.append((target, generation))
            return True

        self.reserve(readback=readback)
        self.assertEqual(readings, [(TARGET, AUTHORITY.generation)] * 2)
        receipt = self.path / "target-21" / "state.json"
        stored = json.loads(receipt.read_bytes())
        self.assertEqual(stored["binding"]["job"], AUTHORITY.job)
        self.assertEqual(stored["binding"]["archive_digest"], AUTHORITY.archive_digest)
        self.assertEqual(stored["state"], "uncertain")
        self.assertFalse(stored["automatic_retry"])
        self.assertEqual(receipt.stat().st_mode & 0o777, 0o600)
        self.assertEqual(receipt.parent.stat().st_mode & 0o777, 0o700)

    def test_foreign_or_overlapping_target_is_never_reserved(self):
        for change in (dict(customer=99), dict(uid=SOURCE.uid), dict(service=SOURCE.service),
                       dict(files=SOURCE.files), dict(files=SOURCE.files + "/child"),
                       dict(files="/sites"), dict(schema=SOURCE.schema)):
            with self.subTest(change=change), self.assertRaises(RestoreTargetDenied):
                self.reserve(authority=replace(AUTHORITY, target=replace(TARGET, **change)))
        self.assertEqual(list(self.path.iterdir()), [])

    def test_archives_payloads_and_attempts_cannot_override_authority(self):
        for change in (dict(archive_digest="d" * 64), dict(job=32), dict(generation="e" * 64),
                       dict(attempt="f" * 64), dict(target=replace(TARGET, files="/sites/another"))):
            with self.subTest(change=change), self.assertRaisesRegex(RestoreTargetDenied, "protected authority"):
                self.reserve(request=replace(AUTHORITY, **change))
        self.assertEqual(list(self.path.iterdir()), [])

    def test_first_bad_read_leaves_no_reservation(self):
        with self.assertRaisesRegex(RestoreTargetDenied, "not fresh"):
            self.reserve(readback=lambda *_: False)
        self.assertEqual(list(self.path.iterdir()), [])

    def test_changed_readback_burns_reservation_for_replacement_attempt(self):
        readings = iter([True, False])
        with self.assertRaisesRegex(RestoreTargetDenied, "changed after"):
            self.reserve(readback=lambda *_: next(readings))
        state = self.path / "target-21" / "state.json"
        original = state.read_bytes()
        with self.assertRaisesRegex(RestoreTargetDenied, "unresolved reservation"):
            self.reserve(authority=replace(AUTHORITY, attempt="d" * 64))
        self.assertEqual(state.read_bytes(), original)

    def test_partial_or_nonregular_claim_is_never_reopened(self):
        outside = self.path / "other"
        outside.mkdir()
        (self.path / "target-21").symlink_to(outside, target_is_directory=True)
        with self.assertRaisesRegex(RestoreTargetDenied, "unresolved reservation"):
            self.reserve()
        self.assertEqual(list(outside.iterdir()), [])

    def test_open_ledger_must_be_private(self):
        self.path.chmod(0o755)
        with self.assertRaisesRegex(RestoreTargetDenied, "ledger is not private"):
            self.reserve()
        self.assertEqual(list(self.path.iterdir()), [])

    def test_competing_jobs_for_one_target_have_exactly_one_winner(self):
        start = Barrier(2, timeout=5)

        def compete(job):
            authority = replace(AUTHORITY, job=job)
            start.wait()
            try:
                self.reserve(authority=authority)
                return job
            except RestoreTargetDenied as error:
                self.assertIn("unresolved reservation", str(error))
                return None

        with ThreadPoolExecutor(max_workers=2) as pool:
            winners = [job for job in pool.map(compete, (41, 42)) if job is not None]
        self.assertEqual(len(winners), 1)
        receipt = json.loads((self.path / "target-21" / "state.json").read_bytes())
        self.assertEqual(receipt["binding"]["job"], winners[0])


class RawRestoreReservationInspection(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.root = Path(tmp.name).resolve()
        self.service = 24
        self.binding = RestoreBinding(
            source=SiteIdentity(1, 23, 123, "/synthetic/original", "original"),
            target=SiteIdentity(1, 24, 124, "/synthetic/private_target", "restored"),
            archive_digest="a" * 64, job=9998, attempt="b" * 64, generation="c" * 64,
        )

    def check(self, expected, code, service=None):
        proc = subprocess.run([sys.executable, "-E", "-B", str(NATIVE / "raw_restore_reservation_inspect.py"),
                               "--ledger", str(self.root), "--service", str(service or self.service)],
                              timeout=3, capture_output=True, text=True)
        self.assertEqual(proc.returncode, code, proc.stdout + proc.stderr)
        self.assertEqual(json.loads(proc.stdout), {"status": expected, "automatic_retry": False})
        self.assertEqual(proc.stderr, "")

    def test_reads_only_exact_real_receipt_and_does_not_clear_it(self):
        fd = os.open(self.root, os.O_RDONLY | os.O_DIRECTORY)
        try:
            reserve_target(fd, self.binding, self.binding, lambda *_: True)
        finally:
            os.close(fd)
        state = self.root / "target-24/state.json"
        original = state.read_bytes()
        evidence = state.stat()
        self.check("unresolved_reservation", 1)
        self.check("not_observed", 0, service=23)
        self.assertEqual(state.read_bytes(), original)
        self.assertEqual(state.stat().st_mtime_ns, evidence.st_mtime_ns)

    def test_absent_and_interrupted_reservation_remain_distinct(self):
        self.check("not_observed", 0)
        target = self.root / "target-24"
        target.mkdir(mode=0o700)
        self.check("incomplete_reservation", 1)
        self.assertFalse((target / "state.json").exists())

    def test_wrong_target_duplicate_fields_and_malformed_binding_are_unverified(self):
        target = self.root / "target-24"
        target.mkdir(mode=0o700)
        state = target / "state.json"
        record = {"version": 1, "state": "uncertain", "automatic_retry": False,
                  "binding": asdict(self.binding)}
        bad = json.dumps(record).replace('"service": 24', '"service": 25')
        for data in (bad, json.dumps(record).replace('"version": 1', '"version": 1, "version": 1'),
                     '{"version":1,"state":"uncertain","automatic_retry":false,"binding":null}',
                     '{"version":1,"state":"uncertain","automatic_retry":false,"binding":{}}',
                     "x" * (17 * 1024)):
            with self.subTest(length=len(data)):
                state.write_text(data)
                state.chmod(0o600)
                self.check("unverified", 2)

    def test_indirect_nonregular_or_nonprivate_evidence_is_never_trusted(self):
        target = self.root / "target-24"
        neighbor = self.root / "other"
        neighbor.mkdir(mode=0o700)
        target.symlink_to(neighbor)
        self.check("unverified", 2)
        target.unlink()
        target.mkdir(mode=0o700)
        state = target / "state.json"
        os.mkfifo(state, 0o600)
        self.check("unverified", 2)
        state.unlink()
        (neighbor / "state").write_text("private evidence")
        os.link(neighbor / "state", state)
        state.chmod(0o600)
        self.check("unverified", 2)
        self.root.chmod(0o755)
        self.check("unverified", 2)


if __name__ == "__main__":
    unittest.main(verbosity=2)
