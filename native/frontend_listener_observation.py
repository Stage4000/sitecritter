"""Read-only Linux TCP ownership measurements for the dormant serving producer.

This is one scope, not a serving proof. The caller independently verifies the
Apache profile/process/cohort and all other v2 scopes. No default producer,
listener, profile approval, publication or privileged command is installed here.
"""
if __name__ == '__main__':
    raise SystemExit(78)

import contextlib
import dataclasses
import hashlib
import os
import re
import socket
import stat
import struct

import request_admission as admission


MAX_TABLE = 4 * 1024 * 1024
MAX_ROWS = 16384
MAX_FDS = 4096
MAX_EXECUTABLE = 64 * 1024 * 1024
MAX_CMDLINE = 16384


def refuse(code):
    raise admission.Denied('frontend_listener_' + code)


def positive(value):
    return type(value) is int and 0 < value <= admission.MAX_ID


def sha(value):
    return type(value) is str and re.fullmatch('[0-9a-f]{64}', value) is not None


@dataclasses.dataclass(frozen=True)
class Process:
    pid: int
    started_ticks: int
    uid: int
    namespace_inode: int
    executable_sha256: str
    argv_sha256: str


@dataclasses.dataclass(frozen=True)
class Listener:
    address: str
    port: int
    inode: int
    uid: int


def tcp_table(raw, family, *, include_connected=False):
    """Linux native-endian address words; unrelated connection rows are ignored."""
    if type(raw) is not bytes or len(raw) > MAX_TABLE or family not in (socket.AF_INET, socket.AF_INET6):
        refuse('table_limit')
    try:
        lines = raw.decode('ascii').splitlines()
        header = lines[0].split()
        if (header[:2] != ['sl', 'local_address'] or header[2] not in ('rem_address', 'remote_address')
                or header[3] != 'st' or len(lines) > MAX_ROWS + 1):
            refuse('table_header')
        result = []
        for line in lines[1:]:
            fields = line.split()
            if len(fields) < 4 or re.fullmatch('[0-9A-F]{2}', fields[3]) is None:
                refuse('table_row')
            if fields[3] != '0A' and not include_connected:
                continue
            if include_connected and fields[3] not in {f'{state:02X}' for state in range(1, 13)}:
                refuse('table_state')
            address, port = fields[1].split(':')
            width = 8 if family == socket.AF_INET else 32
            if (len(fields) < 10 or re.fullmatch('[0-9A-F]{' + str(width) + '}', address) is None
                    or re.fullmatch('[0-9A-F]{4}', port) is None
                    or re.fullmatch('[0-9]+', fields[7]) is None or re.fullmatch('[0-9]+', fields[9]) is None):
                refuse('table_row')
            packed = b''.join(struct.pack('=I', int(address[index:index + 8], 16)) for index in range(0, width, 8))
            listener = Listener(socket.inet_ntop(family, packed), int(port, 16), int(fields[9]), int(fields[7]))
            if include_connected and listener.inode == 0 and fields[3] != '0A':
                continue  # TIME_WAIT and other closed records cannot retain a serving FD.
            if not 0 < listener.port < 65536 or not positive(listener.inode) or not 0 <= listener.uid <= admission.MAX_ID:
                refuse('table_row')
            result.append(listener)
        return tuple(result)
    except (IndexError, ValueError, UnicodeError, OSError) as error:
        raise admission.Denied('frontend_listener_table_parse') from error


def read_fd(directory, name, limit, *, kernel_link=False):
    flags = os.O_RDONLY | os.O_CLOEXEC | os.O_NONBLOCK
    if not kernel_link:
        flags |= os.O_NOFOLLOW
    fd = os.open(name, flags, dir_fd=directory)
    try:
        before = os.fstat(fd)
        if not stat.S_ISREG(before.st_mode):
            refuse('file_type')
        parts = bytearray()
        while len(parts) <= limit:
            part = os.read(fd, min(65536, limit + 1 - len(parts)))
            if not part:
                break
            parts.extend(part)
        after = os.fstat(fd)
        identity = lambda value: (value.st_dev, value.st_ino, value.st_uid, value.st_gid, value.st_mode,
                                  value.st_nlink, value.st_size, value.st_mtime_ns, value.st_ctime_ns)
        if len(parts) > limit or identity(before) != identity(after):
            refuse('file_changed')
        return bytes(parts)
    finally:
        os.close(fd)


