# Recorded Blog approvals

From a saved article preview, open **Recorded release approvals**. The existing
Articles route uses `?view=approvals`; native filters and page links retain that
fixed mode. This read-only workspace does not create review tokens, publish,
run jobs, load release payloads or change any saved records.

The inbox shows current saved titles/topics beside the recorded approved
article version, plan version and UTC time. It distinguishes:

- Pending records, including a clear note when their recorded time is reached.
- Known review mismatches: newer draft, changed plan, held approval or a later
  Blog selection.
- Cancelled or unavailable private plans.
- Recorded selections, which can have been replaced and do not verify delivery.

These states are records rather than a full eligibility check or proof that an
article is live. Existing publication review and provider gates remain separate.
Links lead to the saved preview and existing time check, with no publish actions.

Title searches treat wildcard characters literally. Topics match exact bytes,
including capitalization and accents. State/title/topic filters apply before
the 50-record UTC/article cursor page; counts retain the filters across pages.
The current owner, service and enrolled website constrain every record query.
Identity and ownership are rechecked before rendering private results.

The existing preview template has an explicit inbox branch, so this feature
needs no route/application/screenshot-registry changes or new view registration.
Routed PHP, real native browser flows and an explicitly disposable MariaDB
fixture cover this branch, including read-only table/job/public-file snapshots.
Human novice/assistive-technology acceptance and broad launch gates remain open.
