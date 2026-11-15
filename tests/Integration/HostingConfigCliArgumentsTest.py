#!/usr/bin/env python3
"""Invalid/missing arguments must exit before application bootstrap or database access."""
import os, shutil, subprocess, unittest, json
from pathlib import Path
ROOT=Path(__file__).resolve().parents[2]
PHP=str(Path(shutil.which(os.environ.get('PHP_BINARY','php')) or '/missing-php').resolve())
class Arguments(unittest.TestCase):
 def test_missing_unset_and_invalid_arguments_fail_closed(self):
  for name in ['hosting-pool-config.php','hosting-site-config.php']:
   for flags,args in [([],[]),(['unset-argv'],[]),([],['bad','2']),([],['1','-1'])]:
    with self.subTest(name=name,flags=flags,args=args):
     command = ([PHP, '-r', 'unset($argv); require ' + json.dumps(str(ROOT/'bin'/name)) + ';'] if flags == ['unset-argv'] else [PHP,*flags,str(ROOT/'bin'/name),*args])
     r=subprocess.run(command,capture_output=True,text=True,timeout=10)
     self.assertEqual(r.returncode,64,r.stderr)
     self.assertEqual(r.stdout,'')
     self.assertNotIn('Warning',r.stderr)
     self.assertNotIn('Unable to render',r.stderr)
if __name__=='__main__': unittest.main(verbosity=2)