class Entry:
    """Only kernel-owned links below one opened numeric /proc/PID are followed."""
    def __init__(self, directory, pid):
        self.directory, self.pid = directory, pid

    def process(self):
        raw = read_fd(self.directory, 'stat', 16384)
        # comm may contain spaces and closing parentheses. starttime is field22.
        end = raw.rfind(b') ')
        fields = raw[end + 2:].split()
        if (not raw.startswith(str(self.pid).encode() + b' (') or end < 0 or len(fields) < 20
                or fields[0] not in (b'R', b'S', b'D', b'I') or not fields[19].isdigit()):
            refuse('process_stat')
        started = int(fields[19])
        status = read_fd(self.directory, 'status', 65536)
        rows = [line.split()[1:] for line in status.splitlines() if line.startswith(b'Uid:')]
        if len(rows) != 1 or len(rows[0]) != 4 or any(not uid.isdigit() for uid in rows[0]):
            refuse('process_uid')
        uids = tuple(map(int, rows[0]))
        if len(set(uids)) != 1 or not 0 <= uids[0] <= admission.MAX_ID or not positive(started):
            refuse('process_uid')
        namespace = os.stat('ns/net', dir_fd=self.directory).st_ino
        if not positive(namespace):
            refuse('process_namespace')
        executable = read_fd(self.directory, 'exe', MAX_EXECUTABLE, kernel_link=True)
        argv = read_fd(self.directory, 'cmdline', MAX_CMDLINE)
        if not executable or not argv or not argv.endswith(b'\0'):
            refuse('process_executable')
        return Process(self.pid, started, uids[0], namespace, hashlib.sha256(executable).hexdigest(),
                       hashlib.sha256(argv).hexdigest())

    def sockets(self):
        directory = os.open('fd', os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW | os.O_CLOEXEC, dir_fd=self.directory)
        try:
            names = os.listdir(directory)
            if len(names) > MAX_FDS:
                refuse('descriptor_limit')
            result = set()
            for name in names:
                if not name.isdigit():
                    refuse('descriptor_name')
                try:
                    value = os.readlink(name, dir_fd=directory)
                except FileNotFoundError:
                    # Unrelated accepted connections may close during enumeration;
                    # mandatory listener coverage is verified after both passes.
                    continue
                match = re.fullmatch(r'socket:\[([1-9][0-9]*)\]', value)
                if match:
                    inode = int(match[1])
                    if not positive(inode):
                        refuse('descriptor_inode')
                    result.add(inode)
            return frozenset(result)
        finally:
            os.close(directory)

    def listeners(self):
        return self._tcp(False)

    def tcp_inodes(self):
        return frozenset(row.inode for row in self._tcp(True))

    def _tcp(self, connected):
        directory = os.open('net', os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW | os.O_CLOEXEC, dir_fd=self.directory)
        try:
            rows = tcp_table(read_fd(directory, 'tcp', MAX_TABLE), socket.AF_INET, include_connected=connected)
            try:
                tcp6 = read_fd(directory, 'tcp6', MAX_TABLE)
            except FileNotFoundError:
                tcp6 = None  # The kernel may not have IPv6 enabled.
            if tcp6 is not None:
                rows += tcp_table(tcp6, socket.AF_INET6, include_connected=connected)
            if len({row.inode for row in rows}) != len(rows):
                refuse('duplicate_inode')
            return rows
        finally:
            os.close(directory)


class LinuxProc:
    @contextlib.contextmanager
    def open(self, pid):
        if not positive(pid):
            refuse('pid')
        fd = os.open('/proc/' + str(pid), os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW | os.O_CLOEXEC)
        try:
            yield Entry(fd, pid)
        finally:
            os.close(fd)


