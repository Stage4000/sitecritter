#!/usr/bin/env python3
"""Explicitly disposable Ubuntu guest proof of the rendered tenant SQL relay units."""

from contextlib import ExitStack
import grp
import os
from pathlib import Path
import pwd
import subprocess
import sys
import tempfile
import time

sys.dont_write_bytecode = True
sys.path.insert(0, str(Path(__file__).resolve().parents[2] / "native"))
import fpm_lifecycle as fpm
import preparation_broker as prep
import tenant_sql_socket as relay


OPT_IN = "SITECRITTER_TENANT_SQL_DISPOSABLE"
BACKEND_UNIT = "sitecritter-tenant-sql-proof-backend.service"
BACKEND_ID = 25039
FIXTURES = ((90000031, 90000041, 25031), (90000032, 90000042, 25032))
RESTORE_FIXTURE = (90000033, 90000041, 25033)
INTERRUPTED_RESTORE_FIXTURE = (90000034, 90000041, 25034)
ENV = {"PATH": "/usr/sbin:/usr/bin", "LANG": "C", "LC_ALL": "C"}


def run(*args, allowed_failure=False, timeout=45):
    result = subprocess.run(args, env=ENV, stdin=subprocess.DEVNULL,
                            capture_output=True, text=True, timeout=timeout)
    if result.returncode != 0 and not allowed_failure:
        raise RuntimeError(f"{Path(args[0]).name} failed: {result.stderr[-1500:]}")
    return result


def require(condition, message):
    if not condition:
        raise RuntimeError(message)


def socket_client(path, account, query, *, uid=None, allowed_failure=False):
    command = ["/usr/bin/mariadb", "--no-defaults", "--protocol=socket", f"--socket={path}",
               f"--user={account}", "--batch", "--skip-column-names", "--connect-timeout=2",
               "-e", query]
    if uid is not None:
        command = ["/usr/bin/setpriv", f"--reuid={uid}", f"--regid={uid}", "--clear-groups",
                   "--no-new-privs", "--"] + command
    return run(*command, allowed_failure=allowed_failure, timeout=5)


def backend(query, **options):
    return socket_client(relay.BACKEND_SOCKET, "root", query, **options)


def wait_for_backend():
    deadline = time.monotonic() + 30
    while time.monotonic() < deadline:
        if backend("SELECT 1", allowed_failure=True).returncode == 0:
            return
        time.sleep(0.2)
    status = run("/usr/bin/systemctl", "--no-pager", "status", BACKEND_UNIT, allowed_failure=True)
    raise RuntimeError(f"Disposable MariaDB did not become ready: {status.stdout[-1500:]}")


def start_backend(datadir):
    run("/usr/bin/systemd-run", f"--unit={BACKEND_UNIT}", "--collect", "--property=Type=exec",
        f"--property=User={BACKEND_ID}", f"--property=Group={BACKEND_ID}",
        "--property=PrivateNetwork=yes", "/usr/sbin/mariadbd", "--no-defaults", "--skip-networking",
        f"--datadir={datadir}", f"--socket={relay.BACKEND_SOCKET}",
        f"--pid-file={relay.BACKEND_DIRECTORY / 'mariadb.pid'}")
    wait_for_backend()


def stop_backend():
    state = run("/usr/bin/systemctl", "show", "-p", "LoadState", "--value", BACKEND_UNIT, allowed_failure=True)
    if state.stdout.strip() != "not-found":
        run("/usr/bin/systemctl", "stop", BACKEND_UNIT)


def remove_group(name, gid):
    try:
        group = grp.getgrnam(name)
    except KeyError:
        # userdel may already remove a matching private group.
        return
    require(group.gr_gid == gid, "Reserved fixture group changed during cleanup")
    run("/usr/sbin/groupdel", "--", name)


def create_identity(cleanup, name, uid, home):
    run("/usr/sbin/groupadd", "--gid", str(uid), "--", name)
    cleanup.callback(remove_group, name, uid)
    run("/usr/sbin/useradd", "--no-create-home", "--no-user-group", "--no-log-init", "--uid", str(uid),
        "--gid", str(uid), "--home-dir", str(home), "--shell", "/usr/sbin/nologin", "--password", "!", "--", name)
    cleanup.callback(run, "/usr/sbin/userdel", "--", name)


def account_and_schema(target):
    return f"scsite_{target.service_id}", f"scdb{target.service_id}"


def own_rows(target, expected):
    account, schema = account_and_schema(target)
    output = socket_client(relay.endpoint(target), account,
                           f"SELECT CURRENT_USER(); SELECT value FROM `{schema}`.marker ORDER BY value",
                           uid=target.uid)
    require(output.stdout.splitlines() == [f"{account}@localhost", *expected], "Tenant schema or principal mismatch")


