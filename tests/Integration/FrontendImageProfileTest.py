"""Accepted image-policy binding; owned fixtures are not appliance acceptance."""
import copy
import json
from pathlib import Path
import sys
import types
import unittest
from unittest import mock

sys.dont_write_bytecode = True
REQUIRE_TOOLS = '--require-tools' in sys.argv
if REQUIRE_TOOLS:
    sys.argv.remove('--require-tools')
sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'native'))
import frontend_serving_v2 as v
import frontend_serving_store as store
import FrontendModuleObservationTest as fixture
fixture.REQUIRE_TOOLS = REQUIRE_TOOLS

BOOT = '11111111-1111-4111-8111-111111111111'
H = 'a' * 64


def documents(process=None, modules=None, images=None, boot=BOOT):
    process = copy.deepcopy(fixture.identity() if process is None else process)
    modules = copy.deepcopy(fixture.MODULES if modules is None else modules)
    images = copy.deepcopy(fixture.IMAGES if images is None else images)
    expected = {scope: {} for scope in v.SCOPES - {'cohort', 'drain'}}
    expected.update(process=process, modules=dict(modules=modules, executable_images_sha256=v.module_observation.image_digest(images)))
    configuration = dict(files={v.process_observation.LAYOUT.master:H}, environment_sha256=H,
                         cohort_key_sha256=H, worker_uid=33, probe_port=990)
    profile = v.canonical(dict(version=4, purpose='frontend-serving-profile', panel_host='panel.example.invalid',
                               bootstrap_mpm_generation=0, executable_images=images, apache_configuration=configuration, expected=expected))
    acceptance = v.canonical(dict(version=4, purpose='native-frontend-serving-acceptance', profile_sha256=v.digest(profile),
                                  bundle_sha256=H, source_sha256=H, producer_sha256=H, boot_id=boot,
                                  minimum_generation=1, evidence_sha256=H))
    return acceptance, profile


def change(raws, part, transform):
    accepted, plan = map(v.decode, raws)
    transform(accepted if part == 'acceptance' else plan)
    profile = v.canonical(plan)
    if part != 'acceptance':
        accepted['profile_sha256'] = v.digest(profile)
    return v.canonical(accepted), profile


class Clock:
    def __init__(self, values=None):
        self.values = iter(values or [(BOOT, 100), (BOOT, 110), (BOOT, 120), (BOOT, 130)])
    def sample(self):
        return next(self.values)


class Approval:
    """Explicit byte-reader fake, not protected filesystem acceptance."""
    def __init__(self, raws):
        self.raws = raws
        self.calls = 0
    def inputs(self):
        self.calls += 1
        return self.raws


def component(raws=None, clock=None, files=None):
    raws = documents() if raws is None else raws
    approval = Approval(raws)
    clock = Clock() if clock is None else clock
    collector = fixture.observed.ModuleObservation(fixture.Proc(fixture.Entry()), files or fixture.Files(), clock)
    return v.ProfileModuleObservation(approval, collector, clock), approval


