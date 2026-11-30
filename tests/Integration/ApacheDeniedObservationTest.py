"""Use only an unprivileged disposable Apache and private temporary files."""

import argparse
import contextlib
import hashlib
import os
from pathlib import Path
import signal
import socket
import subprocess
import sys
import tempfile
import time
import unittest

sys.dont_write_bytecode = True
sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'native'))
import apache_denied_observation as observation


FIRST = hashlib.sha256(b'first immutable manifest').hexdigest()
SECOND = hashlib.sha256(b'second immutable manifest').hexdigest()
MODULE_ROOT = Path('/usr/lib/apache2/modules')
MODULES = ('mpm_event', 'authz_core')
ENV = {'PATH': '/usr/sbin:/usr/bin', 'LC_ALL': 'C'}
REQUIRE_TOOLS = False


class DeniedProbeConfigurationTest(unittest.TestCase):
    def test_permanently_held_probe_is_loopback_and_refuses_untrusted_fields(self):
        raw = observation.render_probe_vhost(8041, '/run/frontend/apache-probe.log', 3, FIRST)
        self.assertIn(b'Listen 127.0.0.1:8041\n', raw)
        self.assertIn(b'Require all denied\n', raw)
        self.assertIn(f'%P %>s %U 3 {FIRST}'.encode(), raw)
        for values in [
            (80, '/run/frontend/apache-probe.log', 3, FIRST),
            (8041, '/run/../frontend/apache-probe.log', 3, FIRST),
            (8041, '/run/frontend/injected"/apache-probe.log', 3, FIRST),
            (8041, '/run/frontend/apache-probe.log', True, FIRST),
            (8041, '/run/frontend/apache-probe.log', 3, FIRST + '\n'),
        ]:
            with self.subTest(values=values), self.assertRaises(observation.ObservationRefused):
                observation.render_probe_vhost(*values)


class RealApacheObservationTest(unittest.TestCase):
    def wait_observed(self, observer, process, generation, digest):
        deadline = time.monotonic() + 7
        last_error = None
        while time.monotonic() < deadline:
            self.assertIsNone(process.poll(), 'temporary Apache exited')
            try:
                return observer.observe(generation, digest)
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
        self.assertNotEqual(0, os.geteuid(), 'run the disposable Apache test without root')
        import grp
        import pwd

        with tempfile.TemporaryDirectory(prefix='sitecritter-apache-observation-') as directory:
            with socket.socket() as reserved:
                reserved.bind(('127.0.0.1', 0))
                port = reserved.getsockname()[1]
            root = Path(directory)
            log = root / observation.LOG
            log.touch(mode=0o600, exist_ok=False)
            probe = root / 'probe.conf'
            config = root / 'apache.conf'
            user = pwd.getpwuid(os.getuid()).pw_name
            group = grp.getgrgid(os.getgid()).gr_name
            config.write_text(
                f'ServerRoot "{root}"\n'
                f'DefaultRuntimeDir "{root}"\n'
                'ServerName localhost\n'
                f'PidFile "{root}/apache.pid"\n'
                f'ErrorLog "{root}/apache-error.log"\n'
                f'DocumentRoot "{root}"\n'
                f'User {user}\nGroup {group}\n'
                + ''.join(f'LoadModule {name}_module "{MODULE_ROOT}/mod_{name}.so"\n' for name in MODULES)
                + f'Include "{probe}"\n',
                encoding='ascii',
            )
            probe.write_bytes(observation.render_probe_vhost(port, str(log), 1, FIRST))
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
                    observation.Observer(port, log_dir, process.pid, os.getuid(), str(probe), owner=os.getuid())
                observer = observation.Observer(port, log_dir, process.pid, os.getuid(), str(config), owner=os.getuid())
                first = self.wait_observed(observer, process, 1, FIRST)
                self.assertNotEqual(first.pid, process.pid)
                with self.assertRaisesRegex(observation.ObservationRefused, 'generation_mismatch'):
                    observer.observe(1, SECOND)

                staged = root / 'probe.pending'
                staged.write_bytes(observation.render_probe_vhost(port, str(log), 2, SECOND))
                staged.replace(probe)
                subprocess.run(argv + ['-t'], check=True, timeout=5, env=ENV)
                with self.assertRaisesRegex(observation.ObservationRefused, 'generation_mismatch'):
                    observer.observe(2, SECOND)
                self.assertEqual(observer.observe(1, FIRST).generation, 1)

                process.send_signal(signal.SIGUSR1)
                second = self.wait_observed(observer, process, 2, SECOND)
                self.assertNotEqual((second.pid, second.started), (first.pid, first.started))
                with self.assertRaisesRegex(observation.ObservationRefused, 'generation_mismatch'):
                    observer.observe(1, FIRST)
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
