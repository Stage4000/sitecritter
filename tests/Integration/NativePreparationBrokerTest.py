"""Source acceptance. No real account commands, ownership changes or root tests.

Owned filesystem/SQLite/socket/process fixtures run only as an unprivileged user.
Account and chown effects are always synthetic, including in CI.
"""
import contextlib
import importlib.util
import json
import multiprocessing
import os
from pathlib import Path
import socket
import stat
import subprocess
import sys
import tempfile
import threading
import unittest
from unittest import mock
from types import SimpleNamespace

SOURCE = Path(__file__).resolve().parents[2] / "native/preparation_broker.py"
sys.dont_write_bytecode = True
spec = importlib.util.spec_from_file_location("preparation_broker", SOURCE)
b = importlib.util.module_from_spec(spec)
sys.modules[spec.name] = b
spec.loader.exec_module(b)
from RawRestoreAttemptFenceTest import FenceTest
UNPRIVILEGED = unittest.skipIf(os.geteuid() == 0, "owned-fixture acceptance must run unprivileged")


class Policy:
    def __init__(self):
        self.enabled = True
        self.config = dict(uid_min=20000, uid_max=20010, frontend_gid=33, worker_uid=os.getuid())

    def assert_enabled(self):
        if not self.enabled: raise b.Refused("disabled")


class Authority:
    def __init__(self):
        self.target = b.Target(7, 9, b.SITES)
        self.before = lambda: None

    def current(self, request):
        self.before()
        return self.target


class MemoryRegistry:
    def __init__(self):
        self.records = {}; self.binding = None; self.floor = (0, 0); self.busy = False

    @contextlib.contextmanager
    def lease(self, service):
        if self.busy: raise b.Refused("busy")
        self.busy = True
        try: yield
        finally: self.busy = False

    def reserve(self, target, request, used, low, high):
        if self.binding not in (None, target.fingerprint) or (request.job_id, request.attempt_id) < self.floor:
            raise b.Refused("stale_or_rebound")
        self.binding = target.fingerprint; self.floor = (request.job_id, request.attempt_id)
        return low, low

    def resource(self, service, step): return self.records.get((service, step))

    def pending(self, service, step, spec): self.records[service, step] = (b.canonical(spec), "pending", None)

    def ready(self, service, step, observed):
        old = self.records[service, step]
        self.records[service, step] = (old[0], "ready", b.canonical(observed))


class Effects:
    def __init__(self):
        self.items = {}; self.created = []; self.before = lambda spec: None; self.after = lambda spec: None

    def used_ids(self): return []

    def key(self, spec): return spec.get("relative", spec.get("name", "")) + ":" + spec["kind"]

    def observe(self, spec): return self.items.get(self.key(spec))

    def create(self, spec):
        self.before(spec)
        if self.key(spec) in self.items: raise b.Refused("exclusive_collision")
        self.created.append(spec.copy()); self.items[self.key(spec)] = spec.copy()
        self.after(spec)


class Guard:
    def check(self, target): pass


def fixture(registry=None):
    p, a, r, e = Policy(), Authority(), registry or MemoryRegistry(), Effects()
    return b.Broker(p, a, r, e, e, Guard()), p, a, r, e


