"""Disposable MariaDB recovery mechanics; no application worker imports this."""
import io
import json
import os
from pathlib import Path
import re
import subprocess
import time
import zipfile

import synthetic_recovery as integrity

FORMAT = "sitecritter-synthetic-mariadb-v1"
FILES = {"router.php", "home.html", "assets/site.css", "uploads/logo.svg", "database.sql"}
TENANT = "synthetic-mariadb-a"
COVERAGE = {"custom_php_files": "synthetic fixture", "uploaded_assets": "synthetic fixture",
            "application_database": "MariaDB logical dump", "mailboxes": "unsupported",
            "native_apache_fpm": "not tested", "production": "not established"}


def command(args, credentials, payload=None):
    # Ephemeral synthetic passwords only, never arguments or captured diagnostics.
    env = dict(os.environ, MYSQL_PWD=credentials["password"])
    result = subprocess.run(args, input=payload, stdout=subprocess.PIPE,
                            stderr=subprocess.PIPE, env=env, timeout=20)
    if result.returncode:
        raise RuntimeError("Synthetic MariaDB client refused operation")
    return result.stdout


def client_args(binary, credentials, database):
    if re.fullmatch(r"sc_recovery_[a-f0-9]{12}_[a-z0-9]+", database) is None:
        raise ValueError("Not a generated disposable recovery database")
    return [binary, "--protocol=tcp", "--host=127.0.0.1", "--port=3307",
            "--user=" + credentials["user"], database]


def capture(source, package, credentials, database, versions, checkpoint_ns):
    started = time.perf_counter_ns()
    package.mkdir(mode=0o700)
    payloads = {n: integrity.read_regular(source / n) for n in FILES - {"database.sql"}}
    args = client_args("mariadb-dump", credentials, database)
    # All fixture tables are InnoDB and source writes are stopped during capture.
    payloads["database.sql"] = command(args[:-1] + [
        "--single-transaction", "--skip-lock-tables", "--skip-add-locks",
        "--skip-comments", "--skip-add-drop-table", "--skip-disable-keys",
        "--skip-triggers", "--no-tablespaces", "--hex-blob", args[-1]], credentials)
    buffer = io.BytesIO()
    with zipfile.ZipFile(buffer, "w", compression=zipfile.ZIP_STORED) as archive:
        for name, data in sorted(payloads.items()):
            archive.writestr(name, data)
    payload = buffer.getvalue()
    if len(payload) > integrity.MAX_BYTES:
        raise ValueError("Fixture archive exceeds bound")
    manifest = {"format": FORMAT, "tenant": TENANT, "coverage": COVERAGE,
                "fixture_schema_version": 1, "versions": versions,
                "checkpoint_sequence": 1, "checkpoint_unix_ns": checkpoint_ns,
                "capture_unix_ns": time.time_ns(),
                "consistency": "stopped synthetic files; InnoDB single-transaction dump",
                "retention": "disposable test workspace; production policy unchanged",
                "files": {n: integrity.digest(d) for n, d in sorted(payloads.items())},
                "archive": integrity.digest(payload)}
    (package / "payload.zip").write_bytes(payload)
    manifest_bytes = integrity.encoded(manifest)
    (package / "manifest.json").write_bytes(manifest_bytes)
    return integrity.digest(manifest_bytes), (time.perf_counter_ns() - started) / 1e9


def verify_package(package, receipt, tenant):
    raw = integrity.read_regular(package / "manifest.json")
    integrity.check(raw, receipt)
    manifest = json.loads(raw)
    if (tenant != TENANT or manifest["tenant"] != tenant or manifest["format"] != FORMAT
            or manifest["fixture_schema_version"] != 1 or manifest["coverage"] != COVERAGE
            or set(manifest["files"]) != FILES):
        raise ValueError("Unsupported recovery manifest or tenant")
    payload = integrity.read_regular(package / "payload.zip")
    integrity.check(payload, manifest["archive"])
    result = {}
    with zipfile.ZipFile(io.BytesIO(payload)) as archive:
        entries = archive.infolist()
        if len(entries) != len(FILES) or {e.filename for e in entries} != FILES:
            raise ValueError("Missing, duplicate or unexpected archive members")
        for entry in entries:
            if (entry.compress_type != zipfile.ZIP_STORED or entry.file_size > integrity.MAX_BYTES
                    or (entry.external_attr >> 16) & 0o170000 not in (0, 0o100000)):
                raise ValueError("Unsupported archive member")
            data = archive.read(entry)
            integrity.check(data, manifest["files"][entry.filename])
            result[entry.filename] = data
    return manifest, result


def restore(package, receipt, tenant, attempt_root, credentials, database, verify_db, checkpoint=None):
    """Database is a trusted newly-created test target, NEVER taken from archive."""
    started = time.perf_counter_ns()
    # Reserve before any import; a previous interrupted attempt is never resumed.
    attempt_root.mkdir(mode=0o700)
    state_path = attempt_root / "state.json"
    state_path.write_bytes(integrity.encoded({"state": "staging", "automatic_retry": False}))
    try:
        manifest, payloads = verify_package(package, receipt, tenant)
        args = client_args("mariadb", credentials, database)
        existing = command(args[:-1] + ["--batch", "--skip-column-names", "-e", "SHOW TABLES", args[-1]], credentials)
        if existing.strip():
            raise ValueError("Restore target is not empty; inspect rather than replay")
        stage = attempt_root / "stage"
        stage.mkdir(mode=0o700)
        for name, data in payloads.items():
            if name == "database.sql":
                continue  # SQL is never in the public document root.
            dest = stage / name
            dest.parent.mkdir(mode=0o700, parents=True, exist_ok=True)
            with dest.open("xb") as output:
                output.write(data)
        if checkpoint:
            checkpoint("files_staged")
        command(client_args("mariadb", credentials, database), credentials, payloads["database.sql"])
        if checkpoint:
            checkpoint("database_imported")
        verify_db()
        for name, data in payloads.items():
            if name != "database.sql":
                integrity.check(integrity.read_regular(stage / name), integrity.digest(data))
        stage.rename(attempt_root / "published")
        if checkpoint:
            checkpoint("published")
        result = {"state": "verified_synthetic_mariadb_fixture", "automatic_retry": False,
                  "restore_seconds": (time.perf_counter_ns() - started) / 1e9,
                  "checkpoint_sequence": manifest["checkpoint_sequence"],
                  "mailboxes": "unsupported",
                  "recovery_boundary": "Captured checkpoint only; post-capture commits are not included."}
        temporary = attempt_root / "state.tmp"
        temporary.write_bytes(integrity.encoded(result))
        temporary.replace(state_path)
        return result
    except Exception:
        state_path.write_bytes(integrity.encoded(
            {"state": "failed_requires_inspection", "automatic_retry": False}))
        raise
