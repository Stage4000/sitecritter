"""Owned descriptor-relative storage for the v2 serving producer/reader.

No directories, acceptance/profile files, bootstrap floor or accounts are created.
An independently accepted root installation must preprovision them. Constructor
root/owner/group substitutions are owned-tree fixtures, never protocol fields.
"""
import contextlib
import dataclasses
import math
import os
from pathlib import PurePosixPath
import re
import secrets
import socket
import stat
import struct
import time

import frontend_listener_observation as listener
import frontend_serving_v2 as v


class OwnedIO:
    def __init__(self, files):
        self.files = files

    def allowed(self, path):
        if path in (v.ACCEPTED, v.PROFILE, v.ROOT + '/floor.json', v.ROOT + '/current.json', v.ROOT + '/private/producer.lock'):
            return
        for part in ('artifacts', 'manifests'):
            prefix = v.ROOT + '/' + part + '/'
            if path.startswith(prefix) and path.endswith('.json'):
                v.sha(path[len(prefix):-5]); return
        prefix = v.ROOT + '/private/'
        if path.startswith(prefix) and path.endswith('.json'):
            import re
            if re.fullmatch(r'(?:reserve|hold|commit|proof)-[1-9][0-9]{0,18}-[1-9][0-9]{0,18}\.json', path[len(prefix):]):
                return
        v.refuse('storage_path')

    @staticmethod
    def identity(info):
        # Permission/ownership drift must not rely on a filesystem advancing
        # ctime between two observations. Keep inode identity first for rename.
        return (info.st_dev, info.st_ino, info.st_size, info.st_mtime_ns, info.st_ctime_ns,
                info.st_uid, info.st_gid, info.st_nlink, info.st_mode)

    def owned(self, path, limit=v.LIMIT, mode=0o644):
        self.allowed(path); parent = self.files.parent(path); leaf = None
        try:
            leaf = os.open(PurePosixPath(path).name, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK, dir_fd=parent)
            before = os.fstat(leaf)
            if (not stat.S_ISREG(before.st_mode) or before.st_uid != self.files.owner or before.st_gid != self.files.group
                    or before.st_nlink != 1 or stat.S_IMODE(before.st_mode) != mode or not 0 < before.st_size <= limit):
                v.refuse('storage_metadata')
            raw = bytearray()
            while len(raw) <= limit:
                part = os.read(leaf, min(65536, limit + 1 - len(raw)))
                if not part:
                    break
                raw.extend(part)
            after = os.fstat(leaf); named = os.stat(PurePosixPath(path).name, dir_fd=parent, follow_symlinks=False)
            if len(raw) != before.st_size or self.identity(before) != self.identity(after) or self.identity(before) != self.identity(named):
                v.refuse('storage_changed')
            self.files.named_parent(path, parent)
            return bytes(raw), self.identity(before)
        finally:
            if leaf is not None:
                os.close(leaf)
            os.close(parent)

    def read(self, path, limit):
        return self.owned(path, limit)[0]

    def same(self, path, expected):
        if expected is None:
            parent = self.files.parent(path)
            try:
                try:
                    os.stat(PurePosixPath(path).name, dir_fd=parent, follow_symlinks=False)
                except FileNotFoundError:
                    return
                v.refuse('storage_collision')
            finally:
                os.close(parent)
        if self.owned(path) != expected:
            v.refuse('storage_changed')

    def write(self, path, raw):
        self.allowed(path)
        if os.geteuid() != self.files.owner or type(raw) is not bytes or not 0 < len(raw) <= v.LIMIT:
            v.refuse('storage_writer')
        parent = self.files.parent(path); leaf = None
        try:
            self.files.named_parent(path, parent)
            leaf = os.open(PurePosixPath(path).name, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o644, dir_fd=parent)
            os.fchmod(leaf, 0o644); info = os.fstat(leaf)
            if info.st_uid != self.files.owner or info.st_gid != self.files.group:
                v.refuse('storage_writer')
            offset = 0
            while offset < len(raw):
                count = os.write(leaf, raw[offset:])
                if count < 1:
                    v.refuse('storage_short_write')
                offset += count
            os.fsync(leaf); os.fsync(parent); self.files.named_parent(path, parent)
        finally:
            if leaf is not None:
                os.close(leaf)
            os.close(parent)
        owned = self.owned(path)
        if owned[0] != raw:
            v.refuse('storage_write_unconfirmed')
        return owned

    def replace(self, path, previous, staged_path, staged):
        # Cooperative root leases and immutable ancestors are required. This is
        # not a kernel inode-CAS against a hostile root rename/unlink attacker.
        if path not in (v.ROOT + '/floor.json', v.ROOT + '/current.json'):
            v.refuse('storage_replace')
        self.same(path, previous); self.same(staged_path, staged)
        parent = self.files.parent(path); staging = self.files.parent(staged_path)
        try:
            self.files.named_parent(path, parent); self.files.named_parent(staged_path, staging)
            self.same(path, previous); self.same(staged_path, staged)
            os.rename(PurePosixPath(staged_path).name, PurePosixPath(path).name, src_dir_fd=staging, dst_dir_fd=parent)
            os.fsync(parent); os.fsync(staging)
            self.files.named_parent(path, parent); self.files.named_parent(staged_path, staging)
        finally:
            os.close(parent); os.close(staging)
        result = self.owned(path)
        if result[0] != staged[0] or result[1][:2] != staged[1][:2]:
            v.refuse('storage_replace_unconfirmed')
        return result

    @contextlib.contextmanager
    def writer_lease(self):
        import fcntl
        path = v.ROOT + '/private/producer.lock'
        if os.geteuid() != self.files.owner:
            v.refuse('storage_writer')
        parent = self.files.parent(path); leaf = None
        try:
            leaf = os.open(PurePosixPath(path).name, os.O_RDWR | os.O_NOFOLLOW | os.O_NONBLOCK, dir_fd=parent)
            before = os.fstat(leaf)
            if (not stat.S_ISREG(before.st_mode) or before.st_uid != self.files.owner or before.st_gid != self.files.group
                    or before.st_nlink != 1 or stat.S_IMODE(before.st_mode) != 0o600):
                v.refuse('storage_lock')
            fcntl.flock(leaf, fcntl.LOCK_EX | fcntl.LOCK_NB)
            named = os.stat(PurePosixPath(path).name, dir_fd=parent, follow_symlinks=False)
            if self.identity(named) != self.identity(before):
                v.refuse('storage_lock_changed')
            self.files.named_parent(path, parent)
            yield
            after = os.fstat(leaf)
            if (self.identity(after) != self.identity(before)
                    or self.identity(after) != self.identity(os.stat(PurePosixPath(path).name, dir_fd=parent, follow_symlinks=False))):
                v.refuse('storage_lock_changed')
            self.files.named_parent(path, parent)
        finally:
            if leaf is not None:
                os.close(leaf)
            os.close(parent)


