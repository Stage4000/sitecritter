"""Offline acceptance oracle for Card 13; not a Postfix implementation or SMTP test.

Use only synthetic addresses and SQLite under a temporary directory. The sampled
recipient snapshot and capacity values are fixture inputs, not actual gateway data.
"""
from dataclasses import dataclass
import hashlib
import sqlite3
import tempfile
import unittest
from pathlib import Path


@dataclass(frozen=True)
class Recipient:
    owner: str
    mailbox: str
    held: bool = False


@dataclass(frozen=True)
class Snapshot:
    revision: int
    expires: int
    complete: bool
    recipients: dict[str, Recipient]

    def lookup(self, address, now):
        if not self.complete or now >= self.expires:
            return "defer", None
        recipient = self.recipients.get(address)
        if recipient is None:
            return "reject", None
        return ("defer", None) if recipient.held else ("eligible", recipient)


@dataclass(frozen=True)
class Capacity:
    free_bytes: int
    reserve_bytes: int
    free_inodes: int
    reserve_inodes: int

    def admits(self, size):
        return (size > 0 and self.free_bytes - size >= self.reserve_bytes
                and self.free_inodes - 1 >= self.reserve_inodes)


class QueueFixture:
    """A test-only durable queue and synthetic mailbox; no sockets or mail."""
    def __init__(self, file):
        self.db = sqlite3.connect(file)
        self.db.execute("PRAGMA synchronous=FULL")
        self.db.executescript("""
          CREATE TABLE IF NOT EXISTS queue (
            id INTEGER PRIMARY KEY, address TEXT NOT NULL, owner TEXT NOT NULL,
            mailbox TEXT NOT NULL, revision INTEGER NOT NULL, body BLOB NOT NULL,
            digest TEXT NOT NULL, state TEXT NOT NULL);
          CREATE TABLE IF NOT EXISTS delivered (
            id INTEGER NOT NULL UNIQUE, owner TEXT NOT NULL, mailbox TEXT NOT NULL,
            digest TEXT NOT NULL);
        """)

    def close(self):
        self.db.close()

    def accept(self, address, body, snapshot, now, capacity, fault=False):
        result, recipient = snapshot.lookup(address, now)
        if result != "eligible":
            return result, None
        if not capacity.admits(len(body)):
            return "defer", None
        digest = hashlib.sha256(body).hexdigest()
        try:
            with self.db:
                queue_id = self.db.execute(
                    "INSERT INTO queue(address, owner, mailbox, revision, body, digest, state) "
                    "VALUES (?, ?, ?, ?, ?, ?, 'queued')",
                    (address, recipient.owner, recipient.mailbox, snapshot.revision, body, digest)
                ).lastrowid
                if fault:
                    raise sqlite3.OperationalError("synthetic storage refusal before commit")
        except sqlite3.Error:
            return "defer", None
        return "accepted", queue_id

    def drain(self, queue_id, snapshot, now, rms_available, ack_lost=False):
        row = self.db.execute(
            "SELECT address,owner,mailbox,digest,state FROM queue WHERE id=?", (queue_id,)
        ).fetchone()
        if row is None:
            return "missing"
        address, owner, mailbox, digest, state = row
        if state in ("delivered", "uncertain", "ownership-review"):
            return state
        if not rms_available:
            return "queued"
        result, recipient = snapshot.lookup(address, now)
        if result == "defer":
            return "queued"
        if result != "eligible" or (recipient.owner, recipient.mailbox) != (owner, mailbox):
            with self.db:
                self.db.execute("UPDATE queue SET state='ownership-review' WHERE id=?", (queue_id,))
            return "ownership-review"
        # In this oracle the receiving fixture persists a receipt before returning
        # the simulated result. Real SMTP delivery and the gateway outcome are
        # separate systems; this does not assert an atomic or exactly-once protocol.
        with self.db:
            self.db.execute("INSERT INTO delivered VALUES (?, ?, ?, ?)", (queue_id, owner, mailbox, digest))
        with self.db:
            status = "uncertain" if ack_lost else "delivered"
            self.db.execute("UPDATE queue SET state=? WHERE id=?", (status, queue_id))
        return status

    def evidence(self):
        return self.db.execute(
            "SELECT id,address,owner,mailbox,revision,digest,state FROM queue ORDER BY id"
        ).fetchall(), self.db.execute("SELECT id,owner,mailbox,digest FROM delivered ORDER BY id").fetchall()


class GatewayAdmissionTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.file = Path(self.temp.name) / "queue.sqlite"
        self.q = QueueFixture(self.file)
        self.addCleanup(lambda: self.q.close())
        self.alice = Recipient("tenant-a", "mailbox-a")
        self.active = "active@fixture.example"
        self.alias = "alias@fixture.example"
        self.missing = "missing@fixture.example"
        self.body = b"synthetic message with attachment bytes: \x00\x01\xff"
        self.fresh = Snapshot(1, 200, True, {self.active:self.alice, self.alias:self.alice})
        self.capacity = Capacity(1000, 500, 100, 20)

    def accept(self, address=None, **overrides):
        args = dict(address=address or self.active, body=self.body,
                    snapshot=self.fresh, now=100, capacity=self.capacity)
        args.update(overrides)
        return self.q.accept(**args)

    def restart(self):
        self.q.close()
        self.q = QueueFixture(self.file)

    def test_known_inbox_and_alias_during_rms_outage(self):
        for address in (self.active, self.alias):
            outcome, queue_id = self.accept(address)
            self.assertEqual(outcome, "accepted")
            self.assertEqual(self.q.drain(queue_id, self.fresh, 100, False), "queued")
        self.restart()
        queue, received = self.q.evidence()
        self.assertEqual(len(queue), 2)
        self.assertEqual(received, [])
        self.assertEqual({row[5] for row in queue}, {hashlib.sha256(self.body).hexdigest()})
        for row in queue:
            self.assertEqual(self.q.drain(row[0], self.fresh, 100, True), "delivered")
            self.assertEqual(self.q.drain(row[0], self.fresh, 100, True), "delivered")
        queue, received = self.q.evidence()
        self.assertEqual(received, [(r[0], r[2], r[3], r[5]) for r in queue])

    def test_only_fresh_complete_snapshot_can_reject_nonexistent(self):
        self.assertEqual(self.accept(self.missing), ("reject", None))
        self.assertEqual(self.accept(self.missing, now=200), ("defer", None))
        self.assertEqual(self.accept(self.active, now=200), ("defer", None))
        incomplete = Snapshot(2, 200, False, {})
        self.assertEqual(self.accept(self.missing, snapshot=incomplete), ("defer", None))
        self.assertEqual(self.q.evidence(), ([], []))

    def test_storage_floor_defers_new_mail_but_preserves_accepted(self):
        _, queue_id = self.accept()
        no_bytes = Capacity(500, 500, 100, 20)
        no_inodes = Capacity(1000, 500, 20, 20)
        self.assertEqual(self.accept(capacity=no_bytes), ("defer", None))
        self.assertEqual(self.accept(capacity=no_inodes), ("defer", None))
        self.restart()
        self.assertEqual([r[0] for r in self.q.evidence()[0]], [queue_id])
        self.assertEqual(self.q.evidence()[1], [])

    def test_commit_failure_cannot_report_acceptance(self):
        self.assertEqual(self.accept(fault=True), ("defer", None))
        self.restart()
        self.assertEqual(self.q.evidence(), ([], []))

    def test_stale_or_held_on_recovery_remains_queued(self):
        _, queue_id = self.accept()
        held = Snapshot(2, 300, True, {self.active:Recipient("tenant-a","mailbox-a",True)})
        self.assertEqual(self.q.drain(queue_id, self.fresh, 200, True), "queued")
        self.assertEqual(self.q.drain(queue_id, held, 200, True), "queued")
        self.assertEqual(self.q.evidence()[1], [])
        released = Snapshot(3, 400, True, {self.active:self.alice})
        self.assertEqual(self.q.drain(queue_id, released, 200, True), "delivered")

    def test_rebound_or_removed_recipient_is_retained_for_review(self):
        for new_map in ({self.active:Recipient("tenant-b","mailbox-b")}, {}):
            _, queue_id = self.accept()
            changed = Snapshot(2, 300, True, new_map)
            self.restart()
            self.assertEqual(self.q.drain(queue_id, changed, 100, True), "ownership-review")
            self.assertEqual(self.q.drain(queue_id, self.fresh, 100, True), "ownership-review")
        queue, received = self.q.evidence()
        self.assertEqual(len(queue), 2)
        self.assertEqual(received, [])
        self.assertEqual({r[6] for r in queue}, {"ownership-review"})

    def test_lost_inbound_ack_does_not_destroy_a_committed_message(self):
        # The sender's view is unknown if its final reply is lost. Discard the
        # response deliberately, then inspect the surviving fixture queue.
        self.accept()
        self.restart()
        queue, received = self.q.evidence()
        self.assertEqual(len(queue), 1)
        self.assertEqual(received, [])
        self.assertEqual(queue[0][6], "queued")
        self.assertEqual(self.q.drain(queue[0][0], self.fresh, 100, True), "delivered")
        self.assertEqual(len(self.q.evidence()[1]), 1)

    def test_final_downstream_ack_loss_is_reported_as_uncertain(self):
        _, queue_id = self.accept()
        self.assertEqual(self.q.drain(queue_id, self.fresh, 100, True, ack_lost=True), "uncertain")
        self.restart()
        self.assertEqual(self.q.drain(queue_id, self.fresh, 100, True), "uncertain")
        queue, observed = self.q.evidence()
        self.assertEqual(queue[0][6], "uncertain")
        self.assertEqual(len(observed), 1)  # fixture readback, not an SMTP guarantee


if __name__ == "__main__":
    unittest.main(verbosity=2)
