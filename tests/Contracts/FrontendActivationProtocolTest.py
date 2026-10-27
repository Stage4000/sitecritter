"""Partial pure design oracle, not runtime validation or evidence production.

Explicit synthetic observations are assumptions used to test protocol ordering.
No native imports, SQL, host files, process, socket, service or network operations.
"""
import copy
from dataclasses import dataclass, replace
import hashlib
import json
from pathlib import Path
import unittest

CONTRACT = json.loads((Path(__file__).resolve().parents[2] / 'docs/contracts/frontend-activation-v2.json').read_text())
PHASES = ['prepared', 'sql-active-held', 'reproved', 'armed', 'proof-published', 'accepted', 'completed', 'notice-eligible']
SCOPES = frozenset({'profile', 'tls', 'loaded-generation', 'worker-cohorts', 'routing-probes', 'legacy-cutover', 'drain'})


def positive(value):
    return type(value) is int and 0 < value < 2**63


def digest(value):
    return hashlib.sha256(json.dumps(value, sort_keys=True, separators=(',', ':')).encode()).hexdigest()


@dataclass(frozen=True)
class Binding:
    activation: int = 1
    service: int = 2
    customer: int = 3
    job: int = 40
    attempt: int = 50
    origin_job: int = 10
    origin_attempt: int = 20
    epoch: int = 7
    generation: int = 9
    profile: str = 'a' * 64
    bundle: str = 'b' * 64
    source: str = 'c' * 64
    target: str = 'd' * 64
    hosts: tuple = ('tenant.example.invalid',)

    def strict(self):
        return (all(positive(getattr(self, field)) for field in ('activation', 'service', 'customer', 'job', 'attempt', 'origin_job', 'origin_attempt', 'epoch', 'generation'))
                and self.origin_job < self.job and all(type(getattr(self, field)) is str and len(getattr(self, field)) == 64
                and all(c in '0123456789abcdef' for c in getattr(self, field)) for field in ('profile', 'bundle', 'source', 'target')))


@dataclass(frozen=True)
class SyntheticObservation:
    """ASSUMED complete observer output for a toy model; never a host receipt."""
    binding: Binding
    artifact: str
    manifest: str
    global_generation: int = 9
    scope: frozenset = SCOPES
    boot: str = 'synthetic-boot'
    observed: int = 100
    expires: int = 200

    def current(self, binding, artifact, manifest, global_generation=9, now=120, boot='synthetic-boot'):
        return (self.binding == binding and self.artifact == artifact and self.manifest == manifest and self.global_generation == global_generation
                and self.scope == SCOPES and self.boot == boot
                and type(self.observed) is int and type(self.expires) is int
                and 0 < self.observed <= now < self.expires)


class Refused(Exception):
    pass


