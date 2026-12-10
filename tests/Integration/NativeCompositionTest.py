"""Composition/policy/installation proof only. No root actions, protected binds or services."""
import contextlib
import copy
import hashlib
import json
import os
from pathlib import Path
import socket
import sys
import tempfile
import threading
import time
import types
import unittest
from unittest import mock
sys.dont_write_bytecode=True
sys.path.insert(0,str(Path(__file__).resolve().parents[2]/'native'))
import control_plane as c
import native_install as install
import native_templates as templates
import preparation_broker as prep
import request_admission as admission
import fpm_lifecycle as fpm
from ResoluteEndpointBracketTest import EndpointBracketTest


def raw(value):return json.dumps(value,sort_keys=True,separators=(',',':')).encode()
def sha(value):return hashlib.sha256(value).hexdigest()


class IO:
    def __init__(self):
        self.data={};self.calls=[];self.floor=1024;self.extra=[];self.bad_directory=None
        self.accounts={'sitecritter-worker':(1001,1001),'sitecritter-native-db':(1002,1002),'sitecritter-admission':(1003,1003),'www-data':(33,33)}
        self.groups={'sitecritter-control':2001,'sitecritter-readiness':2002,'www-data':33,'sitecritter-native-db':1002,'sitecritter-admission':1003}
        self.config=dict(version=1,enabled=True,mode='accepted-native-source',worker_uid=1001,db_uid=1002,admission_uid=1003,control_gid=2001,readiness_gid=2002,frontend_gid=33,uid_min=10000,uid_max=20000,control_plane_host='panel.control.invalid',max_services=4)
        for name in c.FILES:self.data[c.BUNDLE+'/'+name]=('trusted-code-'+name).encode()
        for name in c.DEPENDENCIES:self.data[name]=('trusted-distribution-'+name).encode()
        for name in c.INSTALLATION:self.data[name]=('trusted-unit-'+name).encode()
        for role in ('db','admission'):self.data['/etc/sitecritter/native-'+role+'-db.json']=raw(dict(synthetic=role))
        self.accepted=dict(version=1,purpose='native-runtime-acceptance',config_sha256='',files={name:sha(self.data[c.BUNDLE+'/'+name]) for name in c.FILES},dependencies={name:sha(self.data[name]) for name in c.DEPENDENCIES},installation={name:sha(self.data[name]) for name in c.INSTALLATION},unpublished_root=self.inventory(),db_configs={role:sha(self.data['/etc/sitecritter/native-'+role+'-db.json']) for role in ('db','admission')},attestations=c.ATTESTATIONS,evidence_sha256='a'*64)
        self.seal()
    def seal(self):
        self.data[c.CONFIG]=raw(self.config);self.accepted['config_sha256']=sha(self.data[c.CONFIG]);self.data[c.ACCEPTED]=raw(self.accepted)
    def file(self,path,mode=0o644,gid=None,limit=65536):
        self.calls.append((path,mode,gid));return self.data[path]
    def names(self):return sorted(list(c.FILES)+self.extra)
    def directory(self,path,mode,gid=0):
        if path==self.bad_directory:raise c.Unavailable('directory')
    def inventory(self):return dict(device=4,inode=99,inventory_confirmed=True)
    def local_identities(self):pass
    def account(self,name):return self.accounts[name]
    def group(self,name):return self.groups[name]
    def endpoint_floor(self):return self.floor


@contextlib.contextmanager
def role(name,io):
    uid=0 if name=='root' else io.config[name+'_uid'];gid=0 if name=='root' else io.accounts[c.ROLES[name]][1]
    groups=[] if name=='root' else [2002]+([2001] if name=='db' else [])
    with mock.patch.object(c.os,'geteuid',return_value=uid),mock.patch.object(c.os,'getegid',return_value=gid),mock.patch.object(c.os,'getgroups',return_value=groups):yield


