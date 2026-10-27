"""Pure dedicated-channel fixtures, no processes, database servers or host I/O."""
import copy
import json
import sys
from pathlib import Path
import unittest
sys.dont_write_bytecode=True
import FrontendInputsTest as old
sys.path.insert(0,str(Path(__file__).resolve().parents[2]/'native'))
import frontend_transport as t


class Fixture:
    def __init__(self):
        self.old=old.Fixture();self.policy=self.old.policy
        self.policy.role='root';self.policy.accepted=dict(db_configs=dict(db='d'*64));self.policy.identities=dict(db=(1002,1002));self.policy.config=dict(control_gid=2001,readiness_gid=2002)
        self.staging=self.old.provider.staging;self.calls=[];self.hook=lambda op,request,reply:None
        self.channel=t.Channel(self.staging,self.policy,self)
        self.provider=t.inputs.Provider(t.Primary(self.channel),self.old.targets,self.staging,self.policy)
        self.pipeline=t.Pipeline(self.provider,self.channel)
    def run(self,argv,payload,limit):
        request=t.p.decode(payload,8*1024*1024);op=request['operation'];self.calls.append((argv,payload,limit))
        assert argv[:2]==['/usr/bin/setpriv','--reuid=1002']
        assert argv[-3:]==[t.control.BUNDLE+'/sql-bridge.php','frontend-source',request['operation']]
        current=self.old.authority.current(t.p.Request(request['job_id'],request['attempt_id']),request['mode'])
        if op=='current':result=current
        elif op=='inventory':result=self.old.db.read(t.p.Request(request['job_id'],request['attempt_id']),request['mode'])
        else:
            fragments={'000-deny.conf':'Require all denied\n','010-panel.conf':'Require all denied\n','100-service-1.conf':'Require all denied\n'}
            candidate=dict(activation_allowed=False,verification='unverified-disabled-http-fragments',generation=request['generation'],fragments=fragments,sha256=t.inputs.digest(json.dumps(fragments,separators=(',',':')).encode()))
            result=dict(authority=current,inventory_sha256=request['inventory_sha256'],target_fingerprint=self.old.targets.value.runtime.fingerprint,candidate=candidate)
        staged=self.staging.read();reply=dict(version=1,operation=op,source_sha256='d'*64,profile_sha256=staged.profile_sha256,bundle_sha256=staged.bundle_sha256,result=result)
        self.hook(op,request,reply)
        return json.dumps(reply,separators=(',',':')).encode()
    def render(self):return self.pipeline.render(t.p.Request(10,20),'start',7)


class TransportTest(unittest.TestCase):
    def test_fixed_argv_per_operation_limits_and_disabled_render_capsule(self):
        x=Fixture();result=x.render();self.assertFalse(result.activation_allowed)
        self.assertFalse(json.loads(result.candidate_json)['activation_allowed'])
        for argv,payload,limit in x.calls:
            op=t.p.decode(payload)['operation'];self.assertEqual(t.LIMITS[op],limit);self.assertLessEqual(len(payload),4096)
            self.assertNotIn('.env',' '.join(argv));self.assertNotIn('shell',' '.join(argv))
        self.assertEqual(16384,t.control.bounded_process.__defaults__[1])
    def test_default_channel_never_executes_and_unknown_protocol_fields_refuse(self):
        with self.assertRaises(t.p.Refused):t.Channel().call('current',dict(job_id=10,attempt_id=20,mode='start'))
        for fields in [dict(job_id=True,attempt_id=20,mode='start'),dict(job_id=10,attempt_id=20,mode='restart'),dict(job_id=10,attempt_id=20,mode='start',path='/other')]:
            x=Fixture()
            with self.assertRaises(t.p.Refused):x.channel.call('current',fields)
            self.assertEqual([],x.calls)
    def test_inventory_larger_than_ordinary_sql_reply_uses_its_own_bound(self):
        x=Fixture()
        for i in range(99):x.old.db.db.execute('INSERT INTO domains VALUES(?,?,?,?,?,?)',(i+2,'h'*60+str(i)+'.'+'h'*60+'.other.invalid',3,4,'dns_ready',int(i==0)))
        result=x.channel.call('inventory',dict(job_id=10,attempt_id=20,mode='start'))
        self.assertGreater(len(json.dumps(result)),16384);self.assertEqual(8*1024*1024,x.calls[-1][2])
    def test_mixed_source_profile_or_bundle_response_cannot_borrow_valid_inputs(self):
        for key in ('source_sha256','profile_sha256','bundle_sha256'):
            x=Fixture();x.hook=lambda op,req,reply:reply.update({key:'f'*64})
            with self.assertRaises(t.p.Refused):x.render()
        x=Fixture();x.provider.primary=t.Primary(t.Channel(x.staging,x.policy,x))
        with self.assertRaisesRegex(t.p.Refused,'mixed_composition'):x.render()
    def test_long_lived_channel_does_not_adopt_new_root_staging_or_database_identity(self):
        x=Fixture();x.render();x.old.files.approve(2)
        with self.assertRaises(t.p.Refused):x.render()
        x=Fixture();x.render();x.policy.accepted['db_configs']['db']='f'*64
        with self.assertRaises(t.p.Refused):x.render()
    def test_profile_or_bundle_drift_during_runner_and_stale_epoch_after_render_refuse(self):
        for key in (t.inputs.PROFILE,t.inputs.BUNDLE+'/'+t.inputs.FILES[0]):
            x=Fixture();x.hook=lambda op,req,reply:x.old.files.data.update({key:x.old.files.data[key]+b' changed'})
            with self.assertRaises(t.p.Refused):x.render()
        x=Fixture()
        def change(op,req,reply):
            if op=='render':x.old.authority.snapshot['intent_epoch']+=1
        x.hook=change
        with self.assertRaises(t.p.Refused):x.render()
    def test_result_must_remain_denied_ordered_and_hash_bound(self):
        changes=[lambda c:c.update(activation_allowed=True),lambda c:c.update(generation=True),lambda c:c.update(sha256='f'*64),lambda c:c['fragments'].update({'Include /other.conf':'bad'})]
        for change in changes:
            x=Fixture()
            def hook(op,req,reply):
                if op=='render':change(reply['result']['candidate'])
            x.hook=hook
            with self.assertRaises(t.p.Refused):x.render()
    def test_response_oversize_duplicate_and_malformed_identity_refuse(self):
        x=Fixture();x.channel.runner=type('Runner',(),{'run':lambda *args,**kwargs:b'x'*4097})()
        with self.assertRaises(t.p.Refused):x.channel.call('current',dict(job_id=10,attempt_id=20,mode='start'))
        x=Fixture();x.policy.identities['db']=(True,1002)
        with self.assertRaises(t.p.Refused):x.render()
        self.assertEqual([],x.calls)


if __name__=='__main__':unittest.main(verbosity=2)
