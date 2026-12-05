# Shared editable block catalog

The candidate contains 188 verified distinct designs: 39 authored compositions, 28 heroes, 103 other typed sections and 18 qualified existing layouts. The exact stable-ID inventory is `verified-catalog.json`. 812 remain to reach 1,000. Runtime variants and unresolved layouts do not increase this count.

All categories share the Add block picker. Generic catalog registration, source replacement by stable ID, pinned local-media admission and immutable release capture are now integrated. The JavaScript cache token changes so browsers load the new registration. Existing filters, paging, placement, history, typography and motion remain in place.

The two earlier `*-handoff.patch` files are historical evidence and must not be reapplied to this integrated source. No deploy or merge is implied.

Checks use actual typed parsing, disposable SQLite saves, saved editor previews, native keyboard search/insertion/Undo and immutable checked output at 320/768/1200. The catalog render suite covers media ownership, real image bytes, full copy, contrast, focus, forms and native scrolling. The hero suite covers all 28 designs with no image, owned media and approved local seed media.

```sh
node --test tests/Browser/BuilderAuthoredCatalogTest.mjs tests/Browser/BuilderHeroCatalogTest.mjs
node --test tests/Browser/BuilderSectionLibraryTest.mjs
node --test tests/Browser/BuilderProductAuthoringTest.mjs
```

The independent existing-ID originality audit conditionally qualified 18 named layouts, excluded 28 and held 8. The qualified 18 are counted once after integrated verification; all 33 generic composition curations still add zero unambiguous designs. Their improved sample copy remains useful.

The preceding 16-design batch covers three cards, four processes, four pricing sections, two facts, two forms and one FAQ. One duplicate centre-heading composition was rejected. New-ID rendering can be selected with `BUILDER_AUTHORED_IDS`; unknown IDs fail closed. CI continues to run the complete catalog.

The preceding illustrated batch adds eight designs: three heroes, three content readings and two galleries. It passes 666 actual hero renders, 198 focused content/gallery renders, five real editor workflows and seven pinned-media/release unit checks. Sticky galleries retain source order, whole-image access and a linear reduced-motion fallback. Ten existing full-resolution project WebPs are admitted by exact path and SHA; foreign, alias, query and upload paths remain excluded from library admission.

The preceding batch adds 20 designs: nine heroes, two features, two pricing sections and one each of facts, content, CTA, FAQ, form, gallery and testimonials. All 20 passed 756 real saved/checked renders across 320/768/1200 and three tones. Native keyboard search/insertion/Undo passed for every new ID; a twelve-category mixed-industry page passed the real saved iframe and checked image/form output. Focused hero runs reject unknown IDs; default CI still checks the entire library. Final visual review includes no-image, owned-image and approved illustration states, native gallery navigation, FAQ mixed states and a polished chapter-column continuation.

The preceding batch adds eight designs: three cards, a process, an illustrated content reading band, pricing shared-brief rail, sticky-question FAQ and optional-reply form. Full catalog reruns pass 4,356 structured and 1,152 hero renders; all eight new IDs pass keyboard insertion/Undo, a twelve-category mixed page and members-only preservation. Final review capped the optional enquiry-pocket image and rechecked its 54 saved/checked cases with direct size/contain assertions.

CI at `98e76670` exposed a 32 MiB PHP-output limit in the full hero fixture. The render suites now intern repeated actual style bytes and verify SHA256 on every reconstructed service document. Rendering assertions and buffer limits remain intact; styles and HTML are neither replaced nor synthesized. This reduces fixture transport without hiding catalog entries or narrowing CI.

The latest six designs add two heroes, an ordered planning cycle, an intersecting responsibility brief, nested scope notes and unequal context/detail gallery spreads. They pass 180 actual saved/checked renders across 320/768/1200 and three tones, native keyboard insertion/Undo and five editor workflows including a twelve-category mixed-industry saved iframe/checked release. The cycle additionally passes 24 long-copy/enlarged-text/count cases, rejects a seventh stage and retains native list semantics; actual wide/narrow geometry is asserted. The gallery has focused odd/single/tall-image and native final-image-access evidence. A reversed quotation-stack proposal was excluded from both source and count. Parent `c335385e` passed full hosted CI after the fixture-buffer repair.
