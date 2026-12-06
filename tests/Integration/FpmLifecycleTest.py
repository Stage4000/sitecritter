"""No systemctl/FPM/chown execution. System effects are fakes; files owned nonroot."""
import contextlib
import dataclasses
import hashlib
import os
import multiprocessing
from pathlib import Path
import socket
import struct
import sys
import tempfile
import unittest
from unittest import mock
sys.dont_write_bytecode=True
sys.path.insert(0,str(Path(__file__).resolve().parents[2]/'native'))
import fpm_lifecycle as f
import fpm_artifacts as artifacts
import tenant_sql_socket as relay

BOOT='11111111-1111-1111-1111-111111111111'
BIN=b'trusted synthetic binary'


def target():return f.Target(1,2,20001,20001,33,33,hashlib.sha256(BIN).hexdigest())


class Clock:
    def __init__(self):self.now=10_000_000_000;self.boot=BOOT
    def sample(self):return self.boot,self.now


class IO:
    def __init__(self):
        self.target=target();t=self.target;self.reads=[]
        self.files={t.fragment:f.unit_text(t),t.config:f.fpm_text(t),'/usr/sbin/php-fpm8.3':BIN}
        self.values=dict(LoadState='loaded',ActiveState='active',SubState='running',MainPID='100',InvocationID='a'*32,ControlGroup=t.cgroup,
                         FragmentPath=t.fragment,DropInPaths='',NeedDaemonReload='no',KillMode='control-group',MemoryMax='268435456',TasksMax='16')
        self.ticks={100:1000,101:1010};self.worker_uid=20001;self.extra_group=False;self.node=(1,500)
        self.procs=b'100\n101\n';self.events=b'populated 1\nfrozen 0\n'
    def file(self,path,limit=65536):self.reads.append(path);return self.files[path]
    def executable(self,pid):return '/usr/sbin/php-fpm8.3'
    def proc(self,pid,leaf):
        if leaf=='stat':return (f'{pid} (php-fpm (fixture)) S '+' '.join(['0']*18+[str(self.ticks[pid])])).encode()
        if leaf=='cgroup':return ('0::'+self.target.cgroup+'\n').encode()
        uid=0 if pid==100 else self.worker_uid;gid=0 if pid==100 else 20001
        return f'Uid:\t{uid} {uid} {uid} {uid}\nGid:\t{gid} {gid} {gid} {gid}\nGroups:\t{gid}{" 33" if self.extra_group else ""}\nNoNewPrivs:\t1\nCapEff:\t0000000000000000\n'.encode()
    def cgroup(self,target,leaf):return self.procs if leaf=='cgroup.procs' else self.events
    def socket_info(self,target):return self.node


class Runner:
    def __init__(self,io):self.io=io;self.calls=[]
    def run(self,argv,payload=b''):
        self.calls.append(argv)
        if argv[1]!='show':raise AssertionError('No real system operations in observation tests')
        return ''.join(k+'='+self.io.values[k]+'\n' for k in f.PROPERTIES).encode()


