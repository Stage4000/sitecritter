#!/usr/bin/env python3
"""Read-only, bounded provenance audit for the managed development release.

Run this command from trusted reviewed source with an independently chosen
commit, archive and SHA-256. It never fetches, imports payload code, reads shared
private content, repairs files, or starts/stops services. This is not an updater
or native-hosting acceptance tool.
"""
import argparse
import datetime
import hashlib
import importlib.util
import json
import os
from pathlib import Path
import re
import stat
import subprocess
import sys

SPEC = importlib.util.spec_from_file_location(
    'sitecritter_release_artifact',
    Path(__file__).resolve().parents[1] / 'install/ubuntu-24.04/release-artifact.py',
)
ARTIFACT = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(ARTIFACT)
MAX_METADATA = 8 * 1024 * 1024
SHARED = {'.env': 'shared/.env', 'storage': 'shared/storage', 'public/uploads': 'shared/uploads'}
PRIVATE_METADATA = {'.release-version', '.dev-source-provenance.json'}
BACKEND = {'src', 'bin', 'bootstrap', 'config'}


class ObservationError(Exception):
    """A fixed public reason, never an exception containing host data."""
    CODES = {'unprotected_directory', 'unprotected_or_nonregular_file', 'file_limit',
             'observation_changed', 'inventory_limit', 'invalid_arguments',
             'unsupported_environment', 'current_not_a_symlink',
             'release_outside_managed_layout', 'worker_unavailable',
             'worker_changed', 'worker_outside_managed_layout', 'scheduler_unavailable',
             'scheduler_run_failed', 'scheduler_run_unverified', 'scheduler_trigger_unverified'}

    def __init__(self, code):
        self.code = code if code in self.CODES else 'observation_unavailable_or_changed'
        super().__init__(self.code)


def signature(value):
    return (value.st_dev, value.st_ino, value.st_mode, value.st_uid,
            value.st_gid, value.st_size, value.st_mtime_ns, value.st_ctime_ns)


def protected(value, owner):
    return value.st_uid == owner and not value.st_mode & 0o022


def json_object(data):
    return json.loads(data, object_pairs_hook=ARTIFACT.unique_object)


class Snapshot:
    """Descriptor-relative, no-follow reads and a final pathname recheck."""
    def __init__(self, directory, owner):
        self.path, self.owner = Path(directory), owner
        self.fd = os.open(self.path, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW)
        try:
            if not protected(os.fstat(self.fd), owner):
                raise ObservationError('unprotected_directory')
            self.seen = {'': signature(os.fstat(self.fd))}
        except BaseException:
            os.close(self.fd)
            raise

    def close(self):
        os.close(self.fd)

    def open(self, name, directory=False):
        ARTIFACT.safe_path(name)
        parent = os.dup(self.fd)
        try:
            parts = name.split('/')
            for part in parts[:-1]:
                child = os.open(part, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW, dir_fd=parent)
                os.close(parent)
                parent = child
                if not protected(os.fstat(parent), self.owner):
                    raise ObservationError('unprotected_directory')
            flags = os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK
            if directory:
                flags |= os.O_DIRECTORY
            result = os.open(parts[-1], flags, dir_fd=parent)
        finally:
            os.close(parent)
        return result

    def read(self, name, limit):
        fd = self.open(name)
        try:
            before = os.fstat(fd)
            if not stat.S_ISREG(before.st_mode) or not protected(before, self.owner):
                raise ObservationError('unprotected_or_nonregular_file')
            if before.st_size > limit:
                raise ObservationError('file_limit')
            with os.fdopen(os.dup(fd), 'rb') as stream:
                data = stream.read(limit + 1)
            if len(data) > limit or signature(before) != signature(os.fstat(fd)):
                raise ObservationError('observation_changed')
            self.seen[name] = signature(before)
            return data
        finally:
            os.close(fd)

    def stable(self):
        if signature(self.path.lstat()) != self.seen['']:
            return False
        for name, expected in self.seen.items():
            if not name:
                continue
            fd = self.open(name, directory=stat.S_ISDIR(expected[2]))
            try:
                if signature(os.fstat(fd)) != expected:
                    return False
            finally:
                os.close(fd)
        return True


class WorkerEntrypointError(ObservationError):
    CODES = {'worker_entrypoint_unverified'}