class ListenerObservation:
    """Measure the exact master-owned TCP set and exclude competing same ports.

    Inputs are trusted in-process composition, never worker/request JSON. The
    protocol labels are taken from the independently accepted profile: TLS and
    HTTP behavior must be measured separately, never inferred from a bound port.
    """
    def __init__(self, proc=None, clock=None):
        self.proc = proc if proc is not None else LinuxProc()
        self.clock = clock if clock is not None else admission.BootClock()

    def observe(self, process, expected):
        required = {'pid', 'started_ticks', 'uid', 'executable_sha256', 'argv_sha256', 'config_sha256'}
        if (type(process) is not dict or set(process) != required or not positive(process['pid'])
                or not positive(process['started_ticks']) or type(process['uid']) is not int or not 0 <= process['uid'] <= admission.MAX_ID
                or any(not sha(process[key]) for key in ('executable_sha256', 'argv_sha256', 'config_sha256'))
                or type(expected) is not list or not 1 <= len(expected) <= 16):
            refuse('input')
        endpoints = {}
        namespace = None
        for row in expected:
            if (type(row) is not dict or set(row) != {'address', 'port', 'protocol', 'namespace_inode', 'owner_pid', 'owner_started_ticks'}
                    or type(row['address']) is not str or type(row['port']) is not int or not 0 < row['port'] < 65536
                    or row['protocol'] not in ('http', 'https') or not positive(row['namespace_inode'])
                    or type(row['owner_pid']) is not int or row['owner_pid'] != process['pid']
                    or type(row['owner_started_ticks']) is not int or row['owner_started_ticks'] != process['started_ticks']):
                refuse('endpoint')
            try:
                family = socket.AF_INET6 if ':' in row['address'] else socket.AF_INET
                if socket.inet_ntop(family, socket.inet_pton(family, row['address'])) != row['address']:
                    refuse('address')
            except OSError as error:
                raise admission.Denied('frontend_listener_address') from error
            key = row['address'], row['port']
            if key in endpoints or namespace is not None and row['namespace_inode'] != namespace:
                refuse('endpoint')
            namespace = row['namespace_inode']; endpoints[key] = row
        boot, start = self.clock.sample()
        if type(start) is not int or not 0 < start <= admission.MAX_ID:
            refuse('clock')
        try:
            with self.proc.open(process['pid']) as entry:
                before = entry.process()
                measured = Process(process['pid'], process['started_ticks'], process['uid'], namespace,
                                   process['executable_sha256'], process['argv_sha256'])
                if before != measured:
                    refuse('process_identity')
                sockets = entry.sockets()
                rows = entry.listeners()
                ports = {port for _, port in endpoints}
                selected = tuple(sorted((row for row in rows if row.port in ports or row.inode in sockets),
                                        key=lambda row: (row.address, row.port, row.inode)))
                if (len(selected) != len(endpoints) or {(row.address, row.port) for row in selected} != set(endpoints)
                        or any(row.inode not in sockets or row.uid != before.uid for row in selected)):
                    refuse('ownership')
                after_sockets = entry.sockets()
                after_rows = entry.listeners()
                final_sockets = entry.sockets()
                known = sockets | after_sockets | final_sockets
                again = tuple(sorted((row for row in after_rows if row.port in ports or row.inode in known),
                                     key=lambda row: (row.address, row.port, row.inode)))
                if (again != selected or any(row.inode not in after_sockets for row in selected)
                        or any(row.inode not in final_sockets for row in selected)
                        or entry.process() != before):
                    refuse('changed')
                facts = [dict(address=row.address, port=row.port, protocol=endpoints[(row.address, row.port)]['protocol'],
                              namespace_inode=before.namespace_inode, owner_pid=before.pid, owner_started_ticks=before.started_ticks)
                         for row in selected]
        except OSError as error:
            raise admission.Denied('frontend_listener_proc_unavailable') from error
        final_boot, end = self.clock.sample()
        if (final_boot != boot or type(end) is not int or not start <= end <= admission.MAX_ID
                or end >= start + admission.LEASE_NS):
            refuse('expired')
        return dict(started_ns=start, completed_ns=end, facts=facts)
