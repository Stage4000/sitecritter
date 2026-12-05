# Authored sections and existing-ID curations

This batch broadens the same editable block library across every existing typed category. It uses the existing parser, local Bootstrap primitives, site typography and native controls. Industry metadata supports discovery; it never restricts which blocks may share a page. Each family file records its visitor task and authored hierarchy.

The integration base is `42fe9dae176974e6225717bbe44719583ba24d44`, including Critter's current-main editor integration. The accepted floor is **51**, with **949 remaining**. The machine-readable inventory distinguishes pending definitions from acceptance. Existing named/composition curations replace their original stable IDs once; rewriting sample copy never creates another layout. The original 85-composition source and generator remain unchanged.

## Relationship expansion

A further 15 proposals add two card, three process, three feature, two fact, one prose, two CTA, one pricing and one quotation hierarchy. We rejected weak or reversed overlaps, including shared-approach after comparison with programme-signature. These bring the pending original section designs to 43; the accepted floor stays 51. An independent audit of all 54 existing-ID curations finds 18 conditionally qualified named designs, 28 exclusions and 8 unresolved holds. None of the 33 generic composition curations adds an unambiguous design. The exact ID/reason tables are in `legacy-originality-audit.md` and its JSON inventory. These recommendations add zero to the accepted floor until owner integration; completed copy alone never qualifies another design.

The contained card rail has a named native keyboard region even when its action links are removed. Its actual renderer checks include no-action and partially removed-action states. The responsibility-tree connector belongs to the list parent, keeping every child cell within its bounds. The mixed-industry owner fixture includes twelve real designs spanning all four new families.

## Core-owner handoffs

`core-editor-handoff.patch` adapts the existing hero hook into one typed catalog hook. It retains category discovery, paging, insertion placement, motion, text styles and the existing 30-block/one-form fences. It replaces existing preset seeds by stable ID rather than appending duplicates, and preserves the members-only public-resource fence, including linked pricing plans.

`local-library-media-handoff.patch` admits only four exact existing packaged WebP paths through `BuilderLibraryMedia`, validates their pinned bytes and captures them into immutable releases. It does not broaden upload ownership or fetch remote resources. The active parser remains unchanged: galleries that require this hook stay excluded until it is integrated. Apply both proposals only in an isolated owner checkout after reviewing against the current head:

```sh
git apply --check docs/builder-section-contributions/core-editor-handoff.patch
git apply --check docs/builder-section-contributions/local-library-media-handoff.patch
git apply docs/builder-section-contributions/core-editor-handoff.patch
git apply docs/builder-section-contributions/local-library-media-handoff.patch
```

The proposal replaces the earlier hero-only handoff; do not apply both picker patches. This repository's active editor and media parser/snapshotter are not silently changed by storing these patches.

## Reproducible checks

With the repository's Playwright, Chromium and local Bootstrap environment variables configured:

```sh
node --test tests/Browser/BuilderAuthoredCatalogTest.mjs
node --test tests/Browser/BuilderHeroCatalogTest.mjs
node --test tests/Browser/BuilderSectionLibraryTest.mjs
node --test tests/Browser/BuilderProductAuthoringTest.mjs
python3 -m unittest discover -s tests/Tools -p BuilderContributionsTest.py
```

The authored render harness performs actual typed parsing, saves, previews, media snapshots and manifest verification before Chromium checks at 320/768/1200. It reports closed gallery admission explicitly on the active branch; the positive gallery and editor cases require the owner overlay. It checks complete copy, real media decoding, ordinary-block preservation, unknown and cross-type identities, ownership negatives, native FAQ/form boundaries, focus, contrast and native filmstrip scrolling. `BUILDER_AUTHORED_EVIDENCE` enables JSON/PNG output. The separate hero harness covers all 12 heroes and immutable owned media.

All fixtures use disposable local SQLite and intercepted browser requests. They create no listener, send no message, deploy nothing and use no customer data. The PR remains draft. An owner-overlay test pass is evidence for integration, not a claim that an unintegrated block is available on the active branch.