class ProfileTests(unittest.TestCase):
    def check(self, raws):
        return v.profile(v.Snapshot(*raws, b'', b'', b'', b''))

    def test_exact_complete_image_policy_is_bound_to_acceptance(self):
        raws = documents()
        acceptance, plan = self.check(raws)
        self.assertEqual(4, acceptance['version'])
        self.assertEqual(fixture.IMAGES, plan['executable_images'])
        self.assertEqual(v.digest(raws[1]), acceptance['profile_sha256'])

    def test_legacy_mixed_boolean_and_unknown_versions_refuse(self):
        for part in ('acceptance', 'profile'):
            for version in (2, 3, True, 5, '4'):
                with self.subTest(part=part, version=version), self.assertRaises(v.a.Denied):
                    self.check(change(documents(), part, lambda value: value.update(version=version)))
        raws = change(documents(), 'profile', lambda value: value.update(version=2))
        with self.assertRaises(v.a.Denied):
            self.check(change(raws, 'acceptance', lambda value: value.update(version=2)))

    def test_absent_extra_malformed_and_mutable_image_policy_refuse(self):
        edits = [lambda p: p.pop('executable_images'), lambda p: p.update(extra=True),
                 lambda p: p.update(executable_images={}), lambda p: p.update(executable_images=[]),
                 lambda p: p['executable_images'].update({fixture.LIB: '$library_sha256'}),
                 lambda p: p['executable_images'].update({'/tmp/code.so': H}),
                 lambda p: p['executable_images'].update({'/usr/lib/../code.so': H}),
                 lambda p: p['expected']['modules'].update(extra=True),
                 lambda p: p['expected']['modules']['modules'].clear(),
                 lambda p: p['expected']['process'].update(executable_sha256='$executable_sha256')]
        for edit in edits:
            with self.subTest(edit=edit), self.assertRaises(v.a.Denied):
                self.check(change(documents(), 'profile', edit))

    def test_apache_binary_and_exact_module_subset_are_mandatory(self):
        edits = [lambda p: p['executable_images'].pop(fixture.EXE),
                 lambda p: p['executable_images'].update({fixture.EXE: H}),
                 lambda p: p['executable_images'].update({fixture.MOD: H}),
                 lambda p: p['executable_images'].update({'/usr/lib/apache2/modules/mod_status.so': H}),
                 lambda p: p['expected']['modules']['modules'].update({fixture.MOD: H})]
        for edit in edits:
            with self.subTest(edit=edit), self.assertRaises(v.a.Denied):
                self.check(change(documents(), 'profile', edit))

    def test_same_modules_with_changed_library_cannot_replay_old_closure_digest(self):
        raws = documents()
        altered = change(raws, 'profile', lambda p: p['executable_images'].update({fixture.LIB: H}))
        self.assertEqual(v.decode(raws[1])['expected']['modules'], v.decode(altered[1])['expected']['modules'])
        with self.assertRaises(v.a.Denied):
            self.check(altered)
        approved = change(altered, 'profile', lambda p: p['expected']['modules'].update(
            executable_images_sha256=v.module_observation.image_digest(p['executable_images'])))
        self.check(approved)
        with self.assertRaises(v.a.Denied):
            self.check((raws[0], approved[1]))

    def test_duplicate_keys_and_unbound_profile_bytes_refuse(self):
        acceptance, profile = documents()
        with self.assertRaises(v.a.Denied):
            self.check((acceptance, profile.replace(b'{', b'{"version":4,', 1)))
        with self.assertRaises(v.a.Denied):
            self.check((acceptance, profile + b'\n'))


