"""Protected owned trees and real rootless Apache; no installed runtime approval."""
import contextlib
import copy
import dataclasses
import grp
import hashlib
import json
import os
from pathlib import Path
import pwd
import socket
import subprocess
import sys
import tempfile
import time
import types
import unittest
from unittest import mock

sys.dont_write_bytecode = True
REQUIRE_TOOLS = '--require-tools' in sys.argv
if REQUIRE_TOOLS: sys.argv.remove('--require-tools')
sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'native'))
import frontend_process_observation as p
import frontend_cohort_observation as cohort

BOOT = '11111111-1111-4111-8111-111111111111'
H = 'a' * 64
MODULE = '/usr/lib/apache2/modules/mod_mpm_event.so'


class Clock:
    now = 100
    boot = BOOT
    def sample(self): return self.boot, self.now


class Proc:
    def __init__(self, process, environment):
        self.parent, self.env, self.root = process, environment, (1, 2, 3)
        self.calls = []
    @contextlib.contextmanager
    def open(self, pid):
        self.calls.append(pid)
        yield types.SimpleNamespace(process=lambda: self.parent, context=lambda: self.root, environment=lambda: self.env)


class Fixture:
    def __init__(self):
        self.temporary = tempfile.TemporaryDirectory(prefix='sc-config-')
        self.base = Path(self.temporary.name)
        self.layout = p.Layout(str(self.base / 'config'), str(self.base / 'log'))
        self.files = p.Files(str(self.base), os.getuid(), os.getgid())
        self.clock = Clock()
        self.environment = {'PATH': '/usr/sbin:/usr/bin', 'LC_ALL': 'C'}
        self.environment_sha256 = p.digest(b''.join((k + '=' + v + '\0').encode() for k, v in self.environment.items()))
        self.key, self.generation, self.manifest = 'c' * 64, 9, H
        self.modules = {MODULE: H}
        self.fragment_rows = [dict(name=name, sha256=p.digest(('# fixture ' + name + '\n').encode()), uid=0, gid=0, mode=0o644)
                              for name in ('000-deny.conf', '010-panel.conf')]
        self.dynamic = p.fragments(self.fragment_rows, self.generation, self.layout)
        for target in self.dynamic:
            self.write(target, ('# fixture ' + Path(target).name + '\n').encode())
        self.write(self.layout.selector, p.selector(self.dynamic))
        self.write(self.layout.key, (self.key + '\n').encode(), 0o600)
        self.write(self.layout.master, ('LoadModule mpm_event_module "' + MODULE + '"\n'
                                     + 'Include "' + self.layout.selector + '"\n'
                                     + 'Include "' + self.layout.probe + '"\n').encode())
        Path(self.layout.log_directory).mkdir(mode=0o700)
        (Path(self.layout.log_directory) / p.apache.LOG).touch(mode=0o600)
        self.write_probe(8041)
        self.configuration = dict(files={self.layout.master: p.digest(Path(self.layout.master).read_bytes())},
                                  environment_sha256=self.environment_sha256, cohort_key_sha256=p.digest(self.key.encode()),
                                  worker_uid=max(1, os.getuid()), probe_port=8041)
        parent = p.listener.Process(7000, 100, os.getuid(), 42, H, p.digest(self.layout.argv))
        self.proc = Proc(parent, self.environment_sha256)
        self.process = {k: getattr(parent, k) for k in ('pid', 'started_ticks', 'uid', 'executable_sha256', 'argv_sha256')}
        self.refresh()
        self.probes = []
        def factory(port, fd, pid, worker_uid, profile, owner):
            def observe(number, manifest, key):
                self.probes.append((number, manifest, key))
                return p.apache.Cohort((BOOT, pid, 100), p.apache.DeniedWorker(number, manifest, 7001, 110),
                                       0, (p.apache.Worker(7001, 110, False, False),))
            return types.SimpleNamespace(observe_cohort=observe)
        self.collector = p.ProcessObservation(self.files, self.proc, self.clock, self.layout, factory)

    def close(self): self.temporary.cleanup()

    def write(self, target, raw, mode=0o644):
        target = Path(target); target.parent.mkdir(parents=True, exist_ok=True)
        target.write_bytes(raw); target.chmod(mode)

    def write_probe(self, port):
        self.write(self.layout.probe, p.apache.render_probe_vhost(port, self.layout.log_directory + '/' + p.apache.LOG,
                                                                self.generation, self.manifest, cohort_key=self.key), 0o600)

    def refresh(self):
        self.process['config_sha256'] = p.configuration_digest(self.configuration, self.generation, self.fragment_rows,
                                                              self.manifest, self.layout)
        candidate = {Path(target).name: Path(target).read_text('ascii') for target in self.dynamic}
        self.candidate_sha256 = p.digest(json.dumps(candidate, separators=(',', ':'), ensure_ascii=True).encode())

    def approve_master(self, raw):
        self.write(self.layout.master, raw)
        self.configuration['files'][self.layout.master] = p.digest(raw)
        self.refresh()

    def capture(self):
        return self.collector.capture(self.process, self.configuration, self.generation, self.fragment_rows,
                                      self.manifest, self.modules, self.candidate_sha256)