class PolicyTest(unittest.TestCase):
    def test_trial_policy_requires_integer_version_and_independently_pinned_helper(self):
        io=IO()
        self.assertIn('trial-entitlement.php',c.FILES)
        with role('root',io):c.Policy('root',io)
        io.config['trial_entitlements_version']=1;io.seal()
        with role('root',io):c.Policy('root',io)
        for bad in (True,False,'1',0,2,None,[],{}):
            with self.subTest(version=bad):
                io=IO();io.config['trial_entitlements_version']=bad;io.seal()
                with role('root',io),self.assertRaisesRegex(c.Unavailable,'trial_policy'):
                    c.Policy('root',io)
        for enabled in (False,True):
            with self.subTest(trial_enabled=enabled):
                io=IO()
                if enabled:io.config['trial_entitlements_version']=1
                io.seal()
                with role('root',io):policy=c.Policy('root',io)
                io.data[c.BUNDLE+'/trial-entitlement.php']=b'changed-unaccepted-trial-helper'
                with role('root',io),self.assertRaises(c.Unavailable):policy.assert_enabled()
                io.accepted['files']['trial-entitlement.php']=sha(io.data[c.BUNDLE+'/trial-entitlement.php']);io.seal()
                # Changed acceptance is independently detected by an old context.
                with role('root',io),self.assertRaises(c.Unavailable):policy.assert_enabled()

    def test_process_configuration_capture_is_a_required_serving_source(self):
        self.assertIn('frontend_process_observation', c._SERVING_MODULES)
        for change in ('missing', 'drift'):
            io = IO()
            if change == 'missing':
                del io.accepted['files']['frontend_process_observation.py']; io.seal()
            else:
                io.data[c.BUNDLE + '/frontend_process_observation.py'] = b'changed'
            with self.subTest(change=change), role('root', io), self.assertRaises(c.Unavailable): c.Policy('root', io)

    def test_legacy_cutover_collector_is_required_in_the_serving_closure(self):
        self.assertIn('frontend_cutover_observation', c._SERVING_MODULES)
        for change in ('missing', 'drift'):
            io = IO()
            if change == 'missing':
                del io.accepted['files']['frontend_cutover_observation.py']; io.seal()
            else:
                io.data[c.BUNDLE + '/frontend_cutover_observation.py'] = b'changed'
            with self.subTest(change=change), role('root', io), self.assertRaises(c.Unavailable): c.Policy('root', io)

    def test_cohort_source_and_private_probe_are_required_in_serving_closure(self):
        self.assertIn('frontend_cohort_observation', c._SERVING_MODULES)
        self.assertIn('apache_denied_observation', c._SERVING_MODULES)
        for change in ('missing', 'drift'):
            io = IO()
            if change == 'missing':
                del io.accepted['files']['frontend_cohort_observation.py']; io.seal()
            else:
                io.data[c.BUNDLE + '/frontend_cohort_observation.py'] = b'changed'
            with self.subTest(change=change), role('root', io), self.assertRaises(c.Unavailable):
                c.Policy('root', io)

    def test_denied_observer_sources_are_mandatory_pinned_native_inventory(self):
        for name in ('apache_denied_observation.py','frontend_denied_observer.py'):
            for change in ('missing','drift'):
                io=IO()
                if change=='missing':del io.accepted['files'][name];io.seal()
                else:io.data[c.BUNDLE+'/'+name]=b'changed'
                with self.subTest(name=name,change=change),role('root',io),self.assertRaises(c.Unavailable):
                    c.Policy('root',io)

    def test_activated_admission_policy_is_explicit_and_pins_the_ledger_source(self):
        io=IO();io.config['admission_policy']='activation-v2';io.seal()
        with role('admission',io):policy=c.Policy('admission',io)
        self.assertEqual('activation-v2',policy.config['admission_policy'])
        self.assertIn('frontend-activation.php',policy.accepted['files'])
        for value in (True,1,None,'legacy-v1','activation-v1'):
            io=IO();io.config['admission_policy']=value;io.seal()
            with self.subTest(value=value),role('admission',io),self.assertRaises(c.Unavailable):c.Policy('admission',io)
        io=IO();io.config['admission_policy']='activation-v2';io.seal()
        io.data[c.BUNDLE+'/frontend-activation.php']=b'changed'
        with role('admission',io),self.assertRaisesRegex(c.Unavailable,'code'):c.Policy('admission',io)

    def test_activated_admission_sql_operation_cannot_downgrade_or_borrow_another_role(self):
        request=dict(version=1,operation='admit',service_id=1,customer_id=2,host='site.customer.invalid')
        for grant_policy in (None,'activation-read-v1'):
            io=IO();io.config['admission_policy']='activation-v2'
            if grant_policy is not None:io.config['grant_policy']=grant_policy
            io.seal()
            with role('admission',io):
                policy=c.Policy('admission',io)
                with mock.patch.object(c,'bounded_process',return_value=b'{}') as process:
                    c.Sql(policy).call('admit-activated',request)
                    self.assertEqual('admit-activated',json.loads(process.call_args.args[1])['operation'])
                    self.assertEqual(c.php_argv(),process.call_args.args[0])
                    with self.assertRaisesRegex(c.Unavailable,'sql_operation'):c.Sql(policy).call('admit',request)
                    self.assertEqual(1,process.call_count)
        for name in ('root','db'):
            io=IO();io.config['admission_policy']='activation-v2';io.seal()
            with role(name,io),mock.patch.object(c,'bounded_process') as process:
                policy=c.Policy(name,io)
                with self.assertRaisesRegex(c.Unavailable,'sql_operation'):c.Sql(policy).call('admit-activated',request)
                process.assert_not_called()
        io=IO()
        with role('admission',io),mock.patch.object(c,'bounded_process') as process:
            policy=c.Policy('admission',io)
            with self.assertRaisesRegex(c.Unavailable,'sql_operation'):c.Sql(policy).call('admit-activated',request)
            process.assert_not_called()

    def test_each_role_validates_complete_immutable_inventory_before_module_loading(self):
        for name in ('root','db','admission'):
            io=IO()
            with role(name,io):policy=c.Policy(name,io)
            credential_reads=[path for path,_,_ in io.calls if path.endswith('-db.json')]
            self.assertEqual(2 if name=='root' else 1,len(credential_reads))
            self.assertIn('control_plane.py',policy.accepted['files'])
            self.assertTrue(all(path in policy.accepted['dependencies'] for path in c.EXTENSIONS))
    def test_native_tls_python_files_are_pinned_readonly_before_loading(self):
        expected = ['/usr/lib/python3.12/ssl.py', '/usr/lib/python3.12/lib-dynload/_ssl.cpython-312-x86_64-linux-gnu.so']
        self.assertEqual(expected, list(c.PYTHON_TLS))
        for name in ('root', 'db', 'admission'):
            io = IO()
            with role(name, io): c.Policy(name, io)
            for path in expected: self.assertIn((path, 0o644, None), io.calls)
        for path in expected:
            for defect in ('missing pin', 'changed bytes'):
                io = IO()
                if defect == 'missing pin': del io.accepted['dependencies'][path]; io.seal()
                else: io.data[path] = b'changed'
                with self.subTest(path=path, defect=defect), role('root', io), \
                        mock.patch.object(c.importlib.util, 'spec_from_file_location') as loading, \
                        mock.patch.object(c.subprocess, 'Popen') as spawning:
                    with self.assertRaises(c.Unavailable): c.Policy('root', io)
                    loading.assert_not_called(); spawning.assert_not_called()

    def test_disabled_missing_malformed_and_expanded_acceptance_never_import_or_spawn(self):
        cases=[lambda io:io.config.update(enabled=False),lambda io:io.accepted.update(attestations=[]),lambda io:io.accepted['files'].update(extra='a'*64),lambda io:io.accepted.update(version=True),lambda io:io.accepted.update(purpose='install-disabled-native-source'),lambda io:io.config.update(uid_min=True),lambda io:io.config.update(max_services=65)]
        for change in cases:
            io=IO();change(io);io.seal()
            with self.subTest(change=change),role('root',io),mock.patch.object(c.importlib.util,'spec_from_file_location') as imports,mock.patch.object(c.subprocess,'Popen') as popen:
                with self.assertRaises((c.Unavailable,KeyError)):c.Policy('root',io)
                imports.assert_not_called();popen.assert_not_called()
    def test_code_binary_extension_units_directory_and_endpoint_drift_deny(self):
        for path in [c.BUNDLE+'/control_plane.py',c.BUNDLE+'/fpm_lifecycle.py',c.EXTENSIONS[0],'/usr/bin/setpriv',c.INSTALLATION[0],'/etc/sitecritter/native-db-db.json']:
            io=IO();io.data[path]=b'changed'
            with self.subTest(path=path),role('root',io),self.assertRaises(c.Unavailable):c.Policy('root',io)
        for floor in (0,991,65536):
            io=IO();io.floor=floor
            with role('root',io),self.assertRaises(c.Unavailable):c.Policy('root',io)
        io=IO();io.extra=['injected.py']
        with role('root',io),self.assertRaises(c.Unavailable):c.Policy('root',io)
        io=IO();io.bad_directory=c.READY
        with role('root',io),self.assertRaises(c.Unavailable):c.Policy('root',io)
    def test_noble_php_modules_are_loaded_in_pinned_dependency_order(self):
        extensions = [
            '/usr/lib/php/20230831/mysqlnd.so',
            '/usr/lib/php/20230831/pdo.so',
            '/usr/lib/php/20230831/pdo_mysql.so',
            '/usr/lib/php/20230831/posix.so',
        ]
        self.assertEqual(extensions, list(c.EXTENSIONS))
        self.assertTrue(set(extensions).issubset(c.DEPENDENCIES))
        args = c.php_argv()
        self.assertEqual(['/usr/bin/php8.3', '-n'], args[:2])
        self.assertEqual(['extension=' + path for path in extensions], args[3:10:2])
        self.assertEqual(['-d'] * 4, args[2:10:2])
        self.assertEqual(c.BUNDLE + '/sql-bridge.php', args[-1])

        io = IO()
        with role('root', io):
            c.Policy('root', io)
        for path in extensions:
            self.assertIn((path, 0o644, None), io.calls)

    def test_mysqlnd_missing_manifest_entry_file_or_matching_digest_blocks_sql(self):
        path = '/usr/lib/php/20230831/mysqlnd.so'
        with self.subTest(state='missing from accepted manifest'):
            io = IO()
            del io.accepted['dependencies'][path]
            io.seal()
            with role('root', io), mock.patch.object(c.subprocess, 'Popen') as popen:
                with self.assertRaisesRegex(c.Unavailable, 'acceptance'):
                    c.Policy('root', io)
                popen.assert_not_called()

        for state in ('file missing', 'digest changed'):
            with self.subTest(state=state):
                io = IO()
                with role('root', io):
                    sql = c.Sql(c.Policy('root', io))
                    read = io.file

                    def read_dependency(filename, *args, **kwargs):
                        if filename == path and state == 'file missing':
                            raise FileNotFoundError(filename)
                        return read(filename, *args, **kwargs)

                    if state == 'digest changed':
                        io.data[path] += b'changed'
                    error = FileNotFoundError if state == 'file missing' else c.Unavailable
                    with mock.patch.object(io, 'file', side_effect=read_dependency):
                        with mock.patch.object(c, 'bounded_process') as child, self.assertRaises(error):
                            sql.call('refresh', dict(version=1, job_id=1, attempt_id=2))
                        child.assert_not_called()

    def test_wrong_identity_or_extra_supplementary_membership_deny(self):
        io=IO()
        with role('db',io),mock.patch.object(c.os,'getgroups',return_value=[2001,2002,33]),self.assertRaises(c.Unavailable):c.Policy('db',io)
        with role('db',io),mock.patch.object(c.os,'getgroups',return_value=[2002]),self.assertRaises(c.Unavailable):c.Policy('db',io)
        with role('admission',io),mock.patch.object(c.os,'geteuid',return_value=1001),self.assertRaises(c.Unavailable):c.Policy('admission',io)
        io.accounts['sitecritter-admission']=(1002,1003)
        with role('root',io),self.assertRaises(c.Unavailable):c.Policy('root',io)
    def test_long_lived_policy_never_adopts_replaced_accepted_code_or_config(self):
        io=IO()
        with role('root',io):
            policy=c.Policy('root',io);path=c.BUNDLE+'/fpm_lifecycle.py';io.data[path]=b'new-approved-code'
            io.accepted['files']['fpm_lifecycle.py']=sha(io.data[path]);io.seal()
            with self.assertRaises(c.Unavailable):policy.assert_enabled()
            # A new process may validate the newly accepted source; the old
            # process must never keep executing old imports under new approval.
            c.Policy('root',io)

    def test_identity_backend_and_uid_gid_aliases_cannot_broaden_native_roles(self):
        io=IO()
        with role('root',io),mock.patch.object(io,'local_identities',side_effect=c.Unavailable('remote_nss')),self.assertRaises(c.Unavailable):c.Policy('root',io)
        reader=c.RootIO();local=b'passwd: files systemd\ngroup: files systemd\nshadow: files\n'
        with mock.patch.object(reader,'file',return_value=local):reader.local_identities()
        with mock.patch.object(reader,'file',return_value=local.replace(b'passwd: files systemd',b'passwd: files ldap')),self.assertRaises(c.Unavailable):reader.local_identities()
        account=types.SimpleNamespace(pw_name='sitecritter-native-db',pw_uid=1002,pw_gid=1002)
        alias=types.SimpleNamespace(pw_name='mysql',pw_uid=1002,pw_gid=1002)
        with mock.patch.object(c.pwd,'getpwnam',return_value=account),mock.patch.object(c.pwd,'getpwall',return_value=[account,alias]),self.assertRaises(c.Unavailable):reader.account('sitecritter-native-db')
        group=types.SimpleNamespace(gr_name='sitecritter-readiness',gr_gid=2002)
        extra=types.SimpleNamespace(gr_name='other-service',gr_gid=2002)
        with mock.patch.object(c.grp,'getgrnam',return_value=group),mock.patch.object(c.grp,'getgrall',return_value=[group,extra]),self.assertRaises(c.Unavailable):reader.group('sitecritter-readiness')

    def test_sql_adapter_exact_drop_groups_and_role_operation_allowlist(self):
        io=IO()
        with role('root',io):
            policy=c.Policy('root',io)
            with mock.patch.object(c,'bounded_process',return_value=b'{}') as run:
                c.Sql(policy).call('refresh',dict(version=1,job_id=1,attempt_id=2))
                argv,payload,remaining=run.call_args.args
                self.assertEqual(['/usr/bin/setpriv','--reuid=1002','--regid=1002','--groups=2001,2002','--no-new-privs','--'],argv[:6]);self.assertNotIn('--keep-groups',argv)
                self.assertEqual(c.php_argv(),argv[6:]);self.assertLessEqual(remaining,1)
                self.assertTrue(all('extension='+path in argv for path in c.EXTENSIONS))
                with self.assertRaises(c.Unavailable):c.Sql(policy).call('publish',{})
        with role('admission',io):
            policy=c.Policy('admission',io)
            with mock.patch.object(c,'bounded_process') as run,self.assertRaises(c.Unavailable):c.Sql(policy).call('start',{})
            run.assert_not_called()


