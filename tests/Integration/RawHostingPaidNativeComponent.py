#!/usr/bin/env python3
"""Connect a genuine paid provision claim to the real native component, not activation."""

import json
import os
from pathlib import Path
import subprocess
import sys

sys.dont_write_bytecode = True
import TenantPhpDatabaseAcceptance as native

ROOT = Path(__file__).resolve().parents[2]
sql = native.sql


def billing(fields):
    run = subprocess.run(
        ["/usr/bin/php", str(ROOT / "tests/Fixtures/RawHostingNativeComponentOrder.php")],
        input=json.dumps(fields), capture_output=True, text=True, timeout=240,
        env={**sql.ENV, sql.OPT_IN: "1"},
    )
    if run.returncode:
        raise RuntimeError("Guest billing checkpoint failed: " + run.stderr[-1200:])
    value = json.loads(run.stdout)
    sql.require(type(value) is dict, "Billing evidence was not a fixture record")
    return value


def rehearse(identities, datadir):
    target = identities[0]
    receipt = billing(dict(operation="begin", service_id=target.service_id, customer_id=target.customer_id))
    sql.require((receipt["service_id"], receipt["customer_id"]) == (target.service_id, target.customer_id),
                "Paid claim was not the native runtime target")
    print("[PASS] Signed payment queued and claimed the exact native component service.", flush=True)
    native.rehearse(identities, datadir)
    sql.own_rows(target, ["own write", f"tenant {target.service_id}", "written by PHP"])
    held = billing({**receipt, "operation": "verify"})
    sql.require(held == dict(paid_claim_held=True, first_coverage_rows=0),
                "Test-only component serving must not activate billing")
    print("[PASS] Actual Apache/PHP-FPM wrote scoped SQL for that service; application claim stayed held with no first coverage.", flush=True)
    print("COMPONENT_ONLY: trusted frontend activation, first-coverage start and separate-target restore are still unproven.", flush=True)


if __name__ == "__main__":
    sql.require(os.geteuid() == 0 and os.environ.get(sql.OPT_IN) == "1",
                "Explicit disposable root guest opt-in required")
    sql.require([item.name for item in Path("/sys/class/net").iterdir()] == ["lo"],
                "Paid native component fixture requires loopback only")
    os.umask(0o022)
    sql.main(rehearse_php=rehearse)
