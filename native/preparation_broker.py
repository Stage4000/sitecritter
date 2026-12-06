"""Preparation-only native executor. No application bootstrap or activation API.

The entry point requires root-owned, hash-matched acceptance/configuration files.
Tests inject authority/accounts/ownership; production never selects fixture mode.
"""
import sys
if __name__ == "__main__" and not sys.flags.isolated:
    print('{"version":1,"status":"error","code":"isolated_launch_required"}')
    raise SystemExit(78)
import contextlib
import ctypes
import dataclasses
import fcntl
import grp
import hashlib
import json
import os
from pathlib import Path
import pwd
import re
import selectors
import signal
import socket
import sqlite3
import stat
import struct
import subprocess
import threading
import time
import uuid

MAX_ID = (1 << 63) - 1
POLICY = 1
CONFIG = "/etc/sitecritter/preparation.json"
ACCEPTANCE = "/etc/sitecritter/preparation.accepted.json"
DB_CONFIG = "/etc/sitecritter/preparation-db.json"
SITES = "/var/lib/sitecritter/tenants"
REGISTRY = "/var/lib/sitecritter/preparation"
SOCKET = "/run/sitecritter-preparation/control.sock"
STEPS = ("group", "account", "jail", "public", "data", "temporary", "sessions", "backups")


class Refused(RuntimeError):
    pass


class ReconciliationRequired(Refused):
    pass


def canonical(value):
    return json.dumps(value, sort_keys=True, separators=(",", ":"), ensure_ascii=True)


def positive(value):
    return type(value) is int and 0 < value <= MAX_ID


def no_duplicates(pairs):
    result = {}
    for key, value in pairs:
        if key in result:
            raise Refused("duplicate_key")
        result[key] = value
    return result


def decode(raw, limit=4096):
    if not isinstance(raw, bytes) or not 0 < len(raw) <= limit:
        raise Refused("invalid_size")
    try:
        return json.loads(raw.decode("utf-8"), object_pairs_hook=no_duplicates,
                          parse_constant=lambda _: (_ for _ in ()).throw(Refused("invalid_number")))
    except (ValueError, UnicodeError, RecursionError) as error:
        raise Refused("invalid_json") from error


@dataclasses.dataclass(frozen=True)
class Request:
    job_id: int
    attempt_id: int

    @classmethod
    def parse(cls, raw):
        data = decode(raw)
        if (type(data) is not dict or set(data) != {"version", "operation", "job_id", "attempt_id"}
                or type(data["version"]) is not int or data["version"] != 1
                or data["operation"] != "prepare" or not positive(data["job_id"]) or not positive(data["attempt_id"])):
            raise Refused("invalid_request")
        return cls(data["job_id"], data["attempt_id"])

    def encoded(self):
        return canonical(dict(version=1, operation="prepare", job_id=self.job_id, attempt_id=self.attempt_id)).encode()


@dataclasses.dataclass(frozen=True)
class Target:
    service_id: int
    customer_id: int
    sites: str

    @property
    def base(self):
        return f"{self.sites}/service-{self.service_id}"

    @property
    def fingerprint(self):
        # Match the existing PHP RuntimeTarget encoding, including slash escaping.
        raw = json.dumps([self.service_id, self.customer_id, self.base + "/public", self.base + "/data"], separators=(",", ":")).replace("/", "\\/")
        return hashlib.sha256(raw.encode()).hexdigest()

    def specs(self, uid, gid, frontend_gid):
        name = f"scsite_{self.service_id}"
        specs = {
            "group": dict(kind="group", name=name, gid=gid),
            "account": dict(kind="account", name=name, uid=uid, gid=gid, home=self.base,
                            shell="/usr/sbin/nologin", locked=True, groups=[]),
        }
        for key, suffix, owner, group, mode in [
                ("jail", "", 0, 0, 0o711), ("public", "/public", uid, frontend_gid, 0o2750),
                ("data", "/data", uid, gid, 0o700), ("temporary", "/data/tmp", uid, gid, 0o700),
                ("sessions", "/data/sessions", uid, gid, 0o700), ("backups", "/backups", 0, 0, 0o700)]:
            specs[key] = dict(kind="directory", relative=f"service-{self.service_id}" + suffix, uid=owner, gid=group, mode=mode)
        return specs