class Tests(unittest.TestCase):
    def setUp(self):
        self.fixture = Fixture()
        self.addCleanup(self.fixture.close)

    def test_held_configuration_yields_scope_only_after_success_and_does_not_expose_key(self):
        f = self.fixture
        with f.capture() as captured:
            with self.assertRaises(p.admission.Denied): _ = captured.scope
            self.assertEqual(9, captured.observe(9, H).observed_by.generation)
        self.assertEqual(dict(started_ns=100, completed_ns=100, facts=f.process), captured.scope)
        self.assertNotIn(f.key, json.dumps(captured.scope))
        self.assertEqual([(9, H, f.key)], f.probes)
        with self.assertRaises(p.admission.Denied): captured.observe(9, H)

    def test_complete_binding_changes_with_static_candidate_selector_or_manifest_provenance(self):
        f = self.fixture; old = f.process['config_sha256']
        changed = copy.deepcopy(f.configuration); changed['files'][f.layout.master] = 'b' * 64
        self.assertNotEqual(old, p.configuration_digest(changed, 9, f.fragment_rows, H, f.layout))
        self.assertNotEqual(old, p.configuration_digest(f.configuration, 10, f.fragment_rows, H, f.layout))
        self.assertNotEqual(old, p.configuration_digest(f.configuration, 9, f.fragment_rows, 'b' * 64, f.layout))

    def test_replaced_config_after_probe_invalidates_whole_capture(self):
        f = self.fixture
        with self.assertRaises(p.admission.Denied):
            with f.capture() as captured:
                captured.observe(9, H)
                Path(f.layout.master).write_bytes(b'# replaced\n')
        with self.assertRaises(p.admission.Denied): _ = captured.scope
        with self.assertRaises(p.admission.Denied): captured.observe(9, H)

    def test_body_failure_or_cleanup_failure_never_leaves_a_completed_scope(self):
        f = self.fixture
        with self.assertRaisesRegex(RuntimeError, 'fixture'):
            with f.capture() as captured: raise RuntimeError('fixture failed')
        with self.assertRaises(p.admission.Denied): _ = captured.scope
        original = f.files.directory
        log_opens = [0]
        @contextlib.contextmanager
        def fail_close(target, mode=None):
            outer = False
            if target == f.layout.log_directory:
                log_opens[0] += 1; outer = log_opens[0] == 1
            with original(target, mode) as value: yield value
            if outer: raise OSError('fixture close failed')
        f.files.directory = fail_close
        with self.assertRaises(p.admission.Denied):
            with f.capture() as captured: pass
        with self.assertRaises(p.admission.Denied): _ = captured.scope

    def test_selector_fragment_hash_and_candidate_payload_must_match(self):
        f = self.fixture
        for target in (f.layout.selector, next(iter(f.dynamic))):
            original = Path(target).read_bytes(); Path(target).write_bytes(original + b'# changed\n')
            with self.assertRaises(p.admission.Denied):
                with f.capture(): pass
            Path(target).write_bytes(original)
        f.candidate_sha256 = 'b' * 64
        with self.assertRaisesRegex(p.admission.Denied, 'candidate'):
            with f.capture(): pass

    def test_include_tree_rejects_cycles_unknown_or_unreachable_approved_files(self):
        f = self.fixture; original = Path(f.layout.master).read_bytes()
        for extra in ('Include "' + f.layout.master + '"\n', 'Include "/etc/other.conf"\n',
                      'Include "' + f.layout.selector + '"\n'):
            f.approve_master(original + extra.encode())
            with self.assertRaises(p.admission.Denied):
                with f.capture(): pass
        f.approve_master(original)
        unused = f.layout.root + '/unused.conf'; f.write(unused, b'# unused\n')
        f.configuration['files'][unused] = p.digest(b'# unused\n'); f.refresh()
        with self.assertRaisesRegex(p.admission.Denied, 'config_closure'):
            with f.capture(): pass

    def test_variable_optional_macro_loadfile_and_continued_includes_refuse(self):
        f = self.fixture; original = Path(f.layout.master).read_bytes()
        for line in ('IncludeOptional "/etc/other.conf"', 'Define ROOT /etc', 'Use load-config', '<Macro unsafe>',
                     'Include "${ROOT}/file.conf"', 'LoadFile "/usr/lib/code.so"', 'Include \\'):
            f.approve_master(original + line.encode() + b'\n')
            with self.subTest(line=line), self.assertRaises(p.admission.Denied):
                with f.capture(): pass

    def test_candidate_fragments_cannot_add_an_include_or_module(self):
        f = self.fixture; target = next(iter(f.dynamic))
        for raw in (b'Include "/etc/other.conf"\n', ('LoadModule mpm_event_module "' + MODULE + '"\n').encode()):
            f.write(target, raw); f.fragment_rows[0]['sha256'] = p.digest(raw); f.refresh()
            with self.assertRaises(p.admission.Denied):
                with f.capture(): pass

    def test_declared_modules_must_exactly_match_profile_subset(self):
        f = self.fixture
        f.modules['/usr/lib/apache2/modules/mod_status.so'] = H
        with self.assertRaisesRegex(p.admission.Denied, 'config_closure'):
            with f.capture(): pass
        del f.modules['/usr/lib/apache2/modules/mod_status.so']
        original = Path(f.layout.master).read_bytes()
        f.approve_master(original + original.splitlines(keepends=True)[0])
        with self.assertRaisesRegex(p.admission.Denied, 'config_closure'):
            with f.capture(): pass

    def test_private_key_encoding_hash_template_and_log_directory_are_checked(self):
        f = self.fixture
        original = Path(f.layout.key).read_bytes()
        for raw in (original[:-1], b'C' * 64 + b'\n', b'd' * 64 + b'\n', original + b'\n'):
            f.write(f.layout.key, raw, 0o600)
            with self.assertRaises(p.admission.Denied):
                with f.capture(): pass
        f.write(f.layout.key, original, 0o600)
        raw = Path(f.layout.probe).read_bytes(); f.write(f.layout.probe, raw + b'# changed\n', 0o600)
        with self.assertRaisesRegex(p.admission.Denied, 'probe_template'):
            with f.capture(): pass
        f.write(f.layout.probe, raw, 0o600); Path(f.layout.log_directory).chmod(0o755)
        with self.assertRaisesRegex(p.admission.Denied, 'directory_mode'):
            with f.capture(): pass
        self.assertEqual([], f.probes)

    def test_mode_hardlink_symlink_and_fifo_cannot_replace_config(self):
        f = self.fixture; target = Path(f.layout.master); raw = target.read_bytes()
        target.chmod(0o666)
        with self.assertRaises(p.admission.Denied):
            with f.capture(): pass
        target.chmod(0o644)
        alias = target.with_suffix('.alias'); os.link(target, alias)
        with self.assertRaises(p.admission.Denied):
            with f.capture(): pass
        alias.unlink(); target.rename(alias); target.symlink_to(alias)
        with self.assertRaises(p.admission.Denied):
            with f.capture(): pass
        target.unlink(); os.mkfifo(target, 0o644)
        with self.assertRaises(p.admission.Denied):
            with f.capture(): pass
        target.unlink(); alias.rename(target)

    def test_wrong_owner_group_or_writable_ancestor_refuses(self):
        f = self.fixture; target = os.stat(f.layout.master); original = p.os.fstat
        for field in ('st_uid', 'st_gid'):
            def altered(fd):
                value = original(fd)
                if (value.st_dev, value.st_ino) == (target.st_dev, target.st_ino):
                    attributes = {n: getattr(value, n) for n in dir(value) if n.startswith('st_')}
                    attributes[field] += 1
                    return types.SimpleNamespace(**attributes)
                return value
            with mock.patch.object(p.os, 'fstat', side_effect=altered), self.assertRaises(p.admission.Denied):
                with f.capture(): pass
        Path(f.layout.root).chmod(0o777)
        with self.assertRaises(p.admission.Denied):
            with f.capture(): pass

    def test_inputs_are_copied_before_filesystem_callbacks(self):
        f = self.fixture; process = f.process.copy(); original = f.files.open
        @contextlib.contextmanager
        def changed(target, mode):
            f.process.clear(); f.configuration.clear(); f.fragment_rows.clear(); f.modules.clear()
            with original(target, mode) as held: yield held
        f.files.open = changed
        with f.capture() as captured: captured.observe(9, H)
        self.assertEqual(process, captured.scope['facts'])

    def test_kernel_environment_encoding_and_foreign_mount_namespace_refuse(self):
        entry = p.Entry(types.SimpleNamespace(directory=123))
        with mock.patch.object(p.listener, 'read_fd', return_value=b'PATH=/usr/bin\0'):
            self.assertEqual(p.digest(b'PATH=/usr/bin\0'), entry.environment())
        for raw in (b'PATH=x', b'PATH=x\0PATH=y\0', b'BAD-NAME=x\0', b'PATH\0'):
            with mock.patch.object(p.listener, 'read_fd', return_value=raw), self.assertRaises(p.admission.Denied):
                entry.environment()
        with mock.patch.object(p.images.Entry, 'context', return_value=(42, 2, 3)), \
                mock.patch.object(p.os, 'stat', return_value=types.SimpleNamespace(st_ino=43)), self.assertRaises(p.admission.Denied):
            entry.context()

    def test_parent_environment_or_namespace_drift_invalidates_capture(self):
        f = self.fixture
        for attribute, changed in [('parent', dataclasses.replace(f.proc.parent, started_ticks=101)),
                                   ('parent', dataclasses.replace(f.proc.parent, namespace_inode=43)),
                                   ('env', 'b' * 64), ('root', (2, 3, 4))]:
            original = getattr(f.proc, attribute)
            with self.subTest(attribute=attribute), self.assertRaises(p.admission.Denied):
                with f.capture() as captured: setattr(f.proc, attribute, changed)
            with self.assertRaises(p.admission.Denied): _ = captured.scope
            setattr(f.proc, attribute, original)

    def test_argv_environment_and_missing_file_refuse_before_probe(self):
        f = self.fixture; original = f.process['argv_sha256']; f.process['argv_sha256'] = H
        with self.assertRaises(p.admission.Denied):
            with f.capture(): pass
        self.assertEqual([], f.proc.calls)
        f.process['argv_sha256'] = original; f.proc.env = 'b' * 64
        with self.assertRaises(p.admission.Denied):
            with f.capture(): pass
        f.proc.env = f.environment_sha256; Path(f.layout.selector).unlink()
        with self.assertRaises(p.admission.Denied):
            with f.capture(): pass
        self.assertEqual([], f.probes)

    def test_expired_or_rebooted_capture_refuses_before_probe(self):
        f = self.fixture
        for attribute, value in [('now', 100 + p.admission.LEASE_NS), ('boot', 'reboot')]:
            original = getattr(f.clock, attribute)
            with self.assertRaises(p.admission.Denied):
                with f.capture() as captured:
                    setattr(f.clock, attribute, value)
                    captured.observe(9, H)
            with self.assertRaises(p.admission.Denied): _ = captured.scope
            setattr(f.clock, attribute, original)
        self.assertEqual([], f.probes)

    def test_different_probe_generation_manifest_and_out_of_window_reuse_refuse(self):
        f = self.fixture
        with f.capture() as captured:
            for number, manifest in ((8, H), (9, 'b' * 64), (True, H)):
                with self.assertRaises(p.admission.Denied): captured.observe(number, manifest)
        self.assertEqual([], f.probes)
        with self.assertRaises(p.admission.Denied): captured.observe(9, H)

    def test_limits_and_untrusted_paths_are_not_relaxed_by_approval(self):
        f = self.fixture
        for setting in ('MAX_FILE', 'MAX_TOTAL'):
            with mock.patch.object(p, setting, 1), self.assertRaises(p.admission.Denied):
                with f.capture(): pass
        for target in ('/etc/other.conf', f.layout.root + '/../bad.conf', f.layout.selector):
            configuration = copy.deepcopy(f.configuration); configuration['files'][target] = H
            with self.assertRaises(p.admission.Denied): p.policy(configuration, f.layout)

    def test_direct_cli_is_unavailable(self):
        result = subprocess.run([sys.executable, p.__file__], capture_output=True, timeout=5)
        self.assertEqual((78, b'', b''), (result.returncode, result.stdout, result.stderr))


