"""Fresh isolated interpreters and real source bytes; no root host operations.

The source reader/acceptance and effective uid below are explicit fixtures. This
proves import composition, not protected root ownership or Apache acceptance.
"""
import ast
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest

SOURCE = Path(__file__).resolve().parents[2] / 'native'
FILES = next(ast.literal_eval(node.value) for node in ast.parse((SOURCE / 'control_plane.py').read_text()).body
             if isinstance(node, ast.Assign) and any(isinstance(target, ast.Name) and target.id == 'FILES' for target in node.targets))

PROGRAM = r'''
import hashlib, importlib.util, json, sys, types
from pathlib import Path
root=Path(sys.argv[1]);mode=sys.argv[2]
spec=importlib.util.spec_from_file_location('control_plane',root/'control_plane.py')
c=importlib.util.module_from_spec(spec);sys.modules['control_plane']=c;spec.loader.exec_module(c);c.BUNDLE=str(root)
bodies={name:(root/name).read_bytes() for name in c.FILES}
pins={name:hashlib.sha256(raw).hexdigest() for name,raw in bodies.items()}
class IO:
 def file(self,path,limit=262144):
  assert Path(path).parent==root
  raw=bodies[Path(path).name];assert len(raw)<=limit
  return raw
class Policy:
 role='root';config={};io=IO();accepted=dict(files=pins);calls=0
 def assert_enabled(self):
  self.calls+=1
  if mode=='disabled':raise c.Unavailable('fixture disabled')
  if mode=='post-drift' and self.calls==3:bodies['frontend_denied_observer.py']+=b'\n'
  assert sorted(path.name for path in root.iterdir())==sorted(c.FILES)
  for name,raw in bodies.items():
   if pins.get(name)!=hashlib.sha256(raw).hexdigest():raise c.Unavailable('fixture source drift')
policy=Policy();c.os.geteuid=lambda:0
def no_effect(*args,**kwargs):raise AssertionError('loader attempted a host effect')
c.subprocess.Popen=no_effect;c.socket.socket=no_effect
if mode.startswith('role-'):policy.role=mode[5:]
if mode=='uid':c.os.geteuid=lambda:1234
if mode=='mainalias':
 c.__name__='__main__';sys.modules['__main__']=c;del sys.modules['control_plane']
if mode.startswith('foreign-'):
 name=mode[8:];sys.modules[name]=types.SimpleNamespace(__file__=str(root/(name+'.py')))
if mode=='missing':del pins['frontend_denied_observer.py']
if mode=='drift':bodies['frontend_denied_observer.py']+=b'\nraise RuntimeError("unverified body executed")'
if mode in ('syntax','execution'):
 bodies['frontend_denied_observer.py']=b'invalid Python !' if mode=='syntax' else b'raise RuntimeError("fixture import failure")'
 pins['frontend_denied_observer.py']=hashlib.sha256(bodies['frontend_denied_observer.py']).hexdigest()
if mode=='pathname':
 # An independently captured approved reader snapshot differs from the paths.
 # Reopening a path instead of executing the hashed bytes must fail this test.
 for name in c._DENIED_MODULES:(root/(name+'.py')).write_text('raise RuntimeError("unverified pathname executed")')
try:
 observer=c.denied_frontend_observer(policy)
 assert mode not in ('disabled','missing','drift','syntax','execution','post-drift','uid') and not mode.startswith(('role-','foreign-'))
 observer.assert_available()
 snapshot=dict(c._MODULES);base=c.modules(policy)
 client=c.frontend_client_module(policy)
 again=c.denied_frontend_observer(policy)
 assert type(observer) is type(again)
 assert all(c._MODULES[name]==entry for name,entry in snapshot.items())
 assert observer.__class__.__module__=='frontend_denied_observer'
 assert sys.modules['frontend_denied_observer'].generation is sys.modules['frontend_generation']
 assert sys.modules['frontend_generation'].transport.control is c
 assert sys.modules['frontend_inputs'].f is base['fpm_lifecycle']
 assert base['fpm_lifecycle'].prep is base['preparation_broker']
 assert client.g is sys.modules['frontend_generation']
 assert not hasattr(observer,'publish') and not hasattr(observer,'reload')
 if mode=='replace':
  sys.modules['apache_denied_observation']=types.SimpleNamespace(__file__=str(root/'apache_denied_observation.py'))
  try:c.denied_frontend_observer(policy)
  except c.Unavailable as error:assert str(error)=='native_module_replaced'
  else:raise AssertionError('replacement accepted')
 if mode=='repin':
  bodies['frontend_generation.py']+=b'\n';pins['frontend_generation.py']=hashlib.sha256(bodies['frontend_generation.py']).hexdigest()
  try:c.denied_frontend_observer(policy)
  except c.Unavailable as error:assert str(error)=='native_loaded_source_changed'
  else:raise AssertionError('live source reload accepted')
 print(json.dumps(dict(loaded=True,same_identity=True,host_effects=False)))
except (c.Unavailable,SyntaxError,RuntimeError) as error:
 assert mode not in ('valid','mainalias','pathname','replace','repin'),repr(error)
 assert 'unverified body executed' not in str(error) and 'unverified pathname executed' not in str(error)
 if mode=='uid' or mode.startswith('role-'):assert policy.calls==0 and not c._MODULES
 if mode in ('execution','post-drift'):
  assert c._MODULE_UNCERTAIN and not c._MODULES
  assert all(name not in sys.modules for name in c._DENIED_MODULES)
  for retry in (lambda:c.modules(policy),lambda:object.__new__(c.Policy).assert_enabled()):
   try:retry()
   except c.Unavailable as subsequent:assert str(subsequent)=='native_modules_uncertain'
   else:raise AssertionError('partial module load was retried')
 else:assert not c._MODULE_UNCERTAIN and not c._MODULES
 print(json.dumps(dict(refused=True,host_effects=False)))
'''


