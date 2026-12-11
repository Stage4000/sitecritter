#!/usr/bin/env python3
"""Disposable single-tenant SQL drain before a recovery read.

Exercises the actual stock MariaDB and systemd proxy. This is not a
production runtime control or evidence for non-SQL writers.
"""

import os
from pathlib import Path
import selectors
import subprocess
import sys
import time

sys.dont_write_bytecode = True
import TenantSqlSocketAcceptance as sql


def relay_client(target):
    account, _ = sql.account_and_schema(target)
    return subprocess.Popen(
        ["/usr/bin/setpriv", f"--reuid={target.uid}", f"--regid={target.uid}",
         "--clear-groups", "--no-new-privs", "--", "/usr/bin/mariadb", "--no-defaults",
         "--protocol=socket", f"--socket={sql.relay.endpoint(target)}", f"--user={account}",
         "--batch", "--skip-column-names", "--unbuffered", "--connect-timeout=2", "--skip-reconnect"],
        stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.PIPE, env=sql.ENV,
    )


def line_from(process):
    with selectors.DefaultSelector() as selector:
        selector.register(process.stdout, selectors.EVENT_READ)
        sql.require(bool(selector.select(8)), "Tenant's real pre-hold transaction did not become ready")
        return process.stdout.readline().strip()


def observe(source, neighbor):
    account, schema = sql.account_and_schema(source)
    neighbor_account, neighbor_schema = sql.account_and_schema(neighbor)
    source_socket = sql.relay.endpoint(source)
    neighbor_socket = sql.relay.endpoint(neighbor)
    socket_unit = f"sitecritter-tenant-sql-{source.service_id}.socket"
    service_unit = f"sitecritter-tenant-sql-{source.service_id}.service"
    neighbor_identity = sql.relay.listener_identity(neighbor)
    worker = relay_client(source)
    try:
        worker.stdin.write(
            f"START TRANSACTION; INSERT INTO `{schema}`.marker VALUES ('not committed');"
            f"SELECT CONCAT('transaction:', COUNT(*)) FROM `{schema}`.marker "
            "WHERE value='not committed';\n".encode("ascii")
        )
        worker.stdin.flush()
        sql.require(line_from(worker) == b"transaction:1", "No real uncommitted row was staged")
        # A protected fixture administrator both fences new authentications and
        # disconnects the existing exact tenant relay. Never pause other accounts.
        sql.backend(f"ALTER USER '{account}'@'localhost' ACCOUNT LOCK")
        account_state = sql.backend(f"SHOW CREATE USER '{account}'@'localhost'").stdout
        sql.require("ACCOUNT LOCK" in account_state, "Independently read back expected tenant account lock")
        sql.run("/usr/bin/systemctl", "stop", socket_unit, service_unit)
        sql.require(not os.path.lexists(source_socket), "Held SQL endpoint remains named")
        for unit in (socket_unit, service_unit):
            state = sql.run("/usr/bin/systemctl", "show", "--property=ActiveState", "--value", unit)
            sql.require(state.stdout.strip() == "inactive", "Held SQL proxy remains active")
        stdout, stderr = worker.communicate(input=b"SELECT 1;\n", timeout=8)
        sql.require(worker.returncode != 0 and stdout.strip() == b"" and stderr,
                    "An existing tenant connection remained usable after hold")
        deadline = time.monotonic() + 8
        while True:
            rows = sql.backend(f"SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE USER='{account}'").stdout.strip()
            if rows == "0":
                break
            sql.require(time.monotonic() < deadline, "Held tenant still has server connections")
            time.sleep(0.2)
        sql.require(sql.backend(f"SELECT COUNT(*) FROM `{schema}`.marker WHERE value='not committed'").stdout.strip() == "0",
                    "Interrupted tenant transaction did not roll back")
        denied = sql.socket_client(source_socket, account, "SELECT 1", uid=source.uid, allowed_failure=True)
        sql.require(denied.returncode != 0, "A new connection reached the held SQL proxy")
        direct = sql.socket_client(sql.relay.BACKEND_SOCKET, account, "SELECT 1", uid=source.uid, allowed_failure=True)
        sql.require(direct.returncode != 0, "Held tenant could still authenticate directly")
        sql.socket_client(neighbor_socket, neighbor_account, f"INSERT INTO `{neighbor_schema}`.marker VALUES ('neighbor committed')", uid=neighbor.uid)
        sql.own_rows(neighbor, ["neighbor committed", "own write", f"tenant {neighbor.service_id}"])
        sql.require(sql.relay.listener_identity(neighbor) == neighbor_identity, "Neighbor relay changed during hold")
        print("SC_SQL_RECOVERY_EXACT_TENANT_DRAIN_AND_NEIGHBOR_OK", flush=True)
        # Explicitly release only after the full successful fixture readback.
        # If the result is uncertain the fixture teardown replaces the whole DB.
        sql.backend(f"ALTER USER '{account}'@'localhost' ACCOUNT UNLOCK")
        sql.run("/usr/bin/systemctl", "start", socket_unit)
        sql.own_rows(source, ["own write", f"tenant {source.service_id}"])
        print("SC_SQL_RECOVERY_EXPLICIT_RELEASE_OK", flush=True)
    finally:
        if worker.poll() is None:
            worker.kill()
            worker.communicate(timeout=5)


def rehearse(targets, _):
    observe(*targets)


if __name__ == "__main__":
    sql.require(os.geteuid() == 0 and os.environ.get(sql.OPT_IN) == "1", "Explicit disposable root guest required")
    sql.require({item.name for item in Path("/sys/class/net").iterdir()} == {"lo"}, "SQL drain requires a networkless guest")
    os.umask(0o022)
    sql.main(rehearse_php=rehearse)
