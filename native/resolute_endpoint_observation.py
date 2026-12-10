"""Read the two fixed native control listener identities from Linux.

Read-only source component. It does not grant acceptance, inspect tenant
traffic, start units, or treat an on-disk socket pathname as a bound listener.
Unit attribution remains a separate independently measured scope.
"""
import os
import re

import control_plane as control
import frontend_listener_observation as linux
import request_admission as admission


PORT = 991
MAX_UNIX = 4 * 1024 * 1024
_HEADER = [b'Num', b'RefCount', b'Protocol', b'Flags', b'Type', b'St', b'Inode', b'Path']
_HEX = re.compile(rb'[0-9A-Fa-f]+')


class EndpointUnconfirmed(RuntimeError):
    """Reports a fixed reason without raw socket or process details."""


def listening_unix_inodes(raw, path):
    """Return only named, connection-accepting AF_UNIX stream sockets."""
    if type(raw) is not bytes or len(raw) > MAX_UNIX:
        raise EndpointUnconfirmed('unix_size')
    lines = raw.splitlines()
    if not lines or lines[0].split() != _HEADER or len(lines) > linux.MAX_ROWS + 1:
        raise EndpointUnconfirmed('unix_header')
    candidates = []
    name = os.fsencode(path)
    for line in lines[1:]:
        parts = line.split(None, 7)
        if len(parts) < 7 or not parts[0].endswith(b':') or not parts[6].isdigit():
            raise EndpointUnconfirmed('unix_row')
        if len(parts) != 8 or parts[7] != name:
            continue
        number, refs, protocol, flags, kind, state, inode, _ = parts
        if (not all(_HEX.fullmatch(value) for value in (number[:-1], refs, protocol, flags, kind, state))
                or len(flags) != 8 or len(kind) != 4 or len(state) != 2
                or not 0 < int(inode) <= admission.MAX_ID):
            raise EndpointUnconfirmed('unix_row')
        if int(flags, 16) & 0x10000 and int(kind, 16) == 1 and int(state, 16) == 1:
            candidates.append(int(inode))
    return tuple(candidates)


def _unix_table(entry):
    fd = os.open('net', os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW | os.O_CLOEXEC,
                 dir_fd=entry.directory)
    try:
        return linux.read_fd(fd, 'unix', MAX_UNIX)
    finally:
        os.close(fd)


def _read_pair(entry, path, port):
    tcp = [row for row in entry.listeners() if row.port == port]
    unix = listening_unix_inodes(_unix_table(entry), path)
    if (len(tcp) != 1 or tcp[0].address != '127.0.0.1' or tcp[0].uid != 0
            or len(unix) != 1 or tcp[0].inode == unix[0]):
        raise EndpointUnconfirmed('listeners_missing_or_competing')
    return unix[0], tcp[0].inode


def _confirm(entry, path, port):
    process = entry.process()
    if process.uid != 0:
        raise EndpointUnconfirmed('holder_identity')
    pair = _read_pair(entry, path, port)
    if not set(pair) <= entry.sockets():
        raise EndpointUnconfirmed('holder_descriptors')
    if _read_pair(entry, path, port) != pair or not set(pair) <= entry.sockets() or entry.process() != process:
        raise EndpointUnconfirmed('listener_changed')
    return process, pair


def observe_native_endpoints():
    """Return read-only boot, namespace, PID 1 and fixed endpoint measurements.

    Root-only; the host commissioner must independently pin the PID 1 binary
    and effective socket unit settings before treating these as a trusted
    platform observation. Nothing here is imported by the current launcher.
    """
    if os.geteuid() != 0:
        raise EndpointUnconfirmed('root_required')
    io = control.RootIO()
    clock = admission.BootClock()
    try:
        io.local_identities()
        gid = io.group('sitecritter-control')
        boot, start = clock.sample()
        anchor = io.control_endpoint(gid)
        floor = io.endpoint_floor()
        if not PORT < floor <= 65535:
            raise EndpointUnconfirmed('port_floor')
        with linux.LinuxProc().open(1) as entry:
            process, pair = _confirm(entry, control.CONTROL, PORT)
        if anchor != io.control_endpoint(gid) or floor != io.endpoint_floor():
            raise EndpointUnconfirmed('endpoint_anchor_changed')
        final_boot, finish = clock.sample()
        if final_boot != boot or not 0 < start <= finish < start + admission.LEASE_NS:
            raise EndpointUnconfirmed('observation_expired')
        return {'boot_id': boot, 'started_ns': start, 'completed_ns': finish,
                'namespace_inode': process.namespace_inode, 'holder_pid': 1,
                'holder_started_ticks': process.started_ticks,
                'holder_executable_sha256': process.executable_sha256,
                'holder_argv_sha256': process.argv_sha256,
                'control': {'path': control.CONTROL, 'inode': pair[0], 'uid': 0,
                            'gid': gid, 'mode': 0o660},
                'admission': {'address': '127.0.0.1', 'port': PORT, 'inode': pair[1], 'uid': 0},
                'unprivileged_port_start': floor}
    except (OSError, LookupError, ValueError, control.Unavailable, admission.Denied):
        raise EndpointUnconfirmed('kernel_evidence_unavailable') from None
