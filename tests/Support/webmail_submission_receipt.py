"""Disposable SQLite acceptance model for interrupted webmail submission.

This is not application code or an SMTP/IMAP adapter. Every transport outcome
and binding token below is synthetic; there are no network calls.
"""
from contextlib import contextmanager
from pathlib import Path
import re
import sqlite3
from typing import Literal

SentOwner = Literal["server", "client"]
SmtpOutcome = Literal["refused_before_data", "accepted_250", "unknown_after_data"]


class ReceiptError(RuntimeError):
    pass


def _id(value: str) -> bool:
    return isinstance(value, str) and re.fullmatch(r"[A-Za-z0-9_.:-]{1,96}", value) is not None


def _digest(value: str) -> bool:
    return isinstance(value, str) and re.fullmatch(r"[a-f0-9]{64}", value) is not None


class SubmissionReceipts:
    """A test-only ledger for comparing separate submission and copy evidence."""

    def __init__(self, path: Path):
        self.path = path
        with self._transaction() as db:
            db.execute("""
                CREATE TABLE IF NOT EXISTS attempts (
                    attempt TEXT PRIMARY KEY,
                    draft TEXT NOT NULL,
                    binding TEXT NOT NULL,
                    identity TEXT NOT NULL,
                    sent_owner TEXT NOT NULL CHECK (sent_owner IN ('server', 'client')),
                    previous TEXT UNIQUE REFERENCES attempts(attempt),
                    smtp TEXT NOT NULL DEFAULT 'prepared'
                        CHECK (smtp IN ('prepared','fenced','refused','accepted','unknown')),
                    sent TEXT NOT NULL DEFAULT 'unconfirmed'
                        CHECK (sent IN ('unconfirmed','missing','fenced','unknown','confirmed','ambiguous')),
                    sent_uidvalidity INTEGER CHECK (sent_uidvalidity > 0),
                    append_attempted INTEGER NOT NULL DEFAULT 0 CHECK (append_attempted IN (0,1)),
                    delivery_observed INTEGER NOT NULL DEFAULT 0 CHECK (delivery_observed IN (0,1))
                )
            """)
            db.execute("CREATE INDEX IF NOT EXISTS attempts_draft ON attempts (draft)")

    @contextmanager
    def _transaction(self):
        db = sqlite3.connect(self.path, timeout=5, isolation_level=None)
        db.row_factory = sqlite3.Row
        db.execute("PRAGMA foreign_keys = ON")
        try:
            db.execute("BEGIN IMMEDIATE")
            yield db
            db.commit()
        except BaseException:
            db.rollback()
            raise
        finally:
            db.close()

    @staticmethod
    def _row(db, attempt):
        row = db.execute("SELECT * FROM attempts WHERE attempt = ?", (attempt,)).fetchone()
        if row is None:
            raise ReceiptError("unknown_attempt")
        return row

    @staticmethod
    def _same(row, binding, identity):
        return row["binding"] == binding and row["identity"] == identity

    def prepare(
        self, attempt: str, draft: str, binding: str, identity: str,
        sent_owner: SentOwner, *, previous: str | None = None, deliberate: bool = False,
    ):
        if not all(_id(x) for x in (attempt, draft, binding)) or not _digest(identity):
            raise ReceiptError("invalid_synthetic_identity")
        if sent_owner not in ("server", "client"):
            raise ReceiptError("sent_owner_unverified")
        if previous is not None and not _id(previous):
            raise ReceiptError("invalid_previous_attempt")
        with self._transaction() as db:
            row = db.execute("SELECT * FROM attempts WHERE attempt = ?", (attempt,)).fetchone()
            if row is not None:
                if (
                    row["draft"] != draft
                    or not self._same(row, binding, identity)
                    or row["sent_owner"] != sent_owner
                    or row["previous"] != previous
                ):
                    raise ReceiptError("attempt_identity_changed")
                return dict(row)
            old = db.execute(
                """SELECT a.* FROM attempts a WHERE a.draft = ?
                   AND NOT EXISTS (SELECT 1 FROM attempts b WHERE b.previous = a.attempt)""",
                (draft,),
            ).fetchall()
            if old:
                if (
                    len(old) != 1 or old[0]["attempt"] != previous
                    or old[0]["smtp"] != "refused" or deliberate is not True
                    or old[0]["binding"] != binding
                ):
                    raise ReceiptError("existing_draft_attempt_not_retriable")
            elif previous is not None:
                raise ReceiptError("previous_attempt_unbound")
            db.execute(
                """INSERT INTO attempts (attempt,draft,binding,identity,sent_owner,previous)
                   VALUES (?,?,?,?,?,?)""",
                (attempt, draft, binding, identity, sent_owner, previous),
            )
            return dict(self._row(db, attempt))

    def reserve_submission(self, attempt, binding, identity, *, eligible: bool) -> bool:
        """Only one exact attempt can reserve the synthetic DATA dispatch."""
        with self._transaction() as db:
            row = self._row(db, attempt)
            if eligible is not True or not self._same(row, binding, identity):
                return False
            return db.execute(
                "UPDATE attempts SET smtp = 'fenced' WHERE attempt = ? AND smtp = 'prepared'",
                (attempt,),
            ).rowcount == 1

    def record_submission(self, attempt, binding, identity, outcome: SmtpOutcome) -> bool:
        """Record an observed outcome even if authorization is later revoked."""
        states = {
            "refused_before_data": "refused",
            "accepted_250": "accepted",
            "unknown_after_data": "unknown",
        }
        if outcome not in states:
            raise ReceiptError("unrecognized_smtp_evidence")
        with self._transaction() as db:
            row = self._row(db, attempt)
            if not self._same(row, binding, identity):
                return False
            return db.execute(
                "UPDATE attempts SET smtp = ? WHERE attempt = ? AND smtp = 'fenced'",
                (states[outcome], attempt),
            ).rowcount == 1

    def observe_sent(
        self, attempt, binding, identity, *, eligible: bool, complete: bool,
        independent_session: bool, uidvalidity: int, matching_copies: int,
    ) -> bool:
        """Use independently verified, identity-matched folder readback only."""
        if (
            eligible is not True or complete is not True or independent_session is not True
            or type(uidvalidity) is not int or uidvalidity <= 0
            or type(matching_copies) is not int or matching_copies < 0
        ):
            return False
        with self._transaction() as db:
            row = self._row(db, attempt)
            if row["smtp"] != "accepted" or not self._same(row, binding, identity):
                return False
            if row["sent_uidvalidity"] is not None and row["sent_uidvalidity"] != uidvalidity:
                db.execute("UPDATE attempts SET sent = 'unknown' WHERE attempt = ?", (attempt,))
                return False
            if matching_copies > 1:
                state = "ambiguous"
            elif matching_copies == 1:
                state = "confirmed"
            elif row["append_attempted"] or row["sent"] in ("fenced", "unknown", "confirmed", "ambiguous"):
                state = "unknown"
            else:
                state = "missing"
            db.execute(
                "UPDATE attempts SET sent = ?, sent_uidvalidity = ? WHERE attempt = ?",
                (state, uidvalidity, attempt),
            )
            return True

    def reserve_client_append(self, attempt, binding, identity, *, eligible: bool) -> bool:
        """A server-owned Sent folder or an uncertain append can never append here."""
        with self._transaction() as db:
            row = self._row(db, attempt)
            if eligible is not True or not self._same(row, binding, identity):
                return False
            return db.execute(
                """UPDATE attempts SET append_attempted = 1, sent = 'fenced'
                   WHERE attempt = ? AND smtp = 'accepted' AND sent_owner = 'client'
                   AND sent = 'missing' AND sent_uidvalidity IS NOT NULL AND append_attempted = 0""",
                (attempt,),
            ).rowcount == 1

    def record_append_unconfirmed(self, attempt, binding, identity) -> bool:
        """A lost receipt or refusal never permits another automatic APPEND."""
        with self._transaction() as db:
            row = self._row(db, attempt)
            if not self._same(row, binding, identity):
                return False
            return db.execute(
                """UPDATE attempts SET sent = 'unknown'
                   WHERE attempt = ? AND append_attempted = 1 AND sent = 'fenced'""",
                (attempt,),
            ).rowcount == 1

    def observe_delivery(self, attempt, binding, identity, *, recipient_observed: bool) -> bool:
        """Separate synthetic recipient evidence, never inferred from Sent or 250."""
        with self._transaction() as db:
            row = self._row(db, attempt)
            if recipient_observed is not True or not self._same(row, binding, identity):
                return False
            db.execute("UPDATE attempts SET delivery_observed = 1 WHERE attempt = ?", (attempt,))
            return True

    def state(self, attempt):
        with self._transaction() as db:
            return dict(self._row(db, attempt))
