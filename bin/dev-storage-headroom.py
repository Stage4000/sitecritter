#!/usr/bin/env python3
"""Read-only local capacity check. See docs/development-storage-headroom.md."""
import json
import os
import signal
import sys
import time
from contextlib import ExitStack, contextmanager

MAX_INPUT = 32 * 1024
UNITS = ('bytes', 'inodes')
HOURLY = ('logs_per_hour', 'mail_per_hour')
CONCURRENT = ('backup', 'rollback', 'archive')
ROLES = set(HOURLY + CONCURRENT + ('verification', 'extraction', 'audit'))
STATES = ('ok', 'warning', 'critical', 'unknown')


def require(condition):
    if not condition:
        raise ValueError('Invalid storage observation')


def unique(pairs):
    obj = dict(pairs)
    require(len(obj) == len(pairs))
    return obj


def positive(value):
    require(type(value) is int and 0 < value < 2**63)
    return value


def fields(obj, expected):
    require(isinstance(obj, dict) and obj.keys() == set(expected))


def validate(policy):
    fields(policy, ('outage_hours', 'filesystems'))
    positive(policy['outage_hours'])
    volumes = policy['filesystems']
    require(isinstance(volumes, list) and 1 <= len(volumes) <= len(ROLES))
    seen, devices = set(), set()
    for volume in volumes:
        fields(volume, ('device', 'margin', 'warning', 'loads'))
        device = positive(volume['device'])
        require(device not in devices)
        devices.add(device)
        for key in ('margin', 'warning'):
            fields(volume[key], UNITS)
            for unit in UNITS:
                positive(volume[key][unit])
        loads = volume['loads']
        require(isinstance(loads, dict) and loads and loads.keys() <= ROLES - seen)
        seen.update(loads)
        for role, load in loads.items():
            fields(load, ('directory', *UNITS))
            path = load['directory']
            require(isinstance(path, str) and path.startswith('/') and len(path) <= 4096)
            require(path == '/' or all(part not in ('', '.', '..') for part in path.split('/')[1:]))
            for unit in UNITS:
                positive(load[unit])
            if role in ('verification', 'audit'):
                require(load['inodes'] >= 2)  # private archive and expanded tar
    require(seen == ROLES)


@contextmanager
def directory(path):
    """Open one component at a time without following symlinks."""
    flags = os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW
    fd = os.open('/', flags)
    try:
        if path != '/':
            for part in path.split('/')[1:]:
                parent, fd = fd, os.open(part, flags, dir_fd=fd)
                os.close(parent)
        yield fd
    finally:
        os.close(fd)


@contextmanager
def available(volume):
    # Take the low reading, never the sum, even for distinct bind paths.
    with ExitStack() as stack:
        readings = []
        for load in volume['loads'].values():
            path = load['directory']
            fd = stack.enter_context(directory(path))
            identity = os.fstat(fd)
            require(identity.st_dev == volume['device'])
            info = os.fstatvfs(fd)
            require(not (info.f_flag & os.ST_RDONLY) and info.f_frsize > 0)
            require(0 <= info.f_bavail <= info.f_blocks and info.f_blocks > 0)
            require(0 <= info.f_favail <= info.f_files and info.f_files > 0)
            readings.append((path, identity, info.f_bavail * info.f_frsize, info.f_favail))
        yield {'bytes': min(r[2] for r in readings), 'inodes': min(r[3] for r in readings)}
        # Hold the original directories across the whole sample, including
        # reads of other volumes. A replacement invalidates the entire result.
        for path, identity, _, _ in readings:
            with directory(path) as again:
                require(os.path.samestat(identity, os.fstat(again)))


def assess(volume, hours, free):
    loads = volume['loads']
    result = {'loads': sorted(loads)}
    severity = 0
    for unit in UNITS:
        growth = hours * sum(loads[k][unit] for k in HOURLY if k in loads)
        retained = sum(loads[k][unit] for k in CONCURRENT if k in loads)
        # Initial verification finishes before extraction. A later source
        # audit rereads the archive while the extracted tree still exists.
        initial = loads['verification'][unit] if 'verification' in loads else 0
        staged = sum(loads[k][unit] for k in ('extraction', 'audit') if k in loads)
        peak = max(initial, staged)
        reserve = volume['margin'][unit] + growth + retained + peak
        warning = reserve + volume['warning'][unit]
        remaining = free[unit] - reserve
        severity = max(severity, 2 if remaining < 0 else 1 if free[unit] < warning else 0)
        result[unit] = {'available': free[unit], 'reserve': reserve,
                        'warn_below': warning, 'remaining': remaining}
    result['status'] = STATES[severity]
    return result


def check(raw):
    require(len(raw) <= MAX_INPUT)
    policy = json.loads(raw.decode('utf-8'), object_pairs_hook=unique)
    validate(policy)
    with ExitStack() as sample:
        observations = [assess(v, policy['outage_hours'], sample.enter_context(available(v)))
                        for v in policy['filesystems']]
    status = max(STATES.index(obs['status']) for obs in observations)
    return {'status': STATES[status], 'filesystems': observations}


def monitor_line(report):
    """One line of operator guidance. Never include input paths or device numbers."""
    status = report['status']
    prefix = 'SiteCritter storage ' + status.upper() + ' - '
    if status == 'unknown':
        return prefix + 'Pause new work. No current reading. Check the input, mounts and monitor.'
    if status == 'ok':
        return prefix + 'All measured reserves and warning buffers fit.'

    findings = []
    for number, volume in enumerate(report['filesystems'], 1):
        for unit in UNITS:
            values = volume[unit]
            remaining = values['remaining']
            if remaining < 0:
                reason = f'short by {-remaining} {unit}'
            elif values['available'] < values['warn_below']:
                reason = f'{remaining} {unit} above reserve, below warning threshold'
            else:
                continue
            findings.append(f'Volume {number} ({", ".join(volume["loads"])}) {reason}.')
    return prefix + 'Pause new work. ' + ' '.join(findings)


def alarm_expired(_signal, _frame):
    raise TimeoutError()


def monitored(seconds):
    require(seconds.isascii() and seconds.isdecimal() and hasattr(time, 'CLOCK_BOOTTIME'))
    limit = int(seconds)
    require(0 < limit <= 2**31 - 1)
    # Include the policy read. Check elapsed time as well as the signal,
    # since a suspended host can resume with time left on a process timer.
    start = time.clock_gettime_ns(time.CLOCK_BOOTTIME)
    signal.signal(signal.SIGALRM, alarm_expired)
    try:
        signal.alarm(limit)
        report = check(sys.stdin.buffer.read(MAX_INPUT + 1))
        require(0 <= time.clock_gettime_ns(time.CLOCK_BOOTTIME) - start < limit * 10**9)
        return report
    finally:
        signal.alarm(0)


def main():
    monitor = sys.argv[1:2] == ['--monitor']
    try:
        if monitor:
            require(len(sys.argv) == 3)
            report = monitored(sys.argv[2])
        else:
            require(len(sys.argv) == 1)
            report = check(sys.stdin.buffer.read(MAX_INPUT + 1))
    except (OSError, ValueError, OverflowError, RecursionError):
        report = {'status': 'unknown'}
    print(monitor_line(report) if monitor else json.dumps(report, separators=(',', ':')))
    return STATES.index(report['status'])


if __name__ == '__main__':
    sys.exit(main())