@dataclasses.dataclass(frozen=True)
class Reservation:
    frame: v.HoldFrame
    head: tuple
    held: tuple
    proof: tuple | None


@dataclasses.dataclass(frozen=True)
class CompletePredecessor:
    """Immutable readback for lock planning, never a reservation or a grant."""
    head: tuple
    floor_identity: tuple
    proof_identity: tuple | None
    service_ids: tuple[int, ...]


@dataclasses.dataclass(frozen=True)
class PrivateProbeBinding:
    """Exact expected evidence only, not a grant, probe response, or wire token."""
    host: str
    service_id: int
    customer_id: int
    activation_id: int
    job_id: int
    attempt_id: int
    frontend_generation: int
    context_sha256: str
    receipt_sha256: str


class PublicationStore(v.Store):
    def __init__(self, io=None):
        self.io = io if io is not None else v.Unavailable()
        super().__init__(self.io)
        self.anchors = None
        self.reservation = None

    def writer_lease(self):
        return self.io.writer_lease()

    def inputs(self):
        return self.io.read(v.ACCEPTED, 8192), self.io.read(v.PROFILE, v.LIMIT)

    def historical(self, snapshot, clock):
        # History never authorizes a request or extends a lease. It preserves the
        # complete prior floor/ownership/cohort for a separately fresh observation.
        return v.validate(snapshot, clock, _historical=True)

    def head(self, clock, reservation=None):
        if reservation is not None:
            accepted, profile = self.inputs(); floor = self.io.owned(v.ROOT + '/floor.json')
            self._assert_reservation(reservation, (accepted, profile), floor)
            self.anchors = (floor, reservation.proof)
            return accepted, profile, floor[0], reservation.head[3]
        head, anchors = self._complete_head(clock)
        self.anchors = anchors
        return head

    def _complete_head(self, clock):
        accepted, profile = self.inputs(); floor = self.io.owned(v.ROOT + '/floor.json')
        value = v.decode(floor[0])
        if value.get('state') != 'complete':
            v.refuse('uncertain')
        if value.get('generation') == 0:
            expected = dict(version=2, state='complete', generation=0, sequence=0, manifest_sha256='0' * 64,
                            artifact_sha256='0' * 64, proof_sha256='0' * 64, previous_generation=0,
                            previous_workers=[], previous_mpm_generation=0, previous_ownership={})
            if value != expected or v.canonical(value) != v.canonical(expected):
                v.refuse('bootstrap_floor')
            self.io.same(v.ROOT + '/current.json', None); prior = None; proof = None
        else:
            proof = self.io.owned(v.ROOT + '/current.json'); prior = self.read()
            self.historical(prior, clock)
            if prior.acceptance != accepted or prior.profile != profile or prior.floor != floor[0] or prior.proof != proof[0]:
                v.refuse('storage_changed')
        return (accepted, profile, floor[0], prior), (floor, proof)

    def complete_predecessor(self, clock):
        """Read an exact complete head without borrowing the writer's anchors.

        The result includes retained and inactive routes for planning service
        locks. The caller must re-read it after acquiring those locks; equal
        bytes are not enough when the owned floor or proof was replaced.
        """
        head, (floor, proof) = self._complete_head(clock)
        accepted, _ = v.profile(v.Snapshot(head[0], head[1], b'', b'', b'', b''))
        boot, now = clock.sample()
        if boot != accepted['boot_id'] or type(now) is not int or not 0 < now <= v.a.MAX_ID:
            v.refuse('predecessor_clock')
        prior = head[3]
        services = set()
        if prior is not None:
            _, manifest, _ = v.pair(prior.artifact, prior.manifest)
            services.update(row['service_id'] for row in manifest['routes'])
            services.update(owner[0] for owner in v.decode(head[2])['previous_ownership'].values())
        self.io.same(v.ROOT + '/floor.json', floor)
        self.io.same(v.ROOT + '/current.json', proof)
        if self.inputs() != head[:2]:
            v.refuse('storage_changed')
        return CompletePredecessor(head, floor[1], proof[1] if proof is not None else None, tuple(sorted(services)))

    def _assert_reservation(self, reservation, inputs, floor):
        self.reserved_frame(reservation)
        if floor != reservation.held:
            v.refuse('reservation')
        self.io.same(v.ROOT + '/current.json', reservation.proof)
        if inputs != reservation.head[:2]:
            v.refuse('reservation_inputs')

    def expected_private_probe_binding(self, reservation, frame, host, clock):
        """Bracket a private probe's expected identity under the original hold.

        Trusted caller owns the source/producer leases, selects a private
        endpoint and must perform fresh SQL/FPM and endpoint checks. This method
        does not call a listener, set writer anchors, open admission or publish.
        """
        held = self.reserved_frame(reservation)
        expected = v.validate_hold(held)
        if expected['mode'] != 'activation':
            v.refuse('probe_hold')
        inputs = self.inputs()
        self._assert_reservation(reservation, inputs, self.io.owned(v.ROOT + '/floor.json'))
        accepted, plan = v.profile(v.Snapshot(*inputs, b'', b'', b'', b''))
        boot, start = clock.sample()
        if boot != accepted['boot_id'] or type(start) is not int or not 0 < start <= v.a.MAX_ID:
            v.refuse('probe_boot')
        _, manifest, contexts = v.checked_frame(frame)
        parent = v.decode(reservation.head[2])
        if (manifest['generation'] != held.generation or manifest['parent_generation'] != parent['generation']
                or any(manifest[key] != accepted[key] for key in ('profile_sha256', 'bundle_sha256', 'source_sha256'))):
            v.refuse('probe_pins')
        v.origin_coverage(manifest, plan['panel_host'])
        leases, _ = v.primary(frame, manifest, contexts, held=held)
        sid = expected['service_id']
        context = contexts[sid]
        host = v.a.hostname(host)
        route = next(row for row in manifest['routes'] if row['service_id'] == sid)
        if ('reproof_of' in context or context['notice_activation_id'] != context['activation_id']
                or leases[str(sid)] != 0 or host not in route['hosts'] or host == plan['panel_host']):
            v.refuse('probe_route')
        # primary() verifies each original observation receipt. Keep the observed
        # receipt digest, not the normalized serving-purpose version it returns.
        rows = v.decode(frame.primary)['rows']
        selected = next(row for row in rows if v.decode(row['context_json'].encode(), 16384, ordered=True)['service_id'] == sid)
        result = PrivateProbeBinding(
            host, sid, expected['customer_id'], expected['activation_id'],
            expected['job_id'], expected['attempt_id'], held.generation,
            v.digest(v.php_json(context)), v.digest(selected['receipt_json'].encode()),
        )
        self._assert_reservation(reservation, self.inputs(), self.io.owned(v.ROOT + '/floor.json'))
        after_boot, end = clock.sample()
        if after_boot != boot or type(end) is not int or not start <= end <= v.a.MAX_ID or end - start >= v.a.LEASE_NS:
            v.refuse('probe_expired')
        return result

    def hold(self, source, policy, clock):
        """Close admission before effects under a fresh trusted pre-transition claim.

        source.collect_hold validates current primary E0 authority; lease_hold
        acquires the normal global/affected service leases. Neither has a default
        implementation. The returned in-process capability cannot be recovered
        from a held file or recreated by a later attempt/process automatically.
        """
        policy.assert_enabled()
        if policy.role != 'root' or self.reservation is not None:
            v.refuse('hold_role')
        frame = source.collect_hold(); claim = v.validate_hold(frame)
        with source.lease_hold(frame), self.writer_lease():
            head = self.head(clock); old = v.decode(head[2]); accepted, _ = v.profile(v.Snapshot(head[0], head[1], b'', b'', b'', b''))
            expected_generation = old['generation'] + 1 if old['generation'] else accepted['minimum_generation']
            if frame.generation != expected_generation:
                v.refuse('hold_generation')
            policy.assert_enabled()
            if source.collect_hold() != frame:
                v.refuse('hold_changed')
            floor, proof = self.anchors
            held = dict(version=2, state='held', generation=frame.generation, sequence=0,
                        reservation=claim, previous_floor=head[2].decode())
            path = v.ROOT + f'/private/reserve-{frame.generation}-{claim["attempt_id"]}.json'
            staged = self.io.write(path, v.canonical(held))
            owned = self.io.replace(v.ROOT + '/floor.json', floor, path, staged)
            reservation = Reservation(frame, head, owned, proof)
            self.reservation = reservation
            return reservation

    def reserved_frame(self, reservation):
        if reservation is not self.reservation or type(reservation) is not Reservation:
            v.refuse('reservation')
        return reservation.frame

    def invalidate(self, reservation):
        if reservation is self.reservation:
            self.reservation = None

    def commit(self, head, snapshot, before_pending, revalidate):
        if self.anchors is None:
            v.refuse('storage_head')
        floor_owned, proof_owned = self.anchors
        if head[:3] != (snapshot.acceptance, snapshot.profile, floor_owned[0]):
            v.refuse('storage_head')
        value = v.decode(snapshot.floor); number, sequence = value['generation'], value['sequence']
        reservation = None
        if v.decode(head[2])['state'] == 'held':
            reservation = self.reservation
            if reservation is None or reservation.held != floor_owned:
                v.refuse('reservation')
        prefix = v.ROOT + '/private/'
        before_pending(); self.io.same(v.ROOT + '/floor.json', floor_owned); self.io.same(v.ROOT + '/current.json', proof_owned)
        hold = dict(value, state='pending'); path = prefix + f'hold-{number}-{sequence}.json'
        staged = self.io.write(path, v.canonical(hold))
        # The last anchored check must still see the original reservation, even
        # if staging itself took time. The writer compares the exact owned floor.
        before_pending()
        self.io.same(v.ROOT + '/current.json', proof_owned)
        held = self.io.replace(v.ROOT + '/floor.json', floor_owned, path, staged)
        if reservation is not None:
            self.invalidate(reservation)
        # The original storage anchor now no longer exists. Re-read full
        # authority under the same leases, not a cached claim or the old floor.
        # Interruption before the complete replacement leaves durable pending.
        revalidate()
        for part, raw in (('artifacts', snapshot.artifact), ('manifests', snapshot.manifest)):
            target = v.ROOT + '/' + part + '/' + v.digest(raw) + '.json'
            if head[3] is not None and raw == (head[3].artifact if part == 'artifacts' else head[3].manifest):
                if self.io.read(target, v.LIMIT) != raw:
                    v.refuse('storage_immutable_changed')
            else:
                self.io.write(target, raw)
            revalidate()
        path = prefix + f'proof-{number}-{sequence}.json'; staged = self.io.write(path, snapshot.proof)
        revalidate(); self.io.replace(v.ROOT + '/current.json', proof_owned, path, staged)
        revalidate(); path = prefix + f'commit-{number}-{sequence}.json'; staged = self.io.write(path, snapshot.floor)
        revalidate(); self.io.replace(v.ROOT + '/floor.json', held, path, staged)
        self.anchors = None

