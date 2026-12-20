# Builder authoring, blocks and imagery

## Find and inspect a saved page

Open **Website Builder → Pages**. Search by title or slug, then narrow the results by quality, section type or unpublished changes. On a small screen, **Filters** opens the extra controls and shows how many are active. Sorting by recent updates, title or unpublished changes only changes your view. The website menu and the selected release stay in place.

**Cards** starts with a lightweight outline. **List** shows the same information in rows. Choose **Previews** to see up to four saved drafts at a time. Switch between desktop, tablet and phone to compare layouts. Select an image to scroll through the page, change the preview width or browse other matching drafts. Press Escape to return to the same card. **Edit** opens the selected page directly.

The grid requests each saved revision in an isolated visitor preview. External images stay hidden. Protected pages and pages without a readable, visible outline keep their individual actions. If loading fails, try the affected card again. If someone saved a newer revision, save any pending site settings before refreshing Builder. A preview never publishes a page.

## Edit a page

For existing pages, Edit opens the [visual editor](builder-visual-editor.md) when available. The full page form keeps page identity and address, content, saved preview and release review in order. A blank page has no checked-quality score. Existing-page checks describe the revision loaded into the editor, and a refresh link opens the latest saved copy. Saving a draft never selects a release.

The full form’s block list keeps one block open at a time. Native summaries make the stack easier to scan. The outline, duplicate, reorder, undo, image chooser and keyboard controls remain available. The server-rendered editor continues to work without JavaScript. The Builder overview separates the primary Create page action from review tools, and release review leads with the destination, selection and included saved revisions. Redirect editing and previous releases are secondary native disclosures. Warnings, errors and deliberate confirmation remain visible.

## Three new structured blocks

The existing eight types and eleven starter presets remain supported. Stack version stays 2, with up to 30 blocks. Each new structured block allows up to six entries:

| Type | Author controls | Required pair |
| --- | --- | --- |
| Service cards (`cards`) | Heading, description, optional image and description, optional action label/address | Entry heading and body |
| Process steps (`process`) | Heading and description for each ordered step | Step heading and body |
| Testimonials (`testimonials`) | Authored quotation, name, optional role and portrait/description | Quotation and name |

Incomplete entries remain in the owner's draft, receive actionable quality warnings and are omitted from the visitor page. Empty sections do not fabricate content. Text is escaped, images and links use the existing owned-file/address policies, and generated examples do not invent customer endorsements. Existing protected-page restrictions also apply to nested card actions and testimonial portraits; text-only process steps are allowed.

Card/step headings allow 240 characters and bodies/quotations 4,000. Testimonial names allow 160 characters, roles 240, image descriptions 400, and action labels 120. New blocks use ordinary rendered `a` and `img` elements, so the existing checked link and immutable image pipeline sees their nested content.

## Photos in checked releases

The safe image reader accepts the operator-managed `uploads` link to shared storage while retaining canonical descendant, file type, size, descriptor and path-identity checks. Direct and managed-root copies of the same owned file produce the same checked artifact. Changed or replaced images invalidate the checked review. Selecting a release snapshots the reviewed bytes, which stay immutable if the source upload is later removed. Root, directory and leaf substitution tests exercise the reader's checks around opening and reading.

## SiteCritter scenes

Three new illustrations use the existing mascot as the reference: designing a page, organizing photos and reviewing a release. These decorate SiteCritter's own empty Builder/media and review screens. Essential instructions and actions remain usable when an image fails. They are not injected into customer-owned public pages or used as publication/health status. All three delivery assets together are 140,924 bytes. [The asset paths, exact prompts, generation mode and digests](sitecritter-scene-provenance.json) are recorded alongside the [brand specification](sitecritter-brand-spec.md).

## Verification boundary

Actual routed disposable fixtures cover new-block editing, retained validation failures, nested image selection, save, saved preview, checked review, explicit release selection, visitor GET/HEAD, immutable photos and rollback. They also cover changed roles, tenant/site boundaries, stale sources, CSRF, image failure, keyboard use, enlarged text, light/dark and the server-rendered path. These checks establish those fixture behaviors; they do not establish human novice acceptance, a screen-reader review, external provider behavior or activation of a customer domain. The broader platform design pass remains ongoing.
