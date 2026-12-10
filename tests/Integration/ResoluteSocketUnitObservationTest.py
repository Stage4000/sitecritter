"""Native socket unit evidence, not a live activation test."""
from hashlib import sha256
import os
from pathlib import Path
import sys
import unittest

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'native'))
import resolute_socket_unit_observation as obs


class IO:
    def __init__(self):
        self.values = {path: path.encode() for path in (
            '/usr/bin/systemctl', '/etc/systemd/system/sitecritter-native-control.socket',
            '/etc/systemd/system/sitecritter-native-admission.socket')}
    def file(self, path, mode, *, limit):
        assert mode == (0o755 if path == '/usr/bin/systemctl' else 0o644) and limit > 1000
        return self.values[path]
    def hashes(self):
        return {path: sha256(value).hexdigest() for path, value in self.values.items()}


def reported(name, **changes):
    address, service = obs._UNITS[name]
    return dict(Id=name, Names=name, LoadState='loaded', ActiveState='active', SubState='listening',
                FragmentPath=obs._BASE+name, DropInPaths='', NeedDaemonReload='no', Transient='no',
                Listen=address, Accept='no', Triggers=service, Result='success') | changes


def raw(values):
    return ''.join(f'{key}={value}\n' for key, value in values.items()).encode()


class Runner:
    def __init__(self, mutate=None):
        self.commands = []
        self.mutate = mutate
    def run(self, argv):
        self.commands.append(argv)
        result = reported(argv[2])
        if self.mutate:
            self.mutate(self.commands, result)
        return raw(result)


class Clock:
    def __init__(self, *samples):
        self.samples = iter(samples or (('boot-a', 1), ('boot-a', 2)))
    def sample(self):
        return next(self.samples)


class UnitObservationTest(unittest.TestCase):
    def setUp(self):
        self.io = IO()
        self.plan = obs._Pins(self.io.hashes(), self.io)

    def test_only_fixed_readback_commands_and_twice(self):
        runner = Runner()
        result = obs._observe(self.plan, runner, Clock())
        keys = list(obs._UNITS)
        self.assertEqual(runner.commands, [obs._argv(name) for name in keys+keys[::-1]])
        self.assertEqual(set(result['units']), set(keys))
        self.assertEqual(result['boot_id'], 'boot-a')
        boundary = obs._Runner(self.plan)
        self.assertFalse(boundary.allowed(['/usr/bin/systemctl', 'start', keys[0]], b''))
        self.assertFalse(boundary.allowed(obs._argv(keys[0]), b'payload'))

    def test_override_and_stale_manager_are_refused(self):
        name = next(iter(obs._UNITS))
        for changes in (dict(DropInPaths='/run/systemd/system/override.conf'), dict(NeedDaemonReload='yes'),
                        dict(FragmentPath='/run/systemd/system/'+name), dict(Transient='yes')):
            with self.subTest(changes=changes), self.assertRaises(obs.UnitUnconfirmed):
                obs._properties(raw(reported(name, **changes)), name)

    def test_wrong_identity_triggers_address_and_state_are_refused(self):
        name = next(iter(obs._UNITS))
        for changes in (dict(Names=name+' another.socket'), dict(Listen='0.0.0.0:991 (Stream)'),
                        dict(Triggers='another.service'), dict(Accept='yes'), dict(SubState='dead')):
            with self.subTest(changes=changes), self.assertRaises(obs.UnitUnconfirmed):
                obs._properties(raw(reported(name, **changes)), name)

    def test_parser_refuses_duplicate_extra_missing_or_truncated_fields(self):
        name = next(iter(obs._UNITS))
        values = reported(name)
        baseline = raw(values)
        del values['Id']
        for data in (baseline+b'Id=alias.socket\n', baseline+b'Unknown=1\n', raw(values), baseline[:-1], b'x'*8193):
            with self.subTest(data=data[:20]), self.assertRaisesRegex(obs.UnitUnconfirmed, 'unit_properties'):
                obs._properties(data, name)

    def test_binary_and_unit_are_independently_pinned_before_and_after(self):
        name = next(iter(obs._UNITS))
        def mutate(commands, values):
            if len(commands) == 4:
                self.io.values[obs._BASE+name] = b'changed'
        with self.assertRaisesRegex(obs.UnitUnconfirmed, 'pinned_file_changed'):
            obs._observe(self.plan, Runner(mutate), Clock())
        self.io.values[obs._SYSTEMCTL] = b'replaced'
        runner = Runner()
        with self.assertRaisesRegex(obs.UnitUnconfirmed, 'pinned_file_changed'):
            obs._observe(self.plan, runner, Clock())
        self.assertEqual(runner.commands, [])

    def test_boot_change_or_expiry_is_not_proof(self):
        for samples in ((('boot-a', 1), ('boot-b', 2)), (('boot-a', 1), ('boot-a', 5_000_000_001))):
            with self.subTest(samples=samples), self.assertRaisesRegex(obs.UnitUnconfirmed, 'observation_changed'):
                obs._observe(self.plan, Runner(), Clock(*samples))

    def test_non_root_cannot_query_manager(self):
        if os.geteuid() == 0:
            self.skipTest('ordinary CI/sc-dev exercises this refusal')
        with self.assertRaisesRegex(obs.UnitUnconfirmed, 'root_required'):
            obs.observe_native_socket_units(self.io.hashes())


if __name__ == '__main__':
    unittest.main()
