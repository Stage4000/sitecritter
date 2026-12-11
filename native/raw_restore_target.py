"""One-use native raw restore reservation for a prepared, unpublished target.

This does not provision or publish a target. The protected coordinator must own
the target's writer hold for admission and effect execution. The authority and
readback are internal inputs, never client, job-payload or archive metadata.
"""

from dataclasses import asdict, dataclass
import json
import os
import re
import stat

HEX = re.compile(r"[0-9a-f]{64}")


class RestoreTargetDenied(RuntimeError):
    pass


@dataclass(frozen=True)
class SiteIdentity:
    customer: int
    service: int
    uid: int
    files: str
    schema: str


@dataclass(frozen=True)
class RestoreBinding:
    source: SiteIdentity
    target: SiteIdentity
    archive_digest: str
    job: int
    attempt: str
    generation: str


def _validate(binding):
    if type(binding) is not RestoreBinding:
        raise RestoreTargetDenied("Invalid raw restore binding")
    for identity in (binding.source, binding.target):
        if type(identity) is not SiteIdentity:
            raise RestoreTargetDenied("Invalid raw restore identity")
        if not all(type(value) is int and 0 < value < 2**63
                   for value in (identity.customer, identity.service, identity.uid)):
            raise RestoreTargetDenied("Invalid raw restore identity")
        if (type(identity.files) is not str or not identity.files.startswith("/")
                or identity.files == "/" or os.path.normpath(identity.files) != identity.files
                or identity.files.startswith("//") or "\\x00" in identity.files
                or type(identity.schema) is not str
                or re.fullmatch(r"[a-z][a-z0-9_]{0,63}", identity.schema) is None):
            raise RestoreTargetDenied("Invalid raw restore location")
    source, target = binding.source, binding.target
    if (source.customer != target.customer or source.service == target.service
            or source.uid == target.uid or source.schema == target.schema
            or os.path.commonpath([source.files, target.files]) in (source.files, target.files)):
        raise RestoreTargetDenied("Raw restore requires a distinct target for the same customer")
    if (type(binding.job) is not int or not 0 < binding.job < 2**63
            or not all(type(value) is str and HEX.fullmatch(value)
                       for value in (binding.archive_digest, binding.attempt, binding.generation))):
        raise RestoreTargetDenied("Invalid raw restore execution binding")


def reserve_target(ledger_fd, authority, request, verify_private_fresh):
    """Persist a target-wide no-retry reservation before any recovery writes.

    verify_private_fresh(target, generation) must independently verify the held
    generation, target identity, absence of serving and of unexpected data.
    It runs both before and after claiming. A failure after mkdir intentionally
    retains the reservation, including process death before receipt completion.
    A successful return conveys only reservation, not successful restore.
    """
    _validate(authority)
    _validate(request)
    if request != authority:
        raise RestoreTargetDenied("Raw restore request does not match protected authority")
    parent = os.fstat(ledger_fd)
    if not stat.S_ISDIR(parent.st_mode) or parent.st_uid != os.geteuid() or parent.st_mode & 0o077:
        raise RestoreTargetDenied("Raw restore ledger is not private")
    if verify_private_fresh(authority.target, authority.generation) is not True:
        raise RestoreTargetDenied("Raw restore target is not fresh and private")
    name = f"target-{authority.target.service}"
    try:
        os.mkdir(name, mode=0o700, dir_fd=ledger_fd)
    except FileExistsError as exc:
        raise RestoreTargetDenied("Raw restore target already has an unresolved reservation") from exc
    os.fsync(ledger_fd)
    reservation = os.open(name, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW, dir_fd=ledger_fd)
    try:
        fd = os.open("state.json", os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW,
                     0o600, dir_fd=reservation)
        with os.fdopen(fd, "w", encoding="ascii") as stream:
            json.dump({"version": 1, "binding": asdict(authority), "state": "uncertain",
                       "automatic_retry": False}, stream, sort_keys=True, separators=(",", ":"))
            stream.flush()
            os.fsync(stream.fileno())
        os.fsync(reservation)
        if verify_private_fresh(authority.target, authority.generation) is not True:
            raise RestoreTargetDenied("Raw restore target changed after reservation")
    finally:
        os.close(reservation)
