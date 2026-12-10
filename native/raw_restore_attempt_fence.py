"""Single-use private-restore attempt journal; no executor or public entry."""
from contextlib import ExitStack
from dataclasses import asdict, dataclass
from hashlib import sha256
from hmac import compare_digest
import fcntl
import os
import re
import stat

from preparation_broker import Refused, canonical, positive


_DIRECTORY = os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW | os.O_CLOEXEC
_DIGEST = re.compile(r"[0-9a-f]{64}")


@dataclass(frozen=True)
class Binding:
    restore_request_id: int
    job_id: int
    attempt_id: int
    customer_id: int
    source_service_id: int
    destination_service_id: int
    reviewed_sha256: str

    def encoded(self):
        fields = asdict(self)
        digest = fields.pop("reviewed_sha256")
        if (not all(map(positive, fields.values())) or self.source_service_id == self.destination_service_id
                or type(digest) is not str or not _DIGEST.fullmatch(digest) or digest == "0" * 64):
            raise Refused("restore_attempt_binding")
        return (canonical({"version": 1, "state": "reserved_no_replay", **fields, "reviewed_sha256": digest}) + "\n").encode("ascii")


def _directory(stack, directory, owner):
    path = os.fspath(directory)
    if not isinstance(path, str) or not os.path.isabs(path) or os.path.realpath(path) != path:
        raise Refused("restore_attempt_journal_path")
    fd = os.open(directory, _DIRECTORY)
    stack.callback(os.close, fd)
    info = os.fstat(fd)
    if info.st_uid != owner or stat.S_IMODE(info.st_mode) != 0o700:
        raise Refused("restore_attempt_journal_owner")
    if any(name.startswith("system.posix_acl_") for name in os.listxattr(fd)):
        raise Refused("restore_attempt_journal_acl")
    return fd, (info.st_dev, info.st_ino)


def reserve_once(directory, binding, *, owner=0):
    """Claim the destination before effects; any prior marker refuses replay.

    The caller must independently hold the worker/runtime/write authority and
    prove the exact plan immediately before invoking this. This does not grant
    that authority or assert the destination is empty. The directory is a
    protected local journal path, not a worker/tenant/HTTP request argument.
    Any observable partial marker holds the destination for reconciliation.
    Do not enable effects unless this returns on reliable, non-rollback local storage.
    """
    if type(binding) is not Binding or type(owner) is not int or owner < 0:
        raise Refused("restore_attempt_binding")
    data = binding.encoded()
    marker = f"destination-{binding.destination_service_id}.json"
    try:
        with ExitStack() as stack:
            fd, identity = _directory(stack, directory, owner)
            try:
                record = os.open(marker, os.O_WRONLY | os.O_CREAT | os.O_EXCL |
                                 os.O_NOFOLLOW | os.O_CLOEXEC, 0o600, dir_fd=fd)
            except FileExistsError:
                raise Refused("restore_attempt_replay_or_unresolved") from None
            stack.callback(os.close, record)
            opened = os.fstat(record)
            if (opened.st_uid != owner or opened.st_nlink != 1 or
                    stat.S_IMODE(opened.st_mode) != 0o600 or os.write(record, data) != len(data)):
                raise Refused("restore_attempt_commit_uncertain")
            os.fsync(record)
            os.fsync(fd)
            current = os.stat(marker, dir_fd=fd, follow_symlinks=False)
            named = os.stat(directory, follow_symlinks=False)
            if ((current.st_dev, current.st_ino) != (opened.st_dev, opened.st_ino)
                    or (named.st_dev, named.st_ino) != identity):
                raise Refused("restore_attempt_commit_uncertain")
    except OSError:
        # Never unlink a partial record, replace it, or turn it into a retry.
        raise Refused("restore_attempt_journal_unavailable") from None
    return {"version": 1, "outcome": "reserved_no_replay", "restore_authorized": False}


