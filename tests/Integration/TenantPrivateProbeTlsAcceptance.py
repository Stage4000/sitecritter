#!/usr/bin/env python3
"""Networkless Apache/TLS/FPM component fixture, never a serving observer."""

from contextlib import ExitStack, closing
import hashlib
import http.client
import os
from pathlib import Path
import re
import secrets
import socket
import ssl
import sys
import tempfile

sys.dont_write_bytecode = True
import TenantPhpDatabaseAcceptance as native
from FrontendTlsObservationTest import Certificates, listener_reader, tls
import frontend_serving_store as serving

sql = native.sql
DEFAULT = 'default.hosting.invalid'


class GuestTls:
    def __init__(self, directory):
        self.certs = Certificates(directory)
        self.key, self.leaf, self.chain = self.certs.issue(
            'tenant-routes', self.certs.intermediate, names=(DEFAULT, *native.HOSTS))
        self.trust = self.certs.trust()
        self.runtime_abi = (tls.RESOLUTE_TLS_ABI
                            if os.getenv('SITECRITTER_FIXTURE_RUNTIME') == native.fpm.RESOLUTE_RUNTIME else None)
        self.ctx = tls.context(self.trust, runtime_abi=self.runtime_abi)

    def reserve_port(self):
        with socket.socket() as reserved:
            reserved.bind(('127.0.0.1', 0))
            self.port = reserved.getsockname()[1]

    def configuration(self, rendered, port):
        listen = f'Listen 127.0.0.1:{port}\n'
        sql.require(rendered.count(listen) == 1, 'Unexpected HTTPS listener source')
        sql.require(self.port != port, 'HTTPS requires a distinct listener')
        rendered = rendered.replace(listen, listen + f'Listen 127.0.0.1:{self.port} https\n'
                                    'SSLSessionCache none\nSSLSessionTickets Off\n')
        pattern = re.compile(r'(\n<VirtualHost [^\n]+>\n    ServerName ([a-z.-]+)\n)(.*?)\n</VirtualHost>', re.S)
        names = []
        def decorate(match):
            header, host, body = match.groups()
            header = header.replace(f'127.0.0.1:{port}>', f'127.0.0.1:{self.port}>')
            names.append(host)
            ssl_config = (f'    SSLEngine On\n    SSLCertificateFile "{self.chain}"\n'
                          f'    SSLCertificateKeyFile "{self.key}"\n    SSLProtocol -all +TLSv1.2 +TLSv1.3\n')
            if host != DEFAULT:
                body, count = re.subn(r'(?m)^([ ]*Require expr )"([^\n]*)"$',
                                      lambda m: m[1] + f'"%{{SSL:SSL_TLS_SNI}} == \'{host}\' && ({m[2]})"', body)
                sql.require(count == 2, 'Both tenant allow branches must bind SNI')
            return header + ssl_config + body + '\n</VirtualHost>'
        secure = ''.join(decorate(match) for match in pattern.finditer(rendered))
        sql.require(names == [DEFAULT, *native.HOSTS], 'Missing HTTPS fixture vhost')
        return rendered + secure + '\n'

    def apache_started(self, pid, port):
        read = listener_reader(pid, [('127.0.0.1', self.port)], clear_endpoints=[('127.0.0.1', port)])
        rows = read()['facts']
        sql.require({row['protocol'] for row in rows} == {'http', 'https'}
                    and {row['owner_pid'] for row in rows} == {pid}, 'One Apache parent must hold both listeners')
        targets = [tls.Target(name, '127.0.0.1', self.port, tls.namespace(), self.trust)
                   for name in sorted(native.HOSTS)]
        actual = tls.TLSObservation(read, runtime_abi=self.runtime_abi).observe(targets)['facts']
        leaf_sha = hashlib.sha256(ssl.PEM_cert_to_DER_cert(self.leaf.read_text())).hexdigest()
        sql.require(set(actual) == set(native.HOSTS) and all(actual[name]['certificate_sha256'] == leaf_sha
                                                              for name in native.HOSTS),
                    'Pinned TLS collector did not measure the actual Apache leaf')

    @staticmethod
    def failure(errors):
        # Log diagnostic codes only; never raw Apache records or challenges.
        codes = re.findall(r'\bAH[0-9]{5}\b', errors)
        print('TLS_FIXTURE_APACHE_CODES=' + ','.join(codes[-20:]))

    def get(self, port, sni, host, path='/index.php', *, method='GET'):
        with closing(http.client.HTTPConnection('127.0.0.1', port, timeout=4)) as connection:
            raw = socket.create_connection(('127.0.0.1', port), timeout=4)
            try:
                connection.sock = self.ctx.wrap_socket(raw, server_hostname=sni)
            except BaseException:
                raw.close()
                raise
            connection.request(method, path, headers={'Host': host, 'Connection': 'close'})
            with connection.getresponse() as response:
                body = response.read(8193)
                sql.require(len(body) <= 8192, 'Unexpected fixture response length')
                return response.status, body


