"""Owned synthetic installation only: never systemctl, FPM, root writes or chown."""
import dataclasses
import hashlib
import multiprocessing
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest
from unittest import mock
sys.dont_write_bytecode=True
sys.path.insert(0,str(Path(__file__).resolve().parents[2]/'native'))
import fpm_artifacts as a
f=a.f
BIN=b'synthetic distribution binary'


def target(service=1,customer=2):return f.Target(service,customer,20000+service,20000+service,33,33,hashlib.sha256(BIN).hexdigest())


class Policy:
    def __init__(self):self.enabled=True
    def assert_enabled(self):
        if not self.enabled:raise f.prep.Refused('disabled')


class Authority:
    def __init__(self):self.job=10;self.attempt=20;self.customer=2;self.service=1;self.epoch=1
    def current(self,request,operation):
        assert operation=='start'
        return dict(service_id=self.service,customer_id=self.customer,job_id=self.job,attempt_id=self.attempt,type='service.provision',
                    status='running',website_path=None,hosts_sha256='a'*64,intent_epoch=self.epoch)


class Targets:
    def __init__(self):self.value=target();self.calls=0
    def resolve_manifest(self,snapshot,operation,manifest):
        self.calls+=1
        assert operation=='start'
        return self.value


class Approvals:
    def __init__(self,t=None,job=10,attempt=20):
        t=t or target();self.value=dict(version=1,purpose='install-disabled-tenant-fpm',job_id=job,attempt_id=attempt,**f.artifact_plan(t))
    def read(self,service):return f.prep.decode(f.prep.canonical(self.value).encode())


class IO:
    def __init__(self,files):self.files=files;self.node=None
    def file(self,path,limit=65536):
        if path=='/usr/sbin/php-fpm8.3':return BIN
        return self.files.read(path,0o644)
    def cgroup(self,target,leaf):return None
    def socket_info(self,target):return self.node


class Runner:
    def __init__(self):self.loaded=False;self.calls=[];self.after_reload=lambda:None;self.drift={};self.before_show=lambda:None
    def run(self,argv,payload=b''):
        assert not payload
        self.calls.append(argv)
        if argv==['/usr/bin/systemctl','daemon-reload']:
            self.loaded=True;self.after_reload();return b''
        assert argv[:2]==['/usr/bin/systemctl','show'], 'No host operations or other commands allowed in fixture'
        self.before_show()
        values=dict(LoadState='loaded' if self.loaded else 'not-found',ActiveState='inactive',SubState='dead',MainPID='0',InvocationID='',ControlGroup='',
                    FragmentPath='/etc/systemd/system/'+argv[2] if self.loaded else '',DropInPaths='',NeedDaemonReload='no',KillMode='control-group',MemoryMax='268435456',TasksMax='16',
                    UnitFileState='static' if self.loaded else '',Names=argv[2],Id=argv[2],Transient='no')
        values.update(self.drift)
        return ''.join(k+'='+values[k]+'\n' for k in argv[3][len('--property='):].split(',')).encode()


class Fixture:
    def __init__(self,root):
        self.root=Path(root)
        for part in ('etc/sitecritter/fpm','etc/sitecritter/fpm-targets','etc/systemd/system','state'):(self.root/part).mkdir(parents=True,mode=0o700,exist_ok=True)
        self.files=a.Files(str(self.root),os.getuid(),os.getgid());self.journal=f.ArtifactJournal(str(self.root/'state'),os.getuid())
        self.policy=Policy();self.authority=Authority();self.targets=Targets();self.approvals=Approvals();self.runner=Runner();self.io=IO(self.files)
        self.backend=a.Backend(self.runner,self.io)
        self.installer=a.Installer(self.authority,self.targets,self.journal,self.files,self.approvals,self.backend,self.policy)
    def close(self):self.files.close();self.journal.close()
    def run(self):return self.installer.run(f.prep.Request(self.authority.job,self.authority.attempt))
    def path(self,path):return self.root/path.lstrip('/')
    def reloads(self):return sum(argv==['/usr/bin/systemctl','daemon-reload'] for argv in self.runner.calls)


def crash(root,window):
    fixture=Fixture(root)
    original=fixture.files.write
    def write(path,raw,mode):
        original(path,raw,mode)
        if window==path:os._exit(17)
    fixture.files.write=write
    fixture.runner.after_reload=lambda:os._exit(18) if window=='reload' else None
    fixture.run();os._exit(99)


