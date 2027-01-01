"""Offline synthetic mailbox migration planning. No IMAP or file mutation."""
from dataclasses import dataclass
from hashlib import sha256
from collections import Counter


@dataclass(frozen=True)
class Message:
    folder: str
    validity: int
    uid: int
    digest: str
    date: str
    flags: frozenset[str]

    @property
    def identity(self):
        # UID is meaningful only under its source folder and UIDVALIDITY.
        return (self.folder, self.validity, self.uid)

    @property
    def evidence(self):
        return self.digest, self.date, self.flags - {"\\Recent"}


def message(folder, validity, uid, raw, date, flags=()):
    if not folder or type(validity) is not int or type(uid) is not int:
        raise ValueError("Invalid fixture message identity")
    if not (0 < validity <= 4294967295 and 0 < uid <= 4294967295):
        raise ValueError("Invalid fixture message identity")
    return Message(folder, validity, uid, sha256(raw).hexdigest(), date, frozenset(flags))


def inventory(messages):
    result = {}
    validity = {}
    for msg in messages:
        if msg.identity in result or validity.setdefault(msg.folder, msg.validity) != msg.validity:
            raise ValueError("Inconsistent folder inventory")
        result[msg.identity] = msg
    return result


def reconcile(origin_rows, destination_rows, receipts):
    """Compare private synthetic snapshots. Missing or stale receipt => hold.

    Receipts are unique source-to-destination identity pairs observed after a
    successful copy. They are not inferred from Message-ID, bytes, or UID alone.
    A returned pending identity is for fixture planning, not permission to copy.
    Unmatched destination messages remain untouched for reverse reconciliation.
    """
    origin, target = inventory(origin_rows), inventory(destination_rows)
    origin_epochs = {msg.folder: msg.validity for msg in origin.values()}
    target_epochs = {msg.folder: msg.validity for msg in target.values()}
    matched_source, matched_target = set(), set()
    for src_id, dest_id in receipts:
        if src_id in matched_source or dest_id in matched_target:
            raise ValueError("Duplicate copy receipt")
        src, dest = origin.get(src_id), target.get(dest_id)
        if (src_id[0] != dest_id[0]
                or origin_epochs.get(src_id[0]) != src_id[1]
                or target_epochs.get(dest_id[0]) != dest_id[1]
                or src is None or dest is None or src.evidence != dest.evidence):
            return {"state": "hold", "pending": (), "destination_only": ()}
        matched_source.add(src_id)
        matched_target.add(dest_id)

    # Do not assume identical bytes imply a duplicated delivery. Two independent
    # messages may have the same bytes. An unbound target with matching pending
    # evidence makes the result uncertain (e.g. connection lost after APPEND).
    pending = set(origin) - matched_source
    destination_only = set(target) - matched_target
    pending_markers = Counter((origin[key].folder, origin[key].digest) for key in pending)
    dest_markers = Counter((target[key].folder, target[key].digest) for key in destination_only)
    if pending_markers.keys() & dest_markers.keys():
        return {"state": "hold", "pending": (), "destination_only": ()}

    return {"state": "review", "pending": tuple(sorted(pending)),
            "destination_only": tuple(sorted(destination_only))}

