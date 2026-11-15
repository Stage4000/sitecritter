#!/usr/bin/env python3
"""Sourced shell components with temporary synthetic files and mocked DB launcher only."""
import os,re,shlex,subprocess,tempfile,unittest
from pathlib import Path
ROOT=Path(__file__).resolve().parents[2]; SCRIPT=ROOT/'install/ubuntu-24.04/bootstrap.sh'
class Retirement(unittest.TestCase):
 def run_shell(self,body):
  return subprocess.run(['bash','-c','source '+shlex.quote(str(SCRIPT))+'\n'+body],capture_output=True,text=True,timeout=15)
 def test_inherited_account_seeds_are_not_forwarded_to_children(self):
  names=['INSTALLER_ADMIN_PASSWORD','INSTALLER_CUSTOMER_PASSWORD','SEED_ADMIN_PASSWORD','SEED_CUSTOMER_PASSWORD']
  r=subprocess.run(['bash','-c','source '+shlex.quote(str(SCRIPT))+'\nprintenv '+' '.join(names)],capture_output=True,text=True,timeout=10,env=dict(os.environ,**{name:'SYNTHETIC_PRIVATE_SENTINEL' for name in names}))
  self.assertNotEqual(r.returncode,0);self.assertEqual(r.stdout,'')
  self.assertNotIn('SYNTHETIC_PRIVATE_SENTINEL',r.stderr)
 def test_remote_only_path_stops_before_artifact_or_state_mutations(self):
  with tempfile.TemporaryDirectory() as tmp:
   marker=Path(tmp)/'mutated'
   body='require_root() { :; }\ncheck_ubuntu_release() { :; }\ncheck_prerequisites() { :; }\n'
   body+='validate_local_artifact() { touch '+shlex.quote(str(marker))+'; }\nensure_state_dirs() { touch '+shlex.quote(str(marker))+'; }\n'
   body+='main --target '+('a'*40)
   r=self.run_shell(body)
   self.assertNotEqual(r.returncode,0);self.assertFalse(marker.exists())
   self.assertIn('reviewed local --archive',r.stderr+r.stdout)
 def test_legacy_plaintext_file_is_refused_before_source_and_preserved(self):
  with tempfile.TemporaryDirectory() as tmp:
   p=Path(tmp);conf=p/'installer.env';marker=p/'executed'
   data='INSTALLER_ADMIN_PASSWORD=SYNTHETIC_PRIVATE_SENTINEL\nprintf unsafe > '+shlex.quote(str(marker))+'\n';conf.write_text(data)
   r=self.run_shell('INSTALLER_CONFIG_FILE='+shlex.quote(str(conf))+'\nload_saved_config')
   self.assertNotEqual(r.returncode,0);self.assertFalse(marker.exists());self.assertEqual(conf.read_text(),data)
   self.assertNotIn('SYNTHETIC_PRIVATE_SENTINEL',r.stdout+r.stderr)
 def test_persisted_configuration_drops_both_account_passwords(self):
  body=SCRIPT.read_text().split('persist_config() {',1)[1].split('\n}\n',1)[0]
  names=set(re.findall(r'\$\{(INSTALLER_[A-Z_]+)\}',body))
  with tempfile.TemporaryDirectory() as tmp:
   conf=Path(tmp)/'installer.env'
   assignments='\n'.join(n+'=synthetic' for n in sorted(names))
   r=self.run_shell(assignments+'\nINSTALLER_CONFIG_FILE='+shlex.quote(str(conf))+'\nINSTALLER_ADMIN_PASSWORD=SYNTHETIC_ADMIN\nINSTALLER_CUSTOMER_PASSWORD=SYNTHETIC_CUSTOMER\npersist_config')
   self.assertEqual(r.returncode,0,r.stderr);data=conf.read_text()
   for x in ['INSTALLER_ADMIN_PASSWORD','INSTALLER_CUSTOMER_PASSWORD','SYNTHETIC_ADMIN','SYNTHETIC_CUSTOMER']:self.assertNotIn(x,data)
 def test_database_collision_refused_before_any_create_and_target_is_fixed(self):
  for occupied in ['0','1','query-error']:
   with self.subTest(occupied=occupied),tempfile.TemporaryDirectory() as tmp:
    p=Path(tmp);sql=p/'sql';args=p/'args'
    body=f'''step_done() {{ return 1; }}
mark_step_done() {{ :; }}
log() {{ :; }}
env() {{
 printf '%s\\n' "$@" >> {shlex.quote(str(args))}
 if [[ "$*" == *--batch* ]]; then
  [[ {shlex.quote(occupied)} != query-error ]] || return 9
  printf '%s' {shlex.quote(occupied)}
 else cat > {shlex.quote(str(sql))}; fi
}}
INSTALLER_DB_NAME=syntheticdb
INSTALLER_DB_USER=syntheticuser
INSTALLER_DB_HOST=127.0.0.1
INSTALLER_DB_PASS=synthetic_private_database_password
configure_database
'''
    r=self.run_shell(body)
    argv=args.read_text();self.assertIn('--no-defaults',argv);self.assertIn('--protocol=SOCKET',argv);self.assertIn('--socket=/run/mysqld/mysqld.sock',argv);self.assertNotIn('synthetic_private_database_password',argv)
    if occupied=='0':
     self.assertEqual(r.returncode,0,r.stderr);self.assertIn('CREATE DATABASE `syntheticdb`',sql.read_text());self.assertNotIn('IF NOT EXISTS',sql.read_text())
    else:self.assertNotEqual(r.returncode,0);self.assertFalse(sql.exists())
if __name__=='__main__':unittest.main(verbosity=2)
