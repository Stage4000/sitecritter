"""Rehearse checkpoint verification and rollback for the fixed Harbor Notes fixture."""

from contextlib import closing
import hashlib
import http.client
import json
import os
from pathlib import Path
import shutil
import socket
import sqlite3
import subprocess
import tempfile
import time
import unittest


ROOT = Path(__file__).resolve().parents[2]
FIXTURE = ROOT / "tests" / "Fixtures" / "CustomSiteMigration"
PHP = shutil.which("php")
LOOPBACK = "127.0.0.1"
MAPPINGS = (
    ("public/index.html", "public/index.html"),
    ("public/status.php", "public/health.php"),
    ("public/harbor.css", "public/harbor.css"),
    ("database/notes.json", "database/notes.json"),
)
TARGET_FILES = ("fixture.json", "public/index.html", "database/notes.json")
PUBLIC_ROUTES = ("/", "/harbor.css", "/health.php", "/notes")
LEGACY_ROUTE = "/journal.php?chapter=2&view=notes"
PRIVATE_OR_OLD_ROUTES = (
    "/database/notes.json", "/database/notes.sqlite", "/fixture.json", "/status.php",
    "/journal.php", "/journal.php?chapter=3&view=notes",
)


def copy_fixture(source, name, target, destination=None):
    path = target / (destination or name)
    path.parent.mkdir(parents=True, exist_ok=True)
    shutil.copyfile(source / name, path)


def digests(tree):
    return {
        path.relative_to(tree).as_posix(): hashlib.sha256(path.read_bytes()).hexdigest()
        for path in tree.rglob("*")
        if path.is_file()
    }


def materialize_notes(site):
    rows = json.loads((site / "database/notes.json").read_bytes())["rows"]
    rows.sort(key=lambda row: row["id"])
    path = site / "database/notes.sqlite"
    with path.open("xb"):
        pass
    with closing(sqlite3.connect(path)) as database, database:
        database.execute("CREATE TABLE notes (id INTEGER PRIMARY KEY, message TEXT NOT NULL)")
        database.executemany(
            "INSERT INTO notes (id, message) VALUES (?, ?)",
            [(row["id"], row["message"]) for row in rows],
        )
    return rows