def crash_retry(root):
    fixture=Fixture(root);fixture.runner.loaded=True
    original=fixture.journal.advance
    def advance(target,request):original(target,request);os._exit(19)
    fixture.journal.advance=advance;fixture.run();os._exit(99)


@unittest.skipIf(os.geteuid()==0,'owned installation fixtures require nonroot')
class InstallTest(unittest.TestCase):
    def setUp(self):
        self.temp=tempfile.TemporaryDirectory(prefix='sitecritter-fpm-artifact-owned-');self.fx=Fixture(self.temp.name)
    def tearDown(self):self.fx.close();self.temp.cleanup()
    def test_exact_files_reload_and_observed_retry_never_start_or_enable(self):
        self.assertEqual('installed_disabled',self.fx.run());self.assertEqual(1,self.fx.reloads())
        for path,(raw,mode) in f.artifact_files(target()).items():
            self.assertEqual(raw,self.fx.files.read(path,mode));self.assertEqual(mode,self.fx.path(path).stat().st_mode&0o777)
        self.assertTrue(self.fx.journal.installed(target()));calls=len(self.fx.runner.calls)
        self.assertEqual('installed_disabled',self.fx.run());self.assertGreater(len(self.fx.runner.calls),calls);self.assertEqual(1,self.fx.reloads())
        self.assertTrue(all(argv[1] in ('show','daemon-reload') for argv in self.fx.runner.calls))
    def test_default_policy_and_default_backend_have_no_effect(self):
        self.fx.installer.policy=f.UnavailablePolicy()
        with self.assertRaises(f.prep.Refused):self.fx.run()
        self.fx.installer.policy=self.fx.policy;self.fx.installer.backend=a.UnavailableBackend()
        with self.assertRaises(f.prep.Refused):self.fx.run()
        self.assertIsNone(self.fx.journal.row(1));self.assertEqual([],self.fx.runner.calls)
        self.assertTrue(all(not self.fx.path(p).exists() for p in f.artifact_files(target())))
    def test_existing_equal_foreign_symlink_fifo_and_hardlinked_files_are_collisions(self):
        path=target().config;leaf=self.fx.path(path);outside=self.fx.root/'untouched';outside.write_bytes(b'outside')
        for kind in ('equal','foreign','symlink','fifo','hardlink'):
            with self.subTest(kind=kind):
                if kind=='equal':leaf.write_bytes(f.fpm_text(target()))
                if kind=='foreign':leaf.write_bytes(b'foreign')
                if kind=='symlink':leaf.symlink_to(outside)
                if kind=='fifo':os.mkfifo(leaf)
                if kind=='hardlink':os.link(outside,leaf)
                try:
                    with self.assertRaises(f.prep.Refused):self.fx.run()
                    self.assertIsNone(self.fx.journal.row(1));self.assertEqual(0,self.fx.reloads());self.assertEqual(b'outside',outside.read_bytes())
                finally:leaf.unlink()
    def test_all_three_artifact_collisions_preflight_before_any_write(self):
        for path,(raw,mode) in f.artifact_files(target()).items():
            with self.subTest(path=path):
                leaf=self.fx.path(path);leaf.write_bytes(raw)
                try:
                    with self.assertRaises(f.prep.Refused):self.fx.run()
                    self.assertIsNone(self.fx.journal.row(1))
                finally:leaf.unlink()
    def test_dangling_enablement_aliases_and_dropins_refuse_before_any_publication(self):
        unitdir=self.fx.root/'etc/systemd/system'
        for kind in ('wants','requires','alias','dropin'):
            with self.subTest(kind=kind):
                if kind in ('wants','requires'):
                    directory=unitdir/('multi-user.target.'+kind);directory.mkdir();leaf=directory/target().unit;leaf.symlink_to('../'+target().unit)
                elif kind=='alias':leaf=unitdir/'other.service';leaf.symlink_to(target().unit)
                else:leaf=unitdir/(target().unit+'.d');leaf.mkdir()
                try:
                    with self.assertRaises(f.prep.Refused):self.fx.run()
                    self.assertIsNone(self.fx.journal.row(1));self.assertEqual([],self.fx.runner.calls)
                finally:
                    if kind=='dropin':leaf.rmdir()
                    else:leaf.unlink()
                    if kind in ('wants','requires'):directory.rmdir()

    def test_effective_enablement_alias_transient_and_disabled_state_drift_hold(self):
        for field,value in (('UnitFileState','enabled'),('UnitFileState','enabled-runtime'),('UnitFileState','linked'),('UnitFileState','alias'),
                            ('Names',target().unit+' alias.service'),('Transient','yes'),('Id','foreign.service')):
            with self.subTest(field=field,value=value),tempfile.TemporaryDirectory() as root:
                fx=Fixture(root);fx.runner.after_reload=lambda:fx.runner.drift.update({field:value})
                try:
                    with self.assertRaises(f.prep.Refused):fx.run()
                    self.assertEqual('uncertain',fx.journal.row(1)[3]);self.assertFalse(fx.path('/etc/sitecritter/fpm-targets/service-1.json').exists())
                finally:fx.close()

    def test_bad_approval_foreign_pair_target_binary_hash_and_boolean_ids_refuse(self):
        original=f.prep.canonical(self.fx.approvals.value).encode()
        mutations=[lambda v:v.update(attempt_id=21),lambda v:v.update(job_id=True),lambda v:v.update(purpose='activate'),
                   lambda v:v['target'].update(customer_id=3),lambda v:v['files'].update({target().config:'b'*64}),lambda v:v.update(extra=True)]
        for change in mutations:
            self.fx.approvals.value=f.prep.decode(original);change(self.fx.approvals.value)
            with self.assertRaises(f.prep.Refused):self.fx.run()
            self.assertIsNone(self.fx.journal.row(1));self.assertEqual([],self.fx.runner.calls)
    def test_existing_exact_pair_authority_reader_rejects_stale_and_foreign_requests(self):
        for request in (f.prep.Request(9,20),f.prep.Request(10,19),f.prep.Request(10,21),f.prep.Request(True,20)):
            with self.assertRaises(f.prep.Refused):self.fx.installer.run(request)
        self.assertIsNone(self.fx.journal.row(1));self.assertEqual([],self.fx.runner.calls)
    def test_equal_valued_non_integer_request_identifiers_reject_before_authority_read(self):
        self.fx.authority.job=1;self.fx.authority.attempt=1
        self.fx.approvals.value.update(job_id=1,attempt_id=1)
        with mock.patch.object(self.fx.authority,'current',wraps=self.fx.authority.current) as current:
            for request in (f.prep.Request(True,1),f.prep.Request(1.0,1),f.prep.Request(1,True),f.prep.Request(1,1.0),f.prep.Request('1',1)):
                with self.assertRaises(f.prep.Refused):self.fx.installer.run(request)
            current.assert_not_called()
        self.assertIsNone(self.fx.journal.row(1));self.assertEqual([],self.fx.runner.calls)

    def test_start_refresh_share_global_installation_exclusion_and_stop_bypasses_it(self):
        self.fx.run();resolver=f.PreparedTargets()
        def journal():return f.ArtifactJournal(str(self.fx.root/'state'),os.getuid())
        with mock.patch.object(f,'open_artifact_journal',side_effect=journal):
            for operation in ('start','refresh'):
                with resolver.lease(target(),operation):
                    with self.assertRaises(f.prep.Refused):self.fx.run()
                with self.fx.journal.lease(0):
                    with self.assertRaises(f.prep.Refused):
                        with resolver.lease(target(),operation):self.fail('lifecycle bypassed installation lease')
            with self.assertRaises(f.prep.Refused):
                with resolver.lease(target(),'stop'):self.fail('stop incorrectly uses install gate')
        self.assertEqual(1,self.fx.reloads());self.assertTrue(self.fx.journal.installed(target()))

    def test_prepared_target_or_approval_rebinding_during_write_preserves_uncertainty(self):
        for change in ('tenant','epoch','target','approval'):
            with self.subTest(change=change),tempfile.TemporaryDirectory() as root:
                fx=Fixture(root);original=fx.files.write
                def write(path,raw,mode):
                    original(path,raw,mode)
                    if change=='tenant':fx.authority.customer=3
                    if change=='epoch':fx.authority.epoch+=1
                    if change=='target':fx.targets.value=target(customer=3)
                    if change=='approval':fx.approvals.value['attempt_id']+=1
                fx.files.write=write
                try:
                    with self.assertRaises(f.prep.Refused):fx.run()
                    self.assertEqual('uncertain',fx.journal.row(1)[3]);self.assertEqual(0,fx.reloads())
                finally:fx.close()
    def test_partial_write_exception_is_not_retried_or_deleted(self):
        def partial(path,raw,mode):
            leaf=self.fx.path(path);leaf.write_bytes(raw[:12]);raise OSError('synthetic interrupted write')
        self.fx.files.write=partial
        with self.assertRaises(OSError):self.fx.run()
        self.assertEqual(f.fpm_text(target())[:12],self.fx.path(target().config).read_bytes())
        with self.assertRaises(f.prep.ReconciliationRequired):self.fx.run()
        self.assertEqual(0,self.fx.reloads())
    def test_reload_failure_or_effective_drift_never_publishes_manifest(self):
        for fault in ('reload','pending_reload','dropin','active','binary'):
            with self.subTest(fault=fault),tempfile.TemporaryDirectory() as root:
                fx=Fixture(root)
                if fault=='reload':fx.runner.after_reload=lambda:(_ for _ in ()).throw(RuntimeError('reload outcome unknown'))
                if fault=='pending_reload':fx.runner.after_reload=lambda:fx.runner.drift.update(NeedDaemonReload='yes')
                if fault=='dropin':fx.runner.after_reload=lambda:fx.runner.drift.update(DropInPaths='/unexpected.conf')
                if fault=='active':fx.runner.after_reload=lambda:fx.runner.drift.update(ActiveState='active')
                if fault=='binary':fx.io.file=lambda *args: b'wrong binary'
                try:
                    with self.assertRaises((f.prep.Refused,RuntimeError)):fx.run()
                    self.assertFalse(fx.path('/etc/sitecritter/fpm-targets/service-1.json').exists())
                    if fault!='binary':
                        self.assertEqual('uncertain',fx.journal.row(1)[3])
                        with self.assertRaises(f.prep.ReconciliationRequired):fx.run()
                        self.assertEqual(1,fx.reloads())
                    else:self.assertIsNone(fx.journal.row(1))
                finally:fx.close()
    def test_process_death_after_each_write_or_reload_blocks_replay_even_after_reopen(self):
        windows=list(f.artifact_files(target()))+['reload']
        for window in windows:
            with self.subTest(window=window),tempfile.TemporaryDirectory() as root:
                worker=multiprocessing.get_context('fork').Process(target=crash,args=(root,window));worker.start();worker.join(5)
                self.assertFalse(worker.is_alive());self.assertIn(worker.exitcode,(17,18))
                fx=Fixture(root)
                try:
                    with self.assertRaises(f.prep.ReconciliationRequired):fx.run()
                    self.assertEqual([],fx.runner.calls);self.assertFalse(fx.journal.installed(target()))
                finally:fx.close()
    def test_unknown_installation_blocks_another_tenants_global_reload(self):
        self.fx.journal.begin(target(),f.prep.Request(10,20))
        t=target(2,3);self.fx.authority.service=2;self.fx.authority.customer=3;self.fx.targets.value=t;self.fx.approvals=Approvals(t)
        self.fx.installer.approvals=self.fx.approvals
        with self.assertRaises(f.prep.ReconciliationRequired):self.fx.run()
        self.assertIsNone(self.fx.journal.row(2));self.assertEqual([],self.fx.runner.calls)
    def test_global_lease_serializes_even_another_service_and_is_never_unlinked(self):
        second=f.ArtifactJournal(str(self.fx.root/'state'),os.getuid())
        try:
            with self.fx.journal.lease(0):
                with self.assertRaises(f.prep.Refused):
                    with second.lease(0):self.fail('concurrent configuration publication')
            self.assertTrue((self.fx.root/'state/service-0.lock').exists())
        finally:second.close()
    def test_no_follow_parents_or_replaced_root_and_private_file_substitution(self):
        directory=self.fx.root/'etc/sitecritter/fpm';moved=self.fx.root/'other';directory.rename(moved);directory.symlink_to(moved,target_is_directory=True)
        with self.assertRaises(OSError):self.fx.run()
        self.assertIsNone(self.fx.journal.row(1));directory.unlink();moved.rename(directory)
        self.fx.run();leaf=self.fx.path(target().config);other=self.fx.root/'outside';other.write_bytes(leaf.read_bytes());leaf.unlink();leaf.symlink_to(other)
        with self.assertRaises(OSError):self.fx.run()
        self.assertEqual('uncertain',self.fx.journal.row(1)[3])
    def test_new_attempt_observes_without_reload_and_advances_durable_floor(self):
        self.fx.run();self.fx.authority.attempt=21;self.fx.approvals.value['attempt_id']=21
        self.assertEqual('installed_disabled',self.fx.run());self.assertEqual(21,self.fx.journal.row(1)[1]);self.assertEqual(1,self.fx.reloads())
        self.fx.authority.attempt=20;self.fx.approvals.value['attempt_id']=20
        with self.assertRaises(f.prep.Refused):self.fx.run()
        self.assertEqual(21,self.fx.journal.row(1)[1])
    def test_manifest_is_not_usable_until_journal_completion_and_target_matches(self):
        self.fx.run();self.assertTrue(self.fx.journal.installed(target()))
        self.fx.journal.phase(target(),f.prep.Request(10,20),'publishing')
        self.assertFalse(self.fx.journal.installed(target()))
        with self.assertRaises(f.prep.ReconciliationRequired):self.fx.journal.assert_clear()
        self.fx.journal.phase(target(),f.prep.Request(10,20),'installed_disabled')
        self.assertFalse(self.fx.journal.installed(target(customer=3)))
    def test_short_writes_complete_but_interrupted_write_never_replays(self):
        original=a.os.write
        with mock.patch.object(a.os,'write',side_effect=lambda fd,raw:original(fd,raw[:7])):
            self.assertEqual('installed_disabled',self.fx.run())
        with tempfile.TemporaryDirectory() as root:
            fx=Fixture(root);calls=[]
            def interrupt(fd,raw):
                calls.append(fd)
                if len(calls)==1:return original(fd,raw[:7])
                raise OSError('synthetic interrupted descriptor write')
            try:
                with mock.patch.object(a.os,'write',side_effect=interrupt),self.assertRaises(OSError):fx.run()
                self.assertEqual(f.fpm_text(target())[:7],fx.path(target().config).read_bytes())
                self.assertEqual('uncertain',fx.journal.row(1)[3])
                with self.assertRaises(f.prep.ReconciliationRequired):fx.run()
            finally:fx.close()

    def test_actual_root_replacement_cannot_redirect_writes(self):
        old=self.fx.root;renamed=old.with_name(old.name+'-renamed')
        old.rename(renamed);old.mkdir(mode=0o700)
        try:
            with self.assertRaises(f.prep.Refused):self.fx.run()
            self.assertEqual([],list(old.iterdir()));self.assertIsNone(self.fx.journal.row(1))
        finally:old.rmdir();renamed.rename(old)

    def test_real_installed_journal_gate_denies_missing_pending_rebinding_and_old_schema(self):
        self.fx.run();state=self.fx.root/'state';original=f.ArtifactJournal
        with mock.patch.object(f,'ARTIFACT_STATE',str(state)),mock.patch.object(f.prep,'trusted_directory'),mock.patch.object(f.prep,'trusted_file',side_effect=lambda path,*args:Path(path).read_bytes()),mock.patch.object(f,'ArtifactJournal',side_effect=lambda directory:original(directory,os.getuid())):
            f.require_installed_artifacts(target())
            with self.assertRaises(f.prep.Refused):f.require_installed_artifacts(target(customer=3))
            self.fx.journal.phase(target(),f.prep.Request(10,20),'publishing')
            with self.assertRaises(f.prep.ReconciliationRequired):f.require_installed_artifacts(target())
            self.fx.journal.phase(target(),f.prep.Request(10,20),'installed_disabled')
            db=state/'registry.sqlite';saved=state/'saved.sqlite';db.rename(saved)
            try:
                with self.assertRaises(FileNotFoundError):f.require_installed_artifacts(target())
                self.assertFalse(db.exists())
            finally:saved.rename(db)
            self.fx.journal.db.execute('DROP TABLE artifacts')
            with self.assertRaises(f.prep.ReconciliationRequired):f.require_installed_artifacts(target())

    def test_process_death_during_retry_preserves_verification_uncertainty(self):
        self.fx.run();worker=multiprocessing.get_context('fork').Process(target=crash_retry,args=(str(self.fx.root),))
        worker.start();worker.join(5);self.assertFalse(worker.is_alive());self.assertEqual(19,worker.exitcode)
        self.assertEqual('verifying',self.fx.journal.row(1)[3]);before=list(self.fx.runner.calls)
        with self.assertRaises(f.prep.ReconciliationRequired):self.fx.run()
        self.assertEqual(before,self.fx.runner.calls)

    def test_actual_lifecycle_excludes_installation_retry_and_stop_remains_independent(self):
        import FpmLifecycleTest as fixture
        self.fx.run();private=self.fx.root/'runtime-state';public=self.fx.root/'readiness';private.mkdir(0o700);public.mkdir(0o700)
        journal=f.Journal(str(private),os.getuid());publisher=f.Publisher(str(public),os.getuid(),os.getgid(),fixture.NoChown())
        class AcceptedTargets(f.PreparedTargets):
            def resolve(self,snapshot,operation):return target()
        backend=fixture.Backend();lifecycle=f.Lifecycle(fixture.Authority(),AcceptedTargets(),journal,publisher,backend,fixture.Clock(),fixture.Policy())
        def artifact_journal():return f.ArtifactJournal(str(self.fx.root/'state'),os.getuid())
        try:
            with mock.patch.object(f,'open_artifact_journal',side_effect=artifact_journal):
                def during_start(op):
                    with self.assertRaises(f.prep.Refused):self.fx.run()
                backend.before=during_start
                lifecycle.run(f.prep.Request(10,20),'start');self.assertEqual(['start'],backend.effects)
                original=self.fx.backend.verify_disabled
                def during_verify(t):
                    before=backend.probes
                    with self.assertRaises(f.prep.Refused):lifecycle.run(f.prep.Request(10,20),'refresh')
                    self.assertEqual(before,backend.probes);return original(t)
                self.fx.backend.verify_disabled=during_verify;self.fx.run()
                backend.before=lambda op:None
                with self.fx.journal.lease(0):lifecycle.run(f.prep.Request(11,21),'stop')
                self.assertEqual(['start','stop'],backend.effects);self.assertEqual(1,self.fx.reloads())
        finally:publisher.close();journal.close()

    def test_pending_gate_is_required_for_start_refresh_but_stop_uses_trusted_manifest(self):
        resolver=f.PreparedTargets();snapshot=self.fx.authority.current(f.prep.Request(10,20),'start')
        manifest=f.artifact_files(target())['/etc/sitecritter/fpm-targets/service-1.json'][0]
        with mock.patch.object(f.prep,'trusted_file',return_value=manifest),mock.patch.object(resolver,'resolve_manifest',return_value=target()),mock.patch.object(f,'require_installed_artifacts',side_effect=f.prep.Refused('pending')) as gate:
            for op in ('start','refresh'):
                with self.assertRaises(f.prep.Refused):resolver.resolve(snapshot,op)
            self.assertEqual(target(),resolver.resolve(snapshot,'stop'));self.assertEqual(2,gate.call_count)


class GateTest(unittest.TestCase):
    def test_default_entry_cannot_be_armed_and_reload_allowlist_is_configuration_only(self):
        result=subprocess.run([sys.executable,str(Path(a.__file__)), '--install'],env={'PATH':'/usr/bin','NATIVE_ENABLED':'1'},capture_output=True,timeout=5)
        self.assertEqual(78,result.returncode);self.assertIn(b'execution_disabled',result.stdout)
        runner=a.Runner(f.UnavailablePolicy())
        self.assertTrue(runner.allowed(['/usr/bin/systemctl','daemon-reload'],b''))
        for argv in (['/usr/bin/systemctl','start','--',target().unit],['/usr/bin/systemctl','enable',target().unit],['/bin/sh','-c','id'],['/usr/bin/systemctl','daemon-reload','extra']):self.assertFalse(runner.allowed(argv,b''))
        with mock.patch.object(f.prep.subprocess,'Popen',side_effect=AssertionError('no actual commands')):
            with self.assertRaises(f.prep.Refused):runner.run(['/usr/bin/systemctl','daemon-reload'])


if __name__=='__main__':unittest.main(verbosity=2)
