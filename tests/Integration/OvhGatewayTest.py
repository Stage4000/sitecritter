"""Unprivileged, loopback-only gateway checks. No network or server configuration changes."""
import base64
import http.client
import importlib.util
import os
from pathlib import Path
import shutil
import socket
import ssl
import subprocess
import sys
import tempfile
import time
import unittest

RENDER = Path(__file__).resolve().parents[2] / 'install/ovh-gateway/render.py'
spec = importlib.util.spec_from_file_location('gateway', RENDER)
gateway = importlib.util.module_from_spec(spec)
spec.loader.exec_module(gateway)
LOOPBACK = '127.0.0.1'


def gateway_client_context(cafile=None):
    context = ssl.create_default_context(cafile=cafile)
    context.minimum_version = ssl.TLSVersion.TLSv1_2
    return context


class Bundle(unittest.TestCase):
    def setUp(self):
        work = tempfile.TemporaryDirectory()
        self.addCleanup(work.cleanup)
        self.out = Path(work.name) / 'rendered'
        self.values = dict(public_ip='93.184.216.34', gateway_link='10.87.40.1',
                           office_link='10.87.40.2', output=str(self.out),
                           gateway_public_key=base64.b64encode(b'a' * 32).decode(),
                           office_public_key=base64.b64encode(b'b' * 32).decode())

    def render(self, **changes):
        command = [sys.executable, '-IB', str(RENDER)]
        for name, value in (self.values | changes).items():
            command.extend(['--' + name.replace('_', '-'), value])
        return subprocess.run(command, text=True, capture_output=True, timeout=5)

    def test_gateway_client_requires_modern_tls_and_verified_peer(self):
        context = gateway_client_context()
        self.assertEqual(ssl.TLSVersion.TLSv1_2, context.minimum_version)
        self.assertEqual(ssl.CERT_REQUIRED, context.verify_mode)
        self.assertTrue(context.check_hostname)

    def test_shared_gateway_defaults_to_loopback_only(self):
        result = self.render()
        self.assertEqual(0, result.returncode, result.stderr)
        proxy = (self.out / 'haproxy.cfg').read_text()
        listeners = [row.strip() for row in proxy.splitlines() if row.strip().startswith('bind ')]
        self.assertEqual(['bind 127.0.0.1:18080', 'bind 127.0.0.1:18443'], listeners)
        self.assertNotIn(self.values['public_ip'], proxy)
        self.assertIn('Endpoint = 93.184.216.34:51820', (self.out / 'office.conf').read_text())
        for port in (8080, 8443):
            self.assertIn(f'10.87.40.2:{port} send-proxy-v2', proxy)
        self.assertNotEqual(0, self.render(web_bind='public').returncode)
        self.assertEqual(proxy, (self.out / 'haproxy.cfg').read_text())

    def test_narrow_peer_routes_and_tcp_passthrough(self):
        result = self.render(web_bind='public')
        self.assertEqual(0, result.returncode, result.stderr)
        office = (self.out / 'office.conf').read_text()
        edge = (self.out / 'gateway.conf').read_text()
        proxy = (self.out / 'haproxy.cfg').read_text()
        self.assertIn('AllowedIPs = 10.87.40.1/32\n', office)
        self.assertIn('AllowedIPs = 10.87.40.2/32\n', edge)
        self.assertIn('PersistentKeepalive = 25', office)
        self.assertIn('Endpoint = 93.184.216.34:51820', office)
        self.assertNotIn('ListenPort', office)
        self.assertNotIn('Endpoint', edge)
        self.assertNotIn('0.0.0.0/0', office + edge)
        self.assertNotIn('PrivateKey =', office + edge)
        self.assertEqual(2, proxy.count('send-proxy-v2'))
        self.assertIn('bind 93.184.216.34:80', proxy)
        self.assertIn('bind 93.184.216.34:443', proxy)
        self.assertIn('10.87.40.2:8443', proxy)
        self.assertNotEqual(0, self.render().returncode)
        self.assertEqual(proxy, (self.out / 'haproxy.cfg').read_text())

    def test_refuse_invalid_targets_before_writing(self):
        for invalid in [dict(public_ip=ip) for ip in ('127.0.0.1', '192.0.2.2', '100.64.0.1',
                                                     '224.0.0.1', '0.0.0.0', '::1')] + [
            dict(web_bind='wildcard'), dict(office_link='10.87.40.1'), dict(gateway_link='127.0.0.1'),
            dict(office_link='10.0.0.1/8'), dict(gateway_public_key='invalid'),
            dict(office_public_key=self.values['gateway_public_key'])]:
            with self.subTest(fields=list(invalid)):
                self.assertNotEqual(0, self.render(**invalid).returncode)
                self.assertFalse(self.out.exists())


def reserve_ports(count):
    sockets = [socket.socket() for _ in range(count)]
    try:
        for sock in sockets:
            sock.bind((LOOPBACK, 0))
        return [sock.getsockname()[1] for sock in sockets]
    finally:
        for sock in sockets:
            sock.close()


