"""Owned temporary trees and explicit fake observations; never host acceptance."""
import copy
import json
import os
from pathlib import Path
import sys
import tempfile
import unittest
from unittest import mock
sys.dont_write_bytecode=True
sys.path.insert(0,str(Path(__file__).resolve().parents[2]/'native'))
import frontend_renewal as r
import FrontendTransportTest as old

class Fixture:
    def __init__(self,state=None):
        self.source=old.Fixture();self.channel=self.source.channel;self.channel.runner=self
        self.temp=tempfile.TemporaryDirectory();self.root=Path(self.temp.name);self.root.chmod(0o700)
        (self.root/'journal').mkdir(mode=0o700);(self.root/'global').mkdir(mode=0o700)
        path=self.root/r.ROOT.lstrip('/');path.mkdir(parents=True,mode=0o700)
        self.files=r.g.Files(str(self.root),os.getuid(),os.getgid());self.journal=r.Journal(self.root/'journal',os.getuid())
        self.global_journal=r.g.artifacts.f.ArtifactJournal(self.root/'global',os.getuid())
        self.now=100000000000;self.boot='11111111-1111-4111-8111-111111111111';self.denied=False;self.phase='pending';self.hook=lambda:None
        staged=self.source.staging.read()
        ctx=dict(activation_id=1,job_id=11,attempt_id=21,service_id=1,pins=dict(generation=9,profile_sha256=staged.profile_sha256,bundle_sha256=staged.bundle_sha256,source_sha256='d'*64))
        receipt=dict(version=2,purpose='serving-frontend-v2',context_sha256=r.sha(r.php_json(ctx)),manifest_sha256='a'*64,artifact_sha256='b'*64,generation=9)
        self.state=state if state is not None else dict(context=ctx,receipt=receipt,lease={})
        if state is None:self.lease(1)
        self.accepted=copy.deepcopy(self.state['context']);self.accepted_receipt=copy.deepcopy(self.state['receipt'])
        self.coordinator=r.Coordinator(r.Primary(self.channel),self,self.files,self.journal,self.global_journal)
    def close(self):self.global_journal.close();self.journal.close();self.files.close();self.temp.cleanup()
    def lease(self,sequence):
        ctx=self.state['context'];self.state['lease']=dict(version=1,purpose='frontend-observation-renewal',context_sha256=r.sha(r.php_json(ctx)),receipt_sha256=r.sha(r.php_json(self.state['receipt'])),generation=ctx['pins']['generation'],sequence=sequence,boot_id=self.boot,observed_ns=self.now,expires_ns=self.now+5000000000)
    def request(self):return dict(activation_id=self.state['context']['activation_id'],job_id=self.state['context']['job_id'],attempt_id=self.state['context']['attempt_id'],sequence=self.state['lease']['sequence'])
    def run(self,argv,payload,limit):
        req=r.p.decode(payload);op=req['operation'];assert req==dict(self.request(),version=1,operation=op);assert limit==65536
        if (op=='renewal' and self.phase!='pending') or (op=='renewal-check' and self.phase!='clear'):raise r.p.Refused('synthetic_phase')
        assert argv==r.g.transport.source_argv(self.source.policy,op)
        staged=self.source.staging.read();reply=dict(version=1,operation=op,source_sha256='d'*64,profile_sha256=staged.profile_sha256,bundle_sha256=staged.bundle_sha256,result=self.state)
        return json.dumps(reply,separators=(',',':')).encode()
    def sample(self):return self.boot,self.now
    def verify(self,state):
        self.hook()
        if self.denied or state['context']!=self.accepted or state['receipt']!=self.accepted_receipt:raise r.p.Refused('synthetic_prior_root_or_observations_missing')
    def renew(self):return self.coordinator.run(self.request())