class ObservationTest(unittest.TestCase):
    def setUp(self):
        self.io=IO();self.ping=mock.Mock();self.ping.probe.return_value=True
        self.runner=Runner(self.io);self.backend=f.SystemBackend(self.runner,self.io,self.ping)
    def test_fixed_unit_configuration_and_fresh_live_observation(self):
        t=target();unit=f.unit_text(t);config=f.fpm_text(t)
        for part in (b'Type=exec',b'KillMode=control-group',b'Restart=no',b'TimeoutStopSec=3s',b'MemoryMax=256M',b'TasksMax=16',b'NoNewPrivileges=yes',b'/usr/bin/env -i',b' -n -F -y '):self.assertIn(part,unit)
        self.assertNotIn(b'\ninclude',config);self.assertIn(b'ping.response = '+t.runtime.fingerprint.encode(),config)
        self.assertIn(b'chroot = '+t.runtime.base.encode(),config)
        first=self.backend.healthy(t);second=self.backend.healthy(t)
        self.assertEqual(first,second);self.assertEqual(2,self.ping.probe.call_count);self.assertGreaterEqual(self.io.reads.count(t.config),4)
    def test_effective_config_dropin_reload_and_root_binary_drift_reject(self):
        for field,value in (('DropInPaths','/run/evil.conf'),('NeedDaemonReload','yes'),('KillMode','process'),('MemoryMax','infinity'),('TasksMax','infinity'),('MainPID','1'),('ControlGroup','/system.slice/other.service')):
            old=self.io.values[field];self.io.values[field]=value
            with self.assertRaises(f.prep.Refused):self.backend.healthy(target())
            self.io.values[field]=old
        self.io.files[target().config]+=b'include=/evil\n'
        with self.assertRaises(f.prep.Refused):self.backend.healthy(target())
    def test_restart_pid_reuse_socket_or_config_substitution_during_ping_reject(self):
        for change in ('invocation','pid','socket','config'):
            self.setUp()
            def probe(t,pid):
                if change=='invocation':self.io.values['InvocationID']='b'*32
                if change=='pid':self.io.ticks[100]+=1
                if change=='socket':self.io.node=(1,501)
                if change=='config':self.io.files[t.config]+=b';changed\n'
                return True
            self.ping.probe.side_effect=probe
            with self.assertRaises(f.prep.Refused):self.backend.healthy(target())
    def test_worker_uid_supplementary_scope_and_frozen_cgroup_reject(self):
        self.io.worker_uid=0
        with self.assertRaises(f.prep.Refused):self.backend.healthy(target())
        self.io.worker_uid=20001;self.io.extra_group=True
        with self.assertRaises(f.prep.Refused):self.backend.healthy(target())
        self.io.extra_group=False;self.io.events=b'populated 1\nfrozen 1\n'
        with self.assertRaises(f.prep.Refused):self.backend.healthy(target())
    def test_stop_requires_inactive_no_processes_no_descendants_no_socket(self):
        self.io.values.update(ActiveState='inactive',SubState='dead',MainPID='0',ControlGroup='')
        with self.assertRaises(f.prep.Refused):self.backend.stopped(target())
        self.io.procs=b'';self.io.events=b'populated 0\nfrozen 0\n';self.io.node=None
        self.assertTrue(self.backend.stopped(target()))
        for field,value in (('procs',b'101\n'),('events',b'populated 1\nfrozen 0\n'),('node',(1,500))):
            old=getattr(self.io,field);setattr(self.io,field,value)
            with self.assertRaises(f.prep.Refused):self.backend.stopped(target())
            setattr(self.io,field,old)
    def test_command_allowlist_and_default_policy_prevent_spawn(self):
        policy=f.UnavailablePolicy();runner=f.FpmCommandRunner(policy)
        for op in ('start','stop'):self.assertTrue(runner.allowed(['/usr/bin/systemctl',op,'--',target().unit],b''))
        for argv in (['/bin/sh','-c','id'],['/usr/bin/systemctl','restart','--',target().unit],['/usr/bin/systemctl','stop','--','other.service']):self.assertFalse(runner.allowed(argv,b''))
        with mock.patch.object(f.prep.subprocess,'Popen',side_effect=AssertionError('must not execute')):
            with self.assertRaises(f.prep.Refused):runner.run(['/usr/bin/systemctl','start','--',target().unit])
        raw=self.runner.run(['/usr/bin/systemctl','show',target().unit,'--property='+','.join(f.PROPERTIES)])
        with self.assertRaises(f.prep.Refused):f.properties(raw+b'MainPID=100\n')
        with self.assertRaises(f.prep.Refused):f.properties(raw+b'garbage\n')


