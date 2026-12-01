"""Explicit kernel/probe seams; real reload/drain coverage is in the Apache suite."""
import contextlib
import copy
import dataclasses
from pathlib import Path
import subprocess
import sys
import types
import unittest
from unittest import mock

sys.dont_write_bytecode = True
sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'native'))
import frontend_cohort_observation as c

BOOT = '11111111-1111-4111-8111-111111111111'
H = 'a' * 64
PROCESS = c.listener.Process(7000, 100, 0, 42, H, H)
PARENT = {key: getattr(PROCESS, key) for key in ('pid', 'started_ticks', 'uid', 'executable_sha256', 'argv_sha256')}
PARENT['config_sha256'] = H
WORKER = c.apache.Worker(7001, 110, False, False)
PREVIOUS = dict(generation=0, mpm_generation=0, workers=[], renewal=False)


def report(generation=9, mpm=0, workers=(WORKER,)):
    return c.apache.Cohort((BOOT, PROCESS.pid, PROCESS.started_ticks),
                          c.apache.DeniedWorker(generation, H, workers[0].pid, workers[0].started), mpm, workers)


class Clock:
    def __init__(self, end=130, boot=BOOT):
        self.values = iter([(BOOT, 100), (boot, end)])
    def sample(self):
        return next(self.values)


class Entry:
    def __init__(self):
        self.values = [PROCESS] * 3
    def process(self):
        return self.values.pop(0)


class Proc:
    def __init__(self):
        self.entry = Entry()
        self.calls = []
    @contextlib.contextmanager
    def open(self, pid):
        self.calls.append(pid)
        yield self.entry


class Probe:
    def __init__(self, reports=None):
        self.reports = list(reports or [report(), report()])
        self.calls = []
    def observe(self, generation, manifest_sha256):
        self.calls.append((generation, manifest_sha256))
        return self.reports.pop(0)