def target_from_authority(data, request, sites):
    if (type(data) is not dict or set(data) != {"job_id", "attempt_id", "service_id", "customer_id", "website_path"}
            or data["job_id"] != request.job_id or data["attempt_id"] != request.attempt_id
            or not positive(data["service_id"]) or not positive(data["customer_id"])):
        raise Refused("invalid_authority")
    target = Target(data["service_id"], data["customer_id"], sites)
    if data["website_path"] not in (None, target.base + "/public"):
        raise Refused("foreign_website")
    return target


def trusted_file(path, limit=16384, private=True):
    """Root-owned immutable ancestors; no symlink/hardlink config/code input."""
    parent = os.open("/", os.O_RDONLY | os.O_DIRECTORY)
    try:
        parts = Path(path).parts[1:]
        if not parts or str(Path(path)) != path or any(p in (".", "..") for p in parts):
            raise Refused("untrusted_path")
        for part in parts[:-1]:
            child = os.open(part, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW, dir_fd=parent)
            os.close(parent); parent = child
            info = os.fstat(parent)
            if info.st_uid != 0 or info.st_mode & 0o022:
                raise Refused("untrusted_ancestor")
        fd = os.open(parts[-1], os.O_RDONLY | os.O_NOFOLLOW, dir_fd=parent)
        try:
            info = os.fstat(fd)
            if (not stat.S_ISREG(info.st_mode) or info.st_uid != 0 or info.st_nlink != 1 or info.st_mode & 0o022
                    or (private and stat.S_IMODE(info.st_mode) != 0o600) or info.st_size > limit):
                raise Refused("untrusted_file")
            return os.read(fd, limit + 1)
        finally:
            os.close(fd)
    finally:
        os.close(parent)


def trusted_directory(path, mode):
    fd = os.open("/", os.O_RDONLY | os.O_DIRECTORY)
    try:
        for part in Path(path).parts[1:]:
            child = os.open(part, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW, dir_fd=fd)
            os.close(fd); fd = child
            info = os.fstat(fd)
            if info.st_uid != 0 or info.st_mode & 0o022: raise Refused("untrusted_ancestor")
        if stat.S_IMODE(os.fstat(fd).st_mode) != mode: raise Refused("unsafe_directory_mode")
    finally: os.close(fd)


class ExecutionPolicy:
    """No test/environment/CLI option can arm the production entry point."""
    def __init__(self):
        self.assert_enabled()

    def assert_enabled(self):
        if os.geteuid() != 0:
            raise Refused("execution_disabled")
        config = decode(trusted_file(CONFIG))
        accepted = decode(trusted_file(ACCEPTANCE))
        expected = {"version", "enabled", "worker_uid", "frontend_gid", "uid_min", "uid_max", "mode"}
        if (set(config) != expected or type(config["version"]) is not int or config["version"] != POLICY or config["enabled"] is not True
                or config["mode"] != "unpublished-preparation-only"
                or not positive(config["worker_uid"]) or not positive(config["frontend_gid"])
                or type(config["uid_min"]) is not int or type(config["uid_max"]) is not int
                or not 10000 <= config["uid_min"] <= config["uid_max"] <= 2**31 - 2
                or config["uid_max"] - config["uid_min"] > 1000000
                or config["worker_uid"] == config["frontend_gid"]):
            raise Refused("execution_disabled")
        files = {"broker": str(Path(__file__).resolve()), "authority": str(Path(__file__).with_name("current-authority.php").resolve())}
        if (type(accepted) is not dict or set(accepted) != {"version", "operations", "config_sha256", "files", "unpublished_root"}
                or type(accepted["version"]) is not int or accepted["version"] != POLICY or accepted["operations"] != ["prepare"]
                or accepted["config_sha256"] != hashlib.sha256(trusted_file(CONFIG)).hexdigest()
                or accepted["files"] != {key: hashlib.sha256(trusted_file(path, 131072, False)).hexdigest() for key, path in files.items()}):
            raise Refused("acceptance_required")
        # The root DB config is independently checked by the standalone PHP reader.
        trusted_file(DB_CONFIG)
        for path, mode in [(SITES, 0o711), (REGISTRY, 0o700), (SITES + "/.prepare-staging", 0o700), (str(Path(SOCKET).parent), 0o750)]:
            trusted_directory(path, mode)
        root = os.stat(SITES, follow_symlinks=False)
        if (accepted["unpublished_root"] != {"device": root.st_dev, "inode": root.st_ino, "inventory_confirmed": True}
                or accepted["unpublished_root"].get("inventory_confirmed") is not True):
            raise Refused("unpublished_inventory_acceptance_required")
        if (pwd.getpwuid(config["worker_uid"]).pw_name != "sitecritter-worker"
                or pwd.getpwnam("www-data").pw_uid == config["worker_uid"]
                or grp.getgrnam("www-data").gr_gid != config["frontend_gid"]):
            raise Refused("invalid_worker_identity")
        nss = trusted_file("/etc/nsswitch.conf", private=False).decode()
        for database in ("passwd", "group", "shadow"):
            entries = [line.split(":", 1)[1].split("#", 1)[0].split() for line in nss.splitlines() if line.startswith(database + ":")]
            if len(entries) != 1 or not entries[0] or any(v not in ("files", "systemd") for v in entries[0]):
                raise Refused("unsupported_identity_backend")
        self.config = config


