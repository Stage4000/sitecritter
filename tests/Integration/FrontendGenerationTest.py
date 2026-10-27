"""Owned temporary trees and fake reload interfaces only; no host commands/listeners."""
import dataclasses
import json
import os
from pathlib import Path
import sys
import tempfile
import unittest
from unittest import mock
sys.dont_write_bytecode=True
sys.path.insert(0,str(Path(__file__).resolve().parents[2]/'native'))
import frontend_generation as g
import FrontendTransportTest as old


class Backend:
    def __init__(self):self.calls=[];self.hook=lambda phase:None;self.observation=True
    def config_test(self,manifest,files):self.calls.append('config_test');self.hook('config_test')
    def reload(self,generation,digest):self.calls.append('reload');self.hook('reload')
    def observe_disabled(self,generation,digest,selector):
        self.calls.append('observe');self.hook('observe')
        return g.DisabledObservation(generation,digest,selector) if self.observation else True
    def drain_disabled(self,generation,digest,selector,obsolete):self.calls.append('drain');self.hook('drain');return g.DisabledObservation(generation,digest,selector,obsolete)


class Fixture:
    def __init__(self):
        self.temp=tempfile.TemporaryDirectory();self.root=Path(self.temp.name);self.root.chmod(0o700)
        for name in ['etc/sitecritter/frontend/generations','state','global']:(self.root/name).mkdir(parents=True,mode=0o700)
        self.files=g.Files(str(self.root),os.getuid(),os.getgid());self.files.write(g.SELECTOR,b'# synthetic installed owned selector\n',0o644)
        self.bootstrap=self.files.snapshot(g.SELECTOR);self.journal=g.Journal(str(self.root/'state'),os.getuid());self.global_journal=g.artifacts.f.ArtifactJournal(str(self.root/'global'),os.getuid())
        self.source=old.Fixture();self.backend=Backend();self.approval=None
        self.coordinator=g.Coordinator(self.source.pipeline,self.journal,self.files,self.global_journal,self,self.backend,self.bootstrap,self.source.policy)
    def close(self):self.journal.close();self.global_journal.close();self.files.close();self.temp.cleanup()
    def read(self,service):return self.approval
    def approve(self,mode='start',job=10,attempt=20):
        request=g.p.Request(job,attempt);inputs=self.source.provider.collect(request,mode);authority=g.p.decode(inputs.authority_json)
        rows=self.journal.rows();generation=rows[-1][0]+1 if rows else 1;retained=g.Coordinator.history(rows)
        rendered=self.source.pipeline.render(request,mode,generation,retained=retained);context=g.p.decode(rendered.context_json);candidate=g.p.decode(rendered.candidate_json,8*1024*1024)
        previous=g.Coordinator.owned(g.p.decode(rows[-1][5].encode(),8*1024*1024)['selector']) if rows else self.bootstrap
        self.approval=dict(version=1,purpose='disabled-apache-generation',generation=generation,parent_generation=rows[-1][0] if rows else 0,authority=authority,mode=mode,
            profile_sha256=context['profile_sha256'],bundle_sha256=context['bundle_sha256'],source_sha256=context['source_sha256'],candidate_sha256=candidate['sha256'],
            inventory_sha256=context['inventory_sha256'],retained_sha256=g.digest(g.canonical(retained)),prior_selector_sha256=g.digest(previous.raw))
        return request
    def run(self):return self.coordinator.run(self.approve(),'start')
    def stop(self):
        snap=self.source.old.authority.snapshot;snap.update(job_id=11,attempt_id=21,type='service.suspend',hosts_sha256=g.digest(b'[]'),intent_epoch=2,website_path='/missing/unhealthy')
        self.source.old.db.db.execute('DELETE FROM domains')
        request=self.approve('stop',11,21);return self.coordinator.run(request,'stop')
    def retirement(self):
        rows=self.journal.rows();last=g.p.decode(rows[-1][5].encode(),8*1024*1024);first=g.p.decode(rows[0][5].encode(),8*1024*1024)
        self.approval=dict(version=1,purpose='disabled-apache-retirement',generation=2,obsolete_generation=1,authority=last['authority'],manifest_sha256=last['manifest_sha256'],obsolete_manifest_sha256=first['manifest_sha256'])
        return g.p.Request(11,21)


