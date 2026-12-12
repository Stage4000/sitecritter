"""Read fixed MariaDB confinement evidence; no commissioning or service change."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess

UNIT = "mariadb.service"
PROPERTIES = ("LoadState", "ActiveState", "SubState", "MainPID", "NeedDaemonReload",
              "ControlGroup", "ProtectSystem", "PrivateTmp")
CGROUP = "/system.slice/mariadb.service"
BOOT = re.compile(r"[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}")
PROFILE = re.compile(r"[A-Za-z0-9/_.-]{1,160}")
SYSTEM = ("yes", "full", "strict")
TMP = ("yes", "disconnected")
LIMIT = 8192


class ObservationDenied(RuntimeError):
    """Internal errors carry only fixed reason codes."""


def read_bounded(path):
    with Path(path).open("rb") as stream:
        data = stream.read(LIMIT + 1)
    if len(data) > LIMIT:
        raise ObservationDenied("oversized_evidence")
    return data.decode("ascii")


def loaded_properties():
    return subprocess.run(
        ["/usr/bin/systemctl", "--system", "--no-pager", "show", UNIT,
         *("--property=" + key for key in PROPERTIES)],
        cwd="/", env={"PATH": "/usr/bin:/bin", "LANG": "C", "LC_ALL": "C"},
        capture_output=True, check=True, timeout=5,
    ).stdout.decode("ascii")


def parse_properties(text):
    if len(text) > LIMIT:
        raise ObservationDenied("invalid_unit_observation")
    properties = {}
    for line in text.splitlines():
        key, sep, value = line.partition("=")
        if sep != "=" or key not in PROPERTIES or key in properties or not value:
            raise ObservationDenied("invalid_unit_observation")
        properties[key] = value
    if set(properties) != set(PROPERTIES):
        raise ObservationDenied("invalid_unit_observation")
    return properties


def checked_boot(read):
    boot_id = read("/proc/sys/kernel/random/boot_id").removesuffix("\n")
    if not BOOT.fullmatch(boot_id):
        raise ObservationDenied("missing_boot_identity")
    return boot_id


def checked_process(pid, profile, read, readlink):
    process = "/proc/" + pid
    raw_stat = read(process + "/stat").removesuffix("\n")
    end = raw_stat.rfind(")")
    fields = raw_stat[end + 1:].split()
    if (not raw_stat.startswith(pid + " (") or end < 0 or len(fields) <= 19
            or not re.fullmatch(r"[1-9][0-9]{0,19}", fields[19])):
        raise ObservationDenied("missing_process_identity")
    if readlink(process + "/exe") != "/usr/sbin/mariadbd":
        raise ObservationDenied("unexpected_process_executable")
    if read(process + "/cgroup").splitlines() != ["0::" + CGROUP]:
        raise ObservationDenied("unexpected_process_cgroup")
    state = read(process + "/attr/apparmor/current").removesuffix("\n")
    if state != profile + " (enforce)":
        raise ObservationDenied("apparmor_not_enforcing_expected_profile")
    return fields[19]


def observe(prior, profile, protect_system, private_tmp, *,
            read=read_bounded, readlink=os.readlink, properties=loaded_properties):
    base = {"acceptance_issued": False, "scope": "mariadb_confinement_only"}
    if (not BOOT.fullmatch(prior) or not PROFILE.fullmatch(profile) or profile == "unconfined"
            or protect_system not in SYSTEM or private_tmp not in TMP):
        return base | {"status": "unverified", "reason": "invalid_expected_policy"}
    try:
        release = read("/usr/lib/os-release").splitlines()
        if "ID=ubuntu" not in release or 'VERSION_ID="26.04"' not in release:
            raise ObservationDenied("not_ubuntu_26_04")
        boot = checked_boot(read)
        if boot == prior:
            raise ObservationDenied("original_boot_still_running")

        def snapshot():
            unit = parse_properties(properties())
            if (unit["LoadState"] != "loaded" or unit["ActiveState"] != "active"
                    or unit["SubState"] != "running" or unit["NeedDaemonReload"] != "no"
                    or unit["ControlGroup"] != CGROUP
                    or not re.fullmatch(r"[1-9][0-9]{0,9}", unit["MainPID"])
                    or unit["MainPID"] == "1"):
                raise ObservationDenied("unit_not_ready_to_observe")
            if unit["ProtectSystem"] != protect_system or unit["PrivateTmp"] != private_tmp:
                raise ObservationDenied("loaded_unit_policy_differs")
            start = checked_process(unit["MainPID"], profile, read, readlink)
            return unit, start

        before = snapshot()
        if snapshot() != before or checked_boot(read) != boot:
            raise ObservationDenied("observation_changed")
        return base | {"status": "verified", "boot_sha256": hashlib.sha256(boot.encode("ascii")).hexdigest()}
    except ObservationDenied as error:
        return base | {"status": "unverified", "reason": str(error)}
    except (OSError, ValueError, subprocess.SubprocessError):
        return base | {"status": "unverified", "reason": "evidence_unavailable"}


class Parser(argparse.ArgumentParser):
    def error(self, message):
        print('{"status":"unverified","acceptance_issued":false,"reason":"invalid_expected_policy"}')
        self.exit(2)


def main():
    parser = Parser(description=__doc__)
    parser.add_argument("--previous-boot-id", required=True)
    parser.add_argument("--profile", required=True)
    parser.add_argument("--protect-system", required=True)
    parser.add_argument("--private-tmp", required=True)
    args = parser.parse_args()
    result = observe(args.previous_boot_id, args.profile, args.protect_system, args.private_tmp)
    print(json.dumps(result, separators=(",", ":")))
    return 0 if result["status"] == "verified" else 2


if __name__ == "__main__":
    raise SystemExit(main())