class CommandRunner:
    """Only fixed executable/argument patterns; bounded output and child lifetime."""
    def __init__(self, policy):
        self.policy = policy
        self.deadline = time.monotonic() + 120

    def allowed(self, argv, payload):
        def identity(name): return re.fullmatch(r"scsite_[1-9][0-9]{0,18}", name) is not None
        def number(value): return value.isascii() and value.isdigit() and str(int(value)) == value and self.policy.config["uid_min"] <= int(value) <= self.policy.config["uid_max"]
        authority = ["/usr/bin/php", "-n", "-d", "extension=pdo", "-d", "extension=pdo_mysql", "-d", "extension=posix", "-d", "display_errors=0", "-d", "log_errors=0", str(Path(__file__).with_name("current-authority.php").resolve())]
        if argv == authority:
            Request.parse(payload); return True
        if payload: return False
        if len(argv) == 6 and argv[:3] == ["/usr/sbin/groupadd", "--system", "--gid"] and argv[4] == "--":
            return number(argv[3]) and identity(argv[5])
        if (len(argv) == 17 and argv[:6] == ["/usr/sbin/useradd", "--system", "--no-create-home", "--no-user-group", "--no-log-init", "--uid"]
                and argv[7] == "--gid" and argv[9] == "--home-dir" and argv[11:16] == ["--shell", "/usr/sbin/nologin", "--password", "!", "--"]):
            return number(argv[6]) and argv[8] == argv[6] and identity(argv[16]) and argv[10] == SITES + "/service-" + argv[16][7:]
        return (len(argv) == 4 and argv[:2] == ["/usr/bin/systemctl", "show"]
                and re.fullmatch(r"sitecritter-fpm-[1-9][0-9]{0,18}\.service", argv[2]) is not None
                and argv[3] == "--property=LoadState,ActiveState,SubState,ControlGroup")

    def run(self, argv, payload=b""):
        self.policy.assert_enabled()
        if not self.allowed(argv, payload):
            raise Refused("command_not_allowed")
        if time.monotonic() >= self.deadline:
            raise Refused("command_timeout")
        process = subprocess.Popen(argv, stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.PIPE,
                                   env={"PATH": "/usr/sbin:/usr/bin", "LANG": "C", "LC_ALL": "C"}, start_new_session=True)
        try:
            process.stdin.write(payload); process.stdin.close()
            output = bytearray(); errors = bytearray(); deadline = min(time.monotonic() + 20, self.deadline)
            with selectors.DefaultSelector() as reader:
                for stream, buffer in [(process.stdout, output), (process.stderr, errors)]:
                    os.set_blocking(stream.fileno(), False); reader.register(stream, selectors.EVENT_READ, buffer)
                while reader.get_map():
                    if time.monotonic() >= deadline:
                        raise Refused("command_timeout")
                    for key, _ in reader.select(0.1):
                        part = os.read(key.fd, 4096)
                        if not part:
                            reader.unregister(key.fileobj)
                        else:
                            key.data.extend(part)
                            if len(output) + len(errors) > 16384:
                                raise Refused("command_output_limit")
            if process.wait(timeout=max(0.1, deadline - time.monotonic())) != 0:
                raise Refused("command_unconfirmed")
            return bytes(output)
        finally:
            if process.poll() is None:
                os.killpg(process.pid, signal.SIGKILL); process.wait()
            process.stdout.close(); process.stderr.close()


