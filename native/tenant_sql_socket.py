"""Fixed per-tenant MariaDB relay units for an independently approved data backend.

Source only. The native runtime does not install or activate these units.
"""

import grp
import hashlib
import os
from pathlib import Path
import pwd
import socket
import stat
import struct

from control_plane import RootIO
from fpm_lifecycle import Target
import preparation_broker as prep


BACKEND_DIRECTORY = Path("/run/sitecritter-tenant-mariadb")
BACKEND_SOCKET = BACKEND_DIRECTORY / "mariadb.sock"
BACKEND_ACCOUNT = "sitecritter-tenant-db"
PROXY = "/usr/lib/systemd/systemd-socket-proxyd"
SOCKET_DIRECTORY = "run/sitecritter-sql"


def endpoint(target):
    if type(target) is not Target:
        raise prep.Refused("tenant_sql_target")
    return Path(target.runtime.base) / SOCKET_DIRECTORY / "mariadb.sock"


def units(target):
    """Render only values derived from the trusted prepared FPM target."""
    listener = endpoint(target)
    if len(os.fsencode(listener)) > 107:
        raise prep.Refused("tenant_sql_socket_length")
    name = f"sitecritter-tenant-sql-{target.service_id}"
    return {
        name + ".socket": f"""[Unit]
Description=SiteCritter tenant database socket for service {target.service_id}
AssertPathIsDirectory={listener.parent}
[Socket]
ListenStream={listener}
Accept=no
SocketUser=root
SocketGroup={target.gid}
SocketMode=0660
DirectoryMode=0711
Backlog=16
RemoveOnStop=yes
Service={name}.service
""",
        name + ".service": f"""[Unit]
Description=SiteCritter tenant database relay for service {target.service_id}
Requires={name}.socket
After={name}.socket
[Service]
Type=notify
User={target.uid}
Group={target.gid}
ExecStart={PROXY} --connections-max=8 --exit-idle-time=30s {BACKEND_SOCKET}
RestrictAddressFamilies=AF_UNIX
PrivateNetwork=yes
PrivateTmp=yes
PrivateDevices=yes
ProtectSystem=strict
ProtectHome=yes
NoNewPrivileges=yes
CapabilityBoundingSet=
UMask=0077
TasksMax=8
MemoryMax=32M
LimitNOFILE=64
""",
    }


def listener_identity(target):
    listener = endpoint(target)
    info = listener.lstat()
    if (not stat.S_ISSOCK(info.st_mode) or info.st_uid != 0 or info.st_gid != target.gid
            or stat.S_IMODE(info.st_mode) != 0o660 or info.st_nlink != 1
            or "system.posix_acl_access" in os.listxattr(listener, follow_symlinks=False)):
        raise prep.Refused("tenant_sql_listener_identity")
    return (info.st_dev, info.st_ino)


def verify_prepared_transport(target, proxy_sha256=None):
    """Check host identities and the current dedicated listener before staging.

    This is a transport check. DB grants and prepared target authority are
    independent inputs to a later native runtime integration.
    """
    listener = endpoint(target)
    if os.geteuid() != 0:
        raise prep.Refused("tenant_sql_root_observation_required")
    for directory in (Path(target.runtime.base), listener.parent.parent, listener.parent):
        prep.trusted_directory(str(directory), 0o711)
        if "system.posix_acl_default" in os.listxattr(directory, follow_symlinks=False):
            raise prep.Refused("tenant_sql_default_acl")

    specs = target.runtime.specs(target.uid, target.gid, target.frontend_gid)
    accounts = prep.NativeAccounts(None)
    for resource in ("account", "group"):
        if accounts.observe(specs[resource]) is None:
            raise prep.Refused("tenant_sql_unprepared_account")
    if [row.pw_name for row in pwd.getpwall() if row.pw_gid == target.gid] != [specs["account"]["name"]]:
        raise prep.Refused("tenant_sql_shared_primary_group")
    backend = pwd.getpwnam(BACKEND_ACCOUNT)
    if (backend.pw_uid in (0, target.uid, target.frontend_uid) or backend.pw_gid in (0, target.gid, target.frontend_gid)
            or [row.pw_name for row in pwd.getpwall() if row.pw_uid == backend.pw_uid] != [BACKEND_ACCOUNT]
            or [row.gr_name for row in grp.getgrall() if row.gr_gid == backend.pw_gid] != [BACKEND_ACCOUNT]):
        raise prep.Refused("tenant_sql_backend_identity")
    proxy = RootIO().file(PROXY, 0o755, limit=64 * 1024 * 1024)
    if proxy_sha256 is not None and hashlib.sha256(proxy).hexdigest() != proxy_sha256:
        raise prep.Refused("tenant_sql_proxy_drift")
    prep.trusted_directory("/run", 0o755)
    fd = os.open(BACKEND_DIRECTORY, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW)
    try:
        directory = os.fstat(fd)
        if (directory.st_uid, directory.st_gid, stat.S_IMODE(directory.st_mode)) != (
            backend.pw_uid, backend.pw_gid, 0o751
        ):
            raise prep.Refused("tenant_sql_backend_directory")
        before = os.stat(BACKEND_SOCKET.name, dir_fd=fd, follow_symlinks=False)
        if not stat.S_ISSOCK(before.st_mode) or (before.st_uid, before.st_gid) != (backend.pw_uid, backend.pw_gid):
            raise prep.Refused("tenant_sql_backend_socket")
        with socket.socket(socket.AF_UNIX, socket.SOCK_STREAM) as stream:
            stream.settimeout(2)
            stream.connect(str(BACKEND_SOCKET))
            pid, uid, gid = struct.unpack("3i", stream.getsockopt(socket.SOL_SOCKET, socket.SO_PEERCRED, 12))
            if pid < 1 or (uid, gid) != (backend.pw_uid, backend.pw_gid):
                raise prep.Refused("tenant_sql_backend_peer")
        after = os.stat(BACKEND_SOCKET.name, dir_fd=fd, follow_symlinks=False)
        named_directory = BACKEND_DIRECTORY.stat(follow_symlinks=False)
        if (before.st_dev, before.st_ino) != (after.st_dev, after.st_ino) or (
            directory.st_dev, directory.st_ino
        ) != (named_directory.st_dev, named_directory.st_ino):
            raise prep.Refused("tenant_sql_backend_changed")
    finally:
        os.close(fd)