class TransportTest(unittest.TestCase):
    def policy(self):
        return types.SimpleNamespace(assert_enabled=lambda:None,config=dict(worker_uid=os.getuid(),db_uid=os.getuid()+1,control_gid=2001,readiness_gid=2002),role='root')
    def exchange(self,message,uid=None):
        policy=self.policy();left,right=socket.socketpair();effects=[]
        @contextlib.contextmanager
        def factory(operation):
            effects.append(operation);yield lambda req:dict(job_id=req['job_id'],attempt_id=req['attempt_id'])
        def serve():
            with mock.patch.object(c,'peer',return_value=os.getuid() if uid is None else uid):c.control_connection(left,policy,factory)
        worker=threading.Thread(target=serve);worker.start();right.sendall(message);right.shutdown(socket.SHUT_WR);response=right.recv(4096);right.close();worker.join(3);self.assertFalse(worker.is_alive());return json.loads(response),effects
    def test_actual_owned_socketpair_peer_role_and_ids_only_transport(self):
        response,effects=self.exchange(raw(dict(version=1,operation='start',job_id=1,attempt_id=2))+b'\n')
        self.assertEqual('confirmed',response['status']);self.assertEqual(['start'],effects)
        for operation in ('refresh','renew'):
            response,effects=self.exchange(raw(dict(version=1,operation=operation,job_id=1,attempt_id=2))+b'\n')
            self.assertEqual('unconfirmed',response['status']);self.assertEqual([],effects)
            response,effects=self.exchange(raw(dict(version=1,operation=operation,job_id=1,attempt_id=2))+b'\n',os.getuid()+1)
            self.assertEqual('confirmed',response['status'])
    def test_bad_frames_unknown_peer_injected_fields_and_boolean_ids_do_not_reach_factory(self):
        messages=[b'{}\n',b'{}\n{}\n',b'x'*4097+b'\n',b'{"version":1,"version":1}\n']
        for change in [dict(job_id=True),dict(operation='restart'),dict(path='/etc/passwd'),dict(uid=0),dict(version=True)]:
            messages.append(raw(dict(dict(version=1,operation='start',job_id=1,attempt_id=2),**change))+b'\n')
        for message in messages:
            result,effects=self.exchange(message);self.assertEqual('unconfirmed',result['status']);self.assertEqual([],effects)
        result,effects=self.exchange(raw(dict(version=1,operation='start',job_id=1,attempt_id=2))+b'\n',0)
        self.assertEqual('unconfirmed',result['status']);self.assertEqual([],effects)
    def test_inherited_listener_requires_exact_activation_family_type_address_and_floor_policy(self):
        listener=mock.Mock(family=socket.AF_INET,type=socket.SOCK_STREAM);listener.getsockopt.return_value=1;listener.getsockname.return_value=('127.0.0.1',991)
        env={'LISTEN_PID':str(os.getpid()),'LISTEN_FDS':'1'}
        with mock.patch.dict(c.os.environ,env),mock.patch.object(c.socket,'socket',return_value=listener):
            self.assertIs(listener,c.inherited_listener(self.policy(),'admission'))
            for address in [('0.0.0.0',991),('127.0.0.1',49991),('127.0.0.2',991)]:
                listener.getsockname.return_value=address
                with self.assertRaises(c.Unavailable):c.inherited_listener(self.policy(),'admission')
            listener.getsockname.return_value=('127.0.0.1',991);listener.getsockopt.return_value=0
            with self.assertRaises(c.Unavailable):c.inherited_listener(self.policy(),'admission')
        with mock.patch.dict(c.os.environ,{'LISTEN_PID':'0','LISTEN_FDS':'1'}),self.assertRaises(c.Unavailable):c.inherited_listener(self.policy(),'admission')
    def test_protected_root_client_requires_peer_and_fresh_exact_epoch_binding(self):
        policy=self.policy();policy.role='db'
        binding=dict(service_id=1,customer_id=2,job_id=3,attempt_id=4,generation=5,intent_epoch=6,target_fingerprint='a'*64,hosts_sha256='b'*64)
        boot='11111111-1111-1111-1111-111111111111';clock=mock.Mock();clock.sample.return_value=(boot,10)
        document=admission.canonical(admission.lease_evidence(binding,boot,10,10,True))
        def exchange(reply,uid=0,evidence=document):
            connection=mock.Mock();connection.recv.return_value=raw(dict(version=1,status='confirmed',binding=reply))+b'\n'
            factory=mock.MagicMock();factory.return_value.__enter__.return_value=connection
            info=types.SimpleNamespace(st_uid=0,st_mode=0o040755)
            node=types.SimpleNamespace(st_uid=0,st_gid=2001,st_mode=0o140660,st_nlink=1)
            with mock.patch.object(c,'RootIO',return_value=IO()),mock.patch.object(c.os,'open',return_value=1234),mock.patch.object(c.os,'close'),mock.patch.object(c.os,'fstat',return_value=info),mock.patch.object(c.os,'stat',return_value=node),mock.patch.object(c.socket,'socket',factory),mock.patch.object(c,'peer',return_value=uid),mock.patch.object(admission,'ReadinessStore') as store,mock.patch.object(admission,'BootClock',return_value=clock):
                store.return_value.read.return_value=evidence
                return c.readiness_client(policy,3,4,'renew',admission)
        self.assertEqual(binding,exchange(binding))
        for changed in [dict(binding,intent_epoch=7),dict(binding,job_id=5),dict(binding,generation=6),dict(binding,uid=0)]:
            with self.assertRaises((c.Unavailable,admission.Denied)):exchange(changed)
        with self.assertRaises(c.Unavailable):exchange(binding,1001)
        clock.sample.return_value=(boot,10+admission.LEASE_NS)
        with self.assertRaises(admission.Denied):exchange(binding)

    def test_bounded_owned_children_timeout_output_and_stderr_are_redacted(self):
        self.assertEqual(b'{}\n',c.bounded_process([sys.executable,'-I','-S','-c','print("{}")'],b'',1))
        for program,seconds in [('import time;time.sleep(3)',0.05),('print("x"*20000)',1),('import sys;sys.stderr.write("synthetic-secret");sys.exit(1)',1)]:
            with self.assertRaises(c.Unavailable) as caught:c.bounded_process([sys.executable,'-I','-S','-c',program],b'',seconds)
            self.assertNotIn('synthetic-secret',str(caught.exception))