class Model:
    def __init__(self, binding=None):
        self.initial = binding or Binding()
        self.binding = self.initial
        self.payload_epoch = self.initial.epoch
        self.phase = 'prepared'
        self.status = 'runtime_ready'
        self.claim = 'running'
        self.latest = True
        self.revoked = False
        self.root_held = True
        self.uncertain = False
        self.artifact = digest({'synthetic-fragments': ['default-deny', 'panel', 'tenant']})
        self.manifest = digest({'version': 2, 'artifact_manifest_sha256': self.artifact, 'synthetic-routes': [2]})
        self.observation = None
        self.root = None
        self.sql_acceptance = None
        self.arm = None
        self.now = 120
        self.boot = 'synthetic-boot'
        self.notice_keys = set()
        self.effect_count = 0
        self.lease_sequence = 0
        self.global_generation = 9

    def running(self):
        if (not self.binding.strict() or not self.latest or self.claim != 'running' or self.revoked or self.uncertain
                or self.payload_epoch != self.initial.epoch):
            raise Refused('claim-or-reconciliation')
        expected = self.initial if self.phase == 'prepared' else replace(self.initial, epoch=self.initial.epoch+1)
        if self.binding != expected:
            raise Refused('immutable-binding-or-durable-epoch-edge')

    def current(self, evidence):
        return type(evidence) is SyntheticObservation and evidence.current(self.binding, self.artifact, self.manifest, self.global_generation, self.now, self.boot)

    def advance(self, phase, observation=None, actual_epoch=None):
        self.running()
        if phase not in PHASES or PHASES.index(phase) != PHASES.index(self.phase) + 1:
            raise Refused('phase')
        if phase == 'sql-active-held':
            # Abstract single SQL commit: service trigger + exact ledger edge.
            observed_epoch = self.binding.epoch + 1 if actual_epoch is None else actual_epoch
            if not positive(observed_epoch) or observed_epoch != self.initial.epoch + 1:
                raise Refused('unexpected-trigger-epoch')
            self.binding = replace(self.binding, epoch=observed_epoch)
            self.status = 'active'
        elif phase == 'reproved':
            if not self.current(observation):
                raise Refused('missing-independent-observations')
            self.observation = observation
            self.effect_count += 1
        elif phase == 'armed':
            if not self.current(self.observation):
                raise Refused('stale-observation')
            self.arm = (self.binding, self.artifact, self.manifest)
        elif phase == 'proof-published':
            if not self.current(observation) or self.arm != (self.binding, self.artifact, self.manifest):
                raise Refused('arm-or-evidence')
            self.root = observation
            self.lease_sequence = 1
            self.root_held = False
        elif phase == 'accepted':
            if self.root_held or not self.current(self.root) or self.arm != (self.binding, self.artifact, self.manifest):
                raise Refused('final-guard')
            self.sql_acceptance = self.binding  # Stable route core; initial manifests remain arm provenance.
        elif phase == 'completed':
            if not self.allow():
                raise Refused('completion-postcheck')
            self.claim = 'completed'  # Exact JobQueue completion, separate commit.
        elif phase == 'notice-eligible':
            # Completion is checked by release_notice, not mutation authority.
            raise Refused('use-readonly-notice-release')
        self.phase = phase

    def allow(self):
        return (not self.revoked and not self.uncertain and self.latest and self.claim in ('running', 'completed')
                and self.status == 'active' and not self.root_held and self.binding.strict()
                and self.sql_acceptance == self.binding
                and self.current(self.root))

    def release_notice(self):
        if self.phase not in ('completed', 'notice-eligible') or self.claim != 'completed' or not self.allow():
            raise Refused('notification-guard')
        self.notice_keys.add((self.binding.activation, self.binding.job, self.binding.attempt))
        self.phase = 'notice-eligible'

    def renew_observation_only(self, evidence, capability=None):
        # Pure model assumption, NOT an actual root identity/acceptance mechanism.
        if (capability != 'synthetic-root-observer' or self.phase not in ('completed', 'notice-eligible')
                or self.claim != 'completed' or not self.latest or self.revoked or self.uncertain or self.root_held
                or self.status != 'active' or self.sql_acceptance != self.binding
                or self.root is None or self.boot != self.root.boot or not self.current(evidence)
                or evidence.observed <= self.root.observed):
            raise Refused('renewal-not-config-authority')
        self.lease_sequence += 1
        self.root = evidence

    def exact_completion_after_raced_postcheck(self):
        # Existing JobQueue only guards the exact running attempt. Superseded
        # service intent can be historical completion, never delivery authority.
        if self.phase != 'accepted' or self.claim != 'running':
            raise Refused('exact-attempt')
        self.claim = 'completed'
        self.phase = 'completed'

    def revoke(self):
        self.binding = replace(self.binding, epoch=self.binding.epoch + 1)
        self.revoked = True

    def crash_outcome(self):
        # A process crash cannot magically revoke already accepted lease evidence.
        return 'accepted-readonly-reconciliation' if self.allow() else 'held-reconciliation'


def observation(model):
    return SyntheticObservation(model.binding, model.artifact, model.manifest, model.global_generation)


