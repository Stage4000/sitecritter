"""Contract-only tests; not host commissioning or listener collection."""
from copy import deepcopy
from hashlib import sha256
import json
from pathlib import Path
import subprocess
import sys
import unittest
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[2]))
from native import control_plane, native_templates, resolute_mariadb_confinement as confinement
from native.resolute_commissioning_readback import ReadbackMismatch, check_postboot_readback


def raw(value):
    return json.dumps(value, sort_keys=True).encode()


class ResoluteCommissioningReadbackTest(unittest.TestCase):
    def setUp(self):
        pins = {
            'config': 'a' * 64,
            'bundle': {key: 'b' * 64 for key in control_plane.FILES},
            'dependencies': {key: 'c' * 64 for key in
                             native_templates.candidate_dependencies('ubuntu-26.04-amd64')},
            'installation': {key: 'd' * 64 for key in control_plane.INSTALLATION},
            'database': {key: 'e' * 64 for key in ('db', 'admission', 'frontend')},
        }
        self.plan = {
            'purpose': 'resolute-host-readback-plan', 'version': 1,
            'host_id': '0911eaa3-c4eb-4de9-83d5-536ae337599f',
            'prior_boot_id': 'fe791ce8-881c-41fd-a0b4-d530ad75e3f2',
            'profiles': {'appliance': 'ubuntu-26.04-amd64', 'fpm': 'ubuntu-26.04-php8.5',
                         'tls_observer': 'ubuntu-26.04-cpython3.14'},
            'pins': pins,
            'identities': {'roles': {name: {'uid': 200 + i, 'gid': 300 + i}
                                      for i, name in enumerate(('worker', 'db', 'admission', 'frontend'))},
                           'groups': {'control': 400, 'readiness': 401, 'www_data': 33}},
        }
        self.plan['prior_boot_id'] = 'fe791ce8-881c-41fd-a0b4-d530ad75e3f2'
        self.facts = deepcopy(self.plan)
        del self.facts['prior_boot_id']
        self.facts.update(purpose='resolute-host-postboot-observation',
                          boot_id='118fea7a-36fa-464a-8ca7-a8ea8b7e7ceb',
                          unprivileged_port_start=1024, listeners={
                              'control': {'family': 'unix', 'path': '/run/sitecritter-native/control.sock',
                                          'uid': 0, 'gid': 400, 'mode': 0o660,
                                          'unit': 'sitecritter-native-control.socket'},
                              'admission': {'family': 'inet4', 'address': '127.0.0.1', 'port': 991,
                                            'unit': 'sitecritter-native-admission.socket'},
                          })
        self.facts['plan_sha256'] = sha256(raw(self.plan)).hexdigest()

    def verify(self):
        return check_postboot_readback(raw(self.plan), raw(self.facts))

    def test_complete_matching_readback_returns_no_authority(self):
        self.assertIsNone(self.verify())

    def test_stage_and_legacy_acceptance_are_not_active_plans(self):
        for purpose in ('review-disabled-native-profile', 'install-disabled-resolute-native-source',
                        'native-runtime-acceptance'):
            with self.subTest(purpose=purpose):
                self.plan['purpose'] = purpose
                self.facts['plan_sha256'] = sha256(raw(self.plan)).hexdigest()
                with self.assertRaisesRegex(ReadbackMismatch, 'purpose'):
                    self.verify()

    def test_dependency_profile_inventory_cannot_mix_abis(self):
        for document in (self.plan, self.facts):
            document['pins']['dependencies']['/usr/lib/php/20230831/pdo.so'] = (
                document['pins']['dependencies'].pop('/usr/lib/php/20250925/pdo.so'))
        with self.assertRaisesRegex(ReadbackMismatch, 'dependencies_inventory'):
            self.verify()

    def test_profiles_are_scoped_and_not_aliases(self):
        self.facts['profiles']['tls_observer'] = 'ubuntu-26.04-amd64'
        with self.assertRaisesRegex(ReadbackMismatch, 'profiles'):
            self.verify()

    def test_exact_plan_bytes_and_correct_host_are_required(self):
        with self.assertRaisesRegex(ReadbackMismatch, 'plan_binding'):
            check_postboot_readback(raw(self.plan) + b'\n', raw(self.facts))
        self.facts['host_id'] = '3ce07d05-8df6-4aca-83bb-4089c217d15a'
        with self.assertRaisesRegex(ReadbackMismatch, 'host_binding'):
            self.verify()

    def test_boot_must_change(self):
        self.facts['boot_id'] = self.plan['prior_boot_id']
        with self.assertRaisesRegex(ReadbackMismatch, 'reboot'):
            self.verify()

    def test_drift_in_dependency_unit_database_or_config_denies(self):
        for group in ('bundle', 'dependencies', 'installation', 'database', 'config'):
            with self.subTest(group=group):
                old = deepcopy(self.facts)
                if group == 'config':
                    self.facts['pins']['config'] = 'f' * 64
                else:
                    self.facts['pins'][group][next(iter(self.facts['pins'][group]))] = 'f' * 64
                with self.assertRaisesRegex(ReadbackMismatch, 'measured_drift'):
                    self.verify()
                self.facts = old

    def test_shared_role_or_group_and_boolean_ids_denied(self):
        for root, name, value in (('roles', 'db', self.facts['identities']['roles']['worker']),
                                  ('groups', 'control', 401), ('groups', 'control', True)):
            with self.subTest(name=name, value=value):
                old = deepcopy(self.facts)
                self.facts['identities'][root][name] = value
                with self.assertRaises(ReadbackMismatch):
                    self.verify()
                self.facts = old

    def test_tmpfiles_directory_is_not_a_listener(self):
        self.facts['listeners']['control']['path'] = '/run/sitecritter-native'
        with self.assertRaisesRegex(ReadbackMismatch, 'control_listener'):
            self.verify()

    def test_missing_insecure_or_wrong_owner_listener_denied(self):
        for kind, field, value, reason in (
                ('control', 'mode', 0o666, 'control_listener'),
                ('control', 'uid', False, 'control_listener'),
                ('control', 'gid', 401, 'control_listener'),
                ('admission', 'address', '0.0.0.0', 'admission_listener'),
                ('admission', 'port', 992, 'admission_listener')):
            with self.subTest(kind=kind, field=field):
                old = deepcopy(self.facts)
                self.facts['listeners'][kind][field] = value
                with self.assertRaisesRegex(ReadbackMismatch, reason):
                    self.verify()
                self.facts = old
        del self.facts['listeners']['admission']
        with self.assertRaisesRegex(ReadbackMismatch, 'listeners'):
            self.verify()

    def test_low_unprivileged_floor_denies(self):
        self.facts['unprivileged_port_start'] = 991
        with self.assertRaisesRegex(ReadbackMismatch, 'port_floor'):
            self.verify()

    def test_duplicate_keys_noninteger_version_and_unknown_fields_denied(self):
        d = raw(self.facts)
        with self.assertRaisesRegex(ReadbackMismatch, 'document'):
            check_postboot_readback(raw(self.plan), b'{"version":1,' + d[1:])
        self.facts['version'] = True
        with self.assertRaisesRegex(ReadbackMismatch, 'purpose'):
            self.verify()
        self.facts['version'] = 1
        self.facts['acceptance'] = 'not supported'
        with self.assertRaisesRegex(ReadbackMismatch, 'shape'):
            self.verify()