class DatabaseProfileTest(unittest.TestCase):
    def setUp(self):
        self.io = IO()
        hashes = {}
        for name, path in f.DATABASE_MODULES:
            self.io.files[path] = path.encode()
            hashes[name] = hashlib.sha256(self.io.files[path]).hexdigest()
        self.target = dataclasses.replace(target(), database=f.DatabaseProfile(**hashes, relay_binary_sha256="b" * 64))
        self.io.files[self.target.fragment] = f.unit_text(self.target)
        self.io.files[self.target.config] = f.fpm_text(self.target)
        self.relay_units = {}
        for name, content in relay.units(self.target).items():
            path = "/etc/systemd/system/" + name
            self.io.files[path] = content.encode()
            values = dict(LoadState="loaded", ActiveState="inactive", SubState="dead", FragmentPath=path,
                          DropInPaths="", NeedDaemonReload="no", Names=name, Id=name, Transient="no")
            if name.endswith(".socket"):
                values.update(ActiveState="active", SubState="listening", Listen=f"{relay.endpoint(self.target)} (Stream)")
            else:
                values.update(MainPID="0", ControlGroup="")
            self.relay_units[name] = values
        self.runner = mock.Mock()
        self.runner.run.side_effect = self.run_fixture
        self.backend = f.SystemBackend(self.runner, self.io, mock.Mock())
        transport = mock.patch.object(relay, "verify_prepared_transport")
        listener = mock.patch.object(relay, "listener_identity", return_value=(2, 123))
        self.transport = transport.start()
        self.listener = listener.start()
        self.addCleanup(transport.stop)
        self.addCleanup(listener.stop)

    def run_fixture(self, argv, payload=b""):
        self.assertEqual(b"", payload)
        if argv[1] in ("start", "stop"):
            return b""
        values = self.relay_units.get(argv[2], self.io.values)
        self.assertEqual(argv[3], "--property=" + ",".join(values))
        return "".join(f"{key}={value}\n" for key, value in values.items()).encode()

    def test_versioned_approvals_and_bare_fpm_artifacts(self):
        request = f.prep.Request(10, 20)
        snapshot = {"service_id": 1, "customer_id": 2}
        for version, selected in ((1, target()), (2, self.target)):
            plan = f.artifact_plan(selected)
            approval = dict(version=version, purpose="install-disabled-tenant-fpm", job_id=10, attempt_id=20, **plan)
            self.assertEqual(selected, artifacts.approved_target(approval, snapshot, request))
            path = f"/etc/sitecritter/fpm-targets/service-{selected.service_id}.json"
            manifest = f.prep.decode(f.artifact_files(selected)[path][0])
            self.assertEqual(version, manifest["version"])
            self.assertEqual(version == 2, "database" in manifest)
            self.assertEqual(version == 2, "database" in plan["target"])
            for key in ("mysqlnd_sha256", "pdo_sha256", "pdo_mysql_sha256", "relay_binary_sha256"):
                if version == 2:
                    self.assertEqual(getattr(selected.database, key), manifest["database"][key])
            approval["version"] = 3 - version
            with self.assertRaises(f.prep.Refused):
                artifacts.approved_target(approval, snapshot, request)

        profile = dataclasses.asdict(self.target.database)
        for bad in (True, "A" * 64, "a" * 63, [], None):
            with self.subTest(value=bad), self.assertRaises(f.prep.Refused):
                f.DatabaseProfile.from_record(dict(profile, pdo_sha256=bad))
        with self.assertRaises(f.prep.Refused):
            f.DatabaseProfile.from_record(dict(profile, socket="/run/mysqld/mysqld.sock"))
        self.assertIn(b" -n -F -y ", f.unit_text(target()))
        self.assertNotIn(b"pdo_mysql", f.fpm_text(target()))
        args = f.unit_text(self.target).split(b"ExecStart=", 1)[1].splitlines()[0].split()
        flags = args[args.index(b"-n") + 1:args.index(b"-F")]
        expected = [value.encode() for _, path in f.DATABASE_MODULES for value in ("-d", f"extension={path}")]
        self.assertEqual(expected, flags)
        self.assertIn(b"RestrictAddressFamilies=AF_UNIX", f.unit_text(self.target))
        self.assertIn(("pdo_mysql.default_socket] = " + f.DATABASE_SOCKET).encode(), f.fpm_text(self.target))

    def test_resolute_profile_is_exact_and_does_not_rewrite_legacy_artifacts(self):
        request = f.prep.Request(10, 20)
        snapshot = {"service_id": 1, "customer_id": 2}
        resolute = dataclasses.replace(self.target, runtime_abi=f.RESOLUTE_RUNTIME)
        legacy = f.artifact_plan(self.target)
        self.assertNotIn("runtime_abi", legacy["target"])
        self.assertIn(b"/usr/sbin/php-fpm8.3", f.unit_text(self.target))
        self.assertIn(b"/usr/lib/php/20230831/pdo_mysql.so", f.unit_text(self.target))
        plan = f.artifact_plan(resolute)
        approval = dict(version=3, purpose="install-disabled-tenant-fpm", job_id=10, attempt_id=20, **plan)
        self.assertEqual(resolute, artifacts.approved_target(approval, snapshot, request))
        raw = f.unit_text(resolute)
        self.assertIn(b"/usr/sbin/php-fpm8.5", raw)
        self.assertIn(b"/usr/lib/php/20250925/pdo_mysql.so", raw)
        self.assertNotIn(b"20230831", raw)
        self.assertNotIn(b"php-fpm8.3", raw)
        path = "/etc/sitecritter/fpm-targets/service-1.json"
        manifest = f.prep.decode(f.artifact_files(resolute)[path][0])
        self.assertEqual(3, manifest["version"])
        self.assertEqual(f.RESOLUTE_RUNTIME, manifest["runtime_abi"])
        with self.assertRaisesRegex(f.prep.Refused, "target_acceptance_required"):
            f.PreparedTargets().resolve_manifest(snapshot, "stop", manifest)
        legacy_manifest = f.prep.decode(f.artifact_files(self.target)[path][0])
        with self.assertRaisesRegex(f.prep.Refused, "target_acceptance_required"):
            f.PreparedTargets(runtime_abi=f.RESOLUTE_RUNTIME).resolve_manifest(snapshot, "stop", legacy_manifest)
        for bad in (None, True, "/tmp/php-fpm", "ubuntu-26.04-php8.3"):
            with self.subTest(bad=bad), self.assertRaises(f.prep.Refused):
                artifacts.approved_target(dict(approval, target=dict(plan["target"], runtime_abi=bad)), snapshot, request)
        self.io.files[resolute.fragment] = f.unit_text(resolute)
        self.io.files[resolute.fpm_binary] = BIN
        self.backend.configuration(resolute)
        self.io.files[resolute.fpm_binary] = b"substitute"
        with self.assertRaisesRegex(f.prep.Refused, "configuration_drift"):
            self.backend.configuration(resolute)

    def test_prepared_relay_is_pinned_before_start_and_rechecked(self):
        self.backend.change(self.target, "start")
        self.transport.assert_called_once_with(self.target, self.target.database.relay_binary_sha256)
        self.assertEqual(2, self.listener.call_count)
        self.runner.run.assert_called_with(["/usr/bin/systemctl", "start", "--", self.target.unit])

        socket_name = next(name for name in self.relay_units if name.endswith(".socket"))
        service_name = next(name for name in self.relay_units if name.endswith(".service"))
        cases = [
            (socket_name, "Listen", "/run/mysqld/mysqld.sock (Stream)"),
            (socket_name, "DropInPaths", "/run/unapproved.conf"),
            (socket_name, "NeedDaemonReload", "yes"),
            (socket_name, "Transient", "yes"),
            (service_name, "Id", "/another.service"),
            (service_name, "ActiveState", "failed"),
        ]
        for name, key, value in cases:
            with self.subTest(name=name, key=key), mock.patch.dict(self.relay_units[name], {key: value}):
                with self.assertRaises(f.prep.Refused):
                    self.backend.database(self.target)

        self.listener.side_effect = [(2, 123), (2, 124)]
        with self.assertRaisesRegex(f.prep.Refused, "listener_changed"):
            self.backend.database(self.target)

    def test_running_listener_requires_exact_live_relay_process(self):
        socket_name = next(name for name in self.relay_units if name.endswith(".socket"))
        service_name = next(name for name in self.relay_units if name.endswith(".service"))
        self.relay_units[socket_name]["SubState"] = "running"
        with self.assertRaisesRegex(f.prep.Refused, "relay_unavailable"):
            self.backend.database(self.target)
        cgroup = "/system.slice/" + service_name
        self.relay_units[service_name].update(
            ActiveState="active", SubState="running", MainPID="101", ControlGroup=cgroup)
        with mock.patch.object(f, "process", return_value=(101, 1010)) as process:
            self.backend.database(self.target)
        process.assert_called_once_with(self.io, 101, self.target, executable=relay.PROXY, cgroup=cgroup)
        with mock.patch.object(f, "process", side_effect=f.prep.Refused("process_scope")):
            with self.assertRaisesRegex(f.prep.Refused, "process_scope"):
                self.backend.database(self.target)

    def test_module_or_relay_drift_blocks_start_health_and_keeps_stop_available(self):
        paths = [path for _, path in f.DATABASE_MODULES]
        paths += ["/etc/systemd/system/" + name for name in self.relay_units]
        for path in paths:
            with self.subTest(path=path), mock.patch.dict(self.io.files, {path: b"changed"}):
                self.runner.reset_mock()
                with self.assertRaises(f.prep.Refused):
                    self.backend.change(self.target, "start")
                with self.assertRaises(f.prep.Refused):
                    self.backend.healthy(self.target)
                self.assertNotIn(mock.call(["/usr/bin/systemctl", "start", "--", self.target.unit]), self.runner.run.call_args_list)
                self.backend.change(self.target, "stop")
                self.runner.run.assert_called_with(["/usr/bin/systemctl", "stop", "--", self.target.unit])

        self.transport.side_effect = FileNotFoundError()
        self.backend.change(self.target, "stop")
        self.io.values.update(ActiveState="inactive", SubState="dead", MainPID="0", ControlGroup="")
        self.io.procs = b""
        self.io.events = b"populated 0\nfrozen 0\n"
        self.io.node = None
        self.assertTrue(self.backend.stopped(self.target))

    def test_runner_allows_only_fixed_read_only_relay_observations(self):
        runner = f.FpmCommandRunner(f.UnavailablePolicy())
        for name, values in self.relay_units.items():
            argv = ["/usr/bin/systemctl", "show", name, "--property=" + ",".join(values)]
            self.assertTrue(runner.allowed(argv, b""))
            self.assertFalse(runner.allowed(argv, b"payload"))
            self.assertFalse(runner.allowed(argv[:3] + ["--property=ExecStart"], b""))
            self.assertFalse(runner.allowed(["/usr/bin/systemctl", "start", "--", name], b""))


