"""Read-only retirement evidence for the separately held legacy Apache cutover.

No stop/mask action, installer, default approval or complete serving observer.
Only a live capture capability can supply historical process/socket identities.
"""
if __name__ == '__main__':
    raise SystemExit(78)

import contextlib
import dataclasses
import os
import re
import socket
import stat
import time

import apache_denied_observation as apache
import frontend_listener_observation as listener
import preparation_broker as prep
import request_admission as admission

UNIT = 'apache2.service'
ALIAS = 'httpd.service'
RESOLUTE_ALIAS_PROFILE = 'ubuntu-26.04-apache2-alias'
CGROUP = '/system.slice/apache2.service'
PROPERTIES = ('Id', 'Names', 'LoadState', 'ActiveState', 'SubState', 'UnitFileState', 'MainPID',
              'ControlGroup', 'FragmentPath', 'DropInPaths', 'NeedDaemonReload', 'TriggeredBy', 'Job', 'CanStart')
SHOW = ['/usr/bin/systemctl', 'show', UNIT, '--property=' + ','.join(PROPERTIES)]
ALIAS_SHOW = [*SHOW[:2], ALIAS, SHOW[3]]
_CAPTURED = object()


def refuse(code):
    raise admission.Denied('frontend_cutover_' + code)


class ShowRunner(prep.CommandRunner):
    """Allow only the fixed canonical lookup and optional vendor alias."""
    def __init__(self, policy, alias=False):
        super().__init__(policy)
        self.alias = alias

    def allowed(self, argv, payload):
        return payload == b'' and (argv == SHOW or self.alias and argv == ALIAS_SHOW)


def alias_identity():
    """Pin the packaged relative alias; local/runtime overrides refuse."""
    with contextlib.ExitStack() as stack:
        root = os.open('/', os.O_RDONLY | os.O_DIRECTORY | os.O_CLOEXEC)
        stack.callback(os.close, root)
        def path(parts, optional=False):
            directory = root
            for name in (None,*parts):
                if name is not None:
                    try:
                        directory = os.open(name,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW|os.O_CLOEXEC,dir_fd=directory)
                    except FileNotFoundError:
                        if optional:
                            return None
                        raise
                    stack.callback(os.close,directory)
                info = os.fstat(directory)
                if info.st_uid != 0 or info.st_mode & 0o022:
                    refuse('alias_directory')
            return directory
        for parts in (('etc','systemd','system'),('run','systemd','system')):
            directory = path(parts,True)
            if directory is not None:
                try:
                    os.stat(ALIAS,dir_fd=directory,follow_symlinks=False)
                except FileNotFoundError:
                    continue
                refuse('alias_override')
        directory = path(('usr','lib','systemd','system'))
        before = os.stat(ALIAS,dir_fd=directory,follow_symlinks=False)
        if (not stat.S_ISLNK(before.st_mode) or before.st_uid != 0 or before.st_nlink != 1
                or os.readlink(ALIAS,dir_fd=directory) != UNIT):
            refuse('alias_target')
        after = os.stat(ALIAS,dir_fd=directory,follow_symlinks=False)
        def identity(info):
            return (info.st_dev,info.st_ino,info.st_mode,info.st_uid,info.st_gid,info.st_nlink,info.st_mtime_ns,info.st_ctime_ns)
        if identity(before) != identity(after):
            refuse('alias_changed')
        return identity(after)


def normalize_vendor_alias(main, alias):
    if main['LoadState'] == 'masked':
        # Stock Resolute retains the vendor link to the canonical persistent
        # mask, but splits the unusable alias into a non-loadable error record.
        # Accept only that exact record, not any service merely reporting error.
        masked = unit(main, True)
        expected = dict(masked, Id=ALIAS, Names=ALIAS, LoadState='error', NeedDaemonReload='yes')
        if alias != expected:
            refuse('alias_mask_identity')
        return masked
    names = {UNIT,ALIAS}
    if (set(main['Names'].split()) != names or len(main['Names'].split()) != len(names)
            or set(alias['Names'].split()) != names or len(alias['Names'].split()) != len(names)
            or any(main[key] != alias[key] for key in PROPERTIES if key != 'Names')):
        refuse('alias_unit_identity')
    return dict(main,Names=UNIT)


