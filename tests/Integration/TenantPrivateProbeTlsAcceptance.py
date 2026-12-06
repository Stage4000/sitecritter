#!/usr/bin/env python3
"""Networkless Apache/TLS/FPM component fixture, never a serving observer."""

from contextlib import ExitStack, closing
import hashlib
import http.client
import os
import dataclasses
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
import frontend_prospective_routes as routes
import types

sql = native.sql
DEFAULT = 'default.hosting.invalid'
HELD = 'held.second.invalid'
PANEL = 'panel.control-plane.invalid'
PANEL_MARKER = b'SiteCritter isolated panel ready\n'


class GuestTls:
    def __init__(self, directory, panel_root):
        self.panel_root = panel_root
        self.certs = Certificates(directory)
        self.key, self.leaf, self.chain = self.certs.issue(
            'tenant-routes', self.certs.intermediate, names=(DEFAULT, *native.HOSTS, HELD, PANEL))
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
        rendered += (f'\n<VirtualHost 127.0.0.1:{port}>\n    ServerName {HELD}\n'
                     '    ErrorDocument 403 "Synthetic held route stays closed"\n'
                     '    <Location "/">\n        Require all denied\n    </Location>\n</VirtualHost>\n')
        rendered += (f'\n<VirtualHost 127.0.0.1:{port}>\n    ServerName {PANEL}\n'
                     f'    DocumentRoot "{self.panel_root}"\n'
                     f'    <Directory "{self.panel_root}">\n'
                     '        Require all granted\n    </Directory>\n</VirtualHost>\n')
        pattern = re.compile(r'(\n<VirtualHost [^\n]+>\n    ServerName ([a-z.-]+)\n)(.*?)\n</VirtualHost>', re.S)
        names = []
        def decorate(match):
            header, host, body = match.groups()
            header = header.replace(f'127.0.0.1:{port}>', f'127.0.0.1:{self.port}>')
            names.append(host)
            ssl_config = (f'    SSLEngine On\n    SSLCertificateFile "{self.chain}"\n'
                          f'    SSLCertificateKeyFile "{self.key}"\n    SSLProtocol -all +TLSv1.2 +TLSv1.3\n')
            if host == PANEL:
                body = body.replace("Require all granted", f"""Require expr "%{{SSL:SSL_TLS_SNI}} == '{PANEL}'" """.rstrip())
            elif host not in (DEFAULT, HELD):
                body, count = re.subn(r'(?m)^([ ]*Require expr )"([^\n]*)"$',
                                      lambda m: m[1] + f'"%{{SSL:SSL_TLS_SNI}} == \'{host}\' && ({m[2]})"', body)
                sql.require(count == 2, 'Both tenant allow branches must bind SNI')
            return header + ssl_config + body + '\n</VirtualHost>'
        secure = ''.join(decorate(match) for match in pattern.finditer(rendered))
        sql.require(names == [DEFAULT, *native.HOSTS, HELD, PANEL], 'Missing HTTPS fixture vhost')
        return rendered + secure + '\n'

    def apache_started(self, pid, port):
        read = listener_reader(pid, [('127.0.0.1', self.port)], clear_endpoints=[('127.0.0.1', port)])
        rows = read()['facts']
        sql.require({row['protocol'] for row in rows} == {'http', 'https'}
                    and {row['owner_pid'] for row in rows} == {pid}, 'One Apache parent must hold both listeners')
        targets = [tls.Target(name, '127.0.0.1', self.port, tls.namespace(), self.trust)
                   for name in sorted(native.HOSTS)]
        actual = tls.TLSObservation(read, runtime_abi=self.runtime_abi).observe(targets)['facts']
        self.listeners, self.actual, self.owner_pid = read, actual, pid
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
    paired_nonce = secrets.token_hex(32)
    scope = dict(host=host, nonce=nonce, paired_nonce=paired_nonce,
                 service_id=primary.service_id, customer_id=primary.customer_id,
                 runtime_attempt_id=41, fpm_generation=9)
    binding = serving.PrivateProbeBinding(host, primary.service_id, primary.customer_id, 1, 1, 1, 7,
                                          '0' * 64, '0' * 64)
    evidence = serving.PrivateProspectiveEvidence(binding, 1, 41, 9, '0' * 64)
    with ExitStack() as resources:
        directory = resources.enter_context(tempfile.TemporaryDirectory(prefix='sitecritter-private-tls-'))
        panel_root = Path(resources.enter_context(tempfile.TemporaryDirectory(prefix='sitecritter-panel-static-')))
        panel_root.chmod(0o755)
        (panel_root / routes.PanelRoutePair.path[1:]).write_bytes(PANEL_MARKER)
        fixture = GuestTls(Path(directory), panel_root)
        native.stage_fpm(resources, targets, scope)
        port, admission = resources.enter_context(native.apache_fixture(targets, tls_fixture=fixture))
        observed = fixture.actual[host]
        owned = fixture.listeners()['facts']
        owner_ticks = {row['owner_started_ticks'] for row in owned}
        sql.require(len(owner_ticks) == 1, 'Distinct listener owners for marker pair')
        approved = routes.Target(host, port, fixture.port, tls.namespace(), fixture.owner_pid, next(iter(owner_ticks)),
                                 fixture.trust, observed['certificate_sha256'], observed['chain_sha256'])
        checks = []

        def fixed_test_readback(reservation, frame, selected_host):
            sql.require(reservation is None and frame is None and selected_host == host, 'Wrong test authority target')
            checks.append(selected_host)
            return evidence

        capture = routes.ProspectivePair(types.SimpleNamespace(read=fixed_test_readback), fixture.listeners,
                         runtime_abi=fixture.runtime_abi, nonce=iter((nonce, paired_nonce)).__next__)
        def receipt(challenge_sha256):
            row = admission.take_private(challenge_sha256)
            return routes.AuthorizerDecision(**row) if row is not None else None

        admission.observed()
        bound = capture.collect_bound(None, None, approved, receipt)
        measured = [item.marker for item in bound]
        decisions = admission.observed()
        sql.require(all(item.decision.allowed and item.decision.protocol == item.marker.protocol
                        and item.decision.generation == 7 for item in bound),
                    'Private receipts did not agree with actual marker protocol and frontend generation')
        sql.require(all(receipt(serving.v.digest(challenge.encode('ascii'))) is None
                        for challenge in (nonce, paired_nonce)), 'A probe receipt was reusable')
        sql.require(len(decisions) >= 2 and set(decisions) == {(host,primary.service_id,primary.customer_id,7,True)},
                    'The marker pair did not also traverse current Apache-owned FastCGI generation')
        sql.require(len(checks) == 3 and [row.protocol for row in measured] == ['http','https'],
                    'Missing independently checked protocol pairs')
        for actual, challenge in zip(measured, (nonce,paired_nonce), strict=True):
            sql.require(actual.status == 200 and actual.challenge_body_sha256 == serving.v.digest(
                        serving.PrivateProbeHandler.expected_body(evidence,challenge)), 'Incorrect measured challenge')
        sql.require(measured[0].marker_sha256 != measured[1].marker_sha256, 'Marker did not bind protocol')
        print('[PASS] Distinct HTTP and HTTPS challenges bound exact FPM markers to protected FastCGI decisions.', flush=True)

        def refuse_pair(code, target=approved, supplied=(nonce,paired_nonce), read=fixed_test_readback,
                        listeners=fixture.listeners):
            candidate = routes.ProspectivePair(types.SimpleNamespace(read=read), listeners,
                            runtime_abi=fixture.runtime_abi, nonce=iter(supplied).__next__)
            try:
                candidate.collect(None, None, target)
            except serving.v.a.Denied as problem:
                sql.require(str(problem) == 'frontend_v2_' + code, 'Unexpected route refusal: ' + str(problem))
            else:
                raise RuntimeError('Route pair accepted ' + code)

        refuse_pair('route_challenge_reused', supplied=(nonce,nonce))
        wrong = ('1' if approved.chain_sha256[0]=='0' else '0') + approved.chain_sha256[1:]
        refuse_pair('route_certificate', target=dataclasses.replace(approved,chain_sha256=wrong))

        def changed_readback(*args):
            if args[2] != host:
                raise RuntimeError('Wrong test authority host')
            seen.append(args[2])
            return evidence if len(seen) == 1 else dataclasses.replace(evidence,fpm_generation=10)

        seen = []
        refuse_pair('route_marker', read=changed_readback)

        def different_listener():
            captured = fixture.listeners()
            captured['facts'][0]['owner_started_ticks'] += 1
            return captured

        refuse_pair('route_listeners', listeners=different_listener)
        # The immutable-frame/host guard is exercised separately with the PHP
        # claim fixture. This networkless guest tests just the real wire and
        # listener/certificate evidence, without importing SQLite fixtures.
        default_cert = tls.TLSObservation(fixture.listeners, runtime_abi=fixture.runtime_abi).observe(
            [tls.Target(DEFAULT, '127.0.0.1', fixture.port, tls.namespace(), fixture.trust)])['facts'][DEFAULT]
        default_target = dataclasses.replace(approved, host=DEFAULT,
                             certificate_sha256=default_cert['certificate_sha256'],
                             chain_sha256=default_cert['chain_sha256'])
        denials = routes.DefaultRoutePair(fixture.listeners, runtime_abi=fixture.runtime_abi)._measure(
            default_target, routes.ProspectivePair.expected(default_target))
        sql.require([r.protocol for r in denials['responses']] == ['http', 'https']
                    and all(r.status == 403 and len(r.body_sha256) == 64 for r in denials['responses']),
                    'Default denial pair did not measure strict real HTTP and HTTPS refusals')
        print('[PASS] Owned default vhost returned measured, bounded HTTP and verified HTTPS 403 responses.', flush=True)
        held_cert = tls.TLSObservation(fixture.listeners, runtime_abi=fixture.runtime_abi).observe(
            [tls.Target(HELD, '127.0.0.1', fixture.port, tls.namespace(), fixture.trust)])['facts'][HELD]
        held_target = dataclasses.replace(approved, host=HELD,
                          certificate_sha256=held_cert['certificate_sha256'], chain_sha256=held_cert['chain_sha256'])
        admission.observed()
        held_denials = routes.HeldRoutePair(fixture.listeners, runtime_abi=fixture.runtime_abi)._measure(
            held_target, routes.ProspectivePair.expected(held_target))
        sql.require([row.protocol for row in held_denials['responses']] == ['http', 'https']
                    and all(row.status == 403 and row.body_sha256 != baseline.body_sha256
                            for row, baseline in zip(held_denials['responses'], denials['responses'], strict=True))
                    and not admission.observed(),
                    'Explicit held route fell back to the default or invoked the protected authorizer')
        native.assert_site(neighbor, fixture.get(fixture.port, other, other),
                           ['own write', f'tenant {neighbor.service_id}'])
        print('[PASS] A distinct owned held vhost denied HTTP and verified HTTPS without authorizer calls while the neighbor served.', flush=True)

        panel_cert = tls.TLSObservation(fixture.listeners, runtime_abi=fixture.runtime_abi).observe(
            [tls.Target(PANEL, '127.0.0.1', fixture.port, tls.namespace(), fixture.trust)])['facts'][PANEL]
        panel_target = dataclasses.replace(approved, host=PANEL,
                           certificate_sha256=panel_cert['certificate_sha256'], chain_sha256=panel_cert['chain_sha256'])
        reader = routes.PanelRoutePair(fixture.listeners, runtime_abi=fixture.runtime_abi)
        admission.observed()
        panel_result = reader._measure(panel_target, routes.ProspectivePair.expected(panel_target))
        reader.verify_marker(panel_result, dict.fromkeys(('http','https'), serving.v.digest(PANEL_MARKER)))
        sql.require(not admission.observed(), 'Panel marker hit a tenant authorizer')
        mismatched = fixture.get(fixture.port, other, PANEL, reader.path)
        sql.require(mismatched[0] in (403,421) and PANEL_MARKER not in mismatched[1],
                    'Panel marker served with a wrong TLS name')
        print('[PASS] Owned panel HTTP and verified HTTPS served the pinned marker; wrong SNI refused.', flush=True)

        print('[PASS] Live private route pair refused repeated challenge, certificate drift, authority drift and listener drift.', flush=True)
        path = '/prospective-probe.php?nonce=' + nonce
        expected = serving.PrivateProbeHandler.expected_body(evidence, nonce)
        # Keep the actual vhosts at generation 7. The protected synthetic
        # authorizer first runs an older gate, then a newer gate as a separate
        # skew control. Both decisions must cross the real FastCGI authz path.
        try:
            for gate_generation in (6, 8):
                admission.expect_frontend_generation(primary,host,gate_generation)
                admission.observed()
                with native.http_client(port) as clear:
                    clear.request('GET',path,headers={'Host':host})
                    with clear.getresponse() as response:
                        stale_http=(response.status,response.read(8193))
                denied_http=admission.observed()
                stale_tls=fixture.get(fixture.port,host,host,path)
                denied_tls=admission.observed()
                expected_refusal=(host,primary.service_id,primary.customer_id,7,False)
                for protocol,response,trace in (('http',stale_http,denied_http),('https',stale_tls,denied_tls)):
                    marker = expected in response[1]
                    print(f'AUTHORIZER_GATE_SKEW {protocol} fixture_gate={gate_generation} '
                          f'frontend=7 status={response[0]} marker={marker} '
                          f'exact_deny={set(trace) == {expected_refusal}}', flush=True)
                    sql.require(response[0] == 403 and not marker and set(trace) == {expected_refusal},
                                'Generation-skewed FastCGI authorization did not produce an exact 403')
        finally:
            admission.expect_frontend_generation(primary,host,7)
        print('[PASS] The protected FastCGI fixture denied old and ahead gate skew with exact HTTP and verified HTTPS 403s.', flush=True)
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
