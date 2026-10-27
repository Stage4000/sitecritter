"""Owned Python pipe children only; never invoke fixed native argv or services."""
import hashlib
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import time
import unittest
from unittest import mock
sys.dont_write_bytecode=True
sys.path.insert(0,str(Path(__file__).resolve().parents[2]/'native'))
import frontend_transport as t
import FrontendTransportTest as previous

PROGRAM='''import hashlib,os,sys,time
mode=sys.argv[1]
if mode=='wait':time.sleep(5)
if mode=='stderr':sys.stderr.buffer.write(b'e'*200000);sys.stderr.buffer.flush()
if mode=='duplex':sys.stdout.buffer.write(b'x'*131072);sys.stdout.buffer.flush()
raw=sys.stdin.buffer.read()
if mode=='warning':sys.stderr.write('synthetic warning')
if mode=='nonzero':raise SystemExit(2)
if mode=='echo':sys.stdout.buffer.write(raw)
else:sys.stdout.buffer.write(hashlib.sha256(raw).hexdigest().encode())
'''


class RunnerTest(unittest.TestCase):
    def make(self,mode='echo',seconds=2.0):
        temp=tempfile.TemporaryDirectory();self.addCleanup(temp.cleanup);path=Path(temp.name)/'pipe.py';path.write_text(PROGRAM);path.chmod(0o600)
        policy=previous.Fixture().policy;children=[];calls=[]
        def spawn(argv,**options):
            calls.append((argv,options));child=subprocess.Popen([sys.executable,'-I','-S','-B',str(path),mode],**options);children.append(child);return child
        return t.Runner(policy,spawn,seconds),policy,children,calls
    def run_payload(self,runner,operation='current',padding=0):
        request=dict(version=1,operation=operation,mode='start',job_id=10,attempt_id=20)
        if padding:request['retained_routes']='x'*padding # Transport stress only, not a valid renderer request.
        raw=t.p.canonical(request).encode();return runner.run(t.source_argv(runner.policy,operation),raw,t.LIMITS[operation]),raw
    def test_fixed_argv_sanitized_environment_and_exact_small_round_trip(self):
        runner,_,children,calls=self.make();result,raw=self.run_payload(runner);self.assertEqual(raw,result)
        argv,options=calls[0];self.assertEqual(['frontend-source','current'],argv[-2:]);self.assertEqual({'PATH':'/usr/sbin:/usr/bin','LANG':'C','LC_ALL':'C'},options['env']);self.assertTrue(options['start_new_session'])
        self.assertEqual(0,children[0].returncode)
    def test_large_render_writes_and_reads_concurrently_without_pipe_deadlock(self):
        runner,_,children,_=self.make('duplex');result,raw=self.run_payload(runner,'render',2*1024*1024)
        self.assertEqual(b'x'*131072+hashlib.sha256(raw).hexdigest().encode(),result);self.assertEqual(0,children[0].returncode)
    def test_deadline_covers_blocked_stdin_and_child_is_killed_and_reaped(self):
        runner,_,children,_=self.make('wait',0.08);started=time.monotonic()
        with self.assertRaisesRegex(t.p.Refused,'timeout'):self.run_payload(runner,'render',2*1024*1024)
        self.assertLess(time.monotonic()-started,1.5);self.assertIsNotNone(children[0].returncode);self.assertLess(children[0].returncode,0)
    def test_stderr_flood_warning_nonzero_and_response_limit_refuse(self):
        for mode in ('stderr','warning','nonzero','duplex'):
            runner,_,children,_=self.make(mode)
            with self.assertRaises(t.p.Refused):self.run_payload(runner)
            self.assertIsNotNone(children[0].returncode)
    def test_short_writes_are_completed_and_partial_write_error_reaps(self):
        runner,_,children,_=self.make('echo');original=os.write
        with mock.patch.object(t.os,'write',side_effect=lambda fd,raw:original(fd,raw[:17])):
            result,raw=self.run_payload(runner,'render',10000)
        self.assertEqual(result,raw)
        runner,_,children,_=self.make('echo')
        with mock.patch.object(t.os,'write',side_effect=OSError('synthetic interrupted write')):
            with self.assertRaises(OSError):self.run_payload(runner)
        self.assertIsNotNone(children[0].returncode)
    def test_default_unknown_argv_operation_uid_and_per_operation_request_bounds_refuse_before_spawn(self):
        with self.assertRaises(t.p.Refused):t.Runner().run([],b'{}',4096)
        runner,policy,children,_=self.make();payload=t.p.canonical(dict(operation='current')).encode()
        for argv,raw,limit in [(['/bin/sh'],payload,4096),(t.source_argv(policy,'current'),b'{"operation":"render"}',4096),(t.source_argv(policy,'current'),t.p.canonical(dict(operation='current',padding='x'*5000)).encode(),4096)]:
            with self.assertRaises(t.p.Refused):runner.run(argv,raw,limit)
        policy.identities['db']=(True,1002)
        with self.assertRaises(t.p.Refused):runner.run([],payload,4096)
        self.assertEqual([],children)
    def test_explicit_source_factory_defaults_and_partial_metadata_never_spawn(self):
        with self.assertRaises(t.p.Refused):
            with t.source_factory():pass
        x=previous.Fixture();children=[]
        x.old.files.data[t.inputs.APPROVAL]=b'{}'
        with self.assertRaises(t.p.Refused):
            with t.source_factory(x.policy,x.old.files,x.old.targets,lambda *a,**k:children.append(1)):pass
        self.assertEqual([],children)
        x=previous.Fixture()
        with t.source_factory(x.policy,x.old.files,x.old.targets,lambda *a,**k:None) as pipeline:
            self.assertIs(pipeline.provider.primary.channel,pipeline.channel);self.assertIsInstance(pipeline.channel.runner,t.Runner)
    def test_policy_revocation_after_confirmed_subprocess_prevents_result(self):
        runner,policy,children,_=self.make();original=runner.spawn
        def spawn(argv,**options):child=original(argv,**options);policy.enabled=False;return child
        runner.spawn=spawn
        with self.assertRaises(t.p.Refused):self.run_payload(runner)
        self.assertEqual(0,children[0].returncode)


if __name__=='__main__':unittest.main(verbosity=2)
