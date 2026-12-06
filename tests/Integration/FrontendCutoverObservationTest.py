"""Owned kernel process/socket cases; unit/cgroup state is explicitly synthetic.

No service command, cgroup write, protected port, installer or host activation.
These cases do not establish systemd/appliance acceptance.
"""
import array
import contextlib
import copy
import dataclasses
import io
import json
import os
from pathlib import Path
import select
import socket
import stat
import subprocess
import sys
import types
import unittest
from unittest import mock

sys.dont_write_bytecode = True
REPO = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(REPO / 'native'))
import frontend_cutover_observation as c
import frontend_serving_v2 as serving

BOOT = '11111111-1111-4111-8111-111111111111'
H = 'a' * 64
OLD = c.listener.Process(5000, 100, 0, 42, H, H)
CURRENT = c.listener.Process(6000, 200, 0, 42, H, H)
ROW = c.listener.Listener('127.0.0.1', 8080, 900, 0)


def process(p=CURRENT):
    return dict(pid=p.pid, started_ticks=p.started_ticks, uid=p.uid,
                executable_sha256=p.executable_sha256, argv_sha256=p.argv_sha256, config_sha256=H)


def endpoint(p=OLD, row=ROW):
    return dict(address=row.address, port=row.port, protocol='http', namespace_inode=p.namespace_inode,
                owner_pid=p.pid, owner_started_ticks=p.started_ticks)


def unit(pid=OLD.pid, retired=False):
    result = dict(Id=c.UNIT, Names=c.UNIT, LoadState='loaded', ActiveState='active', SubState='running',
                  UnitFileState='enabled', MainPID=str(pid), ControlGroup=c.CGROUP,
                  FragmentPath='/usr/lib/systemd/system/apache2.service', DropInPaths='',
                  NeedDaemonReload='no', TriggeredBy='', Job='', CanStart='yes')
    if retired:
        result.update(LoadState='masked', ActiveState='inactive', SubState='dead', UnitFileState='masked',
                      MainPID='0', ControlGroup='', FragmentPath='/etc/systemd/system/apache2.service', CanStart='no')
    return result


class Clock:
    def __init__(self, start=100, end=101, boot=BOOT):
        self.values = iter([(BOOT, start), (boot, end)])
    def sample(self):
        return next(self.values)


class Entry:
    def __init__(self, p, rows=()):
        self.value = p; self.rows = tuple(rows); self.fds = frozenset(row.inode for row in rows)
        self.connected = frozenset()
        self.process_reads = self.table_reads = self.fd_reads = 0
        self.hook = lambda kind, count: None
    def process(self):
        self.process_reads += 1; self.hook('process', self.process_reads); return self.value
    def listeners(self):
        self.table_reads += 1; self.hook('table', self.table_reads); return self.rows
    def sockets(self):
        self.fd_reads += 1; self.hook('fd', self.fd_reads); return self.fds
    def tcp_inodes(self):
        return frozenset(row.inode for row in self.listeners()) | self.connected


class Proc:
    def __init__(self):
        self.old = Entry(OLD, (ROW,)); self.current = Entry(CURRENT)
    @contextlib.contextmanager
    def open(self, pid):
        yield self.old if pid == OLD.pid else self.current


class Fixture:
    def __init__(self, pid=OLD.pid, proc=None, clock=None):
        self.state = unit(pid); self.group = c.Group((7, 8), (pid,), 1, 0)
        self.unit_reader = types.SimpleNamespace(read=lambda: copy.deepcopy(self.state))
        self.cgroup = types.SimpleNamespace(read=lambda: self.group)
        self.mask_reader = types.SimpleNamespace(read=lambda: c.Mask((7,9),(7,10)))
        def absent(pid): raise FileNotFoundError
        self.status = types.SimpleNamespace(read=absent)
        self.proc = proc or Proc()
        self.observer = c.CutoverObservation(self.unit_reader, self.cgroup, self.proc, self.status, clock or Clock(), self.mask_reader)
    def capture(self):
        return self.observer.capture((OLD,), [endpoint()])
    def retired(self):
        self.state = unit(retired=True); self.group = None; self.observer.clock = Clock(200, 201)
    def observe(self, baseline, current=None):
        return self.observer.observe(baseline, process() if current is None else current)


