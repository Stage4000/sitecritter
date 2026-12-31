"""Synthetic Harbor Notes migration with PHP, uploads, scheduled work and rollback."""

import json
from pathlib import Path
import secrets
import shutil
import sys
import unittest

sys.path.insert(0, str(Path(__file__).resolve().parent))
import CustomSiteMigrationRehearsalTest as harbor
sys.path.insert(0, str(harbor.ROOT / "tests/Support"))
from disposable_mariadb import disposable_mariadb


class MariaDbMigration(harbor.CustomSiteMigrationRehearsal):
    def test_mysql_site_update_and_reconciliation(self):
        with disposable_mariadb() as db:
            password = secrets.token_hex(24)
            db.sql(f"""
                CREATE DATABASE prior; CREATE DATABASE candidate; CREATE DATABASE reconciled;
                CREATE USER 'harbor'@'localhost' IDENTIFIED BY '{password}';
                CREATE DATABASE scheduler;
                CREATE TABLE scheduler.owner (id INT PRIMARY KEY, generation VARCHAR(16));
                INSERT INTO scheduler.owner VALUES (1,'prior');
                CREATE TABLE scheduler.runs (slot INT PRIMARY KEY, generation VARCHAR(16));
            """)
            db.sql("""
                CREATE TABLE topics(id INT PRIMARY KEY, title VARCHAR(50) UNIQUE) ENGINE=InnoDB;
                CREATE TABLE notes(id INT PRIMARY KEY, message VARCHAR(255) NOT NULL, topic_id INT DEFAULT 1,
                    FOREIGN KEY(topic_id) REFERENCES topics(id)) ENGINE=InnoDB;
                INSERT INTO topics VALUES (1,'Harbor');
                INSERT INTO notes(id,message) VALUES (1,'High tide at dawn.'),(2,'The pier reopened.');
            """, "prior")
            db.sql("GRANT SELECT ON prior.notes TO 'harbor'@'localhost';")
            prior = db.root / "prior"
            for source, target in harbor.MAPPINGS:
                if source.startswith("public/"):
                    harbor.copy_fixture(harbor.FIXTURE / "source", source, prior, target)
            upload = Path("public/uploads/notice.txt")
            (prior / upload).parent.mkdir()
            (prior / upload).write_bytes(b"First upload")
            original = harbor.digests(prior)
            notes = json.loads((harbor.FIXTURE / "source/database/notes.json").read_bytes())["rows"]

            def observe(site, rows, uploaded):
                environment = dict(self.process_env, HARBOR_MARIADB_SOCKET=str(db.socket),
                                   HARBOR_SCHEMA=site.name, HARBOR_PASS=password)
                result = self.observe_php(site, env=environment, extra_routes=("/uploads/notice.txt",))
                self.assert_public_contents(site, result, b"Harbor Notes is responding.\n", rows)
                self.assertEqual(result["/uploads/notice.txt"], uploaded)

            def checkpoint(site):
                # This fixture supports precisely two InnoDB base tables and no SQL-side tasks.
                tables = db.sql("SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES "
                                "WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME", site.name)
                if tables != "notes\tInnoDB\ntopics\tInnoDB" or any(
                    db.sql(f"SHOW {kind}", site.name) for kind in ("TRIGGERS", "EVENTS")
                ):
                    raise ValueError("Unsupported database dependency")
                return db.dump(site.name)

            def tick(generation, slot):
                # Synthetic cron invocation with a shared, durable owner and a unique time slot.
                return db.sql(f"""
                    INSERT INTO scheduler.runs SELECT {slot},generation FROM scheduler.owner
                    WHERE id=1 AND generation='{generation}' ON DUPLICATE KEY UPDATE slot=slot;
                    SELECT ROW_COUNT();
                """)

            observe(prior, notes, b"First upload")
            self.assertEqual("1", tick("prior", 1))
            db.sql("CREATE VIEW unsupported AS SELECT id FROM topics", "prior")
            with self.assertRaisesRegex(ValueError, "dependency"):
                checkpoint(prior)
            self.assertEqual("", db.sql("SHOW TABLES", "candidate"))
            db.sql("DROP VIEW unsupported", "prior")
            baseline = checkpoint(prior)
            candidate = shutil.copytree(prior, db.root / "candidate")
            db.sql(baseline, "candidate")
            db.sql("GRANT SELECT ON candidate.notes TO 'harbor'@'localhost';")
            self.assertEqual(original, harbor.digests(candidate))
            observe(candidate, notes, b"First upload")
            db.sql("UPDATE scheduler.owner SET generation='candidate' WHERE id=1")
            self.assertEqual("0", tick("prior", 2))
            self.assertEqual("1", tick("candidate", 2))
            self.assertEqual("0", tick("candidate", 2))

            # A customer edit and upload precede a bad code release.
            db.sql("INSERT INTO notes(id,message) VALUES(3,'New arrival')", "candidate")
            updated = [*notes, {"id": 3, "message": "New arrival"}]
            (candidate / upload).write_bytes(b"Corrected upload")
            observe(candidate, updated, b"Corrected upload")
            (candidate / "public/health.php").write_bytes(b"<?php echo 'maintenance';")
            health = self.observe_php(candidate, env=dict(self.process_env, HARBOR_MARIADB_SOCKET=str(db.socket),
                                      HARBOR_SCHEMA="candidate", HARBOR_PASS=password))
            self.assertEqual(b"maintenance", health["/health.php"])

            # Quiesce both simulated generations. Abort instead of overwriting divergent source data.
            db.sql("UPDATE scheduler.owner SET generation='paused' WHERE id=1")
            self.assertEqual("0", tick("candidate", 3))
            self.assertEqual(original, harbor.digests(prior))
            self.assertEqual(baseline, checkpoint(prior))
            restored = shutil.copytree(prior, db.root / "reconciled")
            shutil.copyfile(candidate / upload, restored / upload)
            db.sql(checkpoint(candidate), "reconciled")
            db.sql("GRANT SELECT ON reconciled.notes TO 'harbor'@'localhost';")
            self.assertEqual("1", db.sql("SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS "
                                         "WHERE CONSTRAINT_SCHEMA=DATABASE()", "reconciled"))
            observe(restored, updated, b"Corrected upload")
            observe(prior, notes, b"First upload")
            db.sql("UPDATE scheduler.owner SET generation='reconciled' WHERE id=1")
            self.assertEqual("0", tick("candidate", 3))
            self.assertEqual("0", tick("prior", 3))
            self.assertEqual("1", tick("reconciled", 3))
            self.assertEqual("1\tprior\n2\tcandidate\n3\treconciled",
                             db.sql("SELECT * FROM scheduler.runs ORDER BY slot"))


if __name__ == "__main__":
    unittest.main()
