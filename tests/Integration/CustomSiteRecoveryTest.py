#!/usr/bin/env python3
"""Offline bounded custom-site recovery acceptance. Synthetic data only."""
import importlib.util
import io
import http.server
import threading
import urllib.request
import urllib.error
import json
import multiprocessing
import os
from pathlib import Path
import signal
import tempfile
import time
import unittest
import zipfile

MODULE = Path(__file__).resolve().parents[1] / "Support" / "synthetic_recovery.py"
spec = importlib.util.spec_from_file_location("synthetic_recovery", MODULE)
recovery = importlib.util.module_from_spec(spec)
spec.loader.exec_module(recovery)


def interrupted(package, attempts, receipt, expected, phase, channel):
    def stop(at, run):
        if at == phase:
            channel.send(True)
            signal.pause()
    recovery.restore(package, attempts, "interrupted" + phase, recovery.TENANT,
                     receipt, expected, stop)


def held_restore(package, attempts, receipt, expected, ready, release):
    held = False

    def hold_after_first_write(phase, run):
        nonlocal held
        if phase == "file" and not held:
            held = True
            ready.send(True)
            if not release.poll(10) or release.recv() is not True:
                raise RuntimeError("Concurrent-claim fixture release missing")

    recovery.restore(package, attempts, "contended", recovery.TENANT,
                     receipt, expected, hold_after_first_write)


