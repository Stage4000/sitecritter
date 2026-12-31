"""Native tenant MariaDB capture negative and bounded client tests."""
import os
from pathlib import Path
import sys
import time
import unittest
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'native'))
from fpm_lifecycle import DatabaseProfile, Target
import raw_site_recovery_database as subject


class DatabaseCaptureTest(unittest.TestCase):
    def setUp(self):
        digest='a'*64
        self.target=Target(997, 72, 21001, 21001, 33, 33, digest,
                           DatabaseProfile(digest,digest,digest,digest), 'ubuntu-26.04-php8.5')
        self.inventory=b'scsite_997@localhost\tscdb997\nalpha\tBASE TABLE\tInnoDB\nzeta\tBASE TABLE\tInnoDB\n'

        self.admin = (b'root@localhost\tscdb997\t0\t0\t0\n'
                      b'616C706861\tBASE TABLE\tInnoDB\n7A657461\tBASE TABLE\tInnoDB\n')

    def test_exact_scope_and_dropped_account_in_both_commands(self):
        tables=subject._read_inventory(self.inventory,self.target)
        self.assertEqual(tables,(b'alpha',b'zeta'))
        for args in (subject._inventory(self.target),subject._dump_args(self.target,tables)):
            self.assertEqual(args[:8], ['/usr/bin/setpriv','--reuid=21001','--regid=21001',
                '--clear-groups','--no-new-privs','--',args[6],'--no-defaults'])
            self.assertIn('--user=scsite_997',args)
            self.assertIn('--protocol=socket',args)
            self.assertIn('--socket=/var/lib/sitecritter/tenants/service-997/run/sitecritter-sql/mariadb.sock',args)
            self.assertFalse(any(x.startswith('--password') for x in args))
        self.assertIn('--connect-timeout=2',subject._inventory(self.target))
        cmd=subject._dump_args(self.target,tables)
        self.assertNotIn('--connect-timeout=2',cmd)
        self.assertEqual(cmd[-3:],['scdb997','alpha','zeta'])
        for option in ('--single-transaction','--skip-triggers','--skip-lock-tables'):
            self.assertIn(option,cmd)

    def test_foreign_identity_views_nontransactional_and_ambiguous_tables_refuse(self):
        for candidate in (
            self.inventory.replace(b'scsite_997@',b'root@'),
            self.inventory.replace(b'scdb997',b'scdb998'),
            self.inventory.replace(b'BASE TABLE',b'VIEW'),
            self.inventory.replace(b'InnoDB',b'MyISAM'),
            self.inventory.replace(b'zeta',b'ALPHA'),
            self.inventory.replace(b'alpha',b'tbl; DROP'),
            self.inventory.splitlines()[0]+b'\n',
            self.inventory[:-1]):
            with self.subTest(candidate=candidate), self.assertRaises(subject.DatabaseCaptureRefused):
                subject._read_inventory(candidate,self.target)

    def test_bounded_process_diagnostics_output_timeout_and_exit(self):
        for code, cap, reason in (('print("abcdefgh")', 3, 'capture_bound'),
                                  ('import sys; print("diagnostic",file=sys.stderr)',100,'capture_client_diagnostic'),
                                  ('raise SystemExit(7)',100,'capture_command_unconfirmed')):
            with self.subTest(reason=reason), self.assertRaisesRegex(subject.DatabaseCaptureRefused, reason):
                subject._run([sys.executable,'-I','-S','-c',code],cap,time.monotonic()+4)
        with self.assertRaisesRegex(subject.DatabaseCaptureRefused,'capture_timeout'):
            subject._run([sys.executable,'-I','-S','-c','import time; time.sleep(4)'],100,time.monotonic()+0.03)

    def test_no_accepted_result_on_listener_or_inventory_drift(self):
        first=b'CREATE TABLE alpha (...);\n'
        cases=[
            ([self.inventory,first,self.inventory.replace(b'zeta',b'zzzz')],[(1,2),(1,2)]),
            ([self.inventory,first,self.inventory],[(1,2),(1,3)]),
            ([self.inventory,b'',self.inventory],[(1,2),(1,2)]),
        ]
        for outputs, inodes in cases:
            with (self.subTest(outputs=outputs), patch.object(subject.os,'geteuid',return_value=0),
                  patch.object(subject,'_anchor'), patch.object(subject,'_run',side_effect=outputs),
                  patch.object(subject.relay,'verify_prepared_transport'),
                  patch.object(subject.relay,'listener_identity',side_effect=inodes),
                  self.assertRaisesRegex(subject.DatabaseCaptureRefused,'source_changed_or_unconfirmed')):
                subject.capture_database(self.target,{},read_admin=lambda *_, **__: self.admin)

    def test_private_inventory_binds_all_objects_before_and_after_dump(self):
        payload = b'CREATE TABLE alpha (id int);\n'
        def exercise(reader):
            with (patch.object(subject.os, 'geteuid', return_value=0), patch.object(subject, '_anchor'),
                  patch.object(subject, '_run', side_effect=[self.inventory, payload, self.inventory]),
                  patch.object(subject.relay, 'verify_prepared_transport'),
                  patch.object(subject.relay, 'listener_identity', return_value=(1,2))):
                return subject.capture_database(self.target, {}, read_admin=reader)

        calls = []
        def read(name, statement, *, max_bytes, deadline):
            self.assertEqual(subject.MAX_ADMIN_INVENTORY, max_bytes)
            self.assertGreater(deadline, time.monotonic())
            calls.append((name, deadline))
            for view in ('TRIGGERS', 'ROUTINES', 'EVENTS', 'TABLES'):
                self.assertIn('information_schema.' + view, statement)
            return self.admin
        body, receipt = exercise(read)
        self.assertEqual(['scdb997', 'scdb997'], [name for name, _ in calls])
        self.assertEqual(calls[0][1], calls[1][1], 'Both reads share the original capture deadline')
        self.assertEqual(payload, body)
        self.assertEqual(2, receipt['tables'])
        self.assertNotIn('alpha', str(receipt))
        for invalid in (None, lambda *_, **__: b'', lambda *_, **__: self.inventory,
                        lambda *_, **__: self.admin.replace(b'scdb997', b'scdb998'),
                        lambda *_, **__: self.admin.replace(b'root@', b'scsite_997@'),
                        lambda *_, **__: self.admin + b'68696464656E\tBASE TABLE\tInnoDB\n',
                        lambda *_, **__: self.admin.replace(b'BASE TABLE', b'VIEW'),
                        lambda *_, **__: b'x' * (subject.MAX_ADMIN_INVENTORY + 1)):
            with self.assertRaises(subject.DatabaseCaptureRefused):
                exercise(invalid)
        for flags in (b'1\t0\t0', b'0\t1\t0', b'0\t0\t1'):
            sequence = iter([self.admin, self.admin.replace(b'0\t0\t0', flags)])
            with self.assertRaisesRegex(subject.DatabaseCaptureRefused, 'incomplete_or_unsupported_schema'):
                exercise(lambda *_, **__: next(sequence))
        def unavailable(*_, **__):
            raise RuntimeError('private operator diagnostic')
        with self.assertRaisesRegex(subject.DatabaseCaptureRefused, '^private_inventory_unavailable$'):
            exercise(unavailable)

    def test_expired_metadata_read_does_not_start_or_accept_late_evidence(self):
        tables = subject._read_inventory(self.inventory, self.target)
        from unittest.mock import Mock
        read = Mock(return_value=self.admin)
        with patch.object(subject.time, 'monotonic', return_value=10), self.assertRaisesRegex(subject.DatabaseCaptureRefused, 'capture_timeout'):
            subject._verify_scope(self.target, tables, read, 10)
        read.assert_not_called()
        with patch.object(subject.time, 'monotonic', side_effect=[9, 10]), self.assertRaisesRegex(subject.DatabaseCaptureRefused, 'capture_timeout'):
            subject._verify_scope(self.target, tables, read, 10)
        read.assert_called_once()

    def test_maximum_table_count_and_one_over(self):
        def inventory(count):
            return b'scsite_997@localhost\tscdb997\n' + b''.join(
                f't{i:03d}\tBASE TABLE\tInnoDB\n'.encode() for i in range(count))
        self.assertEqual(128, len(subject._read_inventory(inventory(128), self.target)))
        with self.assertRaises(subject.DatabaseCaptureRefused):
            subject._read_inventory(inventory(129), self.target)

    def test_nonroot_refused_before_transport(self):
        if os.geteuid() == 0:
            self.skipTest('ordinary runner verifies non-root fence')
        with self.assertRaisesRegex(subject.DatabaseCaptureRefused,'protected_database_target_required'):
            subject.capture_database(self.target,{})


if __name__ == '__main__':
    unittest.main()
