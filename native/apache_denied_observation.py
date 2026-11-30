"""Observe a worker serving a specific held Apache generation.

The caller must pin the complete Apache profile, configure the private probe
with its actual generation and manifest digest, and own the log directory.
This observer cannot grant admission, publish proof, or control Apache.
"""

import dataclasses
import os
from pathlib import Path
import re
import secrets
import socket
import stat
import time


HOST = 'sitecritter-frontend-observation.invalid'
PATH = '/.well-known/sitecritter-frontend-probe/'
COHORT_PATH = '/.well-known/sitecritter-frontend-cohort/'
COHORT_HEADER = 'X-SiteCritter-Cohort-Key'
LOG = 'apache-probe.log'
APACHE = '/usr/sbin/apache2'
MAX_LOG_BYTES = 16384
MAX_STATUS_BYTES = 65536
MAX_WORKERS = 128
PORT_FLOOR = '/proc/sys/net/ipv4/ip_unprivileged_port_start'


class ObservationRefused(RuntimeError):
    pass


def validate_marker(generation, manifest_sha256):
    if (type(generation) is not int or not 0 < generation <= 2**63 - 1
            or type(manifest_sha256) is not str or re.fullmatch('[0-9a-f]{64}', manifest_sha256) is None):
        raise ObservationRefused('apache_generation_marker')


def validate_port(port):
    if type(port) is not int or not 1023 < port < 65536:
        raise ObservationRefused('apache_probe_port')


def absolute_path(path):
    return (type(path) is str and re.fullmatch(r'/[a-zA-Z0-9_./-]+', path) is not None
            and all(part not in ('', '.', '..') for part in path[1:].split('/')))


def validate_cohort_key(key):
    if type(key) is not str or re.fullmatch('[0-9a-f]{64}', key) is None:
        raise ObservationRefused('apache_cohort_key')


def render_probe_vhost(port, log_path, generation, manifest_sha256, *, cohort_key=None):
    """Build an independently held loopback vhost with a fixed log format."""
    validate_port(port)
    validate_marker(generation, manifest_sha256)
    if not absolute_path(log_path) or Path(log_path).name != LOG:
        raise ObservationRefused('apache_probe_log_path')
    cohort = ''
    if cohort_key is not None:
        validate_cohort_key(cohort_key)
        cohort = (
            f'    <LocationMatch "^/\\.well-known/sitecritter-frontend-cohort/[0-9a-f]{{32}}$">\n'
            '        AuthMerging Off\n'
            f'        Require expr "%{{REQUEST_METHOD}} == \'GET\' && req(\'{COHORT_HEADER}\') == \'{cohort_key}\'"\n'
            '        SetHandler server-status\n'
            '    </LocationMatch>\n'
        )
    return (
        f'Listen 127.0.0.1:{port}\n'
        f'<VirtualHost 127.0.0.1:{port}>\n'
        f'    ServerName {HOST}\n'
        '    TraceEnable Off\n'
        '    <Location "/">\n'
        '        AuthMerging Off\n'
        '        Require all denied\n'
        '    </Location>\n'
        f'{cohort}'
        '    ErrorDocument 403 "Service unavailable."\n'
        f'    CustomLog "{log_path}" "%P %>s %U {generation} {manifest_sha256}"\n'
        '</VirtualHost>\n'
    ).encode('ascii')


@dataclasses.dataclass(frozen=True)
class DeniedWorker:
    generation: int
    manifest_sha256: str
    pid: int
    started: int


@dataclasses.dataclass(frozen=True)
class Worker:
    pid: int
    started: int
    old: bool
    stopping: bool


@dataclasses.dataclass(frozen=True)
class Cohort:
    parent: tuple[str, int, int]
    observed_by: DeniedWorker
    mpm_generation: int
    workers: tuple[Worker, ...]


def retained_workers(before, after):
    """Return every still-present older worker for one observed reload."""
    if (after.parent != before.parent
            or after.observed_by.generation != before.observed_by.generation + 1
            or after.mpm_generation != before.mpm_generation + 1
            or any(worker.old for worker in before.workers)):
        raise ObservationRefused('apache_cohort_transition')
    prior_ids = {(worker.pid, worker.started) for worker in before.workers}
    if any((worker.pid, worker.started) in prior_ids and not worker.old for worker in after.workers):
        raise ObservationRefused('apache_cohort_reclassified')
    return tuple(worker for worker in after.workers if worker.old)