class UnitReader:
    def __init__(self, policy=None, *, runtime_profile=None):
        if runtime_profile is not None and (type(runtime_profile) is not str or runtime_profile != RESOLUTE_ALIAS_PROFILE):
            refuse('alias_profile')
        self.policy, self.runtime_profile = policy, runtime_profile

    def read(self):
        if self.policy is None:
            refuse('unit_approval_unavailable')
        self.policy.assert_enabled()
        vendor = self.runtime_profile == RESOLUTE_ALIAS_PROFILE
        runner = ShowRunner(self.policy,vendor)
        runner.deadline = time.monotonic() + 1
        if not vendor:
            return unit_properties(runner.run(SHOW.copy()))
        try:
            anchor = alias_identity()
            primary = unit_properties(runner.run(SHOW.copy()))
            other = unit_properties(runner.run(ALIAS_SHOW.copy()))
            if alias_identity() != anchor or unit_properties(runner.run(SHOW.copy())) != primary:
                refuse('alias_changed')
            return normalize_vendor_alias(primary,other)
        except OSError as error:
            raise admission.Denied('frontend_cutover_alias_unavailable') from error


def unit_properties(raw):
    if type(raw) is not bytes or not 0 < len(raw) <= 8192 or not raw.endswith(b'\n'):
        refuse('unit_properties')
    try:
        rows = [line.split('=', 1) for line in raw.decode('ascii').splitlines()]
        if any(len(row) != 2 for row in rows) or len({row[0] for row in rows}) != len(rows):
            refuse('unit_properties')
        result = dict(rows)
    except (ValueError, UnicodeError) as error:
        raise admission.Denied('frontend_cutover_unit_properties') from error
    if set(result) != set(PROPERTIES):
        refuse('unit_properties')
    return result


def unit(value, retired):
    if (type(value) is not dict or set(value) != set(PROPERTIES) or any(type(v) is not str for v in value.values())
            or value['Id'] != UNIT or value['Names'] != UNIT or value['DropInPaths']
            or value['TriggeredBy'] or value['Job'] or value['NeedDaemonReload'] != 'no'):
        refuse('unit_identity')
    expected = dict(LoadState='masked', ActiveState='inactive', SubState='dead', UnitFileState='masked',
                    MainPID='0', ControlGroup='', FragmentPath='/etc/systemd/system/' + UNIT, CanStart='no') if retired else dict(
                    LoadState='loaded', ActiveState='active', SubState='running', ControlGroup=CGROUP, CanStart='yes')
    if any(value[key] != expected[key] for key in expected):
        refuse('unit_not_retired' if retired else 'legacy_unit')
    if not retired and (not re.fullmatch('[1-9][0-9]*', value['MainPID'])
                        or value['FragmentPath'] not in ('/lib/systemd/system/apache2.service', '/usr/lib/systemd/system/apache2.service')):
        refuse('legacy_unit')
    return value


@dataclasses.dataclass(frozen=True)
class Mask:
    link: tuple
    null: tuple


class MaskReader:
    """The persistent mask is a protected symlink, not a resolved FragmentPath."""
    def read(self):
        identity = lambda s: (s.st_dev, s.st_ino, s.st_uid, s.st_gid, s.st_mode, s.st_nlink, s.st_mtime_ns, s.st_ctime_ns)
        with contextlib.ExitStack() as stack:
            directory = os.open('/', os.O_RDONLY | os.O_DIRECTORY | os.O_CLOEXEC)
            stack.callback(os.close, directory)
            for name in (None, 'etc', 'systemd', 'system'):
                if name is not None:
                    child = os.open(name, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW | os.O_CLOEXEC, dir_fd=directory)
                    stack.callback(os.close, child); directory = child
                info = os.fstat(directory)
                if info.st_uid != 0 or info.st_mode & 0o022:
                    refuse('mask_directory')
            before = os.stat(UNIT, dir_fd=directory, follow_symlinks=False)
            if (not stat.S_ISLNK(before.st_mode) or before.st_uid != 0 or before.st_nlink != 1
                    or os.readlink(UNIT, dir_fd=directory) != '/dev/null'):
                refuse('mask_target')
            null = os.stat('/dev/null', follow_symlinks=False)
            if not stat.S_ISCHR(null.st_mode) or null.st_uid != 0 or null.st_rdev != os.makedev(1, 3):
                refuse('mask_null_device')
            if identity(os.stat(UNIT, dir_fd=directory, follow_symlinks=False)) != identity(before):
                refuse('mask_changed')
            return Mask(identity(before), identity(null))


@dataclasses.dataclass(frozen=True)
class Group:
    identity: tuple
    pids: tuple
    populated: int
    frozen: int


