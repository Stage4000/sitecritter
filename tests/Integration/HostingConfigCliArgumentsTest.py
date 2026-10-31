#!/usr/bin/env python3
"""Invalid/missing arguments must exit before application bootstrap or database access."""
import os, shutil, subprocess, unittest
from pathlib import Path
ROOT=Path(__file__).resolve().parents[2]
PHP=str(Path(shutil.which(os.environ.get('PHP_BINARY','php')) or '/missing-php').resolve())
class Arguments(unittest.TestCase):
 def test_missing_disabled_and_invalid_arguments_fail_closed(self):
  for name in ['hosting-pool-config.php','hosting-site-config.php']:
   for flags,args in [([],[]),(['-d','register_argc_argv=0'],['1','2']),([],['bad','2']),([],['1','-1'])]:
    with self.subTest(name=name,flags=flags,args=args):
     r=subprocess.run([PHP,*flags,str(ROOT/'bin'/name),*args],capture_output=True,text=True,timeout=10)
     self.assertEqual(r.returncode,64,r.stderr)
     self.assertEqual(r.stdout,'')
     self.assertNotIn('Warning',r.stderr)
     self.assertNotIn('Unable to render',r.stderr)
if __name__=='__main__': unittest.main(verbosity=2)
