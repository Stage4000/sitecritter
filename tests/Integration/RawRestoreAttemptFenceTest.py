import dataclasses
import json
import multiprocessing
import os
from pathlib import Path
import sys
import tempfile
import unittest
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / "native"))
from preparation_broker import Refused
from raw_restore_attempt_fence import Binding, reserve_once


BINDING = Binding(21, 22, 23, 3, 1, 2, "a" * 64)


def worker(folder, start, result, attempt):
    start.wait(5)
    try:
        outcome = reserve_once(folder, dataclasses.replace(BINDING, attempt_id=attempt), owner=os.getuid())
        result.put((attempt, outcome["outcome"]))
    except Refused as error:
        result.put((attempt, str(error)))


class FenceTest(unittest.TestCase):
    def setUp(self):
        folder = tempfile.TemporaryDirectory()
        self.addCleanup(folder.cleanup)
        self.directory = Path(folder.name)
        self.marker = self.directory / "destination-2.json"

    def reserve(self, value=BINDING, path=None):
        return reserve_once(path or self.directory, value, owner=os.getuid())

    def test_exact_binding_and_no_replay_for_new_request(self):
        self.assertFalse(self.reserve()["restore_authorized"])
        self.assertEqual(dict(version=1, state="reserved_no_replay", **dataclasses.asdict(BINDING)),
                         json.loads(self.marker.read_bytes()))
        for other in (BINDING, dataclasses.replace(BINDING, restore_request_id=99, job_id=99, attempt_id=99),
                      dataclasses.replace(BINDING, source_service_id=7, customer_id=8)):
            with self.assertRaisesRegex(Refused, "restore_attempt_replay_or_unresolved"):
                self.reserve(other)
        self.assertEqual(23, json.loads(self.marker.read_bytes())["attempt_id"])
        self.assertFalse(self.reserve(dataclasses.replace(BINDING, destination_service_id=4))["restore_authorized"])

    def test_reject_invalid_ids_existing_link_and_untrusted_directory(self):
        for other in (dataclasses.replace(BINDING, destination_service_id=1),
                      dataclasses.replace(BINDING, customer_id=True),
                      dataclasses.replace(BINDING, reviewed_sha256="0" * 64)):
            with self.assertRaisesRegex(Refused, "restore_attempt_binding"):
                self.reserve(other)
        self.directory.chmod(0o755)
        with self.assertRaisesRegex(Refused, "restore_attempt_journal_owner"):
            self.reserve()
        self.directory.chmod(0o700)
        outside = self.directory / "private"
        outside.write_bytes(b"private")
        self.marker.symlink_to(outside)
        with self.assertRaisesRegex(Refused, "restore_attempt_replay_or_unresolved"):
            self.reserve()
        self.assertEqual(b"private", outside.read_bytes())

    def test_file_or_directory_sync_failure_never_replays(self):
        original = os.fsync
        for fail_on, destination in ((1, 2), (2, 8)):
            count = 0

            def failed(fd):
                nonlocal count
                count += 1
                if count == fail_on:
                    raise OSError("private filesystem diagnostic")
                original(fd)

            record = dataclasses.replace(BINDING, destination_service_id=destination)
            with patch("raw_restore_attempt_fence.os.fsync", failed):
                with self.assertRaisesRegex(Refused, "^restore_attempt_journal_unavailable$"):
                    self.reserve(record)
            with self.assertRaisesRegex(Refused, "restore_attempt_replay_or_unresolved"):
                self.reserve(record)

    def test_preexisting_empty_record_never_replays(self):
        self.marker.touch(mode=0o600)
        with self.assertRaisesRegex(Refused, "restore_attempt_replay_or_unresolved"):
            self.reserve()
        self.assertEqual(b"", self.marker.read_bytes())

    def test_process_crash_between_syncs_keeps_marker_held(self):
        context = multiprocessing.get_context("fork")

        def crash():
            original = os.fsync

            def interrupted(fd):
                original(fd)
                os._exit(82)

            with patch("raw_restore_attempt_fence.os.fsync", interrupted):
                self.reserve()

        process = context.Process(target=crash)
        process.start()
        process.join(timeout=5)
        if process.is_alive():
            process.kill()
            process.join(timeout=2)
        self.assertEqual(82, process.exitcode)
        with self.assertRaisesRegex(Refused, "restore_attempt_replay_or_unresolved"):
            self.reserve()

    def test_two_processes_write_only_one_marker(self):
        context = multiprocessing.get_context("fork")
        start, outcomes = context.Event(), context.Queue()
        processes = [context.Process(target=worker, args=(str(self.directory), start, outcomes, attempt))
                     for attempt in (70, 71)]
        for process in processes:
            process.start()
        try:
            start.set()
            found = {outcome: attempt for attempt, outcome in (outcomes.get(timeout=10), outcomes.get(timeout=10))}
            self.assertEqual({"reserved_no_replay", "restore_attempt_replay_or_unresolved"}, set(found))
            self.assertEqual(found["reserved_no_replay"], json.loads(self.marker.read_bytes())["attempt_id"])
        finally:
            for process in processes:
                process.join(timeout=3)
                if process.is_alive():
                    process.kill()
                    process.join(timeout=3)
        self.assertEqual([0, 0], [process.exitcode for process in processes])


if __name__ == "__main__":
    unittest.main()
