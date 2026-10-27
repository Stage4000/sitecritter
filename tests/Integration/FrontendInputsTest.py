"""Pure source fixtures and in-memory SQLite only; no host/service/network I/O."""
import copy
import dataclasses
import hashlib
import json
from pathlib import Path
import sqlite3
import sys
import unittest
sys.dont_write_bytecode=True
sys.path.insert(0,str(Path(__file__).resolve().parents[2]/'native'))
import frontend_inputs as a
f=a.f
prep=a.prep


def encoded(value):return prep.canonical(value).encode()
def row(name='site.customer.invalid',service=1,customer=2,primary=1):
    return dict(domain_name=name,service_id=service,customer_id=customer,status='dns_ready',is_primary=primary)


class Policy:
    def __init__(self):self.enabled=True
    def assert_enabled(self):
        if not self.enabled:raise prep.Refused('disabled')


class MemoryFiles:
    def __init__(self):
        self.profile=dict(version=1,panel_host='panel.control.invalid',panel_public='/panel/app/public',panel_socket='/run/sitecritter-panel/control.sock')
        self.data={a.BUNDLE+'/'+name:('Synthetic staged '+name).encode() for name in a.FILES}
        self.data[a.PROFILE]=encoded(self.profile)
        self.approve();self.reads=[];self.hook=lambda path:None
    def approve(self,revision=1):
        self.data[a.APPROVAL]=encoded(dict(version=1,purpose='disabled-apache-source-staging',revision=revision,
            profile_sha256=a.digest(self.data[a.PROFILE]),files={name:a.digest(self.data[a.BUNDLE+'/'+name]) for name in a.FILES}))
    def read(self,path,mode):
        assert mode==0o644
        assert path in (a.APPROVAL,a.PROFILE) or path in [a.BUNDLE+'/'+name for name in a.FILES], 'No caller path read'
        self.reads.append(path);self.hook(path)
        if path not in self.data:raise prep.Refused('missing_root_staging')
        return self.data[path]


class Database:
    def __init__(self):
        self.db=sqlite3.connect(':memory:');self.db.row_factory=sqlite3.Row
        self.db.execute('CREATE TABLE domains(id INTEGER PRIMARY KEY, domain_name TEXT, service_id INTEGER, customer_id INTEGER, status TEXT, is_primary INTEGER)')
        self.db.execute("INSERT INTO domains VALUES(1,'site.customer.invalid',1,2,'dns_ready',1)")
        self.calls=0;self.hook=lambda:None
    def read(self,request,operation):
        before=copy.deepcopy(self.authority.snapshot)
        self.calls+=1;self.hook()
        rows=[dict(r) for r in self.db.execute('SELECT domain_name,service_id,customer_id,status,is_primary FROM domains ORDER BY id LIMIT 10001')]
        if before!=self.authority.snapshot:raise prep.Refused('frontend_inventory_epoch_changed')
        return dict(authority=before,inventory=rows)


class Authority:
    def __init__(self):
        self.snapshot=dict(service_id=1,customer_id=2,job_id=10,attempt_id=20,type='service.provision',status='running',website_path=None,
            hosts_sha256=a.digest(b'["site.customer.invalid"]'),intent_epoch=1)
        self.calls=[];self.hook=lambda:None
    def current(self,request,operation):
        self.calls.append((request.job_id,request.attempt_id,operation));self.hook()
        return self.snapshot # Deliberately aliased, so provider must copy it.


class Targets:
    def __init__(self):self.value=f.Target(1,2,20001,20001,33,33,'a'*64);self.calls=[];self.hook=lambda snapshot:None
    def resolve(self,snapshot,operation,*,frontend_generation=None):
        self.calls.append((dict(snapshot),operation));self.hook(snapshot);return self.value


class Primary:
    # Synthetic combined source mirroring CurrentFrontendInventory's same-PDO API.
    def __init__(self,authority,database):self.authority=authority;self.database=database
    def current(self,request,operation):return self.authority.current(request,operation)
    def read(self,request,operation):return self.database.read(request,operation)


class Fixture:
    def __init__(self):
        self.files=MemoryFiles();self.db=Database();self.authority=Authority();self.db.authority=self.authority;self.targets=Targets();self.policy=Policy()
        self.primary=Primary(self.authority,self.db)
        self.provider=a.Provider(self.primary,self.targets,a.RootStaging(self.files),self.policy)
    def run(self,operation='start',request=None):return self.provider.collect(request or prep.Request(10,20),operation)