class CompositionTest(unittest.TestCase):
    def policy(self):return types.SimpleNamespace(assert_enabled=lambda:None,config=dict(readiness_gid=2002,max_services=4),accepted={'unpublished_root':dict(device=4,inode=99,inventory_confirmed=True)},io=IO(),role='root')
    def test_constructor_failure_closes_registry_and_journal(self):
        policy=self.policy();loaded={'preparation_broker':prep,'fpm_lifecycle':fpm}
        with mock.patch.object(prep,'Registry') as registry,mock.patch.object(prep,'NativeFilesystem',side_effect=RuntimeError('filesystem')):
            with self.assertRaises(RuntimeError):
                with c.root_factory(policy,loaded)('prepare'):pass
            registry.return_value.close.assert_called_once()
        with mock.patch.object(fpm,'Journal') as journal,mock.patch.object(fpm,'Publisher',side_effect=RuntimeError('publisher')):
            with self.assertRaises(RuntimeError):
                with c.root_factory(policy,loaded)('refresh'):pass
            journal.return_value.close.assert_called_once()
    def test_composed_root_runner_cannot_reenable_legacy_root_php_authority(self):
        policy=self.policy();loaded={'preparation_broker':prep,'fpm_lifecycle':fpm}
        with mock.patch.object(prep,'Registry'),mock.patch.object(prep,'NativeFilesystem'),mock.patch.object(prep,'Broker') as broker:
            with c.root_factory(policy,loaded)('prepare'):
                runner=broker.call_args.args[3].runner
                argv=['/usr/bin/php','-n','-d','extension=pdo','-d','extension=pdo_mysql','-d','extension=posix','-d','display_errors=0','-d','log_errors=0',str(Path(prep.__file__).with_name('current-authority.php').resolve())]
                self.assertFalse(runner.allowed(argv,prep.Request(1,2).encoded()))
                self.assertFalse(runner.allowed(['/bin/sh','-c','id'],b''))

    def test_preparation_inventory_mismatch_never_opens_registry(self):
        policy=self.policy();policy.accepted['unpublished_root']['inode']=100
        with mock.patch.object(prep,'Registry') as registry,self.assertRaises(c.Unavailable):
            with c.root_factory(policy,{'preparation_broker':prep,'fpm_lifecycle':fpm})('prepare'):pass
        registry.assert_not_called()
    def test_missing_preparation_stage_never_leaks_real_owned_descriptor(self):
        with tempfile.TemporaryDirectory() as directory:
            before=len(os.listdir('/proc/self/fd'))
            for _ in range(12):
                with self.assertRaises(FileNotFoundError):prep.NativeFilesystem(directory)
            self.assertEqual(before,len(os.listdir('/proc/self/fd')))
    def test_monitor_validates_capacity_duplicates_and_one_absolute_cycle_deadline(self):
        policy=self.policy();sql=mock.Mock();sql.call.side_effect=lambda op,request,seconds:([dict(job_id=1,attempt_id=2)] if op=='candidates' else {})
        self.assertEqual(1,c.monitor_cycle(policy,sql))
        for rows in [[dict(job_id=1,attempt_id=2)]*2,[dict(job_id=i+1,attempt_id=i+1) for i in range(5)],[dict(job_id=True,attempt_id=2)]]:
            sql.call.side_effect=lambda op,request,seconds:rows
            with self.assertRaises(c.Unavailable):c.monitor_cycle(policy,sql)
        published=[]
        def slow(op,request,seconds):
            if op=='candidates':return [dict(job_id=i+1,attempt_id=i+1) for i in range(4)]
            published.append((request['job_id'],seconds));time.sleep(0.4);return {}
        sql.call.side_effect=slow;started=time.monotonic()
        original_wait=c.wait
        with mock.patch.object(c,'wait',side_effect=lambda futures,timeout,return_when:original_wait(futures,timeout=timeout/100,return_when=return_when)),self.assertRaises(c.Unavailable):c.monitor_cycle(policy,sql,clock=lambda:time.monotonic()*100)
        self.assertLess(time.monotonic()-started,0.3);self.assertLessEqual(len(published),2);self.assertTrue(all(0<seconds<=4 for _,seconds in published));time.sleep(0.42)


