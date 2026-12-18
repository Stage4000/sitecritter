"""Synthetic-only recovery components. Never imported by application workers."""
import hashlib
import io
import json
import os
from pathlib import Path
import platform
import sqlite3
import stat
import time
import zipfile

FORMAT = "sitecritter-synthetic-custom-site-v1"
TENANT = "synthetic-tenant-a"
MAX_BYTES = 2 * 1024 * 1024
FILES = {"index.html", "assets/site.css", "uploads/logo.svg", "site.sqlite3"}
COVERAGE = {
    "custom_files": "synthetic fixture only",
    "uploaded_assets": "synthetic fixture only",
    "application_database": "SQLite fixture only",
    "mailboxes": "unsupported",
    "builder_metadata": "not included",
    "mysql_mariadb": "not tested",
    "provider_configuration_and_secrets": "not included",
}

def encoded(value):
    return (json.dumps(value, sort_keys=True, indent=2) + "\n").encode()

def digest(data):
    return {"sha256": hashlib.sha256(data).hexdigest(), "size_bytes": len(data)}

def read_regular(path):
    # No archive extraction, links, special files or unbounded reads.
    fd = os.open(path, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
    with os.fdopen(fd, "rb") as stream:
        info = os.fstat(stream.fileno())
        if not stat.S_ISREG(info.st_mode) or info.st_size > MAX_BYTES:
            raise ValueError("Not a bounded regular file")
        data = stream.read(MAX_BYTES + 1)
    if len(data) > MAX_BYTES:
        raise ValueError("File too large")
    return data

def check(data, expected):
    if digest(data) != expected:
        raise ValueError("Checksum or length mismatch")

def make_fixture(root):
    """Only the test creates this stopped, synthetic source. No live-site input."""
    root.mkdir(mode=0o700)
    (root / "assets").mkdir()
    (root / "uploads").mkdir()
    (root / "index.html").write_text(
        '<!doctype html><link rel="stylesheet" href="/assets/site.css">'
        '<h1>Synthetic custom site</h1><img src="/uploads/logo.svg">')
    (root / "assets/site.css").write_text("h1 { color: #123456; }\n")
    (root / "uploads/logo.svg").write_text(
        '<svg xmlns="http://www.w3.org/2000/svg"><title>Synthetic logo</title></svg>\n')
    with sqlite3.connect(root / "site.sqlite3") as db:
        db.executescript("CREATE TABLE pages(tenant TEXT, route TEXT, body TEXT);"
                         "CREATE TABLE checkpoint(sequence INTEGER);")
        db.executemany("INSERT INTO pages VALUES (?, ?, ?)", [
            (TENANT, "/catalog", "Synthetic catalog at checkpoint 1"),
            ("synthetic-tenant-b", "/private", "Other tenant sentinel")])
        db.execute("INSERT INTO checkpoint VALUES (1)")
    return time.time_ns()

def database_rows(root):
    with sqlite3.connect((root / "site.sqlite3").as_uri() + "?mode=ro", uri=True) as db:
        if db.execute("PRAGMA integrity_check").fetchone() != ("ok",):
            raise ValueError("Database integrity failed")
        return {"schema": db.execute("SELECT sql FROM sqlite_master WHERE type=\'table\' ORDER BY name").fetchall(),
                "rows": db.execute("SELECT * FROM pages ORDER BY tenant, route").fetchall(),
                "checkpoint": db.execute("SELECT * FROM checkpoint").fetchall()}

def route(root, tenant, path):
    """Read-only fixture application contract; never executes restored code."""
    if tenant != TENANT:
        return 404, b""
    static = {"/": "index.html", "/assets/site.css": "assets/site.css",
              "/uploads/logo.svg": "uploads/logo.svg"}
    if path in static:
        return 200, read_regular(root / static[path])
    with sqlite3.connect((root / "site.sqlite3").as_uri() + "?mode=ro", uri=True) as db:
        row = db.execute("SELECT body FROM pages WHERE tenant=? AND route=?",
                         (tenant, path)).fetchone()
    return (200, row[0].encode()) if row else (404, b"")

def observe(root):
    return {
        "files": {name: digest(read_regular(root / name)) for name in sorted(FILES - {"site.sqlite3"})},
        "database_rows": database_rows(root),
        "routes": {(tenant, path): route(root, tenant, path)
                   for tenant in [TENANT, "synthetic-tenant-b"]
                   for path in ["/", "/catalog", "/private", "/assets/site.css",
                                "/uploads/logo.svg", "/site.sqlite3", "/missing"]},
    }

def backup(source, package, checkpoint_ns):
    """Quiescent fixture only: files must remain stopped throughout capture."""
    started = time.perf_counter_ns()
    before = observe(source)
    package.mkdir(mode=0o700)  # Exclusive: never replaces an earlier package.
    payloads = {name: read_regular(source / name) for name in sorted(FILES)}
    # SQLite backup API produces a consistent database image; no SQL dump execution.
    with sqlite3.connect((source / "site.sqlite3").as_uri() + "?mode=ro", uri=True) as src:
        with sqlite3.connect(package / "database-stage.sqlite3") as dest:
            src.backup(dest)
    payloads["site.sqlite3"] = read_regular(package / "database-stage.sqlite3")
    (package / "database-stage.sqlite3").unlink()  # Only our own staging artifact.
    if observe(source) != before:
        raise ValueError("Source changed during quiescent capture")
    buffer = io.BytesIO()
    with zipfile.ZipFile(buffer, "w", compression=zipfile.ZIP_STORED) as archive:
        for name, data in payloads.items():
            archive.writestr(name, data)
    archive_bytes = buffer.getvalue()
    manifest = {
        "format": FORMAT, "tenant": TENANT, "state": "fixture_archive_verified",
        "versions": {"fixture_application": 1, "database_schema": 1,
                     "python": platform.python_version(), "sqlite": sqlite3.sqlite_version},
        "coverage": COVERAGE,
        "retention": "test workspace lifetime only; production policy unchanged",
        "consistency": "stopped synthetic files plus SQLite backup API; no live writes",
        "checkpoint_sequence": 1, "checkpoint_unix_ns": checkpoint_ns,
        "captured_unix_ns": time.time_ns(),
        "files": {name: digest(data) for name, data in sorted(payloads.items())},
        "archive": digest(archive_bytes),
    }
    if len(archive_bytes) > MAX_BYTES:
        raise ValueError("Archive too large")
    (package / "payload.zip").write_bytes(archive_bytes)
    manifest_bytes = encoded(manifest)
    (package / "manifest.json").write_bytes(manifest_bytes)
    # Returned receipt is trusted out-of-band fixture metadata, not an archive claim.
    receipt = digest(manifest_bytes)
    check(read_regular(package / "payload.zip"), manifest["archive"])
    return receipt, (time.perf_counter_ns() - started) / 1e9

def restore(package, attempts, attempt, expected_tenant, receipt, expected, checkpoint=None):
    """Only creates a new child of the caller's disposable attempts directory.

    An existing attempt is never resumed or overwritten, including after SIGKILL.
    Staging is private and is not served. A complete tree is published only after
    byte, database and route verification. No production admission is bypassed:
    this fixture has no application queue, provider or runtime integration.
    """
    if expected_tenant != TENANT or not attempt.isalnum():
        raise ValueError("Invalid fixture tenant or attempt")
    if attempts.is_symlink() or not attempts.is_dir():
        raise ValueError("Attempts root must be a real disposable directory")
    started = time.perf_counter_ns()
    run = attempts / attempt
    run.mkdir(mode=0o700)  # Atomic reservation, so same attempt cannot execute twice.
    (run / "state.json").write_bytes(encoded({"state": "staging", "automatic_retry": False}))
    try:
        manifest_bytes = read_regular(package / "manifest.json")
        check(manifest_bytes, receipt)
        manifest = json.loads(manifest_bytes)
        if (manifest["format"] != FORMAT or manifest["tenant"] != expected_tenant
                or manifest["coverage"] != COVERAGE
                or manifest["versions"]["fixture_application"] != 1
                or manifest["versions"]["database_schema"] != 1
                or manifest["checkpoint_sequence"] != 1
                or set(manifest["files"]) != FILES):
            raise ValueError("Unsupported manifest or tenant")
        payload = read_regular(package / "payload.zip")
        check(payload, manifest["archive"])
        stage = run / "stage"
        stage.mkdir(mode=0o700)
        with zipfile.ZipFile(io.BytesIO(payload)) as archive:
            entries = archive.infolist()
            if len(entries) != len(FILES) or {e.filename for e in entries} != FILES:
                raise ValueError("Unexpected, duplicate or missing archive entry")
            for entry in entries:
                mode = entry.external_attr >> 16
                if (entry.file_size > MAX_BYTES or entry.compress_type != zipfile.ZIP_STORED
                        or (stat.S_IFMT(mode) not in (0, stat.S_IFREG))):
                    raise ValueError("Unsupported archive entry")
                data = archive.read(entry)
                check(data, manifest["files"][entry.filename])
                output = stage / entry.filename  # Exact allowlist, never extractall.
                output.parent.mkdir(mode=0o700, parents=True, exist_ok=True)
                with output.open("xb") as stream:
                    stream.write(data)
                if checkpoint:
                    checkpoint("file", run)
        if observe(stage) != expected:
            raise ValueError("Restored application verification failed")
        if checkpoint:
            checkpoint("verified", run)
        stage.rename(run / "published")
        if checkpoint:
            checkpoint("published", run)
        elapsed = (time.perf_counter_ns() - started) / 1e9
        result = {"state": "verified_synthetic_fixture", "automatic_retry": False,
                  "restore_seconds": elapsed, "mailboxes": "unsupported",
                  "checkpoint_sequence": 1,
                  "recovery_boundary": "Captured checkpoint only; post-capture commits are not included.",
                  "captured_unix_ns": manifest["captured_unix_ns"],
                  "checkpoint_unix_ns": manifest["checkpoint_unix_ns"]}
        temporary = run / "state.tmp"
        temporary.write_bytes(encoded(result))
        temporary.replace(run / "state.json")
        return result
    except Exception:
        (run / "state.json").write_bytes(encoded(
            {"state": "failed_requires_inspection", "automatic_retry": False}))
        raise
