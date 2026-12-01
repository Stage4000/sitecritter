"""Read-only v2 worker/cohort measurements through an approved private probe.

No configuration approval, service control, default probe or complete observer.
Constructor capabilities are trusted composition, never request parameters.
"""
if __name__ == '__main__':
    raise SystemExit(78)

import apache_denied_observation as apache
import frontend_listener_observation as listener
import request_admission as admission


def refuse(code):
    raise admission.Denied('frontend_cohort_' + code)


def identities(rows):
    if type(rows) is not list or len(rows) > apache.MAX_WORKERS:
        refuse('workers')
    result = []
    for row in rows:
        if (type(row) is not dict or set(row) != {'pid', 'started_ticks'}
                or not listener.positive(row['pid']) or not listener.positive(row['started_ticks'])):
            refuse('workers')
        result.append((row['pid'], row['started_ticks']))
    if result != sorted(set(result)) or len({pid for pid, _ in result}) != len(result):
        refuse('workers')
    return tuple(result)


class ApacheCohortProbe:
    """An already approved Observer and its private key; no discovery or key I/O."""
    def __init__(self, observer=None, key=None):
        self.observer, self.key = observer, key

    def observe(self, generation, manifest_sha256):
        if self.observer is None or self.key is None:
            refuse('probe_unavailable')
        try:
            return self.observer.observe_cohort(generation, manifest_sha256, self.key)
        except apache.ObservationRefused as error:
            raise admission.Denied('frontend_cohort_probe_refused') from error


class WorkerStatus:
    def read(self, pid):
        return apache.process_stat(pid)


class CohortObservation:
    """Measure current workers twice and corroborate old identities are gone.

    The protected caller supplies the accepted parent, current manifest and prior
    publication floor. A nonce-correlated private status probe binds the workers
    to the actual served generation, not merely to files present on disk.
    """
    def __init__(self, probe=None, proc=None, workers=None, clock=None):
        self.probe = probe
        self.proc = proc if proc is not None else listener.LinuxProc()
        self.workers = workers if workers is not None else WorkerStatus()
        self.clock = clock if clock is not None else admission.BootClock()

    def report(self, report, process, boot, generation, manifest_sha256, mpm):
        if (type(report) is not apache.Cohort or type(report.parent) is not tuple or len(report.parent) != 3
                or report.parent[0] != boot or not all(listener.positive(n) for n in report.parent[1:])
                or report.parent[1:] != (process['pid'], process['started_ticks'])
                or type(report.observed_by) is not apache.DeniedWorker
                or type(report.observed_by.generation) is not int or report.observed_by.generation != generation
                or report.observed_by.manifest_sha256 != manifest_sha256
                or type(report.mpm_generation) is not int or report.mpm_generation != mpm
                or type(report.workers) is not tuple or not 1 <= len(report.workers) <= apache.MAX_WORKERS):
            refuse('report')
        rows = []
        for worker in report.workers:
            if (type(worker) is not apache.Worker or type(worker.old) is not bool or type(worker.stopping) is not bool
                    or worker.old or worker.stopping or worker.pid == process['pid']):
                refuse('undrained')
            rows.append(dict(pid=worker.pid, started_ticks=worker.started))
        members = identities(rows)
        if ((report.observed_by.pid, report.observed_by.started) not in members
                or not listener.positive(report.observed_by.pid) or not listener.positive(report.observed_by.started)):
            refuse('serving_worker')
        return rows

    def absent(self, previous, current, renewal):
        if not renewal and set(previous) & set(current):
            refuse('reused_worker')
        for pid, started in sorted(set(previous) - set(current)):
            try:
                state, parent, found = self.workers.read(pid)
            except FileNotFoundError:
                continue
            if (type(state) is not str or state not in ('R', 'S', 'D', 'Z', 'T', 't', 'X', 'x', 'K', 'W', 'P', 'I')
                    or type(parent) is not int or not 0 <= parent <= admission.MAX_ID or not listener.positive(found)):
                refuse('worker_stat')
            if found == started and state not in ('Z', 'X', 'x'):
                refuse('worker_still_present')

    def observe(self, process, generation, manifest_sha256, previous, bootstrap_mpm_generation):
        if self.probe is None:
            refuse('probe_unavailable')
        required = {'pid', 'started_ticks', 'uid', 'executable_sha256', 'argv_sha256', 'config_sha256'}
        if (type(process) is not dict or set(process) != required or not listener.positive(process['pid'])
                or not listener.positive(process['started_ticks']) or type(process['uid']) is not int
                or not 0 <= process['uid'] <= admission.MAX_ID
                or any(not listener.sha(process[k]) for k in ('executable_sha256', 'argv_sha256', 'config_sha256'))
                or not listener.positive(generation) or not listener.sha(manifest_sha256)
                or type(bootstrap_mpm_generation) is not int or not 0 <= bootstrap_mpm_generation <= admission.MAX_ID
                or type(previous) is not dict or set(previous) != {'generation', 'mpm_generation', 'workers', 'renewal'}
                or type(previous['generation']) is not int or not 0 <= previous['generation'] <= generation
                or type(previous['mpm_generation']) is not int or not 0 <= previous['mpm_generation'] <= admission.MAX_ID
                or type(previous['renewal']) is not bool
                or previous['renewal'] != (previous['generation'] == generation)):
            refuse('input')
        process = process.copy()
        parent_generation, previous_mpm, renewal = previous['generation'], previous['mpm_generation'], previous['renewal']
        prior = identities(previous['workers'])
        if (bool(prior) != bool(parent_generation) or any(pid == process['pid'] for pid, _ in prior)
                or not parent_generation and previous_mpm != 0):
            refuse('previous')
        mpm = bootstrap_mpm_generation if not parent_generation else previous_mpm + int(not renewal)
        if not 0 <= mpm <= admission.MAX_ID:
            refuse('mpm')
        boot, start = self.clock.sample()
        if type(start) is not int or not 0 < start <= admission.MAX_ID:
            refuse('clock')
        try:
            with self.proc.open(process['pid']) as entry:
                initial = entry.process()
                if any(getattr(initial, key) != process[key] for key in required - {'config_sha256'}):
                    refuse('parent')
                first = self.report(self.probe.observe(generation, manifest_sha256), process, boot, generation, manifest_sha256, mpm)
                self.absent(prior, identities(first), renewal)
                if entry.process() != initial:
                    refuse('parent_changed')
                second = self.report(self.probe.observe(generation, manifest_sha256), process, boot, generation, manifest_sha256, mpm)
                if first != second:
                    refuse('workers_changed')
                self.absent(prior, identities(second), renewal)
                if entry.process() != initial:
                    refuse('parent_changed')
                end_boot, end = self.clock.sample()
                if (end_boot != boot or type(end) is not int or not start <= end < start + admission.LEASE_NS):
                    refuse('expired')
                cohort = dict(parent_pid=initial.pid, parent_started_ticks=initial.started_ticks,
                              generation=generation, manifest_sha256=manifest_sha256, mpm_generation=mpm, workers=second)
                drain = dict(parent_generation=parent_generation,
                             previous_workers=[dict(pid=pid, started_ticks=started) for pid, started in prior], remaining_workers=[])
                return {scope: dict(started_ns=start, completed_ns=end, facts=facts)
                        for scope, facts in (('cohort', cohort), ('drain', drain))}
        except (OSError, ValueError, UnicodeError, IndexError, apache.ObservationRefused) as error:
            raise admission.Denied('frontend_cohort_unavailable') from error
