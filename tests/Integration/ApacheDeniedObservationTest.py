"""Use only an unprivileged disposable Apache and private temporary files."""

import argparse
import contextlib
import dataclasses
import hashlib
import http.server
import os
from pathlib import Path
import secrets
import signal
import socket
import subprocess
import sys
import tempfile
import threading
import time
from types import SimpleNamespace
import unittest
from unittest import mock

sys.dont_write_bytecode = True
sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'native'))
import apache_denied_observation as observation
import frontend_listener_observation as listener_observation
import frontend_cohort_observation as cohort_observation


FIRST = hashlib.sha256(b'first immutable manifest').hexdigest()
SECOND = hashlib.sha256(b'second immutable manifest').hexdigest()
MODULE_ROOT = Path('/usr/lib/apache2/modules')
MODULES = ('mpm_event', 'authz_core', 'status', 'proxy', 'proxy_http')
ENV = {'PATH': '/usr/sbin:/usr/bin', 'LC_ALL': 'C'}
REQUIRE_TOOLS = False


@contextlib.contextmanager
def paused_response():
    serving = threading.Event()
    release = threading.Event()

    class Handler(http.server.BaseHTTPRequestHandler):
        def do_GET(self):
            serving.set()
            if not release.wait(timeout=20):
                self.send_error(504)
                return
            self.send_response(204)
            self.end_headers()

        def log_message(self, format, *arguments):
            pass

    with http.server.HTTPServer(('127.0.0.1', 0), Handler) as backend:
        thread = threading.Thread(target=backend.serve_forever, daemon=True)
        thread.start()
        try:
            yield backend.server_port, serving, release
        finally:
            release.set()
            backend.shutdown()
            thread.join(timeout=3)


