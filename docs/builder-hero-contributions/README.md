# Editable header and hero library

Twenty-eight original designs use existing typed hero fields and the shared Add block picker. The integrated verified catalog contains 200 distinct designs; see `../builder-section-contributions/verified-catalog.json` for the exact single-count inventory.

The newest two are a title bridge crossing the seam between an opaque reading panel and illustration, and a practical brief whose complete prose flows through two reading columns beside its opening context. Both retain complete no-image introductions, site typography/accent and meaningful h1/h2 levels. Default artwork is approved local full-resolution media and remains editable through the existing controls.

The two passed 108 actual saved/checked renders at 320/768/1200 across three tones and no-image/owned/approved-seed states. Native keyboard search/insertion/Undo and mixed saved-iframe/checked output verify both new designs and their h1/h2 roles. Prototype checks additionally cover long 200% copy and focus. Actual-output seeded/no-image visuals at 320/1200 pass.

`BUILDER_HERO_IDS` and `BUILDER_EDITOR_HERO_IDS` focus local checks on real stable IDs and reject unknown IDs. CI leaves them unset and checks the complete catalog. The preceding 26-design head passed full hosted CI. Fixture transport interns repeated actual styles and verifies every restored document against the original PHP SHA256; the 32 MiB limit and rendering assertions remain intact. Bootstrap and images stay local.

The earlier core-editor-handoff.patch is historical and must not be reapplied. No merge or deployment is implied.
