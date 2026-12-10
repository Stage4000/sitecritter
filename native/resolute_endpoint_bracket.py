"""Join independent native endpoint and effective-unit observations.

The callers supply protected read-only probes and separate operator pins.
This component never binds sockets, edits a unit, or issues acceptance.
"""
import re

from native import control_plane as control
from native import request_admission as admission


class ScopeUnconfirmed(ValueError):
    pass


_UNITS = {
    "sitecritter-native-control.socket": (control.CONTROL + " (Stream)", "sitecritter-native-control.service"),
    "sitecritter-native-admission.socket": ("127.0.0.1:991 (Stream)", "sitecritter-native-admission.service"),
}
_UNIT_PINS = {"/usr/bin/systemctl", *("/etc/systemd/system/" + name for name in _UNITS)}
_UUID = re.compile("[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}")
_INTERVAL = {"boot_id", "started_ns", "completed_ns"}
_ENDPOINT = _INTERVAL | {"namespace_inode", "holder_pid", "holder_started_ticks",
                         "holder_executable_sha256", "holder_argv_sha256",
                         "control", "admission", "unprivileged_port_start"}
_SYSTEMD = _INTERVAL | {"units", "pinned_sha256"}
_PLAN = {"boot_id", "namespace_inode", "holder_executable_sha256", "holder_argv_sha256",
         "control_gid", "unit_pins"}


def _exact(value, fields, why):
    if type(value) is not dict or set(value) != fields:
        raise ScopeUnconfirmed(why)
    return value


def _sha(value):
    return type(value) is str and bool(re.fullmatch("[0-9a-f]{64}", value)) and value != "0" * 64


def _positive(value):
    return type(value) is int and value > 0


def _stable_endpoint(value, plan):
    endpoint = _exact(value, _ENDPOINT, "endpoint_shape")
    if (type(endpoint["holder_pid"]) is not int or endpoint["holder_pid"] != 1
            or not _positive(endpoint["holder_started_ticks"]) or not _positive(endpoint["namespace_inode"])
            or endpoint["namespace_inode"] != plan["namespace_inode"]
            or endpoint["holder_executable_sha256"] != plan["holder_executable_sha256"]
            or endpoint["holder_argv_sha256"] != plan["holder_argv_sha256"]):
        raise ScopeUnconfirmed("pid1_identity")
    unix = _exact(endpoint["control"], {"path", "inode", "uid", "gid", "mode"}, "control_shape")
    tcp = _exact(endpoint["admission"], {"address", "port", "inode", "uid"}, "admission_shape")
    if (any(type(unix[k]) is not int for k in ("uid", "gid", "mode"))
            or unix["path"] != control.CONTROL or unix["uid"] != 0 or unix["gid"] != plan["control_gid"]
            or unix["mode"] != 0o660 or not _positive(unix["inode"])):
        raise ScopeUnconfirmed("control_identity")
    if (tcp["address"] != "127.0.0.1" or type(tcp["port"]) is not int or tcp["port"] != 991
            or type(tcp["uid"]) is not int or tcp["uid"] != 0 or not _positive(tcp["inode"])
            or tcp["inode"] == unix["inode"]):
        raise ScopeUnconfirmed("admission_identity")
    floor = endpoint["unprivileged_port_start"]
    if type(floor) is not int or not 991 < floor <= 65535:
        raise ScopeUnconfirmed("port_floor")
    return {**{key: endpoint[key] for key in _ENDPOINT - _INTERVAL}, "control": dict(unix), "admission": dict(tcp)}


def _stable_units(value, plan):
    unit = _exact(value, _SYSTEMD, "systemd_shape")
    effective = _exact(unit["units"], set(_UNITS), "systemd_units")
    if unit["pinned_sha256"] != plan["unit_pins"]:
        raise ScopeUnconfirmed("systemd_pins")
    for name, props in effective.items():
        address, service = _UNITS[name]
        expected = dict(Id=name, Names=name, LoadState="loaded", ActiveState="active",
                        SubState="listening", FragmentPath="/etc/systemd/system/" + name,
                        DropInPaths="", NeedDaemonReload="no", Transient="no",
                        Listen=address, Accept="no", Triggers=service, Result="success")
        if type(props) is not dict or props != expected:
            raise ScopeUnconfirmed("systemd_effective_state")
    return {name: dict(props) for name, props in effective.items()}


def observe(plan, read_endpoints, read_units, clock=None):
    """Capture a short common scope; returns no proof of approval or routing.

    Probe outputs must be protected, live measurements, never parsed tenant
    data or cached receipts. Unit and PID 1 pins are independently obtained.
    """
    _exact(plan, _PLAN, "plan_shape")
    if (not _positive(plan["namespace_inode"]) or not _positive(plan["control_gid"])
            or not _sha(plan["holder_executable_sha256"]) or not _sha(plan["holder_argv_sha256"])
            or type(plan["boot_id"]) is not str or not _UUID.fullmatch(plan["boot_id"])
            or plan["boot_id"] == "00000000-0000-0000-0000-000000000000"
            or type(plan["unit_pins"]) is not dict or set(plan["unit_pins"]) != _UNIT_PINS
            or any(not _sha(value) for value in plan["unit_pins"].values())):
        raise ScopeUnconfirmed("plan_identity")
    plan = dict(plan, unit_pins=dict(plan["unit_pins"]))
    clock = clock if clock is not None else admission.BootClock()
    boot, begin = clock.sample()
    if boot != plan["boot_id"] or not _positive(begin):
        raise ScopeUnconfirmed("boot")
    samples = []
    last = begin
    for read, accept in ((read_endpoints, _stable_endpoint), (read_units, _stable_units),
                         (read_endpoints, _stable_endpoint), (read_units, _stable_units),
                         (read_endpoints, _stable_endpoint)):
        current = read()
        normalized = accept(current, plan)
        started, completed = current["started_ns"], current["completed_ns"]
        if (current["boot_id"] != boot or not _positive(started) or not _positive(completed)
                or not last <= started <= completed < begin + admission.LEASE_NS):
            raise ScopeUnconfirmed("sample_interval")
        last = completed
        samples.append(normalized)
    after, finished = clock.sample()
    if (samples[0] != samples[2] or samples[2] != samples[4] or samples[1] != samples[3]
            or after != boot or not _positive(finished) or not last <= finished < begin + admission.LEASE_NS):
        raise ScopeUnconfirmed("scope_changed")
    return {"boot_id": boot, "started_ns": begin, "completed_ns": finished,
            "endpoint_scope": samples[0], "unit_scope": samples[1], "commissioning_authorized": False}
