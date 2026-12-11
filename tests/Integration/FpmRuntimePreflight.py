"""Observe the release-matched Ubuntu FPM and PDO modules without serving."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import sys

sys.dont_write_bytecode = True


FPM_BINARY = "/usr/sbin/php-fpm8.3"
MODULES = ("mysqlnd", "pdo", "pdo_mysql")
OS_RELEASE = "/usr/lib/os-release"
RESOLUTE_FPM_BINARY = "/usr/sbin/php-fpm8.5"
PROFILES = {
    "24.04": ("ubuntu-24.04-php8.3", FPM_BINARY, "/usr/lib/php/20230831"),
    "26.04": ("ubuntu-26.04-php8.5", RESOLUTE_FPM_BINARY, "/usr/lib/php/20250925"),
}
MAX_ARTIFACT_BYTES = 64 * 1024 * 1024
STARTUP_DIAGNOSTIC = re.compile(
    rb"^(?:php\s+)?(?:startup|warning|notice|deprecated|fatal error|parse error)\b",
    re.IGNORECASE,
)
MODULE_LABEL = re.compile(rb"[a-zA-Z0-9][a-zA-Z0-9._ -]*")


class ModuleStartupDiagnostic(ValueError):
    pass


def module_inventory(module_files=(), *, binary=FPM_BINARY):
    if binary not in {value[1] for value in PROFILES.values()}:
        raise ValueError("Unknown fixed diagnostic runtime")
    command = [binary, "-n"]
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
    lines = [line.strip() for line in result.stdout.splitlines() if line.strip()]
    if result.stderr or any(STARTUP_DIAGNOSTIC.match(line) for line in lines):
        raise ModuleStartupDiagnostic("FPM emitted a module startup diagnostic")
    if result.returncode != 0 or not lines or lines[0] != b"[PHP Modules]" or b"[Zend Modules]" not in lines:
        raise ValueError("FPM module diagnostic output was invalid")
    zend = lines.index(b"[Zend Modules]")
    if any(MODULE_LABEL.fullmatch(line) is None for line in lines[1:zend] + lines[zend + 1:]):
        raise ValueError("FPM module diagnostic output was invalid")
    return {line.lower() for line in lines[1:zend]}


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
        return {"status": "observed", **{module: module.encode() in modules for module in MODULES}}

    before = artifacts()
    report["artifacts"] = before
    if before["fpm"]["status"] != "observed":
        report["bare_profile"]["reason"] = "fpm_binary_unavailable"
        return report

    try:
        bare = probe(())
    except ModuleStartupDiagnostic:
        report["bare_profile"]["reason"] = "fpm_startup_diagnostic"
        return report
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
        except ModuleStartupDiagnostic:
            report["explicit_module_probe"]["reason"] = "fpm_startup_diagnostic"
        except (OSError, ValueError, subprocess.TimeoutExpired):
            report["explicit_module_probe"]["reason"] = "fpm_module_diagnostic_failed"

    if artifacts() != before:
        report["artifacts"] = {}
        for probe_name in ("bare_profile", "explicit_module_probe"):
            report[probe_name] = {"status": "unverified", "reason": "artifact_changed_during_diagnostic"}
    return report


def platform_profile(raw):
    # Parse two authoritative fields only. Never source a shell or consume
    # VERSION_CODENAME/extension_dir from mutable environment configuration.
    if type(raw) is not bytes or not 1 <= len(raw) <= 8192:
        return None
    wanted = {}
    for line in raw.split(b"\n"):
        key, separator, value = line.partition(b"=")
        if separator and key in (b"ID", b"VERSION_ID"):
            if key in wanted:
                return None
            if len(value) >= 2 and value[:1] == value[-1:] and value[:1] in (b'"', b"'"):
                value = value[1:-1]
            if not re.fullmatch(rb"[a-z0-9.]+", value):
                return None
            wanted[key] = value.decode("ascii")
    if wanted.get(b"ID") != "ubuntu":
        return None
    return PROFILES.get(wanted.get(b"VERSION_ID"))


def collect_inventory(read, probe):
    try:
        release = read(OS_RELEASE, 0o644, limit=8192)
    except (OSError, RuntimeError):
        release = None
    profile = platform_profile(release)
    if profile is None:
        report = inventory(None, None, None)
        for field in ("bare_profile", "explicit_module_probe"):
            report[field]["reason"] = "unsupported_or_untrusted_ubuntu_release"
        report["runtime_profile"] = None
        return report
    name, binary, modules = profile
    files = {"fpm": (binary, 0o755)}
    files.update((module, (f"{modules}/{module}.so", 0o644)) for module in MODULES)
    report = inventory(files, read, lambda paths: probe(paths, binary=binary))
    report["runtime_profile"] = name
    try:
        current_release = read(OS_RELEASE, 0o644, limit=8192)
    except (OSError, RuntimeError):
        current_release = None
    if current_release != release:
        report["artifacts"] = {}
        report["runtime_profile"] = None
        for field in ("bare_profile", "explicit_module_probe"):
            report[field] = {"status": "unverified", "reason": "release_changed_during_diagnostic"}
    return report


def collect():
    if sys.platform != "linux" or os.geteuid() == 0:
        return inventory(None, None, None)
    native = Path(__file__).resolve().parents[2] / "native"
    sys.path.insert(0, str(native))
    try:
        from control_plane import RootIO
    finally:
        sys.path.pop(0)
    return collect_inventory(RootIO().file, module_inventory)


def print_inventory():
    print(json.dumps(collect(), sort_keys=True), flush=True)


if __name__ == "__main__":
    argparse.ArgumentParser(description=__doc__).parse_args()
    print_inventory()
