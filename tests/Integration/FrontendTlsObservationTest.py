"""Disposable local TLS and explicit fault seams; no native activation or host edits.

Fresh test CA/keys live only inside TemporaryDirectory. They are not provider
credentials or the site's certificates. Apache cases use an owned loopback
daemon and independently report that they do not prove FPM or full recovery.
"""
import argparse
import contextlib
import dataclasses
import hashlib
import os
from pathlib import Path
import shutil
import socket
import ssl
import subprocess
import sys
import tempfile
import threading
import time
import types
import unittest
from unittest import mock

sys.dont_write_bytecode = True
REPO = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(REPO / 'native'))
import frontend_tls_observation as tls
import frontend_listener_observation as kernel

PANEL = 'panel.sitecritter.invalid'
SITE = 'site.customer.invalid'
H = 'a' * 64
REQUIRE_TOOLS = False
ENV = {'PATH': '/usr/sbin:/usr/bin', 'LC_ALL': 'C', 'OPENSSL_CONF': '/dev/null'}


class Certificates:
    def __init__(self, root):
        self.root = root
        self.root_ca = self.ca('root', days=3)
        self.other_ca = self.ca('other', days=3)
        self.intermediate = self.issue('intermediate', self.root_ca, ca=True, days=1)
        self.good = self.issue('good', self.intermediate, days=2)
        self.common_name = self.issue('common-name-only', self.intermediate, san=False)
        self.expired = self.issue('expired', self.intermediate, dates=('20200101000000Z', '20200102000000Z'))
        self.future = self.issue('future', self.intermediate, dates=('20900101000000Z', '20900102000000Z'))
        self.expired_ca = self.issue('expired-ca', self.root_ca, ca=True,
                                     dates=('20200101000000Z', '20200102000000Z'))
        self.bad_path = self.issue('expired-intermediate-leaf', self.expired_ca)

    def run(self, *args):
        subprocess.run(['/usr/bin/openssl', *map(str, args)], check=True, stdout=subprocess.DEVNULL,
                       stderr=subprocess.PIPE, env=ENV, timeout=10)

    def request(self, name, subject=PANEL):
        key, csr = self.root / (name + '.key'), self.root / (name + '.csr')
        self.run('req', '-new', '-newkey', 'ec', '-pkeyopt', 'ec_paramgen_curve:prime256v1', '-nodes',
                 '-keyout', key, '-out', csr, '-subj', '/CN=' + subject)
        key.chmod(0o600)
        return key, csr

    def ca(self, name, days):
        key, csr = self.request(name)
        cert = self.root / (name + '.crt')
        self.run('req', '-new', '-x509', '-key', key, '-out', cert, '-days', days,
                 '-subj', '/CN=' + name + '.authority.invalid', '-addext', 'basicConstraints=critical,CA:TRUE',
                 '-addext', 'keyUsage=critical,keyCertSign,cRLSign', '-addext', 'subjectKeyIdentifier=hash',
                 '-addext', 'authorityKeyIdentifier=keyid:always')
        return key, cert

    def issue(self, name, issuer, ca=False, san=True, days=2, dates=None, *, names=(PANEL, SITE)):
        key, csr = self.request(name, name + '.authority.invalid' if ca else PANEL)
        cert, ext = self.root / (name + '.crt'), self.root / (name + '.ext')
        settings = ('basicConstraints=critical,CA:TRUE,pathlen:0\nkeyUsage=critical,keyCertSign,cRLSign\n' if ca else
                    'basicConstraints=critical,CA:FALSE\nkeyUsage=critical,digitalSignature\nextendedKeyUsage=serverAuth\n')
        settings += 'subjectKeyIdentifier=hash\nauthorityKeyIdentifier=keyid:always\n'
        if not ca and san: settings += 'subjectAltName=' + ','.join('DNS:' + host for host in names) + '\n'
        ext.write_text(settings)
        if dates is None:
            self.run('x509', '-req', '-in', csr, '-CA', issuer[1], '-CAkey', issuer[0], '-set_serial',
                     10 + len(list(self.root.glob('*.crt'))), '-days', days, '-sha256', '-extfile', ext, '-out', cert)
        else:
            directory = self.root / (name + '-ca-db'); directory.mkdir()
            (directory / 'index').touch(); (directory / 'serial').write_text('1000\n')
            config = directory / 'config'
            config.write_text('[ca]\ndefault_ca=issuer\n[issuer]\n' +
                              f'database={directory}/index\nserial={directory}/serial\nnew_certs_dir={directory}\n' +
                              f'certificate={issuer[1]}\nprivate_key={issuer[0]}\ndefault_md=sha256\n' +
                              'default_days=2\npolicy=policy\nx509_extensions=extensions\n[policy]\ncommonName=supplied\n' +
                              '[extensions]\n' + settings)
            self.run('ca', '-batch', '-notext', '-config', config, '-in', csr, '-out', cert,
                     '-startdate', dates[0], '-enddate', dates[1])
        if not ca:
            chain = self.root / (name + '-chain.pem')
            chain.write_bytes(cert.read_bytes() + issuer[1].read_bytes())
            return key, cert, chain
        return key, cert

    def trust(self, other=False):
        raw = (self.other_ca if other else self.root_ca)[1].read_bytes()
        return tls.Trust(raw, hashlib.sha256(raw).hexdigest())


