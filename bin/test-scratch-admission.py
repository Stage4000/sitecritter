#!/usr/bin/env python3
"""Reserve space for cooperating, disposable test jobs on a shared filesystem.

Heavy jobs use independent hosted runners by default. This optional local
admission ledger does not allocate space, clean files, or enforce quotas.
"""
from __future__ import annotations

import argparse
import contextlib
import fcntl
import json
import os
import re
import stat
import sys
import tempfile
from pathlib import Path
from typing import Callable

JOB = re.compile(r"[A-Za-z0-9][A-Za-z0-9_.-]{0,79}\Z")
STATE = "reservations.json"
LOCK = "reservations.lock"


class AdmissionError(RuntimeError):
    """The requested local admission cannot safely be established."""


def _positive(value: int, label: str) -> int:
    if type(value) is not int or value <= 0:
        raise AdmissionError(f"{label} must be a positive measured value")
    return value


def _private_dir(path: Path) -> Path:
    if not path.is_absolute() or path.resolve() != path:
        raise AdmissionError("registry and scratch root must be canonical absolute directories")
    st = path.lstat()
    if not stat.S_ISDIR(st.st_mode) or st.st_uid != os.geteuid() or st.st_mode & 0o077:
        raise AdmissionError("registry and scratch root must be private directories owned by the caller")
    return path


def _private_file(fd: int) -> None:
    st = os.fstat(fd)
    if not stat.S_ISREG(st.st_mode) or st.st_uid != os.geteuid() or st.st_mode & 0o077 or st.st_nlink != 1:
        raise AdmissionError("invalid private ledger file")


