"""Real unprivileged Apache -> production authorizer framing/decision source.

Ephemeral TCP endpoint is deliberately NOT substitution-protected. Readiness,
primary authority and PHP responder remain synthetic; no PHP/FPM is executed.
"""
import http.client
import hashlib
import json
import os
from pathlib import Path
import socket
from collections import deque
import sys
import threading
from unittest import mock
sys.dont_write_bytecode=True
from ApacheRequestAcceptance import Backend, server, request
import NativeAdmissionTest as fixture_module
a=fixture_module.a


class Authorizer:
    def __init__(self,fixture):
        self.fixture=fixture;self.ports=();self.calls=0;self.stop=threading.Event();self.absent=False
        self.private_receipts=deque(maxlen=8)
        self.listener=socket.socket();self.listener.bind(("127.0.0.1",0));self.port=self.listener.getsockname()[1]
        assert self.port>1023
        self.listener.listen(8);self.listener.settimeout(.1)
        self.thread=threading.Thread(target=self.run);self.thread.start()
    def run(self):
        while not self.stop.is_set():
            try:client,_=self.listener.accept()
            except socket.timeout:continue
            self.calls+=1
            if self.absent:client.close();continue
            a.serve_fastcgi(client,self.fixture.engine,self.ports,
                            private_protocols=dict.fromkeys(self.ports, "http"),
                            observe_private=self.private_receipts.append)
    def close(self):
        self.stop.set();self.thread.join(5);self.listener.close();assert not self.thread.is_alive()


