"""Fixed source-bundle channel and denied-render primary factory composition.

Explicit source runner uses the restricted native SQL helper frontend mode.
Default policy/runner refuse; no host effect, publication or evidence producer.
"""
import dataclasses
import contextlib
import json
import re
import os
import selectors
import signal
import subprocess
import time
import control_plane as control
import frontend_inputs as inputs

p=inputs.prep
REQUEST_LIMITS={'current':4096,'inventory':4096,'render':8*1024*1024,'renewal':4096,'renewal-check':4096}
LIMITS={'current':4096,'inventory':8*1024*1024,'render':8*1024*1024,'renewal':65536,'renewal-check':65536}


class Unavailable:
    def assert_enabled(self):raise p.Refused('frontend_transport_unavailable')
    def run(self,*args,**kwargs):raise p.Refused('frontend_transport_unavailable')


def source_argv(policy,operation):
    if policy.role!='root' or operation not in LIMITS:raise p.Refused('frontend_command')
    config=policy.config;role='frontend' if config.get('frontend_read_version')==1 else 'db'
    uid,gid=policy.identities[role];groups=[config['readiness_gid']] if role=='frontend' else [config['control_gid'],config['readiness_gid']]
    if not all(p.positive(v) and v<=2**31-2 for v in (uid,gid,config['control_gid'],config['readiness_gid'])):raise p.Refused('frontend_identity')
    return ['/usr/bin/setpriv','--reuid='+str(uid),'--regid='+str(gid),'--groups='+','.join(map(str,groups)),'--no-new-privs','--']+control.php_argv()+['frontend-source',operation]


def exchange(argv,payload,seconds,limit,spawn=None):
    """Bounded full-duplex subprocess I/O; argv is fixed by Runner, never protocol.

    Do not poll/reap before final process-group cleanup: waitid WNOWAIT keeps
    the child PID reserved and avoids signalling an unrelated reused PID.
    """
    if type(payload) is not bytes or not 0<len(payload)<=REQUEST_LIMITS['render'] or not 0<seconds<=10 or type(limit) is not int or not 0<limit<=LIMITS['render']:raise p.Refused('frontend_exchange')
    if not hasattr(os,'waitid') or not hasattr(os,'WNOWAIT'):raise p.Refused('frontend_wait_unavailable')
    deadline=time.monotonic()+seconds;factory=spawn or subprocess.Popen
    child=factory(argv,stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.PIPE,env={'PATH':'/usr/sbin:/usr/bin','LANG':'C','LC_ALL':'C'},start_new_session=True)
    output=bytearray();errors=bytearray();offset=0
    try:
        with selectors.DefaultSelector() as selector:
            for stream,event,kind in ((child.stdin,selectors.EVENT_WRITE,'write'),(child.stdout,selectors.EVENT_READ,'out'),(child.stderr,selectors.EVENT_READ,'err')):
                os.set_blocking(stream.fileno(),False);selector.register(stream,event,kind)
            while selector.get_map():
                remaining=deadline-time.monotonic()
                if remaining<=0:raise p.Refused('frontend_process_timeout')
                for key,_ in selector.select(min(0.02,remaining)):
                    if key.data=='write':
                        written=os.write(key.fd,payload[offset:offset+65536])
                        if written<1:raise p.Refused('frontend_process_write')
                        offset+=written
                        if offset==len(payload):selector.unregister(key.fileobj);child.stdin.close()
                    else:
                        raw=os.read(key.fd,65536)
                        if not raw:selector.unregister(key.fileobj)
                        elif key.data=='out':output.extend(raw)
                        else:errors.extend(raw)
                        if len(output)+len(errors)>limit:raise p.Refused('frontend_process_output')
            while True:
                if time.monotonic()>=deadline:raise p.Refused('frontend_process_timeout')
                status=os.waitid(os.P_PID,child.pid,os.WEXITED|os.WNOWAIT|os.WNOHANG)
                if status is not None:
                    if status.si_code!=os.CLD_EXITED or status.si_status!=0 or errors:raise p.Refused('frontend_process_unconfirmed')
                    break
                time.sleep(0.001)
        return bytes(output)
    finally:
        try:os.killpg(child.pid,signal.SIGKILL)
        except ProcessLookupError:pass
        child.wait()
        for stream in (child.stdin,child.stdout,child.stderr):stream.close()


