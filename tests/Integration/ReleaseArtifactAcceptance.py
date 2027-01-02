#!/usr/bin/env python3
"""Local, unprivileged release artifact acceptance. No network or installation."""
import base64
import gzip
import hashlib
import importlib.util
import io
import json
import os
from pathlib import Path
import subprocess
import tarfile
import tempfile
import unittest
from uuid import uuid4
import sys
import zlib

sys.dont_write_bytecode = True

SOURCE = Path(__file__).resolve().parents[2]
TOOL = SOURCE / 'install/ubuntu-24.04/release-artifact.py'
BOOTSTRAP = SOURCE / 'install/ubuntu-24.04/bootstrap.sh'
SPEC = importlib.util.spec_from_file_location('release_artifact', TOOL)
ARTIFACT = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(ARTIFACT)
# This unique marker is ordinary fixture content, never a credential.
FIXTURE_CANARY = 'fixture-canary-' + uuid4().hex


def write_excluded_sample(path):
    # Create private fixture files with their final mode, not a write-then-chmod.
    descriptor = os.open(path, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
    with os.fdopen(descriptor, 'w', encoding='utf-8') as stream:
        stream.write(FIXTURE_CANARY)
    assert path.stat().st_mode & 0o777 == 0o600


class ReleaseAcceptance(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory(prefix='sitecritter-local-release-')
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        self.repo = self.root / 'repo'
        self.repo.mkdir()
        self.git('init', '-q')
        for name in ARTIFACT.REQUIRED:
            path = self.repo / name
            path.parent.mkdir(parents=True, exist_ok=True)
            if name in {'install/ubuntu-24.04/bootstrap.sh', 'install/ubuntu-24.04/release-artifact.py'}:
                path.write_bytes((SOURCE / name).read_bytes())
            else:
                path.write_text('synthetic tracked source: ' + name + '\n')
        for name in ['.env', 'storage/backups/customer.sql', 'public/uploads/image.png', 'config/credentials.php', 'config/private.key', 'unrelated/customer.txt']:
            path = self.repo / name
            path.parent.mkdir(parents=True, exist_ok=True)
            write_excluded_sample(path)
        (self.repo / '.env.example').write_text('DB_PASS=\n')
        (self.repo / 'src').mkdir(exist_ok=True)
        (self.repo / 'src/Example.php').write_bytes(b'<?php\r\n// Exact original bytes\r\n')
        self.commit = self.commit_all()
        self.archive = self.root / 'release.tar.gz'
        self.digest = ARTIFACT.pack(self.repo, self.commit, self.archive)

    def git(self, *args):
        return subprocess.check_output(['git', '-C', str(self.repo), *args], stderr=subprocess.PIPE).strip().decode()

    def commit_all(self):
        self.git('add', '.')
        self.git('-c', 'user.name=Synthetic Release Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '-qm', 'Synthetic fixture only')
        return self.git('rev-parse', 'HEAD')

    def entries(self):
        with tarfile.open(self.archive, 'r:gz') as archive:
            return [(entry.name, archive.extractfile(entry).read()) for entry in archive]

    def repack(self, entries, special=None):
        target = self.root / 'mutated.tar.gz'
        with target.open('wb') as raw, gzip.GzipFile(fileobj=raw, filename='', mode='wb', mtime=0) as compressed, tarfile.open(fileobj=compressed, mode='w|', format=tarfile.USTAR_FORMAT) as archive:
            for name, data in entries:
                entry = tarfile.TarInfo(name)
                entry.mode, entry.size, entry.mtime = 0o644, len(data), 0
                if special:
                    special(entry)
                archive.addfile(entry, io.BytesIO(data) if entry.isreg() else None)
        return target, hashlib.sha256(target.read_bytes()).hexdigest()

    def rejected(self, archive, digest, commit=None):
        destination = self.root / 'must-not-exist'
        with self.assertRaises((ValueError, OSError, tarfile.TarError, UnicodeError, EOFError, zlib.error)):
            ARTIFACT.verify(archive, commit or self.commit, digest, destination)
        self.assertFalse(os.path.lexists(destination))
        self.assertFalse(list(self.root.glob('.verified-release-*')))

    def test_reproducible_exact_git_objects_ignore_worktree_and_runtime_secrets(self):
        (self.repo / 'src/Example.php').write_text('UNCOMMITTED DIFFERENT SOURCE')
        write_excluded_sample(self.repo / 'src/Untracked.php')
        another = self.root / 'another-name.tar.gz'
        self.assertEqual(self.digest, ARTIFACT.pack(self.repo, self.commit, another))
        self.assertEqual(self.archive.read_bytes(), another.read_bytes())
        entries = dict(self.entries())
        self.assertEqual(entries['sitecritter/src/Example.php'], b'<?php\r\n// Exact original bytes\r\n')
        self.assertNotIn(FIXTURE_CANARY.encode(), gzip.decompress(self.archive.read_bytes()))
        self.assertNotIn('sitecritter/src/Untracked.php', entries)
        self.assertTrue(all(ARTIFACT.included(name[len('sitecritter/'):]) for name in entries if name != ARTIFACT.MANIFEST))

    def test_verify_and_extract_need_no_git_and_preserve_regular_source_bytes(self):
        result = subprocess.run([sys.executable, str(TOOL), 'verify', '--archive', str(self.archive), '--commit', self.commit, '--sha256', self.digest], env={'PATH': '/nonexistent'}, capture_output=True, text=True, timeout=10)
        self.assertEqual(result.returncode, 0, result.stderr)
        target = self.root / 'candidate'
        count = ARTIFACT.verify(self.archive, self.commit, self.digest, target)
        self.assertEqual(count, len(self.entries()) - 1)
        self.assertEqual((target / 'src/Example.php').read_bytes(), b'<?php\r\n// Exact original bytes\r\n')
        self.assertFalse((target / '.env').exists())
        self.assertFalse((target / 'storage').exists())
        self.assertFalse((target / 'public/uploads').exists())
        self.assertTrue(all(not path.is_symlink() for path in target.rglob('*')))

    def test_wrong_commit_digest_and_mutable_revision_are_rejected(self):
        self.rejected(self.archive, '0' * 64)
        self.rejected(self.archive, self.digest, 'a' * 40)
        self.rejected(self.archive, self.digest, 'main')
        with self.assertRaises(ValueError):
            ARTIFACT.pack(self.repo, 'main', self.root / 'bad.tar.gz')

    def test_changed_payload_fails_even_with_new_outer_checksum(self):
        entries = [(name, b'tampered' if name.endswith('src/Example.php') else data) for name, data in self.entries()]
        self.rejected(*self.repack(entries))

    def test_commit_tree_and_manifest_forgery_fail_even_with_new_outer_checksum(self):
        for kind in ['commit', 'tree', 'missing-tree', 'extra-tree', 'identity', 'extra-key']:
            with self.subTest(kind=kind):
                entries = self.entries()
                proof = json.loads(entries[0][1])
                if kind == 'commit': proof['commit_object'] = base64.b64encode(b'fake commit').decode()
                if kind == 'tree': proof['trees'][next(iter(proof['trees']))] = base64.b64encode(b'fake tree').decode()
                if kind == 'missing-tree': proof['trees'].pop(next(iter(proof['trees'])))
                if kind == 'extra-tree': proof['trees']['0' * 40] = ''
                if kind == 'identity': proof['commit'] = 'a' * 40
                if kind == 'extra-key': proof['untrusted'] = True
                entries[0] = (ARTIFACT.MANIFEST, json.dumps(proof).encode())
                self.rejected(*self.repack(entries))

    def test_duplicate_manifest_json_keys_are_rejected(self):
        entries = self.entries()
        entries[0] = (ARTIFACT.MANIFEST, entries[0][1].replace(b'{', b'{"format":1,', 1))
        self.rejected(*self.repack(entries))

    def test_missing_extra_duplicate_traversal_absolute_and_backslash_paths_fail(self):
        original = self.entries()
        cases = [original[1:], original[:-1], original + [original[-1]]]
        for name in ['sitecritter/../escape', '/tmp/escape', 'sitecritter//escape', 'sitecritter/a/../../escape', 'sitecritter/./escape', 'sitecritter/a\\escape', 'unexpected/file', 'sitecritter/.env', 'sitecritter/public/uploads/file', 'sitecritter/src/Unexpected.php']:
            cases.append(original + [(name, b'bad')])
        for entries in cases:
            with self.subTest(path=entries[-1][0]): self.rejected(*self.repack(entries))

    def test_archive_links_devices_fifo_sparse_and_metadata_are_rejected(self):
        for kind in [tarfile.SYMTYPE, tarfile.LNKTYPE, tarfile.DIRTYPE, tarfile.FIFOTYPE, tarfile.CHRTYPE, tarfile.BLKTYPE, tarfile.GNUTYPE_SPARSE]:
            def special(entry):
                entry.type, entry.linkname, entry.size = kind, '/tmp/escape', 0
            with self.subTest(kind=kind): self.rejected(*self.repack(self.entries(), special))
        for field, value in [('mode', 0o777), ('uid', 1000), ('mtime', 1), ('linkname', '/tmp/escape')]:
            with self.subTest(field=field):
                self.rejected(*self.repack(self.entries(), lambda entry: setattr(entry, field, value)))

    def test_truncated_corrupt_and_hidden_trailing_entries_are_rejected(self):
        for data in [b'not gzip', self.archive.read_bytes()[:-12], gzip.compress(gzip.decompress(self.archive.read_bytes()) + b'not an archive entry'), self.archive.read_bytes() + gzip.compress(b''), gzip.compress(b'') + self.archive.read_bytes()]:
            path = self.root / 'corrupt.tar.gz'
            path.write_bytes(data)
            self.rejected(path, hashlib.sha256(data).hexdigest())

    def test_tracked_git_symlinks_submodules_and_unsafe_paths_fail_pack(self):
        (self.repo / 'src/link').symlink_to('/tmp/escape')
        sha = self.commit_all()
        with self.assertRaises(ValueError): ARTIFACT.pack(self.repo, sha, self.root / 'bad.tar.gz')
        (self.repo / 'src/link').unlink()
        (self.repo / 'src/bad name').write_text('bad')
        sha = self.commit_all()
        with self.assertRaises(ValueError): ARTIFACT.pack(self.repo, sha, self.root / 'bad.tar.gz')
        (self.repo / 'src/bad name').unlink()
        self.commit_all()
        self.git('update-index', '--add', '--cacheinfo', '160000,' + sha + ',src/submodule')
        self.git('-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '-qm', 'Synthetic unsupported gitlink')
        with self.assertRaises(ValueError): ARTIFACT.pack(self.repo, self.git('rev-parse', 'HEAD'), self.root / 'bad.tar.gz')

    def test_existing_output_destination_and_symlink_inputs_are_not_overwritten(self):
        before = self.archive.read_bytes()
        with self.assertRaises(ValueError): ARTIFACT.pack(self.repo, self.commit, self.archive)
        self.assertEqual(before, self.archive.read_bytes())
        target = self.root / 'existing'
        target.mkdir()
        (target / 'marker').write_text('preserved')
        with self.assertRaises(ValueError): ARTIFACT.verify(self.archive, self.commit, self.digest, target)
        self.assertEqual((target / 'marker').read_text(), 'preserved')
        linked = self.root / 'archive-link'
        linked.symlink_to(self.archive)
        self.rejected(linked, self.digest)
        dangling = self.root / 'dangling'
        dangling.symlink_to(self.root / 'absent')
        with self.assertRaises(ValueError): ARTIFACT.verify(self.archive, self.commit, self.digest, dangling)
        writable = self.root / 'writable-parent'
        writable.mkdir(mode=0o777)
        writable.chmod(0o777)
        with self.assertRaises(ValueError): ARTIFACT.verify(self.archive, self.commit, self.digest, writable / 'candidate')

    def test_compressed_file_and_expansion_limits_fail_closed(self):
        for limit in ['MAX_ARCHIVE', 'MAX_FILE', 'MAX_TOTAL', 'MAX_FILES', 'MAX_PROOF']:
            original = getattr(ARTIFACT, limit)
            try:
                setattr(ARTIFACT, limit, 1)
                self.rejected(self.archive, self.digest)
            finally:
                setattr(ARTIFACT, limit, original)

    def test_verified_snapshot_survives_original_archive_replacement(self):
        original = ARTIFACT.verified_files
        def replace_source(stream, commit):
            self.archive.write_bytes(b'changed after hashing')
            return original(stream, commit)
        ARTIFACT.verified_files = replace_source
        try:
            target = self.root / 'snapshot-candidate'
            ARTIFACT.verify(self.archive, self.commit, self.digest, target)
            self.assertEqual((target / 'src/Example.php').read_bytes(), b'<?php\r\n// Exact original bytes\r\n')
        finally:
            ARTIFACT.verified_files = original

    def test_extraction_publication_failure_cleans_partial_staging_and_allows_retry(self):
        original = ARTIFACT.os.rename
        def fail_publication(*args):
            raise OSError('Synthetic filesystem publication failure')
        ARTIFACT.os.rename = fail_publication
        try:
            self.rejected(self.archive, self.digest)
        finally:
            ARTIFACT.os.rename = original
        ARTIFACT.verify(self.archive, self.commit, self.digest, self.root / 'must-not-exist')

    def test_case_colliding_tracked_paths_fail_pack(self):
        (self.repo / 'src/example.php').write_text('conflicting path')
        sha = self.commit_all()
        with self.assertRaises(ValueError): ARTIFACT.pack(self.repo, sha, self.root / 'bad.tar.gz')

    def test_cli_success_and_rejection_never_execute_payload_or_echo_secrets(self):
        result = subprocess.run(['python3', str(TOOL), 'verify', '--archive', str(self.archive), '--commit', self.commit, '--sha256', self.digest], capture_output=True, text=True, timeout=10)
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertTrue(json.loads(result.stdout)['verified'])
        broken = subprocess.run(['python3', str(TOOL), 'verify', '--archive', str(self.archive), '--commit', self.commit, '--sha256', 'a' * 64], capture_output=True, text=True, timeout=10)
        self.assertNotEqual(broken.returncode, 0)
        self.assertNotIn(FIXTURE_CANARY, broken.stdout + broken.stderr)
        self.assertNotIn(str(self.root), broken.stderr)

    def test_bootstrap_script_pair_must_match_selected_commit(self):
        ARTIFACT.verify(self.archive, self.commit, self.digest, check_installer_scripts=True)
        (self.repo / 'install/ubuntu-24.04/bootstrap.sh').write_text('different reviewed version')
        commit = self.commit_all()
        archive = self.root / 'different-version.tar.gz'
        digest = ARTIFACT.pack(self.repo, commit, archive)
        with self.assertRaises(ValueError):
            ARTIFACT.verify(archive, commit, digest, check_installer_scripts=True)

    def test_bootstrap_local_candidate_uses_real_verifier_and_never_downloads(self):
        app = self.root / 'app'
        (app / 'releases').mkdir(parents=True)
        (app / 'shared/public/uploads').mkdir(parents=True)
        (app / 'shared/storage').mkdir()
        body = '''source "$BOOTSTRAP_SOURCE"
INSTALLER_INSTALL_PATH="$CASE_ROOT/app"
INSTALLER_WORK_DIR="$CASE_ROOT"
chown() { :; }
curl() { echo UNEXPECTED-NETWORK >&2; return 98; }
parse_arguments --target "$FIXTURE_COMMIT" --archive "$CASE_ROOT/release.tar.gz" --sha256 "$FIXTURE_DIGEST"
validate_local_artifact
download_release
'''
        env = {**os.environ, 'BOOTSTRAP_SOURCE': str(BOOTSTRAP), 'CASE_ROOT': str(self.root), 'FIXTURE_COMMIT': self.commit, 'FIXTURE_DIGEST': self.digest}
        result = subprocess.run(['bash', '-c', body], env=env, capture_output=True, text=True, timeout=15)
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        release = app / 'releases' / self.commit
        self.assertTrue((release / 'storage').is_symlink())
        self.assertTrue((release / '.env').is_symlink())
        self.assertEqual((release / '.release-version').read_text().strip(), self.commit)
        self.assertNotIn('UNEXPECTED-NETWORK', result.stdout + result.stderr)
        again = subprocess.run(['bash', '-c', body], env=env, capture_output=True, text=True, timeout=15)
        self.assertNotEqual(again.returncode, 0)
        self.assertIn('target release directory already exists', again.stderr)

    def test_bootstrap_bad_artifact_and_missing_pair_stop_before_mutations(self):
        body = '''source "$BOOTSTRAP_SOURCE"
require_root() { :; }
check_ubuntu_release() { :; }
check_prerequisites() { :; }
ensure_state_dirs() { echo UNEXPECTED-MUTATION >&2; return 98; }
main --target "$FIXTURE_COMMIT" --archive "$CASE_ROOT/release.tar.gz" --sha256 "$FIXTURE_DIGEST"
'''
        env = {**os.environ, 'BOOTSTRAP_SOURCE': str(BOOTSTRAP), 'CASE_ROOT': str(self.root), 'FIXTURE_COMMIT': self.commit, 'FIXTURE_DIGEST': 'a' * 64}
        result = subprocess.run(['bash', '-c', body], env=env, capture_output=True, text=True, timeout=10)
        self.assertNotEqual(result.returncode, 0)
        self.assertNotIn('UNEXPECTED-MUTATION', result.stdout + result.stderr)
        for args in [['--archive', str(self.archive)], ['--sha256', self.digest], ['--archive', 'relative.tar.gz', '--sha256', self.digest]]:
            result = subprocess.run(['bash', '-c', 'source "$1"; shift; parse_arguments "$@"', 'fixture', str(BOOTSTRAP), '--target', self.commit, *args], capture_output=True, text=True, timeout=10)
            self.assertNotEqual(result.returncode, 0)

    def test_quickstart_rejects_legacy_release_without_new_components(self):
        with self.assertRaises(ValueError):
            ARTIFACT.verify(self.archive, self.commit, self.digest, check_installer_scripts=True, check_quickstart=True)

    def test_quickstart_requires_matching_reviewed_entrypoint(self):
        paths = ['install/ubuntu-24.04/quickstart.sh', 'bin/install-initial-admin.php',
                 'src/Installer/InitialAdmin.php', 'src/Installer/InstallerConfig.php',
                 'src/Installer/InstallerRenderer.php']
        for name in paths:
            path = self.repo / name
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_bytes((SOURCE / name).read_bytes())
        self.commit = self.commit_all()
        complete = self.root / 'quickstart.tar.gz'
        digest = ARTIFACT.pack(self.repo, self.commit, complete)
        self.assertGreater(ARTIFACT.verify(complete, self.commit, digest,
            check_installer_scripts=True, check_quickstart=True), 5)
        (self.repo / paths[0]).write_text('# altered reviewed identity\n')
        self.commit = self.commit_all()
        changed = self.root / 'changed-quickstart.tar.gz'
        digest = ARTIFACT.pack(self.repo, self.commit, changed)
        with self.assertRaises(ValueError):
            ARTIFACT.verify(changed, self.commit, digest, check_installer_scripts=True, check_quickstart=True)

    def test_ubuntu26_companion_requires_exact_core_and_companion(self):
        paths = ['install/ubuntu-24.04/quickstart.sh', 'bin/install-initial-admin.php',
                 'src/Installer/InitialAdmin.php', 'src/Installer/InstallerConfig.php',
                 'src/Installer/InstallerRenderer.php']
        for name in paths:
            target = self.repo / name
            target.parent.mkdir(parents=True, exist_ok=True)
            target.write_bytes((SOURCE / name).read_bytes())
        commit = self.commit_all()
        archive = self.root / 'no26.tar.gz'
        digest = ARTIFACT.pack(self.repo, commit, archive)
        with self.assertRaises(ValueError):
            ARTIFACT.verify(archive, commit, digest, check_installer_scripts=True, check_quickstart=True, check_quickstart26=True)
        name = 'install/ubuntu-26.04/quickstart.sh'
        target = self.repo / name
        target.parent.mkdir(parents=True)
        target.write_bytes((SOURCE / name).read_bytes())
        commit = self.commit_all()
        archive = self.root / 'yes26.tar.gz'
        digest = ARTIFACT.pack(self.repo, commit, archive)
        self.assertGreater(ARTIFACT.verify(archive, commit, digest, check_installer_scripts=True, check_quickstart=True, check_quickstart26=True), 5)
        # Run both artifact verifiers. Stop at the first installer write.
        body = r'''
source "$1"
shift
APP_INSTALL_PATH_DEFAULT="$PWD/fixture-app"
INSTALLER_STATE_DIR="$PWD/fixture-state"
INSTALLER_MIGRATION_MARKER="$INSTALLER_STATE_DIR/migration-pending"
quick_preflight() { :; }
ensure_state_dirs() { printf 'verified before writes\n'; exit 0; }
quick_main "$@"
'''
        for entry in [self.repo / 'install/ubuntu-24.04/quickstart.sh', target]:
            with self.subTest(entry=entry):
                result = subprocess.run(
                    ['bash', '-c', body, 'fixture', str(entry), '--target', commit,
                     '--archive', str(archive), '--sha256', digest],
                    cwd=self.root, capture_output=True, text=True, timeout=15,
                )
                self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
                self.assertIn('verified before writes', result.stdout)
        with self.assertRaises(ValueError):
            ARTIFACT.verify(archive, commit, digest, check_quickstart26=True)
        target.write_text('changed companion')
        commit = self.commit_all()
        archive = self.root / 'changed26.tar.gz'
        digest = ARTIFACT.pack(self.repo, commit, archive)
        with self.assertRaises(ValueError):
            ARTIFACT.verify(archive, commit, digest, check_installer_scripts=True, check_quickstart=True, check_quickstart26=True)

    def test_verified_payload_reader_returns_proven_bytes_without_extraction(self):
        before = sorted(p.relative_to(self.root).as_posix() for p in self.root.rglob('*'))
        files = ARTIFACT.verified_payload(self.archive, self.commit, self.digest)
        self.assertEqual(files['src/Example.php'], b'<?php\r\n// Exact original bytes\r\n')
        self.assertNotIn('.env', files)
        self.assertEqual(sorted(p.relative_to(self.root).as_posix() for p in self.root.rglob('*')), before)
        with self.assertRaises(ValueError):
            ARTIFACT.verified_payload(self.archive, self.commit, '0' * 64)

    def test_archive_resolution_loop_is_redacted_by_reader_and_cli(self):
        loop = self.root / FIXTURE_CANARY
        loop.symlink_to(loop)
        with self.assertRaises((OSError, ValueError)):
            ARTIFACT.verified_payload(loop, self.commit, self.digest)
        run = subprocess.run([sys.executable, '-I', '-S', '-B', str(TOOL), 'verify',
                              '--archive', str(loop), '--commit', self.commit, '--sha256', self.digest],
                             capture_output=True, text=True, timeout=5)
        self.assertEqual(run.returncode, 1)
        self.assertNotIn(FIXTURE_CANARY, run.stdout + run.stderr)
        self.assertNotIn('Traceback', run.stderr)

    @unittest.skipUnless(os.environ.get('RELEASE_TEST_CURRENT_SOURCE') == '1', 'CI additionally requires an artifact of the exact tracked repository commit')
    def test_exact_current_repository_commit_packages_and_verifies(self):
        commit = subprocess.check_output(['git', '-C', str(SOURCE), 'rev-parse', 'HEAD']).strip().decode()
        archive = self.root / 'exact-source.tar.gz'
        digest = ARTIFACT.pack(SOURCE, commit, archive)
        self.assertGreater(ARTIFACT.verify(archive, commit, digest), 100)
        self.assertEqual(digest, ARTIFACT.pack(SOURCE, commit, self.root / 'exact-source-again.tar.gz'))


class QuickstartDestination(unittest.TestCase):
    """Only run the argument and state checks. Intercept both mutation boundaries."""

    version = "24.04"

    def run_entry(self, root, *args, interrupted=False):
        script = r'''
source "$1"
APP_INSTALL_PATH_DEFAULT="$2/panel"
INSTALLER_STATE_DIR="$2/state"
INSTALLER_MIGRATION_MARKER="$INSTALLER_STATE_DIR/migration-pending"
shift 2
quick_preflight() { :; }
local_artifact_tool() { echo 'archive'; }
ensure_state_dirs() {
    echo 'lock'
    if [[ "$INTERRUPTED" == 1 ]]; then
        printf preserved > "$INSTALLER_STATE_DIR/runtime-accepted"
    else
        exit 0
    fi
}
stage() { echo 'unexpected write'; exit 97; }
quick_main "$@"
'''
        entry = SOURCE / 'install' / ('ubuntu-' + self.version) / 'quickstart.sh'
        return subprocess.run(
            ['bash', '--noprofile', '--norc', '-c', script, 'quick-fixture', str(entry), str(root), *args],
            env={'PATH': '/usr/bin:/bin', 'INTERRUPTED': str(int(interrupted))},
            stdin=subprocess.DEVNULL, capture_output=True, text=True, timeout=5,
        )

    install_args = ('--target', 'a' * 40, '--archive', '/fixture.tar.gz', '--sha256', 'b' * 64)

    def test_read_only_check_and_preparation_retry(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            run = self.run_entry(root, '--check-host', *self.install_args)
            self.assertEqual(run.returncode, 1)
            self.assertIn('by itself', run.stderr)
            for retry in (False, True):
                if retry:
                    (root / 'state').mkdir()
                    (root / 'state/quickstart-owned').touch(mode=0o600)
                before = set(root.rglob('*'))
                run = self.run_entry(root, '--check-host')
                self.assertEqual(run.returncode, 0, run.stderr)
                self.assertIn(self.version, run.stdout)
                self.assertIn('have not run', run.stdout)
                self.assertNotIn('lock', run.stdout)
                run = self.run_entry(root, *self.install_args)
                self.assertEqual(run.returncode, 0, run.stderr)
                self.assertEqual(run.stdout, 'archive\nlock\n')
                self.assertEqual(set(root.rglob('*')), before)

    def test_preserve_partial_installation_before_claiming_ownership(self):
        for path, reason in [
            ('panel/shared', 'shared state'), ('panel/releases', 'release staging'),
            ('panel/current', 'updates are disabled'), ('state/runtime-accepted', 'runtime acceptance'),
            ('state/initial-admin.json', 'private identity'), ('state/migration-pending', 'interrupted schema'),
            ('state/quickstart-owned', 'unexpected quickstart state'),
            ('state/quickstart-db-secret', 'unexpected quickstart state'),
        ]:
            for linked in (False, True):
                with self.subTest(path=path, linked=linked), tempfile.TemporaryDirectory() as tmp:
                    root = Path(tmp)
                    record = root / path
                    record.parent.mkdir()
                    if linked:
                        record.symlink_to(root / 'absent')
                    elif path.startswith('panel/') or 'quickstart-' in path:
                        record.mkdir()
                    else:
                        record.write_text('synthetic-private-record')
                    receipt = root / 'state/status.json'
                    receipt.parent.mkdir(exist_ok=True)
                    receipt.write_text('previous receipt')

                    def inventory():
                        entries = {}
                        for item in root.rglob('*'):
                            info = item.lstat()
                            entries[item] = (info.st_ino, info.st_mode, info.st_mtime_ns, info.st_size)
                        return entries

                    before = inventory()
                    for args in [('--check-host',), self.install_args]:
                        run = self.run_entry(root, *args)
                        self.assertEqual(run.returncode, 1, run.stdout + run.stderr)
                        self.assertIn(reason, run.stderr)
                        self.assertEqual(run.stdout, '' if args[0] == '--check-host' else 'archive\n')
                        self.assertNotIn('synthetic-private-record', run.stderr)
                        self.assertEqual(inventory(), before)
                    self.assertEqual(receipt.read_text(), 'previous receipt')

    def test_recheck_after_acquiring_lock(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            (root / 'state').mkdir()
            run = self.run_entry(root, *self.install_args, interrupted=True)
            self.assertEqual(run.returncode, 1, run.stderr)
            self.assertIn('runtime acceptance', run.stderr)
            self.assertEqual(run.stdout, 'archive\nlock\n')
            self.assertEqual((root / 'state/runtime-accepted').read_text(), 'preserved')
            self.assertFalse((root / 'state/quickstart-owned').exists())


class CompanionDestination(QuickstartDestination):
    version = "26.04"


if __name__ == '__main__':
    unittest.main(verbosity=2)