class PhpAuthority:
    def __init__(self, runner, sites=SITES):
        self.runner = runner; self.sites = sites

    def current(self, request):
        argv = ["/usr/bin/php", "-n", "-d", "extension=pdo", "-d", "extension=pdo_mysql", "-d", "extension=posix", "-d", "display_errors=0", "-d", "log_errors=0",
                str(Path(__file__).with_name("current-authority.php").resolve())]
        return target_from_authority(decode(self.runner.run(argv, request.encoded())), request, self.sites)


class _ShadowRecord(ctypes.Structure):
    # glibc shadow.h's Linux struct spwd. Keep pointers opaque: only inspect
    # the requested username and the first byte of the password field.
    _fields_ = [('name', ctypes.c_void_p), ('password', ctypes.c_void_p),
                ('changed', ctypes.c_long), ('minimum', ctypes.c_long),
                ('maximum', ctypes.c_long), ('warning', ctypes.c_long),
                ('inactive', ctypes.c_long), ('expires', ctypes.c_long),
                ('flags', ctypes.c_ulong)]


def _resolute_shadow_locked(name, lookup=None):
    if (sys.platform != 'linux' or os.geteuid() != 0 or type(name) is not str
            or re.fullmatch(r'[a-z_][a-z0-9_-]{0,31}', name) is None):
        raise Refused('account_lock_unconfirmed')
    raw_name = name.encode('ascii')
    buf = ctypes.create_string_buffer(65536)
    record, result = _ShadowRecord(), ctypes.c_void_p()
    if lookup is None:
        try:
            lookup = ctypes.CDLL(None, use_errno=True).getspnam_r
        except (AttributeError, OSError) as error:
            raise Refused('account_lock_unconfirmed') from error
        lookup.argtypes = [ctypes.c_char_p, ctypes.POINTER(_ShadowRecord), ctypes.c_void_p,
                           ctypes.c_size_t, ctypes.POINTER(ctypes.c_void_p)]
        lookup.restype = ctypes.c_int
    base = ctypes.addressof(buf)
    try:
        status = lookup(raw_name, ctypes.byref(record), buf, len(buf), ctypes.byref(result))
        if (status != 0 or result.value != ctypes.addressof(record)
                or record.name is None or not base <= record.name <= base + len(buf) - len(raw_name) - 1
                or record.password is None or not base <= record.password < base + len(buf)):
            raise Refused('account_lock_unconfirmed')
        if buf[record.name - base:record.name - base + len(raw_name) + 1] != raw_name + b'\0':
            raise Refused('account_lock_unconfirmed')
        return buf[record.password - base] in (b'!', b'*')
    finally:
        ctypes.memset(buf, 0, len(buf))


def account_password_locked(name):
    if sys.implementation.name == 'cpython' and sys.version_info[:2] == (3, 14):
        return _resolute_shadow_locked(name)
    import spwd  # Legacy Ubuntu 24.04 Python 3.12 only, lazily imported.
    return spwd.getspnam(name).sp_pwdp.startswith(("!", "*"))