class InputsTest(unittest.TestCase):
    def test_exact_bracket_prepared_target_and_immutable_disabled_capsule(self):
        x=Fixture();result=x.run()
        self.assertFalse(result.activation_allowed)
        self.assertEqual([(10,20,'start')]*2,x.authority.calls);self.assertEqual(1,x.db.calls)
        self.assertEqual(x.targets.value,result.target);self.assertEqual(encoded([row()]),result.inventory_json)
        self.assertEqual(a.digest(result.inventory_json),result.inventory_sha256)
        self.assertEqual(1,result.staging.revision)
        with self.assertRaises(dataclasses.FrozenInstanceError):result.target.customer_id=3
        x.authority.snapshot['intent_epoch']=2;x.files.profile['panel_host']='changed.invalid'
        self.assertEqual(1,prep.decode(result.authority_json)['intent_epoch'])
        self.assertEqual('panel.control.invalid',prep.decode(result.staging.profile_json)['panel_host'])
    def test_default_policy_refuses_before_any_adapter(self):
        x=Fixture();x.provider.policy=a.Unavailable()
        with self.assertRaisesRegex(prep.Refused,'unavailable'):x.run()
        self.assertEqual([],x.authority.calls);self.assertEqual([],x.files.reads);self.assertEqual(0,x.db.calls)
        with self.assertRaises(prep.Refused):a.Provider().collect(prep.Request(10,20),'start')
        with self.assertRaises(prep.Refused):a.RootStaging().read()
    def test_missing_foreign_stale_attempt_or_completed_job_refuses(self):
        for field,value in [('job_id',11),('attempt_id',21),('attempt_id',True),('status','completed'),('status','interrupted'),('type','service.suspend')]:
            with self.subTest(field=field,value=value):
                x=Fixture();x.authority.snapshot[field]=value
                with self.assertRaises(prep.Refused):x.run()
                self.assertEqual(0,x.db.calls)
        for request in [prep.Request(0,20),prep.Request(10,None),prep.Request(True,20),prep.Request('10',20)]:
            x=Fixture()
            with self.assertRaises(prep.Refused):x.run(request=request)
            self.assertEqual([],x.authority.calls)
    def test_retry_uses_only_new_pair_and_fresh_reads(self):
        x=Fixture();x.run();x.authority.snapshot['attempt_id']=21
        with self.assertRaises(prep.Refused):x.run()
        result=x.run(request=prep.Request(10,21));self.assertEqual(21,prep.decode(result.authority_json)['attempt_id'])
        self.assertEqual(2,x.db.calls)
    def test_every_changed_snapshot_field_and_global_epoch_aba_refuse(self):
        for field,value in [('intent_epoch',2),('job_id',11),('attempt_id',21),('service_id',3),('customer_id',4),('website_path','/other/public'),('type','service.reactivate'),('hosts_sha256','b'*64)]:
            with self.subTest(field=field):
                x=Fixture();x.db.hook=lambda:x.authority.snapshot.update({field:value})
                with self.assertRaises(prep.Refused):x.run()
        x=Fixture()
        def aba():
            x.db.db.execute("UPDATE domains SET domain_name='changed.customer.invalid'")
            x.authority.snapshot['intent_epoch']+=1
            x.db.db.execute("UPDATE domains SET domain_name='site.customer.invalid'")
            x.authority.snapshot['intent_epoch']+=1
        x.db.hook=aba
        with self.assertRaisesRegex(prep.Refused,'epoch_changed'):x.run()
    def test_inventory_own_digest_ownership_readiness_primary_and_global_conflicts_refuse(self):
        for sql in ["UPDATE domains SET domain_name='other.customer.invalid'","UPDATE domains SET customer_id=3",
            "UPDATE domains SET status='pending_dns'","UPDATE domains SET is_primary=0","DELETE FROM domains",
            "INSERT INTO domains VALUES(2,'alias.customer.invalid',1,2,'dns_ready',1)",
            "INSERT INTO domains VALUES(2,'site.control.invalid',3,4,'dns_ready',1)",
            "INSERT INTO domains VALUES(2,'other.customer.invalid',3,4,'dns_ready',1)",
            "INSERT INTO domains VALUES(2,'site.other.invalid',1,4,'dns_ready',0)"]:
            with self.subTest(sql=sql):
                x=Fixture();x.db.db.execute(sql)
                with self.assertRaises(prep.Refused):x.run()
    def test_sorted_inventory_digest_is_independent_of_database_row_order(self):
        x=Fixture();x.db.db.execute("INSERT INTO domains VALUES(2,'site.other.invalid',3,4,'pending_dns',0)")
        first=x.run();read=x.db.read
        def reversed_read(request,operation):
            result=read(request,operation);result['inventory'].reverse();return result
        x.db.read=reversed_read
        second=x.run();self.assertEqual(first,second)
    def test_bounded_and_noncanonical_inventory_refuses(self):
        for rows in [None,{},[row()]*10001,[row(),row()], [dict(row(),service_id=True)], [dict(row(),is_primary=True)],
            [dict(row(),customer_id='2')],[dict(row(),domain_name='SITE.customer.invalid')],[dict(row(),domain_name='site.customer.invalid.')],
            [dict(row(),domain_name='127.0.0.1')],[dict(row(),domain_name='*.customer.invalid')],[dict(row(),status='x'*65)],
            [dict(row(),unexpected=True)],[dict(row(),domain_name='site.customer.invalid:80')]]:
            with self.subTest(rows=repr(rows)[:80]):
                x=Fixture();x.db.read=lambda request,operation:dict(authority=copy.deepcopy(x.authority.snapshot),inventory=rows)
                with self.assertRaises(prep.Refused):x.run()
    def test_equal_valued_noncanonical_source_authority_refuses(self):
        for field,value in [('intent_epoch',True),('service_id',True),('intent_epoch',1.0),('customer_id',2.0)]:
            x=Fixture();x.db.read=lambda request,operation:dict(authority=dict(x.authority.snapshot,**{field:value}),inventory=[row()])
            with self.assertRaisesRegex(prep.Refused,'inventory_epoch_changed'):x.run()
    def test_stop_preserves_unhealthy_or_missing_paths_and_does_not_invent_historical_hosts(self):
        x=Fixture();x.authority.snapshot.update(type='service.suspend',hosts_sha256=a.digest(b'[]'),website_path='/missing/unhealthy')
        x.db.db.execute('DELETE FROM domains')
        result=x.run('stop');self.assertEqual(b'[]',result.inventory_json)
        self.assertEqual('stop',x.targets.calls[0][1]);self.assertFalse(hasattr(result,'historical_hosts'))
        x.db.db.execute("INSERT INTO domains VALUES(1,'site.customer.invalid',1,9,'pending_dns',0)")
        with self.assertRaises(prep.Refused):x.run('stop')
    def test_prepared_target_rebinding_and_mutating_resolver_cannot_change_anchor(self):
        x=Fixture();x.targets.value=f.Target(1,3,20001,20001,33,33,'a'*64)
        with self.assertRaises(prep.Refused):x.run()
        x=Fixture();x.authority.snapshot['website_path']='/other/public'
        with self.assertRaises(prep.Refused):x.run()
        x=Fixture();x.targets.hook=lambda snapshot:snapshot.update(intent_epoch=99)
        self.assertEqual(1,prep.decode(x.run().authority_json)['intent_epoch'])
    def test_preparation_drift_after_inventory_refuses_even_with_unchanged_primary(self):
        x=Fixture();x.db.hook=lambda:setattr(x.targets,'value',f.Target(1,2,20002,20002,33,33,'a'*64))
        with self.assertRaisesRegex(prep.Refused,'preparation_changed'):x.run()
        x=Fixture();x.db.read=lambda request,operation:dict(authority=dict(x.authority.snapshot,intent_epoch=9),inventory=[row()])
        with self.assertRaisesRegex(prep.Refused,'inventory_epoch_changed'):x.run()
    def test_profile_is_root_hash_matched_not_a_claimed_enabled_flag(self):
        for change in [dict(version=True),dict(accepted=True),dict(enabled=True),dict(panel_host='PANEL.control.invalid'),dict(panel_host='127.0.0.1'),
            dict(panel_public='/public'),dict(panel_public='/var/lib/sitecritter/public'),dict(panel_public='/var/lib/sitecritter/tenants/service-1/public'),
            dict(panel_public='/panel/../app/public'),dict(panel_socket='/run/sitecritter-fpm/scsite_1.sock'),dict(panel_socket='/run/sitecritter-panel/a/b.sock')]:
            with self.subTest(change=change):
                x=Fixture();x.files.profile.update(change);x.files.data[a.PROFILE]=encoded(x.files.profile);x.files.approve()
                with self.assertRaises(prep.Refused):x.run()
        x=Fixture();x.files.data[a.PROFILE]=encoded(dict(x.files.profile,panel_host='changed.invalid'))
        with self.assertRaisesRegex(prep.Refused,'profile_drift'):x.run()
    def test_profile_bytes_have_one_cross_language_hash_encoding(self):
        for raw in [json.dumps(MemoryFiles().profile,indent=2).encode(),encoded(MemoryFiles().profile)+b'\n',
                    json.dumps(MemoryFiles().profile,separators=(',',':')).encode()]:
            x=Fixture();x.files.data[a.PROFILE]=raw;x.files.approve()
            with self.assertRaisesRegex(prep.Refused,'profile_encoding'):x.run()
        x=Fixture();self.assertEqual(a.digest(encoded(x.files.profile)),x.run().staging.profile_sha256)
    def test_approval_bytes_match_the_php_factory_canonical_format(self):
        x=Fixture();x.files.data[a.APPROVAL]+=b'\n'
        with self.assertRaisesRegex(prep.Refused,'staging_encoding'):x.run()
    def test_exact_bundle_and_approval_schema_reject_unknown_missing_or_drift(self):
        for name in a.FILES:
            x=Fixture();x.files.data[a.BUNDLE+'/'+name]+=b' changed'
            with self.assertRaisesRegex(prep.Refused,'bundle_drift'):x.run()
        for change in [dict(version=True),dict(revision=True),dict(revision=0),dict(purpose='native-runtime-acceptance'),dict(enabled=True),dict(profile_sha256='A'*64),dict(files={})]:
            x=Fixture();value=prep.decode(x.files.data[a.APPROVAL],65536);value.update(change);x.files.data[a.APPROVAL]=encoded(value)
            with self.assertRaises(prep.Refused):x.run()
        x=Fixture();x.files.data[a.APPROVAL]=b'{"version":1,"version":1}'
        with self.assertRaises(prep.Refused):x.run()
        x=Fixture();del x.files.data[a.BUNDLE+'/'+a.FILES[0]]
        with self.assertRaises(prep.Refused):x.run()
    def test_changed_root_anchor_during_read_and_metadata_refusal_propagate(self):
        x=Fixture();changed=False
        def reanchor(path):
            nonlocal changed
            if path.startswith(a.BUNDLE+'/') and not changed:
                changed=True;x.files.approve(2)
        x.files.hook=reanchor
        with self.assertRaisesRegex(prep.Refused,'staging_changed'):x.run()
        x=Fixture()
        def untrusted(path):raise prep.Refused('artifact_file_untrusted')
        x.files.hook=untrusted
        with self.assertRaisesRegex(prep.Refused,'artifact_file_untrusted'):x.run()
    def test_staging_and_policy_rechecked_before_result_and_final_authority_is_last(self):
        x=Fixture();x.db.hook=lambda:x.files.approve(2)
        with self.assertRaisesRegex(prep.Refused,'staging_changed'):x.run()
        x=Fixture();x.db.hook=lambda:setattr(x.policy,'enabled',False)
        with self.assertRaises(prep.Refused):x.run()
        x=Fixture();calls=0
        def changed_during_reread(path):
            nonlocal calls
            if path==a.PROFILE:
                calls+=1
                if calls==2:x.authority.snapshot['intent_epoch']+=1
        x.files.hook=changed_during_reread
        with self.assertRaisesRegex(prep.Refused,'epoch_changed'):x.run()
    def test_readonly_refresh_requires_completed_exact_pair_and_never_grants_activation(self):
        x=Fixture()
        with self.assertRaises(prep.Refused):x.run('refresh')
        x.authority.snapshot['status']='completed'
        result=x.run('refresh');self.assertFalse(result.activation_allowed)
        self.assertEqual('completed',prep.decode(result.authority_json)['status'])
    def test_reproof_predecessor_is_frontend_only_strict_and_requires_ninth_pinned_body(self):
        x=Fixture();x.authority.snapshot.update(type='service.frontend_publish',runtime_job_id=1,runtime_attempt_id=2,previous_activation_id=1)
        result=x.run();self.assertEqual(1,prep.decode(result.authority_json)['previous_activation_id']);self.assertFalse(result.activation_allowed)
        with self.assertRaises(prep.Refused):f.current_snapshot(x.primary,prep.Request(10,20),'start')
        for value in (0,True,'1',-1,2**63):
            x.authority.snapshot['previous_activation_id']=value
            with self.assertRaises(prep.Refused):x.run()
        x=Fixture();approval=prep.decode(x.files.data[a.APPROVAL],65536);del approval['files']['frontend-activation.php'];x.files.data[a.APPROVAL]=encoded(approval)
        with self.assertRaises(prep.Refused):x.run()

    def test_no_refresh_or_unavailable_adapter_is_a_valid_source_input(self):
        for operation in ('renew','admit','restart',None,True):
            x=Fixture()
            with self.assertRaises(prep.Refused):x.run(operation)
            self.assertEqual([],x.authority.calls)
        for dependency in ('primary','targets','staging'):
            x=Fixture();setattr(x.provider,dependency,a.Unavailable())
            with self.assertRaises(prep.Refused):x.run()


if __name__=='__main__':unittest.main(verbosity=2)
