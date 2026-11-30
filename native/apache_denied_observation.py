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
LOG = 'apache-probe.log'
APACHE = '/usr/sbin/apache2'
MAX_LOG_BYTES = 16384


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


def render_probe_vhost(port, log_path, generation, manifest_sha256):
    """Build an independently held loopback vhost with a fixed log format."""
    validate_port(port)
    validate_marker(generation, manifest_sha256)
    if not absolute_path(log_path) or Path(log_path).name != LOG:
        raise ObservationRefused('apache_probe_log_path')
    return (
        f'Listen 127.0.0.1:{port}\n'
        f'<VirtualHost 127.0.0.1:{port}>\n'
        f'    ServerName {HOST}\n'
        '    <Location "/">\n'
        '        AuthMerging Off\n'
        '        Require all denied\n'
        '    </Location>\n'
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


def file_identity(info):
    return info.st_dev, info.st_ino


def process_identity(pid, uid, executable):
    path = Path('/proc') / str(pid)

    def read_identity():
        contents = (path / 'stat').read_text('ascii')
        fields = contents[contents.rindex(')') + 2:].split()
        if not contents.startswith(f'{pid} (') or fields[0] in ('Z', 'X'):
            raise ObservationRefused('apache_process_identity')
        return int(fields[1]), int(fields[19])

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

    def request_denial(self, path, deadline):
        request = f'HEAD {path} HTTP/1.1\r\nHost: {HOST}:{self.port}\r\nConnection: close\r\n\r\n'.encode('ascii')
        with socket.create_connection(('127.0.0.1', self.port), timeout=self.remaining(deadline)) as connection:
            connection.settimeout(self.remaining(deadline))
            connection.sendall(request)
            response = bytearray()
            while b'\r\n' not in response and len(response) < 512:
                connection.settimeout(self.remaining(deadline))
                chunk = connection.recv(512 - len(response))
                if not chunk:
                    break
                response.extend(chunk)
        line, delimiter, _ = response.partition(b'\r\n')
        if not delimiter or re.fullmatch(rb'HTTP/1\.[01] 403 [\x20-\x7e]+', line) is None:
            raise ObservationRefused('apache_probe_not_denied')

    def observe(self, generation, manifest_sha256):
        validate_marker(generation, manifest_sha256)
        self.check_parent()
        # Nonblocking open also prevents a substituted FIFO from stalling before fstat.
        try:
            fd = os.open(LOG, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK, dir_fd=self.directory)
        except OSError as error:
            raise ObservationRefused('apache_probe_io') from error
        try:
            self.check_log(fd)
            start = os.lseek(fd, 0, os.SEEK_END)
            path = PATH + secrets.token_hex(16)
            deadline = time.monotonic() + 2
            self.request_denial(path, deadline)
            result = self.read_record(fd, start, path, generation, manifest_sha256, deadline)
            self.check_parent()
            self.check_log(fd)
            self.remaining(deadline)
            return result
        except OSError as error:
            raise ObservationRefused('apache_probe_io') from error
        finally:
            os.close(fd)

    def read_record(self, fd, start, path, generation, manifest_sha256, deadline):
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
        expected = [b'403', marker, str(generation).encode('ascii'), manifest_sha256.encode('ascii')]
        if len(matches) != 1 or matches[0][1:] != expected or re.fullmatch(rb'[1-9][0-9]{0,9}', matches[0][0]) is None:
            raise ObservationRefused('apache_probe_generation_mismatch')
        pid = int(matches[0][0])
        parent, started = process_identity(pid, self.worker_uid, self.executable)
        if parent != self.parent:
            raise ObservationRefused('apache_probe_worker_parent')
        return DeniedWorker(generation, manifest_sha256, pid, started)
