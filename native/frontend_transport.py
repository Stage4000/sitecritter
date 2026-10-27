"""Fixed source-bundle channel and denied-render integration. No production factory.

The direct PHP entry refuses: accepted PDO/profile loading is not implemented by
this source fixture boundary. No host effect, publication or evidence producer.
"""
import dataclasses
import json
import re
import control_plane as control
import frontend_inputs as inputs

p=inputs.prep
REQUEST_LIMITS={'current':4096,'inventory':4096,'render':8*1024*1024}
LIMITS={'current':4096,'inventory':8*1024*1024,'render':8*1024*1024}


class Unavailable:
    def assert_enabled(self):raise p.Refused('frontend_transport_unavailable')
    def run(self,*args,**kwargs):raise p.Refused('frontend_transport_unavailable')


class Channel:
    def __init__(self,staging=None,policy=None,runner=None):
        self.staging=staging if staging is not None else inputs.RootStaging()
        self.policy=policy if policy is not None else Unavailable()
        self.runner=runner if runner is not None else Unavailable();self.anchor=None
    def call(self,operation,fields):
        self.policy.assert_enabled()
        if operation not in LIMITS or type(fields) is not dict:raise p.Refused('frontend_operation')
        staged=self.staging.read();source=self.policy.accepted['db_configs']['db']
        if type(staged) is not inputs.Staged or not inputs.sha(source) or self.policy.role!='root':raise p.Refused('frontend_source_required')
        anchor=(staged,source)
        if self.anchor is not None and self.anchor!=anchor:raise p.Refused('frontend_channel_changed')
        self.anchor=anchor
        keys={'job_id','attempt_id','mode'}
        if operation=='render':keys|={'expected_authority','inventory_sha256','profile_sha256','bundle_sha256','generation','retained_routes'}
        if (set(fields)!=keys or not p.positive(fields['job_id']) or not p.positive(fields['attempt_id'])
                or fields['mode'] not in ('start','stop','refresh')):raise p.Refused('frontend_request')
        request=dict(fields,version=1,operation=operation);payload=p.canonical(request).encode()
        if len(payload)>REQUEST_LIMITS[operation]:raise p.Refused('frontend_request_limit')
        uid,gid=self.policy.identities['db'];config=self.policy.config
        if not all(p.positive(v) and v<=2**31-2 for v in (uid,gid,config['control_gid'],config['readiness_gid'])):raise p.Refused('frontend_identity')
        argv=['/usr/bin/setpriv','--reuid='+str(uid),'--regid='+str(gid),'--groups='+str(config['control_gid'])+','+str(config['readiness_gid']),'--no-new-privs','--']
        argv+=control.php_argv()[:-1]+[inputs.BUNDLE+'/frontend-bridge.php']
        self.policy.assert_enabled()
        raw=self.runner.run(argv,payload,limit=LIMITS[operation])
        reply=p.decode(raw,LIMITS[operation])
        if (type(reply) is not dict or set(reply)!={'version','operation','source_sha256','profile_sha256','bundle_sha256','result'}
                or type(reply['version']) is not int or reply['version']!=1 or reply['operation']!=operation
                or reply['source_sha256']!=source or reply['profile_sha256']!=staged.profile_sha256 or reply['bundle_sha256']!=staged.bundle_sha256
                or type(reply['result']) is not dict):raise p.Refused('frontend_response_binding')
        self.policy.assert_enabled()
        if self.staging.read()!=staged or self.policy.accepted['db_configs']['db']!=source:raise p.Refused('frontend_channel_changed')
        return reply['result']


class Primary:
    """Both methods use one immutable channel/config identity; no separate source seam."""
    def __init__(self,channel):self.channel=channel
    def current(self,request,mode):return self.channel.call('current',dict(job_id=request.job_id,attempt_id=request.attempt_id,mode=mode))
    def read(self,request,mode):return self.channel.call('inventory',dict(job_id=request.job_id,attempt_id=request.attempt_id,mode=mode))


@dataclasses.dataclass(frozen=True)
class Rendered:
    context_json: bytes
    candidate_json: bytes
    @property
    def activation_allowed(self):return False


class Pipeline:
    def __init__(self,provider,channel):self.provider=provider;self.channel=channel
    def render(self,request,mode,generation,retained=()):
        if (not p.positive(generation) or type(self.provider.primary) is not Primary or self.provider.primary.channel is not self.channel
                or self.provider.staging is not self.channel.staging):raise p.Refused('frontend_mixed_composition')
        before=self.provider.collect(request,mode);authority=p.decode(before.authority_json)
        result=self.channel.call('render',dict(job_id=authority['job_id'],attempt_id=authority['attempt_id'],mode=mode,generation=generation,
            expected_authority=authority,inventory_sha256=before.inventory_sha256,profile_sha256=before.staging.profile_sha256,bundle_sha256=before.staging.bundle_sha256,retained_routes=list(retained)))
        if (set(result)!={'authority','inventory_sha256','target_fingerprint','candidate'} or p.canonical(result['authority'])!=p.canonical(authority)
                or result['inventory_sha256']!=before.inventory_sha256 or result['target_fingerprint']!=before.target.runtime.fingerprint):raise p.Refused('frontend_render_response')
        candidate=result['candidate']
        if (type(candidate) is not dict or set(candidate)!={'activation_allowed','verification','generation','fragments','sha256'}
                or candidate['activation_allowed'] is not False or candidate['verification']!='unverified-disabled-http-fragments'
                or type(candidate['generation']) is not int or candidate['generation']!=generation or type(candidate['fragments']) is not dict
                or list(candidate['fragments'])[:2]!=['000-deny.conf','010-panel.conf'] or not all(type(v) is str for v in candidate['fragments'].values())):raise p.Refused('frontend_render_not_disabled')
        services=[]
        for name in list(candidate['fragments'])[2:]:
            match=re.fullmatch(r'100-service-([1-9][0-9]*)\.conf',name)
            if match is None or not p.positive(int(match[1])):raise p.Refused('frontend_fragment_name')
            services.append(int(match[1]))
        if services!=sorted(set(services)) or inputs.digest(json.dumps(candidate['fragments'],separators=(',',':'),ensure_ascii=True).encode())!=candidate['sha256']:raise p.Refused('frontend_fragment_digest')
        if self.provider.collect(request,mode)!=before:raise p.Refused('frontend_inputs_changed')
        context=dict(authority=authority,inventory_sha256=before.inventory_sha256,profile_sha256=before.staging.profile_sha256,
            bundle_sha256=before.staging.bundle_sha256,source_sha256=self.channel.anchor[1],candidate_sha256=candidate['sha256'],generation=generation)
        # Preserve ordered fragments; sorted-key canonicalization would change the
        # PHP candidate manifest's numeric service ordering and its content digest.
        return Rendered(p.canonical(context).encode(),json.dumps(candidate,separators=(',',':'),ensure_ascii=True).encode())