def _read_exact(stack, directory, name, owner, expected, *, missing_ok=False):
    try:
        fd = os.open(name, os.O_RDONLY | os.O_CLOEXEC | os.O_NOFOLLOW | os.O_NONBLOCK, dir_fd=directory)
    except FileNotFoundError:
        if missing_ok:
            return None
        raise Refused("restore_attempt_reservation_unconfirmed") from None
    stack.callback(os.close, fd)
    info = os.fstat(fd)
    if (not stat.S_ISREG(info.st_mode) or info.st_uid != owner or info.st_nlink != 1
            or stat.S_IMODE(info.st_mode) != 0o600 or info.st_size != len(expected)):
        raise Refused("restore_attempt_evidence_unconfirmed")
    raw = os.read(fd, len(expected) + 1)
    saved = os.fstat(fd)
    named = os.stat(name, dir_fd=directory, follow_symlinks=False)
    if (not compare_digest(raw, expected)
            or (info.st_dev, info.st_ino, info.st_ctime_ns, info.st_size)
            != (saved.st_dev, saved.st_ino, saved.st_ctime_ns, saved.st_size)
            or (info.st_dev, info.st_ino) != (named.st_dev, named.st_ino)):
        raise Refused("restore_attempt_evidence_unconfirmed")
    return fd


@dataclass(frozen=True)
class Pair:
    """Neutral content fingerprints, independent of site name and ownership."""
    public_files_sha256: str
    mariadb_content_sha256: str

    def encoded(self):
        values = asdict(self)
        if any(type(d) is not str or not _DIGEST.fullmatch(d) or d == "0" * 64 for d in values.values()):
            raise Refused("restore_attempt_readback_unconfirmed")
        return canonical(values)


def _completion(binding, expected):
    marker = binding.encoded()
    payload = canonical({"version": 1, "state": "verified_held_result",
                          "reservation_sha256": sha256(marker).hexdigest(),
                          "pair_sha256": sha256(expected.encoded().encode("ascii")).hexdigest()})
    return marker, (payload + "\n").encode("ascii")


def _result(outcome):
    return {"version": 1, "outcome": outcome, "restore_authorized": False, "public_delivery_authorized": False}


def verified_result(directory, binding, expected, observed=None, *, owner=0):
    """Read, or retain, the exact two-part result of a private held restore.

    Before a write, a trusted restore worker must hold the destination and take
    independent readback of both components. Expected neutral hashes must come
    from the reviewed capture, never from destination observations. Report
    verified content only; remain held for separate public-delivery approval.
    A lost or partial operation does not write a result, remove the fence or
    become eligible for replay.
    """
    if (type(binding) is not Binding or type(expected) is not Pair
            or observed is not None and type(observed) is not Pair
            or type(owner) is not int or owner < 0):
        raise Refused("restore_attempt_binding")
    if observed is not None and not compare_digest(expected.encoded(), observed.encoded()):
        raise Refused("restore_attempt_readback_unconfirmed")
    marker, data = _completion(binding, expected)
    name = f"destination-{binding.destination_service_id}.json"
    complete = f"destination-{binding.destination_service_id}.verified.json"
    try:
        with ExitStack() as stack:
            fd, identity = _directory(stack, directory, owner)
            reservation = _read_exact(stack, fd, name, owner, marker)
            try:
                fcntl.flock(reservation, fcntl.LOCK_EX | fcntl.LOCK_NB)
            except BlockingIOError:
                raise Refused("restore_attempt_result_busy") from None
            pending = f"{complete}.pending"
            try:
                os.stat(pending, dir_fd=fd, follow_symlinks=False)
            except FileNotFoundError:
                pass
            else:
                raise Refused("restore_attempt_commit_uncertain")
            if _read_exact(stack, fd, complete, owner, data, missing_ok=True) is not None:
                result = "verified_held_result"
            elif observed is None:
                result = "reserved_unconfirmed"
            else:
                out = os.open(pending, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW |
                              os.O_CLOEXEC, 0o600, dir_fd=fd)
                stack.callback(os.close, out)
                written = os.fstat(out)
                if (written.st_uid != owner or written.st_nlink != 1 or stat.S_IMODE(written.st_mode) != 0o600
                        or os.write(out, data) != len(data)):
                    raise Refused("restore_attempt_commit_uncertain")
                os.fsync(out)
                os.fsync(fd)
                os.link(pending, complete, src_dir_fd=fd, dst_dir_fd=fd, follow_symlinks=False)
                # The complete name is made durable before removing the
                # interruption marker. Any surviving pending name is held.
                os.fsync(fd)
                os.unlink(pending, dir_fd=fd)
                os.fsync(fd)
                _read_exact(stack, fd, complete, owner, data)
                result = "verified_held_result"
            named = os.stat(directory, follow_symlinks=False)
            if (named.st_dev, named.st_ino) != identity:
                raise Refused("restore_attempt_evidence_unconfirmed")
            _read_exact(stack, fd, name, owner, marker)
    except OSError:
        raise Refused("restore_attempt_journal_unavailable") from None
    return _result(result)
