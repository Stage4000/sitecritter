"""Rehearse two pinned, trusted release artifacts on an isolated socket-only MariaDB."""

import argparse
import hashlib
import json
from pathlib import Path
import shutil
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / "tests/Support"))
from disposable_mariadb import disposable_mariadb


def require(condition, message):
    if not condition:
        raise RuntimeError(message)


def extract(pin, destination):
    archive, revision, digest = pin
    subprocess.run([sys.executable, "-ISB", ROOT / "install/ubuntu-24.04/release-artifact.py",
                    "extract", "--archive", str(Path(archive).resolve()), "--commit", revision,
                    "--sha256", digest, "--destination", destination], check=True, timeout=120)
    return destination


def rehearse(previous, candidate):
    with disposable_mariadb() as db:
        old = extract(previous, db.root / "rollback")
        new = extract(candidate, db.root / "candidate")
        db.sql("CREATE DATABASE fixture; CREATE DATABASE recovered;")
        worker = old / "bin/worker.php"
        digest = hashlib.sha256(worker.read_bytes()).hexdigest()
        preflight = ("worker-queue-compatibility.php", worker, f"--expect-sha256={digest}")

        def run(root, database, script, *args, expected=0):
            result = subprocess.run(["php", "-d", f"session.save_path={db.root}", root / "bin" / script, *args],
                                    cwd=root, env=db.environment(database), capture_output=True, timeout=180)
            require(result.returncode == expected, f"{script} exited {result.returncode}, expected {expected}")
            return result.stdout.decode() + result.stderr.decode()

        def snapshot(database):
            return [db.sql(query, database) for query in (
                "SELECT * FROM migrations ORDER BY id",
                "SELECT * FROM customers ORDER BY id",
                "SELECT * FROM customer_raw_hosting_access ORDER BY customer_id",
                "SELECT * FROM jobs ORDER BY id", "SELECT * FROM job_attempts ORDER BY id",
            )]

        run(old, "fixture", "migrate.php")
        before = json.loads(run(old, "fixture", "migration-status.php"))
        require(before["status"] == "current", "Prior ledger is incomplete.")
        db.sql("""
            INSERT INTO customers (id,name,billing_email,raw_hosting_approval_revision,created_at,updated_at)
            VALUES (1,'Fixture','fixture@example.invalid',3,NOW(),NOW()),(2,'Ordinary','ordinary@example.invalid',0,NOW(),NOW());
            INSERT INTO customer_raw_hosting_access (customer_id,approved_at) VALUES (1,NOW());
            INSERT INTO jobs (type,status,payload_json,available_at,created_at,updated_at)
            VALUES ('billing.renewal_sweep','queued','{}',NOW(),NOW(),NOW());
        """, "fixture")
        original = snapshot("fixture")
        require("104_raw_hosting_approval_revision.sql" in original[0], "Missing approval revision.")
        require(json.loads(run(new, "fixture", *preflight))["compatible"], "Incompatible rollback worker.")
        require(snapshot("fixture") == original, "Queue inspection changed state.")
        backup = db.dump("fixture")
        run(new, "fixture", "migrate.php")
        after = json.loads(run(new, "fixture", "migration-status.php"))
        require(after["status"] == "current", "Candidate migration ledger is incomplete.")
        # Fault injection belongs only in a disposable copy of the extracted candidate.
        fault = shutil.copytree(new, db.root / "failure")
        partial = fault / "migrations/999_fixture_partial.sql"
        with partial.open("x") as f:
            f.write("CREATE TABLE partial_ddl(id INT); UPDATE customers SET name='changed'; "
                    "INSERT INTO missing_fixture_table VALUES (1);")
        result = run(fault, "fixture", "migrate.php", expected=1)
        require(partial.name in result and db.sql("SHOW TABLES LIKE 'partial_ddl'", "fixture") == "partial_ddl"
                and snapshot("fixture")[1] != original[1], "Expected partially committed fixture migration.")
        status = json.loads(run(fault, "fixture", "migration-status.php", expected=3))
        require([r["name"] for r in status["pending"]] == [partial.name], "Incorrect failed ledger.")
        db.sql(backup, "recovered")
        require(snapshot("recovered") == original, "Recovered data, approvals, attempts or ledger changed.")
        require(not db.sql("SHOW TABLES LIKE 'partial_ddl'", "recovered"), "Partial DDL survived recovery.")
        require(json.loads(run(old, "recovered", "migration-status.php")) == before, "Wrong rollback ledger.")
        require(json.loads(run(new, "recovered", *preflight))["compatible"], "Restored queue is incompatible.")
        run(old, "recovered", "worker.php", "--once")
        require("No queued jobs" in run(old, "recovered", "worker.php", "--once"), "Duplicate queued work.")
        require(db.sql("SELECT status,attempts FROM jobs", "recovered") == "completed\t1"
                and db.sql("SELECT status FROM job_attempts", "recovered") == "completed", "Attempt mismatch.")
        require(snapshot("recovered")[:3] == original[:3], "Worker changed preserved data.")
        print(json.dumps({"previous": previous[1], "candidate": candidate[1], "worker_sha256": digest,
                          "previous_migrations": before["applied_count"], "candidate_migrations": after["applied_count"],
                          "partial_ddl_recovered": True, "approval_rows_preserved": True, "completed_attempts": 1}))


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    for name in ("previous", "candidate"):
        parser.add_argument("--" + name, required=True, nargs=3, metavar=("ARCHIVE", "COMMIT", "SHA256"))
    args = parser.parse_args()
    rehearse(args.previous, args.candidate)
