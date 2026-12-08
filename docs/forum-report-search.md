# Find private owner reports

In the selected website's **Forum → Owner reports**, search thread titles or the
original report reason. Open and Resolved remain separate queues. Search runs
before paging; punctuation such as `%`, `_` and `!` is literal. Matching follows
the existing database's text collation. Discussion messages and private decision
notes are excluded.

Search and Clear search start at the newest page in the current status. Switching
status keeps the search and starts at the newest page. Older/Newest reports keep
the search. **Review report** carries the selected status, search and page into
the review, decision form, history and fresh-copy recovery link. **Back to owner
reports** returns there even after resolving or reopening that report; a report
that changed status may no longer match the original queue.

The native GET form and all navigation work without JavaScript. Optional
resolution guidance stays collapsed. Empty matching results differ from an empty
queue. Malformed, multiline or overlong searches show a correction and no report
results; they never silently fall back to the whole queue. Search is limited to
120 characters, returns at most 25 reports per page, uses bound parameters and
retains existing website, owner and enrollment checks. Queue responses are
private and no-store. Search terms are in navigation URLs; users should avoid
putting secrets into them.

Verification includes routed PHP tests for literal matching, status and cursor
composition, latest decisions, output escaping, malformed input, isolation and
unchanged saved rows. The existing Forum moderation browser suite includes the
search → older page → resolve → return → other status journey without JavaScript
at 320/1440px, dark/light and 200% text, plus correction and denied actors.
The existing disposable MariaDB Forum transaction fixture tests the actual native
prepared query on both hosted profiles. Native results must be verified on the
published head; no MariaDB service is started locally for this feature.

This does not add visitor reporting, membership, runtime moderator permissions,
public Forum publication or staff Support tickets. Human novice, assistive-tech,
physical-device and live-host acceptance remain separate. No schema, provider,
service, migration or deployment change is required.

Each saved report shows its reference on the queue and detail. Enter a reference
such as #42 into the existing search box to match one exact report ID rather
than matching its words. Exact lookup ignores old page cursors, but still
honors the current owner, website, category and open/resolved status. The
status tabs retain the search so the other status can be checked without
revealing other websites' records. A malformed numeric reference is refused;
non-numeric hash terms are still literal text searches.