class Socket:
    def __init__(self,raw,peer=(100,0,0)):self.raw=raw;self.peer=peer;self.sent=b''
    def __enter__(self):return self
    def __exit__(self,*args):pass
    def settimeout(self,value):pass
    def connect(self,path):assert path==target().socket
    def getsockopt(self,*args):return struct.pack('3i',*self.peer)
    def sendall(self,raw):self.sent+=raw
    def recv(self,size):part=self.raw[:size];self.raw=self.raw[size:];return part


def ping_record(kind,data):
    padding=(-len(data)) % 8
    return struct.pack('!BBHHBB',1,kind,1,len(data),padding,0)+data+bytes(padding)


def response(body=None, headers=b'', stdout_end=True, end=bytes(8)):
    output=b'Content-type: text/plain;charset=UTF-8\r\n'+headers+b'\r\n'+(
        target().runtime.fingerprint.encode() if body is None else body)
    return ping_record(6,output)+(ping_record(6,b'') if stdout_end else b'')+ping_record(3,end)


STOCK_CACHE_HEADERS=(
    b'Expires: Thu, 01 Jan 1970 00:00:00 GMT\r\n'
    b'Cache-Control: no-cache, no-store, must-revalidate, max-age=0\r\n'
)


class PingTest(unittest.TestCase):
    def test_internal_ping_uses_fixed_non_php_uri_and_exact_peer_and_response(self):
        stream=Socket(response())
        with mock.patch.object(f.socket,'socket',return_value=stream):self.assertTrue(f.FpmPing().probe(target(),100))
        self.assertIn(b'/__sitecritter_health',stream.sent);self.assertNotIn(b'.php',stream.sent)
        self.assertEqual(b'\x00\x01'+bytes(6),stream.sent[8:16])
    def test_stock_fpm_completes_without_empty_stdout_record(self):
        raw=response(headers=STOCK_CACHE_HEADERS,stdout_end=False,end=bytes(5)+b'st-')
        with mock.patch.object(f.socket,'socket',return_value=Socket(raw)):
            self.assertTrue(f.FpmPing().probe(target(),100))

    def test_stock_ping_refuses_invalid_cache_headers_or_fastcgi_end(self):
        invalid=(
            response(headers=STOCK_CACHE_HEADERS.replace(b'no-store',b'public'),stdout_end=False),
            response(headers=STOCK_CACHE_HEADERS.splitlines(keepends=True)[0],stdout_end=False),
            response(headers=STOCK_CACHE_HEADERS+b'X-Extra: value\r\n',stdout_end=False),
            response(headers=STOCK_CACHE_HEADERS,stdout_end=False,end=b'\x00\x00\x00\x01'+bytes(4)),
            response(headers=STOCK_CACHE_HEADERS,stdout_end=False,end=bytes(4)+b'\x01'+bytes(3)),
            ping_record(3,bytes(8)),
        )
        for raw in invalid:
            with self.subTest(raw=raw), mock.patch.object(f.socket,'socket',return_value=Socket(raw)):
                with self.assertRaises(f.prep.Refused):
                    f.FpmPing().probe(target(),100)

    def test_foreign_root_pid_nonroot_peer_wrong_response_and_truncation_deny(self):
        for raw,peer in ((response(),(101,0,0)),(response(),(100,20001,20001)),(response(b'tenant echo'),(100,0,0)),(response()[:-1],(100,0,0))):
            with mock.patch.object(f.socket,'socket',return_value=Socket(raw,peer)),self.assertRaises(f.prep.Refused):f.FpmPing().probe(target(),100)
        with self.assertRaises(f.prep.Refused):f.parse_ping(b'Status: 200\r\nContent-type: text/plain\r\nContent-type: text/plain\r\n\r\n'+target().runtime.fingerprint.encode(),target())