class Server:
    def __init__(self, certificate, family=socket.AF_INET, stall=False):
        self.names, self.accepted, self.errors = [], 0, []
        self.stop = threading.Event(); self.release = threading.Event(); self.stall = stall
        self.context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
        self.context.minimum_version = ssl.TLSVersion.TLSv1_2
        self.context.load_cert_chain(str(certificate[2]), str(certificate[0]))
        self.context.sni_callback = lambda sock, name, ctx: self.names.append(name)
        self.socket = socket.socket(family, socket.SOCK_STREAM)
        self.socket.bind(('::1' if family == socket.AF_INET6 else '127.0.0.1', 0))
        self.socket.listen(4); self.socket.settimeout(0.1)
        self.address, self.port = self.socket.getsockname()[:2]
        self.thread = threading.Thread(target=self.run, daemon=True)
        self.thread.start()

    def run(self):
        while not self.stop.is_set():
            try: raw, _ = self.socket.accept()
            except socket.timeout: continue
            except OSError: break
            self.accepted += 1
            with raw:
                raw.settimeout(2)
                if self.stall:
                    self.release.wait(timeout=4)
                    continue
                try:
                    with self.context.wrap_socket(raw, server_side=True) as secured:
                        secured.recv(1)  # Client sends no application data.
                except (OSError, ssl.SSLError) as error:
                    self.errors.append(type(error).__name__)

    def close(self):
        self.stop.set(); self.release.set(); self.socket.close()
        self.thread.join(timeout=3)
        if self.thread.is_alive(): raise AssertionError('TLS fixture worker did not stop')


def listener_reader(pid, endpoints, *, clear_endpoints=()):
    with kernel.LinuxProc().open(pid) as entry: process = entry.process()
    identity = {key: getattr(process, key) for key in ('pid', 'started_ticks', 'uid', 'executable_sha256', 'argv_sha256')}
    identity['config_sha256'] = H  # Config acceptance is a separate scope.
    rows = [dict(address=address, port=port, protocol=protocol, namespace_inode=process.namespace_inode,
                 owner_pid=pid, owner_started_ticks=process.started_ticks)
            for protocol, group in (('http', clear_endpoints), ('https', endpoints)) for address, port in group]
    return lambda: kernel.ListenerObservation().observe(identity, rows)


class RealTlsTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        if not Path('/usr/bin/openssl').is_file():
            if REQUIRE_TOOLS: raise AssertionError('Distribution openssl required')
            raise unittest.SkipTest('Distribution openssl required')
        cls.directory = tempfile.TemporaryDirectory(prefix='sitecritter-tls-')
        cls.addClassCleanup(cls.directory.cleanup)
        cls.certs = Certificates(Path(cls.directory.name))

    def serve(self, name='good', **kwargs):
        server = Server(getattr(self.certs, name), **kwargs)
        self.addCleanup(server.close)
        self.assertGreater(server.port, 1023)
        return server

    def targets(self, server, hosts=(PANEL,), trust=None):
        return [tls.Target(host, server.address, server.port, tls.namespace(), trust or self.certs.trust()) for host in hosts]

    def observer(self, server, **kwargs):
        return tls.TLSObservation(listener_reader(os.getpid(), [(server.address, server.port)]), **kwargs)

    def test_actual_chain_sni_hashes_and_shorter_intermediate_lifetime(self):
        server = self.serve()
        measured = self.observer(server).observe(self.targets(server, (PANEL, SITE)))
        der = [ssl.PEM_cert_to_DER_cert(item.read_text()) for item in
               (self.certs.good[1], self.certs.intermediate[1], self.certs.root_ca[1])]
        expected_hash = hashlib.sha256(b''.join(len(raw).to_bytes(4, 'big') + raw for raw in der)).hexdigest()
        for host, facts in measured['facts'].items():
            self.assertEqual(host, facts['sni'])
            self.assertEqual(hashlib.sha256(der[0]).hexdigest(), facts['certificate_sha256'])
            self.assertEqual(expected_hash, facts['chain_sha256'])
            self.assertEqual(self.certs.trust().sha256, facts['trust_sha256'])
        dates = lambda cert: ssl._ssl._test_decode_cert(str(cert))
        intermediate_end = ssl.cert_time_to_seconds(dates(self.certs.intermediate[1])['notAfter'])
        leaf_end = ssl.cert_time_to_seconds(dates(self.certs.good[1])['notAfter'])
        self.assertLess(intermediate_end, leaf_end)
        self.assertEqual(intermediate_end, measured['facts'][PANEL]['not_after_utc_s'])
        self.assertEqual([PANEL, SITE], server.names)

    def test_expired_future_and_expired_intermediate_peers_refuse(self):
        # Separate subtests use separate temporary listeners; no retry of a failed handshake.
        for certificate in ('expired', 'future', 'bad_path'):
            with self.subTest(certificate=certificate):
                server = self.serve(certificate)
                try:
                    with self.assertRaises(tls.admission.Denied):
                        self.observer(server).observe(self.targets(server))
                    self.assertEqual(1, server.accepted)
                finally: server.close()

    def test_wrong_hostname_and_common_name_only_certificate_refuse(self):
        for certificate, hosts in (('good', ('wrong.customer.invalid',)), ('common_name', (PANEL,))):
            with self.subTest(certificate=certificate):
                server = self.serve(certificate)
                try:
                    with self.assertRaises(tls.admission.Denied):
                        self.observer(server).observe(self.targets(server, hosts))
                finally: server.close()

    def test_tls_runtime_is_explicit_and_refuses_noncanonical_or_mixed_interpreters(self):
        self.assertEqual((3, 12), tls.runtime(None)[0])
        self.assertEqual((3, 14), tls.runtime(tls.RESOLUTE_TLS_ABI)[0])
        for value in (True, [], "/usr/bin/python3.14", "ubuntu-26.04-cpython3.12"):
            with self.subTest(value=value), self.assertRaisesRegex(tls.admission.Denied, "runtime_abi"):
                tls.TLSObservation(runtime_abi=value)
        # Unknown runtime layouts fail before any certificates are imported;
        # do not let a matching API conceal an unapproved interpreter path.
        if sys.version_info[:2] == (3, 12):
            with self.assertRaisesRegex(tls.admission.Denied, "interpreter"):
                tls.context(None, runtime_abi=tls.RESOLUTE_TLS_ABI)

    def test_wrong_trust_does_not_fall_back_to_ambient_ca_file(self):
        server = self.serve()
        with mock.patch.dict(os.environ, {'SSL_CERT_FILE': str(self.certs.root_ca[1])}):
            with self.assertRaises(tls.admission.Denied):
                self.observer(server).observe(self.targets(server, trust=self.certs.trust(other=True)))

    def test_ambient_key_logging_is_not_enabled(self):
        server = self.serve(); keylog = Path(self.directory.name) / 'must-not-exist.keys'
        with mock.patch.dict(os.environ, {'SSLKEYLOGFILE': str(keylog)}):
            self.observer(server).observe(self.targets(server))
        self.assertFalse(keylog.exists())

    def test_later_host_failure_does_not_return_partial_measurements(self):
        server = self.serve()
        with self.assertRaises(tls.admission.Denied):
            self.observer(server).observe(self.targets(server, (PANEL, 'wrong.customer.invalid')))
        self.assertEqual([PANEL, 'wrong.customer.invalid'], server.names)

    def test_actual_listener_disappearance_after_handshake_refuses(self):
        server = self.serve(); original = tls.chain_facts
        def disappear(*args):
            value = original(*args); server.socket.close(); return value
        with mock.patch.object(tls, 'chain_facts', side_effect=disappear):
            with self.assertRaises(tls.admission.Denied):
                self.observer(server).observe(self.targets(server))

    def test_stalled_handshake_has_no_retry_and_is_bounded(self):
        server = self.serve(stall=True); begin = time.monotonic()
        with self.assertRaises(tls.admission.Denied):
            self.observer(server).observe(self.targets(server))
        self.assertLess(time.monotonic() - begin, 4)
        self.assertEqual(1, server.accepted)

    def test_actual_ipv6_handshake_and_listener_binding(self):
        try: server = self.serve(family=socket.AF_INET6)
        except OSError as error:
            if REQUIRE_TOOLS: raise
            self.skipTest('IPv6 loopback unavailable: ' + str(error.errno))
        self.assertEqual({PANEL}, set(self.observer(server).observe(self.targets(server))['facts']))

    def test_real_rootless_apache_tls_and_master_listener_scope(self):
        modules = Path('/usr/lib/apache2/modules')
        needed = ('mpm_event', 'authz_core', 'ssl')
        if not Path('/usr/sbin/apache2').is_file() or not all((modules / ('mod_' + name + '.so')).is_file() for name in needed):
            if REQUIRE_TOOLS: self.fail('Distribution Apache TLS modules required')
            self.skipTest('Distribution Apache TLS modules required')
        self.assertNotEqual(0, os.geteuid(), 'Apache TLS fixture must run unprivileged')
        import pwd, grp
        user = pwd.getpwuid(os.getuid()); group = grp.getgrgid(os.getgid())
        with tempfile.TemporaryDirectory(prefix='sitecritter-apache-tls-') as directory:
            root = Path(directory)
            with socket.socket() as reserved:
                reserved.bind(('127.0.0.1', 0)); port = reserved.getsockname()[1]
            config = root / 'apache.conf'
            config.write_text(f'ServerRoot "{root}"\nDefaultRuntimeDir "{root}"\nServerName {PANEL}\n' +
                              f'PidFile "{root}/apache.pid"\nErrorLog "{root}/error.log"\n' +
                              f'User {user.pw_name}\nGroup {group.gr_name}\n' +
                              ''.join(f'LoadModule {name}_module "{modules}/mod_{name}.so"\n' for name in needed) +
                              'StartServers 1\nServerLimit 1\nThreadsPerChild 4\nMinSpareThreads 1\nMaxSpareThreads 4\nMaxRequestWorkers 4\n' +
                              'SSLSessionCache none\nSSLSessionTickets Off\n' +
                              f'Listen 127.0.0.1:{port} https\n<VirtualHost 127.0.0.1:{port}>\nServerName {PANEL}\n' +
                              f'SSLEngine On\nSSLCertificateFile "{self.certs.good[2]}"\nSSLCertificateKeyFile "{self.certs.good[0]}"\n' +
                              'SSLProtocol -all +TLSv1.2 +TLSv1.3\n<Location "/">\nRequire all denied\n</Location>\n</VirtualHost>\n')
            argv = ['/usr/sbin/apache2', '-f', str(config)]
            subprocess.run(argv + ['-t'], check=True, env=ENV, stdout=subprocess.DEVNULL, stderr=subprocess.PIPE, timeout=5)
            process = subprocess.Popen(argv + ['-DFOREGROUND'], env=ENV, stdout=subprocess.DEVNULL, stderr=subprocess.PIPE)
            try:
                read = listener_reader(process.pid, [('127.0.0.1', port)])
                deadline = time.monotonic() + 5
                while True:
                    self.assertIsNone(process.poll(), 'Owned Apache fixture exited')
                    try: read(); break
                    except tls.admission.Denied:
                        self.assertLess(time.monotonic(), deadline, 'Owned Apache listener was not ready')
                        time.sleep(0.03)
                target = tls.Target(PANEL, '127.0.0.1', port, tls.namespace(), self.certs.trust())
                result = tls.TLSObservation(read).observe([target])
                der = ssl.PEM_cert_to_DER_cert(self.certs.good[1].read_text())
                self.assertEqual(hashlib.sha256(der).hexdigest(), result['facts'][PANEL]['certificate_sha256'])
            finally:
                process.terminate()
                try: process.wait(timeout=3)
                except subprocess.TimeoutExpired: process.kill(); process.wait(timeout=3)
                process.stderr.close()

    def test_invalid_preflight_does_not_connect(self):
        server = self.serve(); valid = self.targets(server)[0]
        cases = [[dataclasses.replace(valid, address='example.invalid')], [dataclasses.replace(valid, address='192.0.2.1')],
                 [dataclasses.replace(valid, port=True)], [dataclasses.replace(valid, namespace_inode=True)],
                 [valid, valid], [dataclasses.replace(valid, trust=tls.Trust(b'bad', H))],
                 [dataclasses.replace(valid, trust=tls.Trust(valid.trust.pem + self.certs.good[0].read_bytes(),
                    hashlib.sha256(valid.trust.pem + self.certs.good[0].read_bytes()).hexdigest()))]]
        for targets in cases:
            with self.subTest(targets=[target.sni for target in targets]), mock.patch.object(tls.socket, 'socket') as opening:
                with self.assertRaises(tls.admission.Denied):
                    self.observer(server).observe(targets)
                opening.assert_not_called()

    def test_cached_or_changed_listener_receipts_refuse(self):
        server = self.serve(); read = listener_reader(os.getpid(), [(server.address, server.port)])
        cached = read()
        with mock.patch.object(tls.socket, 'socket') as opening:
            with self.assertRaisesRegex(tls.admission.Denied, 'cached_listeners'):
                tls.TLSObservation(lambda: cached).observe(self.targets(server))
            opening.assert_not_called()
        count = 0
        def changed():
            nonlocal count
            value = read(); count += 1
            if count == 2: value['facts'][0]['owner_pid'] += 1
            return value
        with self.assertRaisesRegex(tls.admission.Denied, 'listener_changed'):
            tls.TLSObservation(changed).observe(self.targets(server))

    def test_namespace_change_and_exact_deadline_refuse_before_connect(self):
        server = self.serve()
        actual = tls.namespace()
        with mock.patch.object(tls.socket, 'socket') as opening:
            with self.assertRaisesRegex(tls.admission.Denied, 'expired'):
                self.observer(server, namespace_reader=mock.Mock(side_effect=[actual, actual + 1])).observe(self.targets(server))
            opening.assert_not_called()

    def test_second_listener_receipt_must_start_after_the_handshakes(self):
        server = self.serve(); read = listener_reader(os.getpid(), [(server.address, server.port)])
        cached = None
        def reader():
            nonlocal cached
            if cached is not None: return cached
            first = read(); cached = read()
            self.assertGreater(cached['started_ns'], first['completed_ns'])
            return first
        with self.assertRaisesRegex(tls.admission.Denied, 'listener_changed'):
            tls.TLSObservation(reader).observe(self.targets(server))

    def test_certificate_expiry_during_final_listener_measurement_refuses(self):
        server = self.serve(); read = listener_reader(os.getpid(), [(server.address, server.port)])
        wall = int(time.time()); elapsed = 0; calls = 0; clock = tls.Clock()
        clock.utc = lambda: wall + elapsed
        def reader():
            nonlocal elapsed, calls
            value = read(); calls += 1
            if calls == 2: elapsed = 1
            return value
        real_chain = tls.chain_facts
        def expiring(*args):
            value = real_chain(*args)
            value['not_before_utc_s'] = wall - 1; value['not_after_utc_s'] = wall + 1
            return value
        with mock.patch.object(tls, 'chain_facts', side_effect=expiring):
            with self.assertRaisesRegex(tls.admission.Denied, 'chain_expired'):
                tls.TLSObservation(reader, clock=clock).observe(self.targets(server))


