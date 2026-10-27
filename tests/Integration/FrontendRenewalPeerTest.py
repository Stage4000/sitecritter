"""Owned socketpairs/trees, synthetic roles/observations, no host listener."""
import copy
import hashlib
from pathlib import Path
import socket
import sys
import threading
import types
import unittest
from unittest import mock
sys.dont_write_bytecode=True
import FrontendRenewalRootTest as old
import NativeCompositionTest as native
r=old.r;c=r.g.transport.control

class PeerTest(unittest.TestCase):
    def make(self):x=old.Fixture();self.addCleanup(x.close);return x
    def policy_io(self):
        io=native.IO();io.config.update(frontend_read_version=1,frontend_uid=1004);io.accounts['sitecritter-frontend-read']=(1004,1004);io.groups['sitecritter-frontend-read']=1004
        io.data['/etc/sitecritter/native-frontend-db.json']=b'synthetic-independent-reader';io.accepted['db_configs']['frontend']=native.sha(io.data['/etc/sitecritter/native-frontend-db.json']);io.seal();return io
    def test_actual_root_policy_coexist_writer_and_frontend_source_drop_groups(self):
        io=self.policy_io()
        with native.role('root',io):
            policy=c.Policy('root',io);argv=r.g.transport.source_argv(policy,'renewal')
            self.assertEqual(['--reuid=1004','--regid=1004','--groups=2002'],argv[1:4])
            with mock.patch.object(c,'bounded_process',return_value=b'{}') as run:
                c.Sql(policy).call('refresh',dict(version=1,job_id=10,attempt_id=20));self.assertIn('--reuid=1002',run.call_args.args[0])
        with native.role('db',io):
            policy=c.Policy('db',io);self.assertNotIn(('/etc/sitecritter/native-frontend-db.json',0o640,1004),io.calls[-2:])
    def test_partial_boolean_alias_and_mixed_policy_contracts_refuse(self):
        for change in (lambda io:io.config.pop('frontend_uid'),lambda io:io.config.update(frontend_read_version=True),lambda io:io.config.update(frontend_uid=1002),lambda io:io.accounts.update({'sitecritter-frontend-read':(1004,2001)}),lambda io:io.config.update(grant_policy='activation-read-v1'),lambda io:io.accepted['db_configs'].pop('frontend')):
            io=self.policy_io();change(io);io.seal()
            with native.role('root',io),self.assertRaises((c.Unavailable,KeyError)):c.Policy('root',io)
    def test_frontend_primary_group_name_mismatch_and_numeric_alias_refuse(self):
        io=self.policy_io();io.groups['sitecritter-frontend-read']=1005
        with native.role('root',io),self.assertRaises(c.Unavailable):c.Policy('root',io)
        reader=c.RootIO();group=types.SimpleNamespace(gr_name='sitecritter-frontend-read',gr_gid=1004);alias=types.SimpleNamespace(gr_name='foreign-group',gr_gid=1004)
        with mock.patch.object(c.grp,'getgrnam',return_value=group),mock.patch.object(c.grp,'getgrall',return_value=[group,alias]),self.assertRaises(c.Unavailable):reader.group('sitecritter-frontend-read')
    def test_worker_policy_never_reads_db_secrets_and_has_only_control_group(self):
        io=self.policy_io();io.calls=[]
        with native.role('worker',io),mock.patch.object(c.os,'getgroups',return_value=[2001]):policy=c.Policy('worker',io)
        self.assertEqual([],[(p,m,g) for p,m,g in io.calls if p.endswith('-db.json')]);self.assertEqual('worker',policy.role)
        with native.role('worker',io),mock.patch.object(c.os,'getgroups',return_value=[2001,2002]),self.assertRaises(c.Unavailable):c.Policy('worker',io)
    def wire(self,x,operation='frontend-renewal-write',uid=1001,root=0,factory=None,change_reply=None):
        client,server=socket.socketpair();config=dict(worker_uid=1001,db_uid=1002,frontend_uid=1004,frontend_read_version=1)
        sp=types.SimpleNamespace(role='root',config=config,assert_enabled=lambda:None);cp=types.SimpleNamespace(role='worker',config=config,assert_enabled=lambda:None)
        request=dict(version=1,operation=operation,**x.request())
        with mock.patch.object(c,'peer',side_effect=lambda conn:root if conn is client else uid):
            result=[];errors=[]
            def client_run():
                try:result.append(r.peer_exchange(client,cp,request))
                except BaseException as error:errors.append(error)
                finally:client.close()
            thread=threading.Thread(target=client_run);thread.start()
            c.control_connection(server,sp,factory if factory is not None else r.peer_factory(x.coordinator));thread.join(3)
        self.assertFalse(thread.is_alive())
        if errors:raise errors[0]
        return result[0]
    def test_connected_pending_write_clear_validation_and_no_duplicate(self):
        x=self.make();reply=self.wire(x);self.assertEqual(1,reply['sequence']);self.assertEqual('complete',x.journal.row(1)[3])
        self.assertEqual('frontend-renewal-pending',self.wire(x,'frontend-renewal-pending')['operation'])
        x.phase='clear';self.assertEqual('frontend-renewal-current',self.wire(x,'frontend-renewal-current')['operation'])
        with self.assertRaises(r.p.Refused):self.wire(x)
        self.assertEqual(1,x.journal.row(1)[2])
    def test_readonly_db_unknown_peers_and_default_observer_cannot_publish(self):
        for uid in (1002,1004,9999):
            x=self.make()
            with self.assertRaises(r.p.Refused):self.wire(x,uid=uid)
            self.assertIsNone(x.journal.row(1))
        x=self.make()
        with self.assertRaises(r.p.Refused):self.wire(x,factory=r.peer_factory())
        self.assertIsNone(x.journal.row(1))
    def test_client_requires_kernel_root_peer(self):
        x=self.make()
        with self.assertRaises(r.p.Refused):self.wire(x,root=1004)
        self.assertIsNone(x.journal.row(1))
    def test_bad_fields_and_old_schema_cannot_select_a_lease_or_path(self):
        for extra in (dict(context={}),dict(lease={}),dict(path='/tmp/anything'),dict(observer=True),dict(role='root')):
            a,b=socket.socketpair();self.addCleanup(a.close);self.addCleanup(b.close)
            a.sendall(r.php_json(dict(version=1,operation='frontend-renewal-write',activation_id=1,job_id=11,attempt_id=21,sequence=1,**extra))+b'\n')
            with self.assertRaises(c.Unavailable):c.frame(b)
    def test_failure_after_reservation_stays_uncertain_through_peer_retry(self):
        x=self.make()
        with mock.patch.object(x.files,'write',side_effect=OSError('synthetic')):
            with self.assertRaises(r.p.Refused):self.wire(x)
        self.assertEqual('pending',x.journal.row(1)[3])
        with self.assertRaises(r.p.Refused):self.wire(x)
    def test_revoked_or_expired_observation_never_gets_peer_confirmation(self):
        for expired in (False,True):
            x=self.make()
            if expired:x.now+=5000000000
            else:x.denied=True
            with self.assertRaises(r.p.Refused):self.wire(x)
            self.assertIsNone(x.journal.row(1))
    def test_new_reader_source_never_aliases_old_activation_core(self):
        x=self.make();x.source.policy.config.update(frontend_read_version=1,frontend_uid=1004);x.source.policy.identities['frontend']=(1004,1004);x.source.policy.accepted['db_configs']['frontend']='e'*64
        # Keep the protected state pinned to old source d. Hash equality is not
        # rewritten merely because a new connection points at the same database.
        def runner(argv,payload,limit):
            req=r.p.decode(payload);staged=x.source.staging.read()
            return r.php_json(dict(version=1,operation=req['operation'],source_sha256='e'*64,profile_sha256=staged.profile_sha256,bundle_sha256=staged.bundle_sha256,result=x.state))
        x.channel.runner=types.SimpleNamespace(run=runner)
        with self.assertRaises(r.p.Refused):self.wire(x)
        self.assertIsNone(x.journal.row(1))

if __name__=='__main__':unittest.main(verbosity=2)
