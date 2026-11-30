"""Owned descriptor-relative storage for the v2 serving producer/reader.

No directories, acceptance/profile files, bootstrap floor or accounts are created.
An independently accepted root installation must preprovision them. Constructor
root/owner/group substitutions are owned-tree fixtures, never protocol fields.
"""
import contextlib
import dataclasses
import os
from pathlib import PurePosixPath
import stat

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
        accepted, profile = self.inputs(); floor = self.io.owned(v.ROOT + '/floor.json')
        value = v.decode(floor[0])
        if reservation is not None:
            if reservation is not self.reservation or type(reservation) is not Reservation or floor != reservation.held:
                v.refuse('reservation')
            self.io.same(v.ROOT + '/current.json', reservation.proof)
            if (accepted, profile) != reservation.head[:2]:
                v.refuse('reservation_inputs')
            self.anchors = (floor, reservation.proof)
            return accepted, profile, floor[0], reservation.head[3]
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
        self.anchors = (floor, proof)
        return accepted, profile, floor[0], prior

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

    def commit(self, head, snapshot, current):
        if self.anchors is None:
            v.refuse('storage_head')
        floor_owned, proof_owned = self.anchors
        if head[:3] != (snapshot.acceptance, snapshot.profile, floor_owned[0]):
            v.refuse('storage_head')
        value = v.decode(snapshot.floor); number, sequence = value['generation'], value['sequence']
        if v.decode(head[2])['state'] == 'held':
            if self.reservation is None or self.reservation.held != floor_owned:
                v.refuse('reservation')
            self.reservation = None
        prefix = v.ROOT + '/private/'
        current(); self.io.same(v.ROOT + '/floor.json', floor_owned); self.io.same(v.ROOT + '/current.json', proof_owned)
        hold = dict(value, state='pending'); path = prefix + f'hold-{number}-{sequence}.json'
        staged = self.io.write(path, v.canonical(hold))
        held = self.io.replace(v.ROOT + '/floor.json', floor_owned, path, staged)
        # From here every interruption leaves a durable pending floor. No
        # automatic cleanup, acceptance inference or repeat publication follows.
        current()
        for part, raw in (('artifacts', snapshot.artifact), ('manifests', snapshot.manifest)):
            target = v.ROOT + '/' + part + '/' + v.digest(raw) + '.json'
            if head[3] is not None and raw == (head[3].artifact if part == 'artifacts' else head[3].manifest):
                if self.io.read(target, v.LIMIT) != raw:
                    v.refuse('storage_immutable_changed')
            else:
                self.io.write(target, raw)
            current()
        path = prefix + f'proof-{number}-{sequence}.json'; staged = self.io.write(path, snapshot.proof)
        current(); self.io.replace(v.ROOT + '/current.json', proof_owned, path, staged)
        current(); path = prefix + f'commit-{number}-{sequence}.json'; staged = self.io.write(path, snapshot.floor)
        current(); self.io.replace(v.ROOT + '/floor.json', held, path, staged)
        self.anchors = None
