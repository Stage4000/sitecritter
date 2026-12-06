"""Bounded private HTTP/TLS marker pair; not a public routing observer."""
import dataclasses
import re
import secrets
import socket
import time

import frontend_serving_store as store
import frontend_serving_v2 as v
import frontend_tls_observation as tls

LIMIT = 8192
LOOPBACK = '127.0.0.1'
REQUEST_PATH = '/prospective-probe.php?nonce='


@dataclasses.dataclass(frozen=True)
class Target:
    host: str
    http_port: int
    https_port: int
    namespace_inode: int
    owner_pid: int
    owner_started_ticks: int
    trust: tls.Trust
    certificate_sha256: str
    chain_sha256: str


@dataclasses.dataclass(frozen=True)
class Marker:
    protocol: str
    status: int
    challenge_body_sha256: str
    marker_sha256: str


@dataclasses.dataclass(frozen=True)
class RouteResponse:
    protocol: str
    status: int
    body_sha256: str


def parse(raw):
    return parse_response(raw, 200)


def parse_response(raw, status):
    if type(raw) is not bytes or status not in (200, 403):
        v.refuse('route_status')
    header, sep, body = raw.partition(b'\r\n\r\n')
    lines = header.split(b'\r\n')
    if (not sep or len(raw) > LIMIT or len(lines) > 32
            or not re.fullmatch(rb'HTTP/1\.[01] ' + str(status).encode('ascii') + rb'[ ]+[\x20-\x7e]{1,64}', lines[0])):
        v.refuse('route_status')
    fields = {}
    for line in lines[1:]:
        name, mark, value = line.partition(b':')
        name = name.lower()
        if (not mark or not re.fullmatch(rb'[a-z0-9-]{1,64}', name)
                or not re.fullmatch(rb'[\x20-\x7e]{0,1024}', value)
                or name in fields):
            v.refuse('route_headers')
        fields[name] = value.strip()
    if (not body or b'transfer-encoding' in fields or b'content-encoding' in fields
            or b'content-length' in fields and fields[b'content-length'] != str(len(body)).encode()):
        v.refuse('route_body_framing')
    return body


