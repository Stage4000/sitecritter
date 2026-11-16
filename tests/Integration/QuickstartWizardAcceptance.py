#!/usr/bin/env python3
"""Synthetic sourced wizard only: never execute installer main or touch host services."""
import json
import os
from pathlib import Path
import shlex
import shutil
import subprocess
import tempfile
import unittest

SOURCE = Path(__file__).resolve().parents[2]
PHP = str(Path(shutil.which(os.environ.get('PHP_BINARY', 'php')) or '/missing-php-binary').resolve())
ENTRY = os.environ.get('QUICKSTART_TEST_ENTRY', 'ubuntu-24.04')
if ENTRY not in {'ubuntu-24.04', 'ubuntu-26.04', 'legacy'}:
    raise ValueError('Unsupported synthetic test entrypoint')
SCRIPT = SOURCE / 'install' / ('ubuntu-24.04' if ENTRY == 'legacy' else ENTRY) / ('bootstrap.sh' if ENTRY == 'legacy' else 'quickstart.sh')
PASSWORD = 'Synthetic private phrase only!'

class WizardAcceptance(unittest.TestCase):
    def test_database_target_and_application_environment_are_explicit(self):
        # Intercept both privileged command launchers: nothing touches a real host/DB.
        script = f"""source {shlex.quote(str(SCRIPT))}
runuser() {{ printf 'RUNUSER:%s\\n' "$@"; }}
env() {{ printf 'ENV:%s\\n' "$@"; cat >/dev/null; }}
mark_step_done() {{ :; }}
INSTALLER_SYSTEM_USER=unifiedhosting
INSTALLER_DB_PASS=synthetichexonly
application_php /synthetic/bin/migrate.php
{'true' if ENTRY == 'legacy' else 'configure_database'}
"""
        run = subprocess.run(['bash', '-c', script], text=True, capture_output=True, timeout=30,
            env=dict(os.environ, DB_DSN='mysql:host=not-local', MYSQL_HOST='not-local', MYSQL_PWD='synthetic'))
        self.assertEqual(run.returncode, 0, run.stderr)
        for arg in (['RUNUSER:env', 'RUNUSER:-i', 'RUNUSER:HOME=/var/lib/unifiedhosting',
                    'RUNUSER:/usr/bin/' + ('php8.5' if ENTRY == 'ubuntu-26.04' else 'php'),
                    'ENV:-i', 'ENV:/usr/bin/' + ('mariadb' if ENTRY == 'ubuntu-26.04' else 'mysql'), 'ENV:--no-defaults',
                    'ENV:--protocol=SOCKET', 'ENV:--socket=/run/mysqld/mysqld.sock', 'ENV:--user=root'] if ENTRY != 'legacy' else ['RUNUSER:env', 'RUNUSER:-i', 'RUNUSER:/usr/bin/php']):
            self.assertIn(arg, run.stdout)
        self.assertNotIn('not-local', run.stdout)
        self.assertNotIn('synthetichexonly', run.stdout)

    def test_interrupted_identity_refuses_before_prompt_or_helper_and_preserves_evidence(self):
        for shape in ('partial-file', 'dangling-link', 'directory'):
            with self.subTest(shape=shape), tempfile.TemporaryDirectory(prefix='sitecritter-identity-retry-') as temp:
                identity = Path(temp) / 'initial-admin.json'
                if shape == 'partial-file':
                    identity.write_bytes(b'{"email":"synthetic@example.test","password_hash":')
                    identity.chmod(0o600)
                elif shape == 'dangling-link':
                    identity.symlink_to(Path(temp) / 'missing-evidence')
                else:
                    identity.mkdir(mode=0o700)
                before = identity.lstat()
                script = f"""source {shlex.quote(str(SCRIPT))}
read() {{ echo UNEXPECTED_PROMPT >&2; return 92; }}
php() {{ echo UNEXPECTED_HELPER >&2; return 93; }}
INSTALLER_RELEASE_PATH={shlex.quote(str(SOURCE))}
INSTALLER_STATE_DIR={shlex.quote(temp)}
{'collect_initial_identity' if ENTRY == 'legacy' else 'collect_identity'}
"""
                run = subprocess.run(['bash', '-c', script], input='', text=True,
                    capture_output=True, timeout=5)
                self.assertNotEqual(run.returncode, 0)
                self.assertIn('private identity already exists; inspect interrupted installation', run.stderr)
                self.assertNotIn('UNEXPECTED_', run.stdout + run.stderr)
                after = identity.lstat()
                self.assertEqual((before.st_ino, before.st_mode, before.st_mtime_ns),
                                 (after.st_ino, after.st_mode, after.st_mtime_ns))
                if shape == 'partial-file':
                    self.assertEqual(identity.read_bytes(), b'{"email":"synthetic@example.test","password_hash":')
                elif shape == 'dangling-link':
                    self.assertEqual(os.readlink(identity), str(Path(temp) / 'missing-evidence'))
                self.assertEqual(list(Path(temp).iterdir()), [identity])

    def test_retries_hash_storage_and_inherited_export_safety(self):
        for allexport in (False, True):
            with self.subTest(allexport=allexport), tempfile.TemporaryDirectory(prefix='sitecritter-wizard-') as temp:
                script = f"""source {shlex.quote(str(SCRIPT))}
php() {{
    if [[ "$(printenv password || true)" == '{PASSWORD}' || "$(printenv confirmation || true)" == '{PASSWORD}' ]]; then
        echo SECRET_EXPORT_DETECTED >&2; return 91
    fi
    {shlex.quote(PHP)} "$@"
}}
INSTALLER_RELEASE_PATH={shlex.quote(str(SOURCE))}
INSTALLER_STATE_DIR={shlex.quote(temp)}
{'collect_initial_identity' if ENTRY == 'legacy' else 'collect_identity'}
"""
                env = dict(os.environ, password='synthetic inherited', confirmation='synthetic inherited', hash='synthetic inherited')
                command = ['bash'] + (['-a'] if allexport else []) + ['-c', script]
                supplied = 'not-email\nadmin@example.test\nshort\nshort\n' + PASSWORD + '\nwrong confirmation\n' + PASSWORD + '\n' + PASSWORD + '\n'
                run = subprocess.run(command, input=supplied, text=True, capture_output=True, timeout=30, env=env)
                self.assertEqual(run.returncode, 0, run.stdout + run.stderr)
                self.assertNotIn(PASSWORD, run.stdout + run.stderr)
                self.assertNotIn('SECRET_EXPORT_DETECTED', run.stdout + run.stderr)
                identity = Path(temp) / 'initial-admin.json'
                saved = identity.read_bytes()
                data = json.loads(saved)
                self.assertEqual(set(data), {'email', 'password_hash'})
                self.assertEqual(data['email'], 'admin@example.test')
                self.assertTrue(data['password_hash'].startswith('$2y$12$'))
                self.assertEqual(identity.stat().st_mode & 0o777, 0o600)
                self.assertNotIn(PASSWORD.encode(), saved)
                again = subprocess.run(command, input='other@example.test\n'+PASSWORD+'\n'+PASSWORD+'\n', text=True, capture_output=True, timeout=30, env=env)
                self.assertNotEqual(again.returncode, 0)
                self.assertEqual(identity.read_bytes(), saved)

if __name__ == '__main__':
    unittest.main(verbosity=2)
