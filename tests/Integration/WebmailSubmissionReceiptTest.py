"""Synthetic restart and contention checks; no real mailbox or network access."""
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import sys
from tempfile import TemporaryDirectory
import unittest

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "Support"))
from webmail_submission_receipt import ReceiptError, SubmissionReceipts  # noqa: E402


class WebmailSubmissionReceiptTest(unittest.TestCase):
    def setUp(self):
        self.tmp = TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.path = Path(self.tmp.name) / "fixture.sqlite"
        self.db = SubmissionReceipts(self.path)
        self.key = ("attempt-1", "mailbox-1:epoch-2", "a" * 64)

    def prepare(self, owner="client"):
        attempt, binding, identity = self.key
        self.db.prepare(attempt, "draft-1", binding, identity, owner)

    def accept(self, owner="client"):
        self.prepare(owner)
        self.assertTrue(self.db.reserve_submission(*self.key, eligible=True))
        self.assertTrue(self.db.record_submission(*self.key, "accepted_250"))

    def observe_sent(self, count, **changes):
        args = dict(eligible=True, complete=True, independent_session=True,
                    uidvalidity=43, matching_copies=count)
        args.update(changes)
        return self.db.observe_sent(*self.key, **args)

    def state(self):
        return self.db.state(self.key[0])

    def test_pre_data_refusal_permits_only_deliberate_new_attempt(self):
        self.prepare()
        self.assertTrue(self.db.reserve_submission(*self.key, eligible=True))
        self.assertTrue(self.db.record_submission(*self.key, "refused_before_data"))
        self.assertFalse(self.db.reserve_submission(*self.key, eligible=True))
        self.assertFalse(self.db.reserve_client_append(*self.key, eligible=True))
        with self.assertRaisesRegex(ReceiptError, "not_retriable"):
            self.db.prepare("attempt-2", "draft-1", self.key[1], self.key[2], "client", previous=self.key[0])
        second = self.db.prepare("attempt-2", "draft-1", self.key[1], "b" * 64,
                                 "client", previous=self.key[0], deliberate=True)
        self.assertEqual(second["smtp"], "prepared")
        self.assertTrue(self.db.reserve_submission("attempt-2", self.key[1], "b" * 64, eligible=True))

    def test_accepted_and_one_sent_copy_are_separate_from_delivery(self):
        self.accept()
        self.assertEqual(self.state()["sent"], "unconfirmed")
        self.assertEqual(self.state()["delivery_observed"], 0)
        self.assertFalse(self.db.reserve_client_append(*self.key, eligible=True))
        self.assertTrue(self.observe_sent(0))
        self.assertTrue(self.db.reserve_client_append(*self.key, eligible=True))
        self.assertTrue(self.observe_sent(1))
        self.assertEqual(self.state()["sent"], "confirmed")
        self.assertEqual(self.state()["append_attempted"], 1)
        self.assertFalse(self.db.reserve_submission(*self.key, eligible=True))
        self.assertFalse(self.db.reserve_client_append(*self.key, eligible=True))
        self.assertEqual(self.state()["delivery_observed"], 0)
        self.assertTrue(self.db.observe_delivery(*self.key, recipient_observed=True))
        self.assertEqual(self.state()["delivery_observed"], 1)

    def test_append_refusal_or_lost_receipt_cannot_trigger_second_send(self):
        self.accept()
        self.assertTrue(self.observe_sent(0))
        self.assertTrue(self.db.reserve_client_append(*self.key, eligible=True))
        self.assertTrue(self.db.record_append_unconfirmed(*self.key))
        self.db = SubmissionReceipts(self.path)
        self.assertEqual(self.state()["smtp"], "accepted")
        self.assertEqual(self.state()["sent"], "unknown")
        self.assertTrue(self.observe_sent(0))
        self.assertFalse(self.db.reserve_client_append(*self.key, eligible=True))
        self.assertFalse(self.db.reserve_submission(*self.key, eligible=True))
        with self.assertRaises(ReceiptError):
            self.db.prepare("attempt-2", "draft-1", self.key[1], self.key[2],
                            "client", previous=self.key[0], deliberate=True)

    def test_lost_final_ack_and_restart_preserve_unknown_attempt(self):
        self.prepare()
        self.assertTrue(self.db.reserve_submission(*self.key, eligible=True))
        self.assertTrue(self.db.record_submission(*self.key, "unknown_after_data"))
        self.db = SubmissionReceipts(self.path)
        self.assertEqual(self.state()["smtp"], "unknown")
        self.assertFalse(self.db.reserve_submission(*self.key, eligible=True))
        self.assertFalse(self.observe_sent(0))
        with self.assertRaises(ReceiptError):
            self.db.prepare("attempt-2", "draft-1", self.key[1], self.key[2],
                            "client", previous=self.key[0], deliberate=True)

    def test_worker_crash_after_fence_does_not_reopen_dispatch(self):
        self.prepare()
        self.assertTrue(self.db.reserve_submission(*self.key, eligible=True))
        self.db = SubmissionReceipts(self.path)
        self.assertEqual(self.state()["smtp"], "fenced")
        self.assertFalse(self.db.reserve_submission(*self.key, eligible=True))
        with self.assertRaises(ReceiptError):
            self.db.prepare("attempt-2", "draft-1", self.key[1], self.key[2],
                            "client", previous=self.key[0], deliberate=True)
        self.assertEqual(self.state()["draft"], "draft-1")

    def test_lost_append_ack_is_resolved_by_independent_exact_readback(self):
        self.accept()
        self.assertTrue(self.observe_sent(0))
        self.assertTrue(self.db.reserve_client_append(*self.key, eligible=True))
        self.assertTrue(self.db.record_append_unconfirmed(*self.key))
        self.db = SubmissionReceipts(self.path)
        self.assertFalse(self.observe_sent(1, independent_session=False))
        self.assertFalse(self.observe_sent(1, complete=False))
        self.assertFalse(self.observe_sent(1, uidvalidity=0))
        self.assertFalse(self.db.observe_sent(self.key[0], self.key[1], "b" * 64,
                                             eligible=True, complete=True, independent_session=True,
                                             uidvalidity=43, matching_copies=1))
        self.assertTrue(self.observe_sent(1))
        self.assertEqual(self.state()["sent"], "confirmed")
        self.assertFalse(self.db.reserve_client_append(*self.key, eligible=True))

    def test_changed_folder_uidvalidity_stays_unknown(self):
        self.accept()
        self.assertTrue(self.observe_sent(0))
        self.assertFalse(self.observe_sent(1, uidvalidity=44))
        self.assertEqual(self.state()["sent"], "unknown")
        self.assertTrue(self.observe_sent(0))
        self.assertEqual(self.state()["sent"], "unknown")
        self.assertFalse(self.db.reserve_client_append(*self.key, eligible=True))

    def test_disappearing_preexisting_copy_never_reopens_append(self):
        self.accept()
        self.assertTrue(self.observe_sent(1))
        self.assertTrue(self.observe_sent(0))
        self.assertTrue(self.observe_sent(0))
        self.assertEqual(self.state()["sent"], "unknown")
        self.assertEqual(self.state()["append_attempted"], 0)
        self.assertFalse(self.db.reserve_client_append(*self.key, eligible=True))

    def test_revocation_before_fence_refuses_and_after_acceptance_cannot_resend(self):
        self.prepare()
        self.assertFalse(self.db.reserve_submission(*self.key, eligible=False))
        self.assertFalse(self.db.reserve_submission(self.key[0], "mailbox-1:epoch-3", self.key[2], eligible=True))
        self.assertTrue(self.db.reserve_submission(*self.key, eligible=True))
        # An already dispatched SMTP outcome must remain recorded despite a
        # later access change; the revoked session cannot write or observe Sent.
        self.assertTrue(self.db.record_submission(*self.key, "accepted_250"))
        self.assertFalse(self.observe_sent(0, eligible=False))
        self.assertFalse(self.db.reserve_client_append(*self.key, eligible=False))
        self.assertFalse(self.db.reserve_submission(*self.key, eligible=True))
        self.assertEqual(self.state()["smtp"], "accepted")

    def test_server_owned_sent_never_appends_and_duplicates_are_ambiguous(self):
        self.accept("server")
        self.assertTrue(self.observe_sent(0))
        self.assertFalse(self.db.reserve_client_append(*self.key, eligible=True))
        self.assertTrue(self.observe_sent(1))
        self.assertEqual(self.state()["sent"], "confirmed")
        self.assertTrue(self.observe_sent(2))
        self.assertEqual(self.state()["sent"], "ambiguous")
        self.assertEqual(self.state()["append_attempted"], 0)

    def test_competing_sessions_can_reserve_smtp_and_append_only_once(self):
        self.prepare()
        def reserve_submission(_):
            return SubmissionReceipts(self.path).reserve_submission(*self.key, eligible=True)
        with ThreadPoolExecutor(max_workers=4) as workers:
            self.assertEqual(sum(workers.map(reserve_submission, range(4))), 1)
        self.assertTrue(self.db.record_submission(*self.key, "accepted_250"))
        self.assertTrue(self.observe_sent(0))
        def reserve_append(_):
            return SubmissionReceipts(self.path).reserve_client_append(*self.key, eligible=True)
        with ThreadPoolExecutor(max_workers=4) as workers:
            self.assertEqual(sum(workers.map(reserve_append, range(4))), 1)

    def test_duplicate_browser_attempt_and_wrong_binding(self):
        self.prepare()
        self.prepare()
        self.assertFalse(self.db.reserve_submission(self.key[0], "another-tenant", self.key[2], eligible=True))
        self.assertFalse(self.db.reserve_submission(self.key[0], self.key[1], "b" * 64, eligible=True))
        with self.assertRaisesRegex(ReceiptError, "identity_changed"):
            self.db.prepare(self.key[0], "draft-1", "another-tenant", self.key[2], "client")
        self.assertTrue(self.db.reserve_submission(*self.key, eligible=True))
        self.prepare()
        self.assertFalse(self.db.reserve_submission(*self.key, eligible=True))

    def test_recipient_evidence_never_changes_unknown_smtp_or_sent(self):
        self.prepare()
        self.assertTrue(self.db.reserve_submission(*self.key, eligible=True))
        self.assertTrue(self.db.record_submission(*self.key, "unknown_after_data"))
        self.assertFalse(self.db.observe_delivery(*self.key, recipient_observed=False))
        self.assertTrue(self.db.observe_delivery(*self.key, recipient_observed=True))
        self.assertEqual(self.state()["smtp"], "unknown")
        self.assertEqual(self.state()["sent"], "unconfirmed")
        self.assertEqual(self.state()["delivery_observed"], 1)


if __name__ == "__main__":
    unittest.main()