class ProspectivePair:
    """Use only a fixed local endpoint, fresh listener ownership and real I/O.

    The target and reader are trusted in-process inputs, not request arguments.
    Commissioning must independently pin their provenance, private access and
    deployed TLS/runtime files. The nonced wire digests must never be presented
    as reusable routing profile body hashes.
    """
    def __init__(self, readback, listeners, *, runtime_abi=None, nonce=None, clock=None):
        self.readback, self.listeners = readback, listeners
        self.nonce = nonce if nonce is not None else lambda: secrets.token_hex(32)
        self.clock = clock if clock is not None else tls.Clock()
        self.runtime_abi = runtime_abi

    @staticmethod
    def expected(target):
        if (type(target) is not Target or v.a.hostname(target.host) != target.host
                or any(type(port) is not int or not 1 <= port <= 65535 for port in (target.http_port,target.https_port))
                or target.http_port == target.https_port):
            v.refuse('route_target')
        for value in (target.namespace_inode,target.owner_pid,target.owner_started_ticks):
            v.identity(value)
        v.sha(target.certificate_sha256); v.sha(target.chain_sha256)
        return {(proto,port):dict(address=LOOPBACK,port=port,protocol=proto,namespace_inode=target.namespace_inode,
                                  owner_pid=target.owner_pid,owner_started_ticks=target.owner_started_ticks)
                for proto,port in (('http',target.http_port),('https',target.https_port))}

    def collect(self, reservation, frame, target):
        expected = self.expected(target)
        boot, start = self.clock.sample()
        v.identity(start)
        deadline = time.monotonic() + 3

        def remaining():
            current_boot, now = self.clock.sample()
            left = deadline - time.monotonic()
            if (current_boot != boot or type(now) is not int or not start <= now < start + v.a.LEASE_NS
                    or left <= 0 or tls.namespace() != target.namespace_inode):
                v.refuse('route_deadline')
            return left

        def listeners():
            remaining()
            rows = self.listeners()
            current_boot, now = self.clock.sample()
            if current_boot != boot:
                v.refuse('route_listeners')
            actual = tls.listener_rows(rows,now)
            if rows['started_ns'] < start or any(row not in actual for row in expected.values()):
                v.refuse('route_listeners')
            remaining()

        before = self.readback.read(reservation,frame,target.host)
        if (type(before) is not store.PrivateProspectiveEvidence
                or type(before.expected) is not store.PrivateProbeBinding or before.expected.host != target.host):
            v.refuse('route_evidence')
        for value in (before.runtime_job_id,before.runtime_attempt_id,before.fpm_generation,
                      before.expected.service_id,before.expected.customer_id,before.expected.activation_id,
                      before.expected.job_id,before.expected.attempt_id,before.expected.frontend_generation):
            v.identity(value)
        for value in (before.fpm_evidence_sha256,before.expected.context_sha256,before.expected.receipt_sha256):
            v.sha(value)
        secure = tls.context(target.trust,runtime_abi=self.runtime_abi)
        results = []
        used = set()
        for proto,port in expected:
            listeners()
            challenge = v.sha(self.nonce())
            if challenge in used:
                v.refuse('route_challenge_reused')
            used.add(challenge)
            request = (f'GET {REQUEST_PATH}{challenge} HTTP/1.0\r\nHost: {target.host}'
                       '\r\nConnection: close\r\n\r\n').encode('ascii')
            try:
                with socket.socket(socket.AF_INET,socket.SOCK_STREAM) as raw:
                    raw.settimeout(remaining()); raw.connect((LOOPBACK,port))
                    if proto == 'https':
                        raw.settimeout(remaining())
                        with secure.wrap_socket(raw,server_hostname=target.host) as connection:
                            facts = tls.chain_facts(connection,target.host,target.trust.sha256)
                            wall = self.clock.utc()
                            if (facts['certificate_sha256'] != target.certificate_sha256 or facts['chain_sha256'] != target.chain_sha256
                                    or not facts['not_before_utc_s'] <= wall < facts['not_after_utc_s']):
                                v.refuse('route_certificate')
                            reply = self.exchange(connection,request,remaining)
                    else:
                        reply = self.exchange(raw,request,remaining)
            except OSError as error:
                raise v.a.Denied('frontend_v2_route_io') from error
            listeners()
            body = parse(reply)
            expected_body = store.PrivateProbeHandler.expected_body(before,challenge)
            if body != expected_body or self.readback.read(reservation,frame,target.host) != before:
                v.refuse('route_marker')
            stable = v.decode(body)
            if stable.pop('nonce',None) != challenge:
                v.refuse('route_marker')
            marker = v.prospective_marker_digest(stable['host'],proto,stable['service_id'],stable['customer_id'],
                                                  stable['runtime_attempt_id'],stable['fpm_generation'])
            results.append(Marker(proto,200,v.digest(body),marker))
        remaining()
        return tuple(results)

    @staticmethod
    def exchange(connection, request, remaining):
        connection.settimeout(remaining()); connection.sendall(request)
        data = bytearray()
        while len(data) <= LIMIT:
            connection.settimeout(remaining())
            part = connection.recv(LIMIT+1-len(data))
            if not part:
                return bytes(data)
            data.extend(part)
        v.refuse('route_response_limit')


class _StaticRoutePair:
    """Shared bounded wire evidence, with no authorization or routing scope."""
    status = 403
    path = "/index.php"
    def __init__(self, listeners, *, runtime_abi=None, clock=None):
        self.listeners = listeners
        self.runtime_abi = runtime_abi
        self.clock = clock if clock is not None else tls.Clock()

    refusal = 'default_route'

    def _measure(self, target, expected):
        boot, start = self.clock.sample()
        v.identity(start)
        deadline = time.monotonic() + 3

        def remaining():
            current_boot, now = self.clock.sample()
            left = deadline - time.monotonic()
            if (current_boot != boot or type(now) is not int or not start <= now < start + v.a.LEASE_NS
                    or left <= 0 or tls.namespace() != target.namespace_inode):
                v.refuse(self.refusal + '_deadline')
            return left

        def observed():
            remaining()
            record = self.listeners()
            current_boot, now = self.clock.sample()
            if current_boot != boot:
                v.refuse(self.refusal + '_listeners')
            rows = tls.listener_rows(record, now)
            if record['started_ns'] < start or any(row not in rows for row in expected.values()):
                v.refuse(self.refusal + '_listeners')
            remaining()

        secure = tls.context(target.trust, runtime_abi=self.runtime_abi)
        request = (f'GET {self.path} HTTP/1.0\r\nHost: {target.host}'
                   '\r\nConnection: close\r\n\r\n').encode('ascii')
        responses = []
        for proto, port in expected:
            observed()
            try:
                with socket.socket(socket.AF_INET, socket.SOCK_STREAM) as raw:
                    raw.settimeout(remaining()); raw.connect((LOOPBACK, port))
                    if proto == 'https':
                        raw.settimeout(remaining())
                        with secure.wrap_socket(raw, server_hostname=target.host) as connection:
                            facts = tls.chain_facts(connection, target.host, target.trust.sha256)
                            wall = self.clock.utc()
                            if (facts['certificate_sha256'] != target.certificate_sha256
                                    or facts['chain_sha256'] != target.chain_sha256
                                    or not facts['not_before_utc_s'] <= wall < facts['not_after_utc_s']):
                                v.refuse(self.refusal + '_certificate')
                            reply = ProspectivePair.exchange(connection, request, remaining)
                    else:
                        reply = ProspectivePair.exchange(raw, request, remaining)
            except OSError as error:
                raise v.a.Denied('frontend_v2_' + self.refusal + '_io') from error
            observed()
            responses.append(RouteResponse(proto, self.status, v.digest(parse_response(reply, self.status))))
        end_boot, end = self.clock.sample()
        if end_boot != boot or type(end) is not int or not start <= end < start + v.a.LEASE_NS:
            v.refuse(self.refusal + '_deadline')
        remaining()
        return dict(started_ns=start, completed_ns=end, responses=tuple(responses))