def at(phase):
    model = Model()
    for step in PHASES[1:PHASES.index(phase) + 1]:
        if step == 'notice-eligible':
            model.release_notice()
        else:
            model.advance(step, observation(model))
    return model


class ProtocolTest(unittest.TestCase):
    def test_design_is_disabled_and_order_is_explicit(self):
        self.assertEqual(PHASES, CONTRACT['phases'])
        self.assertIs(False, CONTRACT['runtime_changes'])
        for key in ('activation_enabled', 'automatic_uncertain_replay', 'proof_from_reload_exit', 'proof_from_disabled_receipt', 'host_acceptance_from_model', 'success_before_exact_completion', 'raw_active_means_public_success', 'acceptance_and_queue_completion_atomic'):
            self.assertIs(False, CONTRACT[key])
        self.assertIs(True, CONTRACT['mandatory_native_ledger_gate'])

    def test_only_reproof_at_actual_new_epoch_can_accept(self):
        model = at('notice-eligible')
        self.assertEqual(7, model.payload_epoch)
        self.assertEqual(8, model.binding.epoch)
        self.assertTrue(model.allow())
        self.assertEqual(1, len(model.notice_keys))

    def test_every_preaccepted_phase_denies_even_with_raw_active(self):
        for phase in PHASES[:5]:
            with self.subTest(phase=phase):
                model = at(phase)
                self.assertFalse(model.allow())
                self.assertFalse(model.notice_keys)

    def test_unheld_root_with_only_sql_arm_does_not_serve(self):
        model = at('proof-published')
        self.assertFalse(model.root_held)
        self.assertFalse(model.allow())
        self.assertIsNone(model.sql_acceptance)

    def test_pretransition_proof_cannot_cross_epoch(self):
        model = Model()
        old = observation(model)
        model.advance('sql-active-held')
        with self.assertRaises(Refused):
            model.advance('reproved', old)

    def test_missing_or_partial_observation_never_reproves(self):
        for missing in SCOPES:
            model = at('sql-active-held')
            partial = replace(observation(model), scope=SCOPES - {missing})
            with self.subTest(missing=missing), self.assertRaises(Refused):
                model.advance('reproved', partial)
        for bad in (None, True, {'accepted': True}, {'reload_exit': 0}, {'activation_allowed': False}):
            model = at('sql-active-held')
            with self.assertRaises(Refused):
                model.advance('reproved', bad)

    def test_binding_substitutions_reject(self):
        model = at('sql-active-held')
        changes = {'activation': 2, 'service': 5, 'customer': 6, 'job': 41, 'attempt': 51, 'origin_job': 11, 'origin_attempt': 21, 'epoch': 7, 'generation': 10, 'profile': 'e'*64, 'bundle': 'e'*64, 'source': 'e'*64, 'target': 'e'*64, 'hosts': ('other.example.invalid',)}
        for key, value in changes.items():
            changed = replace(observation(model), binding=replace(model.binding, **{key: value}))
            with self.subTest(key=key), self.assertRaises(Refused):
                model.advance('reproved', changed)

    def test_artifact_and_serving_manifest_cannot_be_mixed(self):
        model = at('sql-active-held')
        for change in ({'artifact': 'e'*64}, {'manifest': model.artifact}):
            with self.assertRaises(Refused):
                model.advance('reproved', replace(observation(model), **change))

    def test_expiry_and_boot_changes_deny_at_each_postproof_phase(self):
        for phase in PHASES[4:]:
            for field, value in (('now', 200), ('boot', 'other-boot')):
                model = at(phase)
                setattr(model, field, value)
                self.assertFalse(model.allow())
                with self.assertRaises(Refused):
                    model.release_notice()

    def test_revocation_at_every_boundary_denies_and_blocks_progress(self):
        for phase in PHASES:
            model = at(phase)
            model.revoke()
            self.assertFalse(model.allow())
            with self.assertRaises(Refused):
                model.release_notice()
            if phase != PHASES[-1]:
                with self.assertRaises(Refused):
                    model.advance(PHASES[PHASES.index(phase)+1], observation(model))

    def test_crash_every_boundary_is_denied_or_committed_readonly_truth(self):
        for phase in PHASES:
            model = at(phase)
            before = copy.deepcopy(model.__dict__)
            outcome = model.crash_outcome()
            self.assertEqual(before, model.__dict__)
            self.assertEqual('accepted-readonly-reconciliation' if PHASES.index(phase) >= 5 else 'held-reconciliation', outcome)
            if phase != 'notice-eligible':
                self.assertFalse(model.notice_keys)

    def test_unknown_effect_never_replays_with_new_attempt(self):
        for phase in PHASES[1:]:
            model = at(phase)
            model.uncertain = True
            effects = model.effect_count
            model.binding = replace(model.binding, attempt=model.binding.attempt+1)
            self.assertFalse(model.allow())
            with self.assertRaises(Refused):
                model.running()
            self.assertEqual(effects, model.effect_count)

    def test_superseding_claim_or_interruption_closes_accepted_gate(self):
        for change in ({'latest': False}, {'claim': 'interrupted'}, {'claim': 'requeued'}):
            model = at('accepted')
            for key, value in change.items():
                setattr(model, key, value)
            self.assertFalse(model.allow())
            with self.assertRaises(Refused):
                model.advance('completed')

    def test_completed_origin_is_not_frontend_mutation_authority(self):
        model = at('sql-active-held')
        model.claim = 'completed'
        with self.assertRaises(Refused):
            model.advance('reproved', observation(model))
        model = at('completed')
        with self.assertRaises(Refused):
            model.running()
        self.assertTrue(model.allow())  # Readonly accepted admission, no mutation.

    def test_status_transition_does_not_predict_or_wrap_epoch(self):
        for value in (7, 9, True, '8', 2**63):
            model = Model()
            with self.assertRaises(Refused):
                model.advance('sql-active-held', actual_epoch=value)
            self.assertEqual('runtime_ready', model.status)
        model = Model(replace(Binding(), epoch=2**63-1))
        with self.assertRaises(Refused):
            model.advance('sql-active-held')

    def test_wrong_types_and_noncanonical_ids_refuse_before_mutation(self):
        for key in ('activation', 'service', 'customer', 'job', 'attempt', 'epoch', 'generation'):
            for value in (True, '1', 0, -1, 2**63):
                model = Model(replace(Binding(), **{key: value}))
                with self.assertRaises(Refused):
                    model.advance('sql-active-held')

    def test_no_skipping_armed_proof_accepted_or_completion(self):
        for phase in PHASES[:-1]:
            model = at(phase)
            for skipped in PHASES[PHASES.index(phase)+2:]:
                with self.assertRaises(Refused):
                    model.advance(skipped, observation(model))

    def test_success_only_after_exact_completion_and_is_deduplicated(self):
        model = at('accepted')
        self.assertTrue(model.allow())
        with self.assertRaises(Refused):
            model.release_notice()
        model.advance('completed')
        model.release_notice()
        model.release_notice()
        self.assertEqual(1, len(model.notice_keys))
        model.revoke()
        with self.assertRaises(Refused):
            model.release_notice()

    def test_completion_race_can_be_historical_without_success_notice(self):
        for kind in ('revocation', 'newer-maintenance'):
            model = at('accepted')
            self.assertTrue(model.allow())  # The prior postcheck.
            if kind == 'revocation':
                model.revoke()
            else:
                model.latest = False
            model.exact_completion_after_raced_postcheck()
            self.assertEqual('completed', model.claim)
            self.assertFalse(model.allow())
            with self.assertRaises(Refused):
                model.release_notice()

    def test_observation_renewal_does_not_change_core_or_config(self):
        model = at('completed')
        core = (model.sql_acceptance, model.binding, model.artifact, model.manifest, model.effect_count)
        model.now = 180
        newer = replace(observation(model), observed=180, expires=280)
        model.renew_observation_only(newer, 'synthetic-root-observer')
        self.assertEqual(core, (model.sql_acceptance, model.binding, model.artifact, model.manifest, model.effect_count))
        self.assertEqual(2, model.lease_sequence)
        self.assertTrue(model.allow())
        with self.assertRaises(Refused):
            model.running()  # Renewal did not grant completed config authority.

    def test_expired_lease_needs_new_observation_not_replay(self):
        model = at('completed')
        model.now = 210
        self.assertFalse(model.allow())
        with self.assertRaises(Refused):
            model.renew_observation_only(model.root, 'synthetic-root-observer')
        model.renew_observation_only(replace(observation(model), observed=210, expires=310), 'synthetic-root-observer')
        self.assertTrue(model.allow())

    def test_default_partial_rebound_or_stale_renewal_refuses(self):
        for mutation in ('default', 'partial', 'new-generation', 'boot', 'held', 'uncertain', 'epoch', 'superseded'):
            model = at('completed')
            model.now = 180
            newer = replace(observation(model), observed=180, expires=280)
            capability = 'synthetic-root-observer'
            if mutation == 'default': capability = None
            elif mutation == 'partial': newer = replace(newer, scope=SCOPES-{'tls'})
            elif mutation == 'new-generation': newer = replace(newer, binding=replace(model.binding, generation=10))
            elif mutation == 'boot': model.boot = 'new-boot'
            elif mutation == 'held': model.root_held = True
            elif mutation == 'uncertain': model.uncertain = True
            elif mutation == 'epoch': model.revoke()
            elif mutation == 'superseded': model.latest = False
            sequence = model.lease_sequence
            with self.subTest(mutation=mutation), self.assertRaises(Refused):
                model.renew_observation_only(newer, capability)
            self.assertEqual(sequence, model.lease_sequence)

    def test_carried_route_core_is_distinct_from_new_global_installation(self):
        model = at('completed')
        old_core = model.sql_acceptance
        old_arm_provenance = model.arm
        # ASSUMPTION: another correctly authorized publication has produced a
        # complete observed generation; this oracle only checks projection.
        model.global_generation = 10
        model.artifact = digest({'synthetic-new-complete-installation': 10})
        model.manifest = digest({'synthetic-route-core-projection': str(old_core), 'generation': 10})
        self.assertFalse(model.allow())  # Old lease cannot describe new manifest.
        model.root = observation(model)
        self.assertTrue(model.allow())
        self.assertEqual(old_core, model.sql_acceptance)
        self.assertEqual(old_arm_provenance, model.arm)
        model.root = replace(model.root, binding=replace(model.binding, customer=99))
        self.assertFalse(model.allow())

    def test_global_domain_change_revokes_even_unchanged_own_hosts(self):
        models = [at('completed'), at('completed')]
        unchanged_hosts = [model.binding.hosts for model in models]
        for model in models:
            model.revoke()  # Abstract migration022 global-domain trigger.
            self.assertFalse(model.allow())
            with self.assertRaises(Refused):
                model.renew_observation_only(observation(model), 'synthetic-root-observer')
        self.assertEqual(unchanged_hosts, [model.binding.hosts for model in models])

    def test_old_worker_generation_cannot_borrow_new_proof(self):
        model = at('accepted')
        model.root = replace(model.root, global_generation=8)
        self.assertFalse(model.allow())

    def test_rebinding_or_lost_hold_cannot_reuse_committed_acceptance(self):
        for change in ({'service': 7}, {'customer': 8}, {'hosts': ('rebound.example.invalid',)}, {'target': 'e'*64}):
            model = at('accepted')
            model.binding = replace(model.binding, **change)
            self.assertFalse(model.allow())
        model = at('accepted')
        model.root_held = True
        self.assertFalse(model.allow())


if __name__ == '__main__':
    unittest.main()