@dataclasses.dataclass(frozen=True)
class PrivateProspectiveEvidence:
    """Broker-internal readback; not a token and not an HTTP decision."""
    expected: PrivateProbeBinding
    runtime_job_id: int
    runtime_attempt_id: int
    fpm_generation: int
    fpm_evidence_sha256: str


class PrivateProspectiveReadback:
    """Bracket fresh private SQL and FPM evidence with the same held floor.

    The trusted composition must supply the root store, the fixed private SQL
    capability and owned FPM reader. This code neither opens a socket nor
    authorizes a request. No deployed/public factory selects it.
    """

    def __init__(self, store, primary, readiness, clock):
        if type(store) is not PublicationStore:
            v.refuse('probe_store')
        self.store, self.primary, self.readiness, self.clock = store, primary, readiness, clock

    @staticmethod
    def check_sql(projection, expected, binding):
        v.keys(projection, v.a.BINDING | {'host', 'frontend_generation'} | v.SQL_EXTRA)
        if (v.a.binding({key: projection[key] for key in v.a.BINDING}) != binding
                or projection['host'] != expected.host
                or type(projection['activation_id']) is not int or projection['activation_id'] != expected.activation_id
                or type(projection['frontend_generation']) is not int or projection['frontend_generation'] != expected.frontend_generation
                or type(projection['activation_lease_sequence']) is not int or projection['activation_lease_sequence'] != 0
                or projection['activation_claim_status'] != 'running'
                or projection['activation_context_sha256'] != expected.context_sha256
                or projection['activation_receipt_sha256'] != expected.receipt_sha256):
            v.refuse('probe_primary')

    def read(self, reservation, frame, host):
        boot, started = self.clock.sample()
        expected = self.store.expected_private_probe_binding(reservation, frame, host, self.clock)
        before = self.readiness.read(expected.service_id)
        binding = v.a.validate_evidence(before, self.clock)
        if (binding['service_id'], binding['customer_id']) != (expected.service_id, expected.customer_id):
            v.refuse('probe_fpm_tenant')
        primary = self.primary.current_armed_probe(expected)
        self.check_sql(primary, expected, binding)
        primary_bytes = v.canonical(primary)
        after = self.readiness.read(expected.service_id)
        if before != after or v.a.validate_evidence(after, self.clock) != binding:
            v.refuse('probe_fpm_changed')
        repeated = self.primary.current_armed_probe(expected)
        self.check_sql(repeated, expected, binding)
        if v.canonical(repeated) != primary_bytes:
            v.refuse('probe_primary_changed')
        if self.store.expected_private_probe_binding(reservation, frame, host, self.clock) != expected:
            v.refuse('probe_held_changed')
        if v.a.validate_evidence(after, self.clock) != binding:
            v.refuse('probe_fpm_changed')
        after_boot, completed = self.clock.sample()
        if (after_boot != boot or type(started) is not int or type(completed) is not int
                or not 0 < started <= completed <= v.a.MAX_ID or completed - started >= v.a.LEASE_NS):
            v.refuse('probe_expired')
        return PrivateProspectiveEvidence(expected, binding['job_id'], binding['attempt_id'], binding['generation'], v.digest(after))