@unittest.skipIf(os.geteuid()==0,'owned installation fixtures must run nonroot')
class InstallTest(unittest.TestCase):
    def setUp(self):
        self.temp=tempfile.TemporaryDirectory(prefix='sitecritter-native-install-owned-');self.root=Path(self.temp.name)
        for path in ('etc/sitecritter','etc/systemd/system','usr/lib/tmpfiles.d'):(self.root/path).mkdir(parents=True,exist_ok=True)
        self.files=templates.files();self.approval=dict(version=1,purpose='install-disabled-native-source',files={path:sha(value.encode()) for path,value in self.files.items()})
        self.installer=install.Installer(None,str(self.root),os.getuid())
    def tearDown(self):self.temp.cleanup()
    def test_root_review_entry_pins_own_bundle_before_template_load(self):
        io=IO()
        files=templates.candidate_files(templates.RESOLUTE)
        paths=templates.candidate_dependencies(templates.RESOLUTE)
        for path in paths:io.data[path]=('candidate-content-'+path).encode()
        pinned=dict(version=2,purpose='review-disabled-native-profile',runtime_profile=templates.RESOLUTE,
                    files={path:sha(value.encode()) for path,value in files.items()},
                    dependencies={path:sha(io.data[path]) for path in paths},bundle=io.accepted['files'])
        io.data[install.PROFILE_REVIEW]=raw(pinned)
        self.assertEqual(install.review_entry(io,c,lambda:templates),templates.RESOLUTE)
        self.assertEqual(io.calls[0],(install.PROFILE_REVIEW,0o600,None))
        self.assertNotIn(install.APPROVAL,{path for path,_,_ in io.calls})
        file=c.BUNDLE+'/native_templates.py'
        io.data[file]+=b'drift'
        with self.assertRaisesRegex(RuntimeError,'untrusted_bundle'):
            install.review_entry(io,c,lambda:self.fail('loaded unpinned templates'))
        self.assertFalse((self.root/install.JOURNAL.lstrip('/')).exists())

    def test_distinct_resolute_profile_review_validates_exact_hashes_read_only(self):
        profile=templates.RESOLUTE
        paths=templates.candidate_dependencies(profile)
        files=templates.candidate_files(profile)
        io=IO()
        for path in paths:io.data[path]=('candidate-content-'+path).encode()
        good=dict(version=2,purpose='review-disabled-native-profile',runtime_profile=profile,
                  files={path:sha(value.encode()) for path,value in files.items()},
                  dependencies={path:sha(io.data[path]) for path in paths})
        self.assertEqual(install.review_disabled_profile(io,templates,good),profile)
        self.assertEqual(io.calls,[(path,mode,None) for path,mode in paths.items()])
        self.assertFalse((self.root/install.JOURNAL.lstrip('/')).exists())
        self.assertFalse((self.root/'etc/sitecritter/native.json').exists())
        wrong_files=dict(good['files']);wrong_files['/etc/sitecritter/native.json']='a'*64
        wrong_deps=dict(good['dependencies']);wrong_deps['/usr/bin/php8.3']=wrong_deps.pop('/usr/bin/php8.5')
        extra_deps=dict(good['dependencies']);extra_deps['/usr/bin/python3']='a'*64
        bad_hash=dict(good['dependencies']);bad_hash['/usr/bin/php8.5']='G'*64
        for change in (dict(version=True),dict(version=1),dict(purpose='install-disabled-native-source'),
                       dict(runtime_profile='ubuntu-26.04-arm64'),dict(files=wrong_files),dict(dependencies=wrong_deps),
                       dict(dependencies=extra_deps),dict(dependencies=bad_hash)):
            io.calls.clear()
            with self.subTest(change=change),self.assertRaises(RuntimeError):
                install.review_disabled_profile(io,templates,dict(good,**change))
            self.assertEqual(io.calls,[])
        for path in ('/usr/bin/php8.5','/usr/lib/python3.14/ssl.py'):
            original=io.data[path]
            io.data[path]+=b'drift'
            with self.subTest(path=path),self.assertRaisesRegex(RuntimeError,'profile_dependency_drift'):
                install.review_disabled_profile(io,templates,good)
            io.data[path]=original
        with self.assertRaisesRegex(RuntimeError,'invalid_install_plan'):
            self.installer.apply(files,good)

    def test_resolute_candidate_is_fixed_disabled_and_cannot_use_legacy_approval(self):
        profile=templates.RESOLUTE
        files=templates.candidate_files(profile)
        self.assertEqual(set(files),set(self.files))
        self.assertEqual(len(files),7)
        config=json.loads(files['/etc/sitecritter/native.json'])
        self.assertEqual(config['version'],2)
        self.assertEqual(config['runtime_profile'],profile)
        self.assertIs(config['enabled'],False)
        launcher='/usr/bin/python3.14 -I -S -B /usr/lib/sitecritter/native/control_plane.py'
        for path,value in files.items():
            if path.startswith('/etc/systemd/'):
                self.assertEqual(value.count(launcher),1)
                self.assertIn('ConditionPathExists=/etc/sitecritter/native.accepted.json',value)
                self.assertNotIn('/usr/bin/python3.12',value)
        dependencies=templates.candidate_dependencies(profile)
        self.assertEqual(len(dependencies),13)
        self.assertEqual(dependencies['/usr/bin/php8.5'],0o755)
        self.assertEqual(dependencies['/usr/lib/php/20250925/posix.so'],0o644)
        self.assertFalse(set(dependencies)&{'/usr/bin/python3.12','/usr/bin/php8.3'})
        for name in (None,True,'ubuntu-26.04-arm64',profile+' '+profile,'/usr/bin/python3.14'):
            with self.subTest(name=name),self.assertRaisesRegex(ValueError,'unknown_native_profile'):
                templates.candidate_files(name)
        approval=dict(self.approval,files={path:sha(value.encode()) for path,value in files.items()})
        with self.assertRaisesRegex(RuntimeError,'invalid_install_plan'):
            self.installer.apply(files,approval)
        self.assertFalse((self.root/install.JOURNAL.lstrip('/')).exists())
        self.assertFalse((self.root/'etc/sitecritter/native.json').exists())

    def resolute_install_fixture(self):
        io=IO()
        profile=templates.RESOLUTE
        files=templates.candidate_files(profile)
        paths=templates.candidate_dependencies(profile)
        for path in paths:io.data[path]=('resolute-stock-'+path).encode()
        checks={path:sha(value.encode()) for path,value in files.items()}
        bundle=io.accepted['files']
        policy=raw(dict(version=2,purpose='review-disabled-native-profile',runtime_profile=profile,
                        files=checks,dependencies={path:sha(io.data[path]) for path in paths},bundle=bundle))
        io.data[install.PROFILE_REVIEW]=policy
        io.data[install.RESOLUTE_INSTALL_APPROVAL]=raw(dict(version=2,purpose='install-disabled-resolute-native-source',
            runtime_profile=profile,files=checks,review_sha256=sha(policy),bundle=bundle))
        return io,files

    def test_resolute_installs_only_exact_disabled_templates_and_never_replays(self):
        io,files=self.resolute_install_fixture()
        install.resolute_install_entry(io,c,lambda:templates,self.installer)
        actual={path:(self.root/path.lstrip('/')).read_text() for path in files}
        self.assertEqual(files,actual)
        self.assertFalse(json.loads(actual['/etc/sitecritter/native.json'])['enabled'])
        self.assertFalse((self.root/'etc/sitecritter/native.accepted.json').exists())
        journal=self.root/install.JOURNAL.lstrip('/')
        self.assertEqual(0o600,journal.stat().st_mode&0o777)
        self.assertIn('installed_disabled',journal.read_text())
        before=journal.read_bytes()
        with self.assertRaisesRegex(RuntimeError,'existing_installation_requires_reconciliation'):
            install.resolute_install_entry(io,c,lambda:templates,self.installer)
        self.assertEqual(before,journal.read_bytes())

    def test_resolute_separates_review_from_install_and_refuses_dependency_or_approval_drift(self):
        for defect in ('review_only','legacy_purpose','review_changed','dependency_changed','approval_changed','stock_template_changed'):
            with self.subTest(defect=defect):
                io,files=self.resolute_install_fixture()
                if defect=='review_only': del io.data[install.RESOLUTE_INSTALL_APPROVAL]
                if defect=='legacy_purpose':
                    value=json.loads(io.data[install.RESOLUTE_INSTALL_APPROVAL]);value['purpose']='install-disabled-native-source'
                    io.data[install.RESOLUTE_INSTALL_APPROVAL]=raw(value)
                if defect=='review_changed':io.data[install.PROFILE_REVIEW]+=b'\n'
                if defect=='dependency_changed':io.data['/usr/bin/php8.5']+=b'drift'
                if defect=='approval_changed':
                    read=io.file
                    def changing(path,*args,**kwargs):
                        result=read(path,*args,**kwargs)
                        if path==install.RESOLUTE_INSTALL_APPROVAL:io.data[path]+=b'\n'
                        return result
                    io.file=changing
                renderer=lambda:templates
                if defect=='stock_template_changed':
                    files['/etc/sitecritter/native.json']+='\n'
                    renderer=lambda:types.SimpleNamespace(RESOLUTE=templates.RESOLUTE,
                        candidate_files=lambda profile:files,candidate_dependencies=templates.candidate_dependencies)
                with self.assertRaises((KeyError,RuntimeError)):
                    install.resolute_install_entry(io,c,renderer,self.installer)
                self.assertFalse((self.root/install.JOURNAL.lstrip('/')).exists())
                self.assertFalse((self.root/'etc/sitecritter/native.json').exists())

    def test_disabled_templates_and_exclusive_owned_install_no_runtime_acceptance_or_enable(self):
        self.installer.apply(self.files,self.approval)
        self.assertFalse(json.loads((self.root/'etc/sitecritter/native.json').read_text())['enabled'])
        self.assertFalse((self.root/'etc/sitecritter/native.accepted.json').exists())
        self.assertIn('installed_disabled',(self.root/'etc/sitecritter/native.install.journal.json').read_text())
        for path,value in self.files.items():self.assertEqual(value,(self.root/path.lstrip('/')).read_text())
        self.assertEqual(set(install.INSTALL_FILES),set(self.files))
        for kind in ('control','admission'):
            self.assertIn('ExecStartPre='+templates.LAUNCH+' check-root',self.files['/etc/systemd/system/sitecritter-native-'+kind+'.socket'])
        self.assertIn('User=sitecritter-native-db',self.files['/etc/systemd/system/sitecritter-native-monitor.service'])
        self.assertIn('SupplementaryGroups=sitecritter-readiness\n',self.files['/etc/systemd/system/sitecritter-native-admission.service'])
        with self.assertRaises(RuntimeError):self.installer.apply(self.files,self.approval)
    def test_failed_copy_keeps_journal_disabled_and_cannot_replay(self):
        original=install.exclusive;calls=[]
        def failure(parent,name,value,mode=0o644):
            calls.append(name)
            if len(calls)==3:raise RuntimeError('interrupted')
            return original(parent,name,value,mode)
        with mock.patch.object(install,'exclusive',side_effect=failure),self.assertRaises(RuntimeError):self.installer.apply(self.files,self.approval)
        self.assertTrue((self.root/'etc/sitecritter/native.install.journal.json').exists());self.assertFalse((self.root/'etc/sitecritter/native.accepted.json').exists())
        with self.assertRaises(RuntimeError):self.installer.apply(self.files,self.approval)
    def test_unmanaged_symlink_bad_approval_unknown_paths_and_enabled_config_reject_without_writes(self):
        wrong=copy.deepcopy(self.approval);wrong['files'][next(iter(self.files))]='f'*64
        with self.assertRaises(RuntimeError):self.installer.apply(self.files,wrong)
        with self.assertRaises(RuntimeError):self.installer.apply({'/etc/shadow':'x'},self.approval)
        enabled=dict(self.files);enabled['/etc/sitecritter/native.json']='{"enabled":true}'
        with self.assertRaises(RuntimeError):self.installer.apply(enabled,self.approval)
        sentinel=self.root/'sentinel';sentinel.write_text('unchanged');(self.root/'etc/sitecritter/native.json').symlink_to(sentinel)
        with self.assertRaises(RuntimeError):self.installer.apply(self.files,self.approval)
        self.assertEqual('unchanged',sentinel.read_text());self.assertFalse((self.root/'etc/sitecritter/native.install.journal.json').exists())


if __name__=='__main__':unittest.main(verbosity=2)
