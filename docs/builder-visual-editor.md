# Visual page editor

Open **Edit** from Builder or **Content** from the page form. The editor shows the
page beside **Block settings**. On a narrow phone the settings dock below the
page. The back arrow returns to the full page form with your edits intact.

## Build a page

1. Choose **Add block**, search by task or browse a category. With a block
   selected, choose **Before** or **After**. Search also accepts **Arrow Down**
   to reach the results and **Enter** to insert a focused block.
2. Select a heading or paragraph to edit its text on the page. Enter applies a
   heading or starts another line in a paragraph. Tab applies the text.
   Escape cancels the current text edit.
3. Use **Content** for structured items, links, images and form fields.
   Move, duplicate or remove an individual question, fact, card, step, quote
   or package inside its block. Edit the copy independently of the original.
   Selecting an image on the page opens its controls. Pick a thumbnail or
   choose an upload from the list. Larger collections include search and
   paging. Check the image description after replacing a photo.
4. Open **Design** from the toolbar on the selected section or from the
   settings panel. The toolbar also lets you add a block before this one or
   duplicate it. The **+** at the bottom opens the picker for the next position.
   The selected block menu also reaches incomplete and draft-only blocks.
5. Drag the numbered handle to a placement line. Escape cancels the move.
   With fewer than two rendered blocks there is no drag target. The inspector
   arrows and **Layers** can still move hidden or incomplete blocks. In the
   unfiltered layer list use **Alt + ↑** or **Alt + ↓** on a block.
6. Choose **Page setup** for the title, address, site menu, accent and search
   listing. Change an established homepage from Builder’s homepage workflow.
   Use **Pages** to find another page or start a new one. While edits are
   pending, other pages open in a new tab.

## Edit an item or photo

For cards, questions, packages, steps, quotes and facts, use the selector in
**Content** or the arrows beside it to switch items. Only the selected item's
fields appear. Selecting an item brings its outline into view on the page.
An incomplete item can still be edited in the panel while it has no public
output. Duplicate, move or remove it using the controls above its fields.

Select a gallery photo on the page or use **←** and **→** on a thumbnail.
Use **Alt + ←** or **Alt + →** to move the photo with its caption, description
and focus point. **Replace** keeps its position and clears those settings.
Captions are visible below the photo. Under **Accessibility**, keep the library
description, write one for this placement or explicitly mark it decorative.

For supported local images, open **Image focus** and choose the part of the
photo to keep in view when a layout crops it. Click, drag, or use the arrow
keys. Hold **Shift** for smaller steps. Reset to use the layout's default.

## Adjust a section’s appearance

Choose **Standard** to use the layout’s spacing or choose **Compact** or
**Roomy** to override it. For finer control, use **Top** and **Bottom**.
**Auto** follows the preset. The chain button links the sliders for the next
adjustment. Each drag previews the spacing on the page and commits one
undoable change when released.

The displayed sizes are for a 1200 px canvas at the default text size. A
custom 80 px edge scales to 40 px on a phone. Selecting any preset again
clears both custom values. The full page form also has separate top and
bottom controls under **Block settings**.

To match two blocks, choose **Copy style**, select another block and choose
**Paste style**. Only background, spacing and page-load animation transfer.
The destination keeps its layout, copy, photos and text styles. The copied
style lasts until the visual editor closes.

## Try a different layout

1. Select the block, then open **Design → Browse layouts**. The list contains
   layouts for that kind of block. Search by task or title and use **Arrow
   Down** to reach the results.
2. Choose a layout to preview it with your current text, links and photos in
   context. Check desktop, tablet and phone widths. Toggle **Original** to
   compare with the current layout. This step leaves the draft untouched.
3. Return to the candidate and choose **Use layout** to apply it. **Undo**
   restores the previous design. **Cancel** or **Escape** closes the browser
   without applying anything. Save the draft separately when ready.

## Preview, save and publish

| Action | What you see | What changes |
| --- | --- | --- |
| Preview page | Current edits in the saved site theme with the page header and available navigation | No save. Forms and links are inactive. |
| Create page or Save draft | The draft returned by the server | Creates a page or saves a revision. Check the save status before leaving. |
| Saved preview | The saved revision | No save. Newer local edits stay in the editor. |
| Publish checked release | The reviewed selection of saved pages and assets | Changes the visitor site only after approval. |

The whole-page preview is an author view. It skips draft-only blocks and
unrenderable sections. Other menu entries come from saved pages. Private
pages are excluded from the surrounding menu. Test member access separately.
The saved preview embedded in the editor also keeps linked external images
from loading automatically. Open the standalone saved preview to check those
images. Previewing never submits an inquiry.

## Local regression checks

Use the repository’s PHP test environment, a local Chromium executable,
Playwright Core and a local Bootstrap stylesheet. Set `CHROMIUM_BIN`,
`PLAYWRIGHT_MODULE` and `FORMS_BOOTSTRAP_CSS` to their respective local paths.

```sh
php bin/test.php
node --test tests/Browser/BuilderAuthoringReleaseTest.mjs
node --test tests/Browser/BuilderSectionLibraryTest.mjs
```

The regular browser suite includes a sample from every authored block family.
Run the full catalog geometry check after changing section spacing or the
on-page controls.

```sh
BUILDER_CANVAS_MATRIX=full node --test --test-name-pattern='Canvas geometry' tests/Browser/BuilderAuthoringReleaseTest.mjs
```

It reads the picker’s real catalog and checks both non-default spacing presets
at 320, 768 and 1200 px. It also checks the toolbar and insertion target with
standard and zero edge padding, including a desktop canvas scaled to phone width.

The browser fixtures handle requests locally. Check selection after undo,
pending edits during save or drag, phone and tablet layouts, and the distinction
between an unsaved preview, saved revision and checked visitor output. The page
form owns serialization. The preview endpoint returns a private, non-cacheable
document and never writes a revision.