@contextlib.contextmanager
def apache_fixture():
    names = ('mpm_event', 'authz_core', 'status')
    if (sys.platform != 'linux' or not Path(p.apache.APACHE).is_file()
            or not all(Path(p.images.MODULE_ROOT + 'mod_' + n + '.so').is_file() for n in names)):
        if REQUIRE_TOOLS: raise AssertionError('Distribution Apache and fixture modules required')
        raise unittest.SkipTest('Distribution Apache and fixture modules required')
    if os.geteuid() == 0: raise AssertionError('Run owned Apache fixture unprivileged')
    f = Fixture()
    try:
        with socket.socket() as reserved:
            reserved.bind(('127.0.0.1', 0)); port = reserved.getsockname()[1]
        account = pwd.getpwuid(os.getuid()); group = grp.getgrgid(account.pw_gid).gr_name
        f.modules = {p.images.MODULE_ROOT + 'mod_' + n + '.so': p.digest(Path(p.images.MODULE_ROOT + 'mod_' + n + '.so').read_bytes()) for n in names}
        raw = (f'ServerRoot "{f.base}"\nDefaultRuntimeDir "{f.base}"\nServerName localhost\n'
               f'PidFile "{f.base}/apache.pid"\nErrorLog "{f.base}/apache-error.log"\n'
               f'User {account.pw_name}\nGroup {group}\n'
               + ''.join(f'LoadModule {name}_module "{p.images.MODULE_ROOT}mod_{name}.so"\n' for name in names)
               + 'ExtendedStatus Off\nStartServers 1\nServerLimit 1\nThreadsPerChild 2\nMinSpareThreads 1\nMaxSpareThreads 2\nMaxRequestWorkers 2\n'
               + f'Include "{f.layout.selector}"\nInclude "{f.layout.probe}"\n')
        f.approve_master(raw.encode()); f.write_probe(port); f.configuration['probe_port'] = port
        with (f.base / 'stderr.log').open('wb') as errors:
            child = subprocess.Popen([p.apache.APACHE, '-f', f.layout.master, '-DFOREGROUND'],
                                     env=f.environment, stdout=errors, stderr=errors)
            try:
                deadline = time.monotonic() + 5
                while not (f.base / 'apache.pid').exists():
                    if child.poll() is not None: raise AssertionError((f.base / 'stderr.log').read_text())
                    if time.monotonic() > deadline: raise AssertionError('Owned Apache did not start')
                    time.sleep(.02)
                with p.LinuxProc().open(child.pid) as entry: parent = entry.process()
                f.parent = parent
                f.process = {k: getattr(parent, k) for k in ('pid', 'started_ticks', 'uid', 'executable_sha256', 'argv_sha256')}
                f.refresh(); f.collector = p.ProcessObservation(files=f.files, layout=f.layout)
                yield f
            finally:
                if child.poll() is None:
                    child.terminate()
                    try: child.wait(timeout=3)
                    except subprocess.TimeoutExpired: child.kill(); child.wait(timeout=3)
    finally:
        f.close()


