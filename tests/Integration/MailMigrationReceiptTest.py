"""Synthetic receipt evidence for interrupted, repeated and reverse copy plans."""
from pathlib import Path
import sys
import unittest

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "Support"))
from mail_migration_receipt import message, reconcile

DATE = "2026-12-30T12:00:00Z"
CONTENT = b"Subject: Disposable receipt fixture\\r\\n\\r\\nattachment-like bytes"


class MailMigrationReceiptTest(unittest.TestCase):
    def row(self, uid, epoch=11, folder="Inbox", raw=CONTENT, flags=("Seen",)):
        return message(folder, epoch, uid, raw, DATE, flags)

    def test_repeated_final_copy_plans_no_duplicate_with_receipts(self):
        src = [self.row(1), self.row(2)]
        dst = [self.row(9, 21), self.row(10, 21)]
        receipts = [(a.identity, b.identity) for a, b in zip(src, dst)]
        self.assertEqual({"state": "review", "pending": (), "destination_only": ()},
                         reconcile(src, dst, receipts))

    def test_copy_without_receipt_is_uncertain_not_retryable(self):
        self.assertEqual("hold", reconcile([self.row(1)], [self.row(9, 21)], [])["state"])

    def test_identical_distinct_messages_are_preserved_with_independent_receipts(self):
        src = [self.row(1), self.row(2)]
        dst = [self.row(9, 21)]
        plan = reconcile(src, dst, [(src[0].identity, dst[0].identity)])
        self.assertEqual((src[1].identity,), plan["pending"])
        self.assertEqual("review", plan["state"])

    def test_late_messages_both_systems_and_reverse_plan(self):
        src = [self.row(1), self.row(2, raw=b"late origin")]
        dst = [self.row(9, 21), self.row(10, 21, raw=b"late destination")]
        receipts = [(src[0].identity, dst[0].identity)]
        plan = reconcile(src, dst, receipts)
        self.assertEqual((src[1].identity,), plan["pending"])
        self.assertEqual((dst[1].identity,), plan["destination_only"])
        reverse = reconcile(dst, src, [(b, a) for a, b in receipts])
        self.assertEqual((dst[1].identity,), reverse["pending"])
        self.assertEqual((src[1].identity,), reverse["destination_only"])

    def test_stale_epoch_deleted_target_or_changed_bytes_holds(self):
        src, dst = self.row(1), self.row(9, 21)
        receipts = [(src.identity, dst.identity)]
        for targets in ([], [self.row(9, 22)], [self.row(9, 21, raw=b"different")],
                        [self.row(9, 21, flags=("Flagged",))]):
            with self.subTest(targets=targets):
                plan = reconcile([src], targets, receipts)
                self.assertEqual({"state": "hold", "pending": (), "destination_only": ()}, plan)

    def test_folder_binding_and_receipt_uniqueness(self):
        src, dst = self.row(1), self.row(9, 21, folder="Archive")
        self.assertEqual("hold", reconcile([src], [dst], [(src.identity, dst.identity)])["state"])
        dst = self.row(9, 21)
        pair = (src.identity, dst.identity)
        with self.assertRaises(ValueError):
            reconcile([src], [dst], [pair, pair])

    def test_folder_scope_distinguishes_same_uid(self):
        a, b = self.row(1), self.row(1, folder="Archive")
        target = self.row(9, 21)
        self.assertEqual((b.identity,), reconcile([a, b], [target],
                         [(a.identity, target.identity)])["pending"])

    def test_invalid_inventory_never_returns_a_plan(self):
        a, b = self.row(1), self.row(2, epoch=12)
        with self.assertRaises(ValueError):
            reconcile([a, b], [], [])
        with self.assertRaises(ValueError):
            reconcile([a, a], [], [])

    def test_recent_not_a_persistent_flag(self):
        src, dst = self.row(1), self.row(9, 21, flags=("Seen", "\\Recent"))
        self.assertEqual("review", reconcile([src], [dst], [(src.identity, dst.identity)])["state"])


if __name__ == "__main__":
    unittest.main()

