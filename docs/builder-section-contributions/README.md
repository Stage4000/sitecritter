# Shared editable block catalog

The candidate contains 146 verified distinct designs: 39 authored compositions, 14 heroes, 75 other typed sections and 18 qualified existing layouts. The exact stable-ID inventory is `verified-catalog.json`. 854 remain to reach1,000. Runtime variants and unresolved layouts are available where backward compatibility requires them but do not increase this count.

All categories share the Add block picker. Generic catalog registration, source replacement by stable ID, pinned local-media admission and immutable release capture are now integrated. The JavaScript cache token changes so browsers load the new registration. Existing filters, paging, placement, history, typography and motion remain in place.

The two earlier `*-handoff.patch` files are historical evidence and must not be reapplied to this integrated source. No deploy or merge is implied.

Checks use actual typed parsing, disposable SQLite saves, saved editor previews, native keyboard search/insertion/Undo and immutable checked output at 320/768/1200. The catalog render suite covers media ownership, real image bytes, full copy, contrast, focus, forms and native scrolling. The hero suite covers all 14 designs with and without owned media.

```sh
node --test tests/Browser/BuilderAuthoredCatalogTest.mjs tests/Browser/BuilderHeroCatalogTest.mjs
node --test tests/Browser/BuilderSectionLibraryTest.mjs
node --test tests/Browser/BuilderProductAuthoringTest.mjs
```

The independent existing-ID originality audit conditionally qualified 18 named layouts, excluded 28 and held 8. The qualified 18 are counted once after integrated verification; all 33 generic composition curations still add zero unambiguous designs. Their improved sample copy remains useful.

The latest 16-design batch covers three cards, four processes, four pricing sections, two facts, two forms and one FAQ. One duplicate centre-heading composition was rejected. New-ID rendering can be selected with `BUILDER_AUTHORED_IDS`; unknown IDs fail closed. CI continues to run the complete catalog.