def assert_exclusions(source, other):
    account, schema = account_and_schema(source)
    foreign, foreign_schema = account_and_schema(other)
    for path, user, query in (
        (relay.endpoint(other), account, "SELECT 1"),
        (relay.endpoint(source), foreign, "SELECT 1"),
        (relay.endpoint(source), account, f"SELECT * FROM `{foreign_schema}`.marker"),
        (relay.endpoint(source), account, "SELECT * FROM sccontrolproof.marker"),
        (relay.endpoint(source), account, f"CREATE TABLE `{schema}`.forbidden(id INT)"),
    ):
        result = socket_client(path, user, query, uid=source.uid, allowed_failure=True)
        require(result.returncode != 0, "Unexpected tenant access")


def runtime_for_release(release, abi):
    expected = "24.04" if abi is None else "26.04"
    require(abi in (None, fpm.RESOLUTE_RUNTIME), "Unrecognized fixture runtime")
    lines = release.splitlines()
    version_lines = [line for line in lines if line.startswith("VERSION_ID=")]
    require([line for line in lines if line.startswith("ID=")] == ["ID=ubuntu"]
            and version_lines in ([f'VERSION_ID="{expected}"'], [f"VERSION_ID={expected}"]),
            f"Ubuntu {expected} guest required")
    return abi


def preflight(targets, unit_names):
    require(os.geteuid() == 0 and os.getenv(OPT_IN) == "1", "Explicit disposable root guest opt-in required")
    abi = runtime_for_release(Path("/etc/os-release").read_text(), os.getenv("SITECRITTER_FIXTURE_RUNTIME"))
    if abi is not None:
        require({path.name for path in Path("/sys/class/net").iterdir()} == {"lo"},
                "Resolute runtime fixture requires a networkless guest")
    require(Path("/proc/1/comm").read_text().strip() == "systemd", "Systemd must be PID 1")
    for command in ("/usr/bin/systemctl", "/usr/bin/systemd-run", "/usr/bin/mariadb-install-db",
                    "/usr/bin/mariadb", "/usr/sbin/mariadbd", "/usr/bin/setpriv", relay.PROXY):
        require(Path(command).is_file(), f"Required stock guest tool missing: {command}")
    verify_fixture_absent(targets, unit_names)
    return abi


def verify_fixture_absent(targets, unit_names):
    require(not os.path.lexists(relay.BACKEND_DIRECTORY), "Dedicated fixture backend path is present")
    for target in targets:
        require(not os.path.lexists(target.runtime.base), "Reserved tenant jail already exists")
    for name in (*unit_names, BACKEND_UNIT):
        require(not os.path.lexists(Path("/etc/systemd/system") / name), "Reserved fixture unit file is present")
        state = run("/usr/bin/systemctl", "show", "-p", "LoadState", "--value", name, allowed_failure=True)
        require(state.stdout.strip() == "not-found", "Reserved systemd unit already exists or state is unknown")
    identities = [(account_and_schema(target)[0], target.uid) for target in targets]
    identities.append((relay.BACKEND_ACCOUNT, BACKEND_ID))
    for name, uid in identities:
        require(not any(row.pw_name == name or row.pw_uid == uid for row in pwd.getpwall()), "Reserved user already exists")
        require(not any(row.gr_name == name or row.gr_gid == uid for row in grp.getgrall()), "Reserved group already exists")