class Tests(unittest.TestCase):
    def setUp(self):
        self.proc = Proc(); self.probe = Probe(); self.worker_reads = []
        def absent(pid):
            self.worker_reads.append(pid)
            raise FileNotFoundError
        self.status = types.SimpleNamespace(read=absent)
        self.observer = c.CohortObservation(self.probe, self.proc, self.status, Clock())

    def observe(self, process=None, previous=None, generation=9, manifest=H, bootstrap=0):
        return self.observer.observe(PARENT if process is None else process, generation, manifest,
                                     copy.deepcopy(PREVIOUS) if previous is None else previous, bootstrap)

    def prior(self, renewal=False, worker=None):
        return dict(generation=9 if renewal else 8, mpm_generation=0,
                    workers=[worker or dict(pid=6999, started_ticks=90)], renewal=renewal)

    def test_bootstrap_returns_both_complete_v2_scopes_after_two_private_probes(self):
        result = self.observe()
        self.assertEqual({'cohort', 'drain'}, set(result))
        self.assertEqual(dict(parent_pid=7000, parent_started_ticks=100, generation=9, manifest_sha256=H,
                              mpm_generation=0, workers=[dict(pid=7001, started_ticks=110)]), result['cohort']['facts'])
        self.assertEqual(dict(parent_generation=0, previous_workers=[], remaining_workers=[]), result['drain']['facts'])
        self.assertTrue(all(row['started_ns'] == 100 and row['completed_ns'] == 130 for row in result.values()))
        self.assertEqual([(9, H), (9, H)], self.probe.calls)

    def test_reload_checks_old_worker_absence_twice(self):
        self.probe.reports = [report(mpm=1)] * 2
        result = self.observe(previous=self.prior())
        self.assertEqual([6999, 6999], self.worker_reads)
        self.assertEqual(self.prior()['workers'], result['drain']['facts']['previous_workers'])
        self.assertEqual(1, result['cohort']['facts']['mpm_generation'])

    def test_unreported_old_worker_still_alive_prevents_drain_success(self):
        self.probe.reports = [report(mpm=1)] * 2
        self.status.read = lambda pid: ('S', 7000, 90)
        with self.assertRaisesRegex(c.admission.Denied, 'worker_still_present'):
            self.observe(previous=self.prior())
        self.assertEqual(1, len(self.probe.calls))

    def test_pid_reuse_and_terminal_old_identity_are_not_claimed_alive(self):
        for status in [('S', 7000, 91), ('Z', 7000, 90), ('X', 7000, 90), ('x', 7000, 90)]:
            self.setUp(); self.probe.reports = [report(mpm=1)] * 2
            self.status.read = lambda pid: status
            self.assertEqual([], self.observe(previous=self.prior())['drain']['facts']['remaining_workers'])

    def test_renewal_can_keep_same_generation_workers_without_claiming_they_exited(self):
        prior = self.prior(True, dict(pid=7001, started_ticks=110))
        result = self.observe(previous=prior)
        self.assertEqual([], self.worker_reads)
        self.assertEqual(9, result['drain']['facts']['parent_generation'])
        self.assertEqual(0, result['cohort']['facts']['mpm_generation'])

    def test_renewal_also_checks_previously_known_but_now_unreported_workers(self):
        self.status.read = lambda pid: ('T', 7000, 90)
        with self.assertRaisesRegex(c.admission.Denied, 'worker_still_present'):
            self.observe(previous=self.prior(True))

    def test_old_stopping_or_reclassified_prior_workers_refuse(self):
        for worker in (dataclasses.replace(WORKER, old=True), dataclasses.replace(WORKER, stopping=True),
                       dataclasses.replace(WORKER, old=1)):
            self.setUp(); self.probe.reports[0] = report(workers=(worker,))
            with self.assertRaises(c.admission.Denied): self.observe()
        self.setUp(); self.probe.reports = [report(mpm=1)] * 2
        with self.assertRaisesRegex(c.admission.Denied, 'reused_worker'):
            self.observe(previous=self.prior(worker=dict(pid=7001, started_ticks=110)))

    def test_wrong_boot_parent_generation_manifest_or_mpm_refuse(self):
        original = report()
        changes = [dict(parent=('reboot', 7000, 100)), dict(parent=(BOOT, 7000, 101)),
                   dict(parent=(BOOT, True, 100)), dict(mpm_generation=1), dict(mpm_generation=False),
                   dict(observed_by=dataclasses.replace(original.observed_by, generation=8)),
                   dict(observed_by=dataclasses.replace(original.observed_by, manifest_sha256='b' * 64))]
        for change in changes:
            self.setUp(); self.probe.reports[0] = dataclasses.replace(original, **change)
            with self.subTest(change=change), self.assertRaises(c.admission.Denied): self.observe()

    def test_missing_duplicate_unsorted_parent_and_fabricated_serving_workers_refuse(self):
        for workers in ((), (WORKER, WORKER), (dataclasses.replace(WORKER, pid=7002), WORKER),
                        (dataclasses.replace(WORKER, pid=7000),), (dataclasses.replace(WORKER, started=True),)):
            self.setUp(); self.probe.reports[0] = dataclasses.replace(report(), workers=workers)
            with self.subTest(workers=workers), self.assertRaises(c.admission.Denied): self.observe()
        self.setUp(); original = report()
        self.probe.reports[0] = dataclasses.replace(original, observed_by=dataclasses.replace(original.observed_by, pid=7999))
        with self.assertRaisesRegex(c.admission.Denied, 'serving_worker'): self.observe()

    def test_different_serving_worker_is_allowed_when_complete_cohort_is_unchanged(self):
        workers = (WORKER, dataclasses.replace(WORKER, pid=7002, started=120))
        first = report(workers=workers)
        second = dataclasses.replace(first, observed_by=dataclasses.replace(first.observed_by, pid=7002, started=120))
        self.probe.reports = [first, second]
        self.assertEqual(2, len(self.observe()['cohort']['facts']['workers']))

    def test_worker_or_parent_drift_cannot_produce_partial_scopes(self):
        self.probe.reports[1] = report(workers=(dataclasses.replace(WORKER, pid=7002),))
        with self.assertRaisesRegex(c.admission.Denied, 'workers_changed'): self.observe()
        for index in (0, 1, 2):
            for change in (dict(started_ticks=101), dict(uid=1), dict(namespace_inode=43), dict(executable_sha256='b' * 64)):
                self.setUp(); self.proc.entry.values[index] = dataclasses.replace(PROCESS, **change)
                if index == 0 and 'namespace_inode' in change: continue
                with self.subTest(index=index, change=change), self.assertRaises(c.admission.Denied): self.observe()

    def test_worker_disappearance_checks_fail_on_bad_or_unreadable_proc_data(self):
        for status in [('?', 7000, 90), ('S', True, 90), ('S', 7000, True), ('S', 7000, -1)]:
            self.setUp(); self.probe.reports = [report(mpm=1)] * 2; self.status.read = lambda pid: status
            with self.assertRaises(c.admission.Denied): self.observe(previous=self.prior())
        self.setUp(); self.probe.reports = [report(mpm=1)] * 2
        self.status.read = mock.Mock(side_effect=PermissionError)
        with self.assertRaises(c.admission.Denied): self.observe(previous=self.prior())

    def test_final_pass_rechecks_old_worker_absence(self):
        self.probe.reports = [report(mpm=1)] * 2
        self.status.read = mock.Mock(side_effect=[FileNotFoundError, ('S', 7000, 90)])
        with self.assertRaisesRegex(c.admission.Denied, 'worker_still_present'): self.observe(previous=self.prior())
        self.assertEqual(2, self.status.read.call_count)

    def test_expiry_and_boot_change_refuse(self):
        for clock in (Clock(end=100 + c.admission.LEASE_NS), Clock(end=99), Clock(boot='reboot')):
            self.setUp(); self.observer.clock = clock
            with self.assertRaises(c.admission.Denied): self.observe()

    def test_missing_default_probe_refuses_before_clock_proc_or_worker_access(self):
        clock, proc, workers = mock.Mock(), mock.Mock(), mock.Mock()
        with self.assertRaisesRegex(c.admission.Denied, 'probe_unavailable'):
            c.CohortObservation(proc=proc, workers=workers, clock=clock).observe(PARENT, 9, H, PREVIOUS, 0)
        clock.sample.assert_not_called(); proc.open.assert_not_called(); workers.read.assert_not_called()

    def test_malformed_inputs_refuse_before_any_observation(self):
        invalid = [dict(process={}), dict(process={**PARENT, 'uid': True}), dict(generation=True), dict(manifest='x'),
                   dict(previous={}), dict(previous={**PREVIOUS, 'generation': True}),
                   dict(previous={**PREVIOUS, 'renewal': True}), dict(previous={**PREVIOUS, 'workers': [dict(pid=2, started_ticks=3)]}),
                   dict(previous={**PREVIOUS, 'mpm_generation': 1}), dict(bootstrap=True),
                   dict(previous=self.prior(worker=dict(pid=7000, started_ticks=100)))]
        for arguments in invalid:
            self.setUp()
            with self.subTest(arguments=arguments), self.assertRaises(c.admission.Denied): self.observe(**arguments)
            self.assertEqual([], self.proc.calls); self.assertEqual([], self.probe.calls)

    def test_inputs_are_snapshots_and_mpm_overflow_refuses(self):
        process, prior = PARENT.copy(), self.prior()
        observe = self.probe.observe
        self.probe.reports = [report(mpm=1)] * 2
        def changed(*args):
            process.clear(); prior.clear()
            return observe(*args)
        self.probe.observe = changed
        self.assertEqual(8, self.observe(process=process, previous=prior)['drain']['facts']['parent_generation'])
        self.setUp()
        with self.assertRaisesRegex(c.admission.Denied, 'mpm'):
            self.observe(previous={**self.prior(), 'mpm_generation': c.admission.MAX_ID})

    def test_keyed_private_probe_never_discovers_observer_or_retries_refusal(self):
        observer = mock.Mock()
        observer.observe_cohort.return_value = report()
        self.assertEqual(report(), c.ApacheCohortProbe(observer, 'f' * 64).observe(9, H))
        observer.observe_cohort.assert_called_once_with(9, H, 'f' * 64)
        observer.reset_mock(); observer.observe_cohort.side_effect = c.apache.ObservationRefused('fixture refused')
        with self.assertRaises(c.admission.Denied): c.ApacheCohortProbe(observer, 'f' * 64).observe(9, H)
        self.assertEqual(1, observer.observe_cohort.call_count)
        observer.reset_mock()
        with self.assertRaises(c.admission.Denied): c.ApacheCohortProbe(observer).observe(9, H)
        observer.observe_cohort.assert_not_called()

    def test_direct_cli_refuses_before_observation(self):
        result = subprocess.run([sys.executable, c.__file__], capture_output=True, timeout=5)
        self.assertEqual((78, b'', b''), (result.returncode, result.stdout, result.stderr))


if __name__ == '__main__':
    unittest.main()