class Ledger:
    def __init__(self, registry: Path, scratch_root: Path, reserve_bytes: int, reserve_inodes: int,
                 *, measure: Callable = os.statvfs):
        self.registry = _private_dir(registry)
        self.root = _private_dir(scratch_root)
        if self.registry == self.root or self.registry in self.root.parents or self.root in self.registry.parents:
            raise AdmissionError("registry and scratch root must be separate directories")
        self.device = self.root.stat().st_dev
        if self.registry.stat().st_dev != self.device:
            raise AdmissionError("registry and scratch root must share the same filesystem")
        self.policy = {"version": 1, "device": self.device, "root": str(self.root),
                       "reserve_bytes": _positive(reserve_bytes, "service/rollback byte reserve"),
                       "reserve_inodes": _positive(reserve_inodes, "service/rollback inode reserve")}
        self.measure = measure

    def _job_path(self, job: str) -> Path:
        if not isinstance(job, str) or JOB.fullmatch(job) is None:
            raise AdmissionError("job ID must be a simple, unique directory name")
        return self.root / job

    def _require_empty(self, job: str) -> None:
        path = self._job_path(job)
        try:
            st = path.lstat()
        except FileNotFoundError:
            return
        if not stat.S_ISDIR(st.st_mode) or st.st_uid != os.geteuid() or st.st_dev != self.device:
            raise AdmissionError("scratch target is not an owned directory on the reserved filesystem")
        if any(path.iterdir()):
            raise AdmissionError("scratch target is not empty; retain reservation until verified cleanup")

    @contextlib.contextmanager
    def _locked(self):
        # The fixed lock inode is separate from the atomically replaced state file.
        fd = os.open(self.registry / LOCK, os.O_CREAT | os.O_RDWR | os.O_NOFOLLOW, 0o600)
        try:
            _private_file(fd)
            fcntl.flock(fd, fcntl.LOCK_EX)
            yield
        finally:
            os.close(fd)

    def _load(self) -> dict:
        try:
            fd = os.open(self.registry / STATE, os.O_RDONLY | os.O_NOFOLLOW)
        except FileNotFoundError:
            raise AdmissionError("reservation ledger missing; initialize only a new empty scratch root")
        try:
            _private_file(fd)
            with os.fdopen(fd, "r", encoding="utf-8", closefd=False) as stream:
                data = json.load(stream)
        except (ValueError, UnicodeError) as exc:
            raise AdmissionError("invalid reservation ledger; refusing to allocate") from exc
        finally:
            os.close(fd)
        if not isinstance(data, dict) or set(data) != {"policy", "jobs"} or data["policy"] != self.policy:
            raise AdmissionError("ledger policy differs; no implicit reserve changes")
        if not isinstance(data["jobs"], dict):
            raise AdmissionError("invalid reservation records")
        for job, record in data["jobs"].items():
            self._job_path(job)
            if not isinstance(record, dict) or set(record) != {"bytes", "inodes", "head"}:
                raise AdmissionError("invalid reservation record")
            _positive(record["bytes"], "recorded bytes")
            _positive(record["inodes"], "recorded inodes")
            self._check_head(record["head"])
        return data

    @staticmethod
    def _check_head(head: str) -> None:
        if not isinstance(head, str) or not re.fullmatch(r"[0-9a-f]{40}|[0-9a-f]{64}", head):
            raise AdmissionError("exact Git commit ID required")

    def _save(self, data: dict) -> None:
        # Both temp and destination are in the caller's private ledger directory.
        fd, path = tempfile.mkstemp(prefix=".reservation-", dir=self.registry)
        try:
            with os.fdopen(fd, "w", encoding="utf-8") as stream:
                json.dump(data, stream, sort_keys=True)
                stream.write("\n")
                stream.flush()
                os.fsync(stream.fileno())
            os.replace(path, self.registry / STATE)
            directory = os.open(self.registry, os.O_RDONLY | os.O_DIRECTORY)
            try:
                os.fsync(directory)
            finally:
                os.close(directory)
        finally:
            with contextlib.suppress(FileNotFoundError):
                os.unlink(path)

    def _capacity(self, data: dict) -> dict:
        if self.root.stat().st_dev != self.device or self.registry.stat().st_dev != self.device:
            raise AdmissionError("scratch filesystem changed")
        info = self.measure(self.root)
        if info.f_frsize <= 0 or info.f_bavail < 0 or info.f_favail < 0:
            raise AdmissionError("filesystem capacity observation is unavailable")
        available_bytes = info.f_bavail * info.f_frsize
        available_inodes = info.f_favail
        jobs = data["jobs"].values()
        reserved_bytes = sum(e["bytes"] for e in jobs)
        reserved_inodes = sum(e["inodes"] for e in jobs)
        return {"available_bytes": available_bytes, "available_inodes": available_inodes,
                "reserved_bytes": reserved_bytes, "reserved_inodes": reserved_inodes,
                "service_reserve_bytes": self.policy["reserve_bytes"],
                "service_reserve_inodes": self.policy["reserve_inodes"]}

    def initialize(self) -> dict:
        with self._locked():
            # Missing state is not silently treated as an empty ledger on a restart.
            # Initialize explicitly, only before new fixtures or reservations exist.
            if os.path.lexists(self.registry / STATE) or any(self.root.iterdir()):
                raise AdmissionError("initialize only a new empty scratch root and ledger")
            self._save({"policy": self.policy, "jobs": {}})
            return {"initialized": True, "policy": self.policy}

    def reserve(self, job: str, head: str, peak_bytes: int, peak_inodes: int) -> dict:
        self._check_head(head)
        _positive(peak_bytes, "peak additional bytes")
        _positive(peak_inodes, "peak additional inodes")
        path = self._job_path(job)
        with self._locked():
            data = self._load()
            if job in data["jobs"]:
                raise AdmissionError("job ID already reserved; reconcile before retrying")
            self._require_empty(job)
            capacity = self._capacity(data)
            if (capacity["available_bytes"] - capacity["reserved_bytes"] - peak_bytes
                    < capacity["service_reserve_bytes"]
                    or capacity["available_inodes"] - capacity["reserved_inodes"] - peak_inodes
                    < capacity["service_reserve_inodes"]):
                raise AdmissionError("insufficient shared scratch headroom; use independent hosted runner")
            data["jobs"][job] = {"head": head, "bytes": peak_bytes, "inodes": peak_inodes}
            self._save(data)
            return {"job": job, "scratch": str(path), "head": head, **capacity}

    def release(self, job: str, head: str, *, inactive_verified: bool) -> dict:
        self._check_head(head)
        if inactive_verified is not True:
            raise AdmissionError("verify the fixture process is stopped before release")
        with self._locked():
            data = self._load()
            if job not in data["jobs"] or data["jobs"][job]["head"] != head:
                raise AdmissionError("no exact job/head reservation")
            self._require_empty(job)
            # No fixture files are removed here. Never release based solely on a PID or age.
            del data["jobs"][job]
            self._save(data)
            return {"job": job, "released": True}

    def inspect(self) -> dict:
        with self._locked():
            data = self._load()
            return {"policy": data["policy"], "jobs": data["jobs"], **self._capacity(data)}


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--registry", type=Path, required=True)
    parser.add_argument("--scratch-root", type=Path, required=True)
    parser.add_argument("--service-bytes", type=int, required=True)
    parser.add_argument("--service-inodes", type=int, required=True)
    sub = parser.add_subparsers(dest="action", required=True)
    reserve = sub.add_parser("reserve")
    reserve.add_argument("--job", required=True)
    reserve.add_argument("--head", required=True)
    reserve.add_argument("--peak-bytes", type=int, required=True)
    reserve.add_argument("--peak-inodes", type=int, required=True)
    release = sub.add_parser("release")
    release.add_argument("--job", required=True)
    release.add_argument("--head", required=True)
    release.add_argument("--inactive-verified", action="store_true")
    sub.add_parser("inspect")
    sub.add_parser("initialize")
    args = parser.parse_args()
    try:
        ledger = Ledger(args.registry, args.scratch_root, args.service_bytes, args.service_inodes)
        if args.action == "reserve":
            result = ledger.reserve(args.job, args.head, args.peak_bytes, args.peak_inodes)
        elif args.action == "release":
            result = ledger.release(args.job, args.head, inactive_verified=args.inactive_verified)
        elif args.action == "initialize":
            result = ledger.initialize()
        else:
            result = ledger.inspect()
        print(json.dumps(result, sort_keys=True))
        return 0
    except (AdmissionError, OSError, ValueError) as exc:
        print(f"Local test admission refused: {exc}", file=sys.stderr)
        return 1


if __name__ == "__main__":
    sys.exit(main())
