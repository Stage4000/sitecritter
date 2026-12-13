# Private Forum thread follow-up

The customer Forum thread editor can explicitly mark a thread's follow-up done
or return it to Needs follow-up. The saved thread list can filter either state
without losing selected category, title search, lock filter or pagination
context. New threads start in Needs follow-up. Browsing a thread never changes
its follow-up status. An archived category remains read-only.

The thread directory shows applied title, lock and follow-up filters above the
results, along with the number of threads on the current page. **Clear thread
filters** removes all three filters and the page cursor in one step while
keeping the selected category. The same recovery link remains available when
the filtered page has no matches or an invalid filter needs correction. This
works through ordinary links without JavaScript and changes no thread state.
Valid searches keep the detailed filter controls collapsed so discussions stay
near the top of a phone screen; invalid filters open them for correction.

Follow-up is internal bookkeeping, not a reply, closure, report decision,
moderation visibility change, or publication action. It uses a separate
optimistic revision and an audit event in the same transaction, so a stale tab
or an unconfirmed write cannot silently overwrite newer work. Public snapshots
and pending publication review fingerprints do not include this metadata.