class DeniedProbeConfigurationTest(unittest.TestCase):
    def test_permanently_held_probe_is_loopback_and_refuses_untrusted_fields(self):
        raw = observation.render_probe_vhost(8041, '/run/frontend/apache-probe.log', 3, FIRST)
        self.assertIn(b'Listen 127.0.0.1:8041\n', raw)
        self.assertIn(b'Require all denied\n', raw)
        self.assertNotIn(b'SetHandler server-status\n', raw)
        self.assertIn(f'%P %>s %U 3 {FIRST}'.encode(), raw)
        for values in [
            (0, '/run/frontend/apache-probe.log', 3, FIRST),
            (65536, '/run/frontend/apache-probe.log', 3, FIRST),
            (8041, '/run/../frontend/apache-probe.log', 3, FIRST),
            (8041, '/run/frontend/injected"/apache-probe.log', 3, FIRST),
            (8041, '/run/frontend/apache-probe.log', True, FIRST),
            (8041, '/run/frontend/apache-probe.log', 3, FIRST + '\n'),
        ]:
            with self.subTest(values=values), self.assertRaises(observation.ObservationRefused):
                observation.render_probe_vhost(*values)

    def test_drain_checks_parent_reload_edge_and_retained_process_identity(self):
        parent = ('123', 22, 700)
        prior = observation.Worker(100, 900, False, False)
        serving = observation.Worker(101, 1000, False, False)
        old = dataclasses.replace(prior, old=True, stopping=True)
        before = observation.Cohort(parent, observation.DeniedWorker(1, FIRST, 100, 900), 0, (prior,))
        after = observation.Cohort(parent, observation.DeniedWorker(2, SECOND, 101, 1000), 1, (old, serving))
        self.assertEqual((old,), observation.retained_workers(before, after))
        with self.assertRaisesRegex(observation.ObservationRefused, 'cohort_transition'):
            observation.retained_workers(before, dataclasses.replace(after, parent=('124', 22, 700)))
        with self.assertRaisesRegex(observation.ObservationRefused, 'cohort_transition'):
            observation.retained_workers(before, dataclasses.replace(after, mpm_generation=2))
        with self.assertRaisesRegex(observation.ObservationRefused, 'cohort_reclassified'):
            observation.retained_workers(before, dataclasses.replace(after, workers=(prior, serving)))
        drained = dataclasses.replace(after, workers=(serving,))
        self.assertEqual((), observation.retained_workers(before, drained))
        observer = SimpleNamespace(boot_id=parent[0], parent=parent[1], parent_identity=(0, parent[2]), check_parent=lambda: None)
        with mock.patch.object(observation, 'process_stat', return_value=('S', parent[1], prior.started)):
            with self.assertRaisesRegex(observation.ObservationRefused, 'worker_still_present'):
                observation.Observer.corroborate_drain(observer, before, drained, after)
        with mock.patch.object(observation, 'process_stat', side_effect=FileNotFoundError):
            self.assertEqual((), observation.Observer.corroborate_drain(observer, before, drained, after))

    def test_authenticated_probe_refuses_before_connect_on_unprotected_endpoint(self):
        observer = object.__new__(observation.Observer)
        observer.owner, observer.parent, observer.port = 0, 321, 8041
        observer.check_parent = mock.Mock()
        namespace = SimpleNamespace(st_dev=3, st_ino=101)
        different = SimpleNamespace(st_dev=3, st_ino=102)
        cases = [
            ([namespace, different], 9000, 'network_namespace'),
            ([namespace, namespace], 8041, 'unprotected_port'),
            ([namespace, namespace], 65536, 'unprotected_port'),
            ([namespace, namespace], OSError('cannot read floor'), 'endpoint_policy'),
            ([namespace, namespace, different], 9000, 'network_namespace'),
        ]
        for namespaces, floor, error in cases:
            with self.subTest(error=error), mock.patch.object(observation.os, 'stat', side_effect=namespaces), \
                    mock.patch.object(observation, 'unprivileged_port_floor',
                                      return_value=floor, side_effect=floor if isinstance(floor, OSError) else None), \
                    mock.patch.object(observation.socket, 'create_connection') as connect:
                with self.assertRaisesRegex(observation.ObservationRefused, error):
                    observer.request(observation.COHORT_PATH + 'a' * 32, time.monotonic() + 2, 'f' * 64)
                connect.assert_not_called()

    def test_authenticated_probe_rechecks_port_floor_after_connect_before_sending(self):
        observer = object.__new__(observation.Observer)
        observer.owner, observer.parent, observer.port = 0, 321, 8041
        observer.check_parent = mock.Mock()
        namespace = SimpleNamespace(st_dev=3, st_ino=101)
        with mock.patch.object(observation.os, 'stat', return_value=namespace), \
                mock.patch.object(observation, 'unprivileged_port_floor', side_effect=[9000, 1024]), \
                mock.patch.object(observation.socket, 'create_connection') as connect:
            with self.assertRaisesRegex(observation.ObservationRefused, 'unprotected_port'):
                observer.request(observation.COHORT_PATH + 'a' * 32, time.monotonic() + 2, 'f' * 64)
            connect.assert_called_once()
            connect.return_value.__enter__.return_value.sendall.assert_not_called()

    def test_ephemeral_port_fixture_requires_same_real_effective_and_worker_uid(self):
        observer = object.__new__(observation.Observer)
        observer.owner = observer.worker_uid = 900
        observer.check_parent = mock.Mock()
        with mock.patch.object(observation.os, 'getuid', return_value=900, create=True), \
                mock.patch.object(observation.os, 'geteuid', return_value=900, create=True) as effective, \
                mock.patch.object(observation, 'unprivileged_port_floor') as floor:
            observer.check_cohort_endpoint()
            effective.return_value = 0
            with self.assertRaisesRegex(observation.ObservationRefused, 'fixture_identity'):
                observer.check_cohort_endpoint()
            effective.return_value = 900
            observer.worker_uid = 901
            with self.assertRaisesRegex(observation.ObservationRefused, 'fixture_identity'):
                observer.check_cohort_endpoint()
            floor.assert_not_called()

    def test_unprivileged_port_floor_uses_bounded_canonical_proc_value(self):
        with mock.patch('builtins.open', mock.mock_open(read_data=b'16000\n')) as proc:
            self.assertEqual(16000, observation.unprivileged_port_floor())
            proc.assert_called_once_with(observation.PORT_FLOOR, 'rb')
            proc.return_value.read.assert_called_once_with(8)
        with mock.patch('builtins.open', mock.mock_open(read_data=b'16000 0\n')):
            with self.assertRaisesRegex(observation.ObservationRefused, 'port_floor'):
                observation.unprivileged_port_floor()