class Loopback(unittest.TestCase):
    def start(self, command, port, log):
        child = subprocess.Popen(command, cwd=self.root, stdout=log, stderr=log)
        def stop():
            if child.poll() is None:
                child.terminate()
                try:
                    child.wait(5)
                except subprocess.TimeoutExpired:
                    child.kill()
                    child.wait(5)
        self.addCleanup(stop)
        for _ in range(100):
            if child.poll() is not None:
                break
            try:
                with socket.create_connection((LOOPBACK, port), 0.1):
                    return
            except OSError:
                time.sleep(0.05)
        self.fail(f"{command[0]} did not start: {Path(log.name).read_text()[-1200:]}")

    def test_live_http_tls_and_client_address(self):
        self.assertNotEqual(0, os.geteuid(), 'Run as an unprivileged user')
        haproxy = shutil.which(os.environ.get('HAPROXY', 'haproxy'))
        self.assertIsNotNone(haproxy, 'Provide HAProxy on PATH or set HAPROXY')
        work = tempfile.TemporaryDirectory(prefix='sc-gateway-test-')
        self.addCleanup(work.cleanup)
        self.root = root = Path(work.name)
        log = (root / 'process.log').open('w')
        self.addCleanup(log.close)
        http, https, plain, tls = ports = reserve_ports(4)
        names = ('unknown.test', 'alpine.test', 'harbor.test', 'held.test')
        subprocess.run(['openssl', 'req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-days', '1',
                        '-subj', '/CN=alpine.test', '-addext',
                        'subjectAltName=' + ','.join('DNS:' + name for name in names),
                        '-keyout', 'private.pem', '-out', 'public.pem'], cwd=root, check=True,
                       stdout=log, stderr=log, timeout=12)
        config = [f'ServerRoot "{root}"', f'PidFile "{root}/httpd.pid"', 'ServerName localhost',
                  f'Listen {LOOPBACK}:{plain} http', f'Listen {LOOPBACK}:{tls} https',
                  f'ErrorLog "{root}/error.log"', 'LogFormat "%a %v %>s" proof',
                  f'CustomLog "{root}/access.log" proof']
        for module in ('mpm_event', 'authz_core', 'remoteip', 'ssl'):
            config.append(f'LoadModule {module}_module /usr/lib/apache2/modules/mod_{module}.so')
        for name in names:
            directory = root / name
            directory.mkdir()
            (directory / 'identity.txt').write_text(name)
            for port in (plain, tls):
                config.extend([f'<VirtualHost {LOOPBACK}:{port}>', 'RemoteIPProxyProtocol On',
                               f'ServerName {name}', f'DocumentRoot "{directory}"'])
                if port == tls:
                    config.extend(['SSLEngine on', 'SSLProtocol -all +TLSv1.2 +TLSv1.3', f'SSLCertificateFile "{root}/public.pem"',
                                   f'SSLCertificateKeyFile "{root}/private.pem"'])
                access = 'granted' if name in names[1:3] else 'denied'
                config.extend([f'<Directory "{directory}">', f'Require all {access}',
                               '</Directory>', '</VirtualHost>'])
        apache = root / 'apache.conf'
        apache.write_text('\n'.join(config) + '\n')
        self.start(['/usr/sbin/apache2', '-X', '-f', str(apache)], plain, log)
        cfg = root / 'haproxy.cfg'
        # The test process already runs unprivileged, with no installed service accounts.
        cfg.write_text(gateway.web_config(LOOPBACK, LOOPBACK, ports)
                       .replace('    user haproxy\n    group haproxy\n', ''))
        subprocess.run([haproxy, '-c', '-f', str(cfg)], check=True, stdout=log, stderr=log)
        self.start([haproxy, '-db', '-f', str(cfg)], http, log)
        context = gateway_client_context(cafile=str(root / 'public.pem'))
        for port in (http, https):
            for name in (*names, 'alpine.test'):
                with self.subTest(name=name, port=port):
                    with socket.create_connection((LOOPBACK, port), 5, source_address=('127.0.0.2', 0)) as raw:
                        with (context.wrap_socket(raw, server_hostname=name) if port == https else raw) as conn:
                            conn.sendall(f'GET /identity.txt HTTP/1.1\r\nHost: {name}\r\nConnection: close\r\n\r\n'.encode())
                            response = http_client_response(conn)
                            if name in names[1:3]:
                                self.assertEqual((200, name.encode()), response)
                            else:
                                self.assertEqual(403, response[0])
        entries = (root / 'access.log').read_text().splitlines()
        self.assertEqual(10, len(entries))
        self.assertTrue(all(row.startswith('127.0.0.2 ') for row in entries), entries)


def http_client_response(connection):
    with http.client.HTTPResponse(connection) as response:
        response.begin()
        return response.status, response.read()


if __name__ == '__main__':
    unittest.main(verbosity=2)
