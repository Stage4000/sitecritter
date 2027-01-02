#!/usr/bin/env python3
"""Unprivileged component acceptance; never a privileged/fresh-machine install.

Real: Bash functions, process/PTY/lock/status/symlink behavior, app bootstrap,
health CLI and disposable SQL connectivity and migration ledger reads. Mocked: package, service, identity and
release delivery actions. All writable paths belong to TemporaryDirectory.
"""
import argparse
import errno
import io
import json
import os
from pathlib import Path
import platform
import pty
import select
import shutil
import signal
import sqlite3
import stat
import subprocess
import tarfile
import tempfile
import time
import unittest
from uuid import uuid4

SOURCE = Path(__file__).resolve().parents[2]
BOOTSTRAP = SOURCE / 'install/ubuntu-24.04/bootstrap.sh'
TARGET = 'a' * 40
PHP = shutil.which('php')
FIXTURE_CANARY = 'fixture-canary-' + uuid4().hex
HEALTH_CHILD_ONLY = frozenset({'DB_PASS', 'BACKUP_OFFSITE_ENCRYPTION_KEY', 'BACKUP_OFFSITE_SFTP_PASSWORD'})
REQUIRE_SYSTEMD_HOST = False


def clean_env(**extra):
    return {'PATH': os.environ.get('PATH', '/usr/bin:/bin'), **extra}