class ProtocolTest(unittest.TestCase):
    def test_strict_bounded_versioned_ids_only(self):
        valid = dict(version=1, operation="prepare", job_id=12, attempt_id=3)
        self.assertEqual(b.Request(12, 3), b.Request.parse(json.dumps(valid).encode()))
        for field in ("version", "job_id", "attempt_id"):
            for value in (True, False, None, "1", 1.0, -1, 0, 2**63):
                bad = dict(valid, **{field: value})
                with self.subTest(field=field, value=value), self.assertRaises(b.Refused): b.Request.parse(json.dumps(bad).encode())
        for raw in (b"{}", b"[]", b"null", b"x", b"\xff", b" " * 4097, b'[' * 2000,
                    b'{"version":1,"version":1}', b'{"x":NaN}', b'{"x":Infinity}'):
            with self.subTest(raw=raw[:80]), self.assertRaises(b.Refused): b.Request.parse(raw)
        for field in ("uid", "path", "customer_id", "command", "generation"):
            with self.assertRaises(b.Refused): b.Request.parse(json.dumps(dict(valid, **{field: "/evil"})).encode())
        with self.assertRaises(b.Refused): b.Request.parse(json.dumps(dict(valid, operation="activate")).encode())

    def test_authority_binding_cannot_supply_paths_or_bool_ids(self):
        request = b.Request(12, 3)
        data = dict(job_id=12, attempt_id=3, service_id=7, customer_id=9, website_path=None)
        self.assertEqual(b.Target(7, 9, b.SITES), b.target_from_authority(data, request, b.SITES))
        for change in (dict(customer_id=True), dict(service_id=0), dict(customer_id=2**63), dict(job_id=13),
                       dict(website_path=b.SITES + "/service-8/public"), dict(uid=0)):
            with self.assertRaises(b.Refused): b.target_from_authority(dict(data, **change), request, b.SITES)

    def test_fixed_arguments_and_disabled_expired_rejection_before_spawn(self):
        policy = Policy(); runner = b.CommandRunner(policy)
        specs = b.Target(7, 9, b.SITES).specs(20000, 20000, 33)
        for step in ("group", "account"):
            argv = b.NativeAccounts.argv(specs[step]); self.assertTrue(runner.allowed(argv, b""))
            self.assertFalse(runner.allowed(argv + ["--root", "/evil"], b""))
            self.assertFalse(runner.allowed(argv[:-1] + ["scsite_7;evil"], b""))
        self.assertIn("--system", b.NativeAccounts.argv(specs["account"]))  # shadow 4.13 skips mail spool for system accounts
        self.assertFalse(runner.allowed(["/bin/sh", "-c", "id"], b""))
        with mock.patch.object(b.subprocess, "Popen", side_effect=AssertionError("must not spawn")):
            with self.assertRaises(b.Refused): runner.run(["/bin/sh"])
            policy.enabled = False
            with self.assertRaises(b.Refused): runner.run(b.NativeAccounts.argv(specs["group"]))
            policy.enabled = True; runner.deadline = 0
            with self.assertRaises(b.Refused): runner.run(b.NativeAccounts.argv(specs["group"]))

    def test_php_authority_receives_only_ids_and_isolated_fixed_argv(self):
        class Runner:
            def run(inner, argv, payload):
                self.assertTrue(b.CommandRunner(Policy()).allowed(argv, payload))
                self.assertEqual(b.Request(12, 3), b.Request.parse(payload))
                self.assertNotIn(".env", str(argv))
                return b.canonical(dict(job_id=12, attempt_id=3, service_id=7, customer_id=9, website_path=None)).encode()
        self.assertEqual(b.Target(7, 9, b.SITES), b.PhpAuthority(Runner()).current(b.Request(12, 3)))

    def test_resolute_shadow_query_only_accepts_exact_bounded_binary_lock_evidence(self):
        import ctypes
        def fake(secret=b'!', *, reported=b'scsite_7', status=0, bogus=False):
            def call(name, record, buffer, size, result):
                self.assertEqual(name, b'scsite_7')
                self.assertEqual(size, 65536)
                record, result = record._obj, result._obj
                result.value = ctypes.addressof(record)
                raw = reported + b'\0' + secret + b'\0'
                ctypes.memmove(buffer, raw, len(raw))
                record.name = ctypes.addressof(buffer)
                record.password = record.name + len(reported) + 1
                if bogus:
                    record.password = record.name + size + 1
                return status
            return call
        with mock.patch.object(b.os, 'geteuid', return_value=0):
            self.assertTrue(b._resolute_shadow_locked('scsite_7', fake(b'!*')))
            self.assertTrue(b._resolute_shadow_locked('scsite_7', fake(b'*')))
            self.assertFalse(b._resolute_shadow_locked('scsite_7', fake(b'$synthetic')))
            self.assertFalse(b._resolute_shadow_locked('scsite_7', fake(b'')))
            for lookup in (fake(reported=b'foreign'), fake(status=34), fake(bogus=True)):
                with self.assertRaisesRegex(b.Refused, 'account_lock_unconfirmed'):
                    b._resolute_shadow_locked('scsite_7', lookup)
        with mock.patch.object(b.os, 'geteuid', return_value=99):
            with self.assertRaisesRegex(b.Refused, 'account_lock_unconfirmed'):
                b._resolute_shadow_locked('scsite_7', mock.Mock(side_effect=AssertionError))

    def test_native_identity_observation_rejects_aliases_groups_and_unlocked_logins(self):
        specs=b.Target(7,9,b.SITES).specs(20000,20000,33)
        group=SimpleNamespace(gr_name="scsite_7",gr_gid=20000,gr_mem=[])
        user=SimpleNamespace(pw_name="scsite_7",pw_uid=20000,pw_gid=20000,pw_dir=b.SITES+"/service-7",pw_shell="/usr/sbin/nologin")
        shadow=SimpleNamespace(getspnam=mock.Mock(return_value=SimpleNamespace(sp_pwdp="!")))
        with mock.patch.dict(sys.modules,{"spwd":shadow}), mock.patch.object(b.grp,"getgrnam",return_value=group), \
                mock.patch.object(b.grp,"getgrgid",return_value=group), mock.patch.object(b.grp,"getgrall",return_value=[group]) as groups, \
                mock.patch.object(b.pwd,"getpwnam",return_value=user), mock.patch.object(b.pwd,"getpwuid",return_value=user), \
                mock.patch.object(b.pwd,"getpwall",return_value=[user]) as users:
            accounts=b.NativeAccounts(mock.Mock())
            self.assertEqual(dict(gid=20000,name="scsite_7"),accounts.observe(specs["group"]))
            self.assertEqual(dict(uid=20000,gid=20000,name="scsite_7"),accounts.observe(specs["account"]))
            users.return_value=[user,user]
            with self.assertRaises(b.Refused):accounts.observe(specs["account"])
            users.return_value=[user];groups.return_value=[group,group]
            with self.assertRaises(b.Refused):accounts.observe(specs["group"])
            groups.return_value=[group];shadow.getspnam.return_value=SimpleNamespace(sp_pwdp="synthetic-hash")
            with self.assertRaises(b.Refused):accounts.observe(specs["account"])
            shadow.getspnam.return_value=SimpleNamespace(sp_pwdp="!");group.gr_mem=["scsite_7"]
            with self.assertRaises(b.Refused):accounts.observe(specs["account"])

    def test_guard_rejects_duplicate_malformed_or_active_runtime_inventory(self):
        good = b"LoadState=not-found\nActiveState=inactive\nSubState=dead\nControlGroup=\n"
        runner = mock.Mock(); guard = b.UnpublishedGuard(runner)
        with mock.patch.object(b.os.path, "lexists", return_value=False):
            runner.run.return_value = good; guard.check(b.Target(7, 9, b.SITES))
            for raw in (good + b"ActiveState=inactive\n", good + b"ignored\n", good.replace(b"inactive", b"active")):
                runner.run.return_value = raw
                with self.assertRaises(b.Refused): guard.check(b.Target(7, 9, b.SITES))
        with mock.patch.object(b.os.path, "lexists", return_value=True), self.assertRaises(b.Refused): guard.check(b.Target(7, 9, b.SITES))

    def test_absolute_framing_deadline_bounds_trickle_without_execution(self):
        connection = mock.MagicMock(); connection.__enter__.return_value = connection
        connection.getsockopt.return_value = b.struct.pack("3i", 123, os.getuid(), os.getgid())
        connection.recv.side_effect = [b"{", b'"', b"v"]
        factory = mock.Mock(side_effect=AssertionError("must not execute"))
        with mock.patch.object(b.time,"monotonic",side_effect=[10,10.1,11,12.01]):
            b.serve_connection(connection,Policy(),factory)
        self.assertEqual(2,connection.recv.call_count)
        self.assertEqual("error",b.decode(connection.sendall.call_args.args[0])["status"])
        factory.assert_not_called()

    def test_root_policy_is_hash_inventory_and_private_config_gated_without_host_effects(self):
        config=dict(version=1,enabled=True,worker_uid=1001,frontend_gid=33,uid_min=20000,uid_max=20010,mode="unpublished-preparation-only")
        config_raw=b.canonical(config).encode(); code=b"synthetic accepted root code"
        accepted=dict(version=1,operations=["prepare"],config_sha256=b.hashlib.sha256(config_raw).hexdigest(),
                      files=dict(broker=b.hashlib.sha256(code).hexdigest(),authority=b.hashlib.sha256(code).hexdigest()),
                      unpublished_root=dict(device=1,inode=2,inventory_confirmed=True))
        calls=[]
        def trusted(path,limit=16384,private=True):
            calls.append((path,private))
            if path==b.CONFIG:return config_raw
            if path==b.ACCEPTANCE:return b.canonical(accepted).encode()
            if path==b.DB_CONFIG:return b"{}"
            if path=="/etc/nsswitch.conf":return b"passwd: files systemd\ngroup: files systemd\nshadow: files\n"
            return code
        with mock.patch.object(b.os,"geteuid",return_value=0), mock.patch.object(b,"trusted_file",side_effect=trusted), \
                mock.patch.object(b,"trusted_directory") as directories, mock.patch.object(b.os,"stat",return_value=SimpleNamespace(st_dev=1,st_ino=2)), \
                mock.patch.object(b.pwd,"getpwuid",return_value=SimpleNamespace(pw_name="sitecritter-worker")), \
                mock.patch.object(b.pwd,"getpwnam",return_value=SimpleNamespace(pw_uid=33)), \
                mock.patch.object(b.grp,"getgrnam",return_value=SimpleNamespace(gr_gid=33)):
            self.assertEqual(config,b.ExecutionPolicy().config)
            self.assertIn((b.DB_CONFIG,True),calls)
            for change in (dict(operations=["activate"]),dict(config_sha256="0"*64),dict(files={}),
                           dict(unpublished_root=dict(device=1,inode=3,inventory_confirmed=True)),
                           dict(unpublished_root=dict(device=1,inode=2,inventory_confirmed=1))):
                old=accepted.copy();accepted.update(change)
                with self.assertRaises(b.Refused):b.ExecutionPolicy()
                accepted.clear();accepted.update(old)
            config_raw=b.canonical(dict(config,enabled=False)).encode();directories.reset_mock()
            with self.assertRaises(b.Refused):b.ExecutionPolicy()
            directories.assert_not_called()