class Policy:
    def __init__(self):self.enabled=True
    def assert_enabled(self):
        if not self.enabled:raise f.prep.Refused('revoked')


class Authority:
    def __init__(self):self.before=lambda:None;self.epoch=1
    def current(self,request,operation):
        self.before()
        return dict(intent_epoch=self.epoch,service_id=1,customer_id=2,job_id=request.job_id,attempt_id=request.attempt_id,type='service.suspend' if operation=='stop' else 'service.provision',status='running',website_path=None,hosts_sha256='a'*64)


class Targets:
    def resolve(self,snapshot,operation):return target()
    def lease(self,target,operation):return contextlib.nullcontext() # No system publication in this synthetic fixture.


class Backend:
    def __init__(self):self.effects=[];self.probes=0;self.before=lambda op:None;self.after=lambda op:None;self.health=lambda:None;self.stopped_value=True
    def change(self,target,operation):self.before(operation);self.effects.append(operation);self.after(operation)
    def healthy(self,target):
        self.probes+=1;self.health()
        return dict(master=(100,1000),workers=[(101,1010)],invocation='a'*32,socket=(1,500))
    def stopped(self,target):return self.stopped_value


class NoChown:
    def chown(self,fd,uid,gid):
        assert os.fstat(fd).st_uid==os.getuid() and uid==os.getuid() and gid==os.getgid()


def crash_start(private,public,window):
    journal=f.Journal(private,os.getuid());publisher=f.Publisher(public,os.getuid(),os.getgid(),NoChown());backend=Backend()
    lifecycle=f.Lifecycle(Authority(),Targets(),journal,publisher,backend,Clock(),Policy())
    if window=='effect':backend.after=lambda op:os._exit(17)
    else:
        original=journal.phase
        def phase(bind,value):
            if value=='ready':os._exit(18)
            return original(bind,value)
        journal.phase=phase
    lifecycle.run(f.prep.Request(10,20),'start')
    os._exit(99)


