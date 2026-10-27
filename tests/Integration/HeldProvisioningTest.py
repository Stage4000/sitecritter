"""Connected composed-native source test; owned files and virtual OS effects only."""
import hashlib
import json
import os
from pathlib import Path
import sys
import tempfile
import unittest
sys.dont_write_bytecode=True
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'Fixtures'))
import HeldProvisioningRoot as fixture
p=fixture.p


class Flow(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory(prefix='sitecritter-held-');self.root=Path(self.tmp.name)
        self.request=dict(version=1,operation='provision-held',job_id=10,attempt_id=20)
        self.epoch=1;self.customer=2;self.attempt=20;self.state='running';self.kind='service.provision';self.hook=lambda op:None
    def tearDown(self):self.tmp.cleanup()
    def sql(self,operation,request):
        self.hook(operation)
        if request.job_id!=10 or request.attempt_id!=self.attempt or self.state not in (('running','completed') if operation=='refresh' else ('running',)):raise p.Refused('fixture_stale')
        if operation=='prepare':return dict(job_id=10,attempt_id=self.attempt,service_id=1,customer_id=self.customer,website_path=None)
        if self.kind!='service.provision' and operation!='stop':raise p.Refused('fixture_superseded')
        return dict(service_id=1,customer_id=self.customer,job_id=10,attempt_id=self.attempt,type=self.kind,status=self.state,website_path=None,
            hosts_sha256=hashlib.sha256(b'[]' if operation=='stop' else b'["site.customer.invalid"]').hexdigest(),intent_epoch=self.epoch)
    def run_request(self,request=None):return json.loads(fixture.exchange(str(self.root),request or self.request,self.sql))
    def events(self):return json.loads((self.root/'virtual.json').read_text())['events']
    def test_preparation_install_before_start_observation_and_composed_exact_binding(self):
        result=self.run_request();self.assertEqual('confirmed',result['status']);self.assertEqual(20,result['binding']['attempt_id'])
        events=self.events();self.assertLess(events.index('prepared'),events.index('artifact-reload'));self.assertLess(events.index('artifact-reload'),events.index('fpm:start'));self.assertLess(events.index('fpm:start'),events.index('healthy'))
        self.assertTrue((self.root/'tenants/service-1/public').is_dir());self.assertTrue((self.root/'tenants/service-1/data').is_dir());self.assertTrue((self.root/'tenants/service-1/backups').is_dir())
        self.state='completed';self.epoch+=2
        refresh=self.run_request(dict(self.request,operation='refresh'));self.assertEqual('confirmed',refresh['status']);self.assertEqual(self.epoch,refresh['binding']['intent_epoch'])
    def test_confirmed_retry_does_not_reprepare_or_reload_known_running_target(self):
        self.assertEqual('confirmed',self.run_request()['status']);before=self.events().count('artifact-reload');approval_reads=self.events().count('installation-approval')
        self.assertEqual('confirmed',self.run_request()['status']);self.assertEqual(before,self.events().count('artifact-reload'));self.assertEqual(1,self.events().count('prepared'))
        self.attempt=21;self.epoch+=1
        self.assertEqual('confirmed',self.run_request(dict(self.request,attempt_id=21))['status']);self.assertEqual(1,self.events().count('prepared'));self.assertEqual(approval_reads,self.events().count('installation-approval'))
    def test_revocation_after_start_holds_unknown_outcome_and_blocks_replay(self):
        def revoke(operation):
            state=self.root/'virtual.json'
            if operation=='start' and state.exists() and json.loads(state.read_text())['running']:self.kind='service.suspend';raise p.Refused('fixture_superseded')
        self.hook=revoke
        self.assertEqual('unconfirmed',self.run_request()['status']);self.assertTrue(json.loads((self.root/'virtual.json').read_text())['running'])
        self.hook=lambda op:None;self.kind='service.provision'
        self.assertEqual('unconfirmed',self.run_request()['status']);self.assertEqual(1,self.events().count('fpm:start'))
    def test_foreign_request_and_known_artifact_drift_refuse(self):
        self.assertEqual('unconfirmed',self.run_request(dict(self.request,attempt_id=21))['status'])
        self.assertEqual('confirmed',self.run_request()['status'])
        (self.root/'etc/sitecritter/fpm/service-1.conf').write_text('foreign')
        self.assertEqual('unconfirmed',self.run_request()['status']);self.assertEqual(1,self.events().count('fpm:start'))
    def test_suspension_after_ready_stops_with_fresh_exact_pair(self):
        self.assertEqual('confirmed',self.run_request()['status']);self.kind='service.suspend';self.epoch+=1
        self.assertEqual('confirmed',self.run_request(dict(self.request,operation='stop'))['status']);self.assertFalse(json.loads((self.root/'virtual.json').read_text())['running'])


if __name__=='__main__':unittest.main(verbosity=2)