class ResoluteMariaDBConfinementTest(unittest.TestCase):
    prior = 'fe791ce8-881c-41fd-a0b4-d530ad75e3f2'
    boot = '118fea7a-36fa-464a-8ca7-a8ea8b7e7ceb'
    profile = '/usr/sbin/mariadbd'

    def setUp(self):
        stat_suffix = ' '.join(['S'] + ['0'] * 18 + ['900'] + ['0'] * 4)
        self.files = {'/usr/lib/os-release': 'ID=ubuntu\nVERSION_ID="26.04"\n',
                      '/proc/sys/kernel/random/boot_id': self.boot + '\n',
                      '/proc/34/stat': '34 (MariaDB with ) in name) ' + stat_suffix,
                      '/proc/34/cgroup': '0::/system.slice/mariadb.service\n',
                      '/proc/34/attr/apparmor/current': self.profile + ' (enforce)\n'}
        self.unit = dict(LoadState='loaded', ActiveState='active', SubState='running',
                         NeedDaemonReload='no', MainPID='34', ControlGroup=confinement.CGROUP,
                         ProtectSystem='full', PrivateTmp='yes')
        self.exe = '/usr/sbin/mariadbd'

    def observe(self, unit=None, read=None, prior=None):
        def load():
            return ''.join(key + '=' + value + '\n' for key, value in self.unit.items())

        def default_read(path):
            if path not in self.files:
                raise FileNotFoundError('PRIVATE_PATH_MUST_NOT_BE_PRINTED')
            return self.files[path]

        return confinement.observe(prior or self.prior, self.profile, 'full', 'yes',
                                   read=read or default_read, readlink=lambda _: self.exe, properties=unit or load)

    def test_exact_enforcement_on_a_different_boot_is_only_component_evidence(self):
        result = self.observe()
        self.assertEqual(result, {'status': 'verified', 'scope': 'mariadb_confinement_only',
                                  'acceptance_issued': False, 'boot_sha256': sha256(self.boot.encode()).hexdigest()})
        self.assertNotIn(self.boot, json.dumps(result))

    def test_installed_unit_or_profile_text_cannot_substitute_for_kernel_enforcement(self):
        path = '/proc/34/attr/apparmor/current'
        for status in ('unconfined', self.profile + ' (complain)', 'PRIVATE_OTHER (enforce)', self.profile):
            self.files[path] = status
            result = self.observe()
            self.assertEqual(result['reason'], 'apparmor_not_enforcing_expected_profile')
            self.assertNotIn('PRIVATE_OTHER', json.dumps(result))
        del self.files[path]
        self.assertEqual(self.observe()['reason'], 'evidence_unavailable')

    def test_old_boot_wrong_release_unexpected_executable_and_wrong_cgroup(self):
        self.assertEqual(self.observe(prior=self.boot)['reason'], 'original_boot_still_running')
        self.exe = '/usr/sbin/mysql (deleted)'
        self.assertEqual(self.observe()['reason'], 'unexpected_process_executable')
        self.exe = '/usr/sbin/mariadbd'
        self.files['/proc/34/cgroup'] = '0::/a-different-unit\n'
        self.assertEqual(self.observe()['reason'], 'unexpected_process_cgroup')
        self.files['/usr/lib/os-release'] = 'ID=ubuntu\nVERSION_ID="24.04"\n'
        self.assertEqual(self.observe()['reason'], 'not_ubuntu_26_04')

    def test_unit_must_be_current_running_and_match_the_independent_policy(self):
        for key, value, reason in [('NeedDaemonReload', 'yes', 'unit_not_ready_to_observe'),
                                   ('MainPID', '0', 'unit_not_ready_to_observe'),
                                   ('SubState', 'start', 'unit_not_ready_to_observe'),
                                   ('PrivateTmp', 'no', 'loaded_unit_policy_differs'),
                                   ('ProtectSystem', 'no', 'loaded_unit_policy_differs')]:
            with self.subTest(key=key):
                old = self.unit[key]
                self.unit[key] = value
                self.assertEqual(self.observe()['reason'], reason)
                self.unit[key] = old
        self.assertEqual(self.observe(unit=lambda: 'MainPID=34\nMainPID=35\n')['reason'],
                         'invalid_unit_observation')

    def test_pid_reuse_or_live_policy_change_invalidates_snapshot(self):
        raw = self.files['/proc/34/stat']
        calls = []
        def read(path):
            if path == '/proc/34/stat':
                calls.append(path)
                return raw if len(calls) == 1 else raw.replace(' 900 ', ' 901 ')
            return self.files[path]

        self.assertEqual(self.observe(read=read)['reason'], 'observation_changed')
        self.assertEqual(len(calls), 2)


    def test_only_fixed_unit_and_properties_are_queried(self):
        canned = subprocess.CompletedProcess([], 0, stdout=b"MainPID=34\n", stderr=b"")
        with patch.object(subprocess, "run", return_value=canned) as run:
            self.assertEqual(confinement.loaded_properties(), "MainPID=34\n")
        args = run.call_args.args[0]
        self.assertEqual(args[:5], ["/usr/bin/systemctl", "--system", "--no-pager", "show", "mariadb.service"])
        self.assertEqual(args[5:], ["--property=" + key for key in confinement.PROPERTIES])
        self.assertEqual(run.call_args.kwargs["env"], {"PATH": "/usr/bin:/bin", "LANG": "C", "LC_ALL": "C"})
        self.assertEqual(run.call_args.kwargs["timeout"], 5)

    def test_cli_rejects_unknown_input_without_echoing_it(self):
        script = Path(__file__).resolve().parents[2] / "native/resolute_mariadb_confinement.py"
        result = subprocess.run([sys.executable, "-I", "-S", "-B", str(script), "--private=DO_NOT_ECHO"],
                                capture_output=True, text=True, timeout=5)
        self.assertEqual(result.returncode, 2)
        self.assertFalse(json.loads(result.stdout)["acceptance_issued"])
        self.assertNotIn("DO_NOT_ECHO", result.stdout + result.stderr)


if __name__ == '__main__':
    unittest.main()