class Runner:
    """Explicit source-render runner; default policy refuses before process spawn."""
    def __init__(self,policy=None,spawn=None,seconds=2.0):self.policy=policy if policy is not None else Unavailable();self.spawn=spawn;self.seconds=seconds
    def run(self,argv,payload,limit):
        self.policy.assert_enabled();request=p.decode(payload,REQUEST_LIMITS['render']);operation=request.get('operation') if type(request) is dict else None
        if type(operation) is not str or operation not in LIMITS or len(payload)>REQUEST_LIMITS[operation] or argv!=source_argv(self.policy,operation) or limit!=LIMITS[operation]:raise p.Refused('frontend_command')
        result=exchange(argv,payload,self.seconds,limit,self.spawn)
        self.policy.assert_enabled();return result


class Channel:
    def __init__(self,staging=None,policy=None,runner=None):
        self.staging=staging if staging is not None else inputs.RootStaging()
        self.policy=policy if policy is not None else Unavailable()
        self.runner=runner if runner is not None else Unavailable();self.anchor=None
    def call(self,operation,fields):
        self.policy.assert_enabled()
        if operation not in LIMITS or type(fields) is not dict:raise p.Refused('frontend_operation')
        staged=self.staging.read();source=self.policy.accepted['db_configs']['frontend' if self.policy.config.get('frontend_read_version')==1 else 'db']
        if type(staged) is not inputs.Staged or not inputs.sha(source) or self.policy.role!='root':raise p.Refused('frontend_source_required')
        anchor=(staged,source)
        if self.anchor is not None and self.anchor!=anchor:raise p.Refused('frontend_channel_changed')
        self.anchor=anchor
        keys={'job_id','attempt_id','activation_id','sequence'} if operation in ('renewal','renewal-check') else {'job_id','attempt_id','mode'}
        if operation=='render':keys|={'expected_authority','inventory_sha256','profile_sha256','bundle_sha256','generation','retained_routes'}
        if (set(fields)!=keys or not p.positive(fields['job_id']) or not p.positive(fields['attempt_id'])
                or (operation not in ('renewal','renewal-check') and fields['mode'] not in ('start','stop','refresh'))
                or (operation in ('renewal','renewal-check') and not all(p.positive(fields[k]) for k in ('activation_id','sequence')))):raise p.Refused('frontend_request')
        request=dict(fields,version=1,operation=operation);payload=p.canonical(request).encode()
        if len(payload)>REQUEST_LIMITS[operation]:raise p.Refused('frontend_request_limit')
        argv=source_argv(self.policy,operation)
        self.policy.assert_enabled()
        raw=self.runner.run(argv,payload,limit=LIMITS[operation])
        reply=p.decode(raw,LIMITS[operation])
        if (type(reply) is not dict or set(reply)!={'version','operation','source_sha256','profile_sha256','bundle_sha256','result'}
                or type(reply['version']) is not int or reply['version']!=1 or reply['operation']!=operation
                or reply['source_sha256']!=source or reply['profile_sha256']!=staged.profile_sha256 or reply['bundle_sha256']!=staged.bundle_sha256
                or type(reply['result']) is not dict):raise p.Refused('frontend_response_binding')
        self.policy.assert_enabled()
        if self.staging.read()!=staged or self.policy.accepted['db_configs']['frontend' if self.policy.config.get('frontend_read_version')==1 else 'db']!=source:raise p.Refused('frontend_channel_changed')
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


@contextlib.contextmanager
def source_factory(policy=None,files=None,targets=None,spawn=None):
    """Explicit read/render composition only. Never registers a native service.

    Optional dependencies are trusted fixture seams; production metadata Files
    opens only after the independently accepted native root policy succeeds.
    Closing the factory releases its owned descriptor; no artifacts are written.
    """
    policy=policy if policy is not None else Unavailable();policy.assert_enabled()
    if policy.role!='root':raise p.Refused('frontend_source_role')
    import fpm_artifacts
    owned=fpm_artifacts.Files() if files is None else None
    try:
        staging=inputs.RootStaging(owned if owned is not None else files);staging.read()
        channel=Channel(staging,policy,Runner(policy,spawn))
        provider=inputs.Provider(Primary(channel),targets if targets is not None else inputs.f.PreparedTargets(),staging,policy)
        policy.assert_enabled();yield Pipeline(provider,channel)
    finally:
        if owned is not None:owned.close()
