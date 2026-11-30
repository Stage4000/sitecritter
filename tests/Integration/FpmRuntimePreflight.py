"""Observe the fixed Ubuntu tenant FPM binary and PDO modules without serving."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import subprocess
import sys

sys.dont_write_bytecode = True


FPM_BINARY = "/usr/sbin/php-fpm8.3"
MODULES = ("pdo", "pdo_mysql")
MAX_ARTIFACT_BYTES = 64 * 1024 * 1024


def module_inventory(module_files=()):
    command = [FPM_BINARY, "-n"]
    for path in module_files:
        command.extend(("-d", "extension=" + path))
    command.append("-m")
    result = subprocess.run(
        command,
        env={"PATH": "/usr/sbin:/usr/bin", "LANG": "C", "LC_ALL": "C"},
        stdin=subprocess.DEVNULL,
        capture_output=True,
        timeout=5,
    )
    if result.returncode != 0 or result.stderr:
        raise ValueError("FPM module diagnostic failed")
    output = result.stdout.strip()
    php, separator, _ = output.partition(b"\n[Zend Modules]")
    lines = php.splitlines()
    if not separator or not lines or lines[0] != b"[PHP Modules]":
        raise ValueError("FPM module diagnostic output was invalid")
    return {line.strip().lower() for line in lines[1:]}


def artifact(path, mode, read):
    try:
        contents = read(path, mode, limit=MAX_ARTIFACT_BYTES)
    except FileNotFoundError:
        return {"path": path, "status": "missing"}
    except (OSError, RuntimeError):
        return {"path": path, "status": "untrusted_or_unreadable"}
    return {"path": path, "status": "observed", "sha256": hashlib.sha256(contents).hexdigest()}


def inventory(files, read, probe):
    """Return observations only. Values from this diagnostic cannot grant admission."""
    report = {
        "scope": "nonserving_tenant_fpm_module_diagnostic",
        "artifacts": {},
        "bare_profile": {"status": "unverified"},
        "explicit_module_probe": {"status": "unverified"},
        "tenant_sql_socket": "unverified",
        "tenant_sql_grants": "unverified",
        "managed_http": "unverified",
    }
    if files is None:
        report["bare_profile"]["reason"] = "unprivileged_linux_required"
        return report

    def artifacts():
        return {name: artifact(path, mode, read) for name, (path, mode) in files.items()}

    def observed(modules):
        return {
            "status": "observed",
            "pdo": b"pdo" in modules,
            "pdo_mysql": b"pdo_mysql" in modules,
        }

    before = artifacts()
    report["artifacts"] = before
    if before["fpm"]["status"] != "observed":
        report["bare_profile"]["reason"] = "fpm_binary_unavailable"
        return report

    try:
        bare = probe(())
    except (OSError, ValueError, subprocess.TimeoutExpired):
        report["bare_profile"]["reason"] = "fpm_module_diagnostic_failed"
        return report

    report["bare_profile"] = observed(bare)
    missing = [module for module in MODULES if module.encode() not in bare]
    if not missing:
        report["explicit_module_probe"] = {"status": "unneeded"}
    elif any(before[module]["status"] != "observed" for module in missing):
        report["explicit_module_probe"]["reason"] = "required_module_file_unavailable"
    else:
        try:
            report["explicit_module_probe"] = observed(probe(tuple(files[name][0] for name in missing)))
        except (OSError, ValueError, subprocess.TimeoutExpired):
            report["explicit_module_probe"]["reason"] = "fpm_module_diagnostic_failed"

    if artifacts() != before:
        report["artifacts"] = {}
        for probe_name in ("bare_profile", "explicit_module_probe"):
            report[probe_name] = {"status": "unverified", "reason": "artifact_changed_during_diagnostic"}
    return report


def collect():
    if sys.platform != "linux" or os.geteuid() == 0:
        return inventory(None, None, None)
    native = Path(__file__).resolve().parents[2] / "native"
    sys.path.insert(0, str(native))
    try:
        from control_plane import EXTENSIONS, RootIO
    finally:
        sys.path.pop(0)
    native_extensions = {Path(path).stem: path for path in EXTENSIONS}
    files = {"fpm": (FPM_BINARY, 0o755)}
    files.update((module, (native_extensions[module], 0o644)) for module in MODULES)
    return inventory(files, RootIO().file, module_inventory)


def print_inventory():
    print(json.dumps(collect(), sort_keys=True), flush=True)


if __name__ == "__main__":
    argparse.ArgumentParser(description=__doc__).parse_args()
    print_inventory()