def parse_event_status(body):
    # Apache event MPM lists a process in the connection summary even when it
    # has no detailed worker/thread row. ExtendedStatus must remain off.
    generation = re.findall(rb'<dt>Parent Server MPM Generation: ([0-9]{1,10})</dt>', body)
    table = re.findall(rb'<table rules="all" cellpadding="1%">\n(.*?)</table>', body, re.DOTALL)
    if (len(generation) != 1 or len(table) != 1 or b'<dt>Server MPM: event</dt>' not in body
            or b'<th>Srv</th>' in body
            or not table[0].startswith(b'<tr><th rowspan="2">Slot</th>')):
        raise ObservationRefused('apache_cohort_status')
    rows = table[0].split(b'</tr>\n')
    if len(rows) < 5 or rows[-1] != b'' or len(rows) > MAX_WORKERS + 4:
        raise ObservationRefused('apache_cohort_rows')
    counts = re.match(rb'<tr><td>Sum</td><td>([0-9]{1,3})</td><td>([0-9]{1,3})</td>', rows[-2])
    workers = {}
    slots = set()
    for row in rows[2:-2]:
        match = re.fullmatch(
            rb'<tr><td>([0-9]{1,3})</td><td>([1-9][0-9]{0,9})</td><td>(yes|no)( \(old gen\))?</td>'
            rb'<td>[0-9]+</td><td>(?:yes|no)</td>(?:<td>[0-9]+</td>){6}', row,
        )
        if match is None:
            raise ObservationRefused('apache_cohort_row')
        slot, pid = int(match[1]), int(match[2])
        if slot in slots or pid in workers:
            raise ObservationRefused('apache_cohort_duplicate')
        slots.add(slot)
        workers[pid] = (match[4] is not None, match[3] == b'yes')
    if (not workers or counts is None or int(counts[1]) != len(workers)
            or int(counts[2]) != sum(stopping for _, stopping in workers.values())):
        raise ObservationRefused('apache_cohort_total')
    return int(generation[0]), workers


def file_identity(info):
    return info.st_dev, info.st_ino


def unprivileged_port_floor():
    with open(PORT_FLOOR, 'rb') as stream:
        raw = stream.read(8)
    if re.fullmatch(rb'(?:0|[1-9][0-9]{0,4})\n', raw) is None:
        raise ObservationRefused('apache_cohort_port_floor')
    return int(raw)


def process_stat(pid):
    contents = (Path('/proc') / str(pid) / 'stat').read_text('ascii')
    fields = contents[contents.rindex(')') + 2:].split()
    if not contents.startswith(f'{pid} ('):
        raise ObservationRefused('apache_process_identity')
    return fields[0], int(fields[1]), int(fields[19])


def process_identity(pid, uid, executable):
    path = Path('/proc') / str(pid)

    def read_identity():
        state, parent, started = process_stat(pid)
        if state in ('Z', 'X'):
            raise ObservationRefused('apache_process_identity')
        return parent, started

    try:
        before = read_identity()
        # Linux procfs entries can be root-owned when the worker is non-dumpable.
        ids = re.search(r'^Uid:[\t ]+[0-9]+[\t ]+([0-9]+)[\t ]+[0-9]+[\t ]+[0-9]+$',
                        (path / 'status').read_text('ascii'), re.MULTILINE)
        if (ids is None or int(ids.group(1)) != uid or file_identity((path / 'exe').stat()) != executable
                or read_identity() != before):
            raise ObservationRefused('apache_process_identity')
        return before
    except (OSError, UnicodeError, ValueError, IndexError) as error:
        raise ObservationRefused('apache_process_identity') from error