@dataclasses.dataclass(frozen=True)
class PrivateProbePeer:
    """Independently pinned process identity; never deserialized from a probe."""
    pid: int
    started_ticks: int



class PrivateProbeProcessGuard:
    """Verify an externally approved peer against fresh descriptor-based proc data."""

    def __init__(self, expected, boot_id, clock=None, proc=None):
        if (type(expected) is not listener.Process or type(expected.uid) is not int or expected.uid != os.geteuid()
                or type(boot_id) is not str or re.fullmatch('[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}', boot_id) is None):
            v.refuse('probe_peer_process_pin')
        v.identity(expected.pid)
        v.identity(expected.started_ticks)
        v.identity(expected.namespace_inode)
        v.sha(expected.executable_sha256)
        v.sha(expected.argv_sha256)
        self.expected, self.boot_id = expected, boot_id
        self.clock = clock if clock is not None else v.Clock()
        self.proc = proc if proc is not None else listener.LinuxProc()

    def assert_current(self, peer):
        if (type(peer) is not PrivateProbePeer
                or (peer.pid, peer.started_ticks) != (self.expected.pid, self.expected.started_ticks)):
            v.refuse('probe_peer_process_pin')
        boot, started = self.clock.sample()
        if boot != self.boot_id or type(started) is not int or not 0 < started <= v.a.MAX_ID:
            v.refuse('probe_peer_boot')
        try:
            for _ in range(2):
                with self.proc.open(peer.pid) as entry:
                    if entry.process() != self.expected:
                        v.refuse('probe_peer_process_changed')
        except OSError:
            v.refuse('probe_peer_process_io')
        after, finished = self.clock.sample()
        if after != boot or type(finished) is not int or not started <= finished <= v.a.MAX_ID or finished - started >= v.a.LEASE_NS:
            v.refuse('probe_peer_boot')


