#!/usr/bin/env python3
"""Exercise the capacity check on disposable directories, never on a live spool."""
from contextlib import nullcontext
import importlib.util
import io
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest
from types import SimpleNamespace
from unittest.mock import patch

SCRIPT = Path(__file__).resolve().parents[2] / 'bin/dev-storage-headroom.py'
SPEC = importlib.util.spec_from_file_location('headroom', SCRIPT)
CHECK = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(CHECK)


class DevelopmentStorage(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory(prefix='private-storage-')
        self.addCleanup(temp.cleanup)
        self.base = Path(temp.name).resolve()
        self.loads = {}
        for role, size, files in (
                ('logs_per_hour', 30, 2), ('mail_per_hour', 40, 3),
                ('backup', 500, 4), ('rollback', 200, 8), ('archive', 10, 1),
                ('verification', 400, 2), ('extraction', 300, 68), ('audit', 100, 2)):
            path = self.base / role
            path.mkdir()
            self.loads[role] = {'directory': str(path), 'bytes': size, 'inodes': files}
        self.volume = {'device': self.base.stat().st_dev,
                       'margin': {'bytes': 100, 'inodes': 7},
                       'warning': {'bytes': 50, 'inodes': 8},
                       'loads': self.loads}
        self.policy = {'outage_hours': 3, 'filesystems': [self.volume]}

    def cli(self, code, raw=None, args=()):
        result = subprocess.run([sys.executable, '-I', '-S', '-B', str(SCRIPT), *args],
                                input=raw if raw is not None else json.dumps(self.policy).encode(),
                                capture_output=True, timeout=5)
        self.assertEqual(result.stderr, b'')
        self.assertEqual(result.returncode, code, result.stdout)
        self.assertNotIn(str(self.base).encode(), result.stdout)
        report = json.loads(result.stdout)
        self.assertEqual(report['status'], ('ok', 'warning', 'critical', 'unknown')[code])
        if code == 3:
            self.assertEqual(report, {'status': 'unknown'})
        return report

    def assess(self, space, files):
        return CHECK.assess(self.volume, 3, {'bytes': space, 'inodes': files})

    def test_peak_per_resource_and_response_thresholds(self):
        # 100 + 3 * (30 + 40) + 710 + max(400, 300 + 100)
        #   7 + 3 * ( 2 +  3) +  13 + max(  2,  68 + 2)
        expected = self.assess(1470, 113)
        self.assertEqual(expected['bytes'], {'available': 1470, 'reserve': 1420,
                                             'warn_below': 1470, 'remaining': 50})
        self.assertEqual(expected['inodes'], {'available': 113, 'reserve': 105,
                                              'warn_below': 113, 'remaining': 8})
        self.assertEqual(expected['status'], 'ok')
        for free in ((1469, 113), (1470, 112), (1420, 105)):
            self.assertEqual(self.assess(*free)['status'], 'warning')
        for free in ((1419, 9000), (9000, 104), (0, 0)):
            self.assertEqual(self.assess(*free)['status'], 'critical')
        self.assertEqual(self.assess(1400, 98)['bytes']['remaining'], -20)
        self.assertEqual(self.assess(1400, 98)['inodes']['remaining'], -7)

    def test_review_after_extraction_needs_both_the_release_and_the_private_archive_pair(self):
        # Recorded fixture allocation on 4 KiB blocks. The incoming archive
        # was on another mount. Compare just the release and review costs.
        self.loads.pop('archive')
        self.loads['verification']['bytes'] = 86835200
        self.loads['audit']['bytes'] = 86835200
        self.loads['extraction']['bytes'] = 54218752
        other = 100 + 3 * (30 + 40) + 500 + 200
        report = self.assess(other + 86835200, 900)
        self.assertEqual(report['bytes']['reserve'], other + 141053952)
        self.assertEqual(report['bytes']['remaining'], -54218752)
        self.assertEqual(report['status'], 'critical')
        self.loads['verification']['bytes'] = 150000000
        self.assertEqual(self.assess(0, 0)['bytes']['reserve'], other + 150000000)

    def test_two_filesystems_have_independent_peaks_and_worst_status_wins(self):
        other = {**self.volume, 'device': self.volume['device'] + 1,
                 'loads': {'verification': self.loads.pop('verification')}}
        self.policy['filesystems'].append(other)
        with patch.object(CHECK, 'available', side_effect=[
                nullcontext({'bytes': 2000, 'inodes': 500}), nullcontext({'bytes': 499, 'inodes': 7})]):
            result = CHECK.check(json.dumps(self.policy).encode())
        first, second = result['filesystems']
        self.assertEqual(first['bytes']['reserve'], 1420)
        self.assertEqual(second['bytes']['reserve'], 500)
        self.assertEqual(second['inodes']['reserve'], 9)
        self.assertEqual((first['status'], second['status'], result['status']),
                         ('ok', 'critical', 'critical'))

    def test_shared_mount_uses_unprivileged_low_water_marks_once(self):
        def reading(blocks, files):
            return SimpleNamespace(f_flag=0, f_frsize=4096, f_blocks=4000, f_files=500,
                                   f_bavail=blocks, f_favail=files)
        with patch.object(os, 'fstatvfs', side_effect=[reading(100, 170), reading(300, 20)]
                          + [reading(150, 80)] * 6):
            with CHECK.available(self.volume) as observed:
                self.assertEqual(observed, {'bytes': 409600, 'inodes': 20})
        for key, bad in (('f_flag', os.ST_RDONLY), ('f_frsize', 0), ('f_files', 0),
                         ('f_bavail', -1), ('f_favail', 501)):
            info = reading(150, 80)
            setattr(info, key, bad)
            with patch.object(os, 'fstatvfs', return_value=info), self.assertRaises(ValueError):
                CHECK.check(json.dumps(self.policy).encode())

    def test_documented_example_uses_the_same_costs_as_the_command(self):
        doc = (SCRIPT.parents[1] / 'docs/development-storage-headroom.md').read_text()
        policy = json.loads(doc.split('```json')[1].split('```')[0])
        CHECK.validate(policy)
        volume = policy['filesystems'][0]
        for role, load in volume['loads'].items():
            load['directory'] = self.loads[role]['directory']
        volume['device'] = self.volume['device']
        result = self.cli(0, json.dumps(policy).encode())['filesystems'][0]
        self.assertEqual(result['bytes']['reserve'], 331776)
        self.assertEqual(result['inodes']['reserve'], 50)

    def test_pressure_then_recovery_without_filling_the_disk(self):
        self.cli(0)
        self.volume['warning']['inodes'] = 2**60
        self.cli(1)
        self.loads['mail_per_hour']['bytes'] = 2**60
        self.cli(2)
        self.loads['mail_per_hour']['bytes'] = 40
        self.volume['warning']['inodes'] = 8
        self.cli(0)
        self.assertTrue(all(not list(path.iterdir()) for path in self.base.iterdir()))

    def test_missing_repeated_unknown_or_wrongly_typed_values_are_unknown(self):
        original = json.dumps(self.policy)
        for invalid in ('false', 'true', 'null', '-1', '0', '1.1', '"1"', 'NaN', str(2**63)):
            self.cli(3, original.replace('"outage_hours": 3', '"outage_hours": ' + invalid).encode())
        for raw in (b'', b'\xff', b'[[]]', b'[' * 4096, b'{"outage_hours":1,' + original.encode()[1:],
                    original.encode() + b' ' * 32768, original.replace('backup', 'extra').encode()):
            self.cli(3, raw)
        self.cli(3, args=('unexpected',))
        self.policy['filesystems'].append(self.volume)
        self.cli(3)
        self.policy['filesystems'].pop()
        self.loads['verification']['inodes'] = 1
        self.cli(3)
        self.loads['verification']['inodes'] = 2
        self.loads.pop('rollback')
        self.cli(3)

    def test_changed_device_missing_directory_and_symlinks_do_not_produce_clearance(self):
        self.volume['device'] += 1
        self.cli(3)
        self.volume['device'] -= 1
        alias = self.base / 'alias'
        alias.symlink_to(self.base, target_is_directory=True)
        for path in [alias, alias / 'backup', self.base / 'missing', 'relative',
                     str(self.base) + '/../backup', str(self.base) + '//backup']:
            self.loads['backup']['directory'] = str(path)
            self.cli(3)

    def test_same_mount_directory_swap_while_reading_invalidates_result(self):
        probe = os.fstatvfs
        path = self.base / 'logs_per_hour'

        def replace_once(fd):
            if not (self.base / 'old').exists():
                path.rename(self.base / 'old')
                path.mkdir()
            return probe(fd)

        with patch.object(os, 'fstatvfs', side_effect=replace_once), self.assertRaises(ValueError):
            CHECK.check(json.dumps(self.policy).encode())

    def test_hold_earlier_directories_until_the_last_volume_has_been_measured(self):
        other = {**self.volume, 'device': self.volume['device'] + 1,
                 'loads': {'audit': self.loads.pop('audit')}}
        self.policy['filesystems'].append(other)
        sample = CHECK.available
        spool = self.base / 'mail_per_hour'

        def switch_spool(volume):
            if volume['device'] == other['device']:
                spool.rename(self.base / 'prior')
                spool.mkdir()
                return nullcontext({'bytes': 5000, 'inodes': 100})
            return sample(volume)

        with patch.object(CHECK, 'available', side_effect=switch_spool), self.assertRaises(ValueError):
            CHECK.check(json.dumps(self.policy).encode())
        self.assertTrue((self.base / 'prior').is_dir())

    def monitor(self, status, *args):
        result = subprocess.run([sys.executable, '-ISB', str(SCRIPT), '--monitor', *args],
                                input=json.dumps(self.policy), capture_output=True, text=True, timeout=5)
        self.assertEqual((result.returncode, result.stderr), (status, ''))
        line = result.stdout
        self.assertEqual(len(line.splitlines()), 1)
        self.assertTrue(line.startswith('SiteCritter storage ' + CHECK.STATES[status].upper() + ' - '))
        self.assertNotIn(str(self.base), line)
        self.assertNotIn('device', line.lower())
        return line

    def test_monitor_reports_pressure_and_recovery_without_echoing_private_input(self):
        self.monitor(0, '3')
        self.volume['warning']['inodes'] = 2**60
        line = self.monitor(1, '3')
        self.assertIn('inodes above reserve', line)
        self.assertNotIn('bytes', line)
        self.loads['mail_per_hour']['bytes'] = 2**60
        line = self.monitor(2, '3')
        self.assertIn('mail_per_hour', line)
        self.assertRegex(line, r'short by [1-9][0-9]* bytes')
        self.assertIn('inodes above reserve', line)
        self.loads['mail_per_hour']['bytes'] = 40
        self.volume['warning']['inodes'] = 8
        self.monitor(0, '3')
        self.loads['backup']['directory'] = str(self.base / 'missing-private-storage')
        self.assertNotIn('missing-private-storage', self.monitor(3, '3'))

    def test_monitor_rejects_missing_or_invalid_deadlines(self):
        for args in [(), ('',), ('0',), ('-1',), ('1.2',), ('1', '2'), (str(2**31),)]:
            with self.subTest(args=args):
                self.monitor(3, *args)

    def test_monitor_times_out_even_while_waiting_for_the_end_of_input(self):
        with subprocess.Popen([sys.executable, '-ISB', str(SCRIPT), '--monitor', '1'],
                              stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.PIPE) as process:
            try:
                process.stdin.write(json.dumps(self.policy).encode())
                process.stdin.flush()
                self.assertEqual(process.wait(timeout=5), 3)
                self.assertIn(b'SiteCritter storage UNKNOWN', process.stdout.read())
                self.assertEqual(process.stderr.read(), b'')
            finally:
                if process.poll() is None:
                    process.kill()

    def test_monitor_discards_a_reading_that_expired_during_suspend(self):
        fake_input = io.TextIOWrapper(io.BytesIO(json.dumps(self.policy).encode()))
        with fake_input, patch.object(sys, 'stdin', fake_input), patch.object(CHECK.signal, 'signal'), \
                patch.object(CHECK.signal, 'alarm'), patch.object(CHECK.time, 'clock_gettime_ns',
                                                                  side_effect=[12, 10**9 + 12]):
            with self.assertRaises(ValueError):
                CHECK.monitored('1')


if __name__ == '__main__':
    unittest.main()
