"""Cross-language source loop; PHP owns SQLite, Python executes real pipeline/FCGI.

No setpriv/PHP argv is executed here: runner sends requests to the PHP fixture
parent. Source hashes are real repository bytes; root metadata/proofs are fake.
"""
import hashlib
import json
from pathlib import Path
import sys
import types
sys.dont_write_bytecode=True
sys.path.insert(0,str(Path(__file__).resolve().parents[2]/'native'))
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'Integration'))
import frontend_transport as t
import request_admission as a
import frontend_inputs as i
from FrontendInputsTest import MemoryFiles,Targets,Policy
from FrontendEvidenceFixture import gate,fastcgi,e

REPO=Path(__file__).resolve().parents[2]


def rpc(message):
    print(json.dumps(message,separators=(',',':')),flush=True)
    response=json.loads(sys.stdin.readline())
    if set(response)!= {'result'}:raise t.p.Refused('fixture_dispatch_unconfirmed')
    return response['result']


def main(case):
    files=MemoryFiles()
    for name in i.FILES:
        source=REPO/('src/Hosting/'+name if name in ('ApacheAdmissionConfig.php','ApacheFrontendCandidate.php','ApacheRenderTarget.php','ApacheSiteConfig.php','RuntimeTarget.php') else 'native/'+name)
        files.data[i.BUNDLE+'/'+name]=source.read_bytes()
    files.approve();staging=i.RootStaging(files)
    policy=Policy();policy.role='root';policy.accepted=dict(db_configs=dict(db='d'*64));policy.identities=dict(db=(1002,1002));policy.config=dict(control_gid=2001,readiness_gid=2002)
    class Runner:
        def run(self,argv,payload,limit):
            assert argv[0]=='/usr/bin/setpriv' and argv[-1]==i.BUNDLE+'/frontend-bridge.php'
            request=t.p.decode(payload)
            response=rpc(dict(fixture_call=request,limit=limit))
            if case in ('profile-drift','bundle-drift'):
                key=i.PROFILE if case=='profile-drift' else i.BUNDLE+'/'+i.FILES[0]
                files.data[key]+=b' ';files.approve(2)
            raw=json.dumps(response,separators=(',',':')).encode()
            if len(raw)>limit:raise t.p.Refused('fixture_channel_limit')
            return raw
    channel=t.Channel(staging,policy,Runner());primary=t.Primary(channel)
    provider=i.Provider(primary,Targets(),staging,policy);pipeline=t.Pipeline(provider,channel)
    mode='refresh' if case=='completed' else 'start'
    try:rendered=pipeline.render(t.p.Request(10,20),mode,7)
    except Exception:
        if case in ('mixed-source','stale-epoch','profile-drift','bundle-drift'):
            print(json.dumps(dict(done=dict(rejected=True))),flush=True);return
        raise
    if case in ('mixed-source','stale-epoch','profile-drift','bundle-drift'):
        print(json.dumps(dict(done=dict(rejected=False))),flush=True);return
    context=t.p.decode(rendered.context_json);candidate=t.p.decode(rendered.candidate_json,8*1024*1024)
    assert candidate['activation_allowed'] is False
    assert all('Require all denied' in text for text in candidate['fragments'].values())
    rpc(dict(fixture_transition=True))
    current=primary.current(t.p.Request(10,20),'refresh')
    binding={key:current[key] for key in ('service_id','customer_id','job_id','attempt_id','intent_epoch','hosts_sha256')}
    binding.update(generation=5,target_fingerprint=provider.targets.value.runtime.fingerprint)
    rpc(dict(fixture_accept=binding))
    class Clock:
        def sample(self):return '11111111-1111-1111-1111-111111111111',10_000_000_000
    clock=Clock();root=a.lease_evidence(binding,*clock.sample(),clock.sample()[1],True)
    readiness=types.SimpleNamespace(read=lambda service:a.canonical(root))
    authority=types.SimpleNamespace(current=lambda request:rpc(dict(fixture_admit=request)))
    frontend=gate(binding,'site.customer.invalid',clock,profile=context['profile_sha256'],bundle=context['bundle_sha256'],candidate=context['candidate_sha256'])
    engine=a.Admission(authority,readiness,clock,enabled=True,frontend=frontend)
    params=dict(FCGI_ROLE='AUTHORIZER',FCGI_APACHE_ROLE='AUTHORIZER',SERVER_PORT='80',HTTP_HOST='site.customer.invalid',SITECRITTER_SERVICE_ID='1',SITECRITTER_CUSTOMER_ID='2',SITECRITTER_FRONTEND_GENERATION='7')
    assert b'Status: 200' in fastcgi(params,engine)
    assert b'Status: 403' in fastcgi(dict(params,SITECRITTER_FRONTEND_GENERATION='6',HTTP_SITECRITTER_FRONTEND_GENERATION='7'),engine)
    missing=dict(params);missing.pop('SITECRITTER_FRONTEND_GENERATION');missing['HTTP_SITECRITTER_FRONTEND_GENERATION']='7'
    assert b'Status: 403' in fastcgi(missing,engine)
    original=frontend.reader.values[e.ROOT+'/current.json']
    proof=json.loads(original);proof['held']=True;frontend.reader.values[e.ROOT+'/current.json']=a.canonical(proof)
    assert b'Status: 403' in fastcgi(params,engine)
    proof=json.loads(original);proof.update(observed_ns=5_000_000_000,expires_ns=10_000_000_000);frontend.reader.values[e.ROOT+'/current.json']=a.canonical(proof)
    assert b'Status: 403' in fastcgi(params,engine)
    frontend.reader.values[e.ROOT+'/current.json']=original
    print(json.dumps(dict(done=dict(rejected=False,rendering_denied=True,fastcgi_positive=True,negative_checks=4,candidate_sha256=candidate['sha256']))),flush=True)


if __name__=='__main__':main(sys.argv[1])