class CustomSiteMigrationRehearsal(unittest.TestCase):
    def setUp(self):
        self.assertIsNotNone(PHP, "The rehearsal requires PHP with PDO SQLite.")
        self.process_env = {
            name: os.environ[name]
            for name in ("PATH", "SYSTEMROOT", "WINDIR", "TMP", "TEMP", "TMPDIR")
            if name in os.environ
        }

    def run_php(self, script, *arguments, expected=0):
        result = subprocess.run(
            [PHP, str(ROOT / "bin" / script), *map(str, arguments)],
            cwd=ROOT, env=self.process_env, capture_output=True, timeout=10,
        )
        self.assertEqual(expected, result.returncode, result.stderr.decode(errors="replace"))
        return result

    def observe_php(self, site, *, env=None, extra_routes=()):
        with socket.socket() as reservation:
            reservation.bind((LOOPBACK, 0))
            port = reservation.getsockname()[1]

        with tempfile.TemporaryFile() as diagnostics:
            server = subprocess.Popen(
                [PHP, "-d", "display_errors=0", "-S", f"{LOOPBACK}:{port}",
                 "-t", str(site / "public"), str(FIXTURE / "runtime.php")],
                cwd=ROOT, env=env or self.process_env, stdout=diagnostics, stderr=diagnostics,
            )
            try:
                deadline = time.monotonic() + 5
                while time.monotonic() < deadline:
                    self.assertIsNone(server.poll(), "The disposable PHP server exited.")
                    try:
                        with socket.create_connection((LOOPBACK, port), timeout=0.1):
                            break
                    except OSError:
                        time.sleep(0.02)
                else:
                    self.fail("The disposable PHP server did not become ready.")

                bodies = {}
                public_routes = PUBLIC_ROUTES + extra_routes
                for path in public_routes + PRIVATE_OR_OLD_ROUTES:
                    with closing(http.client.HTTPConnection(LOOPBACK, port, timeout=3)) as connection:
                        connection.request("GET", path)
                        with connection.getresponse() as response:
                            self.assertEqual(200 if path in public_routes else 404, response.status, path)
                            if path in public_routes:
                                bodies[path] = response.read()
                for method in ("GET", "HEAD"):
                    with closing(http.client.HTTPConnection(LOOPBACK, port, timeout=3)) as connection:
                        connection.request(method, LEGACY_ROUTE)
                        with connection.getresponse() as response:
                            self.assertEqual(302, response.status, f"{method} {LEGACY_ROUTE}")
                            self.assertEqual("/notes", response.getheader("Location"))
                            self.assertEqual(b"", response.read())
                return bodies
            finally:
                if server.poll() is None:
                    server.terminate()
                    try:
                        server.wait(timeout=5)
                    except subprocess.TimeoutExpired:
                        server.kill()
                        server.wait(timeout=5)

    def assert_public_contents(self, site, observed, health, expected_notes):
        self.assertEqual((site / "public/index.html").read_bytes(), observed["/"])
        self.assertEqual((site / "public/harbor.css").read_bytes(), observed["/harbor.css"])
        self.assertEqual(health, observed["/health.php"])
        self.assertEqual(expected_notes, json.loads(observed["/notes"]))

    def test_stage_candidate_and_restore_previous_http_and_sqlite_generation(self):
        planner = "plan-site-migration.php"
        recovery = "install-recovery.php"
        with tempfile.TemporaryDirectory(prefix="sitecritter-migration-rehearsal-") as workspace:
            root = Path(workspace).resolve()
            source = root / "source"
            previous = root / "previous"
            candidate = root / "candidate"
            archive = root / "rollback-archive"
            rollback = root / "restored-previous"

            for name in ("fixture.json", *(path for path, _ in MAPPINGS)):
                copy_fixture(FIXTURE / "source", name, source)
            for name in TARGET_FILES:
                copy_fixture(FIXTURE / "target", name, previous)
                copy_fixture(FIXTURE / "target", name, candidate)
            (previous / "public/index.html").write_bytes(b"<h1>Previous Harbor Notes site</h1>")
            (previous / "public/harbor.css").write_bytes(b"body { color: navy; }\n")
            (previous / "public/health.php").write_bytes(b'<?php echo "Previous Harbor Notes is responding.\\n";')
            previous_notes = materialize_notes(previous)

            source_before = digests(source)
            plan = json.loads(self.run_php(planner, source, candidate).stdout)
            source_checkpoint = plan["review_checkpoint_sha256"]
            self.assertEqual("review", plan["decision"])
            incomplete = digests(candidate)
            blocked = self.run_php(planner, "--verify-checkpoint", source, candidate, source_checkpoint, expected=2)
            self.assertIn("candidate_target_mismatch", json.loads(blocked.stdout)["blockers"])
            self.assertEqual(incomplete, digests(candidate))

            previous_before = self.observe_php(previous)
            self.assert_public_contents(
                previous, previous_before, b"Previous Harbor Notes is responding.\n", previous_notes,
            )
            previous_files = digests(previous)
            capture = json.loads(self.run_php(recovery, "capture-tree", previous, archive).stdout)
            self.assertEqual("captured_private_tree", capture["status"])
            rollback_checkpoint = capture["manifest_sha256"]

            for old, new in MAPPINGS:
                copy_fixture(source, old, candidate, new)
            verified = self.run_php(planner, "--verify-checkpoint", source, candidate, source_checkpoint)
            self.assertEqual("verified", json.loads(verified.stdout)["decision"])
            self.assertEqual(digests(source)["public/status.php"], digests(candidate)["public/health.php"])
            self.assertFalse((candidate / "public/status.php").exists())
            self.assertFalse((candidate / "public/database").exists())
            candidate_notes = materialize_notes(candidate)
            candidate_files = digests(candidate)
            candidate_observed = self.observe_php(candidate)
            self.assert_public_contents(
                source, candidate_observed, b"Harbor Notes is responding.\n", candidate_notes,
            )
            self.assertNotEqual(candidate_notes, previous_notes)

            # Make an intentional write only to the disposable candidate's
            # outside-webroot SQLite DB, with its serving process stopped.
            synthetic_note = {"id": max(row["id"] for row in candidate_notes) + 1, "message": "Saved after staging"}
            with closing(sqlite3.connect(candidate / "database/notes.sqlite")) as database, database:
                database.execute("INSERT INTO notes (id, message) VALUES (?, ?)",
                                 (synthetic_note["id"], synthetic_note["message"]))
            updated_candidate_files = digests(candidate)
            self.assertEqual(
                {"database/notes.sqlite"},
                {name for name, digest in candidate_files.items() if updated_candidate_files[name] != digest},
            )
            updated_candidate_observed = self.observe_php(candidate)
            self.assert_public_contents(source, updated_candidate_observed, b"Harbor Notes is responding.\n",
                                        [*candidate_notes, synthetic_note])

            corrupted = root / "corrupted-archive"
            shutil.copytree(archive, corrupted)
            blob = next((corrupted / "blobs").iterdir())
            blob.write_bytes(blob.read_bytes() + b"corrupted")
            rejected = root / "rejected-restore"
            self.run_php(recovery, "restore-tree", corrupted, rollback_checkpoint, rejected, expected=1)
            self.assertFalse(rejected.exists())
            self.assertEqual(updated_candidate_observed, self.observe_php(candidate))

            restored = json.loads(self.run_php(recovery, "restore-tree", archive, rollback_checkpoint, rollback).stdout)
            self.assertEqual("restored_private_tree", restored["status"])
            self.assertEqual(previous_files, digests(rollback))
            self.assertEqual(previous_before, self.observe_php(rollback))
            self.assertEqual(previous_files, digests(rollback))
            self.assertEqual(source_before, digests(source))
            self.assertEqual(previous_files, digests(previous))
            # Serving the restored generation must neither expose the newer row
            # there nor erase it from the isolated candidate directory.
            self.assertEqual(updated_candidate_observed, self.observe_php(candidate))
            self.assertEqual(updated_candidate_files, digests(candidate))


if __name__ == "__main__":
    unittest.main()