class GenerationTest(unittest.TestCase):
    def make(self):x=Fixture();self.addCleanup(x.close);return x
    def test_complete_candidate_shared_pipeline_and_durable_floor_never_mint_proof(self):
        x=self.make();result=x.run();self.assertFalse(result['activation_allowed']);self.assertIsNone(result['serving_proof']);self.assertEqual(['config_test','reload','observe'],x.backend.calls)
        row=x.journal.rows()[0];self.assertEqual('disabled_observed',row[4]);record=g.p.decode(row[5].encode(),8*1024*1024)
        self.assertEqual('site.customer.invalid',record['history'][0]['hosts'][0]);self.assertEqual(3,len(record['fragments']))
        self.assertEqual(1,result['generation']);self.assertEqual([(1,10,20)],x.journal.db.execute('SELECT * FROM frontend_floor').fetchall())
        self.assertFalse((x.root/'var/lib/sitecritter/frontend-readiness/current.json').exists())
        with self.assertRaisesRegex(g.p.Refused,'request_floor'):x.run()
    def test_defaults_and_unowned_bootstrap_fail_before_writes(self):
        with self.assertRaises(g.p.Refused):g.Coordinator().run(g.p.Request(10,20),'start')
        x=self.make();x.coordinator.bootstrap=None
        with self.assertRaises(g.p.Refused):x.coordinator.run(x.approve(),'start')
        self.assertEqual([],x.journal.rows())
    def test_fake_reload_exit_without_exact_observation_is_uncertain(self):
        x=self.make();x.backend.observation=False
        with self.assertRaisesRegex(g.p.Refused,'observation_unconfirmed'):x.run()
        self.assertEqual('uncertain',x.journal.rows()[0][4])
        with self.assertRaises(g.p.ReconciliationRequired):x.run()
        self.assertEqual(1,x.backend.calls.count('reload'))
    def test_every_write_and_sync_failure_retains_uncertain_and_blocks_replay(self):
        for nth in range(1,6):
            with self.subTest(write=nth):
                x=self.make();request=x.approve();write=x.files.write;calls=0
                def broken(*args):
                    nonlocal calls
                    calls+=1
                    if calls==nth:raise OSError('synthetic write interruption')
                    return write(*args)
                with mock.patch.object(x.files,'write',broken):
                    with self.assertRaises(OSError):x.coordinator.run(request,'start')
                self.assertEqual('uncertain',x.journal.rows()[0][4]);self.assertNotIn('reload',x.backend.calls)
                with self.assertRaises(g.p.ReconciliationRequired):x.coordinator.run(request,'start')
        x=self.make();request=x.approve()
        with mock.patch.object(g.os,'fsync',side_effect=OSError('synthetic fsync')):
            with self.assertRaises(OSError):x.coordinator.run(request,'start')
        self.assertEqual('uncertain',x.journal.rows()[0][4])
    def test_partial_write_after_effect_is_not_adopted_or_cleaned(self):
        x=self.make();request=x.approve();write=x.files.write
        def failed(path,raw,mode):write(path,raw,mode);raise OSError('after durable effect')
        with mock.patch.object(x.files,'write',failed):
            with self.assertRaises(OSError):x.coordinator.run(request,'start')
        self.assertTrue((x.root/'etc/sitecritter/frontend/generations/1/000-deny.conf').exists());self.assertEqual('uncertain',x.journal.rows()[0][4])
    def test_collisions_symlinks_and_selector_substitution_are_never_overwritten(self):
        x=self.make();request=x.approve();(x.root/'etc/sitecritter/frontend/generations/1').mkdir()
        with self.assertRaises(FileExistsError):x.coordinator.run(request,'start')
        x=self.make();request=x.approve();original=x.files.read(g.SELECTOR,0o644)
        def change(phase):
            if phase=='config_test':(x.root/'etc/sitecritter/frontend/frontend.conf').write_bytes(b'# foreign\n')
        x.backend.hook=change
        with self.assertRaises(g.p.Refused):x.coordinator.run(request,'start')
        self.assertEqual(b'# foreign\n',x.files.read(g.SELECTOR,0o644));self.assertNotIn('reload',x.backend.calls)
        x=self.make();request=x.approve();path=x.root/'etc/sitecritter/frontend/frontend.conf';path.unlink();path.symlink_to('elsewhere')
        with self.assertRaises((OSError,g.p.Refused)):x.coordinator.run(request,'start')
        self.assertEqual([],x.journal.rows())
    def test_authority_changes_at_parser_reload_and_observation_boundaries_refuse(self):
        for phase in ['config_test','reload','observe']:
            x=self.make();request=x.approve()
            def mutate(at):
                if at==phase:x.source.old.authority.snapshot['intent_epoch']+=1
            x.backend.hook=mutate
            with self.assertRaises(g.p.Refused):x.coordinator.run(request,'start')
            self.assertEqual('uncertain',x.journal.rows()[0][4])
    def test_last_tenant_stop_keeps_history_default_and_panel_before_retirement(self):
        x=self.make();x.run();x.stop();rows=x.journal.rows();record=g.p.decode(rows[-1][5].encode(),8*1024*1024)
        self.assertEqual(['site.customer.invalid'],record['history'][0]['hosts']);self.assertEqual(3,len(record['fragments']))
        self.assertIn(b'000-deny.conf',x.files.read(g.SELECTOR,0o644));self.assertIn(b'010-panel.conf',x.files.read(g.SELECTOR,0o644))
        request=x.retirement();result=x.coordinator.retire(request,1);self.assertIsNone(result['serving_proof'])
        self.assertEqual('retired_disabled',x.journal.rows()[0][4]);self.assertTrue((x.root/'etc/sitecritter/frontend/generations/1/manifest.json').exists())
        self.assertFalse((x.root/'etc/sitecritter/frontend/generations/1/000-deny.conf').exists());self.assertTrue((x.root/'etc/sitecritter/frontend/generations/2/000-deny.conf').exists())
    def test_drain_and_each_retirement_unlink_failure_hold_and_preserve_floors(self):
        for nth in [0,1,2,3]:
            x=self.make();x.run();x.stop();request=x.retirement();remove=x.files.remove;calls=0
            def broken(owned):
                nonlocal calls
                calls+=1
                if calls==nth:raise OSError('synthetic unlink')
                remove(owned)
            if nth==0:x.backend.hook=lambda phase:(_ for _ in ()).throw(OSError('synthetic drain')) if phase=='drain' else None
            with mock.patch.object(x.files,'remove',broken):
                with self.assertRaises(OSError):x.coordinator.retire(request,1)
            self.assertEqual('uncertain',x.journal.rows()[-1][4]);self.assertEqual([(1,11,21)],x.journal.db.execute('SELECT * FROM frontend_floor').fetchall())
    def test_stale_completed_stop_and_changed_file_cannot_retire(self):
        x=self.make();x.run();x.stop();request=x.retirement();x.source.old.authority.snapshot['status']='completed'
        with self.assertRaises(g.p.Refused):x.coordinator.retire(request,1)
        x.source.old.authority.snapshot['status']='running';(x.root/'etc/sitecritter/frontend/generations/1/000-deny.conf').write_bytes(b'foreign')
        with self.assertRaises(g.p.Refused):x.coordinator.retire(request,1)
        self.assertEqual(b'foreign',(x.root/'etc/sitecritter/frontend/generations/1/000-deny.conf').read_bytes())
    def test_refresh_remains_readonly_and_no_completed_attempt_can_mutate(self):
        x=self.make();x.source.old.authority.snapshot['status']='completed'
        with self.assertRaises(g.p.Refused):x.coordinator.run(g.p.Request(10,20),'refresh')
        self.assertEqual([],x.journal.rows());self.assertEqual([],x.backend.calls)
    def test_fragment_and_manifest_drift_at_parser_or_observe_are_caught(self):
        for phase,name in [('config_test','000-deny.conf'),('config_test','manifest.json'),('observe','100-service-1.conf')]:
            x=self.make();request=x.approve()
            def change(at):
                if at==phase:(x.root/'etc/sitecritter/frontend/generations/1'/name).write_bytes(b'foreign')
            x.backend.hook=change
            with self.assertRaises(g.p.Refused):x.coordinator.run(request,'start')
            self.assertEqual('uncertain',x.journal.rows()[0][4])
            with self.assertRaises(g.p.ReconciliationRequired):x.global_journal.assert_clear()
    def test_pending_frontend_blocks_other_coordinated_fpm_reload_after_reopen(self):
        x=self.make();x.backend.observation=False
        with self.assertRaises(g.p.Refused):x.run()
        x.global_journal.close();x.global_journal=g.artifacts.f.ArtifactJournal(str(x.root/'global'),os.getuid())
        with self.assertRaises(g.p.ReconciliationRequired):x.global_journal.assert_clear()
        x.journal.close();x.journal=g.Journal(str(x.root/'state'),os.getuid());self.assertEqual('uncertain',x.journal.rows()[0][4])
    def test_large_retained_history_uses_dedicated_render_bound_not_global_sql(self):
        x=self.make()
        for n in range(1,90):x.source.old.db.db.execute('INSERT INTO domains VALUES(?,?,?,?,?,?)',(n+1,'h'*50+str(n)+'.customer.invalid',1,2,'dns_ready',0))
        hosts=sorted(row[0] for row in x.source.old.db.db.execute('SELECT domain_name FROM domains'))
        x.source.old.authority.snapshot['hosts_sha256']=g.digest(json.dumps(hosts,separators=(',',':')).encode())
        x.run();x.stop();render=[payload for _,payload,_ in x.source.calls if g.p.decode(payload,8*1024*1024)['operation']=='render']
        self.assertGreater(max(map(len,render)),4096);self.assertEqual(4096,g.transport.REQUEST_LIMITS['inventory']);self.assertEqual(16384,g.transport.control.bounded_process.__defaults__[1])
    def test_supported_history_capacity_is_checked_before_reserving(self):
        x=self.make()
        for n in range(1,65):x.source.old.db.db.execute('INSERT INTO domains VALUES(?,?,?,?,?,?)',(n+1,f'site{n}.origin{n}.invalid',n+1,n+2,'dns_ready',1))
        with self.assertRaises(g.p.Refused):x.coordinator.run(g.p.Request(10,20),'start')
        self.assertEqual([],x.journal.rows());self.assertEqual([],x.backend.calls)
    def test_owned_evidence_reader_requires_fixed_paths_metadata_and_complete_bytes(self):
        import frontend_evidence as e
        x=self.make();store=x.root/'var/lib/sitecritter/frontend-readiness';store.mkdir(parents=True,mode=0o700)
        (store/'manifests').mkdir(mode=0o700);(x.root/'etc/sitecritter').mkdir(exist_ok=True)
        files=g.artifacts.Files(str(x.root),os.getuid(),os.getgid());self.addCleanup(files.close);reader=e.OwnedReader(files)
        raw=b'x'*70000;path=e.ROOT+'/manifests/'+'a'*64+'.json';local=x.root/path.lstrip('/');local.write_bytes(raw);local.chmod(0o644)
        self.assertEqual(raw,reader.read(path,e.MANIFEST_LIMIT))
        with self.assertRaises(e.a.Denied):reader.read(path,4096)
        with self.assertRaises(e.a.Denied):reader.read('/etc/passwd',4096)
        local.chmod(0o600)
        with self.assertRaises(e.a.Denied):reader.read(path,e.MANIFEST_LIMIT)
        local.unlink();local.symlink_to('/etc/passwd')
        with self.assertRaises(OSError):reader.read(path,e.MANIFEST_LIMIT)
    def test_selector_rename_and_reload_interruptions_do_not_roll_back(self):
        for phase in ['rename','reload','observe']:
            x=self.make();request=x.approve();replace=x.files.replace
            def broken(*args):replace(*args);raise OSError('after rename')
            if phase=='rename':
                with mock.patch.object(x.files,'replace',broken):
                    with self.assertRaises(OSError):x.coordinator.run(request,'start')
            else:
                x.backend.hook=lambda at:(_ for _ in ()).throw(OSError('synthetic interruption')) if at==phase else None
                with self.assertRaises(OSError):x.coordinator.run(request,'start')
            self.assertNotEqual(x.bootstrap.raw,x.files.read(g.SELECTOR,0o644));self.assertEqual('uncertain',x.journal.rows()[0][4])
            with self.assertRaises(g.p.ReconciliationRequired):x.global_journal.assert_clear()
    def test_actual_prepared_resolution_reopens_shared_gate_with_readonly_token(self):
        x=self.make();target=x.source.old.targets.value;f=g.artifacts.f
        x.global_journal.begin(target,g.p.Request(10,20));x.global_journal.phase(target,g.p.Request(10,20),'installed_disabled')
        def opened():return f.ArtifactJournal(str(x.root/'global'),os.getuid())
        with mock.patch.object(f,'open_artifact_journal',side_effect=opened),mock.patch.object(f.prep,'trusted_file',return_value=b'{}'),mock.patch.object(f.PreparedTargets,'resolve_manifest',return_value=target):
            x.source.provider.targets=f.PreparedTargets()
            request=x.approve();x.coordinator.run(request,'start')
            x.global_journal.frontend_begin(2)
            with self.assertRaises(g.p.ReconciliationRequired):x.source.provider.collect(request,'start')
            x.source.provider.collect(request,'start',frontend_generation=2)
            with self.assertRaises(g.p.ReconciliationRequired):x.source.provider.collect(request,'start',frontend_generation=1)
            with self.assertRaises(g.p.ReconciliationRequired):
                with x.source.provider.targets.lease(target,'start'):pass
    def test_both_current_and_obsolete_manifests_are_revalidated_for_retirement(self):
        for generation in [1,2]:
            x=self.make();x.run();x.stop();request=x.retirement()
            (x.root/f'etc/sitecritter/frontend/generations/{generation}/manifest.json').write_bytes(b'foreign')
            with self.assertRaises(g.p.Refused):x.coordinator.retire(request,1)
            self.assertNotIn('drain',x.backend.calls)
    def test_process_death_at_durable_effect_boundaries_blocks_replay_after_reopen(self):
        import multiprocessing
        context=multiprocessing.get_context('fork')
        for boundary in ['directory','write1','write2','write3','write4','write5','rename','reload','observe','unlink1','unlink2','unlink3']:
            with self.subTest(boundary=boundary):
                x=self.make()
                if boundary.startswith('unlink'):x.run();x.stop();request=x.retirement()
                else:request=x.approve()
                def die():
                    # Reopen durable connections/descriptors in child; source SQL
                    # is the inherited private in-memory fixture, never a server.
                    x.journal.close();x.global_journal.close();x.files.close()
                    x.journal=g.Journal(str(x.root/'state'),os.getuid());x.global_journal=g.artifacts.f.ArtifactJournal(str(x.root/'global'),os.getuid());x.files=g.Files(str(x.root),os.getuid(),os.getgid())
                    x.coordinator.journal=x.journal;x.coordinator.global_journal=x.global_journal;x.coordinator.files=x.files
                    if boundary in ('reload','observe'):x.backend.hook=lambda phase:os._exit(73) if phase==boundary else None
                    else:
                        method='remove' if boundary.startswith('unlink') else 'write' if boundary.startswith('write') else 'replace' if boundary=='rename' else 'directory'
                        original=getattr(x.files,method);calls=0;number=int(boundary[-1]) if method in ('remove','write') else 1
                        def interrupted(*args):
                            nonlocal calls
                            result=original(*args);calls+=1
                            if calls==number:os._exit(73)
                            return result
                        setattr(x.files,method,interrupted)
                    if boundary.startswith('unlink'):x.coordinator.retire(request,1)
                    else:x.coordinator.run(request,'start')
                    os._exit(74)
                process=context.Process(target=die);process.start();process.join(5)
                if process.is_alive():process.terminate();process.join();self.fail('synthetic child timed out')
                self.assertEqual(73,process.exitcode)
                x.journal.close();x.journal=g.Journal(str(x.root/'state'),os.getuid())
                self.assertNotIn(x.journal.rows()[-1][4],('disabled_observed','retired_disabled'))
                with self.assertRaises(g.p.ReconciliationRequired):x.global_journal.assert_clear()
    def test_maintenance_keeps_claim_and_runtime_origin_distinct_through_coordinator(self):
        x=self.make();x.source.old.authority.snapshot.update(job_id=11,attempt_id=21,type='service.frontend_publish',runtime_job_id=10,runtime_attempt_id=20)
        request=x.approve('start',11,21);result=x.coordinator.run(request,'start')
        record=g.p.decode(x.journal.rows()[0][5].encode(),8*1024*1024)
        self.assertEqual((11,21),(record['authority']['job_id'],record['authority']['attempt_id']))
        self.assertEqual((10,20),(record['authority']['runtime_job_id'],record['authority']['runtime_attempt_id']))
        self.assertIsNone(result['serving_proof'])
        with self.assertRaises(g.p.Refused):g.artifacts.f.current_snapshot(x.source.provider.primary,request,'start')
    def test_noncanonical_missing_runtime_origin_is_not_frontend_authority(self):
        for field,value in [('runtime_job_id',True),('runtime_attempt_id',20.0),('runtime_job_id',None)]:
            x=self.make();x.source.old.authority.snapshot.update(job_id=11,attempt_id=21,type='service.frontend_publish',runtime_job_id=10,runtime_attempt_id=20)
            x.source.old.authority.snapshot[field]=value
            with self.assertRaises(g.p.Refused):x.coordinator.run(g.p.Request(11,21),'start')
            self.assertEqual([],x.journal.rows())
    def test_runtime_origin_change_after_parser_holds_maintenance_outcome(self):
        x=self.make();x.source.old.authority.snapshot.update(job_id=11,attempt_id=21,type='service.frontend_publish',runtime_job_id=10,runtime_attempt_id=20)
        request=x.approve('start',11,21)
        x.backend.hook=lambda phase:x.source.old.authority.snapshot.update(runtime_attempt_id=22) if phase=='config_test' else None
        with self.assertRaises(g.p.Refused):x.coordinator.run(request,'start')
        self.assertEqual('uncertain',x.journal.rows()[0][4]);self.assertNotIn('reload',x.backend.calls)
    def test_unknown_maintenance_generation_cannot_replay_on_new_claimed_attempt(self):
        x=self.make();x.source.old.authority.snapshot.update(job_id=11,attempt_id=21,type='service.frontend_publish',runtime_job_id=10,runtime_attempt_id=20)
        request=x.approve('start',11,21);x.backend.observation=False
        with self.assertRaises(g.p.Refused):x.coordinator.run(request,'start')
        x.source.old.authority.snapshot['attempt_id']=22
        with self.assertRaises(g.p.ReconciliationRequired):x.coordinator.run(g.p.Request(11,22),'start')
        self.assertEqual(1,x.backend.calls.count('reload'));self.assertEqual(1,len(x.journal.rows()))
    def test_global_and_service_leases_cannot_be_inverted_or_bypassed(self):
        x=self.make();request=x.approve()
        with x.global_journal.lease(0):
            with self.assertRaisesRegex(g.p.Refused,'service_busy'):x.coordinator.run(request,'start')
        with x.global_journal.lease(1):
            with self.assertRaisesRegex(g.p.Refused,'service_busy'):x.coordinator.run(request,'start')
        self.assertEqual([],x.journal.rows())


if __name__=='__main__':unittest.main(verbosity=2)