def verified_worker_cwd(process):
    cwd = (process / 'cwd').resolve(strict=True)
    with (process / 'cmdline').open('rb') as arguments:
        raw = arguments.read(4097)
    # Installer emits one of these PHP paths and an absolute worker script.
    # Never report raw argv, which may contain private options on a misconfigured host.
    fields = raw.split(b'\0')
    if (len(raw) > 4096 or len(fields) != 3 or fields[2] or
            fields[0] not in (b'/usr/bin/php', b'/usr/bin/php8.5')):
        raise WorkerEntrypointError('worker_entrypoint_unverified')
    script = Path(os.fsdecode(fields[1]))
    expected = cwd / 'bin' / 'worker.php'
    managed = cwd.parent.parent / 'current' / 'bin' / 'worker.php'
    if script not in (expected, managed):
        raise WorkerEntrypointError('worker_entrypoint_unverified')
    try:
        if script.resolve(strict=True) != expected:
            raise WorkerEntrypointError('worker_entrypoint_unverified')
    except (OSError, ValueError, RuntimeError):
        raise WorkerEntrypointError('worker_entrypoint_unverified') from None
    return cwd


def worker_snapshot():
    """Verify the fixed unit and script without returning process arguments."""
    run = subprocess.run(
        ['/usr/bin/systemctl', 'show', 'unified-hosting-worker.service', '-p', 'MainPID', '--value'],
        cwd='/', env={'PATH': '/usr/bin:/bin', 'LANG': 'C', 'LC_ALL': 'C'},
        capture_output=True, timeout=5, check=True,
    )
    if not re.fullmatch(rb'[1-9][0-9]{0,9}\n?', run.stdout):
        raise ObservationError('worker_unavailable')
    pid = int(run.stdout)
    process = Path('/proc') / str(pid)
    def started():
        # comm may contain spaces or parentheses; fields after it start at 3.
        text = (process / 'stat').read_text()
        end = text.rfind(')')
        fields = text[end + 1:].split()
        if end < 0 or len(fields) <= 19 or not re.fullmatch(r'[0-9]+', fields[19]):
            raise ObservationError('worker_unavailable')
        return int(fields[19])

    before = started()
    cwd = verified_worker_cwd(process)
    if before != started():
        raise ObservationError('worker_changed')
    return {'pid': pid, 'started_ticks': before, 'cwd': str(cwd)}


SCHEDULER_SERVICE = 'unified-hosting-scheduler.service'
SCHEDULER_TIMER = 'unified-hosting-scheduler.timer'
EXEC_START = re.compile(
    r"\{ path=(/usr/bin/php(?:8\.[45])?) ; argv\[\]=\1 (/[-A-Za-z0-9_./]+/bin/schedule\.php) ; ignore_errors=no ; [^{}]* \}"
)


def unit_properties(unit, fields):
    result = subprocess.run(
        ['/usr/bin/systemctl', 'show', '--all', unit, *['--property=' + field for field in sorted(fields)]],
        cwd='/', env={'PATH': '/usr/bin:/bin', 'LANG': 'C', 'LC_ALL': 'C'},
        capture_output=True, timeout=5, check=True,
    )
    if len(result.stdout) > 16 * 1024:
        raise ObservationError('scheduler_unavailable')
    values = {}
    for line in result.stdout.decode('utf-8', errors='strict').splitlines():
        key, sep, value = line.partition('=')
        if not sep or key not in fields or key in values:
            raise ObservationError('scheduler_unavailable')
        values[key] = value
    if fields != values.keys():
        raise ObservationError('scheduler_unavailable')
    return values


