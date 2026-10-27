"""Owned fixtures only: packaging/import closure, stdin and fixed-socket client."""
import copy
import json
import os
from pathlib import Path
import socket
import stat
import subprocess
import sys
import tempfile
import threading
import time
import types
import unittest
from unittest import mock
sys.dont_write_bytecode=True
import FrontendRenewalPeerTest as previous
r=previous.r;c=previous.c
REPO=Path(__file__).resolve().parents[2]
PROGRAM=r'''import hashlib,importlib.util,json,sys,types
from pathlib import Path
root=Path(sys.argv[1]);spec=importlib.util.spec_from_file_location('control_plane',root/'control_plane.py');c=importlib.util.module_from_spec(spec);sys.modules['control_plane']=c;spec.loader.exec_module(c);c.BUNDLE=str(root)
files={name:hashlib.sha256((root/name).read_bytes()).hexdigest() for name in c.FILES}
class IO:
 def file(self,path,limit=262144):
  assert Path(path).parent==root
  b=Path(path).read_bytes();assert len(b)<=limit;return b
class Policy:
 role='worker';config=dict(frontend_read_version=1);io=IO();accepted=dict(files=files)
 def assert_enabled(self):
  assert sorted(p.name for p in root.iterdir())==sorted(c.FILES)
  for name,sha in files.items():
   if hashlib.sha256((root/name).read_bytes()).hexdigest()!=sha:raise c.Unavailable('code')
policy=Policy()
if sys.argv[2]=='drift':(root/'frontend_renewal.py').write_text('raise RuntimeError("unverified code executed")')
if sys.argv[2]=='mainalias':
 c.__name__='__main__';sys.modules['__main__']=c;del sys.modules['control_plane']
if sys.argv[2]=='foreign':sys.modules['frontend_inputs']=types.SimpleNamespace(__file__='/unverified/application.py')
try:
 c.modules(policy);module=c.frontend_client_module(policy)
 assert module.__file__==str(root/'frontend_renewal.py')
 try:module.Connector().call({})
 except Exception:pass
 else:raise AssertionError('default connector enabled')
 print(json.dumps(dict(loaded=True,files=len(files),default_unavailable=True)))
except Exception as error:
 if sys.argv[2] in ('valid','mainalias'):raise
 assert 'unverified code executed' not in str(error)
 print(json.dumps(dict(refused=True)))
'''

