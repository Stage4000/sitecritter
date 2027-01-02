"""Synthetic combined limits. No live tenant, broker, provider or network listener."""

import base64
import hashlib
import json
import os
from pathlib import Path
import subprocess
import sys
import unittest

ROOT = Path(__file__).resolve().parents[2]
sys.path[:0] = [str(ROOT / "native"), str(ROOT / "tests/Support")]
from disposable_mariadb import disposable_mariadb
import raw_restore_file_review as review
import raw_site_recovery_database as database
import raw_site_recovery_files as files


class Capacity(unittest.TestCase):
    def test_private_schema_query_observes_excluded_objects(self):
        with disposable_mariadb() as db:
            db.sql("CREATE DATABASE scdb311; CREATE TABLE scdb311.notes (id INT PRIMARY KEY) ENGINE=InnoDB;")
            query = database._scope_statement(311)
            def snapshot():
                return db.sql(query, "scdb311").splitlines()
            # Exercise the actual SQL under our disposable administrator, without
            # claiming the production broker's root identity or transport.
            before = snapshot()
            self.assertEqual([f"{db.user}@localhost\tscdb311\t0\t0\t0",
                              "6E6F746573\tBASE TABLE\tInnoDB"], before)
            db.sql("""CREATE TRIGGER mark BEFORE INSERT ON notes FOR EACH ROW SET NEW.id=NEW.id;
                      CREATE PROCEDURE demo() SELECT 1;
                      CREATE EVENT later ON SCHEDULE AT CURRENT_TIMESTAMP + INTERVAL 1 DAY DISABLE DO SELECT 1;
                      CREATE VIEW published AS SELECT id FROM notes;""", "scdb311")
            after = snapshot()
            self.assertTrue(after[0].endswith("\t1\t1\t1"))
            self.assertIn("7075626C6973686564\tVIEW\t-", after)

    def test_combined_capture_store_and_restore_at_limits(self):
        with disposable_mariadb() as db:
            root = db.root
            site = root / "source"
            site.mkdir(mode=0o700)
            folder = site
            for _ in range(files.MAX_DEPTH):
                folder /= "layer"
                folder.mkdir(mode=0o700)
            for i in range(files.MAX_ENTRIES - files.MAX_DEPTH - 1):
                (folder / f"asset-{i}.txt").touch(mode=0o600)
            upload = folder / "photo.bin"
            upload.write_bytes(bytes(range(256)) * (files.MAX_BYTES // 256))
            upload.chmod(0o600)
            fd = os.open(site, os.O_RDONLY | os.O_DIRECTORY)
            try:
                def capture():
                    # This tests the same stable traversal under the runner's UID.
                    # The native worker must separately bind the real tenant identity.
                    stat = os.fstat(fd)
                    return files._capture_stable(fd, stat, stat.st_uid, stat.st_gid)
                entries = capture()
                self.assertEqual(files.MAX_ENTRIES, len(entries))
                extra = folder / "extra"
                extra.touch(mode=0o600)
                with self.assertRaisesRegex(files.CaptureRefused, 'capture_limit'):
                    capture()
                extra.unlink()
                with upload.open("ab") as stream:
                    stream.write(b"x")
                with self.assertRaisesRegex(files.CaptureRefused, 'capture_limit'):
                    capture()
            finally:
                os.close(fd)

            archive = json.dumps(dict(version=1, scope="raw_site_public_files_only", service_id=311,
                                      customer_id=71, entries=entries), sort_keys=True, separators=(',', ':')).encode()
            (root / "files.json").write_bytes(archive)
            (root / "store").mkdir(mode=0o700)
            db.sql("CREATE DATABASE scdb311; CREATE DATABASE restored;")
            db.sql("".join(f"CREATE TABLE t{i}(id INT PRIMARY KEY) ENGINE=InnoDB;"
                           for i in range(database.MAX_TABLES)) + "INSERT INTO t0 VALUES (17);", "scdb311")
            dump = db.dump("scdb311")
            # Pad a real fixture dump with an inert SQL comment to exercise the exact byte ceiling.
            dump += b"\n-- " + b"x" * (database.MAX_DUMP - len(dump) - 5) + b"\n"
            self.assertEqual(database.MAX_DUMP, len(dump))
            (root / "tables.sql").write_bytes(dump)
            output = subprocess.check_output(["php", "-d", "memory_limit=384M",
                                              ROOT / "tests/Support/RawBackupCapacity.php"],
                                             cwd=root, env=db.env, timeout=90)
            counts = json.loads(output)
            self.assertEqual(files.MAX_ENTRIES, counts["entries"])
            self.assertEqual(database.MAX_DUMP, counts["sql_bytes"])
            self.assertLessEqual(counts["stored_bytes"], 28 * 1024 * 1024)
            recovered = (root / "recovered.json").read_bytes()
            result = review.review(recovered, hashlib.sha256(archive).hexdigest(), service_id=311, customer_id=71)
            self.assertEqual(files.MAX_BYTES, result["source_bytes"])
            self.assertEqual(files.MAX_ENTRIES - files.MAX_DEPTH, result["file_count"])
            self.assertEqual(files.MAX_DEPTH, result["directory_count"])
            self.assertFalse(result["restore_authorized"])
            image = next(e for e in json.loads(recovered)["entries"] if e["path"].endswith("/photo.bin"))
            self.assertEqual(bytes(range(256)) * (files.MAX_BYTES // 256), base64.b64decode(image["contents_b64"]))
            restored = (root / "recovered.sql").read_bytes()
            self.assertEqual(dump, restored)
            # Only the locally generated synthetic dump is ever submitted to the disposable server.
            db.sql(restored, "restored")
            self.assertEqual(database.MAX_TABLES, len(db.sql("SHOW TABLES", "restored").splitlines()))
            self.assertEqual("17", db.sql("SELECT id FROM t0", "restored"))
            print(json.dumps(counts))


if __name__ == "__main__":
    unittest.main()