class ContractTests(unittest.TestCase):
    def ready(self):
        f = Fixture(); baseline = f.capture(); f.retired(); return f, baseline

    def test_resolute_vendor_alias_requires_exact_same_unit_and_is_opt_in(self):
        row = unit()
        canonical = dict(row,Names='apache2.service httpd.service')
        alias = dict(row,Names='httpd.service apache2.service')
        self.assertEqual(c.unit(c.normalize_vendor_alias(canonical,alias),False),row)
        with self.assertRaises(c.admission.Denied):
            c.unit(canonical,False)
        for change in (dict(Names='apache2.service httpd.service extra.service'),
                       dict(Names='apache2.service apache2.service httpd.service'),
                       dict(Names='apache2.service'),dict(Id='httpd.service'),
                       dict(FragmentPath='/tmp/apache2.service'),dict(CanStart='unknown'),
                       dict(DropInPaths='/etc/systemd/system/httpd.service.d/alias.conf')):
            with self.subTest(change=change),self.assertRaises(c.admission.Denied):
                c.normalize_vendor_alias(canonical,dict(alias,**change))
        masked = unit(retired=True)
        alias_mask = dict(masked,Id=c.ALIAS,Names=c.ALIAS,LoadState='error',NeedDaemonReload='yes')
        self.assertEqual(c.normalize_vendor_alias(masked,alias_mask),masked)
        for change in (dict(CanStart='yes'),dict(LoadState='loaded'),dict(MainPID='12'),
                       dict(FragmentPath='/etc/systemd/system/httpd.service'),dict(Job='1'),
                       dict(TriggeredBy='httpd.socket'),dict(DropInPaths='/etc/systemd/system/httpd.service.d/local.conf'),
                       dict(LoadState='not-found'),dict(Names='apache2.service httpd.service')):
            with self.subTest(change=change),self.assertRaises(c.admission.Denied):
                c.normalize_vendor_alias(masked,dict(alias_mask,**change))
        with self.assertRaises(c.admission.Denied):
            c.normalize_vendor_alias(dict(masked,NeedDaemonReload='yes'),alias_mask)
        self.assertTrue(c.ShowRunner(None,True).allowed(c.ALIAS_SHOW,b''))
        self.assertFalse(c.ShowRunner(None).allowed(c.ALIAS_SHOW,b''))
        self.assertFalse(c.ShowRunner(None,True).allowed(c.ALIAS_SHOW+['--user'],b''))
        with self.assertRaises(c.admission.Denied):
            c.UnitReader(runtime_profile='unknown-alias')

    def test_live_capture_and_two_fresh_passes_return_exact_v2_scope(self):
        f, baseline = self.ready(); value = f.observe(baseline)
        self.assertEqual(dict(started_ns=200, completed_ns=201, facts=dict(
            legacy_processes=[dict(pid=5000, started_ticks=100)], remaining_processes=[],
            legacy_listeners=[endpoint()], remaining_listeners=[])), value)
        self.assertEqual(2, f.proc.current.table_reads)
        self.assertEqual((900,), tuple(row.inode for row in baseline.listeners))

    def test_empty_existing_group_is_distinct_from_unobserved_or_populated_group(self):
        f, baseline = self.ready(); f.group = c.Group((7, 8), (), 0, 0)
        self.assertEqual([], f.observe(baseline)['facts']['remaining_processes'])
        for group in (c.Group((7, 8), (), 1, 0), c.Group((7, 8), (7777,), 0, 0), c.Group((7, 8), (), 0, 1), {}):
            f, baseline = self.ready(); f.group = group
            with self.subTest(group=group), self.assertRaisesRegex(c.admission.Denied, 'cgroup_populated'): f.observe(baseline)

    def test_stopped_but_unmasked_runtime_masked_queued_or_reloading_units_refuse(self):
        defects = dict(LoadState='loaded', UnitFileState='disabled', ActiveState='active', SubState='stop-sigterm',
                       MainPID='1', ControlGroup=c.CGROUP, FragmentPath='/tmp/fake', CanStart='yes',
                       Job='123', TriggeredBy='apache2.socket', NeedDaemonReload='yes', DropInPaths='/tmp/override',
                       Id='other.service', Names='apache2.service other.service')
        for field, value in defects.items():
            f, baseline = self.ready(); f.state[field] = value
            with self.subTest(field=field), self.assertRaises(c.admission.Denied): f.observe(baseline)
        f, baseline = self.ready(); f.state['UnitFileState'] = 'masked-runtime'
        with self.assertRaises(c.admission.Denied): f.observe(baseline)

    def test_live_or_stopped_legacy_identity_refuses_but_pid_reuse_and_zombies_do_not_serve(self):
        for state in ('R', 'S', 'D', 'T', 't', 'I'):
            f, baseline = self.ready(); f.status.read = lambda pid: (state, 1, OLD.started_ticks)
            with self.subTest(state=state), self.assertRaisesRegex(c.admission.Denied, 'still_present'): f.observe(baseline)
        for status in [('S', 1, OLD.started_ticks + 1), ('Z', 1, OLD.started_ticks), ('X', 1, OLD.started_ticks)]:
            f, baseline = self.ready(); f.status.read = lambda pid: status
            self.assertEqual([], f.observe(baseline)['facts']['remaining_processes'])

    def test_unknown_or_inaccessible_process_status_is_not_absence(self):
        for value in [('?', 1, 100), ('S', True, 100), ('S', 1, True)]:
            f, baseline = self.ready(); f.status.read = lambda pid: value
            with self.subTest(value=value), self.assertRaises(c.admission.Denied): f.observe(baseline)
        f, baseline = self.ready(); f.status.read = mock.Mock(side_effect=PermissionError())
        with self.assertRaisesRegex(c.admission.Denied, 'unavailable'): f.observe(baseline)

    def test_missing_unit_or_cgroup_evidence_is_not_an_empty_retired_service(self):
        for component in ('unit_reader','mask_reader','cgroup'):
            for error in (FileNotFoundError(),PermissionError(),OSError()):
                f,baseline=self.ready();getattr(f,component).read=mock.Mock(side_effect=error)
                with self.subTest(component=component,error=error),self.assertRaisesRegex(c.admission.Denied,'unavailable'):f.observe(baseline)

    def test_old_socket_inode_held_by_anyone_refuses_even_after_owner_exit(self):
        for index in (1, 2):
            f, baseline = self.ready()
            f.proc.current.hook = lambda kind, count: setattr(f.proc.current, 'rows', (dataclasses.replace(ROW, uid=33),)) if kind == 'table' and count == index else None
            with self.subTest(index=index), self.assertRaisesRegex(c.admission.Denied, 'socket_still_present'): f.observe(baseline)

    def test_retained_connected_socket_is_part_of_the_captured_retirement_set(self):
        f=Fixture();f.proc.old.connected=frozenset((901,));f.proc.old.fds|={901}
        baseline=f.capture();self.assertEqual((900,901),baseline.tcp_inodes);f.retired()
        f.proc.current.connected=frozenset((901,))
        with self.assertRaisesRegex(c.admission.Denied,'socket_still_present'):f.observe(baseline)

    def test_current_process_reuse_namespace_uid_exec_and_argv_drift_refuse(self):
        for key, value in dict(pid=6001, started_ticks=201, namespace_inode=43, uid=33, executable_sha256='b'*64, argv_sha256='b'*64).items():
            for index in (1, 2):
                f, baseline = self.ready()
                def hook(kind, count):
                    if kind == 'process' and count == index: f.proc.current.value = dataclasses.replace(CURRENT, **{key: value})
                f.proc.current.hook = hook
                with self.subTest(key=key,index=index), self.assertRaises(c.admission.Denied): f.observe(baseline)

    def test_unit_or_cgroup_reappearing_after_first_pass_refuses(self):
        for defect in ('unit', 'group'):
            f, baseline = self.ready()
            def hook(kind, count):
                if kind == 'table' and count == 2:
                    if defect == 'unit': f.state['Job'] = '123'
                    else: f.group = c.Group((7, 9), (), 0, 0)
            f.proc.current.hook = hook
            with self.subTest(defect=defect), self.assertRaisesRegex(c.admission.Denied, 'changed'): f.observe(baseline)

    def test_boot_change_clock_reversal_future_capture_and_exact_expiry_refuse(self):
        for clock in (Clock(200, 199), Clock(200, 200+c.admission.LEASE_NS), Clock(200, 201, 'other'), Clock(50, 51)):
            f, baseline = self.ready(); f.observer.clock = clock
            with self.assertRaises(c.admission.Denied): f.observe(baseline)
        f, baseline = self.ready(); f.observer.clock = types.SimpleNamespace(sample=lambda: ('other', 200))
        with self.assertRaises(c.admission.Denied): f.observe(baseline)

    def test_bare_constructor_or_empty_unmeasured_baseline_cannot_mint_absence(self):
        forged = c.Baseline(BOOT, 101, (OLD,), ())
        with self.assertRaisesRegex(c.admission.Denied, 'input'): c.CutoverObservation().observe(forged, process())
        with self.assertRaisesRegex(c.admission.Denied, 'approval_unavailable'): c.CutoverObservation().capture((OLD,), [endpoint()])
        with self.assertRaises(c.admission.Denied): Fixture().observer.capture((), [])

    def test_capture_fields_cannot_be_replaced_while_borrowing_its_seal(self):
        for fields in [dict(listeners=()),dict(processes=()),dict(tcp_inodes=()),dict(completed_ns=1),dict(boot='other')]:
            f, baseline = self.ready()
            with self.subTest(fields=fields),self.assertRaisesRegex(c.admission.Denied,'input'):
                f.observe(dataclasses.replace(baseline,**fields))

    def test_live_capture_requires_matching_complete_unit_group_and_processes(self):
        for defect in ('unit', 'group', 'process', 'namespace'):
            f = Fixture()
            if defect == 'unit': f.state['MainPID'] = '9000'
            if defect == 'group': f.group = c.Group((7, 8), (5000, 5001), 1, 0)
            if defect == 'process': f.proc.old.value = dataclasses.replace(OLD, started_ticks=101)
            if defect == 'namespace': f.proc.old.value = dataclasses.replace(OLD, namespace_inode=43)
            with self.subTest(defect=defect), self.assertRaises(c.admission.Denied): f.capture()

    def test_live_capture_refuses_missing_extra_foreign_or_changing_listener_inventory(self):
        for defect in ('missing', 'extra', 'uid', 'fd', 'drift'):
            f = Fixture()
            if defect == 'missing': f.proc.old.rows = ()
            if defect == 'extra': f.proc.old.rows += (dataclasses.replace(ROW, inode=901),)
            if defect == 'uid': f.proc.old.rows = (dataclasses.replace(ROW, uid=33),)
            if defect == 'fd': f.proc.old.fds = frozenset()
            if defect == 'drift':
                f.proc.old.hook = lambda kind,count: setattr(f.proc.old, 'fds', frozenset((900,901))) if kind == 'fd' and count == 2 else None
            with self.subTest(defect=defect), self.assertRaises(c.admission.Denied): f.capture()

    def test_bad_capture_fields_refuse_before_any_unit_access(self):
        bad = [((dataclasses.replace(OLD, pid=True),), [endpoint()]), ((OLD,OLD), [endpoint()]),
               ((OLD,), [endpoint(),endpoint()]), ((OLD,), [dict(endpoint(), port=True)]),
               ((OLD,), [dict(endpoint(), address='localhost')]), ((OLD,), [dict(endpoint(), owner_pid=1)]),
               ((OLD,), [dict(endpoint(), namespace_inode=True)]), ((OLD,), [dict(endpoint(), protocol='ftp')])]
        for args in bad:
            f=Fixture(); f.unit_reader.read=mock.Mock(side_effect=AssertionError('unvalidated input reached unit'))
            with self.subTest(args=args), self.assertRaises(c.admission.Denied): f.observer.capture(*args)
            f.unit_reader.read.assert_not_called()

    def test_cgroup_parser_requires_recursive_unpopulated_and_strict_unique_fields(self):
        self.assertEqual(c.Group((7,8),(),0,0),c.group_values((7,8),b'',b'populated 0\nfrozen 0\n'))
        for procs,events in [(b'1\n1\n',b'populated 0\nfrozen 0\n'),(b'',b'frozen 0\n'),(b'',b'populated 0\npopulated 1\nfrozen 0\n'),
                             (b'0\n',b'populated 0\nfrozen 0\n'),(b'',b'populated 2\nfrozen 0\n'),(b'x'*4097,b'')]:
            with self.subTest(procs=procs[:20],events=events),self.assertRaises(c.admission.Denied): c.group_values((7,8),procs,events)

    def test_partial_unit_and_cgroup_records_refuse(self):
        raw=''.join(key+'='+value+'\n' for key,value in unit(retired=True).items()).encode()
        with self.assertRaises(c.admission.Denied):c.unit_properties(raw[:-1])
        for procs,events in [(b'5000',b'populated 1\nfrozen 0\n'),(b'',b'populated 0\nfrozen 0')]:
            with self.assertRaises(c.admission.Denied):c.group_values((7,8),procs,events)

    def test_cgroup_mount_must_be_the_unified_kernel_hierarchy_without_substitution(self):
        good=b'1 0 0:42 / /sys/fs/cgroup rw - cgroup2 cgroup rw\n'
        c.cgroup_mount(good,os.makedev(0,42))
        for raw in (b'',good+good,good.replace(b'cgroup2',b'tmpfs'),good.replace(b'0:42',b'0:43'),
                    good+b'2 1 0:99 / /sys/fs/cgroup/system.slice/apache2.service rw - tmpfs tmpfs rw\n'):
            with self.subTest(raw=raw),self.assertRaises(c.admission.Denied): c.cgroup_mount(raw,os.makedev(0,42))

    def test_cgroup_reader_allows_only_final_directory_absence_and_rejects_parent_or_permission_loss(self):
        info=types.SimpleNamespace(st_uid=0,st_mode=stat.S_IFDIR|0o755,st_dev=os.makedev(0,42))
        mount=b'1 0 0:42 / /sys/fs/cgroup rw - cgroup2 cgroup rw\n'
        for missing in (c.UNIT,'system.slice','cgroup'):
            def opening(name,*args,**kwargs):
                if name==missing:raise FileNotFoundError
                return 100
            with mock.patch.object(c.os,'open',side_effect=opening),mock.patch.object(c.os,'close'),mock.patch.object(c.os,'fstat',return_value=info),mock.patch('builtins.open',return_value=io.BytesIO(mount)):
                if missing==c.UNIT:self.assertIsNone(c.CgroupReader().read())
                else:
                    with self.assertRaises(FileNotFoundError):c.CgroupReader().read()
        with mock.patch.object(c.os,'open',side_effect=PermissionError()):
            with self.assertRaises(PermissionError):c.CgroupReader().read()

    def test_mask_reader_verifies_persistent_root_symlink_and_real_null_device(self):
        def info(**change):
            values=dict(st_dev=1,st_ino=2,st_uid=0,st_gid=0,st_mode=stat.S_IFLNK|0o777,st_nlink=1,st_mtime_ns=1,st_ctime_ns=1,st_rdev=0)
            values.update(change);return types.SimpleNamespace(**values)
        directory=info(st_mode=stat.S_IFDIR|0o755)
        link=info();null=info(st_mode=stat.S_IFCHR|0o666,st_rdev=os.makedev(1,3))
        for target in ('/dev/null','/tmp/fake','../dev/null'):
            with mock.patch.object(c.os,'open',return_value=100),mock.patch.object(c.os,'close'),mock.patch.object(c.os,'fstat',return_value=directory),mock.patch.object(c.os,'readlink',return_value=target),mock.patch.object(c.os,'stat',side_effect=[link,null,link]):
                if target=='/dev/null':self.assertIsInstance(c.MaskReader().read(),c.Mask)
                else:
                    with self.assertRaises(c.admission.Denied):c.MaskReader().read()
        for bad_link,bad_null in [(info(st_uid=1000),null),(info(st_mode=stat.S_IFREG|0o644),null),(link,info(st_mode=stat.S_IFREG|0o666)),(link,info(st_mode=stat.S_IFCHR|0o666,st_rdev=1))]:
            with mock.patch.object(c.os,'open',return_value=100),mock.patch.object(c.os,'close'),mock.patch.object(c.os,'fstat',return_value=directory),mock.patch.object(c.os,'readlink',return_value='/dev/null'),mock.patch.object(c.os,'stat',side_effect=[bad_link,bad_null,link]):
                with self.assertRaises(c.admission.Denied):c.MaskReader().read()

    def test_mask_disappearance_or_rebinding_during_measurement_refuses(self):
        f,baseline=self.ready();f.mask_reader.read=mock.Mock(side_effect=[c.Mask((1,2),(1,3)),c.Mask((1,4),(1,3))])
        with self.assertRaisesRegex(c.admission.Denied,'changed'):f.observe(baseline)
        f,baseline=self.ready();f.mask_reader.read=mock.Mock(return_value=None)
        with self.assertRaisesRegex(c.admission.Denied,'mask_unavailable'):f.observe(baseline)

    def test_cgroup_files_refuse_writable_foreign_special_oversized_or_changing_content(self):
        def info(**change):
            data=dict(st_dev=1,st_ino=2,st_uid=0,st_mode=stat.S_IFREG|0o644,st_nlink=1,st_mtime_ns=1,st_ctime_ns=1);data.update(change)
            return types.SimpleNamespace(**data)
        for bad in [info(st_uid=1000),info(st_mode=stat.S_IFREG|0o666),info(st_mode=stat.S_IFIFO|0o600),info(st_nlink=2)]:
            with mock.patch.object(c.os,'open',return_value=100),mock.patch.object(c.os,'close'),mock.patch.object(c.os,'fstat',return_value=bad),mock.patch.object(c.os,'read') as read:
                with self.assertRaises(c.admission.Denied):c.group_file(100,'cgroup.procs')
                read.assert_not_called()
        for stats,parts in [([info(),info(st_ino=3)],[b'',]),([info(),info()],[b'x'*4096,b'x'])]:
            with mock.patch.object(c.os,'open',return_value=100),mock.patch.object(c.os,'close'),mock.patch.object(c.os,'fstat',side_effect=stats),mock.patch.object(c.os,'read',side_effect=parts):
                with self.assertRaises(c.admission.Denied):c.group_file(100,'cgroup.events')

    def test_fixed_systemd_reader_has_no_service_control_or_caller_argument(self):
        runner=c.ShowRunner(None)
        self.assertTrue(runner.allowed(c.SHOW,b''))
        for command in ('stop','start','mask','unmask','reload','daemon-reload'):
            self.assertFalse(runner.allowed(['/usr/bin/systemctl',command,c.UNIT],b''))
        self.assertFalse(runner.allowed(c.SHOW,b'{}'))
        self.assertFalse(runner.allowed(c.SHOW+['--user'],b''))
        raw=''.join(key+'='+value+'\n' for key,value in unit(retired=True).items()).encode()
        self.assertEqual(unit(retired=True),c.unit_properties(raw))
        for bad in (raw+b'Id=other\n',raw.replace(b'Id=',b'Unknown='),raw+b'bad\n',b'x'*8193):
            with self.assertRaises(c.admission.Denied): c.unit_properties(bad)

    def test_direct_entry_and_default_producer_remain_unavailable(self):
        result=subprocess.run([sys.executable,'-I','-S','-B',str(REPO/'native/frontend_cutover_observation.py')],capture_output=True)
        self.assertEqual((78,b'',b''),(result.returncode,result.stdout,result.stderr))
        with self.assertRaises(c.admission.Denied): serving.Producer(observer=c.CutoverObservation()).publish()


