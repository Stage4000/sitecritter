"""Read-only filesystem evidence for a separately prepared restore target.

Caller must provide a trusted preparation Target, trusted directory ownership
specs, and the real unpublished-runtime guard. This observer does not lock
out writers, inspect SQL, grant restore authority, or carry out a restore.
"""
from contextlib import ExitStack
import hashlib
import os
import stat

from preparation_broker import Refused, Target, canonical, positive

_FLAGS = os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW | os.O_CLOEXEC
_NAMES = ("public", "data")


def _open(stack, name, parent=None):
    fd = os.open(name, _FLAGS, dir_fd=parent)
    stack.callback(os.close, fd)
    return fd


def _mount(fd):
    with open(f"/proc/self/fdinfo/{fd}", "r", encoding="ascii") as info:
        values = [line.split(":", 1)[1].strip() for line in info if line.startswith("mnt_id:")]
    if len(values) != 1 or not values[0].isdigit() or int(values[0]) <= 0:
        raise Refused("destination_mount_unverified")
    return int(values[0])


def _identity(fd, expected=None):
    info = os.fstat(fd)
    ownership = (info.st_uid, info.st_gid, stat.S_IMODE(info.st_mode))
    if expected is not None and ownership != expected:
        raise Refused("destination_directory_metadata")
    return (info.st_dev, info.st_ino, _mount(fd), *ownership,
            info.st_ctime_ns, info.st_mtime_ns)


def _empty(fd):
    # Scan at most one entry and never open tenant content (including dotfiles).
    with os.scandir(fd) as entries:
        if next(entries, None) is not None:
            raise Refused("destination_not_empty")


def observe(source_service_id, source_customer_id, target, ownership, guard):
    """Return a fingerprint of repeated observations, not an authority token.

    Directory timestamps can share a clock tick. The digest is not proof that
    nothing wrote between observations, or that the target remains empty.
    A future effect must hold independent runtime and write exclusion."""
    if (type(target) is not Target or not all(map(positive, (source_service_id,
            source_customer_id, target.service_id, target.customer_id)))
            or source_service_id == target.service_id or source_customer_id != target.customer_id
            or not os.path.isabs(target.sites) or os.path.realpath(target.sites) != target.sites):
        raise Refused("destination_binding")
    if (type(ownership) is not dict or set(ownership) != {"jail", *_NAMES}
            or any(type(spec) is not tuple or len(spec) != 3
                   or any(type(value) is not int or value < 0 for value in spec)
                   for spec in ownership.values())):
        raise Refused("destination_directory_policy")
    try:
        with ExitStack() as stack:
            def collect():
                root = _open(stack, target.sites)
                root_id = _identity(root)
                jail = _open(stack, f"service-{target.service_id}", root)
                folders = {name: _open(stack, name, jail) for name in _NAMES}
                ids = {"jail": _identity(jail, ownership["jail"])}
                for name, fd in folders.items():
                    before = _identity(fd, ownership[name])
                    _empty(fd)
                    ids[name] = _identity(fd, ownership[name])
                    if ids[name] != before:
                        raise Refused("destination_changed")
                if any(item[0] != root_id[0] or item[2] != root_id[2] for item in ids.values()):
                    raise Refused("destination_mount_boundary")
                if len({item[:2] for item in ids.values()}) != len(ids):
                    raise Refused("destination_directory_alias")
                return {"root": root_id[:3], **ids}

            guard.check(target)
            first = collect()
            guard.check(target)
            if collect() != first:
                raise Refused("destination_changed")
            guard.check(target)
            if collect() != first:
                raise Refused("destination_changed")
    except OSError as error:
        raise Refused("destination_observation_failed") from error
    payload = {"version": 1, "scope": "empty_public_and_data_only",
               "source_service_id": source_service_id, "customer_id": target.customer_id,
               "destination_service_id": target.service_id,
               "directories": first}
    return {"version": 1, "filesystem_sha256": hashlib.sha256(canonical(payload).encode()).hexdigest(),
            "restore_authorized": False}
