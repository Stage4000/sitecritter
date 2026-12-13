# Builder gallery previews

The gallery uses bundled samples. A preview is not a new catalog entry. Favorites, history, page content, publication and the catalog count still use the original block.

## Refresh the gallery

Use the same PHP, Chromium, Playwright and local Bootstrap fixture as the Builder browser tests. Run these commands at the repository root. Set `PLAYWRIGHT_MODULE` and `CHROMIUM_BIN` if the suite needs nondefault paths. Set `FORMS_BOOTSTRAP_CSS` to the local Bootstrap 5.3.3 stylesheet for the browser tests.

```sh
node tests/Browser/build-block-previews.mjs --write
php bin/test.php
BUILDER_VERIFY_ALL_PREVIEWS=1 node --test tests/Browser/BuilderProductAuthoringTest.mjs
node --test tests/Browser/BuilderSectionLibraryTest.mjs
```

Without `--write`, the generator renders and validates in scratch space without replacing any files. Use the same browser and fonts to avoid unrelated raster changes. Review the WebP and JSON changes together, including any obsolete trailing sheets when the catalog shrinks. Rerun after changing shared renderer styles as well as after changing samples.

## What is checked

- The generator parses and renders each authored block through the section renderer on a synthetic site. It verifies the layout ID and permits only bundled demo images. It packs up to 48 screenshots per sheet at 384 × 240 pixels per tile.
- The gallery matches a stable layout ID and the SHA-256 of the sample content. Unknown or changed samples and unavailable images keep a structural diagram. The sheet digest versions the local request. No preview metadata enters a draft.
- The full picker test walks the actual paginated results at 320, 768 and 1200 pixels wide. It checks the position and name of every mapped tile, refuses duplicates or overflow, and confirms browsing sends no form submissions. A tall viewport lets it check a whole results page at once. Separate tests at regular viewport heights cover lazy loading, keyboard navigation, insertion, saving and failure states.
- The larger preview uses only the requested catalog ID and the signed-in customer's saved site settings. Unsaved changes are excluded. It is available to direct customers with Builder access. It never accepts posted block data or writes a page.