def main(*, rehearse_php=None, include_restore=False, include_interrupted_restore=False):
    require(not include_interrupted_restore or include_restore, 'Interrupted restore needs its own empty fixture')
    fixtures = FIXTURES + ((RESTORE_FIXTURE,) if include_restore else ())
    fixtures += (INTERRUPTED_RESTORE_FIXTURE,) if include_interrupted_restore else ()
    apache = pwd.getpwnam("www-data")
    # FPM is outside this fixture. Only its validated target identity is reused.
    targets = tuple(fpm.Target(sid, cid, uid, uid, apache.pw_uid, apache.pw_gid, "0" * 64)
                    for sid, cid, uid in fixtures)
    rendered = {name: text for target in targets for name, text in relay.units(target).items()}
    abi = preflight(targets, rendered)

    with tempfile.TemporaryDirectory(prefix="sitecritter-sql-proof-", dir="/var/lib") as workspace:
        # Register backend stop later and run the cleanup stack before deleting the data directory.
        with ExitStack() as resources:
            root = Path(workspace)
            root.chmod(0o711)
            datadir = root / "data"
            datadir.mkdir(mode=0o700)
            create_identity(resources, relay.BACKEND_ACCOUNT, BACKEND_ID, datadir)
            os.chown(datadir, BACKEND_ID, BACKEND_ID)
            relay.BACKEND_DIRECTORY.mkdir(mode=0o751)
            resources.callback(relay.BACKEND_DIRECTORY.rmdir)
            os.chown(relay.BACKEND_DIRECTORY, BACKEND_ID, BACKEND_ID)
            init = ["/usr/bin/mariadb-install-db", "--no-defaults", "--skip-test-db",
                    "--auth-root-authentication-method=socket", "--auth-root-socket-user=root", f"--datadir={datadir}"]
            if abi == fpm.RESOLUTE_RUNTIME:
                # Distro AppArmor expects MariaDB to arrive with its final UID.
                # Check ordinary access separately from the confined daemon.
                identity = ["/usr/bin/setpriv", f"--reuid={BACKEND_ID}", f"--regid={BACKEND_ID}",
                            "--clear-groups", "--no-new-privs", "--"]
                run(*identity, "/usr/bin/test", "-w", str(datadir))
                run(*identity, *init)
            else:
                run(*init, f"--user={relay.BACKEND_ACCOUNT}")
            resources.callback(stop_backend)
            start_backend(datadir)

            jail_ancestors = (Path(prep.SITES).parent, Path(prep.SITES))
            for path, mode in zip(jail_ancestors, (0o755, 0o711)):
                if not os.path.lexists(path):
                    path.mkdir(mode=mode)
                    resources.callback(path.rmdir)
            prep.trusted_directory(prep.SITES, 0o711)

            for target in targets:
                account, schema = account_and_schema(target)
                jail = Path(target.runtime.base)
                jail.mkdir(mode=0o711)
                resources.callback(jail.rmdir)
                run_directory = jail / "run"
                run_directory.mkdir(mode=0o711)
                resources.callback(run_directory.rmdir)
                endpoint_directory = relay.endpoint(target).parent
                endpoint_directory.mkdir(mode=0o711)
                resources.callback(endpoint_directory.rmdir)
                create_identity(resources, account, target.uid, jail)
                relay.verify_prepared_transport(target)
                seed = "" if target in targets[2:] else (
                    f"INSERT INTO `{schema}`.marker VALUES ('tenant {target.service_id}'); "
                )
                backend(f"CREATE DATABASE `{schema}`; CREATE TABLE `{schema}`.marker(value VARCHAR(30)); "
                        + seed +
                        f"CREATE USER '{account}'@'localhost' IDENTIFIED VIA unix_socket; "
                        f"GRANT SELECT, INSERT, UPDATE, DELETE ON `{schema}`.* TO '{account}'@'localhost';")

            backend("CREATE DATABASE sccontrolproof; CREATE TABLE sccontrolproof.marker(value VARCHAR(30)); "
                    "INSERT INTO sccontrolproof.marker VALUES ('control sentinel');")

            # Stop sockets and relays before removing any unit or jail path.
            resources.callback(run, "/usr/bin/systemctl", "daemon-reload")
            for name, contents in rendered.items():
                path = Path("/etc/systemd/system") / name
                with path.open("x", encoding="utf-8") as stream:
                    resources.callback(path.unlink)
                    stream.write(contents)
            run("/usr/bin/systemctl", "daemon-reload")
            for name in (name for name in rendered if name.endswith(".socket")):
                resources.callback(run, "/usr/bin/systemctl", "stop", name, name.removesuffix(".socket") + ".service")
                run("/usr/bin/systemctl", "start", name)

            pair = targets[:2]
            for target, other in (pair, pair[::-1]):
                account, schema = account_and_schema(target)
                listener = relay.endpoint(target)
                node = listener.lstat()
                require(node.st_uid == 0 and node.st_gid == target.gid and node.st_mode & 0o777 == 0o660,
                        "Tenant listener permissions mismatch")
                broaden = run("/usr/bin/setpriv", f"--reuid={target.uid}", f"--regid={target.gid}", "--clear-groups",
                              "--no-new-privs", "--", "/usr/bin/chmod", "0666", str(listener), allowed_failure=True)
                require(broaden.returncode != 0 and listener.lstat().st_mode & 0o777 == 0o660,
                        "Tenant could broaden listener access")
                own_rows(target, [f"tenant {target.service_id}"])
                socket_client(listener, account, f"INSERT INTO `{schema}`.marker VALUES ('own write')", uid=target.uid)
                own_rows(target, ["own write", f"tenant {target.service_id}"])
                assert_exclusions(target, other)
            print("[PASS] Real per-tenant systemd sockets permit scoped SQL and deny wrong socket, account and grants.")

            sockets = [relay.endpoint(target).lstat().st_ino for target in targets]
            run("/usr/bin/systemctl", "restart", BACKEND_UNIT)
            wait_for_backend()
            for target, expected_inode in zip(targets, sockets):
                relay.verify_prepared_transport(target)
                require(relay.endpoint(target).lstat().st_ino == expected_inode, "Tenant socket changed during backend restart")
                expected_rows = [] if target in targets[2:] else ["own write", f"tenant {target.service_id}"]
                own_rows(target, expected_rows)
            require(backend("SELECT value FROM sccontrolproof.marker").stdout.strip() == "control sentinel",
                    "Excluded schema changed")
            print("[PASS] Existing tenant listeners reconnect after dedicated MariaDB restarts.")
            if rehearse_php is not None:
                rehearse_php(targets, datadir)

    require(not os.path.lexists(workspace), "Fixture data directory remains")
    verify_fixture_absent(targets, rendered)
    print("[PASS] Removed the fixture accounts, groups, service units and data paths.")


if __name__ == "__main__":
    main()