def scheduler_execution(service):
    """A waiting timer can coexist with a failed or never-started oneshot."""
    if (service['ActiveState'] == 'failed' or service['Result'] in
            {'exit-code', 'signal', 'core-dump', 'timeout', 'watchdog', 'oom-kill', 'resources', 'protocol',
             'start-limit-hit'}):
        raise ObservationError('scheduler_run_failed')
    if (service['ActiveState'] != 'inactive' or service['Result'] != 'success' or
            service['ExecMainCode'] != str(os.CLD_EXITED)):
        raise ObservationError('scheduler_run_unverified')
    status = service['ExecMainStatus']
    if not re.fullmatch(r'0|[1-9][0-9]{0,2}', status) or int(status) > 255:
        raise ObservationError('scheduler_run_unverified')
    if status != '0':
        raise ObservationError('scheduler_run_failed')
    # Result defaults to success before the first execution. Require a
    # completed process, then compare its identity across both observations.
    start = service['ExecMainStartTimestampMonotonic']
    end = service['ExecMainExitTimestampMonotonic']
    if not all(re.fullmatch(r'[1-9][0-9]{0,19}', value) for value in (start, end)):
        raise ObservationError('scheduler_run_unverified')
    began, finished = int(start), int(end)
    if finished < began or finished >= 2**64 - 1:
        raise ObservationError('scheduler_run_unverified')
    return began, finished


def scheduler_trigger(timer, began):
    """Return the current timer activation and latest trigger on the service's clock."""
    # systemctl show formats properties containing USec as human-readable
    # durations. Read the typed counter instead of parsing a rounded display.
    try:
        response = subprocess.run(
            ['/usr/bin/busctl', '--system', 'get-property', 'org.freedesktop.systemd1',
             '/org/freedesktop/systemd1/unit/unified_2dhosting_2dscheduler_2etimer',
             'org.freedesktop.systemd1.Timer', 'LastTriggerUSecMonotonic'],
            cwd='/', env={'PATH': '/usr/bin:/bin', 'LANG': 'C', 'LC_ALL': 'C'},
            capture_output=True, timeout=5, check=True,
        )
    except (OSError, subprocess.SubprocessError):
        raise ObservationError('scheduler_trigger_unverified') from None

    activated = timer['ActiveEnterTimestampMonotonic']
    trigger = re.fullmatch(rb't ([1-9][0-9]{0,19})\n?', response.stdout)
    if trigger is None or not re.fullmatch(r'[1-9][0-9]{0,19}', activated):
        raise ObservationError('scheduler_trigger_unverified')
    entered, fired = int(activated), int(trigger[1])
    # An old clean exit can survive a timer restart or a skipped invocation.
    # Chronology is necessary, but does not prove who started the process.
    if not entered <= fired <= began:
        raise ObservationError('scheduler_trigger_unverified')
    return entered, fired


def scheduler_snapshot():
    """Observe the loaded timer, effective release and last scheduler process."""
    common = {'Id', 'LoadState', 'NeedDaemonReload'}
    timer = unit_properties(SCHEDULER_TIMER, common | {
        'ActiveState', 'SubState', 'Unit', 'ActiveEnterTimestampMonotonic',
    })
    service = unit_properties(SCHEDULER_SERVICE, common | {
        'Type', 'WorkingDirectory', 'ExecStart', 'ActiveState', 'Result', 'ExecMainCode', 'ExecMainStatus',
        'ExecMainStartTimestampMonotonic', 'ExecMainExitTimestampMonotonic',
    })
    if (timer['Id'] != SCHEDULER_TIMER or service['Id'] != SCHEDULER_SERVICE or
            timer['LoadState'] != 'loaded' or service['LoadState'] != 'loaded' or
            timer['NeedDaemonReload'] != 'no' or service['NeedDaemonReload'] != 'no'):
        raise ObservationError('scheduler_unavailable')
    command = EXEC_START.fullmatch(service['ExecStart'])
    if command is None or service['Type'] != 'oneshot':
        raise ObservationError('scheduler_unavailable')
    execution = scheduler_execution(service)
    return {'active': timer['ActiveState'] == 'active' and timer['SubState'] in ('waiting', 'running'),
            'linked': timer['Unit'] == SCHEDULER_SERVICE,
            'cwd': service['WorkingDirectory'], 'script': command[2], 'execution': execution,
            'trigger': scheduler_trigger(timer, execution[0])}


