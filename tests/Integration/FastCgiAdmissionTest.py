"""Owned socketpair wire tests; no listener or protected endpoint is created."""
import hashlib
import socket
import struct
import threading
import unittest
import sys
from unittest import mock
sys.dont_write_bytecode=True
import NativeAdmissionTest as fixture_module
a=fixture_module.a


def record(kind,body=b"",rid=1):return struct.pack("!BBHHBB",1,kind,rid,len(body),0,0)+body


def encoded(params):
    def size(n):return bytes([n]) if n<128 else struct.pack("!I",n|0x80000000)
    return b"".join(size(len(k.encode()))+size(len(v.encode()))+k.encode()+v.encode() for k,v in params.items())


def frame(params):return record(1,b"\x00\x02"+bytes(6))+record(4,encoded(params))+record(4)


class FastCgiTest(unittest.TestCase):
    def setUp(self):
        self.fixture=fixture_module.AdmissionTest();self.fixture.setUp()
        self.params=dict(FCGI_ROLE="AUTHORIZER",FCGI_APACHE_ROLE="AUTHORIZER",HTTP_HOST="site.customer.invalid",SERVER_PORT="80",
                         SITECRITTER_SERVICE_ID="1",SITECRITTER_CUSTOMER_ID="2",SITECRITTER_FRONTEND_GENERATION="7")

    def exchange(self,raw,**options):
        server,client=socket.socketpair();client.settimeout(5)
        client.sendall(raw);client.shutdown(socket.SHUT_WR)
        worker=threading.Thread(target=a.serve_fastcgi,args=(server,self.fixture.engine),kwargs=options);worker.start()
        result=b""
        try:
            while True:
                try:part=client.recv(4096)
                except ConnectionResetError:break  # Early refusal with unread invalid bytes.
                if not part:break
                result+=part
        finally:client.close();worker.join(5)
        self.assertFalse(worker.is_alive())
        return result

    def test_actual_wire_authorizer_allow_deny_and_complete_records(self):
        result=self.exchange(frame(self.params))
        self.assertEqual(record(6,b"Status: 200\r\n\r\n")+record(6)+record(3,bytes(8)),result)
        self.fixture.evidence['held']=True
        self.assertIn(b"Status: 403",self.exchange(frame(self.params)))

    def test_private_observer_records_only_completed_authorizations_with_digest(self):
        observed = []
        options = dict(private_protocols={"80": "http", "443": "https"}, observe_private=observed.append)
        for port, protocol, challenge, allowed in (("80", "http", "a"*64, True),
                                                    ("443", "https", "b"*64, False)):
            query = "nonce=" + challenge
            params = dict(self.params, SERVER_PORT=port, REQUEST_METHOD="GET", QUERY_STRING=query,
                          REQUEST_URI="/prospective-probe.php?" + query)
            self.fixture.evidence["held"] = not allowed
            self.assertIn(b"Status: 200" if allowed else b"Status: 403", self.exchange(frame(params), **options))
            self.assertEqual(len(observed), 1)
            row = observed.pop()
            self.assertEqual((row["protocol"], row["allowed"], row["generation"]), (protocol, allowed, 7))
            self.assertEqual(row["challenge_sha256"], hashlib.sha256(challenge.encode()).hexdigest())
            self.assertEqual((row["host"], row["service_id"], row["customer_id"]),
                             ("site.customer.invalid", 1, 2))
            self.assertNotIn(challenge, str(row))
            for unsafe in (dict(params, FCGI_APACHE_ROLE="AUTHENTICATOR"),
                           dict(params, REQUEST_URI="/index.php?" + query),
                           dict(params, QUERY_STRING=query + "&extra=1"),
                           dict(params, REQUEST_METHOD="POST"),
                           dict(params, SITECRITTER_CUSTOMER_ID="0")):
                self.exchange(frame(unsafe), **options)
            self.assertEqual(observed, [])
        self.assertIn(b"Status: 403", self.exchange(frame(params)))

    def test_identity_handshake_never_grants_or_caches_admission(self):
        identity=dict(self.params,FCGI_APACHE_ROLE="AUTHENTICATOR")
        self.assertIn(b"Status: 200",self.exchange(frame(identity)))
        self.fixture.authority.current.assert_not_called()
        self.fixture.evidence['held']=True
        self.assertIn(b"Status: 403",self.exchange(frame(self.params)))
        self.fixture.engine.enabled=False
        self.assertIn(b"Status: 403",self.exchange(frame(identity)))

    def test_wrong_roles_duplicates_truncation_oversize_and_multiplex_are_denied(self):
        good=frame(self.params)
        raws=[b"x",good[:10],record(1,b"\x00\x01"+bytes(6))+good[16:],record(1,b"\x00\x02\x01"+bytes(5))+good[16:],
              record(1,b"\x00\x02"+bytes(6))+record(4,encoded(self.params)+encoded(dict(HTTP_HOST="evil.invalid")))+record(4),
              record(1,b"\x00\x02"+bytes(6))+record(4,b"x"*4097),
              record(1,b"\x00\x02"+bytes(6))+record(4,b"\x80"),good+good,
              record(1,b"\x00\x02"+bytes(6))+record(4,b"\x01\x09Ashort")+record(4),
              record(1,b"\x00\x02"+bytes(6))+record(4,b"",rid=2)]
        for raw in raws:
            with self.subTest(raw=raw[:35]):self.assertNotIn(b"Status: 200",self.exchange(raw))
        self.fixture.authority.current.assert_not_called()

    def test_strict_parameter_lengths_count_and_keys(self):
        for raw in (b"\x80\x00\x00\x01\x00A",encoded({"HTTP_HOST":"x"})*2,encoded({"lower":"x"}),
                    encoded({"X":"\x00"}),encoded({"X"+str(i):"v" for i in range(65)})):
            with self.assertRaises((a.Denied,UnicodeError)):a.fcgi_parameters(raw)

    def test_trickle_and_late_authority_success_cannot_emit_allow(self):
        conn=mock.MagicMock();conn.__enter__.return_value=conn
        conn.recv.return_value=b"\x01"
        with mock.patch.object(a.time,"clock_gettime_ns",side_effect=[0,1,2_000_000_001]):
            a.serve_fastcgi(conn,self.fixture.engine)
        self.assertNotIn(b"Status: 200",conn.sendall.call_args.args[0])
        # Actual frame, controlled transport clock expires after authority returns.
        ticks=[0]
        def sql(req):ticks[0]=3_000_000_000;return dict(self.fixture.target,host=req['host'])
        self.fixture.authority.current.side_effect=sql
        with mock.patch.object(a.time,"clock_gettime_ns",side_effect=lambda _:ticks[0]):
            self.assertNotIn(b"Status: 200",self.exchange(frame(self.params)))


if __name__=="__main__":unittest.main(verbosity=2)