def private_probe_body(binding):
    """Canonical marker bytes for the already validated private wire binding."""
    keys = ('nonce', 'host', 'service_id', 'customer_id', 'runtime_attempt_id', 'fpm_generation')
    return v.canonical(dict({'purpose': 'private-frontend-probe-body'},
                            **{key: binding[key] for key in keys}))


class PrivateProbeExchange:
    """Bounded client for an independently approved, root-owned Unix peer.

    Creates no listener or files. A protected composer must supply a process
    guard that rechecks the pinned pid/start identity; Linux credentials and
    descriptor-relative checks below additionally bind the connected endpoint.
    A reply is only private probe data, not permission to publish or serve.
    """
    PATH = v.ROOT + '/private/prospective-probe.sock'
    MAX = 8192

    def __init__(self, files, peer, guard):
        if type(peer) is not PrivateProbePeer or files.owner != os.geteuid():
            v.refuse('probe_peer_configuration')
        v.identity(peer.pid)
        v.identity(peer.started_ticks)
        self.files, self.peer, self.guard = files, peer, guard

    def _endpoint(self, fd):
        directory = os.fstat(fd)
        node = os.stat(PurePosixPath(self.PATH).name, dir_fd=fd, follow_symlinks=False)
        owner = self.files.owner, self.files.group
        if (stat.S_IMODE(directory.st_mode) != 0o700 or (directory.st_uid, directory.st_gid) != owner
                or not stat.S_ISSOCK(node.st_mode) or stat.S_IMODE(node.st_mode) != 0o600
                or (node.st_uid, node.st_gid) != owner or node.st_nlink != 1):
            v.refuse('probe_peer_metadata')
        self.files.named_parent(self.PATH, fd)
        return OwnedIO.identity(directory), OwnedIO.identity(node)

    @staticmethod
    def _remaining(deadline):
        remaining = deadline - time.monotonic()
        if remaining <= 0:
            v.refuse('probe_peer_timeout')
        return remaining

    @staticmethod
    def binding(evidence, nonce):
        if type(evidence) is not PrivateProspectiveEvidence:
            v.refuse('probe_peer_evidence')
        v.sha(nonce)
        expected = evidence.expected
        if type(expected) is not PrivateProbeBinding:
            v.refuse('probe_peer_evidence')
        return {
            'nonce': nonce, 'host': v.a.hostname(expected.host), 'service_id': v.identity(expected.service_id),
            'customer_id': v.identity(expected.customer_id), 'activation_id': v.identity(expected.activation_id),
            'job_id': v.identity(expected.job_id), 'attempt_id': v.identity(expected.attempt_id),
            'frontend_generation': v.identity(expected.frontend_generation),
            'context_sha256': v.sha(expected.context_sha256), 'receipt_sha256': v.sha(expected.receipt_sha256),
            'runtime_job_id': v.identity(evidence.runtime_job_id), 'runtime_attempt_id': v.identity(evidence.runtime_attempt_id),
            'fpm_generation': v.identity(evidence.fpm_generation), 'fpm_evidence_sha256': v.sha(evidence.fpm_evidence_sha256),
        }

    @classmethod
    def receive(cls, stream, deadline):
        raw = bytearray()
        while True:
            stream.settimeout(cls._remaining(deadline))
            chunk = stream.recv(cls.MAX + 1 - len(raw))
            if not chunk:
                break
            raw.extend(chunk)
            if len(raw) > cls.MAX:
                v.refuse('probe_peer_size')
        if not raw.endswith(b'\n'):
            v.refuse('probe_peer_frame')
        return v.decode(bytes(raw[:-1]), cls.MAX)

    def exchange(self, evidence, nonce, *, deadline=None):
        now = time.monotonic()
        if deadline is not None and (type(deadline) not in (int, float) or not math.isfinite(deadline)):
            v.refuse('probe_peer_deadline')
        deadline = min(deadline, now + 2) if deadline is not None else now + 2
        binding = self.binding(evidence, nonce)
        payload = v.canonical(dict(binding, version=2, purpose='private-frontend-probe')) + b'\n'
        self._remaining(deadline)
        self.guard.assert_current(self.peer)
        try:
            fd = self.files.parent(self.PATH)
            try:
                before = self._endpoint(fd)
                name = PurePosixPath(self.PATH).name
                with socket.socket(socket.AF_UNIX, socket.SOCK_STREAM) as stream:
                    stream.settimeout(self._remaining(deadline))
                    stream.connect(f'/proc/self/fd/{fd}/{name}')
                    pid, uid, gid = struct.unpack('3i', stream.getsockopt(socket.SOL_SOCKET, socket.SO_PEERCRED, struct.calcsize('3i')))
                    if (pid, uid, gid) != (self.peer.pid, self.files.owner, self.files.group):
                        v.refuse('probe_peer_identity')
                    self.guard.assert_current(self.peer)
                    if before != self._endpoint(fd):
                        v.refuse('probe_peer_changed')
                    stream.settimeout(self._remaining(deadline))
                    stream.sendall(payload)
                    stream.shutdown(socket.SHUT_WR)
                    reply = self.receive(stream, deadline)
                    if before != self._endpoint(fd):
                        v.refuse('probe_peer_changed')
                self.guard.assert_current(self.peer)
                if before != self._endpoint(fd):
                    v.refuse('probe_peer_changed')
            finally:
                os.close(fd)
        except OSError:
            v.refuse('probe_peer_io')
        self._remaining(deadline)
        v.keys(reply, set(binding) | {'version', 'purpose', 'status', 'body_sha256'})
        if (type(reply['version']) is not int or reply['version'] != 2 or reply['purpose'] != 'private-frontend-probe-reply'
                or type(reply['status']) is not int or reply['status'] != 200
                or any(type(reply[key]) is not type(value) or reply[key] != value for key, value in binding.items())):
            v.refuse('probe_peer_binding')
        body = v.sha(reply['body_sha256'])
        if body != v.digest(private_probe_body(binding)):
            v.refuse('probe_peer_body')
        return body