@unittest.skipIf(os.geteuid()==0,'owned journal/publication acceptance must run nonroot')
class LifecycleTest(unittest.TestCase):
    def setUp(self):
        self.temp=tempfile.TemporaryDirectory(prefix='sitecritter-fpm-owned-');self.root=Path(self.temp.name)
        (self.root/'private').mkdir(0o700);(self.root/'public').mkdir(0o700)
        self.journal=f.Journal(str(self.root/'private'),os.getuid());self.publisher=f.Publisher(str(self.root/'public'),os.getuid(),os.getgid(),NoChown())
        self.clock=Clock();self.policy=Policy();self.authority=Authority();self.backend=Backend()
        self.lifecycle=f.Lifecycle(self.authority,Targets(),self.journal,self.publisher,self.backend,self.clock,self.policy)
    def tearDown(self):self.publisher.close();self.journal.close();self.temp.cleanup()
    def document(self):return f.prep.decode((self.root/'public/service-1.json').read_bytes())
    def test_start_holds_before_effect_refresh_reobserves_stop_denies_and_stale_floor_survives(self):
        def before(op):self.assertTrue(self.document()['held'])
        self.backend.before=before
        first=self.lifecycle.run(f.prep.Request(10,20),'start');self.assertFalse(self.document()['held']);self.assertEqual(['start'],self.backend.effects)
        self.clock.now+=1_000_000_000
        retry=self.lifecycle.run(f.prep.Request(10,20),'start');self.assertEqual(first,retry);self.assertEqual(2,self.backend.probes);self.assertEqual(['start'],self.backend.effects)
        self.lifecycle.run(f.prep.Request(10,20),'refresh');self.assertEqual(3,self.backend.probes)
        self.lifecycle.run(f.prep.Request(11,21),'stop');self.assertTrue(self.document()['held']);self.assertEqual(['start','stop'],self.backend.effects)
        self.lifecycle.run(f.prep.Request(11,21),'stop');self.assertEqual(['start','stop'],self.backend.effects)
        saved=(self.root/'public/service-1.json').read_bytes()
        with self.assertRaises(f.prep.Refused):self.lifecycle.run(f.prep.Request(10,20),'start')
        self.assertEqual(saved,(self.root/'public/service-1.json').read_bytes())
    def test_database_precondition_denial_remains_held_and_stop_available(self):
        profile = f.DatabaseProfile("a" * 64, "b" * 64, "c" * 64, "d" * 64)
        bound = dataclasses.replace(target(), database=profile)
        self.lifecycle.targets = mock.Mock(resolve=mock.Mock(return_value=bound),
                                           lease=mock.Mock(side_effect=lambda *_: contextlib.nullcontext()))
        self.backend.database = mock.Mock(side_effect=f.prep.Refused("relay unavailable"))
        with self.assertRaisesRegex(f.prep.Refused, "relay unavailable"):
            self.lifecycle.run(f.prep.Request(10, 20), "start")
        self.assertEqual([], self.backend.effects)
        self.assertEqual("held", self.journal.row(bound.service_id)[5])
        self.assertTrue(self.document()["held"])
        self.lifecycle.run(f.prep.Request(11, 21), "stop")
        self.assertEqual(["stop"], self.backend.effects)
        self.backend.database.assert_called_once_with(bound)
        self.assertEqual("stopped", self.journal.row(bound.service_id)[5])

    def test_tenant_directory_drift_cannot_block_trusted_stop_target_or_hold(self):
        t=target();manifest=dict(version=1,service_id=1,customer_id=2,binary_sha256=t.binary_sha256)
        registry=mock.Mock();registry.resource.return_value=None;registry.db.execute.return_value.fetchone.return_value=(t.runtime.fingerprint,t.uid,t.gid)
        info=mock.Mock(st_mode=0o100600,st_uid=0,st_nlink=1)
        filesystem=mock.Mock();filesystem.observe.return_value=None
        # Root resources are represented by controlled readers, never real root files.
        def resolve(snapshot,operation):
            with mock.patch.object(f.prep,'trusted_file',return_value=f.prep.canonical(manifest).encode()),mock.patch.object(f.prep,'trusted_directory'),mock.patch.object(f.os,'open',return_value=999),mock.patch.object(f.os,'fstat',return_value=info),mock.patch.object(f.os,'close'),mock.patch.object(f.prep,'Registry',return_value=registry),mock.patch.object(f.prep,'NativeFilesystem',return_value=filesystem),mock.patch.object(f.prep,'NativeAccounts') as accounts,mock.patch('pwd.getpwnam',return_value=mock.Mock(pw_uid=33)),mock.patch('grp.getgrnam',return_value=mock.Mock(gr_gid=33)):
                result=f.PreparedTargets().resolve(snapshot,operation)
                if operation=='stop':accounts.assert_not_called()
                return result
        snapshot=self.authority.current(f.prep.Request(10,20),'stop')
        snapshot['website_path']='/tenant/renamed/path'
        self.assertEqual(t,resolve(snapshot,'stop'));filesystem.observe.assert_not_called()
        self.lifecycle.targets=mock.Mock(resolve=resolve)
        self.backend.before=lambda op:self.assertTrue(self.document()['held'])
        self.lifecycle.run(f.prep.Request(10,20),'stop')
        self.assertEqual(['stop'],self.backend.effects);self.assertTrue(self.document()['held'])
        snapshot['website_path']=None
        with self.assertRaises(f.prep.Refused):resolve(snapshot,'start')


    def test_epoch_aba_revokes_probe_and_refresh_rotates_without_restart(self):
        first=self.lifecycle.run(f.prep.Request(10,20),'start')
        self.authority.epoch+=2
        refreshed=self.lifecycle.run(f.prep.Request(10,20),'refresh')
        self.assertEqual(3,refreshed['intent_epoch']);self.assertGreater(refreshed['generation'],first['generation'])
        self.assertEqual(['start'],self.backend.effects)
        self.backend.health=lambda:setattr(self.authority,'epoch',5)
        with self.assertRaises(f.prep.Refused):self.lifecycle.run(f.prep.Request(10,20),'refresh')
        self.assertTrue(self.document()['held']);self.assertEqual(['start'],self.backend.effects)

    def test_renew_preserves_generation_without_denial_and_known_health_hold_recovers_readonly(self):
        first=self.lifecycle.run(f.prep.Request(10,20),'start')
        def probe():self.assertFalse(self.document()['held']);self.assertEqual(first,self.document()['binding'])
        self.backend.health=probe
        renewed=self.lifecycle.run(f.prep.Request(10,20),'refresh',renew=True)
        self.assertEqual(first,renewed);self.assertEqual(['start'],self.backend.effects)
        self.backend.health=lambda:(_ for _ in ()).throw(RuntimeError('health_lost'))
        with self.assertRaises(RuntimeError):self.lifecycle.run(f.prep.Request(10,20),'refresh',renew=True)
        self.assertTrue(self.document()['held']);self.assertEqual('held',self.journal.row(1)[5])
        self.backend.health=lambda:None
        recovered=self.lifecycle.run(f.prep.Request(10,20),'refresh',renew=True)
        self.assertGreater(recovered['generation'],first['generation']);self.assertEqual(['start'],self.backend.effects)
        self.assertFalse(self.document()['held'])

    def test_failed_start_stop_and_posteffect_revocation_remain_uncertain_never_replayed(self):
        def fail(op):raise RuntimeError('synthetic command outcome unknown')
        self.backend.after=fail
        with self.assertRaises(RuntimeError):self.lifecycle.run(f.prep.Request(10,20),'start')
        self.assertTrue(self.document()['held']);self.assertEqual('uncertain',self.journal.row(1)[5])
        self.backend.after=lambda op:None
        with self.assertRaises(f.prep.ReconciliationRequired):self.lifecycle.run(f.prep.Request(10,20),'start')
        self.assertEqual(['start'],self.backend.effects)
    def test_incomplete_stop_holds_and_never_releases(self):
        self.lifecycle.run(f.prep.Request(10,20),'start');self.backend.stopped_value=False
        with self.assertRaises(f.prep.Refused):self.lifecycle.run(f.prep.Request(11,21),'stop')
        self.assertTrue(self.document()['held']);self.assertEqual('uncertain',self.journal.row(1)[5])
    def test_health_failure_slow_probe_boot_change_and_clock_failure_hold(self):
        for failure in ('error','slow','boot','clock','publication'):
            with self.subTest(failure=failure),tempfile.TemporaryDirectory(prefix='sitecritter-fpm-fault-') as temp:
                root=Path(temp);(root/'private').mkdir(0o700);(root/'public').mkdir(0o700)
                journal=f.Journal(str(root/'private'),os.getuid());publisher=f.Publisher(str(root/'public'),os.getuid(),os.getgid(),NoChown());backend=Backend();clock=Clock()
                lifecycle=f.Lifecycle(Authority(),Targets(),journal,publisher,backend,clock,Policy())
                try:
                    def health():
                        if failure=='error':raise RuntimeError('probe failed')
                        if failure=='slow':clock.now+=f.admission.LEASE_NS
                        if failure=='boot':clock.boot='22222222-2222-2222-2222-222222222222'
                        if failure=='clock':clock.sample=mock.Mock(side_effect=RuntimeError('clock unavailable'))
                    backend.health=health
                    original=publisher.write
                    def publish(bind,value,ledger,phases):
                        if failure=='publication' and value['healthy']:clock.now+=f.admission.LEASE_NS
                        return original(bind,value,ledger,phases)
                    publisher.write=publish
                    with self.assertRaises((RuntimeError,f.prep.Refused,f.admission.Denied)):lifecycle.run(f.prep.Request(10,20),'start')
                    self.assertTrue(f.prep.decode((root/'public/service-1.json').read_bytes())['held'])
                finally:publisher.close();journal.close()

    def test_policy_revocation_after_effect_holds_and_does_not_replay(self):
        self.backend.after=lambda operation:setattr(self.policy,'enabled',False)
        with self.assertRaises(f.prep.Refused):self.lifecycle.run(f.prep.Request(10,20),'start')
        self.assertTrue(self.document()['held']);self.assertEqual('uncertain',self.journal.row(1)[5])
        self.policy.enabled=True
        with self.assertRaises(f.prep.ReconciliationRequired):self.lifecycle.run(f.prep.Request(10,20),'start')
        self.assertEqual(['start'],self.backend.effects)

    def test_published_schema_integrates_with_real_admission_reader_and_stop_denies(self):
        sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'Fixtures'))
        from FrontendEvidenceFixture import gate
        current=self.authority.current
        self.authority.current=lambda request,op:dict(current(request,op),hosts_sha256=hashlib.sha256(b'["site.customer.invalid"]').hexdigest())
        bind=self.lifecycle.run(f.prep.Request(10,20),'start')
        sql=mock.Mock();sql.current.side_effect=lambda req:dict(bind,host=req['host'])
        reader=f.admission.ReadinessStore(str(self.root/'public'),os.getuid())
        decision=f.admission.Admission(sql,reader,self.clock,enabled=True,frontend=gate(bind,'site.customer.invalid',self.clock))
        raw=f.admission.canonical(dict(version=1,operation='admit',service_id=1,customer_id=2,host='site.customer.invalid',frontend_generation=7))
        self.assertTrue(decision.allow(raw));self.clock.now+=f.admission.LEASE_NS;self.assertFalse(decision.allow(raw))
        bind=self.lifecycle.run(f.prep.Request(10,20),'refresh');self.assertFalse(decision.allow(raw))
        decision.frontend=gate(bind,'site.customer.invalid',self.clock);self.assertTrue(decision.allow(raw))
        self.lifecycle.run(f.prep.Request(11,21),'stop');self.assertFalse(decision.allow(raw))

    def test_service_lease_covers_probe_and_publication_but_other_tenant_progresses(self):
        other=f.Journal(str(self.root/'private'),os.getuid())
        try:
            def health():
                with self.assertRaises(f.prep.Refused):
                    with other.lease(1):pass
                with other.lease(2):pass
            self.backend.health=health;self.lifecycle.run(f.prep.Request(10,20),'start')
            self.lifecycle.run(f.prep.Request(11,21),'stop')
            saved=(self.root/'public/service-1.json').read_bytes()
            with self.assertRaises(f.prep.Refused):self.lifecycle.run(f.prep.Request(10,20),'refresh')
            self.assertEqual(saved,(self.root/'public/service-1.json').read_bytes())
        finally:other.close()

    def test_actual_worker_crash_after_effect_or_ready_publication_is_held_on_reopen(self):
        for window,code in (('effect',17),('publication',18)):
            with self.subTest(window=window),tempfile.TemporaryDirectory(prefix='sitecritter-fpm-crash-') as temp:
                root=Path(temp);(root/'private').mkdir(0o700);(root/'public').mkdir(0o700)
                process=multiprocessing.get_context('spawn').Process(target=crash_start,args=(str(root/'private'),str(root/'public'),window));process.start();process.join(10)
                self.assertEqual(code,process.exitcode)
                journal=f.Journal(str(root/'private'),os.getuid());publisher=f.Publisher(str(root/'public'),os.getuid(),os.getgid(),NoChown());backend=Backend()
                try:
                    lifecycle=f.Lifecycle(Authority(),Targets(),journal,publisher,backend,Clock(),Policy())
                    with self.assertRaises(f.prep.ReconciliationRequired):lifecycle.run(f.prep.Request(10,20),'start')
                    self.assertTrue(f.prep.decode((root/'public/service-1.json').read_bytes())['held']);self.assertEqual([],backend.effects)
                finally:publisher.close();journal.close()
    def test_publication_generation_fence_blocks_delayed_probe_over_new_hold(self):
        bind=self.lifecycle.hold(target(),f.prep.Request(10,20),'a'*64,1)
        self.journal.phase(bind,'publishing')
        newer=self.lifecycle.hold(target(),f.prep.Request(11,21),'a'*64,1)
        value=f.admission.lease_evidence(bind,BOOT,self.clock.now,self.clock.now,True)
        with self.assertRaises(f.prep.Refused):self.publisher.write(bind,value,self.journal,('publishing',))
        self.assertTrue(self.document()['held']);self.assertEqual(newer,self.document()['binding'])
    def test_journal_reopen_preserves_pending_and_never_reseeds(self):
        bind=self.lifecycle.hold(target(),f.prep.Request(10,20),'a'*64,1);self.journal.phase(bind,'pending_start')
        self.journal.close();self.journal=f.Journal(str(self.root/'private'),os.getuid());self.lifecycle.journal=self.journal
        with self.assertRaises(f.prep.ReconciliationRequired):self.lifecycle.run(f.prep.Request(10,20),'start')
        self.assertTrue(self.document()['held']);self.assertEqual([],self.backend.effects)
    def test_disabled_policy_no_effects_and_owned_publication_never_chowns(self):
        self.lifecycle.policy=f.UnavailablePolicy()
        with mock.patch.object(f.os,'fchown',side_effect=AssertionError('real chown forbidden')):
            with self.assertRaises(f.prep.Refused):self.lifecycle.run(f.prep.Request(10,20),'start')
            self.assertEqual([],self.backend.effects);self.assertFalse((self.root/'public/service-1.json').exists())
    def test_symlink_and_unknown_existing_publication_are_not_adopted(self):
        outside=self.root/'outside';outside.write_text('unchanged');path=self.root/'public/service-1.json';path.symlink_to(outside)
        with self.assertRaises(OSError):self.lifecycle.run(f.prep.Request(10,20),'start')
        self.assertEqual('unchanged',outside.read_text());self.assertEqual([],self.backend.effects)


if __name__=='__main__':unittest.main(verbosity=2)