def group_values(identity, procs, events):
    if (type(procs) is not bytes or len(procs) > 4096 or procs and not procs.endswith(b'\n')
            or type(events) is not bytes or not 0 < len(events) <= 4096 or not events.endswith(b'\n')):
        refuse('cgroup_limit')
    try:
        rows = procs.decode('ascii').splitlines()
        if len(rows) > apache.MAX_WORKERS or any(re.fullmatch('[1-9][0-9]*', row) is None for row in rows):
            refuse('cgroup_procs')
        pids = tuple(sorted(map(int, rows)))
        fields = [line.split(' ') for line in events.decode('ascii').splitlines()]
        if (len(set(pids)) != len(pids) or any(not listener.positive(pid) for pid in pids)
                or any(len(row) != 2 or re.fullmatch('[a-z_]+', row[0]) is None
                       or re.fullmatch('[0-9]+', row[1]) is None for row in fields)
                or len({row[0] for row in fields}) != len(fields)):
            refuse('cgroup_events')
        values = dict(fields)
        if not {'populated', 'frozen'} <= set(values) or any(values[key] not in ('0', '1') for key in ('populated', 'frozen')):
            refuse('cgroup_events')
        return Group(identity, pids, int(values['populated']), int(values['frozen']))
    except (ValueError, UnicodeError) as error:
        raise admission.Denied('frontend_cutover_cgroup_parse') from error


def cgroup_mount(raw, device):
    """Require the actual unified hierarchy; reject replacement subtree mounts."""
    if type(raw) is not bytes or len(raw) > 1024 * 1024:
        refuse('mountinfo_limit')
    found = False
    try:
        for line in raw.decode('ascii').splitlines():
            fields = line.split(); split = fields.index('-')
            if split < 6 or len(fields) != split + 4:
                refuse('mountinfo')
            point = fields[4]
            if point == '/sys/fs/cgroup':
                if found or fields[3] != '/' or fields[2] != f'{os.major(device)}:{os.minor(device)}' or fields[split + 1] != 'cgroup2':
                    refuse('cgroup_mount')
                found = True
            elif (point in ('/sys/fs/cgroup/system.slice', '/sys/fs/cgroup' + CGROUP)
                  or point.startswith('/sys/fs/cgroup' + CGROUP + '/')):
                refuse('cgroup_submount')
    except (ValueError, UnicodeError, IndexError) as error:
        raise admission.Denied('frontend_cutover_mountinfo') from error
    if not found:
        refuse('cgroup_mount')


def group_file(directory, name):
    fd = os.open(name, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK | os.O_CLOEXEC, dir_fd=directory)
    try:
        before = os.fstat(fd)
        if not stat.S_ISREG(before.st_mode) or before.st_uid != 0 or before.st_mode & 0o022 or before.st_nlink != 1:
            refuse('cgroup_file')
        raw = bytearray()
        while len(raw) <= 4096:
            part = os.read(fd, min(4096, 4097 - len(raw)))
            if not part:
                break
            raw.extend(part)
        after = os.fstat(fd)
        identity = lambda s: (s.st_dev, s.st_ino, s.st_uid, s.st_mode, s.st_nlink, s.st_mtime_ns, s.st_ctime_ns)
        if len(raw) > 4096 or identity(before) != identity(after):
            refuse('cgroup_file_changed')
        return bytes(raw)
    finally:
        os.close(fd)


class CgroupReader:
    """Fixed protected cgroup-v2 path. Only its final service directory may be absent."""
    def read(self):
        with contextlib.ExitStack() as stack:
            directory = os.open('/', os.O_RDONLY | os.O_DIRECTORY | os.O_CLOEXEC)
            stack.callback(os.close, directory)
            root = os.fstat(directory)
            if root.st_uid != 0 or root.st_mode & 0o022:
                refuse('cgroup_directory')
            for name in ('sys', 'fs', 'cgroup', 'system.slice', UNIT):
                try:
                    child = os.open(name, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW | os.O_CLOEXEC, dir_fd=directory)
                except FileNotFoundError:
                    if name == UNIT:
                        return None
                    raise
                stack.callback(os.close, child); directory = child
                info = os.fstat(directory)
                if info.st_uid != 0 or info.st_mode & 0o022:
                    refuse('cgroup_directory')
                if name == 'cgroup':
                    with open('/proc/self/mountinfo', 'rb') as source:
                        cgroup_mount(source.read(1024 * 1024 + 1), info.st_dev)
            before = os.fstat(directory)
            procs = group_file(directory, 'cgroup.procs')
            events = group_file(directory, 'cgroup.events')
            after = os.fstat(directory)
            if (before.st_dev, before.st_ino) != (after.st_dev, after.st_ino):
                refuse('cgroup_changed')
            return group_values((before.st_dev, before.st_ino), procs, events)