class RealApacheObservationTest(unittest.TestCase):
    def wait_observed(self, observe, process, check=lambda result: True):
        deadline = time.monotonic() + 7
        last_error = None
        while time.monotonic() < deadline:
            self.assertIsNone(process.poll(), 'temporary Apache exited')
            try:
                result = observe()
                if check(result):
                    return result
            except observation.ObservationRefused as error:
                last_error = error
            time.sleep(0.05)
        raise AssertionError('Apache did not serve the expected denied generation') from last_error

    def test_live_worker_marker_changes_only_on_reload(self):
        if (sys.platform != 'linux' or not Path(observation.APACHE).is_file()
                or not all((MODULE_ROOT / f'mod_{name}.so').is_file() for name in MODULES)):
            if REQUIRE_TOOLS:
                self.fail('requires the Linux distribution Apache package')
            self.skipTest('requires the Linux distribution Apache package')
        privileged = os.geteuid() == 0
        if privileged:
            self.assertEqual(os.getenv('SITECRITTER_APACHE_COHORT_DISPOSABLE'), '1',
                             'protected test requires an explicit disposable root guest')
            self.assertGreater(observation.unprivileged_port_floor(), 990)
        import grp
        import pwd

        with tempfile.TemporaryDirectory(prefix='sitecritter-apache-observation-') as directory, \
                tempfile.TemporaryDirectory(prefix='sitecritter-apache-document-root-') as document, \
                paused_response() as paused:
            backend_port, backend_serving, release = paused
            with socket.socket() as reserved, socket.socket() as paused_listener:
                reserved.bind(('127.0.0.1', 990 if privileged else 0))
                port = reserved.getsockname()[1]
                paused_listener.bind(('127.0.0.1', 0))
                paused_port = paused_listener.getsockname()[1]
            root = Path(directory)
            log = root / observation.LOG
            log.touch(mode=0o600, exist_ok=False)
            probe = root / 'probe.conf'
            config = root / 'apache.conf'
            cohort_key = secrets.token_hex(32)
            Path(document).chmod(0o755)
            account = pwd.getpwnam('www-data') if privileged else pwd.getpwuid(os.getuid())
            user = account.pw_name
            group = grp.getgrgid(account.pw_gid).gr_name
            config.write_text(
                f'ServerRoot "{root}"\n'
                f'DefaultRuntimeDir "{root}"\n'
                'ServerName localhost\n'
                f'PidFile "{root}/apache.pid"\n'
                f'ErrorLog "{root}/apache-error.log"\n'
                f'DocumentRoot "{document}"\n'
                f'User {user}\nGroup {group}\n'
                + ''.join(f'LoadModule {name}_module "{MODULE_ROOT}/mod_{name}.so"\n' for name in MODULES)
                + 'ExtendedStatus Off\nStartServers 1\nServerLimit 4\nThreadsPerChild 4\n'
                + 'MinSpareThreads 1\nMaxSpareThreads 8\nMaxRequestWorkers 8\n'
                + f'Listen 127.0.0.1:{paused_port}\n<VirtualHost 127.0.0.1:{paused_port}>\n'
                + '    ServerName apache-drain-test.invalid\n    ProxyRequests Off\n'
                + f'    ProxyPass /hold http://127.0.0.1:{backend_port}/hold timeout=20\n</VirtualHost>\n'
                + f'Include "{probe}"\n',
                encoding='ascii',
            )
            probe.write_bytes(observation.render_probe_vhost(port, str(log), 1, FIRST, cohort_key=cohort_key))
            argv = [observation.APACHE, '-f', str(config)]
            subprocess.run(argv + ['-t'], check=True, timeout=5, env=ENV)
            with contextlib.ExitStack() as cleanup:
                log_dir = os.open(root, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW)
                cleanup.callback(os.close, log_dir)
                process = subprocess.Popen(argv + ['-DFOREGROUND'], env=ENV)

                def stop():
                    if process.poll() is None:
                        process.terminate()
                        try:
                            process.wait(timeout=5)
                        except subprocess.TimeoutExpired:
                            process.kill()
                            process.wait(timeout=5)

                cleanup.callback(stop)
                deadline = time.monotonic() + 5
                while not (root / 'apache.pid').exists():
                    self.assertIsNone(process.poll(), 'temporary Apache exited')
                    self.assertLess(time.monotonic(), deadline)
                    time.sleep(0.05)
                with self.assertRaisesRegex(observation.ObservationRefused, 'parent_changed'):
                    observation.Observer(port, log_dir, process.pid, account.pw_uid, str(probe), owner=os.getuid())
                observer = observation.Observer(port, log_dir, process.pid, account.pw_uid, str(config), owner=os.getuid())
                first = self.wait_observed(lambda: observer.observe(1, FIRST), process)
                self.assertNotEqual(first.pid, process.pid)
                with self.assertRaisesRegex(observation.ObservationRefused, 'generation_mismatch'):
                    observer.observe(1, SECOND)
                with self.assertRaisesRegex(observation.ObservationRefused, 'unexpected_status'):
                    observer.observe_cohort(1, FIRST, '0' * 64)
                previous = self.wait_observed(lambda: observer.observe_cohort(1, FIRST, cohort_key), process)
                self.assertFalse(any(worker.old for worker in previous.workers))
                # Actual Apache master descriptors, independently of the denied
                # worker marker. Both fixture ports are plain HTTP; this is not
                # TLS or complete positive v2 serving acceptance.
                with listener_observation.LinuxProc().open(process.pid) as entry:
                    parent = entry.process()
                parent_facts = {key: getattr(parent, key) for key in
                                ('pid', 'started_ticks', 'uid', 'executable_sha256', 'argv_sha256')}
                parent_facts['config_sha256'] = hashlib.sha256(config.read_bytes()).hexdigest()
                expected_listeners = [dict(address='127.0.0.1', port=number, protocol='http',
                                           namespace_inode=parent.namespace_inode, owner_pid=parent.pid,
                                           owner_started_ticks=parent.started_ticks) for number in sorted((port, paused_port))]
                measured = listener_observation.ListenerObservation().observe(parent_facts, expected_listeners)
                self.assertEqual(expected_listeners, measured['facts'])
                # The v2 component uses the same nonce-correlated private probe,
                # plus repeated kernel parent and prior-worker exit checks.
                collector = cohort_observation.CohortObservation(
                    cohort_observation.ApacheCohortProbe(observer, cohort_key))
                floor = dict(generation=0, mpm_generation=0, workers=[], renewal=False)
                initial_scopes = collector.observe(parent_facts, 1, FIRST, floor, previous.mpm_generation)
                self.assertEqual(previous.mpm_generation, initial_scopes['cohort']['facts']['mpm_generation'])
                self.assertEqual([], initial_scopes['drain']['facts']['remaining_workers'])
                prior = dict(generation=1, mpm_generation=previous.mpm_generation,
                             workers=initial_scopes['cohort']['facts']['workers'], renewal=False)
                renewal = dict(prior, renewal=True)
                self.assertEqual(prior['workers'], collector.observe(
                    parent_facts, 1, FIRST, renewal, previous.mpm_generation)['cohort']['facts']['workers'])

                request = cleanup.enter_context(socket.create_connection(('127.0.0.1', paused_port), timeout=3))
                request.sendall(b'GET /hold HTTP/1.0\r\nHost: apache-drain-test.invalid\r\nConnection: close\r\n\r\n')
                self.assertTrue(backend_serving.wait(timeout=3), 'old Apache worker did not enter the active request')
                self.assertFalse(release.is_set())

                staged = root / 'probe.pending'
                staged.write_bytes(observation.render_probe_vhost(port, str(log), 2, SECOND, cohort_key=cohort_key))
                staged.replace(probe)
                subprocess.run(argv + ['-t'], check=True, timeout=5, env=ENV)
                with self.assertRaisesRegex(observation.ObservationRefused, 'generation_mismatch'):
                    observer.observe(2, SECOND)
                self.assertEqual(observer.observe(1, FIRST).generation, 1)
                with self.assertRaises(cohort_observation.admission.Denied):
                    collector.observe(parent_facts, 2, SECOND, prior, previous.mpm_generation)

                process.send_signal(signal.SIGUSR1)
                second = self.wait_observed(lambda: observer.observe(2, SECOND), process)
                self.assertNotEqual((second.pid, second.started), (first.pid, first.started))
                with self.assertRaisesRegex(observation.ObservationRefused, 'generation_mismatch'):
                    observer.observe(1, FIRST)
                overlapping = self.wait_observed(
                    lambda: observer.observe_cohort(2, SECOND, cohort_key), process,
                    lambda result: any(worker.stopping for worker in observer.corroborate_drain(previous, result)),
                )
                draining = observer.corroborate_drain(previous, overlapping)
                self.assertIn((first.pid, first.started), {(worker.pid, worker.started) for worker in draining})
                with self.assertRaises(cohort_observation.admission.Denied):
                    collector.observe(parent_facts, 2, SECOND, prior, previous.mpm_generation)

                release.set()
                with request.makefile('rb', buffering=512) as response:
                    self.assertRegex(response.readline(512), rb'^HTTP/1\.[01] 204 ')
                drained = self.wait_observed(
                    lambda: observer.observe_cohort(2, SECOND, cohort_key), process,
                    lambda result: not observer.corroborate_drain(previous, result, overlapping),
                )
                self.assertTrue(drained.workers)
                self.assertFalse({worker.pid for worker in draining} & {worker.pid for worker in drained.workers})
                final_scopes = collector.observe(parent_facts, 2, SECOND, prior, previous.mpm_generation)
                self.assertEqual(2, final_scopes['cohort']['facts']['generation'])
                self.assertEqual(previous.mpm_generation + 1, final_scopes['cohort']['facts']['mpm_generation'])
                self.assertEqual(prior['workers'], final_scopes['drain']['facts']['previous_workers'])
                self.assertEqual([], final_scopes['drain']['facts']['remaining_workers'])
                self.assertEqual(expected_listeners, listener_observation.ListenerObservation().observe(
                    parent_facts, expected_listeners)['facts'])

                log.rename(root / 'previous.log')
                log.symlink_to('previous.log')
                with self.assertRaisesRegex(observation.ObservationRefused, 'probe_io'):
                    observer.observe(2, SECOND)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(add_help=False)
    parser.add_argument('--require-tools', action='store_true')
    parsed, remaining = parser.parse_known_args()
    REQUIRE_TOOLS = parsed.require_tools
    unittest.main(argv=[sys.argv[0], *remaining], verbosity=2)