class BootstrapComponents(unittest.TestCase):
    def setUp(self):
        self.temporary = tempfile.TemporaryDirectory(prefix='sitecritter-shell-component-')
        self.addCleanup(self.temporary.cleanup)
        self.root = Path(self.temporary.name)
        for name in ['state/work', 'app/shared/storage', 'app/shared/public/uploads', 'app/releases', 'release/bin']:
            (self.root / name).mkdir(parents=True, exist_ok=True)
        (self.root / 'app/shared/.env').write_text('FIXTURE_ONLY=1\n')
        self.preamble = r'''
source "$BOOTSTRAP_SOURCE"
INSTALLER_STATE_DIR="$CASE_ROOT/state"
INSTALLER_WORK_DIR="$INSTALLER_STATE_DIR/work"
INSTALLER_STATE_FILE="$INSTALLER_STATE_DIR/bootstrap.state"
INSTALLER_CONFIG_FILE="$INSTALLER_STATE_DIR/installer.env"
INSTALLER_STATUS_FILE="$INSTALLER_STATE_DIR/status.json"
INSTALLER_MIGRATION_MARKER="$INSTALLER_STATE_DIR/migration-pending"
INSTALLER_SYSTEMD_DIR="$CASE_ROOT/systemd"
INSTALLER_INSTALL_PATH="$CASE_ROOT/app"
INSTALLER_RELEASE_PATH="$CASE_ROOT/release"
INSTALLER_TARGET=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa
INSTALLER_SYSTEM_USER=synthetic_fixture_user
INSTALLER_GITHUB_REPO=synthetic/fixture
INSTALLER_APP_URL=http://fixture.invalid
INSTALLER_ADMIN_EMAIL=fixture@example.invalid
INSTALLER_ADMIN_PASSWORD=SYNTHETIC-MUST-NOT-APPEAR
INSTALLER_DB_PASS=SYNTHETIC-MUST-NOT-APPEAR
confirm_fixture_owner() {
    [[ "$#" == 2 && "$1" == "$INSTALLER_RELEASE_PATH/bin/install-initial-admin.php" &&
       "$2" == verify && "$(cat)" == "$INSTALLER_ADMIN_EMAIL" ]] || return 96
    printf 'owner-confirmed\n'
}
record() { printf '%s\n' "$*" >> "$CASE_ROOT/actions"; }
deny_host_action() { printf 'Denied unexpected host action: %s\n' "$1" >&2; return 97; }
apt-get() { deny_host_action apt-get; }
sudo() { deny_host_action sudo; }
systemctl() { deny_host_action systemctl; }
mysql() { deny_host_action mysql; }
curl() { deny_host_action curl; }
runuser() { deny_host_action runuser; }
chown() { deny_host_action chown; }
a2ensite() { deny_host_action a2ensite; }
a2dissite() { deny_host_action a2dissite; }
apache2ctl() { deny_host_action apache2ctl; }
'''

    def command(self, body, trace=False):
        return ['bash', *(['-x'] if trace else []), '-c', self.preamble + '\n' + body]

    def environment(self, **extra):
        return clean_env(BOOTSTRAP_SOURCE=str(BOOTSTRAP), CASE_ROOT=str(self.root), **extra)

    def run_case(self, body, success=True, trace=False, **extra):
        result = subprocess.run(self.command(body, trace), env=self.environment(**extra), capture_output=True, text=True, timeout=10)
        self.assertEqual(result.returncode == 0, success, result.stdout + result.stderr)
        return result

    def status(self):
        return json.loads((self.root / 'state/status.json').read_text())

    def wait_ready(self, process):
        deadline = time.monotonic() + 5
        while not (self.root / 'ready').exists() and time.monotonic() < deadline:
            if process.poll() is not None:
                self.fail('Fixture exited before ready: ' + str(process.communicate()))
            time.sleep(.01)
        self.assertTrue((self.root / 'ready').exists(), 'Fixture readiness timed out.')

    def start_case(self, body):
        process = subprocess.Popen(self.command(body), env=self.environment(), stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True)
        self.addCleanup(lambda: process.kill() if process.poll() is None else None)
        return process

    def arm(self, body):
        return 'INSTALLER_STATUS_STARTED=1\ntrap on_error ERR INT TERM\n' + body

    def archive(self, files):
        path = self.root / 'fixture.tar.gz'
        with tarfile.open(path, 'w:gz') as archive:
            for name, content in files.items():
                entry = tarfile.TarInfo('fixture/' + name)
                data = content.encode()
                entry.size = len(data)
                entry.mode = 0o777
                archive.addfile(entry, io.BytesIO(data))
        return str(path)

    def download(self):
        return r'''
curl() {
    record fixture-delivery
    while (($#)); do
        if [[ "$1" == -o ]]; then cp "$FIXTURE_ARCHIVE" "$2"; return; fi
        shift
    done
    return 96
}
chown() { record ownership-mocked; }
stage download
download_release
'''

    def test_sender_prompts_only_for_explicit_mail_and_never_assumes_inbound_ip(self):
        setup = r'''
INSTALLER_MAIL_FROM_ADDRESS='notice@panel.example.test'
INSTALLER_MAIL_IP='192.0.2.11'
INSTALLER_NOTIFICATION_EMAIL_TRANSPORT='mail'
'''
        self.run_case(setup + r'''
collect_outbound_sender <<< $'panel.example.test\n192.0.2.27'
[[ "$INSTALLER_MAIL_OUTBOUND_DOMAIN" == panel.example.test ]]
[[ "$INSTALLER_MAIL_OUTBOUND_IPV4" == 192.0.2.27 ]]
INSTALLER_NOTIFICATION_EMAIL_TRANSPORT=log
collect_outbound_sender </dev/null
[[ -z "$INSTALLER_MAIL_OUTBOUND_DOMAIN" && -z "$INSTALLER_MAIL_OUTBOUND_IPV4" ]]
''')
        for domain, ip in [('other.test', '192.0.2.27'), ('panel.example.test', ''),
                           ('panel.example.test', '192.0.2.300'), ('panel.example.test', '::1')]:
            with self.subTest(domain=domain, ip=ip):
                self.run_case(setup + 'collect_outbound_sender </dev/null', success=False,
                              INSTALLER_MAIL_OUTBOUND_DOMAIN=domain, INSTALLER_MAIL_OUTBOUND_IPV4=ip)

    def test_source_does_not_execute_installer(self):
        self.run_case('declare -F main acquire_installer_lock write_status >/dev/null')
        self.assertFalse((self.root / 'state/status.json').exists())
        self.assertFalse((self.root / 'actions').exists())

    def test_direct_file_and_stdin_still_refuse_nonroot(self):
        self.assertNotEqual(os.geteuid(), 0)
        commands = [(['bash', str(BOOTSTRAP), '--target', TARGET], None),
                    (['bash', '-s', '--', '--target', TARGET], BOOTSTRAP.read_text())]
        for command, body in commands:
            with self.subTest(command=command[:2]):
                result = subprocess.run(command, input=body, env=clean_env(), capture_output=True, text=True, timeout=5)
                self.assertNotEqual(result.returncode, 0)
                self.assertIn('run this installer as root', result.stderr)

    def test_real_prerequisite_guard_refuses_non_tty_or_non_systemd(self):
        result = self.run_case('check_prerequisites', success=False)
        self.assertTrue('interactive terminal required' in result.stderr or 'systemd-booted Ubuntu' in result.stderr)

    def test_real_pty_secret_prompt_does_not_echo(self):
        master, slave = pty.openpty()
        body = ('check_prerequisites\n' if REQUIRE_SYSTEMD_HOST else '') + 'INSTALLER_FIXTURE_SECRET=\nprompt_secret INSTALLER_FIXTURE_SECRET "Synthetic secret"\n[[ ${#INSTALLER_FIXTURE_SECRET} -eq 8 ]]\nprintf "PROMPT-PASSED\\n"'
        process = subprocess.Popen(self.command(body), env=self.environment(), stdin=slave, stdout=slave, stderr=slave)
        os.close(slave)
        output = b''
        sent = False
        deadline = time.monotonic() + 5
        try:
            while time.monotonic() < deadline:
                ready, _, _ = select.select([master], [], [], .1)
                if ready:
                    try:
                        data = os.read(master, 4096)
                    except OSError as error:
                        if error.errno == errno.EIO: break
                        raise
                    if not data: break
                    output += data
                    if b'Synthetic secret' in output and not sent:
                        os.write(master, b'canary42\n')
                        sent = True
                if process.poll() is not None and not ready: break
            self.assertEqual(process.wait(timeout=2), 0)
            self.assertIn(b'PROMPT-PASSED', output)
            self.assertNotIn(b'canary42', output)
        finally:
            os.close(master)
            if process.poll() is None: process.kill()

    def test_existing_state_and_dangling_links_refuse_even_repair_ack(self):
        for entry, shape in [('current', 'file'), ('current', 'link'), ('shared', 'file'), ('shared', 'link'), ('marker', 'file'), ('marker', 'link')]:
            with self.subTest(entry=entry, shape=shape):
                # A distinct fixture avoids replacing any prior state while testing refusals.
                case = self.root / (entry + '-' + shape)
                (case / 'app').mkdir(parents=True)
                marker = case / 'marker'
                target = marker if entry == 'marker' else case / 'app' / entry
                if shape == 'file': target.write_text('PRESERVE-EXISTING')
                else: target.symlink_to(case / 'missing-target')
                result = self.run_case('INSTALLER_INSTALL_PATH="$REFUSAL_ROOT/app"\nINSTALLER_MIGRATION_MARKER="$REFUSAL_ROOT/marker"\nINSTALLER_ACK_REPAIR=1\nassert_fresh_installation', success=False, REFUSAL_ROOT=str(case))
                self.assertIn('disabled pending' if entry != 'shared' else 'existing shared state', result.stderr)
                self.assertTrue(target.is_symlink() if shape == 'link' else target.read_text() == 'PRESERVE-EXISTING')
                if shape == 'link': self.assertEqual(os.readlink(target), str(case / 'missing-target'))
                self.assertFalse((case / 'app/current').exists() if entry != 'current' else False)

    def test_real_lock_excludes_second_process_and_releases_on_termination(self):
        holder = self.start_case('acquire_installer_lock\nprintf ready > "$CASE_ROOT/ready"\nread -r fixture_release')
        self.wait_ready(holder)
        refused = self.run_case('acquire_installer_lock', success=False)
        self.assertIn('another installer/update is running', refused.stderr)
        holder.terminate()
        holder.communicate(timeout=5)
        self.run_case('acquire_installer_lock')
        self.assertEqual(stat.S_IMODE((self.root / 'state/installer.lock').stat().st_mode), 0o600)

    def test_status_is_atomic_private_and_excludes_configuration_under_trace(self):
        result = self.run_case('stage health_check\nwrite_status running', trace=True)
        self.assertNotIn(FIXTURE_CANARY, result.stdout + result.stderr)
        self.assertEqual(stat.S_IMODE((self.root / 'state/status.json').stat().st_mode), 0o600)
        writers = [self.start_case('for fixture_iteration in {1..30}; do write_status running; done') for _ in range(2)]
        samples = 0
        while any(process.poll() is None for process in writers):
            value = self.status()
            self.assertEqual(value['update_automation'], 'blocked_pending_recovery')
            self.assertNotIn(FIXTURE_CANARY, json.dumps(value))
            samples += 1
            time.sleep(.001)
        for process in writers:
            _, errors = process.communicate(timeout=5)
            self.assertEqual(process.returncode, 0, errors)
        self.assertGreater(samples, 0)

    def test_database_creation_failure_keeps_receipt_before_any_migration(self):
        self.run_case(self.arm(r'''
configure_database() {
    [[ "$(cat "$INSTALLER_MIGRATION_MARKER")" == "$INSTALLER_TARGET" ]] || return 96
    record fixture-first-database-write
    return 42
}
prepare_application_database
stage migrations
'''), success=False)
        self.assertEqual((self.root / 'actions').read_text(), 'fixture-first-database-write\n')
        self.assertEqual((self.root / 'state/migration-pending').read_text().strip(), TARGET)
        status = self.status()
        self.assertEqual(status['target_version'], TARGET)
        self.assertEqual(status['state'], 'failed')
        self.assertEqual(status['stage'], 'database')
        self.assertEqual(status['rollback'], 'manual_recovery_required')
        self.assertFalse((self.root / 'state/runtime-accepted').exists())
        result = self.run_case(r'''
INSTALLER_INSTALL_PATH="$CASE_ROOT/empty-app"
INSTALLER_ACK_REPAIR=1
check_recovery_state
assert_fresh_installation
''', success=False)
        self.assertIn('interrupted migration recovery is disabled', result.stderr)
        result = self.run_case(r'''
INSTALLER_TARGET=bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb
INSTALLER_ACK_REPAIR=1
check_recovery_state
''', success=False)
        self.assertIn('recovery must use the same interrupted target', result.stderr)

    def test_killed_database_setup_keeps_receipt_and_running_recovery_status(self):
        process = self.start_case(self.arm(r'''
configure_database() { printf ready > "$CASE_ROOT/ready"; read -r fixture_release; }
prepare_application_database
stage migrations
'''))
        self.wait_ready(process)
        process.kill()
        process.communicate(timeout=5)
        self.assertEqual((self.root / 'state/migration-pending').read_text().strip(), TARGET)
        status = self.status()
        self.assertEqual(status['stage'], 'database')
        self.assertEqual(status['state'], 'running')
        self.assertEqual(status['rollback'], 'manual_recovery_required')
        self.assertFalse((self.root / 'state/runtime-accepted').exists())

    def test_migration_command_failure_keeps_marker_and_blocks_acknowledged_resume(self):
        self.run_case(self.arm(r'''
configure_database() { :; }
runuser() { [[ "$5" == "$INSTALLER_RELEASE_PATH/bin/migrate.php" ]] || return 96; return 42; }
prepare_application_database
stage migrations
run_application_bootstrap
'''), success=False)
        self.assertEqual((self.root / 'state/migration-pending').read_text().strip(), TARGET)
        self.assertEqual(self.status()['state'], 'failed')
        self.assertEqual(self.status()['rollback'], 'manual_recovery_required')
        self.assertFalse((self.root / 'state/bootstrap.state').exists())
        self.run_case('INSTALLER_ACK_REPAIR=1\nassert_fresh_installation', success=False)

    def test_sigterm_during_fixture_migration_records_failure_and_keeps_marker(self):
        process = self.start_case(self.arm(r'''
configure_database() { :; }
runuser() { printf ready > "$CASE_ROOT/ready"; read -r fixture_release; }
prepare_application_database
stage migrations
run_application_bootstrap
'''))
        self.wait_ready(process)
        process.send_signal(signal.SIGTERM)
        process.communicate(timeout=5)
        self.assertNotEqual(process.returncode, 0)
        self.assertEqual(self.status()['state'], 'failed')
        self.assertEqual(self.status()['stage'], 'migrations')
        self.assertEqual(self.status()['rollback'], 'manual_recovery_required')
        self.assertTrue((self.root / 'state/migration-pending').exists())

    def install_startup_gate(self):
        (self.root / 'systemd').mkdir()
        self.run_case('systemctl() { record "$*"; }\ninstall_runtime_startup_gate')
        self.assertEqual((self.root / 'actions').read_text(), 'daemon-reload\n')
        for unit in ('apache2.service', 'unified-hosting-worker.service',
                     'unified-hosting-scheduler.service', 'unified-hosting-scheduler.timer'):
            drop_in = self.root / 'systemd' / f'{unit}.d' / '50-sitecritter-installer-startup-gate.conf'
            self.assertEqual(stat.S_IMODE(drop_in.parent.stat().st_mode), 0o755)
            self.assertEqual(drop_in.read_text().splitlines(), [
                '[Unit]', 'BindsTo=sitecritter-installer-startup-gate.service',
                'After=sitecritter-installer-startup-gate.service',
            ])
        gate = self.root / 'systemd/sitecritter-installer-startup-gate.service'
        self.assertIn('Type=notify\nNotifyAccess=all\nRemainAfterExit=yes', gate.read_text())

    def start_startup_gate(self):
        return self.start_case(r'''
systemd-notify() { [[ "$*" == --ready ]]; printf yes > "$CASE_ROOT/gate-ready"; }
export -f systemd-notify
exec bash "$INSTALLER_STATE_DIR/runtime-startup-gate" "$INSTALLER_STATE_DIR"
''')

    def test_runtime_startup_rejects_unaccepted_or_interrupted_installation(self):
        self.install_startup_gate()
        for phase in ('not-started', 'invalid-receipt', 'interrupted-migration', 'lost-acceptance-lock'):
            with self.subTest(phase=phase):
                (self.root / 'state/runtime-accepted').unlink(missing_ok=True)
                if phase == 'invalid-receipt':
                    (self.root / 'state/runtime-accepted').write_text('incomplete\n')
                elif phase in ('interrupted-migration', 'lost-acceptance-lock'):
                    (self.root / 'state/migration-pending').write_text(TARGET + '\n')
                if phase == 'lost-acceptance-lock':
                    (self.root / 'state/runtime-acceptance.lock').unlink()
                gate = self.start_startup_gate()
                _, error = gate.communicate(timeout=5)
                self.assertEqual(gate.returncode, 1, error)
                self.assertIn('startup requires completed or live installer acceptance', error)
                self.assertFalse((self.root / 'gate-ready').exists())

    def test_live_startup_gate_expires_on_installer_death_or_commits_on_acceptance(self):
        self.install_startup_gate()
        mocks = self.arm(r'''
activate_release() { record activated; }
enable_runtime_services() { record services; }
configure_database() { :; }
application_php() { confirm_fixture_owner "$@"; }
panel_probe() {
    bash -c '[[ ! -e /proc/self/fd/8 ]]' # A child must not keep the live lock after exit.
    printf yes > "$CASE_ROOT/ready"
    read -r result
    [[ "$result" == accepted ]] || fail 'fixture login rejected'
}
prepare_application_database
run_runtime_acceptance panel_probe
''')
        for outcome in ('interrupted', 'failed', 'accepted'):
            with self.subTest(outcome=outcome):
                for flag in ('ready', 'gate-ready'):
                    (self.root / flag).unlink(missing_ok=True)
                installer = self.start_case(mocks)
                self.wait_ready(installer)
                self.assertFalse((self.root / 'state/runtime-accepted').exists())
                gate = self.start_startup_gate()
                deadline = time.monotonic() + 5
                while not (self.root / 'gate-ready').exists() and gate.poll() is None and time.monotonic() < deadline:
                    time.sleep(.01)
                self.assertTrue((self.root / 'gate-ready').exists(), 'Live installer did not unlock the gate.')
                self.assertIsNone(gate.poll(), 'The gate must watch the lock during acceptance.')
                if outcome == 'interrupted':
                    installer.kill()
                    installer.communicate(timeout=5)
                else:
                    _, error = installer.communicate(outcome + '\n', timeout=5)
                    self.assertEqual(installer.returncode == 0, outcome == 'accepted', error)
                _, error = gate.communicate(timeout=5)
                self.assertEqual(gate.returncode == 0, outcome == 'accepted', error)
                if outcome != 'accepted':
                    self.assertTrue((self.root / 'state/migration-pending').exists())
                    self.assertFalse((self.root / 'state/runtime-accepted').exists())
                else:
                    self.assertEqual((self.root / 'state/runtime-accepted').read_text().strip(), TARGET)
                    self.assertFalse((self.root / 'state/migration-pending').exists())
        (self.root / 'gate-ready').unlink()
        gate = self.start_startup_gate()
        _, error = gate.communicate(timeout=5)
        self.assertEqual(gate.returncode, 0, error)
        self.assertTrue((self.root / 'gate-ready').exists(), 'Accepted runtime can start on a later boot.')

    def test_failed_health_does_not_reach_activation(self):
        self.run_case(self.arm(r'''
INSTALLER_ROLLBACK=manual_recovery_required
printf '%s' "$INSTALLER_TARGET" > "$INSTALLER_MIGRATION_MARKER"
runuser() { [[ "$5" == "$INSTALLER_RELEASE_PATH/bin/install-healthcheck.php" ]] || return 96; return 1; }
stage health_check
run_health_check
stage activation
activate_release
'''), success=False)
        self.assertEqual(self.status()['stage'], 'health_check')
        self.assertEqual(self.status()['state'], 'failed')
        self.assertFalse((self.root / 'app/current').is_symlink())
        self.assertTrue((self.root / 'state/migration-pending').exists())

    def test_apache_failure_never_starts_service_or_claims_rollback(self):
        self.run_case(self.arm(r'''
INSTALLER_ROLLBACK=manual_recovery_required
printf '%s' "$INSTALLER_TARGET" > "$INSTALLER_MIGRATION_MARKER"
a2ensite() { record fixture-site; }
a2dissite() { record fixture-default-site; }
apache2ctl() { record fixture-config-rejected; return 1; }
systemctl() { record UNEXPECTED-SERVICE-START; }
stage activation
activate_release
complete_installation
'''), success=False)
        self.assertTrue((self.root / 'app/current').is_symlink(), 'Current code already switches the candidate before Apache validation; no rollback is claimed.')
        self.assertEqual(self.status()['state'], 'failed')
        self.assertEqual(self.status()['rollback'], 'manual_recovery_required')
        self.assertNotIn('UNEXPECTED-SERVICE-START', (self.root / 'actions').read_text())
        self.assertTrue((self.root / 'state/migration-pending').exists())

    def test_synthetic_archive_layout_and_existing_candidate_refusal(self):
        archive = self.archive({'bin/install-render.php': 'synthetic renderer', 'bin/migrate.php': 'synthetic migration', 'storage/fixture': 'discard', 'public/uploads/fixture': 'discard'})
        self.run_case(self.download(), FIXTURE_ARCHIVE=archive)
        release = self.root / 'app/releases' / TARGET
        self.assertEqual((release / 'bin/migrate.php').read_text(), 'synthetic migration')
        self.assertTrue((release / 'storage').is_symlink())
        self.assertTrue((release / '.env').is_symlink())
        self.assertEqual(stat.S_IMODE((release / 'bin/migrate.php').stat().st_mode), 0o644)
        again = self.run_case(self.download(), success=False, FIXTURE_ARCHIVE=archive)
        self.assertIn('target release directory already exists', again.stderr)
        self.assertEqual((self.root / 'actions').read_text().count('fixture-delivery'), 1)

    def test_download_failure_retains_candidate_without_activation(self):
        self.run_case(self.arm('curl() { record fixture-download-failed; return 22; }\nstage download\ndownload_release'), success=False)
        self.assertTrue((self.root / 'app/releases' / TARGET).is_dir())
        self.assertFalse((self.root / 'app/current').is_symlink())
        self.assertEqual(self.status()['stage'], 'download')
        self.assertEqual(self.status()['state'], 'failed')

    def test_corrupt_or_incomplete_archive_fails_without_activation(self):
        for kind in ['corrupt', 'incomplete']:
            with self.subTest(kind=kind):
                release = self.root / 'app/releases' / TARGET
                if release.exists(): shutil.rmtree(release)
                if kind == 'corrupt':
                    archive = self.root / 'corrupt.tar.gz'
                    archive.write_text('not an archive')
                else: archive = Path(self.archive({'bin/migrate.php': 'incomplete'}))
                self.run_case(self.arm(self.download()), success=False, FIXTURE_ARCHIVE=str(archive))
                self.assertFalse((self.root / 'app/current').is_symlink())
                self.assertEqual(self.status()['state'], 'failed')

    def test_acceptance_stays_pending_if_owner_readback_or_seed_retirement_fails(self):
        identity = self.root / 'state/initial-admin.json'
        for failure in ('changed', 'unavailable', 'empty', 'retained-file', 'dangling-link'):
            with self.subTest(failure=failure):
                if failure == 'retained-file':
                    identity.write_text(FIXTURE_CANARY)
                elif failure == 'dangling-link':
                    identity.symlink_to(self.root / 'missing')
                result = self.run_case(self.arm(r'''
INSTALLER_ROLLBACK=manual_recovery_required
printf '%s\n' "$INSTALLER_TARGET" > "$INSTALLER_MIGRATION_MARKER"
stage acceptance
application_php() {
    record readback
    case "$FAILURE" in
        changed) printf 'unexpected-response' ;;
        unavailable) printf 'owner-confirmed'; return 1 ;;
        empty) : ;;
        *) printf 'owner-confirmed' ;;
    esac
}
complete_installation
'''), success=False, FAILURE=failure)
                self.assertEqual(self.status()['state'], 'failed')
                self.assertEqual(self.status()['rollback'], 'manual_recovery_required')
                self.assertFalse((self.root / 'state/runtime-accepted').exists())
                self.assertEqual((self.root / 'state/migration-pending').read_text().strip(), TARGET)
                self.assertNotIn('unexpected-response', result.stdout + result.stderr)
                self.assertNotIn('fixture@example.invalid', result.stdout + result.stderr)
                self.assertNotIn(FIXTURE_CANARY, result.stdout + result.stderr)
                if failure in ('retained-file', 'dangling-link'):
                    self.assertFalse((self.root / 'actions').exists())
                    self.assertTrue(identity.is_symlink() if failure == 'dangling-link' else identity.is_file())
                    identity.unlink()
                else:
                    self.assertEqual((self.root / 'actions').read_text(), 'readback\n')
                    (self.root / 'actions').unlink()

    def test_fixture_activation_completion_still_reports_runtime_and_updates_unaccepted(self):
        result = self.run_case(self.arm(r'''
INSTALLER_ROLLBACK=manual_recovery_required
printf '%s' "$INSTALLER_TARGET" > "$INSTALLER_MIGRATION_MARKER"
a2ensite() { record fixture-site; }
a2dissite() { record fixture-default-site; }
application_php() { confirm_fixture_owner "$@"; }
apache2ctl() { record fixture-config-accepted; }
systemctl() { record fixture-service-action; }
stage activation
activate_release
complete_installation
'''))
        self.assertEqual(self.status()['state'], 'completed')
        self.assertEqual(self.status()['rollback'], 'not_available')
        self.assertEqual(self.status()['update_automation'], 'blocked_pending_recovery')
        self.assertFalse((self.root / 'state/migration-pending').exists())
        self.assertEqual((self.root / 'state/runtime-accepted').read_text().strip(), TARGET)
        self.assertIn('runtime is unavailable by default', result.stdout)
        self.assertNotIn(FIXTURE_CANARY, result.stdout + result.stderr)


