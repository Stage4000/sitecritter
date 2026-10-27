"""Explicit synthetic prior-v2 state and observations; PHP owns actual SQLite SQL."""
import json
from pathlib import Path
import sys
sys.dont_write_bytecode=True
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'Integration'))
from FrontendRenewalRootTest import Fixture,r
initial=json.loads(sys.stdin.readline());x=Fixture(initial['state'])
try:
    repo=Path(__file__).resolve().parents[2];i=r.g.transport.inputs
    for name in i.FILES:
        path=repo/('src/Hosting/' if name.startswith('Apache') or name=='RuntimeTarget.php' else 'native/')/name
        x.source.old.files.data[i.BUNDLE+'/'+name]=path.read_bytes()
    x.source.old.files.approve();x.source.policy.accepted['db_configs']['db']=initial['source']
    class Runner:
        def run(self,argv,payload,limit):
            assert limit==65536 and argv==r.g.transport.source_argv(x.source.policy,'renewal')
            print(json.dumps(dict(request=r.p.decode(payload))),flush=True)
            return json.dumps(json.loads(sys.stdin.readline())['result'],separators=(',',':')).encode()
    x.channel.runner=Runner();x.now=initial['state']['lease']['observed_ns'];x.boot=initial['state']['lease']['boot_id']
    lease=x.coordinator.run(initial['request'])
    assert x.journal.row(x.state['context']['service_id'])[3]=='complete'
    try:x.coordinator.run(initial['request'])
    except r.p.Refused:pass
    else:raise AssertionError('duplicate sequence accepted')
    print(json.dumps(dict(done=dict(sequence=lease['sequence'],durable=True,host_acceptance=False))),flush=True)
finally:x.close()
