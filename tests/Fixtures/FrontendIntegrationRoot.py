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
from FrontendEvidenceFixture import gate,fastcgi,e,owned_store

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
    policy=Policy();policy.role='root';policy.accepted=dict(db_configs=dict(db=sys.argv[3]));policy.identities=dict(db=(1002,1002));policy.config=dict(control_gid=2001,readiness_gid=2002)
    class Runner:
        def run(self,argv,payload,limit):
            assert argv[0]=='/usr/bin/setpriv' and argv[-3:]==[t.control.BUNDLE+'/sql-bridge.php','frontend-source',t.p.decode(payload,8*1024*1024)['operation']]
            request=t.p.decode(payload,8*1024*1024)
            response=rpc(dict(fixture_call=request,limit=limit))
            if case in ('profile-drift','bundle-drift'):
                key=i.PROFILE if case=='profile-drift' else i.BUNDLE+'/'+i.FILES[0]
                files.data[key]+=b' ';files.approve(2)
            raw=json.dumps(response,separators=(',',':')).encode()
            if len(raw)>limit:raise t.p.Refused('fixture_channel_limit')
            return raw
    channel=t.Channel(staging,policy,Runner());primary=t.Primary(channel)
    provider=i.Provider(primary,Targets(),staging,policy);pipeline=t.Pipeline(provider,channel)
    if case=='reproof-render':
        claim=json.loads(sys.argv[2]);request=t.p.Request(claim['job_id'],claim['attempt_id'])
        snapshot=primary.current(request,'start')
        assert snapshot['previous_activation_id']==1 and snapshot['status']=='running'
        import fpm_lifecycle
        try:fpm_lifecycle.current_snapshot(primary,request,'start')
        except t.p.Refused:pass
        else:raise AssertionError('reproof borrowed FPM mutation authority')
        result=pipeline.render(request,'start',10)
        context=t.p.decode(result.context_json);candidate=t.p.decode(result.candidate_json,8*1024*1024)
        assert context['authority']['previous_activation_id']==1 and context['authority']['job_id']==request.job_id
        assert candidate['activation_allowed'] is False and result.activation_allowed is False
        print(json.dumps(dict(done=dict(reproof_rendered=True,serving_proof=None))),flush=True);return
    if case=='maintenance':
        import FrontendGenerationTest as generation_tests
        import frontend_generation as g
        claim=json.loads(sys.argv[2]);request=g.p.Request(claim['job_id'],claim['attempt_id'])
        snapshot=primary.current(request,'start')
        assert snapshot['type']=='service.frontend_publish' and snapshot['status']=='running'
        assert snapshot['runtime_job_id']!=snapshot['job_id'] and snapshot['runtime_attempt_id']!=snapshot['attempt_id']
        # Ordinary FPM effect parsing must not accept maintenance intent.
        try:g.artifacts.f.current_snapshot(primary,request,'start')
        except g.p.Refused:pass
        else:raise AssertionError('maintenance borrowed FPM effect authority')
        fixture=generation_tests.Fixture();evidence_files=None
        try:
            fixture.source=types.SimpleNamespace(provider=provider,pipeline=pipeline);fixture.coordinator.pipeline=pipeline;fixture.coordinator.policy=policy
            fixture.approve('start',request.job_id,request.attempt_id);result=fixture.coordinator.run(request,'start')
            record=g.p.decode(fixture.journal.rows()[-1][5].encode(),8*1024*1024)
            assert record['authority']['job_id']==request.job_id and record['authority']['runtime_job_id']==snapshot['runtime_job_id']
            context=record['context']
            binding={key:snapshot[key] for key in ('service_id','customer_id','intent_epoch','hosts_sha256')}
            binding.update(job_id=snapshot['runtime_job_id'],attempt_id=snapshot['runtime_attempt_id'],generation=5,target_fingerprint=provider.targets.value.runtime.fingerprint)
            rpc(dict(fixture_accept=binding))
            clock=types.SimpleNamespace(sample=lambda:('11111111-1111-1111-1111-111111111111',10_000_000_000))
            root=a.lease_evidence(binding,*clock.sample(),clock.sample()[1],True)
            readiness=types.SimpleNamespace(read=lambda service:a.canonical(root))
            authority=types.SimpleNamespace(current=lambda value:rpc(dict(fixture_admit=value)))
            frontend=gate(binding,'site.customer.invalid',clock,generation=result['generation'],profile=context['profile_sha256'],bundle=context['bundle_sha256'],candidate=context['candidate_sha256'])
            frontend,evidence_files=owned_store(frontend,fixture.root)
            params=dict(FCGI_ROLE='AUTHORIZER',FCGI_APACHE_ROLE='AUTHORIZER',SERVER_PORT='80',HTTP_HOST='site.customer.invalid',SITECRITTER_SERVICE_ID='1',SITECRITTER_CUSTOMER_ID='2',SITECRITTER_FRONTEND_GENERATION=str(result['generation']))
            # Even synthetic externally accepted frontend evidence cannot make a
            # runtime_ready SQL service active. Default evidence also denies.
            assert b'Status: 403' in fastcgi(params,a.Admission(authority,readiness,clock,enabled=True,frontend=frontend))
            assert b'Status: 403' in fastcgi(params,a.Admission(authority,readiness,clock,enabled=True))
            assert result['serving_proof'] is None and result['activation_allowed'] is False
            print(json.dumps(dict(done=result)),flush=True);return
        finally:
            if evidence_files is not None:evidence_files.close()
            fixture.close()
    if case in ('generation','generation-rebind'):
        import FrontendGenerationTest as generation_tests
        import frontend_generation as g
        fixture=generation_tests.Fixture()
        try:
            fixture.source=types.SimpleNamespace(provider=provider,pipeline=pipeline)
            fixture.coordinator.pipeline=pipeline;fixture.coordinator.policy=policy
            request=fixture.approve();first=fixture.coordinator.run(request,'start')
            assert first['serving_proof'] is None and first['activation_allowed'] is False
            rpc(dict(fixture_stop='rebind' if case=='generation-rebind' else True))
            if case=='generation-rebind':
                try:fixture.approve('stop',11,21)
                except g.p.Refused:
                    assert len(fixture.journal.rows())==1
                    print(json.dumps(dict(done=dict(rebinding_refused=True))),flush=True);return
                raise AssertionError('retained host rebound accepted')
            request=fixture.approve('stop',11,21);second=fixture.coordinator.run(request,'stop')
            record=g.p.decode(fixture.journal.rows()[-1][5].encode(),8*1024*1024)
            fragments={Path(item['path']).name:fixture.files.read(item['path'],0o644).decode() for item in record['fragments']}
            tombstone=fragments['100-service-1.conf']
            assert 'site.customer.invalid' in tombstone and 'Require all denied' in tombstone
            assert all(word not in tombstone for word in ('DocumentRoot','SetHandler','ProxyPass','RewriteRule','/tenants/'))
            assert '000-deny.conf' in fragments and '010-panel.conf' in fragments
            retired=fixture.coordinator.retire(fixture.retirement(),1)
            assert retired['serving_proof'] is None and fixture.journal.rows()[0][4]=='retired_disabled'
            assert fixture.journal.rows()[-1][4]=='disabled_observed'
            assert not (fixture.root/'var/lib/sitecritter/frontend-readiness/current.json').exists()
            print(json.dumps(dict(done=dict(generation_held=True,tombstone=True,retired=True,no_serving_proof=True))),flush=True);return
        finally:fixture.close()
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
