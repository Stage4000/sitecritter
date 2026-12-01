"""Protected current configuration provenance, held across private observations.

This is not proof of a historical load/reload. Controlled execution, all other
scopes and root/source leases remain required. No installer or service control.
"""
if __name__ == '__main__':
    raise SystemExit(78)

import contextlib
import dataclasses
import hashlib
import json
import os
from pathlib import PurePosixPath
import re
import stat
import threading

import apache_denied_observation as apache
import frontend_listener_observation as listener
import frontend_module_observation as images
import request_admission as admission

MAX_FILE = 65536
MAX_TOTAL = 8 * 1024 * 1024
MAX_ENV = 65536


def refuse(code):
    raise admission.Denied('frontend_process_' + code)


def digest(raw):
    return hashlib.sha256(raw).hexdigest()


def canonical(value):
    return json.dumps(value, sort_keys=True, separators=(',', ':'), ensure_ascii=True, allow_nan=False).encode()


def path(value):
    return (type(value) is str and 0 < len(value) <= 240 and value.startswith('/')
            and re.fullmatch(r'/[A-Za-z0-9_./-]+', value) is not None
            and all(p not in ('', '.', '..') for p in value[1:].split('/')))


@dataclasses.dataclass(frozen=True)
class Layout:
    # Constructor-only fixture seams, never profile/request/environment fields.
    root: str = '/etc/sitecritter'
    log_directory: str = '/var/lib/sitecritter/frontend-serving-v2/private/probe-log'

    def __post_init__(self):
        if not path(self.root) or not path(self.log_directory):
            refuse('layout')

    @property
    def master(self): return self.root + '/apache-frontend.conf'
    @property
    def frontend(self): return self.root + '/frontend'
    @property
    def selector(self): return self.frontend + '/frontend.conf'
    @property
    def probe(self): return self.frontend + '/cohort-probe.conf'
    @property
    def key(self): return self.frontend + '/cohort-probe.key'
    @property
    def generations(self): return self.frontend + '/generations'
    @property
    def argv(self): return (apache.APACHE + '\0-f\0' + self.master + '\0-DFOREGROUND\0').encode('ascii')


LAYOUT = Layout()


def policy(value, layout=LAYOUT):
    if (type(value) is not dict or set(value) != {'files', 'environment_sha256', 'cohort_key_sha256', 'worker_uid', 'probe_port'}
            or type(value['files']) is not dict or not 1 <= len(value['files']) <= 32 or layout.master not in value['files']
            or any(not path(p) or not p.startswith(layout.root + '/') or p.startswith(layout.frontend + '/')
                   or not p.endswith('.conf') or not listener.sha(h) for p, h in value['files'].items())
            or not listener.sha(value['environment_sha256']) or not listener.sha(value['cohort_key_sha256'])
            or not listener.positive(value['worker_uid']) or type(value['probe_port']) is not int
            or not 0 < value['probe_port'] < 65536):
        refuse('configuration_policy')


def fragments(value, generation, layout=LAYOUT):
    if not listener.positive(generation) or type(value) is not list or not 2 <= len(value) <= 66:
        refuse('fragments')
    result, services = {}, []
    for index, row in enumerate(value):
        if (type(row) is not dict or set(row) != {'name', 'sha256', 'uid', 'gid', 'mode'}
                or not listener.sha(row['sha256']) or type(row['uid']) is not int or row['uid'] != 0
                or type(row['gid']) is not int or row['gid'] != 0 or type(row['mode']) is not int or row['mode'] != 0o644):
            refuse('fragment')
        name = row['name']
        if index < 2:
            if name != ('000-deny.conf', '010-panel.conf')[index]: refuse('fragment_order')
        else:
            match = re.fullmatch(r'100-service-([1-9][0-9]{0,18})\.conf', name) if type(name) is str else None
            if match is None or not listener.positive(int(match[1])): refuse('fragment_name')
            services.append(int(match[1]))
        result[layout.generations + '/' + str(generation) + '/' + name] = row['sha256']
    if services != sorted(set(services)):
        refuse('fragment_order')
    return result


def selector(files):
    return ''.join('Include "' + p + '"\n' for p in files).encode('ascii')