def main():
    root,active,disabled,held=map(Path,sys.argv[1:])
    modules=["mpm_event","authz_core","authn_core","dir","proxy","proxy_fcgi","authnz_fcgi","setenvif"]
    missing=[m for m in modules if not Path(f"/usr/lib/apache2/modules/mod_{m}.so").is_file()]
    if not Path("/usr/sbin/apache2").is_file() or missing:
        print(f"[UNVERIFIED] Existing Apache admission modules unavailable: {missing}; nothing installed")
        return
    if os.geteuid()==0:raise RuntimeError("refusing root fixture")
    fixture=fixture_module.AdmissionTest();fixture.setUp()
    fixture.target.update(service_id=1,customer_id=1)
    fixture.evidence=a.lease_evidence(fixture.target,fixture_module.BOOT,fixture.clock.now,fixture.clock.now,True)
    host="site.customer-1.invalid"
    fixture.target['hosts_sha256']=hashlib.sha256(a.canonical([host])).hexdigest()
    fixture.evidence=a.lease_evidence(fixture.target,fixture_module.BOOT,fixture.clock.now,fixture.clock.now,True)
    fixture.engine.frontend=fixture_module.gate(fixture.target,host,fixture.clock)
    # SQL substitute independently requires the actual fixture host, never echoes
    # an arbitrary caller host into an accepted binding.
    def authority(req):
        if req["host"]!=host or req["service_id"]!=1 or req["customer_id"]!=1:raise a.Denied("fixture SQL mismatch")
        return dict(fixture.target,host=host)
    fixture.authority.current.side_effect=authority
    auth=Authorizer(fixture);php=Backend(root/"admission-php.sock");checks=0
    observed=[];original_parameters=a.fcgi_parameters
    def inspect(raw):
        params=original_parameters(raw)
        # Synthetic fixture metadata only; never install this observer or log
        # arbitrary request/credential values in the production handler.
        observed.append({k:params.get(k) for k in ("FCGI_ROLE","FCGI_APACHE_ROLE","HTTP_HOST","SERVER_PORT","SITECRITTER_SERVICE_ID","SITECRITTER_CUSTOMER_ID")})
        return params
    a.fcgi_parameters=inspect
    try:
        rendered=active.read_text().replace("fcgi://127.0.0.1:991/",f"fcgi://127.0.0.1:{auth.port}/")
        rendered=rendered.replace('SITECRITTER_CUSTOMER_ID=1\n','SITECRITTER_CUSTOMER_ID=1 SITECRITTER_FRONTEND_GENERATION=7\n')
        for phase in ("allow","root-held","stale-generation","expired","sql-failure","slow-authority","authorizer-absence","allow-again","missing-authorizer-module","missing-setenvif-module","missing-authn-module","disabled","suspended"):
            fixture.evidence=a.lease_evidence(fixture.target,fixture_module.BOOT,10_000_000_000,10_000_000_000,True)
            fixture.clock.now=10_000_000_000;fixture.authority.current.side_effect=authority;auth.absent=False
            text=rendered;loaded=modules
            if phase=="root-held":fixture.evidence['held']=True
            if phase=="stale-generation":fixture.evidence['binding']['generation']+=1
            if phase=="expired":fixture.clock.now+=a.LEASE_NS
            if phase=="sql-failure":fixture.authority.current.side_effect=RuntimeError("synthetic unavailable SQL")
            if phase=="slow-authority":
                def slow(req):threading.Event().wait(2.1);return authority(req)
                fixture.authority.current.side_effect=slow
            if phase=="authorizer-absence":auth.absent=True
            if phase=="missing-authorizer-module":loaded=[m for m in modules if m!="authnz_fcgi"]
            if phase=="missing-setenvif-module":loaded=[m for m in modules if m!="setenvif"]
            if phase=="missing-authn-module":loaded=[m for m in modules if m!="authn_core"]
            if phase=="disabled":text=disabled.read_text()
            if phase=="suspended":text=held.read_text()
            with server(root,text,root/"admission-php.sock",loaded) as port:
                auth.ports=(str(port),"80")  # Physical fixture or logical vhost port; never protected binding.
                for path in ("/hello.txt","/index.php","/"):
                    count=len(php.calls);before=auth.calls
                    status,body=request(port,host,path)
                    allowed=phase in ("allow","allow-again")
                    assert (status==200)==allowed,(phase,path,status,body,observed[-2:],(root/"request-error.log").read_text()[-4000:])
                    if allowed:
                        assert auth.calls>=before+2,(phase,path,"authorizer bypass")
                        if path!="/hello.txt":
                            values=json.loads(body)
                            assert not set(values)&{"REMOTE_USER","AUTH_TYPE","FCGI_ROLE","FCGI_APACHE_ROLE","SITECRITTER_SERVICE_ID","SITECRITTER_CUSTOMER_ID"},("guest identity leaked into PHP",values)
                            assert all("sitecritter-public" not in str(value) for value in values.values()),("guest marker leaked under another variable",values)
                    else:assert len(php.calls)==count,(phase,path,"denied PHP executed")
                    checks+=1
                if phase=="allow":
                    challenge = "a" * 64
                    path = "/prospective-probe.php?nonce=" + challenge
                    (root / "sites/service-1/public/prospective-probe.php").write_text("<?php // synthetic fixture")
                    assert request(port,host,path)[0] == 200
                    expected = hashlib.sha256(challenge.encode("ascii")).hexdigest()
                    assert len(auth.private_receipts) == 1
                    row = auth.private_receipts.popleft()
                    assert (row["host"],row["protocol"],row["generation"],row["allowed"],row["challenge_sha256"]) == (host,"http",7,True,expected)
                    assert challenge not in str(row)
                    checks += 1
                    # Keep this Apache process alive while authority changes.
                    # Restarting Apache for every phase cannot prove no reuse.
                    for change in ("held","generation","expiry","sql"):
                        fixture.evidence=a.lease_evidence(fixture.target,fixture_module.BOOT,10_000_000_000,10_000_000_000,True)
                        fixture.clock.now=10_000_000_000;fixture.authority.current.side_effect=authority
                        if change=="held":fixture.evidence['held']=True
                        if change=="generation":fixture.evidence['binding']['generation']+=1
                        if change=="expiry":fixture.clock.now+=a.LEASE_NS
                        if change=="sql":fixture.authority.current.side_effect=RuntimeError("synthetic SQL revoked")
                        for path in ("/hello.txt","/index.php"):
                            count=len(php.calls);before=auth.calls;status,body=request(port,host,path)
                            assert status!=200 and len(php.calls)==count and auth.calls>=before+2,("same-process",change,path,status,body);checks+=1
                    fixture.evidence=a.lease_evidence(fixture.target,fixture_module.BOOT,10_000_000_000,10_000_000_000,True)
                    fixture.clock.now=10_000_000_000;fixture.authority.current.side_effect=authority
                    for path in ("/hello.txt","/index.php"):
                        before=auth.calls;status,body=request(port,host,path)
                        assert status==200 and auth.calls>=before+2,("same-process-reallow",path,status,body);checks+=1
                    for wrong in ("other.customer-2.invalid","panel.control.invalid",host+":81"):
                        for path in ("/hello.txt","/index.php"):
                            count=len(php.calls);status,body=request(port,wrong,path)
                            assert status!=200 and len(php.calls)==count,(wrong,path,status,body);checks+=1
                    conn=http.client.HTTPConnection("127.0.0.1",port,timeout=3)
                    conn.request("GET","/hello.txt",headers={"Host":host,"Sitecritter-Service-Id":"2","Sitecritter-Customer-Id":"2","Fcgi-Apache-Role":"AUTHENTICATOR"})
                    response=conn.getresponse();assert response.status==200;response.read();conn.close();checks+=1
        print(f"[PASS] {checks} real rootless Apache admission HTTP checks: static PHP index, exact Host, header spoofing, held/stale/expired/SQL/absent/module/disabled/suspended denial and reallow")
        print(f"[PASS] Observed first synthetic Apache identity/authorization metadata: {observed[:2]}")
        print("[UNVERIFIED] Ephemeral authorizer endpoint is NOT substitution-protected; readiness SQL and PHP health remain synthetic; no FPM isolation or protected-port acceptance")
    finally:auth.close();php.close();a.fcgi_parameters=original_parameters


if __name__=="__main__":main()