class BrokerTest(unittest.TestCase):
    def test_complete_verified_retry_and_generation_not_cached_success(self):
        broker, p, a, r, e = fixture(); request = b.Request(12, 3)
        first = broker.prepare(request)
        self.assertEqual("prepared_unpublished", first["status"]); self.assertEqual(8, len(e.created))
        self.assertEqual(first, broker.prepare(request)); self.assertEqual(8, len(e.created))
        broker.prepare(b.Request(13, 4))
        with self.assertRaises(b.Refused): broker.prepare(request)
        a.target = b.Target(7, 10, b.SITES)
        with self.assertRaises(b.Refused): broker.prepare(b.Request(14, 5))
        self.assertEqual(8, len(e.created))

    def test_late_unmanaged_collision_preflight_has_zero_effects(self):
        broker, p, a, r, e = fixture()
        last = a.target.specs(20000, 20000, 33)["backups"]
        e.items[e.key(last)] = last
        with self.assertRaises(b.Refused): broker.prepare(b.Request(12, 3))
        self.assertEqual([], e.created); self.assertEqual({}, r.records)

    def test_every_effect_crash_window_is_held_not_replayed_or_adopted(self):
        for index in range(8):
            for after_effect in (False, True):
                with self.subTest(index=index, after_effect=after_effect):
                    broker, p, a, r, e = fixture()
                    def crash(spec):
                        # Before create, count excludes this step; after includes it.
                        if len(e.created) == index + int(after_effect): raise RuntimeError("uncertain synthetic effect")
                    if after_effect: e.after = crash
                    else: e.before = crash
                    with self.assertRaises(RuntimeError): broker.prepare(b.Request(12, 3))
                    before = list(e.created); e.before = e.after = lambda spec: None
                    with self.assertRaises(b.ReconciliationRequired): broker.prepare(b.Request(12, 3))
                    self.assertEqual(before, e.created)
                    self.assertFalse(r.busy)

    def test_revocation_between_effect_and_record_holds_uncertainty(self):
        broker, p, a, r, e = fixture()
        e.after = lambda spec: setattr(p, "enabled", False)
        with self.assertRaises(b.Refused): broker.prepare(b.Request(12, 3))
        self.assertEqual(1, len(e.created)); self.assertEqual("pending", r.resource(7, "group")[1])
        p.enabled = True
        with self.assertRaises(b.ReconciliationRequired): broker.prepare(b.Request(12, 3))

    def test_current_authority_rebound_before_first_effect_and_final_drift_refused(self):
        broker, p, a, r, e = fixture()
        checks = 0
        def change():
            nonlocal checks
            checks += 1
            if checks == 4: a.target = b.Target(7, 10, b.SITES)
        a.before = change
        with self.assertRaises(b.Refused): broker.prepare(b.Request(12, 3))
        self.assertEqual([], e.created)
        broker, p, a, r, e = fixture(); broker.prepare(b.Request(12, 3))
        e.items.pop(next(iter(e.items)))
        with self.assertRaises(b.Refused): broker.prepare(b.Request(12, 3))
        self.assertEqual(8, len(e.created))


