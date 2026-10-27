"""No live evidence producer: synthetic acceptance and memory FastCGI only."""
import copy
import hashlib
import json
import sys
from pathlib import Path
import unittest
sys.dont_write_bytecode=True
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'Fixtures'))
from FrontendEvidenceFixture import gate,fastcgi,e
import NativeAdmissionTest as old


class FrontendTest(unittest.TestCase):
    def setUp(self):self.fixture=old.AdmissionTest();self.fixture.setUp();self.a=old.a
    def engine(self):return self.fixture.engine
    def params(self):return dict(FCGI_ROLE='AUTHORIZER',FCGI_APACHE_ROLE='AUTHORIZER',SERVER_PORT='80',HTTP_HOST='site.customer.invalid',SITECRITTER_SERVICE_ID='1',SITECRITTER_CUSTOMER_ID='2',SITECRITTER_FRONTEND_GENERATION='7')
    def mutate(self,path,**changes):
        reader=self.engine().frontend.reader;value=json.loads(reader.values[path]);value.update(changes);reader.values[path]=json.dumps(value,sort_keys=True,separators=(',',':')).encode()
    def test_gate_is_required_with_no_legacy_fpm_only_fallback(self):
        self.engine().frontend=None;self.assertFalse(self.engine().allow(self.fixture.req));self.fixture.authority.current.assert_not_called()
        self.engine().frontend=e.Store();self.assertFalse(self.engine().allow(self.fixture.req));self.fixture.authority.current.assert_not_called()
    def test_current_frontend_and_fpm_allow_once_with_generation_never_sent_as_sql_authority(self):
        self.assertIn(b'Status: 200',fastcgi(self.params(),self.engine()))
        self.fixture.authority.current.assert_called_once()
        self.assertNotIn('frontend_generation',self.fixture.authority.current.call_args.args[0])
    def test_old_worker_missing_server_generation_and_spoofed_headers_deny_healthy_fpm(self):
        self.assertIn(b'Status: 403',fastcgi(dict(self.params(),SITECRITTER_FRONTEND_GENERATION='6',HTTP_SITECRITTER_FRONTEND_GENERATION='7'),self.engine()))
        missing=self.params();del missing['SITECRITTER_FRONTEND_GENERATION'];missing['HTTP_SITECRITTER_FRONTEND_GENERATION']='7'
        self.assertIn(b'Status: 403',fastcgi(missing,self.engine()))
        self.fixture.authority.current.assert_not_called()
        self.assertIn(b'Status: 200',fastcgi(dict(self.params(),HTTP_SITECRITTER_FRONTEND_GENERATION='999'),self.engine()))
    def test_held_expired_boot_profile_bundle_floor_and_malformed_evidence_fail_with_healthy_fpm(self):
        cases=[(e.ROOT+'/current.json',dict(held=True)),(e.ROOT+'/current.json',dict(healthy=False)),(e.ROOT+'/current.json',dict(generation=True)),
            (e.ROOT+'/current.json',dict(observed_ns=5_000_000_000,expires_ns=10_000_000_000)),(e.ROOT+'/current.json',dict(boot_id='other')),
            (e.ACCEPTED,dict(profile_sha256='f'*64)),(e.ACCEPTED,dict(bundle_sha256='f'*64)),(e.ACCEPTED,dict(purpose='disabled-apache-source-staging')),
            (e.ROOT+'/floor.json',dict(generation=8)),(e.ROOT+'/floor.json',dict(manifest_sha256='f'*64))]
        for path,change in cases:
            with self.subTest(path=path,change=change):
                self.setUp();self.mutate(path,**change);self.assertFalse(self.engine().allow(self.fixture.req));self.fixture.authority.current.assert_not_called()
    def test_frontend_changes_during_primary_read_cannot_publish_allow(self):
        def changed(req):self.mutate(e.ROOT+'/current.json',held=True);return dict(self.fixture.target,host=req['host'])
        self.fixture.authority.current.side_effect=changed
        self.assertFalse(self.engine().allow(self.fixture.req))
    def test_manifest_corruption_host_mismatch_and_source_candidate_are_not_proofs(self):
        reader=self.engine().frontend.reader;path=next(k for k in reader.values if '/manifests/' in k)
        reader.values[path]+=b' ';self.assertFalse(self.engine().allow(self.fixture.req))
        self.setUp();self.engine().frontend=gate(self.fixture.target,'other.customer.invalid',self.fixture.clock)
        self.assertFalse(self.engine().allow(self.fixture.req))
        self.setUp();self.engine().frontend.reader.values[e.ROOT+'/current.json']=b'{"activation_allowed":false,"generation":7}'
        self.assertFalse(self.engine().allow(self.fixture.req))
    def test_fpm_job_epoch_renewal_still_needs_current_sql_but_not_an_unrelated_routing_reload(self):
        self.fixture.target.update(job_id=30,attempt_id=40,generation=50,intent_epoch=2)
        self.fixture.evidence=self.a.lease_evidence(self.fixture.target,old.BOOT,self.fixture.clock.now,self.fixture.clock.now,True)
        self.assertTrue(self.engine().allow(self.fixture.req))
        self.fixture.authority.current.side_effect=lambda req:dict(self.fixture.target,attempt_id=39,host=req['host'])
        self.assertFalse(self.engine().allow(self.fixture.req))
    def test_oversize_or_untrusted_reader_failure_is_not_converted_to_root_trust(self):
        reader=self.engine().frontend.reader;reader.values[e.ACCEPTED]=b'x'*4097
        self.assertFalse(self.engine().allow(self.fixture.req))
        self.setUp()
        def refused(path):raise PermissionError('synthetic immutable ownership refusal')
        self.engine().frontend.reader.hook=refused;self.assertFalse(self.engine().allow(self.fixture.req))


if __name__=='__main__':unittest.main(verbosity=2)