class RootRenewalTest(unittest.TestCase):
    def make(self):x=Fixture();self.addCleanup(x.close);return x
    def test_connected_channel_owned_store_restart_and_next_sequence(self):
        x=self.make();lease=x.renew();self.assertEqual(1,lease['sequence']);self.assertEqual('complete',x.journal.row(1)[3])
        x.journal.close();x.journal=r.Journal(x.root/'journal',os.getuid());x.coordinator.journal=x.journal
        x.now+=1000000000;x.lease(2);self.assertEqual(2,x.renew()['sequence']);self.assertEqual(2,len(list((x.root/r.ROOT.lstrip('/')).glob('*.json'))))
    def test_duplicate_regressed_skipped_sequence_and_changed_core_refuse(self):
        for variant in ('duplicate','regressed','skip','core','boot','time','receipt'):
            x=self.make();x.renew();x.now+=1000000000;x.lease(2)
            if variant=='duplicate':x.lease(1)
            if variant=='regressed':x.lease(0)
            if variant=='skip':x.lease(3)
            if variant=='core':x.state['context']['attempt_id']+=1;x.accepted=copy.deepcopy(x.state['context']);x.lease(2)
            if variant=='boot':x.boot='22222222-2222-4222-8222-222222222222';x.lease(2)
            if variant=='receipt':x.state['receipt']['artifact_sha256']='c'*64;x.accepted_receipt=copy.deepcopy(x.state['receipt']);x.lease(2)
            if variant=='time':x.now-=1000000000;x.lease(2)
            with self.assertRaises((r.p.Refused,AssertionError)):x.renew()
            self.assertEqual(1,x.journal.row(1)[2])
    def test_missing_prior_root_observation_never_reserves(self):
        x=self.make();x.denied=True
        with self.assertRaises(r.p.Refused):x.renew()
        self.assertIsNone(x.journal.row(1))
    def test_committed_clear_is_readonly_current_but_cannot_write(self):
        x=self.make();x.renew();x.phase='clear';x.coordinator.assert_current(x.state,x.request())
        with self.assertRaises(r.p.Refused):x.renew()
    def test_fresh_nested_bool_float_substitution_is_not_equal_authority(self):
        for value in (True,1.0):
            x=self.make();read=x.coordinator.primary.read;calls=0
            def changed(request):
                nonlocal calls
                calls+=1;state=read(request)
                if calls>1:state['context']['activation_id']=value
                return state
            with mock.patch.object(x.coordinator.primary,'read',side_effect=changed):
                with self.assertRaises(r.p.Refused):x.renew()
            self.assertIsNone(x.journal.row(1))
    def test_real_root_policy_accepts_only_pinned_read_profile_and_refuses_legacy_sql(self):
        import NativeCompositionTest as native
        io=native.IO();io.config['grant_policy']='activation-read-v1';io.seal()
        with native.role('root',io):
            policy=native.c.Policy('root',io)
            self.assertEqual('activation-read-v1',policy.config['grant_policy'])
            with mock.patch.object(native.c,'bounded_process') as spawn:
                with self.assertRaises(native.c.Unavailable):native.c.Sql(policy).call('refresh',dict(version=1,job_id=11,attempt_id=21))
                spawn.assert_not_called()
            io.config['grant_policy']='legacy-v1';io.seal()
            with self.assertRaises(native.c.Unavailable):policy.assert_enabled()
    def test_root_policy_read_profile_malformed_and_unapproved_config_refuse(self):
        import NativeCompositionTest as native
        for value in (True,1,'all','legacy-v1'):
            io=native.IO();io.config['grant_policy']=value;io.seal()
            with native.role('root',io),self.assertRaises(native.c.Unavailable):native.c.Policy('root',io)
        io=native.IO();io.config['grant_policy']='activation-read-v1';io.data[native.c.CONFIG]=native.raw(io.config)
        with native.role('root',io),self.assertRaises(native.c.Unavailable):native.c.Policy('root',io)
    def test_default_is_unavailable(self):
        with self.assertRaises(r.p.Refused):r.Coordinator().run(dict(activation_id=1,job_id=11,attempt_id=21,sequence=1))
    def test_symlink_and_existing_file_collision_preserve_pending(self):
        for kind in ('symlink','file'):
            x=self.make();path=x.root/r.Coordinator.path(x.state).lstrip('/')
            if kind=='symlink':path.symlink_to(x.root/'missing')
            else:path.write_text('unmanaged');path.chmod(0o644)
            with self.assertRaises(OSError):x.renew()
            self.assertEqual('pending',x.journal.row(1)[3])
            with self.assertRaises(r.p.ReconciliationRequired):x.renew()
    def test_write_fsync_and_completion_uncertainty_never_replay(self):
        for boundary in ('write','fsync','complete','after-write'):
            x=self.make()
            if boundary=='write':target=x.files;name='write';effect=OSError('synthetic write')
            elif boundary=='fsync':target=os;name='fsync';effect=OSError('synthetic fsync')
            elif boundary=='complete':target=x.journal;name='complete';effect=OSError('synthetic commit')
            else:
                write=x.files.write
                def effect(*args):write(*args);raise OSError('synthetic uncertain return')
                target=x.files;name='write'
            with mock.patch.object(target,name,side_effect=effect):
                with self.assertRaises(OSError):x.renew()
            self.assertEqual('pending',x.journal.row(1)[3])
            with self.assertRaises(r.p.ReconciliationRequired):x.renew()
    def test_revocation_after_write_leaves_pending(self):
        x=self.make();write=x.files.write
        def revoke(*args):write(*args);x.denied=True
        with mock.patch.object(x.files,'write',side_effect=revoke):
            with self.assertRaises(r.p.Refused):x.renew()
        self.assertEqual('pending',x.journal.row(1)[3])
    def test_global_then_service_leases_exclude_competitor(self):
        x=self.make();other=r.Journal(x.root/'journal',os.getuid());self.addCleanup(other.close)
        with other.lease(0):
            with self.assertRaises(r.p.Refused):x.renew()
        self.assertIsNone(x.journal.row(1))
    def test_changed_source_role_profile_bundle_and_lease_refuse(self):
        for field in ('role','source_sha256','profile_sha256','bundle_sha256','generation','expired'):
            x=self.make()
            if field=='role':x.source.policy.role='admission'
            elif field=='generation':x.state['lease']['generation']=True
            elif field=='expired':x.now+=5000000000
            else:x.state['context']['pins'][field]='f'*64;x.lease(1)
            with self.assertRaises((r.p.Refused,KeyError)):x.renew()
            self.assertIsNone(x.journal.row(1))
    def test_shared_artifact_global_service_and_uncertainty_gate(self):
        for lease in (0,1):
            x=self.make();other=r.g.artifacts.f.ArtifactJournal(x.root/'global',os.getuid());self.addCleanup(other.close)
            with other.lease(lease):
                with self.assertRaises(r.p.Refused):x.renew()
            self.assertIsNone(x.journal.row(1))
        x=self.make();x.global_journal.frontend_begin(10)
        with self.assertRaises(r.p.ReconciliationRequired):x.renew()
        self.assertIsNone(x.journal.row(1))
        x=self.make();x.renew();x.phase='clear';x.global_journal.frontend_begin(10)
        with self.assertRaises(r.p.ReconciliationRequired):x.coordinator.assert_current(x.state,x.request())
    def test_global_uncertainty_fences_another_generation(self):
        x=self.make()
        with mock.patch.object(x.files,'write',side_effect=OSError('synthetic')):
            with self.assertRaises(OSError):x.renew()
        x.state['context']['pins']['generation']=10;x.accepted=copy.deepcopy(x.state['context']);x.state['receipt'].update(generation=10,context_sha256=r.sha(r.php_json(x.state['context'])));x.accepted_receipt=copy.deepcopy(x.state['receipt']);x.lease(1)
        with self.assertRaises(r.p.ReconciliationRequired):x.renew()

if __name__=='__main__':unittest.main(verbosity=2)
