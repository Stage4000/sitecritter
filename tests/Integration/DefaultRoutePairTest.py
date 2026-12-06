"""Reject wrong default-route framing and manifest overlap before any wire I/O."""
import sys
import unittest
from pathlib import Path
from unittest import mock

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'native'))
import frontend_prospective_routes as routes
from FrontendServingV2Test import Source, fixture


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


if __name__ == '__main__':
    unittest.main(verbosity=2)
