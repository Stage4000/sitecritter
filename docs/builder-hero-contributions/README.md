# Editable header and hero library

Twenty-six original designs use existing typed hero fields and the shared Add block picker. The integrated verified catalog contains 182 distinct designs; see `../builder-section-contributions/verified-catalog.json` for the exact single-count inventory.

The newest nine add a sticky reference companion, inset illustration, picture/action stage, enquiry triptych, frontispiece brief, standfirst compass, captioned reference, checking console and afterword invitation. They inherit site typography/accent, retain meaningful h1/h2 levels and work without media. Default artwork is local, full resolution and editable through the existing media workflow.

These nine passed 486 actual saved/checked renders at 320/768/1200, three tones and no-image/owned/approved-seed states. All nine passed native keyboard search/insertion/Undo. A new owned-image hero and illustrated h2 header passed the saved iframe and checked mixed-industry release. Compact prototypes additionally cover long 200% text and h1/h2. All images and Bootstrap remain local.

`BUILDER_HERO_IDS` and `BUILDER_EDITOR_HERO_IDS` focus local checks on real stable IDs and fail on unknown IDs; CI leaves them unset and checks the complete catalog. The earlier 17-design head passed full CI before this batch. The earlier core-editor-handoff.patch is historical and must not be reapplied. No merge or deployment is implied.

The complete 26-design local rerun passes 1,152 saved/checked renders. The previous head hit its fixture output buffer in CI; repeated renderer styles now travel once and each restored document must match its PHP SHA256. The 32 MiB limit and complete-catalog CI checks remain unchanged.
