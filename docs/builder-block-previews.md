# Builder gallery previews

The gallery uses bundled samples. A preview is not a new catalog entry. Favorites, history, page content, publication and the catalog count still use the original block.

## Find content tools

In the visual editor, search **Add block** for **blog**, **inbox**, **store**,
**forum** or **paid access**. With no other filters selected, available tools
open in a separate tab, keeping your design in place. The down arrow still
selects a matching block first. If there are no blocks, it moves to the tool.
Opening a tool does not add a section, save a draft or publish anything.

## Browse full-size samples

Open **Add block** and narrow the results by search, category, industry or goal.
Choose **Preview** (the eye). Use the previous and next buttons or the left
and right arrow keys to browse matching samples across result pages. The
counter includes only designs with a full preview. **Phone width** stays on
when moving between designs on a wide screen. On small screens, use
**Layout details** for the description of the current block.

The star updates Favorites. While browsing Favorites, removing a design
shows the next available one or returns to the empty list. Close the preview
to return to the last design you viewed. **Add to draft** inserts it at
the chosen position. In **Select multiple** mode, the action instead adds
or removes a choice from the group. In the visual editor you can also open
**Try on page** from an eligible sample before inserting it.

If a sample fails to load, use **Retry preview** or browse another design.
Browsing never saves a page or changes its content.

## Compare blocks on your page

In the visual editor, open **Add block**. The eye opens the sample on its own. **Try on page** shows a compatible design with the current draft, including unsaved edits. Use **Position** to see it at the beginning or after any block. On a small screen, **Browse** switches between the results and the preview.

- Use **Compare** to keep A while you try another design as B. Select a pane or its A or B button. **End comparison** keeps the active preview.
- Choose **Edit text** to see your own heading and other opening text. Try another layout of the same type to compare it with the same words. For example, editing a hero heading affects both hero previews, leaving gallery titles alone. **Restore** returns one field to its sample. **Restore samples** resets the current type. **Done** or Escape returns to the preview. Leaving the comparison without adding a block discards your edits.
- If the sample uses `/contact/`, check **Button link**. Pick a saved page, saved section or enabled contact form. The choice applies to the indicated number of sample buttons on that design only. You can edit individual links in Content after insertion.
- Search inside the comparison without changing the main picker. Arrow Down enters the results. Arrow keys move between designs, Page Up and Page Down move between groups, and Enter tries the focused design. Escape returns to the picker.
- **Add block** inserts the selected design as one editable block. Undo removes it in one step. Saving and publishing still require their own actions.

The comparison sends a proposed block stack to the existing canvas renderer. It never saves the proposal. Each side has its own sandboxed preview. Only the selected, verified proposal can be added. Changing a device width or switching between loaded panes reuses the preview.

## Refresh the gallery

Use the same PHP, Chromium, Playwright and local Bootstrap fixture as the Builder browser tests. Run these commands at the repository root. Set `PLAYWRIGHT_MODULE` and `CHROMIUM_BIN` if the suite needs nondefault paths. Set `FORMS_BOOTSTRAP_CSS` to the local Bootstrap 5.3.3 stylesheet for the browser tests.

```sh
node tests/Browser/build-block-previews.mjs --write
php bin/test.php
BUILDER_VERIFY_ALL_PREVIEWS=1 node --test tests/Browser/BuilderProductAuthoringTest.mjs
BUILDER_VERIFY_ALL_PREVIEWS=1 node --test --test-name-pattern="^Try on page" tests/Browser/BuilderAuthoringReleaseTest.mjs
node --test tests/Browser/BuilderSectionLibraryTest.mjs
```

Without `--write`, the generator renders and validates in scratch space without replacing any files. Use the same browser and fonts to avoid unrelated raster changes. Review the WebP and JSON changes together, including any obsolete trailing sheets when the catalog shrinks. Rerun after changing shared renderer styles as well as after changing samples.

## What is checked

- The generator parses and renders each authored block through the section renderer on a synthetic site. It verifies the layout ID and permits only bundled demo images. It packs up to 48 screenshots per sheet at 384 × 240 pixels per tile.
- The gallery matches a stable layout ID and the SHA-256 of the sample content. Unknown or changed samples and unavailable images keep a structural diagram. The sheet digest versions the local request. No preview metadata enters a draft.
- The full picker test walks the actual paginated results at 320, 768 and 1200 pixels wide. It checks the position and name of every mapped tile, refuses duplicates or overflow, and confirms browsing sends no form submissions. A tall viewport lets it check a whole results page at once. Separate tests at regular viewport heights cover lazy loading, keyboard navigation, insertion, saving and failure states.
- The on-page test visits the compatible catalog in a draft. It checks each unique ID and title at 320, 768 and 1200 pixels, verifies the proposed block is visible without horizontal overflow and confirms cancellation leaves the draft untouched.
- The standalone preview uses only the requested catalog ID and the signed-in customer's saved site settings. Unsaved changes are excluded. It is available to direct customers with Builder access. It never accepts posted block data or writes a page.