class ActualApacheTests(unittest.TestCase):
    def test_actual_parent_environment_config_closure_and_private_cohort_share_capture(self):
        with apache_fixture() as f:
            with f.capture() as captured:
                measured = cohort.CohortObservation(captured).observe(
                    captured.identity, 9, H, dict(generation=0, mpm_generation=0, workers=[], renewal=False), 0)
                self.assertEqual(9, measured['cohort']['facts']['generation'])
                with p.images.LinuxProc().open(f.process['pid']) as entry: view = entry.maps()
                # Locally observed dependency pins for this owned fixture only;
                # these are not an independent production image approval.
                paths = {row.path for row in view if row.inode and row.permissions[2] == 'x'} | set(f.modules)
                image_pins = {path: p.digest(Path(path).read_bytes()) for path in paths}
                self.assertEqual(f.modules, p.images.ModuleObservation().observe(
                    captured.identity, f.modules, image_pins)['facts']['modules'])
                expected = [dict(address='127.0.0.1', port=f.configuration['probe_port'], protocol='http',
                                 namespace_inode=f.parent.namespace_inode, owner_pid=f.parent.pid,
                                 owner_started_ticks=f.parent.started_ticks)]
                self.assertEqual(expected, p.listener.ListenerObservation().observe(captured.identity, expected)['facts'])
            self.assertEqual(f.process, captured.scope['facts'])
            self.assertNotIn(f.key, json.dumps(captured.scope))
            with self.assertRaises(p.admission.Denied): _ = captured.identity

    def test_actual_loaded_parent_cannot_validate_changed_current_config_after_probe(self):
        with apache_fixture() as f:
            with self.assertRaises(p.admission.Denied):
                with f.capture() as captured:
                    captured.observe(9, H)
                    Path(f.layout.master).write_bytes(Path(f.layout.master).read_bytes() + b'# changed after probe\n')
            with self.assertRaises(p.admission.Denied): _ = captured.scope


