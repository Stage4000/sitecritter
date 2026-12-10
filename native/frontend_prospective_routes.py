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
class AuthorizerDecision:
    """Independent private authorizer observation, not a tenant response field."""
    host: str
    protocol: str
    service_id: int
    customer_id: int
    generation: int
    allowed: bool
    challenge_sha256: str
    boot_id: str
    observed_ns: int


@dataclasses.dataclass(frozen=True)
class BoundMarker:
    marker: Marker
    decision: AuthorizerDecision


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
        return self._collect(reservation, frame, target, None)

    def collect_bound(self, reservation, frame, target, authorizer_receipt):
        """Require an independent, nonce-bound observation for each positive probe.

        A trusted caller must pin the receipt reader to the protected FastCGI
        decision stream. It must not synthesize evidence from expected values
        or read it from the tenant response. This is not a full routing scope.
        """
        if not callable(authorizer_receipt):
            v.refuse('route_authorizer_receipt')
        return self._collect(reservation, frame, target, authorizer_receipt)

    @staticmethod
    def checked_decision(receipt, evidence, proto, challenge_hash, boot, started, completed):
        expected = evidence.expected
        if (type(receipt) is not AuthorizerDecision or receipt.host != expected.host
                or receipt.protocol != proto or receipt.allowed is not True or receipt.boot_id != boot
                or receipt.challenge_sha256 != challenge_hash
                or type(receipt.observed_ns) is not int or not started <= receipt.observed_ns <= completed):
            v.refuse('route_authorizer_receipt')
        for value, wanted in ((receipt.service_id, expected.service_id),
                              (receipt.customer_id, expected.customer_id),
                              (receipt.generation, expected.frontend_generation)):
            if type(value) is not int or value != wanted:
                v.refuse('route_authorizer_receipt')
        return receipt

    def _collect(self, reservation, frame, target, authorizer_receipt):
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
            probe_boot, probe_started = self.clock.sample() if authorizer_receipt is not None else (boot,start)
            if probe_boot != boot or type(probe_started) is not int or probe_started < start:
                v.refuse('route_deadline')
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
            captured = Marker(proto,200,v.digest(body),marker)
            if authorizer_receipt is None:
                results.append(captured)
                continue
            completed_boot, probe_completed = self.clock.sample()
            if (completed_boot != boot or type(probe_completed) is not int
                    or not probe_started <= probe_completed < start + v.a.LEASE_NS):
                v.refuse('route_deadline')
            challenge_hash = v.digest(challenge.encode('ascii'))
            try:
                receipt = authorizer_receipt(challenge_hash)
            except Exception as error:
                raise v.a.Denied('frontend_v2_route_authorizer_receipt') from error
            decision = self.checked_decision(receipt,before,proto,challenge_hash,boot,probe_started,probe_completed)
            remaining()
            results.append(BoundMarker(captured,decision))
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


class _ProfileDenialPair(_StaticRoutePair):
    """Bind static refusal evidence to already approved host and response pins.

    The composer still supplies independently approved TLS trust for denied
    hosts and validates the live cohort and authorizer separately. This is not
    a complete routing observation and never activates a service.
    """
    def collect_pinned(self, frame, accepted_raw, profile_raw, target):
        _, manifest, _ = v.checked_frame(frame)
        accepted, plan = v.profile(v.Snapshot(accepted_raw, profile_raw, b'', b'', b'', b''))
        expected = ProspectivePair.expected(target)
        prefix = self._denial_case(manifest, plan['panel_host'], target.host)
        boot, _ = self.clock.sample()
        if (boot != accepted['boot_id'] or manifest['generation'] < accepted['minimum_generation']
                or any(manifest[key] != accepted[key] for key in ('profile_sha256', 'bundle_sha256', 'source_sha256'))):
            v.refuse(self.refusal + '_identity')
        routing = plan['expected']['routing']
        listener_pins = plan['expected']['listeners']
        if type(routing) is not dict or type(listener_pins) is not list or not 1 <= len(listener_pins) <= 16:
            v.refuse(self.refusal + '_profile')
        canonical_pins = [v.canonical(row) for row in listener_pins]
        if any(canonical_pins.count(v.canonical(row)) != 1 for row in expected.values()):
            v.refuse(self.refusal + '_profile')
        expected_digests = {}
        for protocol in ('http', 'https'):
            row = routing.get(prefix + ':' + protocol)
            if (type(row) is not dict or row.get('host') != target.host or row.get('protocol') != protocol
                    or row.get('sni') != (target.host if protocol == 'https' else '')
                    or type(row.get('status')) is not int or row['status'] != 403
                    or row.get('handler') != 'denied'
                    or any(type(row.get(key)) is not int or row[key] != 0 for key in ('service_id', 'customer_id'))):
                v.refuse(self.refusal + '_profile')
            expected_digests[protocol] = v.sha(row.get('body_sha256'))
        result = self._measure(target, expected)
        final_boot, _ = self.clock.sample()
        if final_boot != boot:
            v.refuse(self.refusal + '_identity')
        rows = result['responses']
        if (tuple(row.protocol for row in rows) != ('http', 'https')
                or any(row.status != 403 or row.body_sha256 != expected_digests[row.protocol] for row in rows)):
            v.refuse(self.refusal + '_marker')
        return result


class DefaultRoutePair(_ProfileDenialPair):
    """Collect two literal default-route denials, not a full serving scope.

    The approved default hostname must be absent from the current frame; the
    first TLS chain and the live listener identities are independently pinned.
    A network or TLS error never counts as a denial. A trusted root composer
    still needs the remaining route cases and independent authorizer evidence.
    """
    def collect(self, frame, panel_host, target):
        _, manifest, _ = v.checked_frame(frame)
        expected = ProspectivePair.expected(target)
        self._denial_case(manifest, panel_host, target.host)
        return self._measure(target, expected)

    @staticmethod
    def _denial_case(manifest, panel_host, hostname):
        if hostname in {*v.origin_coverage(manifest, panel_host), v.a.hostname(panel_host)}:
            v.refuse('default_route_covered')
        return 'default'


class HeldRoutePair(_ProfileDenialPair):
    """Read explicit 403s for a held name, without inferring an authorizer result.

    A retired route, the panel, or any admission host cannot be substituted.
    The immutable frame may hold the whole service or only an extra name.
    """
    refusal = 'held_route'

    def collect(self, frame, panel_host, target):
        _, manifest, _ = v.checked_frame(frame)
        expected = ProspectivePair.expected(target)
        self._denial_case(manifest, panel_host, target.host)
        return self._measure(target, expected)

    @staticmethod
    def _denial_case(manifest, panel_host, hostname):
        v.origin_coverage(manifest, panel_host)
        if hostname == panel_host or not any(
            hostname in (row['hosts'] if row['mode'] == 'held' else row.get('held_hosts', ()))
            for row in manifest['routes']
        ):
            v.refuse('held_route_not_held')
        return hostname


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
