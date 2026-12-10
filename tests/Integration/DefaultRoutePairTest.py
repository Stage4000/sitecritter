"""Reject wrong default-route framing and manifest overlap before any wire I/O."""
import os
import socket
import ssl
import sys
import tempfile
import threading
import unittest
from pathlib import Path
from unittest import mock

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'native'))
import frontend_prospective_routes as routes
from FrontendServingV2Test import Clock, Source, fixture
from FrontendTlsObservationTest import Certificates, kernel, listener_reader


class DefaultRoutePairTest(unittest.TestCase):
    def test_only_explicit_bounded_403_counts(self):
        raw = b'HTTP/1.1 403 Forbidden\r\nContent-Length: 4\r\n\r\nheld'
        self.assertEqual(routes.parse_response(raw, 403), b'held')
        for malformed in (raw.replace(b'403 Forbidden', b'200 OK'),
                          raw.replace(b'403 Forbidden', b'404 Not found'),
                          raw.replace(b'4\r\n', b'5\r\n'),
                          raw.replace(b'Content-Length', b'Transfer-Encoding'),
                          raw.replace(b'\r\n\r\n', b'\r\nContent-Length: 4\r\n\r\n'),
                          raw + b'x' * routes.LIMIT,
                          raw.replace(b'held', b'')):
            with self.subTest(malformed=malformed[:42]), self.assertRaises(routes.v.a.Denied):
                routes.parse_response(malformed, 403)
        with self.assertRaises(routes.v.a.Denied):
            routes.parse(raw)

    def test_default_cannot_be_a_panel_admitted_or_held_host(self):
        data = fixture(second_held=True)
        frame = Source(data).collect()
        _, manifest, _ = routes.v.checked_frame(frame)
        panel = routes.v.profile(routes.v.Snapshot(data['acceptance'], data['plan'], b'', b'', b'', b''))[1]['panel_host']
        cases = [panel, *routes.v.origin_coverage(manifest, panel)]
        instance = routes.DefaultRoutePair(mock.Mock(side_effect=AssertionError('Touched a socket')))
        for name in cases:
            target = routes.Target(name, 8080, 8443, 1, 1, 1, None, 'f' * 64, 'e' * 64)
            with self.subTest(name=name), self.assertRaisesRegex(routes.v.a.Denied, 'default_route_covered'):
                instance.collect(frame, panel, target)

    def test_held_selection_binds_manifest_and_refuses_unknown_panel_and_admitted_names(self):
        data = fixture(second_held=True)
        frame = Source(data).collect()
        panel = routes.v.decode(data['plan'])['panel_host']
        _, manifest, _ = routes.v.checked_frame(frame)
        instance = routes.HeldRoutePair(mock.Mock(side_effect=AssertionError('Touched a socket')))
        back = object()
        with mock.patch.object(instance, '_measure', return_value=back) as observe:
            held = routes.Target('held.second.invalid', 8080, 8443, 1, 1, 1, None, 'f' * 64, 'e' * 64)
            self.assertIs(instance.collect(frame, panel, held), back)
            observe.assert_called_once_with(held, routes.ProspectivePair.expected(held))
            for name in (panel, 'unknown.test.invalid', manifest['routes'][0]['hosts'][0]):
                altered = routes.dataclasses.replace(held, host=name)
                with self.subTest(name=name), self.assertRaisesRegex(routes.v.a.Denied, 'held_route_not_held'):
                    instance.collect(frame, panel, altered)
            observe.assert_called_once()

    def test_profile_bound_default_and_held_require_exact_case_listener_and_body_on_both_protocols(self):
        data = fixture(second_held=True)
        frame = Source(data).collect()
        plan = routes.v.decode(data['plan'])
        for implementation, host, case in (
            (routes.DefaultRoutePair, 'unknown.example.invalid', 'default'),
            (routes.HeldRoutePair, 'held.second.invalid', 'held.second.invalid'),
        ):
            with self.subTest(case=case):
                reader = implementation(mock.Mock(side_effect=AssertionError('Touched a socket')), clock=Clock())
                target = routes.Target(host, 80, 443, 42, 7000, 100, None, 'f' * 64, 'e' * 64)
                recorded = dict(responses=tuple(routes.RouteResponse(proto, 403,
                    plan['expected']['routing'][case + ':' + proto]['body_sha256']) for proto in ('http', 'https')))
                with mock.patch.object(reader, '_measure', return_value=recorded) as observe:
                    self.assertIs(reader.collect_pinned(frame,data['acceptance'],data['plan'],target),recorded)
                    moved = routes.dataclasses.replace(target, http_port=8080)
                    with self.assertRaisesRegex(routes.v.a.Denied, reader.refusal + '_profile'):
                        reader.collect_pinned(frame,data['acceptance'],data['plan'],moved)
                    observe.assert_called_once()
                    observe.return_value = dict(responses=(recorded['responses'][0], routes.RouteResponse('https', 403, '0' * 64)))
                    with self.assertRaisesRegex(routes.v.a.Denied, reader.refusal + '_marker'):
                        reader.collect_pinned(frame,data['acceptance'],data['plan'],target)

    def test_unapproved_default_name_and_stale_boot_do_not_reach_wire(self):
        data = fixture(second_held=True)
        frame = Source(data).collect()
        clock = Clock()
        reader = routes.DefaultRoutePair(mock.Mock(side_effect=AssertionError('Touched a socket')),clock=clock)
        target = routes.Target('other.example.invalid',80,443,42,7000,100,None,'f'*64,'e'*64)
        with mock.patch.object(reader,'_measure') as observe:
            with self.assertRaisesRegex(routes.v.a.Denied,'default_route_profile'):
                reader.collect_pinned(frame,data['acceptance'],data['plan'],target)
            with mock.patch.object(clock,'sample',return_value=('0'*8+'-0000-0000-0000-'+'0'*12,10)):
                with self.assertRaisesRegex(routes.v.a.Denied,'default_route_identity'):
                    reader.collect_pinned(frame,data['acceptance'],data['plan'],target)
            observe.assert_not_called()

    @unittest.skipUnless(os.environ.get('SITECRITTER_DENIAL_PAIR_WIRE_FIXTURE') == '1',
                         'Run the optional wire fixture in a private loopback-only namespace.')
    def test_profile_bound_default_on_owned_http_and_verified_tls(self):
        self.assertEqual({name for _,name in socket.if_nameindex()}, {'lo'})
        self.assertTrue(all(fields[0] == 'lo' for fields in
                            [row.split() for row in Path('/proc/net/route').read_text().splitlines()[1:]]))
        name = 'unknown.example.invalid'
        body = b'Private fixture refusal'
        response = b'HTTP/1.0 403 Forbidden\r\nContent-Length: ' + str(len(body)).encode() + b'\r\n\r\n' + body
        abi = routes.tls.RESOLUTE_TLS_ABI if sys.version_info[:2] == (3, 14) else None
        with tempfile.TemporaryDirectory(prefix='sc-profile-denial-fixture-') as root:
            certificates = Certificates(Path(root))
            key, _, chain = certificates.issue('deny-marker',certificates.intermediate,names=(name,))
            trust = certificates.trust()
            server_tls = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
            server_tls.load_cert_chain(str(chain),str(key))
            stop = threading.Event()
            failed = []
            observed = []
            with socket.socket() as clear, socket.socket() as encrypted:
                def serve(listener, secure):
                    while not stop.is_set():
                        try:
                            conn, address = listener.accept()
                        except socket.timeout:
                            continue
                        except OSError:
                            break
                        try:
                            with conn:
                                conn.settimeout(1)
                                if secure:
                                    with server_tls.wrap_socket(conn,server_side=True) as wrapped:
                                        request = wrapped.recv(4096)
                                        if request:
                                            observed.append((secure,request))
                                            wrapped.sendall(response)
                                else:
                                    observed.append((secure,conn.recv(4096)))
                                    conn.sendall(response)
                        except OSError as error:
                            failed.append(type(error).__name__)
                for listener in (clear,encrypted):
                    listener.bind(('127.0.0.1',0)); listener.listen(2); listener.settimeout(.1)
                http_port, https_port = [sock.getsockname()[1] for sock in (clear,encrypted)]
                threads = [threading.Thread(target=serve,args=(sock,secure),daemon=True)
                           for sock,secure in ((clear,False),(encrypted,True))]
                for thread in threads: thread.start()
                try:
                    current_pid = os.getpid()
                    with kernel.LinuxProc().open(current_pid) as entry:
                        proc = entry.process()
                    endpoints = (('127.0.0.1',https_port),)
                    listeners = listener_reader(current_pid,endpoints,clear_endpoints=(('127.0.0.1',http_port),))
                    result = routes.tls.TLSObservation(listeners,runtime_abi=abi).observe(
                        [routes.tls.Target(name,'127.0.0.1',https_port,proc.namespace_inode,trust)])
                    certificate = result['facts'][name]
                    target = routes.Target(name,http_port,https_port,proc.namespace_inode,current_pid,proc.started_ticks,trust,
                                          certificate['certificate_sha256'],certificate['chain_sha256'])
                    clock = routes.tls.Clock()
                    data = fixture(denied_marker=(proc.namespace_inode,current_pid,proc.started_ticks,http_port,https_port,routes.v.digest(body)))
                    accepted = routes.v.decode(data['acceptance'])
                    accepted['boot_id'] = clock.sample()[0]
                    reader = routes.DefaultRoutePair(listeners,runtime_abi=abi,clock=clock)
                    actual = reader.collect_pinned(Source(data).collect(),routes.v.canonical(accepted),data['plan'],target)
                    self.assertEqual(actual['responses'],tuple(routes.RouteResponse(proto,403,routes.v.digest(body)) for proto in ('http','https')))
                finally:
                    stop.set()
                    for thread in threads: thread.join(2)
                self.assertFalse(any(thread.is_alive() for thread in threads))
            self.assertEqual(failed,[])
            self.assertEqual([encrypted for encrypted,_ in observed],[False,True])
            self.assertTrue(all(b'Host: unknown.example.invalid\r\n' in raw for _,raw in observed))

    def test_panel_requires_exact_host_and_stable_body_on_both_protocols(self):
        data = fixture(second_held=True)
        frame = Source(data).collect()
        plan = routes.v.decode(data['plan'])
        panel = plan['panel_host']
        instance = routes.PanelRoutePair(mock.Mock(side_effect=AssertionError('Touched a socket')), clock=Clock())
        expected_pins = plan['expected']['tls'][panel]
        trust = routes.tls.Trust(b'', expected_pins['trust_sha256'])
        target = routes.Target(panel, 8080, 8443, 1, 1, 1, trust,
                               expected_pins['certificate_sha256'], expected_pins['chain_sha256'])
        raw = dict(responses=tuple(routes.RouteResponse(proto, 200, plan['expected']['routing']['panel:' + proto]['body_sha256'])
                                   for proto in ('http','https')))
        with mock.patch.object(instance, '_measure', return_value=raw) as observe:
            self.assertIs(instance.collect(frame, data['acceptance'], data['plan'], target), raw)
            wrong = routes.dataclasses.replace(target, host='held.second.invalid')
            with self.assertRaisesRegex(routes.v.a.Denied, 'panel_route_identity'):
                instance.collect(frame, data['acceptance'], data['plan'], wrong)
            mismatched = routes.dataclasses.replace(target, chain_sha256='0' * 64)
            with self.assertRaisesRegex(routes.v.a.Denied, 'panel_route_trust'):
                instance.collect(frame, data['acceptance'], data['plan'], mismatched)
            observe.assert_called_once()
            observe.return_value = dict(responses=(raw['responses'][0], routes.RouteResponse('https', 200, '0' * 64)))
            with self.assertRaisesRegex(routes.v.a.Denied, 'panel_route_marker'):
                instance.collect(frame, data['acceptance'], data['plan'], target)


if __name__ == '__main__':
    unittest.main(verbosity=2)
