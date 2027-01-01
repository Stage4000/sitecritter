# Builder roadmap inventory reconciliation

Use the read-only report before planning a new catalog release. It checks each
ID in the recorded accepted-block inventory against its declared contribution,
reconciles historical section/hero/legacy audits, lists uncounted definitions
within the referenced sources, and measures the remaining gap against the
separate roadmap target. Existing historical audit files and stable IDs are
not rewritten.

    python3 bin/audit-builder-roadmap-inventory.py --target 5000
    python3 tests/Integration/BuilderRoadmapInventoryTest.py

The default target is 5,000 recorded designs (planning only). A successful
report does not award new acceptance. Definitions outside the recorded
inventory are not counted, including prototypes, rejected legacy designs and
other candidate variants. A failure does not update or overwrite evidence.

At source revision `cfee6b066c47db41eaab569127a7f3b46eee2d12`, the read-only
report reconciles 1,000 recorded design IDs across 129 contribution files:
905 typed sections, 39 authored compositions, 38 heroes and 18 qualified older
IDs. Three uncounted source IDs remain excluded. The historical gap to 1,000 is
zero; the roadmap gap to 5,000 is 4,000. Only two IDs have recorded explicit
owner visual approval. The independent-review batch count is separate, not
additional approvals.

The older source baseline reported 10 starter sites and 30 pages. The
template figure is not verified from an installed database by this tool;
pages are never counted as separate sites. Source-level template expansion,
installed adoption without overwrites, actual picker discovery and editing,
published rendering, template asset rights, device/browser performance and
visual originality require distinct acceptance. The output deliberately leaves
installed catalog and template totals unknown. Use the exact source revision,
report hash inventory and actual separate runtime receipts when preparing the
next release. Do not count synthetic large-catalog performance fixtures towards
either business target.

Keep the historical audit's 1,000-layout milestone intact. Future catalog
expansion should migrate any hard-coded runtime test expectations explicitly,
with the original identity/history checks retained; this tool supplements them
rather than weakening them. Never auto-seed, overwrite imported drafts, retire
designs or deploy from the inventory report.
