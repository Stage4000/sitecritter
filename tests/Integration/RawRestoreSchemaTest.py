import os
from pathlib import Path
import subprocess
import sys
import unittest

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / "native"))
from preparation_broker import Refused, Target
import raw_restore_schema as schema


class ReceiptTest(unittest.TestCase):
    sample = b"root@localhost\tscdb2\t1\t0\t0\t0\t0\n"
    target = Target(2, 3, "/irrelevant-private-path")

    def test_refuses_foreign_same_bad_inputs_without_reading(self):
        for service, owner in ((2, 3), (1, 4), (True, 3), ("1", 3)):
            with self.assertRaisesRegex(Refused, "restore_schema_binding"):
                schema.verify(service, owner, self.target, lambda *args: self.fail("read"))
        for value in ("1;DROP", False, 0, 2**63):
            with self.assertRaisesRegex(Refused, "restore_schema_target"):
                schema.statement(value)

    def test_identity_and_visible_inventory_require_exact_rows(self):
        values = [
            self.sample.replace(b"root@", b"scsite_2@"), self.sample.replace(b"scdb2", b"scdb3"),
            self.sample.replace(b"\t1\t", b"\t0\t"), self.sample.replace(b"0\n", b"1\n"),
            self.sample + self.sample, self.sample[:-1], self.sample.decode(),
        ]
        for observed in values:
            reads = iter([self.sample, observed])
            with self.subTest(observed=observed), self.assertRaisesRegex(Refused, "restore_schema_unconfirmed"):
                schema.verify(1, 3, self.target, lambda *_: next(reads))
        def failed(*args):
            raise RuntimeError("private database diagnostic")

        with self.assertRaisesRegex(Refused, "^restore_schema_unavailable$"):
            schema.verify(1, 3, self.target, failed)
        result = schema.verify(1, 3, self.target, lambda *_: self.sample)
        self.assertFalse(result["restore_authorized"])
        self.assertNotEqual(result, schema.verify(4, 3, self.target, lambda *_: self.sample))


@unittest.skipUnless(os.getenv("SC_RESTORE_SCHEMA_FIXTURE") == "isolated-disposable", "requires disposable fixture")
class MariaDbReadbackTest(unittest.TestCase):
    def test_empty_schema_and_each_nonempty_inventory(self):
        socket = Path(os.environ["SC_RESTORE_SCHEMA_SOCKET"])
        standalone = socket.name == "m.sock" and socket.parent.name.startswith("sc-schema-native.")
        container = (Path("/.dockerenv").is_file() and socket.name == "fixture.sock" and socket.parent.name == "sql"
                     and socket.parent.parent.name.startswith("sc-fpm-recovery."))
        self.assertTrue(socket.is_absolute() and not socket.is_symlink() and socket.is_socket() and (standalone or container))
        base = ["mariadb", "--no-defaults", "--protocol=socket", "--socket=" + str(socket),
                "--batch", "--raw", "--skip-column-names", "--skip-reconnect", "--connect-timeout=2"]
        target = Target(2, 3, "/irrelevant-private-path")

        def run(sql, *, database=None, user="root", check=True):
            opts = [] if database is None else ["--database=" + database]
            return subprocess.run(base + opts + ["--user=" + user, "-e", sql],
                                  capture_output=True, check=check, timeout=5)

        def observe(user="root"):
            return schema.verify(1, 3, target, lambda db, sql: run(sql, database=db, user=user).stdout)

        self.assertNotEqual(0, run("SELECT 1", database="scdb2", check=False).returncode)
        run("CREATE DATABASE scdb2; CREATE DATABASE scdb3; CREATE TABLE scdb3.foreign_rows(id INT); "
            "CREATE USER 'scsite_2'@'localhost'; GRANT SELECT ON scdb2.* TO 'scsite_2'@'localhost'")
        self.assertFalse(observe()["restore_authorized"])
        with self.assertRaisesRegex(Refused, "restore_schema_unconfirmed"):
            observe("scsite_2")
        for create, remove in (
            ("CREATE TABLE t(id INT)", "DROP TABLE t"),
            ("CREATE VIEW v AS SELECT 1 AS id", "DROP VIEW v"),
            ("CREATE SEQUENCE seq", "DROP SEQUENCE seq"),
            ("CREATE PROCEDURE p() SELECT 1", "DROP PROCEDURE p"),
            ("CREATE EVENT e ON SCHEDULE AT CURRENT_TIMESTAMP + INTERVAL 1 HOUR DO SELECT 1", "DROP EVENT e"),
        ):
            with self.subTest(sql=create):
                run(create, database="scdb2")
                with self.assertRaisesRegex(Refused, "restore_schema_unconfirmed"):
                    observe()
                run(remove, database="scdb2")
                self.assertFalse(observe()["restore_authorized"])
        run("CREATE TABLE t(id INT); CREATE TRIGGER tr BEFORE INSERT ON t FOR EACH ROW SET NEW.id = 1", database="scdb2")
        _, _, _, tables, _, _, triggers = run(schema.statement(2), database="scdb2").stdout.strip().split(b"\t")
        self.assertEqual((b"1", b"1"), (tables, triggers))
        with self.assertRaisesRegex(Refused, "restore_schema_unconfirmed"):
            observe()


if __name__ == "__main__":
    unittest.main()