CHILD = r'''
import array,json,socket,sys
channel=socket.socket(fileno=int(sys.argv[1]))
server=socket.socket();server.setsockopt(socket.SOL_SOCKET,socket.SO_REUSEADDR,1);server.bind(('127.0.0.1',0));server.listen(1)
connections=[]
print(json.dumps(dict(port=server.getsockname()[1])),flush=True)
for command in sys.stdin:
 if command.strip()=='retain':
  channel.sendmsg([b'fd'],[(socket.SOL_SOCKET,socket.SCM_RIGHTS,array.array('i',[server.fileno()]))]);print('retained',flush=True)
 if command.strip()=='connected':
  connection,_=server.accept();connections.append(connection)
  channel.sendmsg([b'fd'],[(socket.SOL_SOCKET,socket.SCM_RIGHTS,array.array('i',[connection.fileno()]))]);print('connected',flush=True)
 if command.strip()=='stop':break
server.close();channel.close()
for connection in connections:connection.close()
'''


@unittest.skipUnless(sys.platform=='linux','Real process/socket tests require Linux.')
class KernelTests(unittest.TestCase):
    def setUp(self):
        self.cleanup=contextlib.ExitStack();self.addCleanup(self.cleanup.close)
        self.left,right=socket.socketpair();self.cleanup.callback(self.left.close)
        self.child=subprocess.Popen([sys.executable,'-I','-S','-B','-c',CHILD,str(right.fileno())],pass_fds=(right.fileno(),),
                                    stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.PIPE)
        right.close();self.cleanup.callback(self.stop)
        self.port=json.loads(self.line())['port'];self.assertGreater(self.port,1023)
        with c.listener.LinuxProc().open(self.child.pid) as entry:self.old=entry.process()
        self.f=Fixture(self.old.pid,proc=c.listener.LinuxProc(),clock=c.admission.BootClock())
        self.f.observer.status=c.Status()
        self.baseline=self.f.observer.capture((self.old,),[endpoint(self.old,c.listener.Listener('127.0.0.1',self.port,0,self.old.uid))])
        self.f.retired();self.f.observer.clock=c.admission.BootClock()

    def line(self):
        self.assertTrue(select.select([self.child.stdout],[],[],5)[0],'Child fixture did not respond')
        return self.child.stdout.readline().decode().strip()

    def stop(self):
        if self.child.poll() is None:
            self.child.stdin.write(b'stop\n');self.child.stdin.flush()
            try:self.child.wait(timeout=5)
            except subprocess.TimeoutExpired:self.child.kill();self.child.wait()
        for stream in (self.child.stdin,self.child.stdout,self.child.stderr):stream.close()

    def observe(self):
        with c.listener.LinuxProc().open(os.getpid()) as entry:current=entry.process()
        return self.f.observe(self.baseline,process(current))

    def test_actual_live_legacy_process_cannot_be_declared_gone(self):
        with self.assertRaisesRegex(c.admission.Denied,'process_still_present'):self.observe()

    def test_actual_exit_and_listener_closure_yield_measured_absence(self):
        self.stop()
        self.assertEqual([],self.observe()['facts']['remaining_listeners'])

    def test_actual_socket_transferred_to_surviving_process_prevents_retirement(self):
        self.child.stdin.write(b'retain\n');self.child.stdin.flush();self.assertEqual('retained',self.line())
        self.left.settimeout(3);_,ancillary,_,_=self.left.recvmsg(8,socket.CMSG_SPACE(array.array('i').itemsize))
        values=array.array('i');values.frombytes(ancillary[0][2]);self.assertEqual(1,len(values))
        retained=socket.socket(fileno=values[0]);self.cleanup.callback(retained.close)
        self.stop()
        with self.assertRaisesRegex(c.admission.Denied,'socket_still_present'):self.observe()
        retained.close();self.assertEqual([],self.observe()['facts']['remaining_listeners'])

    def test_actual_connected_tcp_fd_surviving_old_server_exit_prevents_retirement(self):
        client=self.cleanup.enter_context(socket.socket());client.connect(('127.0.0.1',self.port))
        self.child.stdin.write(b'connected\n');self.child.stdin.flush();self.assertEqual('connected',self.line())
        self.left.settimeout(3);_,ancillary,_,_=self.left.recvmsg(8,socket.CMSG_SPACE(array.array('i').itemsize))
        values=array.array('i');values.frombytes(ancillary[0][2]);self.assertEqual(1,len(values))
        retained=socket.socket(fileno=values[0]);self.cleanup.callback(retained.close)
        self.f.state=unit(self.old.pid);self.f.group=c.Group((7,8),(self.old.pid,),1,0)
        self.baseline=self.f.observer.capture((self.old,),[endpoint(self.old,c.listener.Listener('127.0.0.1',self.port,0,self.old.uid))])
        self.assertEqual(2,len(self.baseline.tcp_inodes))
        self.f.retired();self.f.observer.clock=c.admission.BootClock();self.stop()
        with self.assertRaisesRegex(c.admission.Denied,'socket_still_present'):self.observe()
        retained.close();self.assertEqual([],self.observe()['facts']['remaining_listeners'])

    def test_same_address_and_port_with_new_kernel_socket_is_not_the_old_listener(self):
        self.stop()
        replacement=self.cleanup.enter_context(socket.socket());replacement.setsockopt(socket.SOL_SOCKET,socket.SO_REUSEADDR,1)
        replacement.bind(('127.0.0.1',self.port));replacement.listen(1)
        self.assertEqual([],self.observe()['facts']['remaining_listeners'])


if __name__=='__main__':unittest.main(verbosity=2)
