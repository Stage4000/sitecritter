"""Admission source tests; root readiness/health are synthetic, never activated."""
import copy
import hashlib
import importlib.util
import os
from pathlib import Path
import tempfile
import unittest
import sys
from unittest import mock

sys.dont_write_bytecode=True
spec=importlib.util.spec_from_file_location("admission",Path(__file__).resolve().parents[2]/"native/request_admission.py")
a=importlib.util.module_from_spec(spec);spec.loader.exec_module(a)
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/"Fixtures"))
from FrontendEvidenceFixture import gate
BOOT="11111111-1111-1111-1111-111111111111"


class Clock:
    def __init__(self):self.boot=BOOT;self.now=10_000_000_000
    def sample(self):return self.boot,self.now


class AdmissionTest(unittest.TestCase):
    def setUp(self):
        self.target=dict(intent_epoch=1,service_id=1,customer_id=2,job_id=3,attempt_id=4,generation=5,target_fingerprint="a"*64,hosts_sha256=hashlib.sha256(b'["site.customer.invalid"]').hexdigest())
        self.req=a.canonical(dict(version=1,operation="admit",host="site.customer.invalid",service_id=1,customer_id=2,frontend_generation=7))
        self.clock=Clock()
        self.evidence=a.lease_evidence(self.target,BOOT,self.clock.now,self.clock.now,True)
        self.store=mock.Mock();self.store.read.side_effect=lambda service:a.canonical(self.evidence)
        self.authority=mock.Mock();self.authority.current.side_effect=lambda req:dict(self.target,host=req["host"])
        self.frontend=gate(self.target,"site.customer.invalid",self.clock)
        self.engine=a.Admission(self.authority,self.store,self.clock,enabled=True,frontend=self.frontend)

    def test_disabled_default_never_queries_or_reads(self):
        engine=a.Admission(self.authority,self.store,self.clock)
        self.assertFalse(engine.allow(self.req));self.store.read.assert_not_called();self.authority.current.assert_not_called()
        self.assertEqual(b'{"status":"deny","version":1}\n',engine.handle(self.req))

    def test_each_decision_fresh_no_cache_and_root_read_twice(self):
        self.assertTrue(self.engine.allow(self.req));self.assertTrue(self.engine.allow(self.req))
        self.assertEqual(2,self.authority.current.call_count);self.assertEqual(4,self.store.read.call_count)
        self.authority.current.side_effect=RuntimeError("SQL PRIVATE MARKER")
        self.assertEqual(b'{"status":"deny","version":1}\n',self.engine.handle(self.req))

    def test_all_bindings_must_match_and_tenant_cannot_be_selected_by_evidence(self):
        for field in self.target:
            original=self.target[field]
            self.target[field]="c"*64 if isinstance(original,str) else original+1
            self.assertFalse(self.engine.allow(self.req),field)
            self.target[field]=original
        self.assertTrue(self.engine.allow(self.req))
        self.authority.current.side_effect=lambda req:dict(self.target,host="foreign.invalid")
        self.assertFalse(self.engine.allow(self.req))

    def test_expiry_includes_suspend_exact_boundary_future_observation_and_reboot(self):
        self.clock.now+=a.LEASE_NS-1;self.assertTrue(self.engine.allow(self.req))
        self.clock.now+=1;self.assertFalse(self.engine.allow(self.req))
        self.clock.now=9_999_999_999;self.assertFalse(self.engine.allow(self.req))
        self.clock.now=10_000_000_000;self.clock.boot="22222222-2222-2222-2222-222222222222"
        self.assertFalse(self.engine.allow(self.req))

    def test_observation_start_not_publication_bounds_lease_and_slow_checks_fail(self):
        result=a.lease_evidence(self.target,BOOT,10,4_000_000_010,True)
        self.assertEqual(5_000_000_010,result["expires_ns"])
        for start,end,healthy in ((10,5_000_000_010,True),(20,10,True),(True,20,True),(10,20,1),(10,20,False)):
            with self.assertRaises(a.Denied):a.lease_evidence(self.target,BOOT,start,end,healthy)
        with mock.patch.object(a.time,"clock_gettime_ns",return_value=123) as clock, mock.patch.object(a.Path,"read_text",return_value=BOOT):
            self.assertEqual((BOOT,123),a.BootClock().sample());clock.assert_called_once_with(a.time.CLOCK_BOOTTIME)

    def test_hold_bad_missing_and_changed_evidence_deny_without_stale_success(self):
        for field,value in (("held",True),("held",0),("healthy",False),("version",True),("expires_ns",True),("unexpected",1)):
            original=copy.deepcopy(self.evidence);self.evidence[field]=value
            self.assertFalse(self.engine.allow(self.req));self.evidence=original
        good=a.canonical(self.evidence)
        for raw in (b"",b"{}",b"[]",b"x"*4097,b'{"x":NaN}',b'{"version":1,"version":1}'):
            self.store.read.side_effect=None;self.store.read.return_value=raw
            self.assertFalse(self.engine.allow(self.req))
        self.store.read.side_effect=[good,a.canonical(dict(self.evidence,held=True))]
        self.assertFalse(self.engine.allow(self.req))
        self.store.read.side_effect=FileNotFoundError("PRIVATE")
        self.assertFalse(self.engine.allow(self.req))

    def test_expiry_or_suspend_during_sql_does_not_allow(self):
        def sql(req):
            self.clock.now+=a.LEASE_NS
            return dict(self.target,host=req["host"])
        self.authority.current.side_effect=sql
        self.assertFalse(self.engine.allow(self.req))

    def test_strict_protocol_rejects_paths_commands_noncanonical_hosts_and_ids(self):
        req=a.decode(self.req)
        for change in (dict(service_id=True),dict(customer_id=2**63),dict(service_id="1"),dict(version=1.0),dict(operation="prepare"),
                       dict(path="/etc/passwd"),dict(host="Site.customer.invalid"),dict(host="site.customer.invalid:80"),
                       dict(host="site.customer.invalid."),dict(host="127.0.0.1"),dict(host="site.customer.invalid\nInjected")):
            self.assertFalse(self.engine.allow(a.canonical(dict(req,**change))))

    def test_authorizer_role_ports_server_bindings_and_no_output_variables(self):
        params=dict(FCGI_ROLE="AUTHORIZER",FCGI_APACHE_ROLE="AUTHORIZER",HTTP_HOST="SITE.CUSTOMER.INVALID:80",SERVER_PORT="80",
                    SITECRITTER_SERVICE_ID="1",SITECRITTER_CUSTOMER_ID="2",SITECRITTER_FRONTEND_GENERATION="7")
        self.assertEqual(b"Status: 200\r\n\r\n",a.handle_authorizer(params,self.engine))
        for change in (dict(FCGI_ROLE="RESPONDER"),dict(FCGI_APACHE_ROLE="AUTHENTICATOR"),dict(REMOTE_PASSWD="secret"),
                       dict(HTTP_HOST="site.customer.invalid:443"),dict(SITECRITTER_SERVICE_ID="01"),dict(SITECRITTER_CUSTOMER_ID="3"),
                       dict(HTTP_HOST="site.customer.invalid,evil.invalid"),dict(HTTP_HOST="x"*4097)):
            self.assertEqual(b"Status: 403\r\n\r\n",a.handle_authorizer(dict(params,**change),self.engine))