class ProfileTests(unittest.TestCase):
    """Protected-byte reader/collector seams; no independent profile approval."""
    def setUp(self):
        import FrontendServingV2Test as fixture
        self.v = fixture.v
        self.data = copy.deepcopy(fixture.fixture())
        self.frame = fixture.Source(self.data).collect()
        self.raws = self.data['acceptance'], self.data['plan']
        self.clock = fixture.Clock()
        self.reads, self.collected = [], []
        self.approval = types.SimpleNamespace(inputs=lambda: self.raws)
        @contextlib.contextmanager
        def capture(process, configuration, generation, fragments, manifest, modules, candidate):
            self.collected.append(dict(process=process, configuration=configuration, generation=generation,
                                       fragments=fragments, manifest=manifest, modules=modules, candidate=candidate))
            result = p.Capture(lambda: None, lambda *args: None, process.copy())
            start = self.clock.now
            try:
                yield result
                result._scope = start, self.clock.now
            finally:
                result._active = False
        self.observer = self.v.ProfileProcessObservation(self.approval, types.SimpleNamespace(capture=capture), self.clock)

    def test_default_refuses_before_clock_reader_or_collector_access(self):
        clock, collector = mock.Mock(), mock.Mock()
        with self.assertRaises(p.admission.Denied):
            with self.v.ProfileProcessObservation(collector=collector, clock=clock).capture(*self.raws, self.frame): pass
        clock.sample.assert_not_called(); collector.capture.assert_not_called()

    def test_frame_derived_configuration_and_both_policy_reads_are_inside_scope(self):
        start = self.clock.now
        def inputs():
            self.reads.append(self.raws); self.clock.now += 10
            return self.raws
        self.approval.inputs = inputs
        with self.observer.capture(*self.raws, self.frame) as captured:
            with self.assertRaises(p.admission.Denied): _ = captured.scope
        self.assertEqual(2, len(self.reads)); self.assertEqual(1, len(self.collected))
        row = self.collected[0]
        self.assertEqual(self.v.decode(self.frame.manifest)['candidate_sha256'], row['candidate'])
        self.assertEqual(self.v.digest(self.frame.manifest), row['manifest'])
        self.assertEqual(p.configuration_digest(row['configuration'], row['generation'], row['fragments'], row['manifest']),
                         captured.scope['facts']['config_sha256'])
        self.assertEqual((start, start + 20), (captured.scope['started_ns'], captured.scope['completed_ns']))

    def test_changed_protected_approval_invalidates_completed_inner_scope(self):
        with self.assertRaises(p.admission.Denied):
            with self.observer.capture(*self.raws, self.frame) as captured:
                self.approval.inputs = lambda: (b'{}', self.raws[1])
        with self.assertRaises(p.admission.Denied): _ = captured.scope
        self.assertEqual(1, len(self.collected))

    def test_scope_stays_unavailable_during_final_protected_policy_read(self):
        captures = []
        def inputs():
            if captures:
                with self.assertRaises(p.admission.Denied): _ = captures[0].scope
            return self.raws
        self.approval.inputs = inputs
        with self.observer.capture(*self.raws, self.frame) as captured:
            captures.append(captured)
        self.assertEqual(9, self.collected[0]['generation'])
        self.assertIn('config_sha256', captured.scope['facts'])

    def test_mismatched_supplied_policy_boot_or_candidate_refuses_before_collection(self):
        with self.assertRaises(p.admission.Denied):
            with self.observer.capture(b'{}', self.raws[1], self.frame): pass
        self.clock.boot = '22222222-2222-4222-8222-222222222222'
        with self.assertRaises(p.admission.Denied):
            with self.observer.capture(*self.raws, self.frame): pass
        self.clock.boot = BOOT
        with self.assertRaises(p.admission.Denied):
            with self.observer.capture(*self.raws, dataclasses.replace(self.frame, candidate=b'{}')): pass
        self.assertEqual([], self.collected)

    def test_outer_expiry_or_body_failure_invalidates_scope(self):
        with self.assertRaises(p.admission.Denied):
            with self.observer.capture(*self.raws, self.frame) as captured:
                self.clock.now += p.admission.LEASE_NS
        with self.assertRaises(p.admission.Denied): _ = captured.scope
        with self.assertRaisesRegex(RuntimeError, 'fixture'):
            with self.observer.capture(*self.raws, self.frame) as captured:
                raise RuntimeError('fixture failed')
        with self.assertRaises(p.admission.Denied): _ = captured.scope

    def test_changed_inner_facts_cannot_escape_outer_profile_check(self):
        with self.assertRaises(p.admission.Denied):
            with self.observer.capture(*self.raws, self.frame) as captured:
                captured._process['config_sha256'] = H
        with self.assertRaises(p.admission.Denied): _ = captured.scope

    def test_version4_configuration_policy_is_mandatory_and_static(self):
        v = self.v
        edits = [lambda plan: plan.pop('apache_configuration'),
                 lambda plan: plan.update(version=3),
                 lambda plan: plan['apache_configuration'].update(extra=True),
                 lambda plan: plan['apache_configuration'].update(files={}),
                 lambda plan: plan['apache_configuration'].update(cohort_key_sha256='$key'),
                 lambda plan: plan['apache_configuration'].update(environment_sha256=True),
                 lambda plan: plan['apache_configuration'].update(worker_uid=True),
                 lambda plan: plan['apache_configuration'].update(probe_port=True),
                 lambda plan: plan['apache_configuration']['files'].update({p.LAYOUT.selector: H})]
        for edit in edits:
            plan = v.decode(self.raws[1]); edit(plan); raw = v.canonical(plan)
            acceptance = v.decode(self.raws[0]); acceptance['profile_sha256'] = v.digest(raw)
            with self.subTest(edit=edit), self.assertRaises(p.admission.Denied):
                v.profile(v.Snapshot(v.canonical(acceptance), raw, b'', b'', b'', b''))


if __name__ == '__main__':
    unittest.main()