class NativeAccounts:
    def __init__(self, runner):
        self.runner = runner

    def used_ids(self):
        # Reserved subordinate IDs must never be allocated to host tenant users.
        users, groups = pwd.getpwall(), grp.getgrall()
        if len(users) + len(groups) > 100000:
            raise Refused("identity_inventory_limit")
        used = {u.pw_uid for u in users} | {g.gr_gid for g in groups}
        for path in ("/etc/subuid", "/etc/subgid"):
            if Path(path).exists():
                for line in trusted_file(path, private=False).decode().splitlines():
                    if not line.strip(): continue
                    fields = line.split(":")
                    if len(fields) != 3 or not fields[1].isdigit() or not fields[2].isdigit():
                        raise Refused("invalid_subordinate_inventory")
                    yield (int(fields[1]), int(fields[1]) + int(fields[2]))
        for value in used: yield (value, value + 1)

    def observe(self, spec):
        try:
            if spec["kind"] == "group":
                group = grp.getgrnam(spec["name"])
                if (group.gr_gid != spec["gid"] or group.gr_mem or grp.getgrgid(group.gr_gid).gr_name != spec["name"]
                        or sum(g.gr_gid == group.gr_gid for g in grp.getgrall()) != 1):
                    raise Refused("group_collision")
                return dict(gid=group.gr_gid, name=group.gr_name)
            user = pwd.getpwnam(spec["name"])
        except KeyError:
            return None
        locked = account_password_locked(spec["name"])
        supplemental = [g.gr_gid for g in grp.getgrall() if spec["name"] in g.gr_mem]
        if (user.pw_uid != spec["uid"] or user.pw_gid != spec["gid"] or user.pw_dir != spec["home"]
                or user.pw_shell != spec["shell"] or not locked or supplemental
                or pwd.getpwuid(user.pw_uid).pw_name != spec["name"]
                or sum(u.pw_uid == user.pw_uid for u in pwd.getpwall()) != 1):
            raise Refused("account_collision")
        return dict(uid=user.pw_uid, gid=user.pw_gid, name=user.pw_name)

    @staticmethod
    def argv(spec):
        if spec["kind"] == "group":
            return ["/usr/sbin/groupadd", "--system", "--gid", str(spec["gid"]), "--", spec["name"]]
        return ["/usr/sbin/useradd", "--system", "--no-create-home", "--no-user-group", "--no-log-init",
                "--uid", str(spec["uid"]), "--gid", str(spec["gid"]), "--home-dir", spec["home"],
                "--shell", "/usr/sbin/nologin", "--password", "!", "--", spec["name"]]

    def create(self, spec):
        self.runner.run(self.argv(spec))


class Ownership:
    def ids(self, fd):
        info = os.fstat(fd); return info.st_uid, info.st_gid

    def chown(self, fd, uid, gid):
        os.fchown(fd, uid, gid)


def rename_exclusive(source_fd, source, destination_fd, destination):
    library = ctypes.CDLL(None, use_errno=True)
    rename = library.renameat2
    rename.argtypes = [ctypes.c_int, ctypes.c_char_p, ctypes.c_int, ctypes.c_char_p, ctypes.c_uint]
    rename.restype = ctypes.c_int
    if rename(source_fd, os.fsencode(source), destination_fd, os.fsencode(destination), 1) != 0:
        raise OSError(ctypes.get_errno(), "exclusive directory publication failed")


class NativeFilesystem:
    def __init__(self, root, ownership=None, creator_uid=0):
        self.root = os.open(root, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW)
        try: self.stage = os.open(".prepare-staging", os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW, dir_fd=self.root)
        except BaseException: os.close(self.root); raise
        self.device = os.fstat(self.root).st_dev
        self.ownership = ownership or Ownership(); self.creator_uid = creator_uid

    def close(self):
        os.close(self.stage); os.close(self.root)

    def open(self, relative):
        if relative.startswith("/") or any(p in ("", ".", "..") for p in relative.split("/")):
            raise Refused("invalid_relative_path")
        fd = os.dup(self.root)
        try:
            for part in relative.split("/"):
                child = os.open(part, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW, dir_fd=fd)
                os.close(fd); fd = child
                if os.fstat(fd).st_dev != self.device:
                    raise Refused("mount_boundary")
            return os.dup(fd)
        except FileNotFoundError:
            return None
        finally:
            os.close(fd)

    def observe(self, spec):
        fd = self.open(spec["relative"])
        if fd is None: return None
        try:
            info = os.fstat(fd); uid, gid = self.ownership.ids(fd)
            if (uid, gid, stat.S_IMODE(info.st_mode)) != (spec["uid"], spec["gid"], spec["mode"]):
                raise Refused("directory_drift")
            return dict(device=info.st_dev, inode=info.st_ino, uid=uid, gid=gid, mode=stat.S_IMODE(info.st_mode))
        finally:
            os.close(fd)

    def create(self, spec):
        parent, _, leaf = spec["relative"].rpartition("/")
        parent_fd = self.open(parent) if parent else os.dup(self.root)
        if parent_fd is None: raise Refused("missing_parent")
        staged = uuid.uuid4().hex
        try:
            os.mkdir(staged, 0o700, dir_fd=self.stage)
            fd = os.open(staged, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW, dir_fd=self.stage)
            try:
                created = os.fstat(fd)
                if created.st_uid != self.creator_uid or os.listdir(fd): raise Refused("staging_collision")
                self.ownership.chown(fd, spec["uid"], spec["gid"])
                os.fchmod(fd, spec["mode"]); os.fsync(fd)
                rename_exclusive(self.stage, staged, parent_fd, leaf)
                os.fsync(parent_fd); os.fsync(self.stage)
                observed = self.observe(spec)
                if observed is None or observed["inode"] != created.st_ino or observed["device"] != created.st_dev:
                    raise Refused("directory_substitution")
            finally:
                os.close(fd)
        finally:
            os.close(parent_fd)
        # Never delete staged/partial directories as compensation for failure.


