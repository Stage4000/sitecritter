"""Synthetic order-history cases; no registrar, payment, or system calls."""
from dataclasses import replace
from datetime import datetime, timedelta, timezone
from pathlib import Path
import sys
import unittest

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "Support"))
from registrar_order_evidence import (  # noqa: E402
    DomainSnapshot, History, Intent, Order, OrderLine, PaymentEvidence, review,
)


class RegistrarOrderEvidenceTest(unittest.TestCase):
    def setUp(self):
        self.start = datetime(2026, 12, 31, 12, tzinfo=timezone.utc)
        self.end = self.start + timedelta(hours=1)
        self.expiry = self.start + timedelta(days=30)
        self.intent = Intent(
            "fixture-op-1", "a" * 64, "fixture-account", "fixture-ote",
            "example.invalid", "renew", 1, "USD", 1500, self.start, self.end,
            self.expiry,
        )
        self.line = OrderLine("domain-1", "EXAMPLE.INVALID.", "renew", 1, "USD", 1299, "processed")
        self.other = OrderLine("hosting-1", None, "other", None, "USD", 1299, "processed")
        self.order = Order("order-1", self.intent.account, self.intent.environment, self.start, True, (self.other, self.line))
        self.history = History(self.intent.account, self.intent.environment, self.start, self.end, True, (self.order,))
        self.before = DomainSnapshot(
            self.intent.account, self.intent.environment, self.intent.domain,
            self.start - timedelta(seconds=1), self.expiry, True, True,
        )
        self.after = replace(
            self.before, observed_at=self.end, expiry=self.expiry + timedelta(days=365),
        )
        self.payment = PaymentEvidence(self.intent.operation_id, self.intent.context_digest, True)

    def run_case(self, history, **kwargs):
        arguments = dict(before=self.before, after=self.after, payment=self.payment,
                         competing_activity_observed=False)
        arguments.update(kwargs)
        packet = review(self.intent, history, **arguments)
        self.assertTrue(packet.hold_remains)
        self.assertFalse(packet.dispatch_allowed)
        return packet

    def with_lines(self, *lines):
        return replace(self.history, orders=(replace(self.order, lines=lines),))

    def test_mixed_order_returns_only_the_exact_domain_line(self):
        packet = self.run_case(self.history)
        self.assertEqual(packet.outcome, "candidate_for_review")
        self.assertEqual(packet.order_lines, (("order-1", "domain-1"),))
        self.assertTrue(packet.payment_bound)
        self.assertTrue(packet.snapshots_bound)
        self.assertEqual(packet.reason, "detail_candidate_not_attribution")

    def test_same_amount_and_moved_expiry_do_not_identify_a_line(self):
        for line in (
            replace(self.line, domain="different.invalid"),
            replace(self.line, years=2),
            replace(self.line, operation="register"),
            self.other,
        ):
            with self.subTest(line=line):
                packet = self.run_case(self.with_lines(line))
                self.assertEqual(packet.outcome, "unknown")
                self.assertEqual(packet.order_lines, ())
                self.assertTrue(packet.snapshots_bound)

    def test_wrong_provider_account_or_environment_does_not_match(self):
        for field in ("account", "environment"):
            with self.subTest(field=field):
                self.assertEqual(self.run_case(replace(self.history, **{field: "other"})).outcome, "unknown")
                wrong_order = replace(self.order, **{field: "other"})
                self.assertEqual(self.run_case(replace(self.history, orders=(wrong_order,))).outcome, "unknown")

    def test_two_plausible_orders_are_ambiguous_even_if_one_price_differs(self):
        another = replace(self.order, order_id="order-2", lines=(replace(self.line, cost_minor=2000),))
        packet = self.run_case(replace(self.history, orders=(self.order, another)))
        self.assertEqual(packet.outcome, "ambiguous")
        self.assertEqual(packet.order_lines, (("order-1", "domain-1"), ("order-2", "domain-1")))

    def test_competing_out_of_band_activity_or_unreviewed_activity_never_clears_hold(self):
        self.assertEqual(self.run_case(self.history, competing_activity_observed=True).outcome, "ambiguous")
        self.assertEqual(self.run_case(self.history, competing_activity_observed=None).outcome, "unknown")

    def test_incomplete_missing_or_ambiguous_history(self):
        cases = (
            None,
            replace(self.history, complete=False),
            replace(self.history, orders=()),
            replace(self.history, start=self.start - timedelta(seconds=1)),
            replace(self.history, start=self.start.replace(tzinfo=None)),
            replace(self.history, orders=(replace(self.order, details_complete=False),)),
            replace(self.history, orders=(replace(self.order, lines=()),)),
            replace(self.history, orders=(replace(self.order, booked_at=self.end + timedelta(seconds=1)),)),
            replace(self.history, orders=(self.order, self.order)),
            self.with_lines(self.line, self.line),
        )
        for case in cases:
            with self.subTest(case=case):
                self.assertEqual(self.run_case(case).outcome, "unknown")

    def test_pending_or_failed_line_is_not_evidence_of_completion(self):
        for status in ("pending", "failed"):
            with self.subTest(status=status):
                packet = self.run_case(self.with_lines(replace(self.line, status=status)))
                self.assertEqual(packet.outcome, "unknown")
                self.assertEqual(packet.order_lines, (("order-1", "domain-1"),))

    def test_price_currency_and_malformed_values_fail_closed(self):
        for line in (
            replace(self.line, cost_minor=1501),
            replace(self.line, cost_minor=True),
            replace(self.line, cost_minor=-1),
            replace(self.line, currency="EUR"),
            replace(self.line, years=True),
            replace(self.line, domain="bad..invalid"),
        ):
            with self.subTest(line=line):
                self.assertEqual(self.run_case(self.with_lines(line)).outcome, "unknown")

    def test_fallback_or_unverified_delegation_and_contacts_is_separate_correction(self):
        for status, after in (
            ("fallback", self.after),
            ("processed", replace(self.after, delegation_verified=False)),
            ("processed", replace(self.after, contacts_verified=False)),
        ):
            with self.subTest(status=status, after=after):
                packet = self.run_case(self.with_lines(replace(self.line, status=status)), after=after)
                self.assertEqual(packet.outcome, "candidate_with_correction")
                self.assertEqual(packet.reason, "review_purchase_and_correction_separately")

    def test_registration_candidate_binds_absence_before_purchase(self):
        self.intent = replace(self.intent, operation="register", prior_expiry=None)
        self.before = replace(self.before, expiry=None)
        packet = self.run_case(self.with_lines(replace(self.line, operation="register")))
        self.assertEqual(packet.outcome, "candidate_for_review")
        self.assertTrue(packet.snapshots_bound)

    def test_invalid_intent_has_no_review_candidate(self):
        original = self.intent
        for updates in (
            {"window_end": self.start},
            {"window_end": self.start + timedelta(days=8)},
            {"window_start": self.start.replace(tzinfo=None)},
            {"context_digest": "not-a-digest"},
            {"years": 0},
            {"max_cost_minor": True},
            {"prior_expiry": None},
        ):
            with self.subTest(updates=updates):
                self.intent = replace(original, **updates)
                packet = self.run_case(self.history)
                self.assertEqual(packet.outcome, "unknown")
                self.assertEqual(packet.reason, "invalid_intent")
        self.intent = original

    def test_payment_and_snapshots_are_independent_not_attribution(self):
        packet = self.run_case(
            self.history,
            payment=replace(self.payment, operation_id="different"),
            after=replace(self.after, account="different"),
        )
        self.assertEqual(packet.outcome, "candidate_for_review")
        self.assertFalse(packet.payment_bound)
        self.assertFalse(packet.snapshots_bound)
        self.assertTrue(packet.hold_remains)


if __name__ == "__main__":
    unittest.main()