SERVING_PROGRAM = PROGRAM.split('policy=Policy();')[0] + r'''
policy=Policy();c.os.geteuid=lambda:0
policy.config={'admission_policy':'activation-v2'}
def no_effect(*args,**kwargs):raise AssertionError('import attempted host effect')
c.subprocess.Popen=no_effect;c.socket.socket=no_effect
if mode=='serving-admission':policy.role='admission'
if mode=='serving-worker':policy.role='worker'
if mode=='serving-legacy':policy.role='admission';policy.config={}
if mode=='serving-uid':c.os.geteuid=lambda:1234
if mode=='serving-foreign':sys.modules['frontend_serving_v2']=types.SimpleNamespace(__file__=str(root/'frontend_serving_v2.py'))
if mode=='serving-drift':bodies['frontend_serving_store.py']+=b'\nraise RuntimeError("unverified")'
if mode=='serving-listener-foreign':sys.modules['frontend_listener_observation']=types.SimpleNamespace(__file__=str(root/'frontend_listener_observation.py'))
if mode=='serving-listener-drift':bodies['frontend_listener_observation.py']+=b'\nraise RuntimeError("unverified")'
if mode=='serving-tls-foreign':sys.modules['frontend_tls_observation']=types.SimpleNamespace(__file__=str(root/'frontend_tls_observation.py'))
if mode=='serving-tls-drift':bodies['frontend_tls_observation.py']+=b'\nraise RuntimeError("unverified")'
if mode=='serving-module-foreign':sys.modules['frontend_module_observation']=types.SimpleNamespace(__file__=str(root/'frontend_module_observation.py'))
if mode=='serving-module-drift':bodies['frontend_module_observation.py']+=b'\nraise RuntimeError("unverified")'
if mode=='serving-cohort-foreign':sys.modules['frontend_cohort_observation']=types.SimpleNamespace(__file__=str(root/'frontend_cohort_observation.py'))
if mode=='serving-cohort-drift':bodies['frontend_cohort_observation.py']+=b'\nraise RuntimeError("unverified")'
if mode=='serving-cutover-foreign':sys.modules['frontend_cutover_observation']=types.SimpleNamespace(__file__=str(root/'frontend_cutover_observation.py'))
if mode=='serving-cutover-drift':bodies['frontend_cutover_observation.py']+=b'\nraise RuntimeError("unverified")'
if mode=='serving-process-foreign':sys.modules['frontend_process_observation']=types.SimpleNamespace(__file__=str(root/'frontend_process_observation.py'))
if mode=='serving-process-drift':bodies['frontend_process_observation.py']+=b'\nraise RuntimeError("unverified")'
if mode=='serving-probe-foreign':sys.modules['apache_denied_observation']=types.SimpleNamespace(__file__=str(root/'apache_denied_observation.py'))
if mode=='serving-probe-drift':bodies['apache_denied_observation.py']+=b'\nraise RuntimeError("unverified")'
try:
 v,s=c.frontend_serving_modules(policy)
 assert mode in ('serving-root','serving-admission')
 assert s.v is v and v.a is c.modules(policy)['request_admission']
 assert v.listener_observation is sys.modules['frontend_listener_observation']
 assert v.listener_observation.admission is v.a
 assert v.tls_observation is sys.modules['frontend_tls_observation'] and v.tls_observation.admission is v.a
 assert v.module_observation is sys.modules['frontend_module_observation'] and v.module_observation.admission is v.a
 assert v.module_observation.listener is v.listener_observation
 assert v.cohort_observation is sys.modules['frontend_cohort_observation']
 assert v.cohort_observation.listener is v.listener_observation and v.cohort_observation.admission is v.a
 assert v.cohort_observation.apache is sys.modules['apache_denied_observation']
 assert v.cutover_observation is sys.modules['frontend_cutover_observation']
 assert v.cutover_observation.listener is v.listener_observation and v.cutover_observation.admission is v.a
 assert v.cutover_observation.apache is v.cohort_observation.apache
 try:v.cutover_observation.CutoverObservation(clock=types.SimpleNamespace(sample=no_effect)).observe(None,{})
 except v.a.Denied:pass
 else:raise AssertionError('default legacy cutover observation available')
 assert v.process_observation is sys.modules['frontend_process_observation'] and v.process_observation.admission is v.a
 assert v.process_observation.listener is v.listener_observation and v.process_observation.images is v.module_observation
 assert v.process_observation.apache is v.cohort_observation.apache
 try:
  with v.ProfileProcessObservation(clock=types.SimpleNamespace(sample=no_effect)).capture(b'{}',b'{}',None):pass
 except v.a.Denied:pass
 else:raise AssertionError('default process capture available')
 try:v.cohort_observation.CohortObservation(clock=types.SimpleNamespace(sample=no_effect)).observe({},1,'a'*64,{},0)
 except v.a.Denied:pass
 else:raise AssertionError('default cohort collector available')
 try:v.module_observation.ModuleObservation().observe({}, {}, {})
 except v.a.Denied:pass
 else:raise AssertionError('unapproved module observation accepted')
 try:v.ProfileModuleObservation(clock=types.SimpleNamespace(sample=no_effect)).observe(b'{}',b'{}')
 except v.a.Denied:pass
 else:raise AssertionError('default image-policy collector available')
 try:v.tls_observation.TLSObservation().observe([])
 except v.a.Denied:pass
 else:raise AssertionError('default TLS collector available')
 again=c.frontend_serving_modules(policy);assert again==(v,s)
 assert v.Admission().allow(b'{}') is False
 try:v.Producer().publish()
 except v.a.Denied:pass
 else:raise AssertionError('default producer available')
 print(json.dumps(dict(loaded=True,host_effects=False)))
except c.Unavailable:
 assert mode not in ('serving-root','serving-admission')
 assert not c._MODULES
 print(json.dumps(dict(refused=True,host_effects=False)))
'''