class Observer:
    def __init__(self, port, log_dir_fd, parent_pid, worker_uid, profile_path, *, owner=0):
        validate_port(port)
        if (type(parent_pid) is not int or parent_pid <= 1 or type(worker_uid) is not int or worker_uid <= 0
                or not absolute_path(profile_path)):
            raise ObservationRefused('apache_process_argument')
        directory = os.fstat(log_dir_fd)
        if not stat.S_ISDIR(directory.st_mode) or directory.st_uid != owner or stat.S_IMODE(directory.st_mode) != 0o700:
            raise ObservationRefused('apache_probe_log_directory')
        apache = os.stat(APACHE, follow_symlinks=False)
        if not stat.S_ISREG(apache.st_mode) or apache.st_uid != 0 or apache.st_mode & 0o022:
            raise ObservationRefused('apache_executable')
        self.port = port
        self.directory = log_dir_fd
        self.owner = owner
        self.worker_uid = worker_uid
        self.parent = parent_pid
        self.parent_cmdline = f'{APACHE}\0-f\0{profile_path}\0-DFOREGROUND\0'.encode('ascii')
        self.executable = file_identity(apache)
        self.parent_identity = process_identity(parent_pid, owner, self.executable)
        self.boot_id = Path('/proc/sys/kernel/random/boot_id').read_text('ascii').strip()
        if re.fullmatch('[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}', self.boot_id) is None:
            raise ObservationRefused('apache_boot_identity')
        self.check_parent()

    def check_parent(self):
        try:
            with open(f'/proc/{self.parent}/cmdline', 'rb') as stream:
                cmdline = stream.read(len(self.parent_cmdline) + 1)
        except OSError as error:
            raise ObservationRefused('apache_parent_changed') from error
        if (cmdline != self.parent_cmdline
                or self.parent_identity != process_identity(self.parent, self.owner, self.executable)):
            raise ObservationRefused('apache_parent_changed')

    def check_cohort_endpoint(self):
        self.check_parent()
        if self.owner != 0:
            # Only a same-user, unprivileged test can use an ephemeral port.
            if self.owner != self.worker_uid or self.owner != os.getuid() or self.owner != os.geteuid():
                raise ObservationRefused('apache_cohort_fixture_identity')
            return
        sender = '/proc/thread-self/ns/net'
        apache = f'/proc/{self.parent}/ns/net'
        try:
            namespace = file_identity(os.stat(sender))
            if file_identity(os.stat(apache)) != namespace:
                raise ObservationRefused('apache_cohort_network_namespace')
            if not self.port < unprivileged_port_floor() <= 65535:
                raise ObservationRefused('apache_cohort_unprotected_port')
            if file_identity(os.stat(sender)) != namespace or file_identity(os.stat(apache)) != namespace:
                raise ObservationRefused('apache_cohort_network_namespace')
        except OSError as error:
            raise ObservationRefused('apache_cohort_endpoint_policy') from error
        self.check_parent()

    def check_log(self, fd):
        info = os.fstat(fd)
        named = os.stat(LOG, dir_fd=self.directory, follow_symlinks=False)
        if (not stat.S_ISREG(info.st_mode) or info.st_uid != self.owner or info.st_nlink != 1
                or stat.S_IMODE(info.st_mode) != 0o600 or file_identity(named) != file_identity(info)):
            raise ObservationRefused('apache_probe_log_identity')
        return info

    @staticmethod
    def remaining(deadline):
        value = deadline - time.monotonic()
        if value <= 0:
            raise ObservationRefused('apache_probe_timeout')
        return value

    def request(self, path, deadline, cohort_key):
        if cohort_key is not None:
            validate_cohort_key(cohort_key)
            self.check_cohort_endpoint()
        method = 'HEAD' if cohort_key is None else 'GET'
        version = '1.1' if cohort_key is None else '1.0'
        capability = '' if cohort_key is None else f'{COHORT_HEADER}: {cohort_key}\r\n'
        request = f'{method} {path} HTTP/{version}\r\nHost: {HOST}:{self.port}\r\n{capability}Connection: close\r\n\r\n'.encode('ascii')
        limit = 512 if cohort_key is None else MAX_STATUS_BYTES
        with socket.create_connection(('127.0.0.1', self.port), timeout=self.remaining(deadline)) as connection:
            if cohort_key is not None:
                self.check_cohort_endpoint()
            connection.settimeout(self.remaining(deadline))
            connection.sendall(request)
            response = bytearray()
            while len(response) <= limit:
                connection.settimeout(self.remaining(deadline))
                chunk = connection.recv(min(8192, limit + 1 - len(response)))
                if not chunk:
                    break
                response.extend(chunk)
                if cohort_key is None and b'\r\n' in response:
                    break
        if len(response) > limit:
            raise ObservationRefused('apache_probe_response_limit')
        status = b'403' if cohort_key is None else b'200'
        line, delimiter, _ = response.partition(b'\r\n')
        if not delimiter or re.fullmatch(rb'HTTP/1\.[01] ' + status + rb' [\x20-\x7e]+', line) is None:
            raise ObservationRefused('apache_probe_unexpected_status')
        if cohort_key is None:
            return status, b''
        _, delimiter, body = response.partition(b'\r\n\r\n')
        if not delimiter or not body.rstrip().endswith(b'</html>'):
            raise ObservationRefused('apache_cohort_response')
        return status, bytes(body)

    def observe(self, generation, manifest_sha256):
        worker, _ = self.exchange(generation, manifest_sha256, None)
        return worker

    def exchange(self, generation, manifest_sha256, cohort_key):
        validate_marker(generation, manifest_sha256)
        if cohort_key is not None:
            validate_cohort_key(cohort_key)
        self.check_parent()
        # Nonblocking open also prevents a substituted FIFO from stalling before fstat.
        try:
            fd = os.open(LOG, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK, dir_fd=self.directory)
        except OSError as error:
            raise ObservationRefused('apache_probe_io') from error
        try:
            self.check_log(fd)
            start = os.lseek(fd, 0, os.SEEK_END)
            path = (PATH if cohort_key is None else COHORT_PATH) + secrets.token_hex(16)
            deadline = time.monotonic() + 2
            status, body = self.request(path, deadline, cohort_key)
            result = self.read_record(fd, start, path, status, generation, manifest_sha256, deadline)
            self.check_parent()
            self.check_log(fd)
            self.remaining(deadline)
            return result, body
        except OSError as error:
            raise ObservationRefused('apache_probe_io') from error
        finally:
            os.close(fd)

    def read_record(self, fd, start, path, status, generation, manifest_sha256, deadline):
        marker = path.encode('ascii')
        available = bytearray()
        while True:
            self.remaining(deadline)
            if self.check_log(fd).st_size < start + len(available):
                raise ObservationRefused('apache_probe_log_truncated')
            available.extend(os.read(fd, MAX_LOG_BYTES + 1 - len(available)))
            if len(available) > MAX_LOG_BYTES:
                raise ObservationRefused('apache_probe_log_limit')
            rows = [line.split(b' ') for line in available.split(b'\n')[:-1]]
            matches = [values for values in rows if len(values) >= 3 and values[2] == marker]
            if matches:
                break
            time.sleep(min(0.01, self.remaining(deadline)))
        expected = [status, marker, str(generation).encode('ascii'), manifest_sha256.encode('ascii')]
        if len(matches) != 1 or matches[0][1:] != expected or re.fullmatch(rb'[1-9][0-9]{0,9}', matches[0][0]) is None:
            raise ObservationRefused('apache_probe_generation_mismatch')
        pid = int(matches[0][0])
        parent, started = process_identity(pid, self.worker_uid, self.executable)
        if parent != self.parent:
            raise ObservationRefused('apache_probe_worker_parent')
        return DeniedWorker(generation, manifest_sha256, pid, started)

    def child_identities(self):
        self.check_parent()
        tasks = Path('/proc') / str(self.parent) / 'task'
        children = {}
        try:
            with os.scandir(tasks) as entries:
                for index, entry in enumerate(entries):
                    if index >= MAX_WORKERS or not entry.name.isascii() or not entry.name.isdecimal():
                        raise ObservationRefused('apache_cohort_tasks')
                    with open(Path(entry.path) / 'children', 'rb') as stream:
                        raw = stream.read(MAX_WORKERS * 11 + 1)
                    if len(raw) > MAX_WORKERS * 11 or re.fullmatch(rb'(?:[1-9][0-9]{0,9} )*', raw) is None:
                        raise ObservationRefused('apache_cohort_children')
                    for field in raw.split():
                        pid = int(field)
                        if len(children) >= MAX_WORKERS or pid in children:
                            raise ObservationRefused('apache_cohort_children')
                        parent, start = process_identity(pid, self.worker_uid, self.executable)
                        if parent != self.parent:
                            raise ObservationRefused('apache_cohort_child_parent')
                        children[pid] = start
        except OSError as error:
            raise ObservationRefused('apache_cohort_proc') from error
        self.check_parent()
        return children

    def observe_cohort(self, generation, manifest_sha256, cohort_key):
        validate_cohort_key(cohort_key)
        before = self.child_identities()
        serving, body = self.exchange(generation, manifest_sha256, cohort_key)
        mpm_generation, reported = parse_event_status(body)
        after = self.child_identities()
        if before != after or set(reported) != set(after):
            raise ObservationRefused('apache_cohort_inventory_changed')
        if after.get(serving.pid) != serving.started or reported[serving.pid][0]:
            raise ObservationRefused('apache_cohort_serving_worker')
        workers = tuple(Worker(pid, after[pid], *reported[pid]) for pid in sorted(reported))
        return Cohort((self.boot_id, self.parent, self.parent_identity[1]), serving, mpm_generation, workers)

    def corroborate_drain(self, before, after, overlap=None):
        self.check_parent()
        if after.parent != (self.boot_id, self.parent, self.parent_identity[1]):
            raise ObservationRefused('apache_cohort_parent')
        draining = retained_workers(before, after)
        known = {(worker.pid, worker.started) for worker in before.workers}
        if overlap is not None:
            if (overlap.observed_by.generation != after.observed_by.generation
                    or overlap.observed_by.manifest_sha256 != after.observed_by.manifest_sha256):
                raise ObservationRefused('apache_cohort_transition')
            known.update((worker.pid, worker.started) for worker in retained_workers(before, overlap))
        present = {(worker.pid, worker.started) for worker in after.workers}
        for pid, started in sorted(known - present):
            try:
                state, _, current_start = process_stat(pid)
            except FileNotFoundError:
                continue
            except (OSError, UnicodeError, ValueError, IndexError) as error:
                raise ObservationRefused('apache_cohort_worker_exit') from error
            if current_start == started and state not in ('Z', 'X'):
                raise ObservationRefused('apache_cohort_worker_still_present')
        self.check_parent()
        return draining