class Registry:
    def __init__(self, directory, owner=0):
        self.fd = None; self.db = None
        try: self.initialize(directory, owner)
        except BaseException:
            self.close(); raise

    def initialize(self, directory, owner):
        self.directory = directory; self.owner = owner
        self.fd = os.open(directory, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW)
        info = os.fstat(self.fd)
        if info.st_uid != owner or stat.S_IMODE(info.st_mode) != 0o700: raise Refused("unsafe_registry")
        try:
            dbfd = os.open("registry.sqlite", os.O_RDWR | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o600, dir_fd=self.fd); created = True
        except FileExistsError:
            dbfd = os.open("registry.sqlite", os.O_RDWR | os.O_NOFOLLOW, dir_fd=self.fd); created = False
        try:
            self.check_file(dbfd); identity = os.fstat(dbfd)
            if not created and os.read(dbfd, 16) != b"SQLite format 3\x00": raise Refused("registry_reconciliation_required")
        finally: os.close(dbfd)
        for suffix in ("-journal", "-wal", "-shm"):
            name = "registry.sqlite" + suffix
            try: extra = os.open(name, os.O_RDONLY | os.O_NOFOLLOW, dir_fd=self.fd)
            except FileNotFoundError: continue
            try: self.check_file(extra)
            finally: os.close(extra)
        self.db = sqlite3.connect(f"/proc/self/fd/{self.fd}/registry.sqlite", timeout=1, isolation_level=None)
        named = os.stat("registry.sqlite", dir_fd=self.fd, follow_symlinks=False)
        if (named.st_dev, named.st_ino) != (identity.st_dev, identity.st_ino): raise Refused("registry_substitution")
        self.db.execute("PRAGMA journal_mode=DELETE"); self.db.execute("PRAGMA synchronous=EXTRA")
        if created:
            self.db.execute("BEGIN IMMEDIATE")
            self.db.execute("CREATE TABLE metadata(version INTEGER NOT NULL)"); self.db.execute("INSERT INTO metadata VALUES(1)")
            self.db.execute("CREATE TABLE tenants(service INTEGER PRIMARY KEY, target TEXT NOT NULL, generation INTEGER NOT NULL, attempt INTEGER NOT NULL, uid INTEGER UNIQUE NOT NULL, gid INTEGER UNIQUE NOT NULL, held INTEGER NOT NULL CHECK(held=1))")
            self.db.execute("CREATE TABLE resources(service INTEGER NOT NULL, step TEXT NOT NULL, spec TEXT NOT NULL, state TEXT NOT NULL, observed TEXT, PRIMARY KEY(service,step))")
            self.db.execute("COMMIT")
        if self.db.execute("PRAGMA quick_check").fetchall() != [("ok",)] or self.db.execute("SELECT version FROM metadata").fetchall() != [(POLICY,)]:
            raise Refused("registry_reconciliation_required")
        os.fsync(self.fd)

    def check_file(self, fd):
        info = os.fstat(fd)
        if not stat.S_ISREG(info.st_mode) or info.st_uid != self.owner or stat.S_IMODE(info.st_mode) != 0o600 or info.st_nlink != 1:
            raise Refused("unsafe_registry_file")

    def close(self):
        if self.db is not None: self.db.close(); self.db = None
        if self.fd is not None: os.close(self.fd); self.fd = None

    @contextlib.contextmanager
    def lease(self, service):
        name = f"service-{service}.lock"
        fd = os.open(name, os.O_RDWR | os.O_CREAT | os.O_NOFOLLOW, 0o600, dir_fd=self.fd)
        try:
            self.check_file(fd)
            if os.fstat(fd).st_ino != os.stat(name, dir_fd=self.fd, follow_symlinks=False).st_ino: raise Refused("lock_substitution")
            try: fcntl.flock(fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
            except BlockingIOError as error: raise Refused("service_busy") from error
            yield
        finally:
            os.close(fd)  # Never unlink a live lock or erase its generation fence.

    def reserve(self, target, request, used, low, high):
        self.db.execute("BEGIN IMMEDIATE")
        try:
            row = self.db.execute("SELECT target,generation,attempt,uid,gid FROM tenants WHERE service=?", (target.service_id,)).fetchone()
            if row:
                if row[0] != target.fingerprint or request.job_id < row[1] or (request.job_id == row[1] and request.attempt_id < row[2]):
                    raise Refused("stale_or_rebound")
                uid, gid = row[3:]
                if not low <= uid <= high or gid != uid: raise Refused("allocation_policy_changed")
                self.db.execute("UPDATE tenants SET generation=?,attempt=? WHERE service=?", (request.job_id, request.attempt_id, target.service_id))
            else:
                reserved = {r[0] for r in self.db.execute("SELECT uid FROM tenants")} | {r[0] for r in self.db.execute("SELECT gid FROM tenants")}
                uid = next((v for v in range(low, high + 1) if v not in reserved and not any(a <= v < b for a, b in used)), None)
                if uid is None: raise Refused("identity_range_exhausted")
                gid = uid
                self.db.execute("INSERT INTO tenants VALUES(?,?,?,?,?,?,1)", (target.service_id, target.fingerprint, request.job_id, request.attempt_id, uid, gid))
            self.db.execute("COMMIT")
            return uid, gid
        except BaseException:
            self.db.execute("ROLLBACK"); raise

    def resource(self, service, step):
        return self.db.execute("SELECT spec,state,observed FROM resources WHERE service=? AND step=?", (service, step)).fetchone()

    def pending(self, service, step, spec):
        self.db.execute("INSERT INTO resources VALUES(?,?,?,'pending',NULL)", (service, step, canonical(spec)))

    def ready(self, service, step, observed):
        changed = self.db.execute("UPDATE resources SET state='ready',observed=? WHERE service=? AND step=? AND state='pending'", (canonical(observed), service, step))
        if changed.rowcount != 1: raise ReconciliationRequired("resource_commit_uncertain")


class UnpublishedGuard:
    def __init__(self, runner): self.runner = runner

    def check(self, target):
        for path in [f"/run/sitecritter-fpm/scsite_{target.service_id}.sock",
                     f"/etc/sitecritter/fpm/service-{target.service_id}.conf",
                     f"/etc/apache2/sites-available/sitecritter-{target.service_id}.conf",
                     f"/etc/apache2/sites-enabled/sitecritter-{target.service_id}.conf"]:
            if os.path.lexists(path): raise Refused("published_target")
        output = self.runner.run(["/usr/bin/systemctl", "show", f"sitecritter-fpm-{target.service_id}.service",
                                  "--property=LoadState,ActiveState,SubState,ControlGroup"])
        lines = output.decode().splitlines()
        if any("=" not in line for line in lines): raise Refused("invalid_runtime_inventory")
        values = no_duplicates(line.split("=", 1) for line in lines)
        if values != dict(LoadState="not-found", ActiveState="inactive", SubState="dead", ControlGroup=""):
            raise Refused("runtime_not_unpublished")


class Broker:
    def __init__(self, policy, authority, registry, accounts, filesystem, guard):
        self.policy = policy; self.authority = authority; self.registry = registry
        self.accounts = accounts; self.filesystem = filesystem; self.guard = guard

    def prepare(self, request):
        self.policy.assert_enabled()
        target = self.authority.current(request)
        with self.registry.lease(target.service_id):
            def current():
                self.policy.assert_enabled()
                if self.authority.current(request) != target: raise Refused("authority_changed")
                self.guard.check(target)
            current()
            uid, gid = self.registry.reserve(target, request, list(self.accounts.used_ids()), self.policy.config["uid_min"], self.policy.config["uid_max"])
            specs = target.specs(uid, gid, self.policy.config["frontend_gid"])
            def observe(step):
                spec = specs[step]
                actual = self.filesystem.observe(spec) if spec["kind"] == "directory" else self.accounts.observe(spec)
                record = self.registry.resource(target.service_id, step)
                if record and record[1] != "ready": raise ReconciliationRequired("uncertain_resource")
                if record:
                    if record[0] != canonical(spec) or actual is None or record[2] != canonical(actual): raise Refused("managed_resource_drift")
                elif actual is not None:
                    raise Refused("unmanaged_resource")
                return actual
            # Full-plan preflight, including the final backups directory.
            for step in STEPS:
                current(); observe(step)
            for step in STEPS:
                current()
                if observe(step) is not None: continue
                self.registry.pending(target.service_id, step, specs[step])
                current()  # Revocation after reservation leaves a held pending record.
                if specs[step]["kind"] == "directory": self.filesystem.create(specs[step])
                else: self.accounts.create(specs[step])
                current()
                actual = self.filesystem.observe(specs[step]) if specs[step]["kind"] == "directory" else self.accounts.observe(specs[step])
                if actual is None: raise ReconciliationRequired("unconfirmed_effect")
                self.registry.ready(target.service_id, step, actual)
            for step in STEPS:
                current(); observe(step)
            current()
            return dict(version=1, status="prepared_unpublished", job_id=request.job_id, attempt_id=request.attempt_id,
                        service_id=target.service_id, customer_id=target.customer_id, target_fingerprint=target.fingerprint,
                        plan_hash=hashlib.sha256(canonical(specs).encode()).hexdigest(), policy_revision=POLICY)


def serve_connection(connection, policy, factory):
    """One frame/connection; no peer-provided credentials or reusable lease IDs."""
    with connection:
        try:
            policy.assert_enabled()
            _, uid, _ = struct.unpack("3i", connection.getsockopt(socket.SOL_SOCKET, socket.SO_PEERCRED, struct.calcsize("3i")))
            if uid != policy.config["worker_uid"]: raise Refused("unauthorized_peer")
            deadline = time.monotonic() + 2
            raw = bytearray()
            while b"\n" not in raw and len(raw) <= 4096:
                remaining = deadline - time.monotonic()
                if remaining <= 0: raise Refused("frame_timeout")
                connection.settimeout(remaining)
                chunk = connection.recv(4097 - len(raw))
                if not chunk: raise Refused("incomplete_frame")
                raw.extend(chunk)
            if not raw.endswith(b"\n") or raw.count(b"\n") != 1: raise Refused("invalid_frame")
            request = Request.parse(bytes(raw[:-1]))
            with factory() as broker: response = broker.prepare(request)
        except BaseException:
            # No DB diagnostics, account inventory, stderr, config or request echo.
            response = dict(version=1, status="error", code="preparation_unconfirmed")
        try:
            connection.settimeout(2)
            connection.sendall(canonical(response).encode() + b"\n")
        except OSError: pass  # A lost reply never removes held state or pending proof.


def main():
    # Authorization precedes opening registries, listening, or account/filesystem I/O.
    policy = ExecutionPolicy()
    @contextlib.contextmanager
    def factory():
        registry = None; filesystem = None
        try:
            runner = CommandRunner(policy)
            registry = Registry(REGISTRY); filesystem = NativeFilesystem(SITES)
            yield Broker(policy, PhpAuthority(runner), registry, NativeAccounts(runner), filesystem, UnpublishedGuard(runner))
        finally:
            if filesystem is not None: filesystem.close()
            if registry is not None: registry.close()
    # Socket must be pre-created by an independently accepted root socket unit.
    if os.environ.get("LISTEN_PID") != str(os.getpid()) or os.environ.get("LISTEN_FDS") != "1":
        raise Refused("socket_activation_required")
    listener = socket.socket(fileno=3)
    info = os.stat(SOCKET, follow_symlinks=False)
    if (listener.family != socket.AF_UNIX or listener.getsockname() != SOCKET
            or not listener.getsockopt(socket.SOL_SOCKET, socket.SO_ACCEPTCONN)
            or not stat.S_ISSOCK(info.st_mode) or info.st_uid != 0
            or stat.S_IMODE(info.st_mode) != 0o660 or info.st_nlink != 1):
        raise Refused("invalid_listener")
    limit = threading.BoundedSemaphore(4)
    def handle(connection):
        try: serve_connection(connection, policy, factory)
        finally: limit.release()
    while True:
        connection, _ = listener.accept()
        if not limit.acquire(blocking=False): connection.close(); continue
        threading.Thread(target=handle, args=(connection,), daemon=True).start()


if __name__ == "__main__":
    try: main()
    except BaseException:
        print('{"version":1,"status":"error","code":"execution_disabled"}')
        raise SystemExit(78)
