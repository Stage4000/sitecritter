"""Read-only effective systemd evidence for two fixed native socket units.

The caller supplies independently protected SHA-256 pins, not pins collected
from this measurement. No current launcher imports this source.
"""
import hashlib
import os
import re
import subprocess
import time

import control_plane as control
import preparation_broker as prep
import request_admission as admission


_SYSTEMCTL = '/usr/bin/systemctl'
_CONTROL = 'sitecritter-native-control.socket'
_ADMISSION = 'sitecritter-native-admission.socket'
_UNITS = {
    _CONTROL: ('/run/sitecritter-native/control.sock (Stream)', 'sitecritter-native-control.service'),
    _ADMISSION: ('127.0.0.1:991 (Stream)', 'sitecritter-native-admission.service'),
}
_PROPERTIES = ('Id', 'Names', 'LoadState', 'ActiveState', 'SubState', 'FragmentPath',
               'DropInPaths', 'NeedDaemonReload', 'Transient', 'Listen', 'Accept',
               'Triggers', 'Result')
_BASE = '/etc/systemd/system/'
_SHA = re.compile('[0-9a-f]{64}')


class UnitUnconfirmed(RuntimeError):
    """The error holds a fixed reason, never subprocess output."""


def _argv(name):
    if name not in _UNITS:
        raise UnitUnconfirmed('unit_not_allowed')
    return [_SYSTEMCTL, 'show', name, '--property=' + ','.join(_PROPERTIES)]


class _Pins:
    def __init__(self, values, io):
        if (type(values) is not dict or set(values) != {_SYSTEMCTL, *(_BASE + name for name in _UNITS)}
                or any(type(digest) is not str or not _SHA.fullmatch(digest) or digest == '0' * 64
                       for digest in values.values())):
            raise UnitUnconfirmed('independent_pins_required')
        self.values, self.io = values.copy(), io

    def assert_enabled(self):
        # CommandRunner's pre-command gate. This only verifies immutable bytes;
        # it does not enable, accept or start the native runtime.
        for path, expected in self.values.items():
            is_binary = path == _SYSTEMCTL
            data = self.io.file(path, 0o755 if is_binary else 0o644, limit=64*1024*1024 if is_binary else 16384)
            if hashlib.sha256(data).hexdigest() != expected:
                raise UnitUnconfirmed('pinned_file_changed')


class _Runner(prep.CommandRunner):
    def allowed(self, argv, payload):
        return payload == b'' and any(argv == _argv(name) for name in _UNITS)


def _properties(raw, name):
    if type(raw) is not bytes or not 0 < len(raw) <= 8192 or not raw.endswith(b'\n'):
        raise UnitUnconfirmed('unit_properties')
    try:
        lines = raw.decode('ascii').splitlines()
    except UnicodeError:
        raise UnitUnconfirmed('unit_properties') from None
    actual = {}
    for line in lines:
        key, separator, value = line.partition('=')
        if not separator or key in actual or key not in _PROPERTIES:
            raise UnitUnconfirmed('unit_properties')
        actual[key] = value
    if set(actual) != set(_PROPERTIES):
        raise UnitUnconfirmed('unit_properties')
    if actual['DropInPaths']:
        raise UnitUnconfirmed('effective_dropin')
    address, service = _UNITS[name]
    expected = dict(Id=name, Names=name, LoadState='loaded', ActiveState='active', SubState='listening',
                    FragmentPath=_BASE+name, DropInPaths='', NeedDaemonReload='no', Transient='no',
                    Listen=address, Accept='no', Triggers=service, Result='success')
    if actual != expected:
        raise UnitUnconfirmed('effective_unit')
    return actual


def _observe(pins, runner, clock):
    boot, start = clock.sample()
    runner.deadline = time.monotonic() + 3
    pins.assert_enabled()
    first = {name: _properties(runner.run(_argv(name)), name) for name in _UNITS}
    second = {name: _properties(runner.run(_argv(name)), name) for name in reversed(_UNITS)}
    pins.assert_enabled()
    after_boot, end = clock.sample()
    if first != second or boot != after_boot or not 0 < start <= end < start + admission.LEASE_NS:
        raise UnitUnconfirmed('observation_changed')
    return {'boot_id': boot, 'started_ns': start, 'completed_ns': end,
            'units': first, 'pinned_sha256': pins.values.copy()}


def observe_native_socket_units(independent_pins):
    """Measure effective unit provenance; never returns runtime acceptance.

    Pair this with an independent kernel listener and process-identity
    observation from the same boot and validity interval. Invoke only from
    a trusted root-controlled observer, never from an application request.
    """
    if os.geteuid() != 0:
        raise UnitUnconfirmed('root_required')
    pins = _Pins(independent_pins, control.RootIO())
    try:
        return _observe(pins, _Runner(pins), admission.BootClock())
    except (OSError, ValueError, control.Unavailable, prep.Refused, admission.Denied, subprocess.TimeoutExpired):
        raise UnitUnconfirmed('systemd_readback_unavailable') from None