class VirtualOwnership:
    """No chown syscall: virtual metadata bound to actual descriptor inode."""
    def __init__(self): self.values = {}; self.calls = []
    def key(self, fd):
        info = os.fstat(fd); return info.st_dev, info.st_ino
    def ids(self, fd): return self.values.get(self.key(fd), (os.getuid(), os.getgid()))
    def chown(self, fd, uid, gid):
        self.calls.append(self.key(fd)); self.values[self.key(fd)] = (uid, gid)


def crash_pending(directory):
    registry = b.Registry(directory, os.getuid())
    with registry.lease(7):
        registry.reserve(b.Target(7, 9, b.SITES), b.Request(12, 3), [], 20000, 20010)
        registry.pending(7, "group", dict(kind="group", name="scsite_7", gid=20000))
        os._exit(17)


def competing_lease(directory, service, connection):
    registry = b.Registry(directory, os.getuid())
    try:
        with registry.lease(service): connection.send("acquired")
    except b.Refused: connection.send("busy")
    finally: registry.close(); connection.close()


@UNPRIVILEGED
class OwnedFixtureTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory(prefix="sitecritter-broker-owned-")
        self.root = Path(self.temp.name); self.root.chmod(0o700)
    def tearDown(self): self.temp.cleanup()

    def test_real_descriptor_relative_directory_creation_no_chown(self):
        (self.root / ".prepare-staging").mkdir(0o700)
        ownership = VirtualOwnership(); fs = b.NativeFilesystem(str(self.root), ownership, os.getuid())
        try:
            specs = b.Target(7, 9, str(self.root)).specs(20000, 20000, 33)
            with mock.patch.object(b.os, "fchown", side_effect=AssertionError("real chown prohibited")):
                for step in b.STEPS[2:]:
                    fs.create(specs[step]); self.assertIsNotNone(fs.observe(specs[step]))
            self.assertEqual(6, len(ownership.calls))
            self.assertEqual([], os.listdir(self.root / ".prepare-staging"))
            self.assertEqual(0o2750, stat.S_IMODE((self.root / "service-7/public").stat().st_mode))
            with self.assertRaises(OSError): fs.create(specs["backups"])
            self.assertEqual(1, len(os.listdir(self.root / ".prepare-staging")))
        finally: fs.close()

    def test_symlink_traversal_collision_and_rename_substitution_never_touch_outside(self):
        outside = self.root / "outside"; outside.mkdir(); (outside / "sentinel").write_text("unchanged")
        before = outside.stat().st_mode
        sites = self.root / "sites"; sites.mkdir(); (sites / ".prepare-staging").mkdir(0o700)
        (sites / "service-7").symlink_to(outside, target_is_directory=True)
        fs = b.NativeFilesystem(str(sites), VirtualOwnership(), os.getuid())
        try:
            for value in ("../outside", "/outside", "service-7/public", "service-7/../outside", "service-7//public"):
                with self.assertRaises((b.Refused, OSError)): fs.open(value)
            spec = b.Target(7, 9, str(sites)).specs(20000, 20000, 33)["public"]
            with self.assertRaises(OSError): fs.create(spec)
            self.assertEqual("unchanged", (outside / "sentinel").read_text()); self.assertEqual(before, outside.stat().st_mode)
            (sites / "service-7").unlink()
            jail = b.Target(7, 9, str(sites)).specs(20000, 20000, 33)["jail"]
            real = b.rename_exclusive
            def collide(sourcefd, source, destfd, dest):
                os.symlink(str(outside), dest, dir_fd=destfd)
                return real(sourcefd, source, destfd, dest)
            with mock.patch.object(b, "rename_exclusive", side_effect=collide), self.assertRaises(OSError): fs.create(jail)
            self.assertEqual("unchanged", (outside / "sentinel").read_text()); self.assertEqual(before, outside.stat().st_mode)
            self.assertEqual(1, len(os.listdir(sites / ".prepare-staging")))
        finally: fs.close()

    def test_registry_durable_floor_customer_binding_unique_allocation_and_pending(self):
        r = b.Registry(str(self.root), os.getuid())
        target = b.Target(7, 9, b.SITES)
        self.assertEqual((20001, 20001), r.reserve(target, b.Request(12, 3), [(20000,20001)], 20000,20010))
        r.pending(7, "group", dict(gid=20001)); r.close()
        r = b.Registry(str(self.root), os.getuid())
        try:
            self.assertEqual("pending", r.resource(7, "group")[1])
            self.assertEqual((20002,20002), r.reserve(b.Target(8, 10, b.SITES), b.Request(13, 4), [(20000,20001)], 20000,20010))
            for target2, request in ((target,b.Request(11,4)), (target,b.Request(12,2)), (b.Target(7,10,b.SITES),b.Request(13,4))):
                with self.assertRaises(b.Refused): r.reserve(target2, request, [],20000,20010)
            r.ready(7,"group",dict(gid=20001))
            with self.assertRaises(b.ReconciliationRequired): r.ready(7,"group",dict(gid=20001))
            self.assertEqual([(1,)], r.db.execute("SELECT DISTINCT held FROM tenants").fetchall())
            self.assertEqual([(3,)], r.db.execute("PRAGMA synchronous").fetchall())
        finally: r.close()

    def test_actual_process_contention_other_tenant_progress_and_crash_pending(self):
        r = b.Registry(str(self.root), os.getuid())
        # spawn prevents inheriting the parent's flock descriptor or SQLite state.
        ctx = multiprocessing.get_context("spawn")
        try:
            with r.lease(7):
                for service, expected in ((7,"busy"),(8,"acquired")):
                    parent, child = ctx.Pipe(); process = ctx.Process(target=competing_lease,args=(str(self.root),service,child)); process.start(); child.close()
                    self.assertTrue(parent.poll(10)); self.assertEqual(expected,parent.recv()); process.join(10)
                    self.assertEqual(0,process.exitcode); parent.close()
            process = ctx.Process(target=crash_pending,args=(str(self.root),)); process.start(); process.join(10)
            self.assertEqual(17,process.exitcode)
        finally: r.close()
        r = b.Registry(str(self.root),os.getuid())
        try:
            self.assertEqual("pending",r.resource(7,"group")[1])
            with r.lease(7): pass
            with self.assertRaises(b.Refused): r.reserve(b.Target(7,9,b.SITES),b.Request(11,3),[],20000,20010)
        finally:r.close()

    def test_registry_never_reinitializes_unknown_empty_corrupt_or_linked_files(self):
        for kind in ("empty","corrupt","symlink","hardlink","journal"):
            directory = self.root / kind; directory.mkdir(0o700); db = directory / "registry.sqlite"
            if kind == "journal":
                r = b.Registry(str(directory),os.getuid()); r.close()
                sentinel = directory / "sentinel"; sentinel.write_bytes(b"keep"); sentinel.chmod(0o600)
                (directory / "registry.sqlite-journal").symlink_to(sentinel)
            elif kind == "symlink":
                sentinel = directory / "sentinel"; sentinel.write_bytes(b"keep"); db.symlink_to(sentinel)
            else:
                db.write_bytes(b"" if kind == "empty" else b"not a registry"); db.chmod(0o600)
                if kind == "hardlink": os.link(db,directory/"alias")
            before = db.read_bytes()
            with self.assertRaises((b.Refused,OSError)): b.Registry(str(directory),os.getuid())
            self.assertEqual(before,db.read_bytes())

    def test_real_peer_credentials_framing_redaction_and_lost_reply(self):
        calls = []
        class FakeBroker:
            def prepare(inner,request): calls.append(request); return dict(version=1,status="fixture")
        @contextlib.contextmanager
        def factory(): yield FakeBroker()
        for raw, wrongpeer, success in ((b.Request(12,3).encoded()+b"\n",False,True),
                                      (b.Request(12,3).encoded()+b"\n",True,False),
                                      (b"{}\n{}\n",False,False),(b"x"*4097,False,False)):
            server, client = socket.socketpair(); policy = Policy()
            if wrongpeer: policy.config["worker_uid"] += 1
            # Queue the test frame before the server may immediately reject the
            # peer. A correct early close must not race this fixture's send.
            client.settimeout(5); client.sendall(raw); client.shutdown(socket.SHUT_WR)
            thread = threading.Thread(target=b.serve_connection,args=(server,policy,factory)); thread.start()
            result = client.recv(4096); client.close(); thread.join(5)
            self.assertFalse(thread.is_alive()); self.assertEqual(success, b.decode(result)["status"] == "fixture")
        self.assertEqual([b.Request(12,3)],calls)
        server,client=socket.socketpair(); thread=threading.Thread(target=b.serve_connection,args=(server,Policy(),factory));thread.start()
        client.sendall(b.Request(12,3).encoded()+b"\n"); client.close();thread.join(5)
        self.assertFalse(thread.is_alive()); self.assertEqual(2,len(calls))

    def test_production_entry_cannot_be_armed_by_environment(self):
        result = subprocess.run([sys.executable,"-I",str(SOURCE)],capture_output=True,timeout=5,
                                env={"PATH":"/usr/bin","SITECRITTER_NATIVE_ENABLED":"1","SYNTHETIC_SECRET":"do-not-echo"})
        self.assertEqual(78,result.returncode);self.assertEqual(b'{"version":1,"status":"error","code":"execution_disabled"}\n',result.stdout)
        self.assertEqual(b"",result.stderr)


if __name__ == "__main__":
    from RawRestoreDestinationTest import DestinationTest
    unittest.main(verbosity=2)