class ConnectorTest(unittest.TestCase):
    def test_pinned_bundle_contains_complete_four_module_closure_and_isolated_import(self):
        for mode in ('valid','mainalias','drift','foreign'):
            with tempfile.TemporaryDirectory() as directory:
                root=Path(directory)
                for name in c.FILES:(root/name).write_bytes((REPO/'native'/name).read_bytes())
                result=subprocess.run([sys.executable,'-I','-S','-B','-c',PROGRAM,str(root),mode],capture_output=True,text=True,timeout=5)
                self.assertEqual(0,result.returncode,result.stderr);reply=json.loads(result.stdout)
                self.assertTrue(reply.get('loaded') if mode in ('valid','mainalias') else reply['refused'])
    def test_each_missing_client_body_fails_native_policy_before_loading(self):
        import NativeCompositionTest as native
        for name in ('frontend_inputs.py','frontend_transport.py','frontend_generation.py','frontend_renewal.py'):
            io=native.IO();del io.accepted['files'][name];io.seal()
            with native.role('root',io),self.assertRaises(c.Unavailable):c.Policy('root',io)
    def test_stdin_requires_one_bounded_line_and_eof_with_deadline(self):
        valid=r.php_json(dict(version=1,operation='frontend-renewal-write',activation_id=1,job_id=11,attempt_id=21,sequence=1))+b'\n'
        for raw in (valid,valid+b'{}',valid+b'\n',valid[:-1],b'x'*4097):
            read,write=os.pipe();os.write(write,raw);os.close(write)
            with os.fdopen(read,'rb',buffering=0) as source:
                if raw==valid:self.assertEqual(1,c.frontend_request(source,time.monotonic()+1)['sequence'])
                else:
                    with self.assertRaises((c.Unavailable,ValueError)):c.frontend_request(source,time.monotonic()+1)
        read,write=os.pipe()
        try:
            with os.fdopen(read,'rb',buffering=0) as source,self.assertRaises(c.Unavailable):c.frontend_request(source,time.monotonic()+0.02)
        finally:os.close(write)
    def test_fixed_endpoint_metadata_rejects_owner_mode_gid_link_and_symlink(self):
        parent=types.SimpleNamespace(st_dev=1,st_ino=2,st_uid=0,st_gid=0,st_mode=stat.S_IFDIR|0o755)
        leaf=types.SimpleNamespace(st_dev=1,st_ino=3,st_uid=0,st_gid=2001,st_mode=stat.S_IFSOCK|0o660,st_nlink=1)
        for field,value in [(None,None),('st_uid',33),('st_gid',2002),('st_nlink',2),('st_mode',stat.S_IFSOCK|0o666),('st_mode',stat.S_IFLNK|0o660)]:
            current=copy.copy(leaf)
            if field:setattr(current,field,value)
            with mock.patch.object(c.os,'open',return_value=10) as opened,mock.patch.object(c.os,'close'),mock.patch.object(c.os,'fstat',return_value=parent),mock.patch.object(c.os,'stat',return_value=current):
                if field:
                    with self.assertRaises(c.Unavailable):c.RootIO().control_endpoint(2001)
                else:self.assertEqual(3,c.RootIO().control_endpoint(2001)[-1][1])
                self.assertTrue(all(call.args[1]&os.O_NOFOLLOW for call in opened.call_args_list[1:]))
    def wire(self,*,changed=False,denied=False,slow=False):
        x=previous.old.Fixture();self.addCleanup(x.close);x.denied=denied
        actual,server=socket.socketpair();calls=[]
        class Socket:
            def __enter__(self):return self
            def __exit__(self,*args):actual.close()
            def __getattr__(self,name):return getattr(actual,name)
            def connect(self,path):
                calls.append(path)
                if slow:time.sleep(0.03)
        client=Socket();n=[0]
        class Metadata:
            def control_endpoint(self,gid):
                self_gid=gid;assert self_gid==2001;n[0]+=1;return (1,2+(1 if changed and n[0]>1 else 0),0,2001,stat.S_IFSOCK|0o660,1)
        config=dict(worker_uid=1001,db_uid=1002,frontend_read_version=1,control_gid=2001)
        sp=types.SimpleNamespace(role='root',config=config,assert_enabled=lambda:None);cp=types.SimpleNamespace(role='worker',config=config,assert_enabled=lambda:None)
        connector=r.Connector(cp,Metadata(),lambda family,kind:client);request=dict(version=1,operation='frontend-renewal-write',**x.request());results=[];errors=[]
        def run():
            try:results.append(connector.call(request,deadline=time.monotonic()+0.01 if slow else None))
            except BaseException as error:errors.append(error)
        with mock.patch.object(c,'peer',side_effect=lambda conn:0 if conn is client else 1001):
            thread=threading.Thread(target=run);thread.start();c.control_connection(server,sp,r.peer_factory(x.coordinator));thread.join(3)
        self.assertFalse(thread.is_alive());self.assertEqual([c.CONTROL],calls)
        return x,results,errors
    def test_fixed_connector_composes_real_peer_and_root_coordinator(self):
        x,results,errors=self.wire();self.assertEqual([],errors);self.assertEqual(1,results[0]['sequence']);self.assertEqual('complete',x.journal.row(1)[3])
    def test_endpoint_rebinding_after_write_never_confirms_or_replays(self):
        x,results,errors=self.wire(changed=True);self.assertEqual([],results);self.assertIsInstance(errors[0],r.p.Refused);self.assertEqual('complete',x.journal.row(1)[3])
        with self.assertRaises(r.p.Refused):x.renew()
    def test_missing_observations_and_connect_consuming_budget_refuse(self):
        for options in (dict(denied=True),dict(slow=True)):
            x,results,errors=self.wire(**options);self.assertEqual([],results);self.assertTrue(errors);self.assertIsNone(x.journal.row(1))
    def test_malformed_request_and_wrong_role_never_inspect_or_connect(self):
        for role in ('worker','db'):
            metadata=mock.Mock();sockets=mock.Mock();policy=types.SimpleNamespace(role=role,config=dict(frontend_read_version=1,control_gid=2001),assert_enabled=lambda:None)
            with self.assertRaises(r.p.Refused):r.Connector(policy,metadata,sockets).call(dict(version=1,operation='frontend-renewal-write',activation_id=True,job_id=11,attempt_id=21,sequence=1))
            metadata.control_endpoint.assert_not_called();sockets.assert_not_called()

if __name__=='__main__':unittest.main(verbosity=2)
