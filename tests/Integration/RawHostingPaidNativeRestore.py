#!/usr/bin/env python3
"""Restore a bounded paid native fixture to another disposable tenant target."""

import base64
from contextlib import ExitStack
import hashlib
import json
import os
from pathlib import Path
import sys
import tempfile

sys.dont_write_bytecode = True
from RawHostingPaidNativeComponent import billing
import TenantPhpDatabaseAcceptance as native

ROOT = Path(__file__).resolve().parents[2]
sql = native.sql
ASSET = b"/* exact synthetic uploaded asset */\n:root { color: #1b475a; }\n"
ASSET_NAME = "fixture-asset.css"
RESTORE_HOST = "www.fixture-recovered.invalid"
MAX_SNAPSHOT_BYTES = 65536


def payload(target, port):
    public = Path(target.runtime.base) / "public"
    files = {}
    for name in ("index.php", ASSET_NAME):
        source = public / name
        sql.require(source.is_file() and not source.is_symlink(), "Only fixed native fixture files can be captured")
        content = source.read_bytes()
        sql.require(0 < len(content) <= 8192, "Unexpected fixture file size")
        files[name] = base64.b64encode(content).decode("ascii")
    sql.require(native.request(port, native.HOSTS[0], path="/" + ASSET_NAME) == (200, ASSET),
                "The paid-mode source fixture did not serve the exact captured asset")
    account, schema = sql.account_and_schema(target)
    proof = sql.socket_client(sql.relay.endpoint(target), account, f"SELECT value FROM `{schema}`.marker ORDER BY value",
                              uid=target.uid).stdout.splitlines()
    sql.require(proof == ["own write", f"tenant {target.service_id}", "written by PHP"],
                "Capture did not read the actual paid fixture's application rows")
    return json.dumps({"format": 1, "service": target.service_id, "customer": target.customer_id,
                       "files": files, "rows": proof}, sort_keys=True, separators=(",", ":")).encode("utf-8")


def verify(raw, receipt, source):
    sql.require(len(raw) <= MAX_SNAPSHOT_BYTES and hashlib.sha256(raw).hexdigest() == receipt,
                "Native fixture archive does not match its capture receipt")
    data = json.loads(raw)
    sql.require(set(data) == {"format", "service", "customer", "files", "rows"} and data["format"] == 1
                and (data["service"], data["customer"]) == (source.service_id, source.customer_id),
                "Native fixture archive is not the captured paid service")
    sql.require(set(data["files"]) == {"index.php", ASSET_NAME}, "Unexpected archive member")
    files = {name: base64.b64decode(value, validate=True) for name, value in data["files"].items()}
    sql.require(all(0 < len(content) <= 8192 for content in files.values()), "Malformed archive file")
    sql.require(data["rows"] == ["own write", f"tenant {source.service_id}", "written by PHP"],
                "Malformed archived fixture rows")
    return files, data["rows"]


def assert_fresh(target):
    sql.own_rows(target, [])
    sql.require(not (Path(target.runtime.base) / "public").exists(), "Restore destination already has public files")


def restore_rows(target, rows):
    _, schema = sql.account_and_schema(target)
    # Only a fixed fixture schema is selected; contents are encoded as hexadecimal SQL data.
    values = ",".join(f"(CONVERT(UNHEX('{value.encode('utf-8').hex()}') USING utf8mb4))" for value in rows)
    sql.backend(f"START TRANSACTION; INSERT INTO `{schema}`.marker(value) VALUES {values}; COMMIT;")


def rehearse(identities, datadir):
    source, neighbor, target = identities
    sql.require(source.customer_id == target.customer_id and source.service_id != target.service_id
                and source.uid != target.uid and source.runtime.base != target.runtime.base,
                "Restore must be a new native identity for the same synthetic owner")
    receipt = billing(dict(operation="begin", service_id=source.service_id, customer_id=source.customer_id))
    sql.require((receipt["service_id"], receipt["customer_id"]) == (source.service_id, source.customer_id),
                "Paid claim does not identify the captured native source")
    index = (ROOT / "tests/Fixtures/TenantPhpDatabase/index.php").read_bytes()
    with tempfile.TemporaryDirectory(prefix="sc-paid-native-fixture-snapshot-") as scratch:
        snapshot = Path(scratch) / "paid-fixture.json"
        expected = None

        def capture(targets, port):
            nonlocal expected
            sql.require(targets[0].service_id == source.service_id, "Backup capture target changed")
            raw = payload(targets[0], port)
            expected = hashlib.sha256(raw).hexdigest()
            snapshot.write_bytes(raw)

        native.rehearse((source, neighbor), datadir,
                        public_files={source.service_id: {"index.php": index, ASSET_NAME: ASSET}},
                        after_serving=capture)
        sql.require(isinstance(expected, str), "Native serving never reached the backup checkpoint")
        raw = snapshot.read_bytes()
        assert_fresh(target)
        try:
            verify(raw + b"\n", expected, source)
        except RuntimeError as error:
            sql.require(str(error) == "Native fixture archive does not match its capture receipt",
                        "Modified archive did not fail at integrity verification")
        else:
            raise RuntimeError("Modified archive was accepted")
        assert_fresh(target)
        files, rows = verify(raw, expected, source)
        restore_rows(target, rows)
        sql.own_rows(target, rows)
        sql.own_rows(source, rows)
        print("[PASS] Captured the paid native fixture; changed bytes refused before a new target was written.", flush=True)

        pair = native.database_targets((target, neighbor))
        with ExitStack() as resources:
            native.stage_fpm(resources, pair, public_files={target.service_id: files})
            with native.apache_fixture(pair, hosts=(RESTORE_HOST, native.HOSTS[1])) as (port, _):
                native.assert_site(pair[0], native.request(port, RESTORE_HOST), rows)
                sql.require(native.request(port, RESTORE_HOST, path="/" + ASSET_NAME) == (200, ASSET),
                            "Restored native target did not serve the exact captured asset")
                sql.require(native.request(port, native.HOSTS[0])[0] == 403,
                            "Original hostname was admitted on the distinct restored target")
                native.assert_site(pair[1], native.request(port, native.HOSTS[1]),
                                   ["own write", f"tenant {neighbor.service_id}", "written by PHP"])
                native.assert_site(pair[0], native.request(port, RESTORE_HOST, "POST"), [*rows, "written by PHP"])
                sql.own_rows(source, rows)
                sql.own_rows(neighbor, ["own write", f"tenant {neighbor.service_id}", "written by PHP"])
        sql.require(billing({**receipt, "operation": "verify"}) ==
                    {"paid_claim_held": True, "first_coverage_rows": 0},
                    "Disposable native recovery must not activate billing")
        print("SC_PAID_NATIVE_SEPARATE_RESTORE_OK", flush=True)
        print("FIXTURE ONLY: no app restore action, trusted frontend activation, first billing coverage, or production deployment.",
              flush=True)


if __name__ == "__main__":
    sql.require(os.geteuid() == 0 and os.environ.get(sql.OPT_IN) == "1", "Explicit disposable root guest required")
    sql.require({item.name for item in Path("/sys/class/net").iterdir()} == {"lo"},
                "Paid native recovery requires a networkless guest")
    os.umask(0o022)
    sql.main(rehearse_php=rehearse, include_restore=True)
