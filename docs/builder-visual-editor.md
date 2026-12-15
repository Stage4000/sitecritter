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
4. Use **Design** for the block’s background, spacing, layout and text styles.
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
fields appear. Duplicate, move or remove it using the controls above its fields.

Select a gallery photo on the page or use **←** and **→** on a thumbnail.
Use **Alt + ←** or **Alt + →** to move the photo with its caption, description
and focus point. **Replace** keeps its position and clears those settings.
Captions are visible below the photo. Under **Accessibility**, keep the library
description, write one for this placement or explicitly mark it decorative.

For supported local images, open **Image focus** and choose the part of the
photo to keep in view when a layout crops it. Click, drag, or use the arrow
keys. Hold **Shift** for smaller steps. Reset to use the layout's default.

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
External images may be hidden. Previewing never submits an inquiry.

## Local regression checks

Use the repository’s PHP test environment, a local Chromium executable,
Playwright Core and a local Bootstrap stylesheet. Set `CHROMIUM_BIN`,
`PLAYWRIGHT_MODULE` and `FORMS_BOOTSTRAP_CSS` to their respective local paths.

```sh
php bin/test.php
node --test tests/Browser/BuilderAuthoringReleaseTest.mjs
node --test tests/Browser/BuilderSectionLibraryTest.mjs
```

The browser fixtures handle requests locally. Check selection after undo,
pending edits during save or drag, phone and tablet layouts, and the distinction
between an unsaved preview, saved revision and checked visitor output. The page
form owns serialization. The preview endpoint returns a private, non-cacheable
document and never writes a revision.
