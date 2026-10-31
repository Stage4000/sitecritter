#!/usr/bin/env python3
"""Mocked package launchers; never run installer main or any host changes."""
from pathlib import Path
import subprocess, shlex, unittest
ROOT=Path(__file__).resolve().parents[2]
class Packages(unittest.TestCase):
 def test_packages_and_services_use_fpm_without_hardening_override(self):
  script='source '+shlex.quote(str(ROOT/'install/ubuntu-26.04/quickstart.sh'))+'''
apt-get() { printf 'APT:%s\\n' "$@"; }
a2enmod() { printf 'MOD:%s\\n' "$@"; }
systemctl() { printf 'SERVICE:%s\\n' "$@"; }
php-fpm8.5() { printf 'FPM:%s\\n' "$@"; }
mark_step_done() { :; }
install_packages
'''
  r=subprocess.run(['bash','-c',script],text=True,capture_output=True,timeout=20)
  self.assertEqual(r.returncode,0,r.stderr)
  for x in ['APT:php8.5-fpm','APT:php8.5-cli','APT:mariadb-server','MOD:proxy_fcgi','FPM:--test','SERVICE:php8.5-fpm']:
   self.assertIn(x,r.stdout)
  self.assertNotIn('libapache2-mod-php',r.stdout)
if __name__=='__main__': unittest.main(verbosity=2)