def bindings(configuration, generation, fragment_rows, manifest_sha256, layout=LAYOUT):
    policy(configuration, layout)
    if not listener.sha(manifest_sha256): refuse('manifest')
    dynamic = fragments(fragment_rows, generation, layout)
    files = {**configuration['files'], **dynamic, layout.selector: digest(selector(dynamic))}
    # A redacted canonical template plus the independently approved key hash
    # binds exact probe bytes without exposing the key or introducing a
    # profile -> manifest -> probe -> profile hash cycle.
    redacted = apache.render_probe_vhost(configuration['probe_port'], layout.log_directory + '/' + apache.LOG,
                                         generation, manifest_sha256, cohort_key='0' * 64)
    probe = dict(path=layout.probe, key_path=layout.key, cohort_key_sha256=configuration['cohort_key_sha256'],
                 redacted_template_sha256=digest(redacted))
    return dict(files=files, probe=probe)


def configuration_digest(configuration, generation, fragment_rows, manifest_sha256, layout=LAYOUT):
    return digest(canonical(bindings(configuration, generation, fragment_rows, manifest_sha256, layout)))


class Files:
    """Held no-follow files beneath a trusted owned base (production: root /)."""
    def __init__(self, base='/', owner=0, group=0):
        self.base, self.owner, self.group = base, owner, group

    def check_directory(self, fd):
        info = os.fstat(fd)
        if not stat.S_ISDIR(info.st_mode) or info.st_uid != self.owner or info.st_gid != self.group or info.st_mode & 0o022:
            refuse('directory')
        return images.file_identity(info)

    @contextlib.contextmanager
    def directory(self, target, mode=None):
        if not path(target) or (self.base != '/' and not path(self.base)):
            refuse('path')
        try:
            parts = PurePosixPath(target).relative_to(PurePosixPath(self.base)).parts
        except ValueError as error:
            raise admission.Denied('frontend_process_path') from error
        fd = os.open(self.base, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW | os.O_CLOEXEC)
        ancestors = []
        try:
            ancestors.append(self.check_directory(fd))
            for part in parts:
                child = os.open(part, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW | os.O_CLOEXEC, dir_fd=fd)
                os.close(fd); fd = child
                ancestors.append(self.check_directory(fd))
            if mode is not None and stat.S_IMODE(os.fstat(fd).st_mode) != mode:
                refuse('directory_mode')
            yield fd, tuple(ancestors)
        finally:
            os.close(fd)

    @contextlib.contextmanager
    def open(self, target, mode):
        if not path(target): refuse('path')
        with self.directory(str(PurePosixPath(target).parent)) as (parent, ancestors):
            fd = os.open(PurePosixPath(target).name, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK | os.O_CLOEXEC, dir_fd=parent)
            try:
                info = os.fstat(fd)
                if (not stat.S_ISREG(info.st_mode) or info.st_uid != self.owner or info.st_gid != self.group
                        or info.st_nlink != 1 or stat.S_IMODE(info.st_mode) != mode):
                    refuse('file_metadata')
                yield images.Image(fd, ancestors, target)
            finally:
                os.close(fd)

    def verify(self, held):
        with self.open(held.path, stat.S_IMODE(held.identity[4])) as named:
            if (named.identity != held.identity or named.ancestors != held.ancestors
                    or images.file_identity(os.fstat(held.fd)) != held.identity):
                refuse('file_changed')


class Entry(images.Entry):
    def context(self):
        value = super().context()
        if value[0] != os.stat('/proc/thread-self/ns/mnt').st_ino:
            refuse('mount_namespace')
        return value

    def environment(self):
        raw = listener.read_fd(self.entry.directory, 'environ', MAX_ENV)
        if raw and not raw.endswith(b'\0'): refuse('environment')
        names = []
        for item in raw.split(b'\0')[:-1] if raw else []:
            name, separator, _ = item.partition(b'=')
            if not separator or re.fullmatch(rb'[A-Za-z_][A-Za-z0-9_]*', name) is None or name in names:
                refuse('environment')
            names.append(name)
        return digest(raw)


class LinuxProc:
    @contextlib.contextmanager
    def open(self, pid):
        with listener.LinuxProc().open(pid) as entry:
            yield Entry(entry)


