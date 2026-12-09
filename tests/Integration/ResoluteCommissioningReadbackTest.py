"""Contract-only tests; not host commissioning or listener collection."""
from copy import deepcopy
from hashlib import sha256
import json
from pathlib import Path
import sys
import unittest

sys.path.insert(0, str(Path(__file__).resolve().parents[2]))
from native import control_plane, native_templates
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


if __name__ == '__main__':
    unittest.main()