@dataclasses.dataclass(frozen=True)
class PrivateProspectiveProbeResult:
    """Bounded internal measurement; does not switch admission or publish."""
    evidence: PrivateProspectiveEvidence
    body_sha256: str


class PrivateProspectiveProbe:
    def __init__(self, readback, peer):
        if type(readback) is not PrivateProspectiveReadback or type(peer) is not PrivateProbeExchange:
            v.refuse('probe_composition')
        self.readback, self.peer = readback, peer

    def collect(self, reservation, frame, host):
        deadline = time.monotonic() + 2
        before = self.readback.read(reservation, frame, host)
        body = self.peer.exchange(before, secrets.token_hex(32), deadline=deadline)
        after = self.readback.read(reservation, frame, host)
        if after != before:
            v.refuse('probe_observation_changed')
        self.peer._remaining(deadline)
        return PrivateProspectiveProbeResult(before, body)

@dataclasses.dataclass(frozen=True)
class PrivateProbeBody:
    status: int
    body: bytes


class PrivateProbeHandler:
    """Handle one already accepted private Unix stream; no listener or default.

    The caller/guard and endpoint are independently pinned by root composition.
    The endpoint contract is a single controlled, read-only prospective GET,
    never a command, path, or target supplied by the stream.
    """

    def __init__(self, readback, caller, guard, endpoint):
        if type(readback) is not PrivateProspectiveReadback or type(caller) is not PrivateProbePeer:
            v.refuse('probe_handler_configuration')
        v.identity(caller.pid)
        v.identity(caller.started_ticks)
        self.readback, self.caller, self.guard, self.endpoint = readback, caller, guard, endpoint

    @staticmethod
    def expected_body(evidence, nonce):
        return private_probe_body(PrivateProbeExchange.binding(evidence, nonce))

    def handle(self, stream, reservation, frame, host):
        deadline = time.monotonic() + 2
        self.guard.assert_current(self.caller)
        if stream.family != socket.AF_UNIX or stream.type != socket.SOCK_STREAM:
            v.refuse('probe_handler_stream')
        try:
            pid, uid, gid = struct.unpack('3i', stream.getsockopt(socket.SOL_SOCKET, socket.SO_PEERCRED, struct.calcsize('3i')))
            if (pid, uid, gid) != (self.caller.pid, os.geteuid(), os.getegid()):
                v.refuse('probe_handler_caller')
            request = PrivateProbeExchange.receive(stream, deadline)
            if type(request) is not dict:
                v.refuse('probe_handler_request')
            nonce = v.sha(request.get('nonce'))
            before = self.readback.read(reservation, frame, host)
            expected = PrivateProbeExchange.binding(before, nonce)
            if v.canonical(request) != v.canonical(dict(expected, version=2, purpose='private-frontend-probe')):
                v.refuse('probe_handler_binding')
            self.guard.assert_current(self.caller)
            PrivateProbeExchange._remaining(deadline)
            measured = self.endpoint.get(before, nonce, deadline)
            if (type(measured) is not PrivateProbeBody or type(measured.status) is not int or measured.status != 200
                    or type(measured.body) is not bytes or measured.body != self.expected_body(before, nonce)):
                v.refuse('probe_handler_body')
            if self.readback.read(reservation, frame, host) != before:
                v.refuse('probe_handler_changed')
            self.guard.assert_current(self.caller)
            reply = dict(expected, version=2, purpose='private-frontend-probe-reply', status=200,
                         body_sha256=v.digest(measured.body))
            stream.settimeout(PrivateProbeExchange._remaining(deadline))
            stream.sendall(v.canonical(reply) + b'\n')
            stream.shutdown(socket.SHUT_WR)
        except OSError:
            v.refuse('probe_handler_io')
