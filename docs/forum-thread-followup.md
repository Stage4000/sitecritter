# Private Forum thread follow-up

The customer Forum thread editor can explicitly mark a thread's follow-up done
or return it to Needs follow-up. The saved thread list can filter either state
without losing selected category, title search, lock filter or pagination
context. New threads start in Needs follow-up. Browsing a thread never changes
its follow-up status. An archived category remains read-only.

Follow-up is internal bookkeeping, not a reply, closure, report decision,
moderation visibility change, or publication action. It uses a separate
optimistic revision and an audit event in the same transaction, so a stale tab
or an unconfirmed write cannot silently overwrite newer work. Public snapshots
and pending publication review fingerprints do not include this metadata.
