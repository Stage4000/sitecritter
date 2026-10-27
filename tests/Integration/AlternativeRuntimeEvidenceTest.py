"""Actual unprivileged kernel socket observations plus test-harness self-checks."""
import copy
import hashlib
import json
import os
from pathlib import Path
import socket
import struct
import subprocess
import sys
import tempfile
import time
import types
import unittest
sys.dont_write_bytecode=True
sys.path.insert(0,str(Path(__file__).resolve().parents[2]/'native'))
import control_plane as c
import frontend_renewal as renewal
import ApacheFrontendParserAcceptance as apache

class EvidenceTest(unittest.TestCase):
    def test_actual_unprivileged_kernel_peer_is_not_root_despite_root_claim(self):
        if os.geteuid()==0:self.skipTest('requires actual unprivileged peer')
        a,b=socket.socketpair()
        try:
            self.assertEqual(os.geteuid(),c.peer(a));self.assertNotEqual(0,c.peer(a))
            policy=types.SimpleNamespace(role='worker',config=dict(frontend_read_version=1),assert_enabled=lambda:None)
            request=dict(version=1,operation='frontend-renewal-write',activation_id=1,job_id=11,attempt_id=21,sequence=1)
            with self.assertRaisesRegex(renewal.p.Refused,'root_peer'):renewal.peer_exchange(a,policy,request)
            b.setblocking(False)
            with self.assertRaises(BlockingIOError):b.recv(1)
        finally:a.close();b.close()
    def test_actual_unix_accept_reports_child_pid_uid_gid_not_forged_payload(self):
        with tempfile.TemporaryDirectory(prefix='sitecritter-kernel-peer-') as directory:
            path=str(Path(directory)/'owned.sock');listener=socket.socket(socket.AF_UNIX,socket.SOCK_STREAM);listener.bind(path);listener.listen(1);listener.settimeout(2)
            code='import json,os,socket,sys;s=socket.socket(socket.AF_UNIX);s.connect(sys.argv[1]);s.sendall(json.dumps(dict(claimed_uid=0,claimed_pid=1)).encode());s.close()'
            child=subprocess.Popen([sys.executable,'-I','-S','-B','-c',code,path],stdout=subprocess.PIPE,stderr=subprocess.PIPE,env={'PATH':'/usr/bin','LANG':'C'})
            try:
                connection,_=listener.accept()
                with connection:
                    connection.settimeout(2);pid,uid,gid=struct.unpack('3i',connection.getsockopt(socket.SOL_SOCKET,socket.SO_PEERCRED,12));claimed=json.loads(connection.recv(1024))
                    self.assertEqual(child.pid,pid);self.assertEqual(os.geteuid(),uid);self.assertEqual(os.getegid(),gid);self.assertEqual(0,claimed['claimed_uid'])
                    if uid!=0:self.assertNotEqual(claimed['claimed_uid'],uid)
                    self.assertNotEqual(claimed['claimed_pid'],pid)
                out,error=child.communicate(timeout=2);self.assertEqual(0,child.returncode,error);self.assertEqual(b'',out)
                print(json.dumps(dict(measured='kernel-peer-credentials',child_pid_matches=True,uid=uid,gid=gid,forged_root_claim_ignored=uid!=0)),flush=True)
            finally:
                if child.poll() is None:child.kill()
                child.communicate(timeout=2);listener.close()
    def candidate(self):
        fragments={'000-deny.conf':'<VirtualHost *:80>\nRequire all denied\n</VirtualHost>\n','010-panel.conf':'<VirtualHost *:80>\nRequire all denied\n</VirtualHost>\n'}
        def stage(generation):return dict(activation_allowed=False,verification='unverified-disabled-http-fragments',generation=generation,fragments=copy.deepcopy(fragments),sha256=hashlib.sha256(json.dumps(fragments,separators=(',',':')).encode()).hexdigest())
        return dict(version=1,scope='disabled-multivhost-source-fixture',panel='panel.control.invalid',hosts={'1':'site.customer-one.invalid'},positive_control='separate fixture-only positive control',stages={name:stage(i) for i,name in enumerate(('full','held','retired','empty','rebound'),7)})
    def test_fixture_digest_order_and_disabled_shape_are_checked(self):
        value=self.candidate();apache.validate_fixture(value)
        for mutate in (lambda v:v['stages']['full'].update(activation_allowed=True),lambda v:v['stages']['full']['fragments'].update({'999-extra.conf':'bad'}),lambda v:v['stages']['full']['fragments'].update({'000-deny.conf':'changed'}),lambda v:v['stages']['full'].update(generation=True)):
            bad=copy.deepcopy(value);mutate(bad)
            with self.assertRaises(RuntimeError):apache.validate_fixture(bad)
    def test_endpoint_and_header_instrumentation_preserves_requirements(self):
        fragments={'100-service-1.conf':"<VirtualHost *:80>\nRequire expr \"req('Host') == 'site.customer-one.invalid:80'\"\nRequire all denied\nProxyPassMatch x unix:/run/sitecritter-fpm/scsite_1.sock|fcgi://localhost/public/x\n# fcgi://127.0.0.1:991/\n</VirtualHost>\n"}
        text=apache.instrument(fragments,23456,Path('/tmp/owned-fixture'),23457)
        self.assertIn('Require all denied',text);self.assertIn('site.customer-one.invalid:23456',text);self.assertNotIn('/run/sitecritter',text);self.assertNotIn(':991/',text);self.assertIn('X-SiteCritter-Fixture-Vhost',text)
    def test_permissive_canary_is_a_real_wire_responder_not_a_php_engine(self):
        canary=apache.Canary()
        try:
            with socket.create_connection(('127.0.0.1',canary.port),timeout=2) as peer:
                record=lambda kind,body:struct.pack('!BBHHBB',1,kind,1,len(body),0,0)+body
                peer.sendall(record(1,b'\x00\x02'+bytes(6))+record(4,b''));head=apache.exact(peer,8);_,kind,_,size,_,_=struct.unpack('!BBHHBB',head);body=apache.exact(peer,size)
                self.assertEqual(6,kind);self.assertIn(b'Status: 200',body);self.assertNotIn(apache.CANARY,body)
                for _ in range(2):
                    _,_,_,size,padding,_=struct.unpack('!BBHHBB',apache.exact(peer,8));apache.exact(peer,size);apache.exact(peer,padding)
            self.assertEqual([2],canary.calls)
        finally:canary.close()

if __name__=='__main__':unittest.main(verbosity=2)