@dataclasses.dataclass(frozen=True)
class CapturedListener:
    address: str
    port: int
    protocol: str
    namespace_inode: int
    owner_pid: int
    owner_started_ticks: int
    inode: int


@dataclasses.dataclass(frozen=True)
class Baseline:
    boot: str
    completed_ns: int
    processes: tuple
    listeners: tuple
    tcp_inodes: tuple = ()
    seal: object = dataclasses.field(default=None, repr=False)


class Status:
    def read(self, pid):
        return apache.process_stat(pid)


class CutoverObservation:
    def __init__(self, unit_reader=None, cgroup=None, proc=None, status=None, clock=None, mask_reader=None):
        self.unit = unit_reader if unit_reader is not None else UnitReader()
        self.cgroup = cgroup if cgroup is not None else CgroupReader()
        self.proc = proc if proc is not None else listener.LinuxProc()
        self.status = status if status is not None else Status()
        self.clock = clock if clock is not None else admission.BootClock()
        self.mask = mask_reader if mask_reader is not None else MaskReader()

    def end(self, boot, start):
        final_boot, end = self.clock.sample()
        if (final_boot != boot or not listener.positive(start) or type(end) is not int
                or not start <= end <= admission.MAX_ID or end >= start + admission.LEASE_NS):
            refuse('expired')
        return end

    def capture(self, processes, endpoints):
        """Capture live, independently selected legacy identities before any cutover."""
        if (type(processes) is not tuple or not 1 <= len(processes) <= apache.MAX_WORKERS
                or any(type(p) is not listener.Process for p in processes)
                or [p.pid for p in processes] != sorted({p.pid for p in processes})
                or any(not listener.positive(p.pid) or not listener.positive(p.started_ticks)
                       or not listener.positive(p.namespace_inode) or type(p.uid) is not int or not 0 <= p.uid <= admission.MAX_ID
                       or not listener.sha(p.executable_sha256) or not listener.sha(p.argv_sha256) for p in processes)
                or len({p.namespace_inode for p in processes}) != 1 or type(endpoints) is not list or not 1 <= len(endpoints) <= 16):
            refuse('capture_input')
        owners = {p.pid: p for p in processes}; expected = {}
        for row in endpoints:
            if (type(row) is not dict or set(row) != {'address', 'port', 'protocol', 'namespace_inode', 'owner_pid', 'owner_started_ticks'}
                    or type(row['owner_pid']) is not int or row['owner_pid'] not in owners
                    or type(row['owner_started_ticks']) is not int or row['owner_started_ticks'] != owners[row['owner_pid']].started_ticks
                    or type(row['namespace_inode']) is not int or row['namespace_inode'] != processes[0].namespace_inode
                    or type(row['address']) is not str or type(row['port']) is not int or not 0 < row['port'] < 65536
                    or row['protocol'] not in ('http', 'https')):
                refuse('capture_endpoint')
            try:
                family = socket.AF_INET6 if ':' in row['address'] else socket.AF_INET
                if socket.inet_ntop(family, socket.inet_pton(family, row['address'])) != row['address']:
                    refuse('capture_endpoint')
            except OSError as error:
                raise admission.Denied('frontend_cutover_capture_endpoint') from error
            key = row['address'], row['port']
            if key in expected:
                refuse('capture_endpoint')
            expected[key] = row.copy()
        boot, start = self.clock.sample()
        try:
            state = unit(self.unit.read(), False); group = self.cgroup.read()
            if (int(state['MainPID']) not in owners or type(group) is not Group or group.populated != 1 or group.frozen != 0
                    or group.pids != tuple(owners)):
                refuse('legacy_cgroup')
            with contextlib.ExitStack() as stack:
                entries = {p.pid: stack.enter_context(self.proc.open(p.pid)) for p in processes}
                def measure():
                    for p in processes:
                        if entries[p.pid].process() != p:
                            refuse('capture_process')
                    fds = {pid: entry.sockets() for pid, entry in entries.items()}
                    rows = entries[processes[0].pid].listeners(); known = set().union(*fds.values())
                    selected = sorted((r for r in rows if r.inode in known or r.port in {port for _, port in expected}),
                                      key=lambda r: (r.address, r.port, r.inode))
                    if len(selected) != len(expected) or len({(r.address, r.port) for r in selected}) != len(selected):
                        refuse('capture_listeners')
                    captured = []
                    for row in selected:
                        want = expected.get((row.address, row.port))
                        if (want is None or row.inode not in fds[want['owner_pid']] or row.uid != owners[want['owner_pid']].uid):
                            refuse('capture_listeners')
                        captured.append(CapturedListener(**want, inode=row.inode))
                    tcp = tuple(sorted(known & entries[processes[0].pid].tcp_inodes()))
                    if not {row.inode for row in captured} <= set(tcp):
                        refuse('capture_tcp_changed')
                    return fds, tuple(captured), tcp
                first = measure(); second = measure()
                if first != second or any(entries[p.pid].process() != p for p in processes):
                    refuse('capture_changed')
                if self.unit.read() != state or self.cgroup.read() != group:
                    refuse('capture_changed')
                end = self.end(boot, start)
                seal = (_CAPTURED, boot, end, processes, second[1], second[2])
                return Baseline(boot, end, processes, second[1], second[2], seal)
        except (OSError, ValueError, UnicodeError, IndexError, apache.ObservationRefused, prep.Refused) as error:
            raise admission.Denied('frontend_cutover_capture_unavailable') from error

    def absent(self, baseline):
        for process in baseline.processes:
            try:
                state, parent, started = self.status.read(process.pid)
            except FileNotFoundError:
                continue
            if (type(state) is not str or state not in ('R', 'S', 'D', 'Z', 'T', 't', 'X', 'x', 'K', 'W', 'P', 'I')
                    or type(parent) is not int or not 0 <= parent <= admission.MAX_ID or not listener.positive(started)):
                refuse('legacy_process_stat')
            if started == process.started_ticks and state not in ('Z', 'X', 'x'):
                refuse('legacy_process_still_present')

    def observe(self, baseline, process):
        required = {'pid', 'started_ticks', 'uid', 'executable_sha256', 'argv_sha256', 'config_sha256'}
        if (type(baseline) is not Baseline or type(baseline.seal) is not tuple or len(baseline.seal) != 6
                or baseline.seal[0] is not _CAPTURED
                or baseline.seal[1:] != (baseline.boot, baseline.completed_ns, baseline.processes, baseline.listeners, baseline.tcp_inodes)
                or type(process) is not dict
                or set(process) != required or not listener.positive(process['pid']) or not listener.positive(process['started_ticks'])
                or type(process['uid']) is not int or not 0 <= process['uid'] <= admission.MAX_ID
                or any(not listener.sha(process[k]) for k in ('executable_sha256', 'argv_sha256', 'config_sha256'))):
            refuse('observation_input')
        process = process.copy(); boot, start = self.clock.sample()
        if boot != baseline.boot or not listener.positive(start) or start < baseline.completed_ns:
            refuse('baseline_boot')
        try:
            state = unit(self.unit.read(), True); mask = self.mask.read(); group = self.cgroup.read()
            if type(mask) is not Mask:
                refuse('mask_unavailable')
            if group is not None and (type(group) is not Group or group.pids or group.populated != 0 or group.frozen != 0):
                refuse('legacy_cgroup_populated')
            self.absent(baseline)
            with self.proc.open(process['pid']) as entry:
                before = entry.process()
                if (any(getattr(before, key) != process[key] for key in required - {'config_sha256'})
                        or before.namespace_inode != baseline.processes[0].namespace_inode):
                    refuse('current_process')
                old_inodes = set(baseline.tcp_inodes)
                for _ in range(2):
                    if old_inodes & entry.tcp_inodes():
                        refuse('legacy_tcp_socket_still_present')
                    self.absent(baseline)
                    if (entry.process() != before or self.unit.read() != state
                            or self.mask.read() != mask or self.cgroup.read() != group):
                        refuse('changed')
                facts = dict(legacy_processes=[dict(pid=p.pid, started_ticks=p.started_ticks) for p in baseline.processes],
                             remaining_processes=[], legacy_listeners=[{key: value for key, value in dataclasses.asdict(row).items() if key != 'inode'} for row in baseline.listeners],
                             remaining_listeners=[])
                return dict(started_ns=start, completed_ns=self.end(boot, start), facts=facts)
        except (OSError, ValueError, UnicodeError, IndexError, apache.ObservationRefused, prep.Refused) as error:
            raise admission.Denied('frontend_cutover_observation_unavailable') from error