class DefaultRoutePair(_StaticRoutePair):
    """Collect two literal default-route denials, not a full serving scope.

    The approved default hostname must be absent from the current frame; the
    first TLS chain and the live listener identities are independently pinned.
    A network or TLS error never counts as a denial. A trusted root composer
    still needs the remaining route cases and independent authorizer evidence.
    """
    def collect(self, frame, panel_host, target):
        _, manifest, _ = v.checked_frame(frame)
        expected = ProspectivePair.expected(target)
        if target.host in {*v.origin_coverage(manifest, panel_host), v.a.hostname(panel_host)}:
            v.refuse('default_route_covered')
        return self._measure(target, expected)


class HeldRoutePair(_StaticRoutePair):
    """Read explicit 403s for a held name, without inferring an authorizer result.

    A retired route, the panel, or any admission host cannot be substituted.
    The immutable frame may hold the whole service or only an extra name.
    """
    refusal = 'held_route'

    def collect(self, frame, panel_host, target):
        _, manifest, _ = v.checked_frame(frame)
        expected = ProspectivePair.expected(target)
        v.origin_coverage(manifest, panel_host)
        if target.host == panel_host or not any(
            target.host in (row['hosts'] if row['mode'] == 'held' else row.get('held_hosts', ()))
            for row in manifest['routes']
        ):
            v.refuse('held_route_not_held')
        return self._measure(target, expected)


class PanelRoutePair(_StaticRoutePair):
    """Read a fixed non-sensitive marker on the exact approved panel origin."""
    refusal = 'panel_route'
    status = 200
    path = '/sitecritter-frontend-health'

    def collect(self, frame, accepted_raw, profile_raw, target):
        _, manifest, _ = v.checked_frame(frame)
        accepted, plan = v.profile(v.Snapshot(accepted_raw, profile_raw, b'', b'', b'', b''))
        expected = ProspectivePair.expected(target)
        panel = plan['panel_host']
        v.origin_coverage(manifest, panel)
        if (target.host != panel
                or any(manifest[key] != accepted[key] for key in ('profile_sha256', 'bundle_sha256', 'source_sha256'))):
            v.refuse('panel_route_identity')
        approved_tls = plan['expected']['tls']
        expected_routing = plan['expected']['routing']
        if type(approved_tls) is not dict or type(expected_routing) is not dict:
            v.refuse('panel_route_profile')
        wanted = approved_tls.get(panel)
        if (type(wanted) is not dict or wanted.get('sni') != panel or type(target.trust) is not tls.Trust
                or any(wanted.get(field) != measured for field, measured in (
                    ('certificate_sha256', target.certificate_sha256), ('chain_sha256', target.chain_sha256),
                    ('trust_sha256', target.trust.sha256)))):
            v.refuse('panel_route_trust')
        boot, _ = self.clock.sample()
        if boot != accepted['boot_id']:
            v.refuse('panel_route_identity')
        expected_digests = {}
        for protocol in ('http', 'https'):
            row = expected_routing.get('panel:' + protocol)
            if (type(row) is not dict or row.get('host') != panel or row.get('protocol') != protocol
                    or row.get('sni') != (panel if protocol == 'https' else '') or row.get('status') != 200
                    or row.get('handler') != 'panel' or row.get('service_id') != 0 or row.get('customer_id') != 0):
                v.refuse('panel_route_profile')
            expected_digests[protocol] = v.sha(row.get('body_sha256'))
        result = self._measure(target, expected)
        self.verify_marker(result, expected_digests)
        return result

    @staticmethod
    def verify_marker(result, digests):
        rows = result['responses']
        if (tuple(row.protocol for row in rows) != ('http', 'https')
                or any(row.status != 200 or row.body_sha256 != digests[row.protocol] for row in rows)):
            v.refuse('panel_route_marker')