class Audit:
    def __init__(self, root, commit, archive, digest, *, owner_uid=0, worker=worker_snapshot, scheduler=scheduler_snapshot):
        self.root, self.commit, self.archive, self.digest = Path(root), commit, archive, digest
        self.owner, self.worker, self.scheduler = owner_uid, worker, scheduler
        self.findings, self.counts = [], {'inconsistent': 0, 'unverified': 0}
        self.codes = {}
        self.expected = {}
        self.checks = dict.fromkeys(['archive', 'metadata', 'payload', 'shared_links', 'worker', 'scheduler', 'stable'], False)
        self.observations = {}
        self.started_at = None

    def issue(self, kind, code, path=None):
        self.counts[kind] += 1
        self.codes[code] = self.codes.get(code, 0) + 1
        if len(self.findings) < 100:
            value = {'kind': kind, 'code': code}
            # Unknown filesystem/metadata strings may contain customer data.
            if path in self.expected:
                value['path'] = path
            self.findings.append(value)

    def result(self):
        if not all(self.checks.values()) and not sum(self.counts.values()):
            self.issue('unverified', 'incomplete_observation')
        state = 'inconsistent' if self.counts['inconsistent'] else 'unverified' if self.counts['unverified'] else 'verified'
        return {'format': 1, 'status': state, 'observed_from': self.started_at,
                'observed_through': datetime.datetime.now(datetime.timezone.utc).isoformat(),
                'expected_commit': self.commit if isinstance(self.commit, str) and ARTIFACT.HEX40.fullmatch(self.commit) else None,
                'checks': self.checks, 'observations': self.observations,
                'finding_counts': self.counts, 'findings': self.findings,
                'scope': 'development release provenance only; no service, database, native-hosting or recovery acceptance'}

    def walk(self, snapshot, payload):
        found, links, entries = set(), set(), 0
        def visit(fd, prefix='', depth=0):
            nonlocal entries
            if depth > 32:
                raise ObservationError('inventory_limit')
            with os.scandir(fd) as names:
                for entry in names:
                    entries += 1
                    if entries > ARTIFACT.MAX_FILES:
                        raise ObservationError('inventory_limit')
                    name = prefix + entry.name
                    info = entry.stat(follow_symlinks=False)
                    if name in SHARED:
                        links.add(name)
                        target = self.root / SHARED[name]
                        if (not stat.S_ISLNK(info.st_mode) or
                                (snapshot.path / name).resolve(strict=True) != target or
                                target.resolve(strict=True) != target or
                                (not target.is_file() if name == '.env' else not target.is_dir())):
                            self.issue('inconsistent', 'shared_link_mismatch')
                        continue  # Never open or enumerate mutable/private content.
                    if name in PRIVATE_METADATA:
                        continue  # Independently bounded and read below.
                    if stat.S_ISDIR(info.st_mode):
                        if not protected(info, self.owner):
                            self.issue('inconsistent', 'unprotected_payload_directory')
                            continue
                        child = os.open(entry.name, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW, dir_fd=fd)
                        try:
                            if signature(info) != signature(os.fstat(child)):
                                raise ObservationError('observation_changed')
                            snapshot.seen[name] = signature(info)
                            visit(child, name + '/', depth + 1)
                        finally:
                            os.close(child)
                    elif name in payload and stat.S_ISREG(info.st_mode):
                        found.add(name)
                        try:
                            if snapshot.read(name, ARTIFACT.MAX_FILE) != payload[name]:
                                self.issue('inconsistent', 'payload_mismatch', name)
                        except ObservationError:
                            self.issue('inconsistent', 'payload_not_protected_or_stable', name)
                    else:
                        self.issue('inconsistent', 'unexpected_payload_entry')
        visit(snapshot.fd)
        for name in sorted(set(payload) - found):
            self.issue('inconsistent', 'payload_missing', name)
        for name in set(SHARED) - links:
            self.issue('inconsistent', 'shared_link_missing')
        return len(found)

    def run(self):
        self.started_at = datetime.datetime.now(datetime.timezone.utc).isoformat()
        snapshots = []
        try:
            if (not isinstance(self.commit, str) or not isinstance(self.digest, str) or
                    not ARTIFACT.HEX40.fullmatch(self.commit) or not ARTIFACT.HEX64.fullmatch(self.digest) or
                    not self.root.is_absolute() or self.root.resolve(strict=True) != self.root):
                raise ObservationError('invalid_arguments')
            host = Snapshot(self.root, self.owner)
            snapshots.append(host)
            record = json_object(host.read('deployment.json', MAX_METADATA))
            if not isinstance(record, dict) or record.get('environment') != 'development' or record.get('native_runtime_activated') is not False:
                raise ObservationError('unsupported_environment')
            link_info = signature((self.root / 'current').lstat())
            if not stat.S_ISLNK(link_info[2]):
                raise ObservationError('current_not_a_symlink')
            link = os.readlink(self.root / 'current')
            release = (self.root / 'current').resolve(strict=True)
            if release.parent != self.root / 'releases' or release.resolve(strict=True) != release:
                raise ObservationError('release_outside_managed_layout')
            # Verify the real parent/leaf without following an intervening link.
            fd = host.open('releases/' + release.name, directory=True)
            os.close(fd)
            current = Snapshot(release, self.owner)
            snapshots.append(current)
            self.observations['deployed_commit'] = record.get('commit') if isinstance(record.get('commit'), str) and ARTIFACT.HEX40.fullmatch(record['commit']) else None
            self.observations['release'] = str(release)
            metadata_before = sum(self.counts.values())
            if record.get('commit') != self.commit:
                self.issue('inconsistent', 'record_commit_mismatch')
            if record.get('deployment_path') != str(release):
                self.issue('inconsistent', 'record_path_mismatch')
            try:
                self.expected = ARTIFACT.verified_payload(self.archive, self.commit, self.digest)
                self.checks['archive'] = True
            except (OSError, ValueError, TypeError, KeyError, UnicodeError, EOFError, RuntimeError, ARTIFACT.zlib.error, ARTIFACT.tarfile.TarError):
                self.issue('inconsistent', 'artifact_rejected')
            artifact = record.get('release_artifact')
            if not isinstance(artifact, dict) or artifact.get('commit') != self.commit or artifact.get('sha256') != self.digest:
                self.issue('inconsistent', 'artifact_metadata_mismatch')
            if self.checks['archive']:
                hashes = {name: hashlib.sha256(data).hexdigest() for name, data in self.expected.items()}
                inventory_digest = hashlib.sha256(json.dumps(hashes, sort_keys=True, separators=(',', ':')).encode()).hexdigest()
                if not isinstance(artifact, dict) or type(artifact.get('files')) is not int or artifact['files'] != len(hashes):
                    self.issue('inconsistent', 'artifact_count_mismatch')
                if record.get('runtime_inventory') != hashes or record.get('runtime_inventory_sha256') != inventory_digest:
                    self.issue('inconsistent', 'record_inventory_mismatch')
            if current.read('.release-version', 128).strip() != self.commit.encode():
                self.issue('inconsistent', 'release_version_mismatch')
            try:
                provenance = json_object(current.read('.dev-source-provenance.json', MAX_METADATA))
            except FileNotFoundError:
                # An older release may lack this marker entirely. Keep the
                # result inconsistent, but inspect its payload and running
                # processes so the operator can see independent mismatches.
                self.issue('inconsistent', 'provenance_missing')
            else:
                keys = ('commit', 'deployment_path', 'environment', 'native_runtime_activated', 'release_artifact', 'runtime_inventory', 'runtime_inventory_sha256')
                if not isinstance(provenance, dict) or any(provenance.get(k) != record.get(k) for k in keys):
                    self.issue('inconsistent', 'provenance_binding_mismatch')
            self.checks['metadata'] = sum(self.counts.values()) == metadata_before
            before_scheduler = None
            try:
                before_scheduler = self.scheduler()
                allowed = (release, self.root / 'current')
                paired = any(before_scheduler['cwd'] == str(path) and
                             before_scheduler['script'] == str(path / 'bin/schedule.php') for path in allowed)
                if not before_scheduler['active'] or not before_scheduler['linked']:
                    self.issue('inconsistent', 'scheduler_timer_not_ready')
                if not paired:
                    self.issue('inconsistent', 'scheduler_release_mismatch')
                if self.checks['archive'] and 'bin/schedule.php' not in self.expected:
                    self.issue('inconsistent', 'scheduler_script_missing_from_archive')
                self.checks['scheduler'] = 'bin/schedule.php' in self.expected and paired and (
                    before_scheduler['active'] is True and before_scheduler['linked'] is True)
            except ObservationError as error:
                self.issue('inconsistent' if error.code == 'scheduler_run_failed' else 'unverified', error.code)
            except (OSError, ValueError, TypeError, KeyError, subprocess.SubprocessError):
                self.issue('unverified', 'scheduler_unavailable')
            before_worker = None
            try:
                before_worker = self.worker()
                if (not isinstance(before_worker, dict) or set(before_worker) != {'pid', 'started_ticks', 'cwd'} or
                        type(before_worker['pid']) is not int or before_worker['pid'] < 2 or
                        type(before_worker['started_ticks']) is not int or before_worker['started_ticks'] < 0 or
                        not isinstance(before_worker['cwd'], str) or not Path(before_worker['cwd']).is_absolute()):
                    raise ObservationError('worker_unavailable')
                cwd = Path(before_worker['cwd'])
                if cwd.parent != self.root / 'releases' or cwd.resolve(strict=True) != cwd:
                    raise ObservationError('worker_outside_managed_layout')
                if cwd != release:
                    self.issue('inconsistent', 'worker_release_mismatch')
                worker = Snapshot(cwd, self.owner)
                snapshots.append(worker)
                before_backend = sum(self.counts.values())
                checked = 0
                if self.checks['archive']:
                    for name, data in self.expected.items():
                        if name.split('/')[0] not in BACKEND:
                            continue
                        checked += 1
                        try:
                            if worker.read(name, ARTIFACT.MAX_FILE) != data:
                                self.issue('inconsistent', 'worker_backend_mismatch', name)
                        except (OSError, ObservationError):
                            self.issue('inconsistent', 'worker_backend_unavailable', name)
                self.observations.update(worker_pid=before_worker['pid'], worker_release=str(cwd), backend_files_checked=checked)
                self.checks['worker'] = self.checks['archive'] and cwd == release and sum(self.counts.values()) == before_backend
            except WorkerEntrypointError as error:
                self.issue('unverified', error.code)
            except (OSError, ValueError, TypeError, KeyError, RuntimeError, ObservationError, subprocess.SubprocessError):
                self.issue('unverified', 'worker_unavailable')
            if self.checks['archive']:
                before_payload = sum(self.counts.values())
                self.observations['payload_files_checked'] = self.walk(current, self.expected)
                self.checks['payload'] = sum(self.counts.values()) == before_payload
                self.checks['shared_links'] = not any(code.startswith('shared_link_') for code in self.codes)
            if before_worker is not None:
                try:
                    if self.worker() != before_worker:
                        raise ObservationError('worker_changed')
                except (OSError, ValueError, TypeError, KeyError, RuntimeError, ObservationError, subprocess.SubprocessError):
                    self.issue('unverified', 'worker_changed')
                    self.checks['worker'] = False
            if before_scheduler is not None:
                try:
                    if self.scheduler() != before_scheduler:
                        raise ObservationError('scheduler_unavailable')
                except (OSError, ValueError, TypeError, KeyError, ObservationError, subprocess.SubprocessError):
                    self.issue('unverified', 'scheduler_changed')
                    self.checks['scheduler'] = False
            if (signature((self.root / 'current').lstat()) != link_info or os.readlink(self.root / 'current') != link or
                    (self.root / 'current').resolve(strict=True) != release or not all(s.stable() for s in snapshots)):
                raise ObservationError('observation_changed')
            self.checks['stable'] = True
        except ObservationError as error:
            self.issue('unverified', error.code)
        except (OSError, ValueError, TypeError, KeyError, UnicodeError, RuntimeError):
            self.issue('unverified', 'observation_unavailable_or_changed')
        finally:
            for snapshot in reversed(snapshots):
                snapshot.close()
        return self.result()


class Parser(argparse.ArgumentParser):
    def error(self, message):
        print('{"status":"unverified","findings":[{"code":"invalid_arguments"}]}')
        self.exit(2)


def main():
    parser = Parser(description=__doc__)
    parser.add_argument('--root', default='/opt/unified-hosting-platform')
    parser.add_argument('--commit', required=True)
    parser.add_argument('--archive', required=True)
    parser.add_argument('--sha256', required=True)
    args = parser.parse_args()
    result = Audit(args.root, args.commit, args.archive, args.sha256).run()
    print(json.dumps(result, sort_keys=True))
    return {'verified': 0, 'inconsistent': 1, 'unverified': 2}[result['status']]


if __name__ == '__main__':
    sys.exit(main())
