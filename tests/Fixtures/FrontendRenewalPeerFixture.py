"""Explicit fake prior root/observations/kernel-role mapping; no host endpoints."""
import json
from pathlib import Path
import socket
import sys
import threading
import types
from unittest import mock
sys.dont_write_bytecode=True
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'Integration'))
from FrontendRenewalRootTest import Fixture,r
initial=json.loads(sys.stdin.readline());x=Fixture(initial['state']);c=r.g.transport.control
try:
    repo=Path(__file__).resolve().parents[2];i=r.g.transport.inputs
    for name in i.FILES:
        path=repo/('src/Hosting/' if name.startswith('Apache') or name=='RuntimeTarget.php' else 'native/')/name
        x.source.old.files.data[i.BUNDLE+'/'+name]=path.read_bytes()
    x.source.old.files.approve();x.source.policy.config.update(frontend_read_version=1,frontend_uid=1004)
    x.source.policy.identities['frontend']=(1004,1004);x.source.policy.accepted['db_configs']['frontend']=initial['source']
    class Runner:
        def run(self,argv,payload,limit):
            assert limit==65536 and argv==r.g.transport.source_argv(x.source.policy,r.p.decode(payload)['operation'])
            print(json.dumps(dict(read=r.p.decode(payload))),flush=True)
            reply=json.loads(sys.stdin.readline())
            if set(reply)!={'result'}:raise r.p.Refused('synthetic_primary_refused')
            return json.dumps(reply['result'],separators=(',',':')).encode()
    x.channel.runner=Runner();x.now=initial['state']['lease']['observed_ns'];x.boot=initial['state']['lease']['boot_id']
    config=dict(worker_uid=1001,db_uid=1002,frontend_uid=1004,frontend_read_version=1,control_gid=2001)
    server_policy=types.SimpleNamespace(role='root',config=config,assert_enabled=lambda:None)
    client_policy=types.SimpleNamespace(role='worker',config=config,assert_enabled=lambda:None)
    for line in sys.stdin:
        command=json.loads(line);request=command['request'];client,server=socket.socketpair()
        class Connected:
            def __enter__(self):return self
            def __exit__(self,*args):client.close()
            def __getattr__(self,name):return getattr(client,name)
            def connect(self,path):assert path==c.CONTROL
        connected=Connected()
        metadata=types.SimpleNamespace(control_endpoint=lambda gid:(1,2,0,gid,0o140660,1))
        connector=r.Connector(client_policy,metadata,lambda family,kind:connected)
        with mock.patch.object(c,'peer',side_effect=lambda connection:0 if connection is connected else 1001):
            results=[];errors=[]
            def client_run():
                try:results.append(connector.call(request))
                except BaseException as error:errors.append(error)
                finally:client.close()
            thread=threading.Thread(target=client_run);thread.start();c.control_connection(server,server_policy,r.peer_factory(x.coordinator));thread.join(3)
        assert not thread.is_alive()
        if errors:raise errors[0]
        print(json.dumps(dict(reply=results[0])),flush=True)
finally:x.close()
