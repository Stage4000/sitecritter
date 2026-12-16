"""Prove minimal final-5xx evidence on two isolated Apache fixture sites."""

import argparse
import grp
import http.client
import os
from pathlib import Path
import pwd
import re
import shutil
import socket
import subprocess
import tempfile
import time
import unittest

MODULES = Path('/usr/lib/apache2/modules')
SOURCES = ('fixture-alpha', 'fixture-beta')
EVENT = re.compile(rb'(fixture-alpha|fixture-beta) ([0-9]{1,12}) (5[0-9]{2})')
MARKER = 'fixture-private-request-marker'
REQUIRE_TOOLS = False


def observe(sink):
    """Read the synthetic sink only; invalid evidence is not an empty result."""
    try:
        if sink.stat().st_mode & 0o077:
            return None
        with sink.open('rb') as stream:
            raw = stream.read(4097)
    except OSError:
        return None
    if len(raw) > 4096 or (raw and not raw.endswith(b'\n')):
        return None
    rows = []
    for row in raw.splitlines():
        match = EVENT.fullmatch(row)
        if match is None:
            return None
        source, epoch, status = match.groups()
        rows.append((source.decode('ascii'), int(epoch), int(status)))
    return rows


class HostedErrorSignalTest(unittest.TestCase):
    def test_two_named_sites_preserve_only_configured_source_time_and_final_5xx(self):
        apache = shutil.which('apache2')
        modules = ('mpm_event', 'authz_core', 'alias')
        if not apache or not all((MODULES / f'mod_{m}.so').is_file() for m in modules):
            if REQUIRE_TOOLS:
                self.fail('Packaged Debian/Ubuntu Apache modules are required.')
            self.skipTest('Packaged Debian/Ubuntu Apache modules are unavailable.')
        if os.getuid() == 0 or os.getuid() != os.geteuid():
            self.fail('Run the disposable fixture as a normal unprivileged user.')

        with tempfile.TemporaryDirectory(prefix='sc-hosted-error-signal-') as tmp:
            root = Path(tmp)
            public = root / 'www'
            public.mkdir()
            (public / 'ok.txt').write_text('fixture ready\n', encoding='ascii')
            sink = root / 'events.log'
            sink.touch(mode=0o600)
            self.assertEqual([], observe(sink))
            with socket.socket() as probe:
                probe.bind(('127.0.0.1', 0))
                port = probe.getsockname()[1]
            conf = root / 'httpd.conf'
            config = [
                f'ServerRoot "{root}"',
                'ServerName unmatched.invalid',
                f'PidFile "{root}/httpd.pid"',
                f'Listen 127.0.0.1:{port}',
                f'ErrorLog "{os.devnull}"',
                f'User {pwd.getpwuid(os.getuid()).pw_name}',
                f'Group {grp.getgrgid(os.getgid()).gr_name}',
                f'DocumentRoot "{public}"',
                f'<Directory "{public}">',
                '  Require all granted',
                '</Directory>',
            ]
            config.extend(f'LoadModule {m}_module "{MODULES}/mod_{m}.so"' for m in modules)
            config.extend([
                f'<VirtualHost 127.0.0.1:{port}>',
                '  ServerName unmatched.invalid',
                '  Redirect 503 /failure',
                '</VirtualHost>',
            ])
            for source in SOURCES:
                config.extend([
                    f'<VirtualHost 127.0.0.1:{port}>',
                    f'  ServerName {source}.invalid',
                    '  Redirect 503 /failure',
                    f'  CustomLog "{sink}" "{source} %{{sec}}t %>s" "expr=%{{REQUEST_STATUS}} =~ m#^5[0-9]{{2}}$#"',
                    '</VirtualHost>',
                ])
            conf.write_text('\n'.join(config) + '\n', encoding='ascii')
            env = {'PATH': '/usr/sbin:/usr/bin', 'LC_ALL': 'C'}
            args = [apache, '-f', str(conf)]
            subprocess.run(args + ['-t'], check=True, env=env, timeout=5)

            def request(host, path):
                conn = http.client.HTTPConnection('127.0.0.1', port, timeout=2)
                try:
                    conn.request('GET', path, headers={'Host': host, 'User-Agent': MARKER})
                    response = conn.getresponse()
                    response.read()
                    return response.status
                finally:
                    conn.close()

            with (root / 'startup.log').open('wb') as startup:
                process = subprocess.Popen(args + ['-X'], stdout=startup, stderr=startup, env=env)
                try:
                    deadline = time.monotonic() + 5
                    while True:
                        self.assertIsNone(process.poll(), 'Disposable Apache exited.')
                        try:
                            if (root / 'httpd.pid').read_text().strip() == str(process.pid):
                                self.assertEqual(200, request('fixture-alpha.invalid', '/ok.txt'))
                                break
                        except (FileNotFoundError, ConnectionRefusedError):
                            pass
                        self.assertLess(time.monotonic(), deadline, 'Disposable Apache did not start.')
                        time.sleep(0.05)
                    before = int(time.time())
                    cases = [
                        ('fixture-alpha.invalid', '/failure', 503),
                        ('fixture-beta.invalid', '/ok.txt', 200),
                        ('fixture-beta.invalid', '/failure', 503),
                        ('unmapped.invalid', '/failure', 503),
                    ]
                    for host, path, status in cases:
                        self.assertEqual(status, request(host, path + '?' + MARKER))
                    after = int(time.time())
                finally:
                    if process.poll() is None:
                        process.terminate()
                        try:
                            process.wait(timeout=5)
                        except subprocess.TimeoutExpired:
                            process.kill()
                            process.wait(timeout=2)

            rows = observe(sink)
            self.assertIsNotNone(rows)
            self.assertEqual([('fixture-alpha', 503), ('fixture-beta', 503)],
                             [(source, status) for source, _, status in rows])
            self.assertTrue(all(before <= epoch <= after for _, epoch, _ in rows))
            self.assertNotIn(MARKER.encode('ascii'), sink.read_bytes())
            self.assertNotIn(b'/failure', sink.read_bytes())
            sink.chmod(0o644)
            self.assertIsNone(observe(sink))
            sink.unlink()
            self.assertIsNone(observe(sink))


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--require-tools', action='store_true')
    options, rest = parser.parse_known_args()
    REQUIRE_TOOLS = options.require_tools
    unittest.main(argv=[__file__, *rest])