def directives(raw, *, dynamic=False):
    includes, modules = [], []
    for line in raw.decode('ascii').splitlines():
        line = line.strip()
        if not line or line.startswith('#'): continue
        if '\x00' in line or line.endswith('\\') or '${' in line:
            refuse('config_syntax')
        directive = line.split(None, 1)[0].lower()
        if directive == 'include':
            match = re.fullmatch(r'(?i:Include) "(/[A-Za-z0-9_./-]+)"', line)
            if dynamic or match is None or not path(match[1]): refuse('config_include')
            includes.append(match[1])
        elif directive in ('includeoptional', 'define', 'undefine', 'loadfile', 'use', '<macro') or directive.startswith('<macro'):
            refuse('config_directive')
        elif directive == 'loadmodule':
            match = re.fullmatch(r'(?i:LoadModule) ([a-z0-9_]+)_module "(/usr/lib/apache2/modules/mod_[a-z0-9_]+\.so)"', line)
            if dynamic or match is None or match[2] != images.MODULE_ROOT + 'mod_' + match[1] + '.so':
                refuse('config_module')
            modules.append(match[2])
    return includes, modules


class Capture:
    def __init__(self, check, probe, process):
        self._check, self._probe, self._process = check, probe, process
        self._active, self._scope = True, None
        self._approval_pending = False
        self._lock = threading.RLock()

    def observe(self, generation, manifest_sha256):
        with self._lock:
            if not self._active: refuse('capture_closed')
            self._check()
            result = self._probe(generation, manifest_sha256)
            self._check()
            return result

    @property
    def identity(self):
        if not self._active: refuse('capture_closed')
        self._check()
        return self._process.copy()

    @property
    def scope(self):
        if self._approval_pending: refuse('capture_incomplete')
        return self._completed_scope()

    def _completed_scope(self):
        if self._active or self._scope is None: refuse('capture_incomplete')
        return dict(started_ns=self._scope[0], completed_ns=self._scope[1], facts=self._process.copy())