class HealthComponents(unittest.TestCase):
    def setUp(self):
        self.temporary = tempfile.TemporaryDirectory(prefix='sitecritter-health-component-')
        self.addCleanup(self.temporary.cleanup)
        self.root = Path(self.temporary.name)
        for folder in ['src', 'bootstrap', 'config', 'migrations']:
            shutil.copytree(SOURCE / folder, self.root / folder)
        (self.root / 'bin').mkdir()
        (self.root / 'sessions').mkdir()
        for script in ['install-healthcheck.php', 'install-initial-admin.php', 'migrate.php']:
            shutil.copyfile(SOURCE / 'bin' / script, self.root / 'bin' / script)
        (self.root / 'public').mkdir()
        (self.root / 'shared/uploads').mkdir(parents=True)
        (self.root / 'shared/storage').mkdir()
        for folder in ['sites', 'mail', 'backups', 'imports']:
            (self.root / 'shared/storage' / folder).mkdir()
        (self.root / 'storage').symlink_to(self.root / 'shared/storage', target_is_directory=True)
        (self.root / 'public/uploads').symlink_to(self.root / 'shared/uploads', target_is_directory=True)
        (self.root / '.env').symlink_to(self.root / 'shared/.env')
        self.config = {'DB_DSN': 'sqlite:' + str(self.root / 'health.sqlite'), 'DB_USER': 'fixture', 'DB_PASS': FIXTURE_CANARY}
        self.write_config()
        self.expected = sorted(path.name for path in (self.root / 'migrations').glob('*.sql'))
        with sqlite3.connect(self.root / 'health.sqlite') as db:
            db.execute('CREATE TABLE migrations (migration TEXT NOT NULL UNIQUE)')
            db.executemany('INSERT INTO migrations VALUES (?)', [(name,) for name in self.expected])

    def write_config(self, **values):
        self.config.update(values)
        path = self.root / 'shared/.env'
        # Exercise the real .env file without persisting disposable credentials.
        with tempfile.NamedTemporaryFile(mode='w', encoding='utf-8', dir=path.parent, delete=False) as output:
            temporary = Path(output.name)
            try:
                for key, value in self.config.items():
                    if key not in HEALTH_CHILD_ONLY:
                        output.write(key + '="' + value + '"\n')
                output.close()
                temporary.replace(path)
            finally:
                temporary.unlink(missing_ok=True)

    def health_child_env(self):
        values = {key: self.config[key] for key in HEALTH_CHILD_ONLY if key in self.config}
        return clean_env(INSTALLER_FIXTURE_DIAGNOSTIC=FIXTURE_CANARY, **values)

    def health(self, *args):
        result = subprocess.run([PHP, '-d', 'display_errors=1', '-d', 'log_errors=0', '-d', 'session.save_path=' + str(self.root / 'sessions'), str(self.root / 'bin/install-healthcheck.php'), *args],
                                env=self.health_child_env(), capture_output=True, text=True, timeout=10)
        self.assertNotIn(FIXTURE_CANARY, result.stdout + result.stderr)
        if self.config.get('DB_PASS'): self.assertNotIn(self.config['DB_PASS'], result.stdout + result.stderr)
        self.assertEqual(result.stderr, '')
        return result.returncode, json.loads(result.stdout)

    def test_real_bootstrap_sqlite_and_shared_symlinks_are_healthy_without_sessions(self):
        code, checks = self.health()
        self.assertEqual(code, 0)
        self.assertTrue(all(value == 'ok' for value in checks.values()))
        self.assertEqual(checks['database'], 'ok')
        saved_config = self.root / 'shared/.env'
        self.assertEqual(stat.S_IMODE(saved_config.stat().st_mode), 0o600)
        self.assertNotIn('DB_PASS=', saved_config.read_text())
        self.assertNotIn(FIXTURE_CANARY, saved_config.read_text())
        self.assertEqual(list((self.root / 'sessions').iterdir()), [])

    def test_missing_or_unreadable_env_refuses_before_database_bootstrap(self):
        path = self.root / 'shared/.env'
        path.chmod(0)
        code, checks = self.health()
        self.assertNotEqual(code, 0)
        self.assertEqual(checks, {'env': 'missing_or_unreadable', 'database': 'not_checked'})
        path.chmod(0o600)
        path.unlink()
        self.assertEqual(self.health()[0], 1)

    def test_missing_or_nonwritable_shared_paths_fail(self):
        path = self.root / 'shared/storage/sites'
        path.chmod(0o555)
        code, checks = self.health()
        self.assertEqual(code, 1)
        self.assertEqual(checks['sites'], 'missing')
        path.chmod(0o700)
        path.rmdir()
        self.assertEqual(self.health()[0], 1)

    def test_database_failure_is_redacted(self):
        self.write_config(DB_DSN='sqlite:' + str(self.root / 'missing-parent/db.sqlite'))
        code, checks = self.health()
        self.assertEqual(code, 1)
        self.assertIn('verify PDO MySQL support', checks['database'])
        self.assertNotIn('missing-parent', json.dumps(checks))

    def test_bootstrap_failure_is_redacted_json(self):
        (self.root / 'bootstrap/app.php').write_text(
            "<?php throw new RuntimeException(getenv('INSTALLER_FIXTURE_DIAGNOSTIC'));")
        code, checks = self.health()
        self.assertEqual(code, 1)
        self.assertEqual(checks['database'], 'not_checked')
        self.assertIn('verify candidate files', checks['bootstrap'])
        (self.root / 'bootstrap/app.php').unlink()
        self.assertEqual(self.health()[0], 1)

    def test_renderer_requires_the_relay_identity_even_with_inbound_mail_configured(self):
        def render(**inputs):
            env = clean_env(INSTALLER_HOSTNAME='panel.example.test', INSTALLER_DB_PASS=FIXTURE_CANARY,
                            INSTALLER_DB_NAME='fixture', INSTALLER_DB_USER='fixture', INSTALLER_MAIL_IP='192.0.2.11',
                            INSTALLER_ADMIN_EMAIL='admin@panel.example.test',
                            INSTALLER_MAIL_FROM_ADDRESS='notice@panel.example.test', **inputs)
            result = subprocess.run([PHP, str(SOURCE / 'bin/install-render.php'), 'env'],
                                    env=env, text=True, capture_output=True, timeout=10)
            self.assertNotIn(FIXTURE_CANARY, result.stderr)
            # Keep the private rendered environment out of assertion diagnostics.
            return result.returncode, {line.split('=', 1)[0]: line.split('=', 1)[1] for line in result.stdout.splitlines()
                                      if line.startswith(('MAIL_OUTBOUND_', 'NOTIFICATION_EMAIL_TRANSPORT='))}

        binding = dict(INSTALLER_MAIL_OUTBOUND_DOMAIN='panel.example.test', INSTALLER_MAIL_OUTBOUND_IPV4='192.0.2.27')
        native = dict(INSTALLER_NOTIFICATION_EMAIL_TRANSPORT='mail')
        self.assertEqual(render(**native), (1, {}))
        self.assertEqual(render(**native, **binding, INSTALLER_QUICKSTART='1'), (1, {}))
        for key, bad in [('INSTALLER_MAIL_OUTBOUND_DOMAIN', 'other.test'), ('INSTALLER_MAIL_OUTBOUND_IPV4', '::1')]:
            self.assertEqual(render(**native, **{**binding, key: bad}), (1, {}))
        self.assertEqual(render(**native, **binding), (0, {
            'MAIL_OUTBOUND_DOMAIN': '"panel.example.test"', 'MAIL_OUTBOUND_IPV4': '"192.0.2.27"',
            'NOTIFICATION_EMAIL_TRANSPORT': '"mail"'}))
        self.assertEqual(render(INSTALLER_QUICKSTART='1', **binding), (0, {
            'MAIL_OUTBOUND_DOMAIN': '""', 'MAIL_OUTBOUND_IPV4': '""', 'NOTIFICATION_EMAIL_TRANSPORT': '"log"'}))

    def test_unbound_active_native_senders_fail_local_health_without_disclosing_configuration(self):
        notices, forms = 'config:notifications.sender', 'config:forms_delivery.sender'
        self.write_config(NOTIFICATION_EMAIL_TRANSPORT='mail', MAIL_FROM_ADDRESS='notice@panel.example.test',
                          MAIL_IP='192.0.2.11', FORMS_EMAIL_TRANSPORT='mail')
        code, checks = self.health()
        self.assertEqual(code, 1)
        self.assertIn('failed', checks[notices])
        self.assertNotIn(forms, checks)
        self.write_config(NOTIFICATION_EMAIL_TRANSPORT='log', FORMS_EMAIL_ENABLED='1')
        code, checks = self.health()
        self.assertEqual(code, 1)
        self.assertNotIn(notices, checks)
        self.assertIn('failed', checks[forms])
        self.write_config(NOTIFICATION_EMAIL_TRANSPORT='mail', MAIL_OUTBOUND_DOMAIN='other.test',
                          MAIL_OUTBOUND_IPV4='192.0.2.27')
        code, checks = self.health()
        self.assertEqual(code, 1)
        for key in [notices, forms]:
            self.assertIn('failed', checks[key])
        for private in ['panel.example.test', 'other.test', '192.0.2.27']:
            self.assertNotIn(private, json.dumps(checks))
        self.write_config(MAIL_OUTBOUND_DOMAIN='panel.example.test')
        code, checks = self.health()
        self.assertEqual(code, 0)
        self.assertEqual((checks[notices], checks[forms]), ('ok', 'ok'))

    def test_offsite_configuration_checks_never_contact_a_provider(self):
        self.write_config(BACKUP_OFFSITE_ENABLED='1', BACKUP_OFFSITE_ENCRYPTION_KEY=FIXTURE_CANARY, BACKUP_OFFSITE_SFTP_HOST='sftp.example.invalid', BACKUP_OFFSITE_SFTP_USER='fixture', BACKUP_OFFSITE_SFTP_PASSWORD=FIXTURE_CANARY)
        code, checks = self.health()
        self.assertEqual(code, 0)
        self.assertEqual(checks['runtime:openssl'], 'ok')
        self.write_config(BACKUP_OFFSITE_SFTP_PASSWORD='')
        code, checks = self.health()
        self.assertEqual(code, 1)
        self.assertEqual(checks['config:backup.sftp_password'], 'missing')


    def test_database_connection_is_not_enough_without_complete_exact_receipts(self):
        latest = self.expected[-1]
        with sqlite3.connect(self.root / 'health.sqlite') as db:
            db.execute('UPDATE migrations SET migration=? WHERE migration=?', (latest.upper(), latest))
        code, checks = self.health()
        self.assertEqual(code, 1)
        self.assertEqual(checks['database'], 'ok')
        self.assertEqual(checks['schema_migrations'],
                         'failed: missing candidate migration receipts (1); database receipts outside the candidate release (1)')
        self.assertNotIn(latest, json.dumps(checks))
        self.assertNotIn(latest.upper(), json.dumps(checks))
        with sqlite3.connect(self.root / 'health.sqlite') as db:
            self.assertEqual(db.execute('SELECT COUNT(*) FROM migrations WHERE migration=?', (latest,)).fetchone(), (0,))
            db.execute('DROP TABLE migrations')
        self.assertEqual(self.health()[1]['schema_migrations'], 'failed: migration ledger is unavailable')
        with sqlite3.connect(self.root / 'health.sqlite') as db:
            self.assertEqual(db.execute('SELECT name FROM sqlite_master WHERE name=?', ('migrations',)).fetchall(), [])

    def test_empty_candidate_inventory_fails_even_with_a_complete_ledger(self):
        for path in (self.root / 'migrations').glob('*.sql'):
            path.unlink()
        code, checks = self.health()
        self.assertEqual(code, 1)
        self.assertEqual(checks['schema_migrations'], 'failed: candidate migration files are unavailable')

    def disposable_mariadb(self):
        parent_dsn = os.environ['MIGRATION_TEST_DSN']
        self.assertNotIn('dbname=', parent_dsn.lower(), 'Use an unselected disposable MariaDB server.')
        name = 'sc_installer_check_' + os.urandom(6).hex()
        user = os.environ.get('MIGRATION_TEST_USER', '')
        password = os.environ.get('MIGRATION_TEST_PASSWORD', '')

        def script(dsn, code):
            subprocess.run([PHP, '-r', '$p = new PDO(getenv("DB_DSN"), getenv("DB_USER"), getenv("DB_PASS")); ' + code],
                           env=clean_env(DB_DSN=dsn, DB_USER=user, DB_PASS=password),
                           stdout=subprocess.DEVNULL, check=True, timeout=12)

        script(parent_dsn, '$p->exec("CREATE DATABASE ' + name + '");')
        self.addCleanup(script, parent_dsn, '$p->exec("DROP DATABASE ' + name + '");')
        self.write_config(DB_DSN=parent_dsn + ';dbname=' + name, DB_USER=user, DB_PASS=password)
        return script

    @unittest.skipUnless(os.environ.get('MIGRATION_TEST_ALLOW_CREATE') == '1' and os.environ.get('MIGRATION_TEST_DSN'), 'Explicit disposable MariaDB fixture not supplied.')
    def test_committed_initial_owner_readback_is_private_and_cannot_grant_access(self):
        script = self.disposable_mariadb()
        subprocess.run([PHP, str(self.root / 'bin/migrate.php')], env=self.health_child_env(),
                       stdout=subprocess.DEVNULL, check=True, timeout=90)
        email = 'first-admin@example.invalid'

        def admin(mode, value, success=True):
            result = subprocess.run([PHP, str(self.root / 'bin/install-initial-admin.php'), mode],
                                    env=self.health_child_env(), input=value, text=True, capture_output=True, timeout=12)
            self.assertEqual(result.returncode, 0 if success else 1)
            self.assertNotIn(email, result.stdout + result.stderr)
            self.assertNotIn(FIXTURE_CANARY, result.stdout + result.stderr)
            if not success:
                self.assertEqual(result.stdout, '')
                self.assertIn('Initial administrator operation failed', result.stderr)
            elif mode == 'verify':
                self.assertEqual(result.stdout, 'owner-confirmed\n')
                self.assertEqual(result.stderr, '')
            return result.stdout

        admin('verify', email, False)
        digest = admin('hash', os.urandom(20).hex())
        identity = json.dumps({'email': email, 'password_hash': digest})

        def sql(statement):
            script(self.config['DB_DSN'], '$p->exec(' + json.dumps(statement) + ');')

        # A case-insensitive lookup can select a role that login will never recognize.
        sql("ALTER TABLE roles MODIFY name VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL")
        sql("INSERT INTO roles (name) VALUES ('ADMIN') ON DUPLICATE KEY UPDATE name='ADMIN'")
        admin('create', identity, False)
        script(self.config['DB_DSN'], """
            foreach (['customers', 'users', 'user_roles'] as $table) {
                if ((int) $p->query("SELECT COUNT(*) FROM $table")->fetchColumn() !== 0) exit(1);
            }
            if ($p->query('SELECT user_id FROM platform_owner WHERE singleton=1')->fetchColumn() !== null) exit(1);
            if ($p->query("SELECT name FROM roles WHERE name='admin'")->fetchColumn() !== 'ADMIN') exit(1);
        """)
        sql("UPDATE roles SET name='admin' WHERE name='ADMIN'")
        admin('create', identity)
        admin('verify', email)
        admin('verify', 'different@example.invalid', False)
        sql("UPDATE roles SET name='ADMIN' WHERE name='admin'")
        admin('verify', email, False)
        admin('verify', email, False)
        sql("UPDATE roles SET name='admin' WHERE name='ADMIN'")
        admin('verify', email)

        sql("UPDATE users SET is_active=0")
        admin('verify', email, False)
        sql("UPDATE users SET is_active=1")
        sql("DELETE ur FROM user_roles ur JOIN roles r ON ur.role_id=r.id WHERE r.name='admin'")
        admin('verify', email, False)
        sql("INSERT INTO user_roles (user_id,role_id,created_at) SELECT u.id,r.id,NOW() FROM users u CROSS JOIN roles r WHERE r.name='admin'")
        admin('verify', email)
        sql("UPDATE platform_owner SET user_id=NULL,bound_at=NULL")
        admin('verify', email, False)
        # A second check must still refuse. Verification cannot bind or repair the account.
        admin('verify', email, False)
        sql("INSERT INTO users(customer_id,name,email,password_hash,is_active,created_at,updated_at) "
            "SELECT customer_id,'Later','later@example.invalid','disabled',1,NOW(),NOW() FROM users LIMIT 1")
        sql("INSERT INTO user_roles (user_id,role_id,created_at) SELECT u.id,r.id,NOW() "
            "FROM users u CROSS JOIN roles r WHERE u.email='later@example.invalid' AND r.name='admin'")
        sql("UPDATE platform_owner SET user_id=(SELECT MAX(id) FROM users),bound_at=NOW()")
        admin('verify', 'later@example.invalid', False)
        admin('verify', email, False)
        sql("UPDATE platform_owner SET user_id=(SELECT MIN(id) FROM users)")
        admin('verify', email)
        self.assertEqual(list((self.root / 'sessions').iterdir()), [])

    @unittest.skipUnless(os.environ.get('MIGRATION_TEST_ALLOW_CREATE') == '1' and os.environ.get('MIGRATION_TEST_DSN'), 'Explicit disposable MariaDB fixture not supplied.')
    def test_real_mariadb_health_distinguishes_connection_from_applied_migrations(self):
        script = self.disposable_mariadb()
        code, checks = self.health()
        self.assertEqual(code, 1)
        self.assertEqual(checks['database'], 'ok')
        self.assertEqual(checks['schema_migrations'], 'failed: migration ledger is unavailable')
        subprocess.run([PHP, '-d', 'session.save_path=' + str(self.root / 'sessions'), str(self.root / 'bin/migrate.php')],
                       env=self.health_child_env(), stdout=subprocess.DEVNULL, check=True, timeout=90)
        self.assertEqual(self.health()[1]['schema_migrations'], 'ok')
        # Evaluate a separately staged rollback inventory while the trusted
        # release, its bootstrap, and the current database remain unchanged.
        older = self.root / 'rollback [fixture]' / 'migrations'
        older.mkdir(parents=True)
        for name in self.expected[:-1]:
            shutil.copyfile(self.root / 'migrations' / name, older / name)
        code, checks = self.health('--candidate-migrations=' + str(older))
        self.assertEqual(code, 1)
        self.assertEqual(checks['database'], 'ok')
        self.assertEqual(checks['schema_migrations'], 'failed: database receipts outside the candidate release (1)')
        self.assertNotIn(self.expected[-1], json.dumps(checks))
        self.assertNotIn(str(older), json.dumps(checks))
        self.assertEqual(self.health()[1]['schema_migrations'], 'ok')
        self.assertEqual(self.health('--candidate-migrations=' + str(self.root / 'missing'))[1]['schema_migrations'],
                         'failed: candidate migration files are unavailable')
        self.assertEqual(self.health('--candidate-migrations=relative')[0], 1)
        script(self.config['DB_DSN'], '$p->exec("DELETE FROM migrations ORDER BY id DESC LIMIT 1");')
        code, checks = self.health()
        self.assertEqual(code, 1)
        self.assertEqual(checks['schema_migrations'], 'failed: missing candidate migration receipts (1)')


