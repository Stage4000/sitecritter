#!/usr/bin/env python3
"""Real MariaDB dump/import and native PHP HTTP acceptance, synthetic-only."""
import json
import multiprocessing
import os
from pathlib import Path
import secrets
import shutil
import signal
import socket
import subprocess
import sys
import tempfile
import threading
import time
import unittest
import urllib.error
import urllib.request
import zipfile
import io

sys.dont_write_bytecode = True
sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "Support"))
import synthetic_recovery as integrity
import synthetic_mariadb_recovery as recovery

ROOT = Path(__file__).resolve().parents[2]
DSN = "mysql:host=127.0.0.1;port=3307;charset=utf8mb4"


def sql(credentials, query, database=None, params=None):
    config = dict(credentials, dsn=DSN + (";dbname=" + database if database else ""),
                  sql=query, params=params or [])
    result = subprocess.run(["php", str(ROOT / "tests/Support/SyntheticRecoveryPdo.php")],
                            input=json.dumps(config).encode(), capture_output=True, timeout=10)
    if result.returncode:
        raise RuntimeError("Synthetic PDO query denied")
    return json.loads(result.stdout)


def rows(credentials, database):
    return {table: sql(credentials, query, database) for table, query in {
        "categories": "SELECT * FROM categories ORDER BY id",
        "products": "SELECT id,category_id,sku,title,price,HEX(payload) AS payload_hex,note FROM products ORDER BY id",
        "checkpoint": "SELECT * FROM checkpoint",
        "schema": "SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_KEY,EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION",
        "foreign_keys": "SELECT TABLE_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY TABLE_NAME,COLUMN_NAME",
    }.items()}


def kill_checkpoint(package, receipt, attempt, credentials, database, expected, channel):
    def checkpoint(phase):
        if phase == "database_imported":
            channel.send(True)
            signal.pause()

    recovery.restore(package, receipt, recovery.TENANT, attempt, credentials, database,
                     lambda: assert_rows(credentials, database, expected), checkpoint)


def hold_before_import(package, receipt, attempt, credentials, database, expected, ready, release):
    def checkpoint(phase):
        if phase == "files_staged":
            ready.set()
            if not release.wait(20):
                raise TimeoutError("Restore fixture was not released")

    recovery.restore(package, receipt, recovery.TENANT, attempt, credentials, database,
                     lambda: assert_rows(credentials, database, expected), checkpoint)


def assert_rows(credentials, database, expected):
    if rows(credentials, database) != expected:
        raise ValueError("Database differs from pre-backup checkpoint")


class MariaDbRecoveryTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        if os.getenv("RECOVERY_TEST_ALLOW_CREATE") != "1":
            raise RuntimeError("Explicit disposable recovery database opt-in required")
        if os.getenv("RECOVERY_TEST_DSN") != DSN:
            raise RuntimeError("Only the explicit loopback disposable CI server is supported")
        for binary in ["php", "mariadb", "mariadb-dump"]:
            if not shutil.which(binary):
                raise RuntimeError("Missing required fixture runtime: " + binary)
        cls.admin = {"user": os.environ["RECOVERY_TEST_USER"],
                     "password": os.environ["RECOVERY_TEST_PASSWORD"]}
        cls.namespace = "sc_recovery_" + secrets.token_hex(6)
        cls.databases = []
        cls.users = []
        cls.workspace = tempfile.TemporaryDirectory(prefix=cls.namespace)
        cls.addClassCleanup(cls.cleanup)
        cls.root = Path(cls.workspace.name)
        cls.source_db, cls.source_user = cls.create_database("source", "SELECT, SHOW VIEW")
        cls.other_db, cls.other_user = cls.create_database("other", "SELECT")
        cls.schema(cls.source_db)
        sql(cls.admin, "CREATE TABLE sentinel(value VARCHAR(80)) ENGINE=InnoDB", cls.other_db)
        sql(cls.admin, "INSERT INTO sentinel VALUES ('other tenant untouched')", cls.other_db)
        cls.source = cls.root / "source"
        (cls.source / "assets").mkdir(parents=True)
        (cls.source / "uploads").mkdir()
        (cls.source / "router.php").write_bytes(
            (ROOT / "tests/Fixtures/RecoverySite/router.php").read_bytes())
        (cls.source / "home.html").write_text(
            '<h1>Synthetic MariaDB custom site</h1><link rel="stylesheet" href="/assets/site.css">'
            '<img src="/uploads/logo.svg">')
        (cls.source / "assets/site.css").write_text("h1 { color: #123456; }")
        (cls.source / "uploads/logo.svg").write_text(
            '<svg xmlns="http://www.w3.org/2000/svg"><title>Synthetic upload</title></svg>')
        cls.source_bytes = {n: integrity.digest(integrity.read_regular(cls.source / n))
                            for n in recovery.FILES - {"database.sql"}}
        cls.expected = rows(cls.source_user, cls.source_db)
        cls.checkpoint_ns = time.time_ns()
        cls.versions = {
            "php": subprocess.check_output(["php", "-r", "echo PHP_VERSION;"]).decode(),
            "mariadb_server": sql(cls.admin, "SELECT VERSION() AS version")[0]["version"],
            "dump_client": subprocess.check_output(["mariadb-dump", "--version"]).decode().strip(),
        }

    @classmethod
    def cleanup(cls):
        # Only exact names successfully created by this fixture are removed.
        for database in cls.databases:
            sql(cls.admin, "DROP DATABASE `" + database + "`")
        for user in cls.users:
            sql(cls.admin, "DROP USER '" + user + "'@'%'")
        cls.workspace.cleanup()

    @classmethod
    def create_database(cls, suffix, grants):
        database = cls.namespace + "_" + suffix
        username = "scr_" + secrets.token_hex(8)
        credentials = {"user": username, "password": secrets.token_hex(24)}
        sql(cls.admin, "CREATE DATABASE `" + database + "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")
        cls.databases.append(database)
        sql(cls.admin, "CREATE USER '" + username + "'@'%' IDENTIFIED BY '" + credentials["password"] + "'")
        cls.users.append(username)
        grant_database = database.replace("_", r"\_")
        sql(cls.admin, "GRANT " + grants + " ON `" + grant_database + "`.* TO '" + username + "'@'%'")
        return database, credentials

    @classmethod
    def schema(cls, database):
        for query in [
            "CREATE TABLE categories(id INT PRIMARY KEY AUTO_INCREMENT, name VARCHAR(80) NOT NULL) ENGINE=InnoDB",
            "CREATE TABLE products(id INT PRIMARY KEY AUTO_INCREMENT, category_id INT NOT NULL, sku VARCHAR(40) UNIQUE, title VARCHAR(100), price DECIMAL(10,2), payload BLOB, note TEXT NULL, FOREIGN KEY(category_id) REFERENCES categories(id)) ENGINE=InnoDB",
            "CREATE TABLE checkpoint(sequence INT PRIMARY KEY) ENGINE=InnoDB",
            "INSERT INTO categories(name) VALUES ('Synthetic café')",
            "INSERT INTO products(category_id,sku,title,price,payload,note) VALUES (1,'SYNTH-1','Synthetic 雪',12.34,UNHEX('000A27FF'),NULL),(1,'SYNTH-2','Synthetic second',0.01,UNHEX('FEED'),'line 1\\nline 2')",
            "INSERT INTO checkpoint VALUES (1)",
        ]:
            sql(cls.admin, query, database)

    def setUp(self):
        self.case = secrets.token_hex(4)
        self.package = self.root / ("package" + self.case)
        self.receipt, self.capture_seconds = recovery.capture(
            self.source, self.package, self.source_user, self.source_db,
            self.versions, self.checkpoint_ns)
        self.target_db, self.target_user = self.create_database(
            "target" + self.case, "SELECT, INSERT, CREATE, REFERENCES")
        self.attempt = self.root / ("attempt" + self.case)

    def tearDown(self):
        self.assertEqual(self.expected, rows(self.source_user, self.source_db))
        self.assertEqual(self.source_bytes,
                         {n: integrity.digest(integrity.read_regular(self.source / n))
                          for n in self.source_bytes})
        self.assertEqual([{"value": "other tenant untouched"}],
                         sql(self.other_user, "SELECT * FROM sentinel", self.other_db))

    def restore(self, checkpoint=None):
        # A target is always freshly created, empty and unique to this attempt.
        self.assertEqual([], sql(self.target_user, "SHOW TABLES", self.target_db))
        return recovery.restore(
            self.package, self.receipt, recovery.TENANT, self.attempt,
            self.target_user, self.target_db,
            lambda: assert_rows(self.target_user, self.target_db, self.expected), checkpoint)

    def state(self):
        return json.loads((self.attempt / "state.json").read_bytes())

    def http_observe(self, site, credentials, database):
        # Native PHP executes restored code; database settings are not in public files.
        with socket.socket() as reservation:
            reservation.bind(("127.0.0.1", 0))
            port = reservation.getsockname()[1]
        env = dict(PATH=os.environ["PATH"], SC_FIXTURE_DSN=DSN + ";dbname=" + database,
                   SC_FIXTURE_USER=credentials["user"],
                   SC_FIXTURE_PASSWORD=credentials["password"])
        # Keep only native process diagnostics out of artifacts; errors surface as assertions.
        with tempfile.TemporaryFile() as diagnostics:
            process = subprocess.Popen(
                ["php", "-d", "display_errors=0", "-d", "log_errors=0", "-S",
                 "127.0.0.1:" + str(port), "-t", str(site), str(site / "router.php")],
                env=env, stdout=diagnostics, stderr=diagnostics)
            try:
                opener = urllib.request.build_opener(urllib.request.ProxyHandler({}))
                for _ in range(100):
                    if process.poll() is not None:
                        raise RuntimeError("Synthetic PHP server exited")
                    try:
                        with socket.create_connection(("127.0.0.1", port), timeout=0.1):
                            break
                    except OSError:
                        time.sleep(0.02)
                result = {}
                for host in ["recovery-a.test", "recovery-b.test"]:
                    for path in ["/", "/catalog", "/assets/site.css", "/uploads/logo.svg",
                                 "/database.sql", "/manifest.json", "/missing"]:
                        request = urllib.request.Request(
                            "http://127.0.0.1:" + str(port) + path, headers={"Host": host})
                        try:
                            response = opener.open(request, timeout=3)
                        except urllib.error.HTTPError as error:
                            response = error
                        with response:
                            result[host, path] = (response.status, response.read())
                return result
            finally:
                process.terminate()
                process.wait(timeout=5)

    def expected_http_denial(self, host, path):
        return 404, b""

    def test_isolated_restore_omits_post_capture_mariadb_commits(self):
        # Use a private extra source database so shared fixture rows stay immutable.
        source_db, source_user = self.create_database("checkpoint" + self.case, "SELECT, SHOW VIEW")
        self.schema(source_db)
        captured = rows(source_user, source_db)
        namespace_package = self.root / ("checkpointpackage" + self.case)
        receipt, _ = recovery.capture(self.source, namespace_package, source_user, source_db,
                                      self.versions, time.time_ns())
        manifest_before_restore = (namespace_package / "manifest.json").read_bytes()
        # Each statement commits one catalog revision and its checkpoint together.
        for sequence in (2, 3):
            sql(self.admin,
                "UPDATE products JOIN checkpoint ON checkpoint.sequence=? "
                "SET products.title=?, checkpoint.sequence=? WHERE products.sku=?",
                source_db, [sequence - 1, f"Synthetic catalog revision {sequence}", sequence, "SYNTH-1"])
        advanced = rows(source_user, source_db)
        self.assertEqual([{"sequence": 3}], advanced["checkpoint"])
        self.assertEqual("Synthetic catalog revision 3", advanced["products"][0]["title"])
        self.assertEqual([], sql(self.target_user, "SHOW TABLES", self.target_db))
        report = recovery.restore(namespace_package, receipt, recovery.TENANT, self.attempt,
                                  self.target_user, self.target_db,
                                  lambda: assert_rows(self.target_user, self.target_db, captured))
        restored = rows(self.target_user, self.target_db)
        self.assertEqual(restored, captured)
        self.assertEqual(advanced, rows(source_user, source_db))
        for site, user, database, title in (
            (self.source, source_user, source_db, "Synthetic catalog revision 3"),
            (self.attempt / "published", self.target_user, self.target_db, "Synthetic 雪"),
        ):
            observations = self.http_observe(site, user, database)
            status, catalog = observations["recovery-a.test", "/catalog"]
            self.assertEqual(200, status)
            self.assertEqual(title, json.loads(catalog)[0]["title"])
            self.assertEqual(self.expected_http_denial("recovery-b.test", "/catalog"),
                             observations["recovery-b.test", "/catalog"])
        self.assertEqual(advanced, rows(source_user, source_db))
        self.assertEqual(manifest_before_restore, (namespace_package / "manifest.json").read_bytes())
        restored_sequence = restored["checkpoint"][0]["sequence"]
        self.assertEqual(restored_sequence, report["checkpoint_sequence"])
        excluded_commits = advanced["checkpoint"][0]["sequence"] - restored_sequence
        self.assertEqual(2, excluded_commits)
        self.assertNotIn("data_loss_window", report)
        self.assertEqual("Captured checkpoint only; post-capture commits are not included.",
                         report["recovery_boundary"])
        print(json.dumps({"mariadb_fixture_post_capture_commits_not_restored": excluded_commits,
                          "restored_checkpoint": restored_sequence,
                          "production_rpo_measured": False}), flush=True)

    def test_dump_import_native_php_routes_assets_and_sql_boundaries(self):
        before = self.http_observe(self.source, self.source_user, self.source_db)
        result = self.restore()
        after = self.http_observe(self.attempt / "published", self.target_user, self.target_db)
        self.assertEqual(before, after)
        self.assertEqual(200, after["recovery-a.test", "/catalog"][0])
        self.assertEqual("Synthetic 雪", json.loads(after["recovery-a.test", "/catalog"][1])[0]["title"])
        for (host, path), (status, body) in after.items():
            if host != "recovery-a.test" or path in ["/database.sql", "/manifest.json", "/missing"]:
                self.assertEqual(self.expected_http_denial(host, path), (status, body))
        with self.assertRaises(RuntimeError):
            sql(self.target_user, "SELECT * FROM `" + self.source_db + "`.products", self.target_db)
        with self.assertRaises(RuntimeError):
            sql(self.target_user, "SELECT * FROM `" + self.other_db + "`.sentinel", self.target_db)
        # Underscores in GRANT database patterns must be escaped, not wildcards.
        lookalike = self.target_db.replace("_", "x")
        sql(self.admin, "CREATE DATABASE `" + lookalike + "`")
        self.databases.append(lookalike)
        sql(self.admin, "CREATE TABLE sentinel(value INT)", lookalike)
        with self.assertRaises(RuntimeError):
            sql(self.target_user, "SELECT * FROM `" + lookalike + "`.sentinel", self.target_db)
        with self.assertRaises(RuntimeError):
            sql(self.source_user, "INSERT INTO checkpoint VALUES (2)", self.source_db)
        with self.assertRaises(FileExistsError):
            recovery.restore(self.package, self.receipt, recovery.TENANT, self.attempt,
                             self.target_user, self.target_db, lambda: None)
        print(json.dumps({"mariadb_recovery_measurement": result,
                          "capture_seconds": self.capture_seconds,
                          "versions": self.versions,
                          "manifest": json.loads((self.package / "manifest.json").read_bytes()),
                          "manifest_receipt": self.receipt}), flush=True)

    def test_corrupt_missing_and_truncated_archive_never_import(self):
        original = (self.package / "payload.zip").read_bytes()
        for case in ["missing", "truncated", "corrupt"]:
            with self.subTest(case=case):
                self.attempt = self.root / ("bad" + case + self.case)
                payload = self.package / "payload.zip"
                if case == "missing":
                    payload.unlink()
                else:
                    payload.write_bytes(original[:20] if case == "truncated" else original + b"corrupt")
                with self.assertRaises((OSError, ValueError, zipfile.BadZipFile)):
                    self.restore()
                self.assertEqual([], sql(self.target_user, "SHOW TABLES", self.target_db))
                self.assertFalse((self.attempt / "published").exists())
                self.assertEqual("failed_requires_inspection", self.state()["state"])
                payload.write_bytes(original)

    def rewrite_sql(self, content):
        with zipfile.ZipFile(self.package / "payload.zip") as archive:
            payloads = {e.filename: archive.read(e) for e in archive.infolist()}
        payloads["database.sql"] = content
        buffer = io.BytesIO()
        with zipfile.ZipFile(buffer, "w", compression=zipfile.ZIP_STORED) as archive:
            for name, data in payloads.items():
                archive.writestr(name, data)
        manifest = json.loads((self.package / "manifest.json").read_bytes())
        manifest["archive"] = integrity.digest(buffer.getvalue())
        manifest["files"]["database.sql"] = integrity.digest(content)
        (self.package / "payload.zip").write_bytes(buffer.getvalue())
        raw = integrity.encoded(manifest)
        (self.package / "manifest.json").write_bytes(raw)
        self.receipt = integrity.digest(raw)

    def test_partial_sql_import_stays_unpublished_and_cannot_replay(self):
        self.rewrite_sql(b"CREATE TABLE partial(id INT); INSERT INTO partial VALUES(1); INVALID SYNTHETIC SQL;")
        with self.assertRaises(RuntimeError):
            self.restore()
        self.assertEqual([{"id": 1}], sql(self.target_user, "SELECT * FROM partial", self.target_db))
        self.assertEqual("failed_requires_inspection", self.state()["state"])
        self.assertFalse((self.attempt / "published").exists())
        with self.assertRaises(FileExistsError):
            recovery.restore(self.package, self.receipt, recovery.TENANT, self.attempt,
                             self.target_user, self.target_db, lambda: None)

    def test_import_cannot_redirect_to_original_database(self):
        self.rewrite_sql(("USE `" + self.source_db + "`; DROP TABLE products;").encode())
        with self.assertRaises(RuntimeError):
            self.restore()
        self.assertEqual([], sql(self.target_user, "SHOW TABLES", self.target_db))
        self.assertFalse((self.attempt / "published").exists())

    def test_second_worker_cannot_change_claimed_files_or_database(self):
        ready = multiprocessing.Event()
        release = multiprocessing.Event()
        worker = multiprocessing.Process(target=hold_before_import, args=(
            self.package, self.receipt, self.attempt, self.target_user, self.target_db,
            self.expected, ready, release))

        def snapshot():
            return {
                path.relative_to(self.attempt).as_posix(): path.read_bytes()
                for path in self.attempt.rglob("*") if path.is_file()
            }

        worker.start()
        try:
            self.assertTrue(ready.wait(15), "First worker did not stage restore files")
            self.assertTrue(worker.is_alive())
            original = snapshot()
            self.assertEqual(self.source_bytes, {
                name: integrity.digest(original["stage/" + name]) for name in self.source_bytes
            })
            self.assertEqual({"state": "staging", "automatic_retry": False}, self.state())

            # Use the real restore entry point, not restore(), whose test wrapper
            # checks SQL first. The claimant must refuse before any effects.
            with self.assertRaises(FileExistsError) as rejected:
                recovery.restore(self.package, self.receipt, recovery.TENANT, self.attempt,
                                 self.target_user, self.target_db,
                                 lambda: self.fail("Second worker verified the database"))
            self.assertEqual(self.attempt, Path(rejected.exception.filename))
            self.assertEqual(original, snapshot())
            self.assertFalse((self.attempt / "published").exists())
            self.assertEqual([], sql(self.target_user, "SHOW TABLES", self.target_db))

            release.set()
            worker.join(15)
            self.assertEqual(0, worker.exitcode)
        finally:
            release.set()
            if worker.is_alive():
                worker.kill()
                worker.join(5)
            if not worker.is_alive():
                worker.close()

        self.assertEqual(self.expected, rows(self.target_user, self.target_db))
        self.assertEqual("verified_synthetic_mariadb_fixture", self.state()["state"])
        self.assertEqual(self.source_bytes, {
            name: integrity.digest((self.attempt / "published" / name).read_bytes())
            for name in self.source_bytes
        })
        self.assertFalse((self.attempt / "stage").exists())

    def test_killed_after_database_commit_stays_uncertain_without_replay(self):
        parent, child = multiprocessing.Pipe()
        worker = multiprocessing.Process(target=kill_checkpoint, args=(
            self.package, self.receipt, self.attempt, self.target_user, self.target_db,
            self.expected, child))
        worker.start()
        try:
            self.assertTrue(parent.poll(20), "Importer did not reach commit checkpoint")
            self.assertTrue(parent.recv())
            worker.kill()
            worker.join(5)
            self.assertEqual(-signal.SIGKILL, worker.exitcode)
        finally:
            if worker.is_alive():
                worker.kill()
                worker.join()
            parent.close()
            child.close()
        self.assertEqual(self.expected, rows(self.target_user, self.target_db))
        self.assertEqual({"state": "staging", "automatic_retry": False}, self.state())
        self.assertFalse((self.attempt / "published").exists())
        with self.assertRaises(FileExistsError):
            recovery.restore(self.package, self.receipt, recovery.TENANT, self.attempt,
                             self.target_user, self.target_db, lambda: None)


if __name__ == "__main__":
    unittest.main(verbosity=2)
