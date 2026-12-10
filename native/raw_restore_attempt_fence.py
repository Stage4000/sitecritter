"""Single-use private-restore attempt journal; no executor or public entry."""
from contextlib import ExitStack
from dataclasses import asdict, dataclass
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
