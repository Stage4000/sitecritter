"""Synthetic conformance tests; never queries or starts a real worker."""
from dataclasses import replace
from pathlib import Path
import sys
import unittest

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "Support"))
from rollback_queue_contract import (  # noqa: E402
    Artifact, Contract, Job, ReviewedPair, Snapshot, evaluate, type_only,
)


class RollbackQueueContractTest(unittest.TestCase):
    def setUp(self):
        # Historical negative control from SiteCritter #135, not the actual
        # current deployment or the archived #1915 candidate/rollback pair.
        self.prior = Artifact("a39700adca197d784b546127dc04e7ec99e45b34", "1" * 64)
        self.forward = Artifact("99b377bd9047de4e6194321cb6c8e92ab29cba88", "2" * 64)
        self.schema = "3" * 64
        self.snapshot = Snapshot("4" * 64, self.forward, self.prior, self.schema,
                                 True, True, True, ())
        self.simulation = "5" * 64
        self.provider_bound = "6" * 64
        self.pair = ReviewedPair(
            self.forward, self.prior, self.snapshot.snapshot_sha256, self.schema,
            frozenset(("domain.register", "domain.renew", "service.provision")),
            (
                Contract(self.forward.commit, self.prior.commit, "domain.register", self.simulation, True),
                Contract(self.forward.commit, self.prior.commit, "domain.renew", self.simulation, True),
                Contract(self.forward.commit, self.prior.commit, "domain.register", self.provider_bound, False),
                Contract(self.forward.commit, self.prior.commit, "domain.renew", self.provider_bound, False),
            ),
        )

    def job(self, handler="domain.register", contract=None, **changes):
        return replace(Job("fixture-job-1", handler, contract or self.simulation,
                           "queued", "none", 1, 3), **changes)

    def review(self, snapshot=None, pair=None):
        result = evaluate(snapshot or self.snapshot, pair or self.pair)
        self.assertFalse(result.live_restart_authorized)
        return result

    def test_known_contract_matching_schema_and_artifacts_is_fixture_eligible(self):
        snapshot = replace(self.snapshot, jobs=(self.job(),))
        self.assertTrue(type_only(snapshot, self.pair.handlers))
        result = self.review(snapshot)
        self.assertTrue(result.fixture_rehearsal_eligible)
        self.assertEqual(result.reasons, ())
        self.assertEqual(result.blocked_references, ())

    def test_historical_provider_binding_mismatch_passes_names_but_holds(self):
        for handler in ("domain.register", "domain.renew"):
            with self.subTest(handler=handler):
                job = self.job(handler=handler, contract=self.provider_bound)
                snapshot = replace(self.snapshot, jobs=(job,))
                self.assertTrue(type_only(snapshot, self.pair.handlers))
                result = self.review(snapshot)
                self.assertFalse(result.fixture_rehearsal_eligible)
                self.assertIn("unverified_payload_or_effect_contract", result.reasons)
                self.assertEqual(result.blocked_references, (job.reference,))

    def test_known_handler_without_reviewed_contract_stays_held(self):
        job = self.job(contract="8" * 64)
        snapshot = replace(self.snapshot, jobs=(job,))
        self.assertTrue(type_only(snapshot, self.pair.handlers))
        self.assertFalse(self.review(snapshot).fixture_rehearsal_eligible)

    def test_delayed_and_exhausted_queued_work_are_still_reviewed(self):
        delayed = self.job(contract=self.provider_bound, delayed=True)
        exhausted = self.job(contract=self.provider_bound, reference="fixture-job-2", attempts=3)
        snapshot = replace(self.snapshot, jobs=(delayed, exhausted))
        result = self.review(snapshot)
        self.assertFalse(result.fixture_rehearsal_eligible)
        self.assertEqual(result.blocked_references, ("fixture-job-1", "fixture-job-2"))
        self.assertEqual(snapshot.jobs[0].attempts, 1)
        self.assertEqual(snapshot.jobs[1].attempts, 3)

    def test_running_held_and_uncertain_terminal_effects_hold(self):
        for status, effect in (("running", "none"), ("held", "none"),
                               ("queued", "unknown"), ("failed", "unknown"), ("completed", "unknown")):
            with self.subTest(status=status, effect=effect):
                job = self.job(status=status, effect=effect)
                self.assertIn("unresolved_effect_or_reservation",
                              self.review(replace(self.snapshot, jobs=(job,))).reasons)

    def test_unknown_effect_is_not_reconciled_by_type_compatibility(self):
        snapshot = replace(self.snapshot, jobs=(self.job(effect="unknown"),))
        self.assertTrue(type_only(snapshot, self.pair.handlers))
        self.assertFalse(self.review(snapshot).fixture_rehearsal_eligible)

    def test_missing_handler_is_blocked_by_both_reviews(self):
        snapshot = replace(self.snapshot, jobs=(self.job(handler="new.handler"),))
        self.assertFalse(type_only(snapshot, self.pair.handlers))
        self.assertIn("unsupported_handler", self.review(snapshot).reasons)

    def test_exact_review_cannot_be_reused_with_new_snapshot_or_artifact(self):
        for changes in (
            {"producer": replace(self.forward, archive_sha256="a" * 64)},
            {"rollback": replace(self.prior, commit="b" * 40)},
            {"snapshot_sha256": "c" * 64},
            {"schema_sha256": "d" * 64},
        ):
            with self.subTest(changes=changes):
                self.assertFalse(self.review(replace(self.snapshot, **changes)).fixture_rehearsal_eligible)

    def test_quiescence_requires_all_three_independent_confirmations(self):
        for field in ("producers_stopped", "workers_stopped", "timers_stopped"):
            with self.subTest(field=field):
                self.assertIn("quiescence_not_verified",
                              self.review(replace(self.snapshot, **{field: False})).reasons)

    def test_reviewed_fixture_pair_interrupted_lifecycle_remains_reserved(self):
        prior = Artifact("63eb862cf9da668be503b4d27c633ed279753dbd",
                         "2ca7c8eb0c0651362871a6649f5224c82eaeb0eb53f4cd87a7606e6d9dab80eb")
        candidate = Artifact("7901d4adb530be9d3ebabb54633be8b5643bcdf8",
                             "d970fb64285c6931f384742d3eef573189eb342710977eaa846f0fea76ad3a12")
        # The candidate's held attempt leaves the job reservation running, so
        # the existing type-only audit also holds this particular case. Do not
        # claim the historical same-name negative control is the current pair.
        job = self.job(handler="service.provision", status="running", effect="unknown")
        snapshot = replace(self.snapshot, producer=candidate, rollback=prior, jobs=(job,))
        pair = replace(self.pair, producer=candidate, rollback=prior, contracts=())
        self.assertFalse(type_only(snapshot, pair.handlers))
        self.assertIn("unresolved_effect_or_reservation", self.review(snapshot, pair).reasons)

    def test_duplicate_or_wrong_revision_contract_review_is_invalid(self):
        for contracts in (
            self.pair.contracts + (self.pair.contracts[0],),
            (replace(self.pair.contracts[0], rollback_commit="a" * 40),),
            (replace(self.pair.contracts[0], compatible=1),),
        ):
            with self.subTest(contracts=contracts):
                result = self.review(pair=replace(self.pair, contracts=contracts))
                self.assertIn("invalid_or_ambiguous_contract_review", result.reasons)

    def test_malformed_or_duplicate_job_reference_fails_closed(self):
        job = self.job()
        for jobs in ((job, job), (replace(job, attempts=True),), (replace(job, attempts=4),),
                     (replace(job, contract_sha256="unreviewed"),)):
            with self.subTest(jobs=jobs):
                self.assertIn("invalid_or_duplicate_job_reference",
                              self.review(replace(self.snapshot, jobs=jobs)).reasons)

    def test_reconciliation_needs_new_snapshot_and_exact_contract_review(self):
        original = replace(self.snapshot, jobs=(self.job(effect="unknown"),))
        self.assertFalse(self.review(original).fixture_rehearsal_eligible)
        newer = replace(original, snapshot_sha256="9" * 64, jobs=(self.job(effect="reconciled"),))
        self.assertFalse(self.review(newer).fixture_rehearsal_eligible)
        reviewed = replace(self.pair, snapshot_sha256=newer.snapshot_sha256)
        self.assertTrue(self.review(newer, reviewed).fixture_rehearsal_eligible)
        self.assertEqual(newer.jobs[0].attempts, original.jobs[0].attempts)
        self.assertEqual(newer.jobs[0].contract_sha256, original.jobs[0].contract_sha256)


if __name__ == "__main__":
    unittest.main()