@unittest.skipUnless(os.name == 'posix', 'Native runtime requires POSIX identities and descriptors.')
class PinnedModules(unittest.TestCase):
    def run_case(self, mode):
        with tempfile.TemporaryDirectory(prefix='sitecritter-pinned-module-') as directory:
            root = Path(directory)
            for name in FILES:
                (root / name).write_bytes((SOURCE / name).read_bytes())
            result = subprocess.run([sys.executable, '-I', '-S', '-B', '-c', SERVING_PROGRAM if mode.startswith('serving-') else PROGRAM, str(root), mode],
                                    capture_output=True, text=True, timeout=15)
            self.assertEqual(0, result.returncode, result.stderr)
            value = json.loads(result.stdout)
            self.assertFalse(value['host_effects'])
            return value

    def test_complete_root_observer_closure_preserves_shared_class_identity(self):
        self.assertTrue(self.run_case('valid')['loaded'])

    def test_serving_closure_preserves_shared_types_and_defaults_refuse(self):
        for mode in ('serving-root', 'serving-admission'):
            with self.subTest(mode=mode): self.assertTrue(self.run_case(mode)['loaded'])

    def test_serving_closure_rejects_roles_legacy_policy_ambient_modules_and_drift(self):
        for mode in ('serving-worker', 'serving-legacy', 'serving-uid', 'serving-foreign', 'serving-drift',
                     'serving-listener-foreign', 'serving-listener-drift', 'serving-tls-foreign', 'serving-tls-drift',
                     'serving-module-foreign', 'serving-module-drift', 'serving-cohort-foreign', 'serving-cohort-drift',
                     'serving-cutover-foreign', 'serving-cutover-drift', 'serving-probe-foreign', 'serving-probe-drift', 'serving-process-foreign', 'serving-process-drift'):
            with self.subTest(mode=mode): self.assertTrue(self.run_case(mode)['refused'])

    def test_isolated_main_alias_uses_the_same_control_module(self):
        self.assertTrue(self.run_case('mainalias')['loaded'])

    def test_verified_bytes_are_executed_without_reopening_native_paths(self):
        self.assertTrue(self.run_case('pathname')['loaded'])

    def test_nonroot_roles_and_uid_refuse_before_source_loading(self):
        for mode in ('role-worker', 'role-db', 'role-admission', 'uid'):
            with self.subTest(mode=mode):
                self.assertTrue(self.run_case(mode)['refused'])

    def test_disabled_missing_or_drifted_pin_refuses_without_execution(self):
        for mode in ('disabled', 'missing', 'drift'):
            with self.subTest(mode=mode):
                self.assertTrue(self.run_case(mode)['refused'])

    def test_spoofed_native_module_origins_are_not_adopted(self):
        names = ('preparation_broker', 'request_admission', 'fpm_lifecycle', 'fpm_artifacts', 'tenant_sql_socket',
                 'frontend_inputs', 'frontend_transport', 'frontend_generation', 'apache_denied_observation', 'frontend_denied_observer')
        for name in names:
            with self.subTest(module=name):
                self.assertTrue(self.run_case('foreign-' + name)['refused'])

    def test_complete_syntax_preflight_precedes_any_module_execution(self):
        self.assertTrue(self.run_case('syntax')['refused'])

    def test_import_failure_or_post_execution_drift_holds_the_process(self):
        for mode in ('execution', 'post-drift'):
            with self.subTest(mode=mode):
                self.assertTrue(self.run_case(mode)['refused'])

    def test_loaded_module_substitution_and_live_repinning_refuse(self):
        for mode in ('replace', 'repin'):
            with self.subTest(mode=mode):
                self.assertTrue(self.run_case(mode)['loaded'])


if __name__ == '__main__':
    unittest.main(verbosity=2)