class ContractTests(unittest.TestCase):
    def fake_socket(self, chain=None):
        class Certificate:
            def __init__(self, raw): self.raw = raw
            def public_bytes(self, encoding): return self.raw
            def get_info(self): return dict(notBefore='Jan  1 00:00:00 2020 GMT', notAfter='Jan  1 00:00:00 2090 GMT')
        certs = [Certificate(b'leaf'), Certificate(b'root')] if chain is None else chain
        return types.SimpleNamespace(version=lambda:'TLSv1.3', session_reused=False,
                                     _sslobj=types.SimpleNamespace(get_verified_chain=lambda:certs),
                                     getpeercert=lambda **kwargs:b'leaf')

    def test_missing_chain_api_empty_chain_duplicate_or_wrong_leaf_refuse(self):
        good = self.fake_socket(); repeated = good._sslobj.get_verified_chain()[0]
        missing = self.fake_socket(); missing._sslobj = object()
        for secured in (missing, self.fake_socket([]), self.fake_socket([repeated, repeated])):
            with self.assertRaises(tls.admission.Denied): tls.chain_facts(secured, PANEL, H)
        good.getpeercert = lambda **kwargs:b'another'
        with self.assertRaises(tls.admission.Denied): tls.chain_facts(good, PANEL, H)

    def test_session_resumption_old_protocol_and_oversized_chain_refuse(self):
        for defect in ('resumed', 'protocol', 'count', 'size'):
            secured = self.fake_socket()
            if defect == 'resumed': secured.session_reused = True
            if defect == 'protocol': secured.version = lambda:'TLSv1.1'
            if defect == 'count': secured._sslobj.get_verified_chain = lambda:[object()] * 65
            if defect == 'size': secured._sslobj.get_verified_chain()[0].raw = b'x' * (tls.MAX_CHAIN + 1)
            with self.subTest(defect=defect), self.assertRaises(tls.admission.Denied): tls.chain_facts(secured, PANEL, H)

    def test_unavailable_interpreter_and_default_reader_refuse(self):
        with mock.patch.object(tls.sys, 'version_info', (3, 13)):
            with self.assertRaisesRegex(tls.admission.Denied, 'interpreter'): tls.context(tls.Trust(b'x', H))
        with self.assertRaisesRegex(tls.admission.Denied, 'listener_reader'): tls.TLSObservation().observe([])

    def test_exact_global_deadline_and_changed_boot_refuse_before_connect(self):
        for change in ('deadline', 'boot'):
            clock = types.SimpleNamespace(now=100, boot='first')
            clock.sample = lambda:(clock.boot, clock.now)
            clock.utc = lambda:1_800_000_000
            def reader():
                value = dict(started_ns=101, completed_ns=102, facts=[])
                clock.now = 100 + tls.admission.LEASE_NS if change == 'deadline' else 103
                if change == 'boot': clock.boot = 'other'
                return value
            opening = mock.Mock()
            with self.subTest(change=change), self.assertRaisesRegex(tls.admission.Denied, 'expired'):
                tls.TLSObservation(reader, clock=clock, socket_factory=opening).observe([])
            opening.assert_not_called()

    def test_cli_does_not_expose_a_probe_or_activation(self):
        result = subprocess.run([sys.executable, '-I', '-S', '-B', str(REPO / 'native/frontend_tls_observation.py')], capture_output=True)
        self.assertEqual(78, result.returncode); self.assertEqual(b'', result.stdout)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(add_help=False); parser.add_argument('--require-tools', action='store_true')
    flags, remaining = parser.parse_known_args(); REQUIRE_TOOLS = flags.require_tools
    unittest.main(argv=[sys.argv[0], *remaining], verbosity=2)
