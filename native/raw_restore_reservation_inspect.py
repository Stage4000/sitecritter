"""Read an exact native restore reservation; never authorize a retry."""

import argparse
import json
import os
import re
import stat

from raw_restore_target import RestoreBinding, SiteIdentity, _validate

CAP = 16 * 1024
DIRECTORY = os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW


def _signature(info):
    return (info.st_dev, info.st_ino, info.st_mode, info.st_uid,
            info.st_nlink, info.st_size, info.st_mtime_ns, info.st_ctime_ns)


def _private(info):
    return info.st_uid == os.geteuid() and not info.st_mode & 0o077


def _unique_object(pairs):
    result = {}
    for key, value in pairs:
        if key in result:
            raise ValueError("duplicate field")
        result[key] = value
    return result


def _recorded_target(receipt, service):
    record = json.loads(receipt.decode("ascii"), object_pairs_hook=_unique_object)
    if (type(record) is not dict or set(record) != {"version", "binding", "state", "automatic_retry"}
            or type(record["version"]) is not int or record["version"] != 1
            or record["state"] != "uncertain" or record["automatic_retry"] is not False):
        return False
    data = record["binding"]
    if type(data) is not dict or set(data) != {"source", "target", "archive_digest", "job", "attempt", "generation"}:
        return False
    binding = RestoreBinding(source=SiteIdentity(**data["source"]), target=SiteIdentity(**data["target"]),
                             archive_digest=data["archive_digest"], job=data["job"],
                             attempt=data["attempt"], generation=data["generation"])
    _validate(binding)
    return binding.target.service == service


def inspect(ledger_fd, service):
    """Return fixed evidence only; all results are non-authorizing."""
    result = {"status": "unverified", "automatic_retry": False}
    if type(service) is not int or not 0 < service < 2**63:
        return result
    target = receipt = None
    name = f"target-{service}"
    try:
        ledger = os.fstat(ledger_fd)
        if not stat.S_ISDIR(ledger.st_mode) or not _private(ledger):
            return result
        try:
            target = os.open(name, DIRECTORY, dir_fd=ledger_fd)
        except FileNotFoundError:
            if _signature(ledger) == _signature(os.fstat(ledger_fd)):
                result["status"] = "not_observed"
            return result
        directory = os.fstat(target)
        if not _private(directory):
            return result
        try:
            entry = os.stat("state.json", dir_fd=target, follow_symlinks=False)
        except FileNotFoundError:
            if _signature(directory) == _signature(os.stat(name, dir_fd=ledger_fd, follow_symlinks=False)):
                result["status"] = "incomplete_reservation"
            return result
        if (not stat.S_ISREG(entry.st_mode) or not _private(entry)
                or entry.st_nlink != 1 or not 0 < entry.st_size <= CAP):
            return result
        receipt = os.open("state.json", os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK, dir_fd=target)
        evidence = os.fstat(receipt)
        if _signature(entry) != _signature(evidence):
            return result
        with os.fdopen(os.dup(receipt), "rb") as stream:
            data = stream.read(CAP + 1)
        if (len(data) != evidence.st_size
                or _signature(evidence) != _signature(os.fstat(receipt))
                or _signature(evidence) != _signature(os.stat("state.json", dir_fd=target, follow_symlinks=False))
                or _signature(directory) != _signature(os.stat(name, dir_fd=ledger_fd, follow_symlinks=False))
                or not _recorded_target(data, service)):
            return result
        result["status"] = "unresolved_reservation"
    except (OSError, ValueError, TypeError, RuntimeError):
        pass
    finally:
        if receipt is not None:
            os.close(receipt)
        if target is not None:
            os.close(target)
    return result


class Parser(argparse.ArgumentParser):
    def error(self, message):
        print('{"status":"unverified","automatic_retry":false}')
        self.exit(2)


def main():
    parser = Parser(description=__doc__)
    parser.add_argument("--ledger", required=True)
    parser.add_argument("--service", required=True)
    args = parser.parse_args()
    result = {"status": "unverified", "automatic_retry": False}
    if (os.path.isabs(args.ledger) and os.path.normpath(args.ledger) == args.ledger
            and not args.ledger.startswith("//") and re.fullmatch(r"[1-9][0-9]{0,18}", args.service)):
        try:
            if os.path.realpath(args.ledger, strict=True) == args.ledger:
                fd = os.open(args.ledger, DIRECTORY)
                try:
                    result = inspect(fd, int(args.service))
                finally:
                    os.close(fd)
        except (OSError, ValueError, RuntimeError):
            pass
    print(json.dumps(result, separators=(",", ":")))
    return {"unverified": 2, "not_observed": 0}.get(result["status"], 1)


if __name__ == "__main__":
    raise SystemExit(main())