class ObservationTests(unittest.TestCase):
    def test_actual_collector_derives_only_accepted_inputs_and_brackets_both_reads(self):
        component_, approval = component()
        result = component_.observe(*approval.raws)
        self.assertEqual(2, approval.calls)
        self.assertEqual(dict(started_ns=100, completed_ns=130, facts=v.decode(approval.raws[1])['expected']['modules']), result)

    def test_no_approval_refuses_before_clock_proc_or_file_access(self):
        clock, collector = mock.Mock(), mock.Mock()
        with self.assertRaisesRegex(v.a.Denied, 'module_approval_unavailable'):
            v.ProfileModuleObservation(collector=collector, clock=clock).observe(*documents())
        clock.sample.assert_not_called()
        collector.observe.assert_not_called()

    def test_supplied_bytes_must_match_protected_reader_before_collection(self):
        component_, approval = component()
        component_.collector = mock.Mock()
        with self.assertRaisesRegex(v.a.Denied, 'module_approval_changed'):
            component_.observe(approval.raws[0], b'{}')
        component_.collector.observe.assert_not_called()

    def test_rebooted_approval_and_invalid_start_refuse_before_collection(self):
        for sample in ((BOOT, 0), (BOOT, True), ('22222222-2222-4222-8222-222222222222', 100)):
            component_, approval = component(clock=Clock([sample]))
            component_.collector = mock.Mock()
            with self.assertRaises(v.a.Denied):
                component_.observe(*approval.raws)
            component_.collector.observe.assert_not_called()

    def test_policy_change_during_collection_refuses(self):
        component_, approval = component()
        collect = component_.collector.observe
        def changed(*args):
            result = collect(*args)
            approval.raws = documents(images={**fixture.IMAGES, fixture.LIB: H})
            return result
        component_.collector.observe = changed
        with self.assertRaisesRegex(v.a.Denied, 'module_approval_changed'):
            component_.observe(*approval.raws)

    def test_bindings_cannot_replace_static_images_or_module_hashes(self):
        process = {**fixture.identity(), 'config_sha256': '$candidate_sha256'}
        component_, approval = component(documents(process=process))
        result = component_.observe(*approval.raws, bindings={'candidate_sha256': 'b' * 64,
                                                            'executable_sha256': H, 'executable_images': {}})
        self.assertEqual(fixture.MODULES, result['facts']['modules'])
        self.assertEqual(fixture.observed.image_digest(fixture.IMAGES), result['facts']['executable_images_sha256'])
        component_, approval = component(documents(process=process))
        with self.assertRaises(v.a.Denied):
            component_.observe(*approval.raws)

    def test_approved_library_hash_must_match_measured_bytes(self):
        component_, approval = component(documents(images={**fixture.IMAGES, fixture.LIB: H}))
        with self.assertRaisesRegex(v.a.Denied, 'image_digest'):
            component_.observe(*approval.raws)
        self.assertEqual(1, approval.calls)

    def test_bad_facts_and_out_of_bracket_or_expired_measurements_refuse(self):
        facts = v.decode(documents()[1])['expected']['modules']
        cases = [dict(started_ns=110, completed_ns=120, facts={**facts, 'executable_images_sha256': H}),
                 dict(started_ns=110, completed_ns=120, facts={**facts, 'extra': True}),
                 dict(started_ns=99, completed_ns=120, facts=facts),
                 dict(started_ns=110, completed_ns=131, facts=facts),
                 dict(started_ns=True, completed_ns=120, facts=facts),
                 dict(started_ns=120, completed_ns=110, facts=facts)]
        for measurement in cases:
            component_, approval = component(clock=Clock([(BOOT, 100), (BOOT, 130)]))
            component_.collector = types.SimpleNamespace(observe=lambda *args: measurement)
            with self.subTest(measurement=measurement), self.assertRaises(v.a.Denied):
                component_.observe(*approval.raws)
        for end in ((BOOT, 100 + v.a.LEASE_NS), ('22222222-2222-4222-8222-222222222222', 130)):
            component_, approval = component(clock=Clock([(BOOT, 100), (BOOT, 110), (BOOT, 120), end]))
            with self.assertRaises(v.a.Denied):
                component_.observe(*approval.raws)

    def test_publication_store_inputs_capability_is_supported_without_publication(self):
        raws = documents()
        reader = types.SimpleNamespace(read=lambda path, limit: {v.ACCEPTED: raws[0], v.PROFILE: raws[1]}[path])
        component_, _ = component(raws)
        component_.approval = store.PublicationStore(reader)
        self.assertEqual(fixture.MODULES, component_.observe(*raws)['facts']['modules'])


class OwnedApacheTests(unittest.TestCase):
    def test_owned_apache_measures_complete_profile_image_closure(self):
        with fixture.apache() as (child, process):
            modules, images = fixture.fixture_policy(child.pid)
            clock = v.Clock()
            boot, _ = clock.sample()
            raws = documents(process, modules, images, boot)
            result = v.ProfileModuleObservation(Approval(raws), clock=clock).observe(*raws)
            self.assertEqual(modules, result['facts']['modules'])
            self.assertEqual(fixture.observed.image_digest(images), result['facts']['executable_images_sha256'])

    def test_owned_apache_cannot_satisfy_wrong_approved_nonmodule_library_hash(self):
        with fixture.apache() as (child, process):
            modules, images = fixture.fixture_policy(child.pid)
            library = next(path for path in images if path not in modules and path != fixture.EXE)
            images[library] = '0' * 64
            clock = v.Clock()
            boot, _ = clock.sample()
            raws = documents(process, modules, images, boot)
            with self.assertRaisesRegex(v.a.Denied, 'image_digest'):
                v.ProfileModuleObservation(Approval(raws), clock=clock).observe(*raws)


if __name__ == '__main__':
    unittest.main()