def inventory():
    release = {}
    for line in Path('/etc/os-release').read_text().splitlines():
        if '=' in line:
            key, value = line.split('=', 1)
            if key in ['ID', 'VERSION_ID']: release[key] = value.strip('"')
    print(json.dumps({'scope': 'unprivileged runner/component acceptance; not fresh-machine installation',
                      'os': release, 'kernel': platform.release(), 'uid': os.geteuid(),
                      'pid1': Path('/proc/1/comm').read_text().strip(),
                      'systemd_runtime_directory': Path('/run/systemd/system').is_dir(),
                      'available_commands': {name: bool(shutil.which(name)) for name in ['bash', 'curl', 'tar', 'flock', 'mktemp', 'readlink', 'stat', 'php']},
                      'privileged_installer_executed': False, 'host_services_modified': False}), flush=True)
    return release


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--shell-only', action='store_true')
    parser.add_argument('--require-ubuntu', action='store_true')
    parser.add_argument('--require-mariadb', action='store_true')
    parser.add_argument('--require-systemd-host', action='store_true')
    options = parser.parse_args()
    os_release = inventory()
    if os.geteuid() == 0: parser.error('Run component acceptance as an ordinary user; no sudo/root execution is supported.')
    if options.require_ubuntu and os_release != {'ID': 'ubuntu', 'VERSION_ID': '24.04'}: parser.error('Acceptance requires the pinned Ubuntu 24.04 runner.')
    REQUIRE_SYSTEMD_HOST = options.require_systemd_host
    if REQUIRE_SYSTEMD_HOST and (Path('/proc/1/comm').read_text().strip() != 'systemd' or not Path('/run/systemd/system').is_dir()): parser.error('Acceptance requires an actual systemd-booted host; no container/chroot substitution.')
    if not options.shell_only and not PHP: parser.error('PHP is required for health-check component acceptance.')
    if options.require_mariadb and not (os.environ.get('MIGRATION_TEST_ALLOW_CREATE') == '1' and os.environ.get('MIGRATION_TEST_DSN')): parser.error('Explicit disposable MariaDB fixture required.')
    suite = unittest.TestSuite()
    suite.addTests(unittest.defaultTestLoader.loadTestsFromTestCase(BootstrapComponents))
    if not options.shell_only: suite.addTests(unittest.defaultTestLoader.loadTestsFromTestCase(HealthComponents))
    result = unittest.TextTestRunner(verbosity=2).run(suite)
    raise SystemExit(0 if result.wasSuccessful() else 1)