class CustomSiteRecoveryTest(unittest.TestCase):
    def setUp(self):
        self.workspace = tempfile.TemporaryDirectory(prefix="sitecritter-synthetic-recovery-")
        self.addCleanup(self.workspace.cleanup)
        self.root = Path(self.workspace.name)
        self.source = self.root / "source"
        self.checkpoint = recovery.make_fixture(self.source)
        self.expected = recovery.observe(self.source)
        self.original_bytes = {n: recovery.digest(recovery.read_regular(self.source / n))
                               for n in recovery.FILES}
        self.other = self.root / "other-tenant"
        self.other.mkdir()
        (self.other / "sentinel").write_bytes(b"untouched tenant")
        self.attempts = self.root / "attempts"
        self.attempts.mkdir(mode=0o700)
        self.package = self.root / "package"
        self.receipt, self.backup_seconds = recovery.backup(
            self.source, self.package, self.checkpoint)

    def assert_originals(self):
        self.assertEqual(self.expected, recovery.observe(self.source))
        self.assertEqual(self.original_bytes,
                         {n: recovery.digest(recovery.read_regular(self.source / n))
                          for n in recovery.FILES})
        self.assertEqual(b"untouched tenant", (self.other / "sentinel").read_bytes())

    def fail_restore(self, attempt="failure", receipt=None):
        with self.assertRaises((ValueError, OSError, zipfile.BadZipFile, KeyError)):
            recovery.restore(self.package, self.attempts, attempt, recovery.TENANT,
                             receipt or self.receipt, self.expected)
        self.assertFalse((self.attempts / attempt / "published").exists())
        self.assert_originals()

    def rewrite_archive(self, change):
        with zipfile.ZipFile(self.package / "payload.zip") as archive:
            entries = [(e.filename, archive.read(e)) for e in archive.infolist()]
        buffer = io.BytesIO()
        with zipfile.ZipFile(buffer, "w", compression=zipfile.ZIP_STORED) as archive:
            change(archive, entries)
        (self.package / "payload.zip").write_bytes(buffer.getvalue())
        manifest = json.loads((self.package / "manifest.json").read_bytes())
        manifest["archive"] = recovery.digest(buffer.getvalue())
        content = recovery.encoded(manifest)
        (self.package / "manifest.json").write_bytes(content)
        return recovery.digest(content)

    def test_complete_files_database_routes_and_tenant_boundaries(self):
        result = recovery.restore(self.package, self.attempts, "complete",
                                  recovery.TENANT, self.receipt, self.expected)
        restored = self.attempts / "complete" / "published"
        self.assertEqual(self.expected, recovery.observe(restored))
        self.assertEqual((200, b"Synthetic catalog at checkpoint 1"),
                         recovery.route(restored, recovery.TENANT, "/catalog"))
        self.assertEqual((404, b""), recovery.route(restored, recovery.TENANT, "/private"))
        self.assertEqual((404, b""), recovery.route(restored, "synthetic-tenant-b", "/"))
        self.assertEqual((404, b""), recovery.route(restored, recovery.TENANT, "/site.sqlite3"))
        self.assertEqual("verified_synthetic_fixture", result["state"])
        self.assertEqual("unsupported", result["mailboxes"])
        self.assertGreater(result["restore_seconds"], 0)
        print(json.dumps({"fixture_measurement": result, "backup_seconds": self.backup_seconds,
                          "python": recovery.platform.python_version(),
                          "sqlite": recovery.sqlite3.sqlite_version,
                          "manifest": json.loads((self.package / "manifest.json").read_bytes()),
                          "trusted_manifest_receipt": self.receipt}), flush=True)
        self.assert_originals()


    def test_restore_excludes_two_post_capture_commits_without_touching_source(self):
        # Capture has already completed while stopped; resume only our private fixture.
        with recovery.sqlite3.connect(self.source / "site.sqlite3") as db:
            for sequence in (2, 3):
                updated = db.execute("UPDATE pages SET body=? WHERE tenant=? AND route=?",
                                     (f"Synthetic catalog at checkpoint {sequence}",
                                      recovery.TENANT, "/catalog"))
                self.assertEqual(1, updated.rowcount)
                db.execute("UPDATE checkpoint SET sequence=?", (sequence,))
                db.commit()

        source_after_writes = recovery.observe(self.source)
        source_db_after_writes = (self.source / "site.sqlite3").read_bytes()
        self.assertEqual([(3,)], source_after_writes["database_rows"]["checkpoint"])
        manifest_before_restore = (self.package / "manifest.json").read_bytes()
        result = recovery.restore(self.package, self.attempts, "oldercheckpoint",
                                  recovery.TENANT, self.receipt, self.expected)
        restored = self.attempts / "oldercheckpoint" / "published"
        restored_state = recovery.observe(restored)
        self.assertEqual(self.expected, restored_state)
        self.assertEqual((200, b"Synthetic catalog at checkpoint 1"),
                         recovery.route(restored, recovery.TENANT, "/catalog"))
        self.assertEqual((200, b"Synthetic catalog at checkpoint 3"),
                         recovery.route(self.source, recovery.TENANT, "/catalog"))
        restored_sequence = restored_state["database_rows"]["checkpoint"][0][0]
        self.assertEqual(restored_sequence, result["checkpoint_sequence"])
        source_sequence = source_after_writes["database_rows"]["checkpoint"][0][0]
        excluded_commits = source_sequence - restored_sequence
        self.assertEqual(2, excluded_commits)
        self.assertEqual(source_after_writes, recovery.observe(self.source))
        self.assertEqual(source_db_after_writes, (self.source / "site.sqlite3").read_bytes())
        self.assertEqual(manifest_before_restore, (self.package / "manifest.json").read_bytes())
        self.assertEqual(b"untouched tenant", (self.other / "sentinel").read_bytes())
        self.assertNotIn("data_loss_window", result)
        self.assertEqual("Captured checkpoint only; post-capture commits are not included.",
                         result["recovery_boundary"])
        print(json.dumps({"fixture_post_capture_commits_not_restored": excluded_commits,
                          "source_checkpoint": source_sequence, "restored_checkpoint": restored_sequence,
                          "production_rpo_measured": False}), flush=True)

    def test_restored_routes_over_loopback_http(self):
        recovery.restore(self.package, self.attempts, "http", recovery.TENANT,
                         self.receipt, self.expected)
        restored = self.attempts / "http" / "published"

        class Handler(http.server.BaseHTTPRequestHandler):
            def do_GET(self):
                tenant = (recovery.TENANT if self.headers.get("Host") == "tenant-a.test"
                          else "synthetic-tenant-b")
                status, body = recovery.route(restored, tenant, self.path)
                self.send_response(status)
                self.end_headers()
                self.wfile.write(body)

            def log_message(self, *_):
                pass

        server = http.server.ThreadingHTTPServer(("127.0.0.1", 0), Handler)
        worker = threading.Thread(target=server.serve_forever, daemon=True)
        worker.start()
        try:
            opener = urllib.request.build_opener(urllib.request.ProxyHandler({}))
            for tenant in [recovery.TENANT, "synthetic-tenant-b"]:
                for path in ["/", "/catalog", "/private", "/assets/site.css",
                             "/uploads/logo.svg", "/site.sqlite3", "/missing"]:
                    request = urllib.request.Request(
                        "http://127.0.0.1:" + str(server.server_port) + path,
                        headers={"Host": "tenant-a.test" if tenant == recovery.TENANT
                                 else "tenant-b.test"})
                    try:
                        response = opener.open(request, timeout=3)
                    except urllib.error.HTTPError as error:
                        response = error
                    with response:
                        self.assertEqual(recovery.route(self.source, tenant, path),
                                         (response.status, response.read()))
        finally:
            server.shutdown()
            server.server_close()
            worker.join(5)
        self.assert_originals()

    def test_corrupt_archive(self):
        with (self.package / "payload.zip").open("ab") as stream:
            stream.write(b"corrupt")
        self.fail_restore()

    def test_missing_archive(self):
        (self.package / "payload.zip").unlink()
        self.fail_restore()

    def test_truncated_archive(self):
        path = self.package / "payload.zip"
        path.write_bytes(path.read_bytes()[:20])
        self.fail_restore()

    def test_corrupt_manifest(self):
        (self.package / "manifest.json").write_bytes(b"{}")
        self.fail_restore()

    def test_missing_entry_even_with_recomputed_archive_checksum(self):
        receipt = self.rewrite_archive(
            lambda archive, entries: [archive.writestr(n, d) for n, d in entries[1:]])
        self.fail_restore(receipt=receipt)

    def test_traversal_even_with_recomputed_archive_checksum(self):
        receipt = self.rewrite_archive(
            lambda archive, entries: [archive.writestr("../escape" if i == 0 else n, d)
                                      for i, (n, d) in enumerate(entries)])
        self.fail_restore(receipt=receipt)
        self.assertFalse((self.root / "escape").exists())

    def test_symlink_archive_entry(self):
        def change(archive, entries):
            for i, (name, data) in enumerate(entries):
                entry = zipfile.ZipInfo(name)
                entry.external_attr = (0o120777 if i == 0 else 0o100600) << 16
                archive.writestr(entry, data)
        self.fail_restore(receipt=self.rewrite_archive(change))

    def test_archive_symlink(self):
        payload = self.package / "payload.zip"
        payload.rename(self.package / "real.zip")
        payload.symlink_to(self.package / "real.zip")
        self.fail_restore()

    def test_unknown_version(self):
        manifest = json.loads((self.package / "manifest.json").read_bytes())
        manifest["versions"]["database_schema"] = 999
        content = recovery.encoded(manifest)
        (self.package / "manifest.json").write_bytes(content)
        self.fail_restore(receipt=recovery.digest(content))

    def test_tenant_mismatch(self):
        with self.assertRaises(ValueError):
            recovery.restore(self.package, self.attempts, "wrongtenant",
                             "synthetic-tenant-b", self.receipt, self.expected)
        self.assertEqual([], list(self.attempts.iterdir()))
        self.assert_originals()

    def test_partial_write_failure_never_publishes_or_replays(self):
        def fail(phase, run):
            raise OSError("Injected interrupted write")
        with self.assertRaises(OSError):
            recovery.restore(self.package, self.attempts, "partial", recovery.TENANT,
                             self.receipt, self.expected, fail)
        state = json.loads((self.attempts / "partial" / "state.json").read_bytes())
        self.assertEqual("failed_requires_inspection", state["state"])
        self.assertFalse(state["automatic_retry"])
        self.fail_restore("partial")

    def test_verification_failure_never_publishes(self):
        def corrupt(phase, run):
            if phase == "file" and (run / "stage" / "index.html").exists():
                (run / "stage" / "index.html").write_bytes(b"wrong")
        with self.assertRaises(ValueError):
            recovery.restore(self.package, self.attempts, "verification", recovery.TENANT,
                             self.receipt, self.expected, corrupt)
        self.assertFalse((self.attempts / "verification" / "published").exists())
        self.assert_originals()

    def test_killed_workers_are_uncertain_and_never_auto_replayed(self):
        for phase in ["file", "verified", "published"]:
            with self.subTest(phase=phase):
                parent, child = multiprocessing.Pipe()
                process = multiprocessing.Process(target=interrupted, args=(
                    self.package, self.attempts, self.receipt, self.expected, phase, child))
                process.start()
                try:
                    self.assertTrue(parent.poll(10), "Worker did not reach checkpoint")
                    self.assertTrue(parent.recv())
                    process.kill()
                    process.join(5)
                    self.assertEqual(-signal.SIGKILL, process.exitcode)
                finally:
                    if process.is_alive():
                        process.kill()
                        process.join()
                    parent.close()
                    child.close()
                run = self.attempts / ("interrupted" + phase)
                state = json.loads((run / "state.json").read_bytes())
                self.assertEqual("staging", state["state"])
                self.assertFalse(state["automatic_retry"])
                self.assertEqual(phase == "published", (run / "published").exists())
                before = state.copy()
                with self.assertRaises(FileExistsError):
                    recovery.restore(self.package, self.attempts, run.name,
                                     recovery.TENANT, self.receipt, self.expected)
                self.assertEqual(before, json.loads((run / "state.json").read_bytes()))
                self.assert_originals()

    def test_second_worker_cannot_claim_live_attempt(self):
        ready_read, ready_write = multiprocessing.Pipe(duplex=False)
        release_read, release_write = multiprocessing.Pipe(duplex=False)
        owner = multiprocessing.Process(target=held_restore, args=(
            self.package, self.attempts, self.receipt, self.expected,
            ready_write, release_read))
        owner.start()
        ready_write.close()
        release_read.close()
        try:
            self.assertTrue(ready_read.poll(10), "Owner did not reach first write")
            self.assertIs(ready_read.recv(), True)
            run = self.attempts / "contended"
            state = (run / "state.json").read_bytes()
            self.assertEqual({"state": "staging", "automatic_retry": False}, json.loads(state))
            stage = run / "stage"
            before = {str(f.relative_to(stage)): f.read_bytes()
                      for f in stage.rglob("*") if f.is_file()}
            self.assertEqual(len(before), 1)
            self.assertFalse((run / "published").exists())

            # This concurrent caller has valid inputs but cannot own an already
            # reserved identity or modify the active worker's partial state.
            with self.assertRaises(FileExistsError):
                recovery.restore(self.package, self.attempts, "contended",
                                 recovery.TENANT, self.receipt, self.expected,
                                 lambda *_: self.fail("Contender reached a restore checkpoint"))
            self.assertEqual((run / "state.json").read_bytes(), state)
            self.assertEqual({str(f.relative_to(stage)): f.read_bytes()
                              for f in stage.rglob("*") if f.is_file()}, before)
            self.assertFalse((run / "published").exists())
            self.assert_originals()

            release_write.send(True)
            owner.join(10)
            self.assertEqual(owner.exitcode, 0)
            self.assertFalse(stage.exists())
            self.assertEqual([run], list(self.attempts.iterdir()))
            published = run / "published"
            self.assertEqual(self.expected, recovery.observe(published))
            self.assertEqual((404, b""), recovery.route(published, "synthetic-tenant-b", "/private"))
            self.assertEqual("verified_synthetic_fixture", json.loads((run / "state.json").read_bytes())["state"])
            self.assert_originals()
        finally:
            if owner.is_alive():
                owner.kill()
                owner.join(5)
            ready_read.close()
            release_write.close()

    def test_completed_attempt_cannot_be_reapplied(self):
        recovery.restore(self.package, self.attempts, "complete", recovery.TENANT,
                         self.receipt, self.expected)
        with self.assertRaises(FileExistsError):
            recovery.restore(self.package, self.attempts, "complete", recovery.TENANT,
                             self.receipt, self.expected)
        self.assert_originals()


if __name__ == "__main__":
    unittest.main(verbosity=2)