class ProcessObservation:
    def __init__(self, files=None, proc=None, clock=None, layout=LAYOUT, observer_factory=apache.Observer):
        self.files = files if files is not None else Files()
        self.proc = proc if proc is not None else LinuxProc()
        self.clock = clock if clock is not None else admission.BootClock()
        self.layout, self.observer_factory = layout, observer_factory

    @contextlib.contextmanager
    def capture(self, process, configuration, generation, fragment_rows, manifest_sha256, modules, candidate_sha256):
        expected = bindings(configuration, generation, fragment_rows, manifest_sha256, self.layout)
        required = {'pid', 'started_ticks', 'uid', 'executable_sha256', 'argv_sha256', 'config_sha256'}
        if (type(process) is not dict or set(process) != required or not listener.positive(process['pid'])
                or not listener.positive(process['started_ticks']) or type(process['uid']) is not int
                or not 0 <= process['uid'] <= admission.MAX_ID or process['uid'] != self.files.owner
                or any(not listener.sha(process[k]) for k in ('executable_sha256', 'argv_sha256', 'config_sha256'))
                or process['argv_sha256'] != digest(self.layout.argv) or process['config_sha256'] != digest(canonical(expected))
                or not listener.sha(candidate_sha256)
                or type(modules) is not dict or not 1 <= len(modules) <= 128
                or any(type(p) is not str or images.MODULE.fullmatch(p) is None or not listener.sha(h) for p, h in modules.items())):
            refuse('input')
        process = process.copy(); configuration = json.loads(canonical(configuration)); modules = modules.copy()
        fragment_rows = json.loads(canonical(fragment_rows))
        boot, start = self.clock.sample()
        if type(start) is not int or not 0 < start <= admission.MAX_ID: refuse('clock')
        result = None; completed = None
        try:
            with contextlib.ExitStack() as held, self.proc.open(process['pid']) as entry:
                initial, context, environment = entry.process(), entry.context(), entry.environment()
                if (any(getattr(initial, k) != process[k] for k in required - {'config_sha256'})
                        or environment != configuration['environment_sha256']):
                    refuse('identity')
                handles, contents, measured, total = [], {}, {}, 0
                for target in expected['files']:
                    handle = held.enter_context(self.files.open(target, 0o644)); handles.append(handle)
                    raw = handle.read(MAX_FILE); total += len(raw)
                    if total > MAX_TOTAL or digest(raw) != expected['files'][target]: refuse('config_digest')
                    contents[target] = raw; measured[target] = digest(raw)
                # Every static config is reachable exactly once, and only the
                # derived selector/probe can escape that static set.
                visited, loaded = set(), []
                def visit(target, depth=0):
                    if depth > 32 or target in visited: refuse('config_cycle')
                    visited.add(target)
                    if target in (self.layout.selector, self.layout.probe): return
                    if target not in configuration['files']: refuse('config_include')
                    includes, names = directives(contents[target]); loaded.extend(names)
                    for child in includes: visit(child, depth + 1)
                visit(self.layout.master)
                if (visited != set(configuration['files']) | {self.layout.selector, self.layout.probe}
                        or len(loaded) != len(set(loaded)) or set(loaded) != set(modules)):
                    refuse('config_closure')
                dynamic = fragments(fragment_rows, generation, self.layout)
                if contents[self.layout.selector] != selector(dynamic): refuse('selector')
                for target in dynamic: directives(contents[target], dynamic=True)
                candidate = {PurePosixPath(p).name: contents[p].decode('ascii') for p in dynamic}
                if digest(json.dumps(candidate, separators=(',', ':'), ensure_ascii=True, allow_nan=False).encode()) != candidate_sha256:
                    refuse('candidate')
                key_file = held.enter_context(self.files.open(self.layout.key, 0o600)); handles.append(key_file)
                key_raw = key_file.read(65)
                if re.fullmatch(rb'[0-9a-f]{64}\n', key_raw) is None or digest(key_raw[:-1]) != configuration['cohort_key_sha256']:
                    refuse('cohort_key')
                key = key_raw[:-1].decode('ascii')
                probe_file = held.enter_context(self.files.open(self.layout.probe, 0o600)); handles.append(probe_file)
                probe_raw = probe_file.read(MAX_FILE)
                total += len(key_raw) + len(probe_raw)
                if total > MAX_TOTAL: refuse('config_size')
                if probe_raw != apache.render_probe_vhost(configuration['probe_port'], self.layout.log_directory + '/' + apache.LOG,
                                                          generation, manifest_sha256, cohort_key=key):
                    refuse('probe_template')
                log_fd, log_ancestors = held.enter_context(self.files.directory(self.layout.log_directory, 0o700))
                actual = dict(files=measured, probe=dict(expected['probe'], cohort_key_sha256=digest(key_raw[:-1])))
                if digest(canonical(actual)) != process['config_sha256']: refuse('config_binding')
                def check():
                    now_boot, now = self.clock.sample()
                    if now_boot != boot or type(now) is not int or not start <= now < start + admission.LEASE_NS:
                        refuse('expired')
                    if entry.process() != initial or entry.context() != context or entry.environment() != environment:
                        refuse('identity_changed')
                    for handle in handles: self.files.verify(handle)
                    with self.files.directory(self.layout.log_directory, 0o700) as (named, ancestors):
                        if (images.file_identity(os.fstat(log_fd)) != images.file_identity(os.fstat(named))
                                or ancestors != log_ancestors): refuse('log_directory_changed')
                private = [None]
                def probe(number, manifest):
                    if number != generation or type(number) is not int or manifest != manifest_sha256: refuse('probe_marker')
                    if private[0] is None:
                        private[0] = self.observer_factory(configuration['probe_port'], log_fd, process['pid'],
                                                          configuration['worker_uid'], self.layout.master, owner=self.files.owner)
                    return private[0].observe_cohort(number, manifest, key)
                result = Capture(check, probe, process)
                check()
                try:
                    yield result
                    check()
                    end_boot, end = self.clock.sample()
                    if end_boot != boot or type(end) is not int or not start <= end < start + admission.LEASE_NS:
                        refuse('expired')
                    completed = start, end
                finally:
                    result._active = False
            result._scope = completed
        except (OSError, ValueError, UnicodeError, IndexError, apache.ObservationRefused) as error:
            if result is not None: result._scope = None
            raise admission.Denied('frontend_process_unavailable') from error
        finally:
            if result is not None: result._active = False