@unittest.skipIf(os.geteuid()==0,"owned fixture reader acceptance is unprivileged only")
class OwnedEvidenceTest(unittest.TestCase):
    def test_no_follow_links_modes_size_and_atomic_record_replacement(self):
        with tempfile.TemporaryDirectory(prefix="sitecritter-admission-") as temp:
            root=Path(temp);root.chmod(0o700);file=root/"service-1.json";file.write_bytes(b"original");file.chmod(0o600)
            store=a.ReadinessStore(temp,os.getuid());self.assertEqual(b"original",store.read(1))
            replacement=root/"replacement";replacement.write_bytes(b"new");replacement.chmod(0o600);replacement.replace(file)
            self.assertEqual(b"new",store.read(1))
            file.chmod(0o666)
            with self.assertRaises(a.Denied):store.read(1)
            file.chmod(0o600);os.link(file,root/"alias")
            with self.assertRaises(a.Denied):store.read(1)
            (root/"alias").unlink();file.unlink();file.symlink_to(root/"missing")
            with self.assertRaises(OSError):store.read(1)
            file.unlink();os.mkfifo(file,0o600)
            with self.assertRaises(a.Denied):store.read(1)
            file.unlink();file.write_bytes(b"x"*4097);file.chmod(0o600)
            with self.assertRaises(a.Denied):store.read(1)


if __name__=="__main__":unittest.main(verbosity=2)
