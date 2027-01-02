#!/usr/bin/env python3
"""Actual files, immutable Git proof and owned fixtures; no host/service mutation."""
import hashlib
import importlib.util
import io
import json
import os
from pathlib import Path
import shutil
import stat
import subprocess
import sys
import tempfile
import unittest
from uuid import uuid4
from unittest.mock import patch

sys.dont_write_bytecode = True
SOURCE = Path(__file__).resolve().parents[2]
SCRIPT = SOURCE / 'bin/dev-release-audit.py'
SPEC = importlib.util.spec_from_file_location('dev_release_audit', SCRIPT)
MODULE = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(MODULE)
ART = MODULE.ARTIFACT
# This unique marker is ordinary fixture content, never a credential.
FIXTURE_CANARY = 'fixture-canary-' + uuid4().hex


def write_excluded_sample(path):
    # Create private fixture files with their final mode, not a write-then-chmod.
    descriptor = os.open(path, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
    with os.fdopen(descriptor, 'w', encoding='utf-8') as stream:
        stream.write(FIXTURE_CANARY)
    assert path.stat().st_mode & 0o777 == 0o600


class Fixture:
    def __init__(self, directory, *, with_web=False):
        self.root = directory / 'host'
        self.root.mkdir()
        (self.root / 'releases').mkdir()
        shared = self.root / 'shared'
        shared.mkdir()
        write_excluded_sample(shared / '.env')
        for name in ('storage', 'uploads'):
            (shared / name).mkdir()
            write_excluded_sample(shared / name / 'private.txt')
        self.repo = directory / 'source'
        self.repo.mkdir()
        self.git('init', '-q')
        for name in ART.REQUIRED | {'public/assets/app.css', 'docs/required-guide.md', 'bin/schedule.php'}:
            path = self.repo / name
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_text('Reviewed source: ' + name + '\n')
        (self.repo / '.env.example').write_text('DB_PASSWORD=\n')
        if with_web:
            # Run the real PHP observer with a minimal, fixed include chain.
            observer = 'src/Support/DevelopmentWebRequest.php'
            (self.repo / observer).parent.mkdir()
            shutil.copyfile(SOURCE / observer, self.repo / observer)
            (self.repo / 'src/Controllers').mkdir()
            for script in ('src/Application.php', 'src/Controllers/AdminOperatorAlertsController.php'):
                (self.repo / script).write_text('<?php')
            (self.repo / 'bootstrap/app.php').write_text("""<?php
                require dirname(__DIR__) . '/src/Application.php';
                require dirname(__DIR__) . '/src/Controllers/AdminOperatorAlertsController.php';
                require dirname(__DIR__) . '/src/Support/DevelopmentWebRequest.php';
            """)
            (self.repo / 'public/index.php').write_text(r"""<?php
                require dirname(__DIR__) . '/bootstrap/app.php';
                $observation = \App\Support\DevelopmentWebRequest::capture('https://test.sitecritter.com');
                echo $observation['receipt'];
            """)
        self.git('add', '.')
        self.git('-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '-qm', 'Immutable fixture')
        self.commit = self.git('rev-parse', 'HEAD')
        self.archive = directory / 'release.tar.gz'
        self.digest = ART.pack(self.repo, self.commit, self.archive)
        self.release = self.root / 'releases/dev-fixture'
        ART.verify(self.archive, self.commit, self.digest, str(self.release))
        for name, target in MODULE.SHARED.items():
            (self.release / name).symlink_to(self.root / target)
        (self.root / 'current').symlink_to(self.release)
        self.payload = ART.verified_payload(self.archive, self.commit, self.digest)
        self.inventory = {p: hashlib.sha256(data).hexdigest() for p, data in self.payload.items()}
        self.record = {
            'environment': 'development', 'native_runtime_activated': False,
            'commit': self.commit, 'deployment_path': str(self.release),
            'runtime_inventory': self.inventory,
            'runtime_inventory_sha256': hashlib.sha256(json.dumps(self.inventory, sort_keys=True, separators=(',', ':')).encode()).hexdigest(),
            'release_artifact': {'commit': self.commit, 'sha256': self.digest, 'files': len(self.inventory)},
        }
        (self.release / '.release-version').write_text(self.commit + '\n')
        self.write_record()
        self.worker = {'pid': 1234, 'started_ticks': 5678, 'cwd': str(self.release)}

    def scheduler(self, release=None):
        path = self.root / 'current' if release is None else release
        return {'active': True, 'linked': True, 'cwd': str(path), 'script': str(path / 'bin/schedule.php')}

    def git(self, *args):
        return subprocess.check_output(['git', '-C', str(self.repo), '-c', 'core.hooksPath=/dev/null', *args], stderr=subprocess.PIPE, text=True).strip()

    def write_record(self, provenance=True):
        data = json.dumps(self.record).encode()
        (self.root / 'deployment.json').write_bytes(data)
        if provenance:
            (self.release / '.dev-source-provenance.json').write_bytes(data)

    def audit(self, **kwargs):
        return MODULE.Audit(self.root, self.commit, self.archive, self.digest,
                            owner_uid=os.geteuid(), worker=lambda: dict(self.worker),
                            scheduler=kwargs.pop('scheduler', self.scheduler), **kwargs).run()

    def state(self):
        result = {}
        for parent, dirs, files in os.walk(self.root, followlinks=False):
            for name in dirs + files:
                path = Path(parent) / name
                info = path.lstat()
                value = os.readlink(path) if path.is_symlink() else path.read_bytes() if path.is_file() else None
                result[str(path)] = (stat.S_IMODE(info.st_mode), info.st_ino, info.st_mtime_ns, info.st_ctime_ns, value)
        return result


class ReleaseAudit(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory(prefix='sitecritter-audit-')
        self.addCleanup(self.temp.cleanup)
        self.fixture = Fixture(Path(self.temp.name))

    def assert_finding(self, result, code):
        self.assertNotEqual(result['status'], 'verified', result)
        self.assertIn(code, [f['code'] for f in result['findings']], result)

    def test_complete_release_proof_and_same_worker_verify_without_changing_any_state(self):
        before = self.fixture.state()
        result = self.fixture.audit()
        self.assertEqual(result['status'], 'verified', result)
        self.assertTrue(all(result['checks'].values()))
        self.assertEqual(result['observations']['payload_files_checked'], len(self.fixture.inventory))
        self.assertEqual(result['observations']['backend_files_checked'], len([p for p in self.fixture.payload if p.split('/')[0] in MODULE.BACKEND]))
        self.assertEqual(self.fixture.state(), before)

    def test_scheduler_with_an_old_path_or_detached_timer_is_not_verified(self):
        f = self.fixture
        old = f.root / 'releases' / FIXTURE_CANARY
        result = f.audit(scheduler=lambda: f.scheduler(old))
        self.assert_finding(result, 'scheduler_release_mismatch')
        self.assertTrue(result['checks']['worker'])
        self.assertNotIn(FIXTURE_CANARY, json.dumps(result))
        for field in ('active', 'linked'):
            self.assert_finding(f.audit(scheduler=lambda: f.scheduler() | {field: False}), 'scheduler_timer_not_ready')

    def test_scheduler_change_during_inventory_invalidates_the_observation(self):
        f = self.fixture
        snapshots = iter([f.scheduler(), f.scheduler(f.release)])
        result = f.audit(scheduler=lambda: next(snapshots))
        self.assert_finding(result, 'scheduler_changed')
        self.assertFalse(result['checks']['scheduler'])

    def test_scheduler_properties_reject_extra_commands_and_a_stale_manager(self):
        common = {'LoadState': 'loaded', 'NeedDaemonReload': 'no'}
        timer = common | {'Id': MODULE.SCHEDULER_TIMER, 'ActiveState': 'active', 'SubState': 'waiting',
                          'Unit': MODULE.SCHEDULER_SERVICE}
        cwd = str(self.fixture.root / 'current')
        cmd = ('{ path=/usr/bin/php ; argv[]=/usr/bin/php ' + cwd +
               '/bin/schedule.php ; ignore_errors=no ; pid=1 ; code=exited ; status=0 }')
        service = common | {'Id': MODULE.SCHEDULER_SERVICE, 'Type': 'oneshot',
                            'WorkingDirectory': cwd, 'ExecStart': cmd}
        with patch.object(MODULE, 'unit_properties', side_effect=[timer, service]):
            self.assertEqual(MODULE.scheduler_snapshot(), self.fixture.scheduler())
        for wrong in (service | {'ExecStart': cmd + ' ' + cmd},
                      service | {'ExecStart': cmd.replace(' ; ignore_errors', ' --another-arg ; ignore_errors')},
                      service | {'NeedDaemonReload': 'yes'}):
            with patch.object(MODULE, 'unit_properties', side_effect=[timer, wrong]):
                with self.assertRaisesRegex(MODULE.ObservationError, 'scheduler_unavailable'):
                    MODULE.scheduler_snapshot()

    def test_actual_missing_document_is_not_hidden_by_a_self_consistent_partial_inventory(self):
        f = self.fixture
        (f.release / 'docs/required-guide.md').unlink()
        f.record['runtime_inventory'] = {p: h for p, h in f.inventory.items() if p != 'docs/required-guide.md'}
        f.record['runtime_inventory_sha256'] = hashlib.sha256(json.dumps(f.record['runtime_inventory'], sort_keys=True, separators=(',', ':')).encode()).hexdigest()
        f.write_record()
        result = f.audit()
        self.assert_finding(result, 'record_inventory_mismatch')
        self.assert_finding(result, 'payload_missing')

    def test_actual_payload_change_is_detected_even_when_the_record_is_rehashed_to_match_it(self):
        f = self.fixture
        (f.release / 'public/assets/app.css').write_text('Unreviewed changed style')
        f.record['runtime_inventory']['public/assets/app.css'] = hashlib.sha256(b'Unreviewed changed style').hexdigest()
        f.record['runtime_inventory_sha256'] = hashlib.sha256(json.dumps(f.record['runtime_inventory'], sort_keys=True, separators=(',', ':')).encode()).hexdigest()
        f.write_record()
        self.assert_finding(f.audit(), 'payload_mismatch')

    def test_stale_artifact_identity_version_and_provenance_are_independently_detected(self):
        f = self.fixture
        f.record['release_artifact']['commit'] = 'a' * 40
        f.write_record(provenance=False)
        (f.release / '.release-version').write_text('b' * 40)
        result = f.audit()
        for code in ('artifact_metadata_mismatch', 'release_version_mismatch', 'provenance_binding_mismatch'):
            self.assert_finding(result, code)
        self.assertTrue(result['checks']['payload'], result)

    def test_missing_provenance_still_checks_payload_and_worker_without_writing(self):
        f = self.fixture
        (f.release / '.dev-source-provenance.json').unlink()
        before = f.state()
        result = f.audit()
        self.assert_finding(result, 'provenance_missing')
        self.assertTrue(result['checks']['payload'], result)
        self.assertTrue(result['checks']['worker'], result)
        self.assertTrue(result['checks']['scheduler'], result)
        self.assertTrue(result['checks']['stable'], result)
        self.assertEqual(f.state(), before)

        (f.release / 'docs/required-guide.md').unlink()
        result = f.audit()
        self.assert_finding(result, 'provenance_missing')
        self.assert_finding(result, 'payload_missing')

    def test_self_consistent_wrong_metadata_cannot_override_the_operator_commit(self):
        f = self.fixture
        f.record['commit'] = 'a' * 40
        f.write_record()
        self.assert_finding(f.audit(), 'record_commit_mismatch')

    def test_wrong_path_inventory_digest_and_boolean_file_count_fail(self):
        f = self.fixture
        f.record.update(deployment_path='/not-the-current-release', runtime_inventory_sha256='0' * 64)
        f.record['release_artifact']['files'] = True
        f.write_record()
        result = f.audit()
        for code in ('record_path_mismatch', 'record_inventory_mismatch', 'artifact_count_mismatch'):
            self.assert_finding(result, code)

    def test_previous_worker_directory_fails_even_when_all_backend_bytes_match(self):
        f = self.fixture
        old = f.root / 'releases/previous'
        shutil.copytree(f.release, old, symlinks=True)
        f.worker['cwd'] = str(old)
        result = f.audit()
        self.assert_finding(result, 'worker_release_mismatch')
        self.assertNotIn('worker_backend_mismatch', [x['code'] for x in result['findings']])
        self.assertFalse(result['checks']['worker'])

    def test_previous_worker_missing_backend_and_changed_backend_are_detected(self):
        f = self.fixture
        old = f.root / 'releases/previous'
        shutil.copytree(f.release, old, symlinks=True)
        (old / 'bin/migrate.php').unlink()
        (old / 'src/Installer/InitialAdmin.php').write_text('Unreviewed previous backend')
        f.worker['cwd'] = str(old)
        result = f.audit()
        self.assert_finding(result, 'worker_backend_unavailable')
        self.assert_finding(result, 'worker_backend_mismatch')

    def test_pid_reuse_and_worker_directory_changes_during_observation_never_verify(self):
        f = self.fixture
        calls = []
        def worker():
            calls.append(True)
            return {**f.worker, 'started_ticks': 1 if len(calls) == 1 else 2}
        result = MODULE.Audit(f.root, f.commit, f.archive, f.digest, owner_uid=os.geteuid(), worker=worker, scheduler=f.scheduler).run()
        self.assert_finding(result, 'worker_changed')

    def test_permissions_and_missing_worker_evidence_are_unverified_without_exception_text(self):
        f = self.fixture
        def unavailable():
            raise PermissionError(FIXTURE_CANARY)
        result = MODULE.Audit(f.root, f.commit, f.archive, f.digest, owner_uid=os.geteuid(), worker=unavailable, scheduler=f.scheduler).run()
        self.assertEqual(result['status'], 'unverified', result)
        self.assertNotIn(FIXTURE_CANARY, json.dumps(result))

    def test_shared_private_contents_are_neither_opened_nor_enumerated(self):
        f = self.fixture
        actual_open, actual_scandir = os.open, os.scandir
        def guarded_open(path, flags, *args, **kwargs):
            self.assertNotEqual(str(path), '.env')
            self.assertNotIn(str(f.root / 'shared'), str(path))
            return actual_open(path, flags, *args, **kwargs)
        def guarded_scandir(path):
            if isinstance(path, int):
                self.assertNotIn(str(f.root / 'shared'), os.readlink('/proc/self/fd/' + str(path)))
            return actual_scandir(path)
        with patch.object(os, 'open', side_effect=guarded_open), patch.object(os, 'scandir', side_effect=guarded_scandir):
            result = f.audit()
        self.assertEqual(result['status'], 'verified', result)
        self.assertNotIn(FIXTURE_CANARY, json.dumps(result))

    def test_wrong_shared_link_is_rejected_without_reading_its_target(self):
        f = self.fixture
        (f.release / '.env').unlink()
        (f.release / '.env').symlink_to(f.root / 'shared/uploads/private.txt')
        self.assert_finding(f.audit(), 'shared_link_mismatch')

    def test_expected_payload_parent_symlink_is_not_followed(self):
        f = self.fixture
        shutil.rmtree(f.release / 'public/assets')
        outside = Path(self.temp.name) / 'outside'
        outside.mkdir()
        write_excluded_sample(outside / 'app.css')
        (f.release / 'public/assets').symlink_to(outside)
        result = f.audit()
        self.assert_finding(result, 'unexpected_payload_entry')
        self.assert_finding(result, 'payload_missing')
        self.assertNotIn(FIXTURE_CANARY, json.dumps(result))

    def test_unknown_entries_and_mutable_looking_copies_are_not_silently_ignored(self):
        f = self.fixture
        (f.release / '.env.copy').write_text(FIXTURE_CANARY)
        (f.release / ('private-' + FIXTURE_CANARY)).write_text(FIXTURE_CANARY)
        result = f.audit()
        self.assert_finding(result, 'unexpected_payload_entry')
        self.assertNotIn(FIXTURE_CANARY, json.dumps(result))

    def test_writable_metadata_and_writable_payload_never_verify(self):
        f = self.fixture
        (f.release / 'public/assets/app.css').chmod(0o666)
        self.assert_finding(f.audit(), 'payload_not_protected_or_stable')
        (f.root / 'deployment.json').chmod(0o666)
        self.assertEqual(f.audit()['status'], 'unverified')

    def test_fifo_symlink_oversized_and_duplicate_metadata_are_bounded_failures(self):
        f = self.fixture
        target = f.root / 'deployment.json'
        for shape in ('fifo', 'symlink', 'oversized', 'duplicates'):
            with self.subTest(shape=shape):
                target.unlink()
                if shape == 'fifo':
                    os.mkfifo(target)
                elif shape == 'symlink':
                    target.symlink_to(f.root / 'shared/.env')
                elif shape == 'oversized':
                    with target.open('wb') as stream:
                        stream.truncate(MODULE.MAX_METADATA + 1)
                else:
                    target.write_text('{"environment":"development","environment":"production"}')
                result = f.audit()
                self.assertNotEqual(result['status'], 'verified')
                self.assertNotIn(FIXTURE_CANARY, json.dumps(result))

    def test_production_and_native_enabled_records_are_unsupported(self):
        f = self.fixture
        for environment, native in (('production', False), ('development', True)):
            f.record.update(environment=environment, native_runtime_activated=native)
            f.write_record()
            self.assertEqual(f.audit()['status'], 'unverified')

    def test_metadata_and_earlier_payload_changes_at_the_end_are_not_accepted(self):
        f = self.fixture
        calls = []
        def worker():
            calls.append(True)
            if len(calls) == 2:
                (f.release / 'public/assets/app.css').write_text('Concurrent source replacement')
            return dict(f.worker)
        result = MODULE.Audit(f.root, f.commit, f.archive, f.digest, owner_uid=os.geteuid(), worker=worker, scheduler=f.scheduler).run()
        self.assert_finding(result, 'observation_changed')
        self.assertFalse(result['checks']['stable'])

    def test_untrusted_archive_is_rejected_without_executing_or_exposing_it(self):
        f = self.fixture
        f.archive.write_text(FIXTURE_CANARY)
        result = f.audit()
        self.assert_finding(result, 'artifact_rejected')
        self.assertNotIn(FIXTURE_CANARY, json.dumps(result))

    def test_metadata_replacement_and_current_link_change_are_not_verified(self):
        f = self.fixture
        for change in ('metadata', 'current'):
            with self.subTest(change=change):
                calls = []
                def worker():
                    calls.append(True)
                    if len(calls) == 2:
                        if change == 'metadata':
                            f.record['unrelated_update'] = True
                            f.write_record()
                        else:
                            (f.root / 'current').unlink()
                            (f.root / 'current').symlink_to(f.release)
                    return dict(f.worker)
                result = MODULE.Audit(f.root, f.commit, f.archive, f.digest, owner_uid=os.geteuid(), worker=worker, scheduler=f.scheduler).run()
                self.assert_finding(result, 'observation_changed')

    def test_metadata_values_and_unknown_filenames_are_not_diagnostic_text(self):
        f = self.fixture
        f.record.update(commit=FIXTURE_CANARY, deployment_path=FIXTURE_CANARY, private_note=FIXTURE_CANARY)
        f.write_record()
        (f.release / '.release-version').write_text(FIXTURE_CANARY)
        result = f.audit()
        self.assertEqual(result['status'], 'inconsistent', result)
        self.assertNotIn(FIXTURE_CANARY, json.dumps(result))

    def test_shared_link_failure_remains_false_when_details_are_truncated(self):
        f = self.fixture
        (f.release / '.env').unlink()
        for n in range(105):
            (f.release / ('unknown-' + str(n))).write_text(FIXTURE_CANARY)
        result = f.audit()
        self.assertEqual(len(result['findings']), 100)
        self.assertGreater(result['finding_counts']['inconsistent'], 100)
        self.assertFalse(result['checks']['shared_links'])
        self.assertNotIn(FIXTURE_CANARY, json.dumps(result))

    def test_worker_probe_parses_kernel_comm_and_clears_caller_bus_configuration(self):
        f = self.fixture
        fields = ['S'] + ['0'] * 18 + ['777'] + ['0'] * 5
        text = '1234 (worker ) with spaces) ' + ' '.join(fields)
        response = subprocess.CompletedProcess([], 0, stdout=b'1234\n', stderr=b'')
        script = f.root / 'current/bin/worker.php'
        script.parent.mkdir(parents=True, exist_ok=True)
        script.touch()
        resolve = Path.resolve

        def resolved(path, **kwargs):
            return f.release if path == Path('/proc/1234/cwd') else resolve(path, **kwargs)

        with (patch.object(subprocess, 'run', return_value=response) as run,
              patch.object(Path, 'read_text', return_value=text),
              patch.object(Path, 'resolve', resolved),
              patch.object(Path, 'open', return_value=io.BytesIO(b'/usr/bin/php\0' + os.fsencode(script) + b'\0'))):
            result = MODULE.worker_snapshot()
        self.assertEqual(result, {'pid': 1234, 'started_ticks': 777, 'cwd': str(f.release)})
        self.assertEqual(run.call_args.args[0], ['/usr/bin/systemctl', 'show', 'unified-hosting-worker.service', '-p', 'MainPID', '--value'])
        self.assertEqual(run.call_args.kwargs['env'], {'PATH': '/usr/bin:/bin', 'LANG': 'C', 'LC_ALL': 'C'})

    def test_worker_wrong_script_cannot_pass_even_with_current_cwd(self):
        f = self.fixture
        fields = ['S'] + ['0'] * 18 + ['777'] + ['0'] * 5
        response = subprocess.CompletedProcess([], 0, stdout=b'1234\n', stderr=b'')
        old = f.root / 'releases/old/bin/worker.php'
        old.parent.mkdir(parents=True)
        old.touch()
        target = f.release / 'bin/worker.php'
        target.touch(exist_ok=True)
        resolve = Path.resolve

        def resolved(path, **kwargs):
            return f.release if path == Path('/proc/1234/cwd') else resolve(path, **kwargs)

        for raw in (b'/usr/bin/php\0' + os.fsencode(old) + b'\0',
                    b'/usr/bin/php\0' + os.fsencode(target) + b'\0' + FIXTURE_CANARY.encode() + b'\0',
                    b'/usr/bin/php\0' + b'x' * 4096,
                    b'/usr/bin/php\0bin/worker.php\0'):
            with self.subTest(length=len(raw)):
                with (patch.object(subprocess, 'run', return_value=response),
                      patch.object(Path, 'read_text', return_value='1234 (worker) ' + ' '.join(fields)),
                      patch.object(Path, 'resolve', resolved),
                      patch.object(Path, 'open', return_value=io.BytesIO(raw))):
                    with self.assertRaisesRegex(MODULE.ObservationError, '^worker_entrypoint_unverified$'):
                        MODULE.worker_snapshot()

    def test_worker_entrypoint_failure_blocks_full_audit_without_private_arguments(self):
        f = self.fixture

        def worker():
            raise MODULE.WorkerEntrypointError('worker_entrypoint_unverified')

        result = MODULE.Audit(f.root, f.commit, f.archive, f.digest, owner_uid=os.geteuid(), worker=worker).run()
        self.assert_finding(result, 'worker_entrypoint_unverified')
        self.assertFalse(result['checks']['worker'])
        self.assertNotIn(FIXTURE_CANARY, json.dumps(result))

    def test_artifact_payload_is_not_executed_and_audit_needs_no_git_or_network(self):
        with patch.object(subprocess, 'run', side_effect=AssertionError('Unexpected command')):
            result = self.fixture.audit()
        self.assertEqual(result['status'], 'verified', result)

    def test_cli_invalid_arguments_are_redacted_json_with_nonzero_exit(self):
        result = subprocess.run([sys.executable, '-I', '-S', '-B', str(SCRIPT), '--unknown=' + FIXTURE_CANARY],
                                capture_output=True, text=True, timeout=5)
        self.assertEqual(result.returncode, 2)
        self.assertEqual(json.loads(result.stdout)['status'], 'unverified')
        self.assertNotIn(FIXTURE_CANARY, result.stdout + result.stderr)
        self.assertEqual(result.stderr, '')

    def test_resolution_loops_return_redacted_results_in_all_resolution_inputs(self):
        f = self.fixture
        for shape in ('root', 'current', '.env', 'storage', 'public/uploads', 'worker', 'archive'):
            with self.subTest(shape=shape):
                loop = Path(self.temp.name) / FIXTURE_CANARY
                loop.symlink_to(loop)
                restore = None
                try:
                    root, archive, worker = f.root, f.archive, dict(f.worker)
                    if shape == 'root':
                        root = loop
                    elif shape == 'archive':
                        archive = loop
                    elif shape == 'worker':
                        target = f.root / 'releases' / FIXTURE_CANARY
                        target.symlink_to(target)
                        worker['cwd'] = str(target)
                        restore = (target, None)
                    else:
                        target = f.root / 'current' if shape == 'current' else f.release / shape
                        destination = os.readlink(target)
                        target.unlink()
                        target.symlink_to(loop)
                        restore = (target, destination)
                    result = MODULE.Audit(root, f.commit, archive, f.digest, owner_uid=os.geteuid(), worker=lambda: dict(worker),
                                          scheduler=lambda: {'active': True, 'linked': True, 'cwd': str(root / 'current'),
                                                             'script': str(root / 'current/bin/schedule.php')}).run()
                    self.assertNotEqual(result['status'], 'verified', result)
                    self.assertNotIn(FIXTURE_CANARY, json.dumps(result))
                finally:
                    if restore:
                        restore[0].unlink()
                        if restore[1] is not None:
                            restore[0].symlink_to(restore[1])
                    loop.unlink()

    def test_older_release_without_request_evidence_remains_unverified_in_web_mode(self):
        f = self.fixture
        original = f.audit()
        self.assertEqual(original['status'], 'verified')
        self.assertEqual(original['observations']['web_request'], 'not_requested')
        with patch.object(MODULE.time, 'time', return_value=1800000000):
            self.assert_finding(f.audit(web_request=b'w1.1800000000.' + b'a' * 64), 'web_request_unavailable')

    def test_cli_root_resolution_loop_is_json_not_a_traceback(self):
        f = self.fixture
        loop = Path(self.temp.name) / FIXTURE_CANARY
        loop.symlink_to(loop)
        result = subprocess.run([sys.executable, '-I', '-S', '-B', str(SCRIPT), '--root', str(loop),
                                 '--commit', f.commit, '--archive', str(f.archive), '--sha256', f.digest],
                                capture_output=True, text=True, timeout=5)
        self.assertEqual(result.returncode, 2)
        self.assertEqual(json.loads(result.stdout)['status'], 'unverified')
        self.assertEqual(result.stderr, '')
        self.assertNotIn(FIXTURE_CANARY, result.stdout)


class WebRequestAudit(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory(prefix='sitecritter-web-audit-')
        self.addCleanup(self.temp.cleanup)
        self.fixture = Fixture(Path(self.temp.name), with_web=True)

    def capture(self, release):
        receipt = subprocess.check_output(['php', '-n', str(release / 'public/index.php')], timeout=5)
        self.assertRegex(receipt, rb'^w1\.[1-9][0-9]{9}\.[0-9a-f]{64}$')
        return receipt

    def test_actual_php_identity_agrees_with_audited_files_without_disclosing_the_code(self):
        f = self.fixture
        baseline = f.state()
        receipt = self.capture(f.root / 'current')
        report = f.audit(web_request=receipt + b'\r\n')
        self.assertEqual(report['status'], 'verified', report)
        self.assertTrue(report['checks']['web_request'])
        self.assertEqual(report['observations']['web_request'], 'matched')
        self.assertNotIn(receipt.decode(), json.dumps(report))
        self.assertEqual(f.state(), baseline)

    def test_different_web_directory_fails_even_with_identical_revision_and_bytes(self):
        f = self.fixture
        other = f.root / 'releases/previous'
        shutil.copytree(f.release, other, symlinks=True)
        self.assertEqual(f.audit()['status'], 'verified')
        result = f.audit(web_request=self.capture(other))
        self.assertEqual(result['status'], 'inconsistent')
        self.assertFalse(result['checks']['web_request'])
        self.assertTrue(result['checks']['worker'])
        self.assertTrue(result['checks']['payload'])
        self.assertEqual(result['findings'], [{'kind': 'inconsistent', 'code': 'web_request_mismatch'}])

    def test_replaced_script_at_same_path_is_not_the_original_observation(self):
        f = self.fixture
        receipt = self.capture(f.release)
        entry = f.release / 'public/index.php'
        replacement = entry.with_suffix('.replacement')
        shutil.copyfile(entry, replacement)
        replacement.replace(entry)
        report = f.audit(web_request=receipt)
        self.assertEqual(report['status'], 'inconsistent')
        self.assertTrue(report['checks']['payload'])
        self.assertEqual(report['findings'][0]['code'], 'web_request_mismatch')
        self.assertEqual(f.audit(web_request=self.capture(f.release))['status'], 'verified')

    def test_five_minute_limit_future_and_malformed_observations_fail_closed(self):
        f = self.fixture
        code = self.capture(f.release)
        stamp = int(code.split(b'.')[1])
        for offset in (-1, 299, 300):
            with self.subTest(offset=offset), patch.object(MODULE.time, 'time', return_value=stamp + offset):
                report = f.audit(web_request=code)
                self.assertEqual(report['status'], 'verified' if offset == 299 else 'unverified')
                if offset != 299:
                    self.assertEqual(report['findings'][0]['code'], 'web_request_expired')
        for invalid in (b'', code[:-1], code + b'\n\n', code + b'\n' + code, FIXTURE_CANARY.encode()):
            result = f.audit(web_request=invalid)
            self.assertEqual(result['status'], 'unverified')
            self.assertEqual(result['findings'][0]['code'], 'web_request_invalid')
            self.assertNotIn(FIXTURE_CANARY, json.dumps(result))

    def test_cli_requires_one_private_record_when_requested(self):
        f = self.fixture
        code = self.capture(f.release)
        argv = [str(SCRIPT), '--root', str(f.root), '--commit', f.commit,
                '--archive', str(f.archive), '--sha256', f.digest, '--web-request']
        original = MODULE.Audit

        def audit(*args, **kwargs):
            return original(*args, owner_uid=os.geteuid(), worker=lambda: dict(f.worker),
                            scheduler=f.scheduler, **kwargs)

        for data, expected in ((code + b'\n', 0), (b'', 2), (code + b'\n' + code, 2)):
            with self.subTest(length=len(data)), patch.object(MODULE, 'Audit', audit), \
                    patch.object(sys, 'argv', argv), patch.object(sys, 'stdout', io.StringIO()) as output, \
                    patch.object(sys, 'stdin', io.TextIOWrapper(io.BytesIO(data))):
                self.assertEqual(MODULE.main(), expected)
                result = json.loads(output.getvalue())
                self.assertEqual(result['checks']['web_request'], expected == 0)
                self.assertNotIn(code.decode(), output.getvalue())

    def test_matching_web_request_does_not_excuse_a_broken_release(self):
        f = self.fixture
        receipt = self.capture(f.release)
        (f.release / 'docs/required-guide.md').unlink()
        report = f.audit(web_request=receipt)
        self.assertEqual(report['status'], 'inconsistent')
        self.assertFalse(report['checks']['web_request'])
        self.assertEqual(report['observations']['web_request'], 'unverified')


if __name__ == '__main__':
    unittest.main()