def rehearse(identities, unused):
    targets = native.database_targets(identities)
    primary, neighbor = targets
    host, other = native.HOSTS
    nonce = secrets.token_hex(32)
    scope = dict(host=host, nonce=nonce, service_id=primary.service_id, customer_id=primary.customer_id,
                 runtime_attempt_id=41, fpm_generation=9)
    binding = serving.PrivateProbeBinding(host, primary.service_id, primary.customer_id, 1, 1, 1, 1,
                                          '0' * 64, '0' * 64)
    evidence = serving.PrivateProspectiveEvidence(binding, 1, 41, 9, '0' * 64)
    with ExitStack() as resources:
        directory = resources.enter_context(tempfile.TemporaryDirectory(prefix='sitecritter-private-tls-'))
        fixture = GuestTls(Path(directory))
        native.stage_fpm(resources, targets, scope)
        port, admission = resources.enter_context(native.apache_fixture(targets, tls_fixture=fixture))
        path = '/prospective-probe.php?nonce=' + nonce
        expected = serving.PrivateProbeHandler.expected_body(evidence, nonce)
        status, body = fixture.get(fixture.port, host, host, path)
        sql.require((status, body) == (200, expected),
                    f'Correct SNI did not return the real FPM marker: status={status}, bytes={len(body)}')
        with native.http_client(port) as clear:
            clear.request('GET', path, headers={'Host': host})
            with clear.getresponse() as res:
                sql.require((res.status, res.read(8193)) == (200, expected),
                            'The same Apache parent did not serve the exact HTTP marker')
        sql.require(native.request(port, DEFAULT)[0] == 403, 'Default HTTP route was not denied')
        denied_codes = []
        for sni, requested_host in ((other, host), (host, other), (DEFAULT, host), (DEFAULT, DEFAULT)):
            code, _ = fixture.get(fixture.port, sni, requested_host, path)
            sql.require(code == 403, f'Mismatched/default TLS route returned {code}')
            denied_codes.append(code)
        print('TLS_FIXTURE_DENIAL_CODES=' + ','.join(str(code) for code in denied_codes))
        try:
            fixture.get(fixture.port, 'unlisted.hosting.invalid', host, path)
        except ssl.SSLCertVerificationError:
            pass
        else:
            raise RuntimeError('A certificate was accepted for unlisted SNI')
        admission.hold(primary, True)
        held, _ = fixture.get(fixture.port, host, host, method='POST')
        sql.require(held in (401, 403), 'Held tenant served HTTPS write')
        sql.require(native.request(port, host, 'POST')[0] in (401, 403), 'Held tenant served HTTP write')
        native.assert_site(neighbor, fixture.get(fixture.port, other, other),
                           ['own write', f'tenant {neighbor.service_id}'])
        admission.hold(primary, False)
        sql.require(fixture.get(fixture.port, host, host, path) == (200, expected), 'Restored route lost marker')
        sql.own_rows(primary, ['own write', f'tenant {primary.service_id}'])
    print('[PASS] One real Apache held HTTP and HTTPS listeners with verified TLS SNI/chain, exact chrooted PHP-FPM SQL marker, mismatched/default route denial, held write refusal and neighbor continuity.')
    print('COMPONENT_ONLY: fixture admission and guest-issued certificates; no trust commissioning or serving acceptance.')


if __name__ == '__main__':
    sql.require(os.geteuid() == 0 and os.environ.get(sql.OPT_IN) == '1', 'Disposable root guest required')
    sql.require([item.name for item in Path('/sys/class/net').iterdir()] == ['lo'], 'Loopback-only guest required')
    os.umask(0o022)
    sql.main(rehearse_php=rehearse)
