# Shared website images

Open **Media** from the selected website's menu. Upload a JPG, PNG, GIF or WebP
of up to 2 MiB, optionally describe it, and search this website's image names and
descriptions. Results show 24 images at a time. Images are the same existing
`website_assets` collection used by Builder and Articles; no schema migration is
required for Media itself. The later [product photo integration](store-product-media.md)
uses additive migration061. Website image files remain public, as the upload screen explains.

Choose **Gallery** in the website’s Media screen to compare photos at the same
size. **Full** shows each image inside its frame. **Banner** (16:9), **Square**
(1:1) and **Portrait** (4:5) preview centered crops without changing the files
or their placement in any saved page. Open a photo for the original, or choose
its filename to jump to the matching card in **Details**. Search results and
image pages keep the selected view. The controls also work without JavaScript.
Editor choosers retain their existing selection controls.

In an article's Photo section, a Builder image/gallery block or Product photo,
the chooser opens the same website's library in another window. An image uploaded
there becomes available immediately. Choosing returns its reference and a usable
default description to the original editor while keeping the editor's other
unsaved fields. An existing description is retained. Longer legacy descriptions
require a shorter description in the editor rather than being silently truncated.
The original editor must stay open; blocked popups, a closed editor or a lost
connection produce an explanation. Selection does not save or publish anything.
Use the editor's explicit save and existing publication review afterward.

Without JavaScript, customers can upload and search normally. Save a current
editor draft before leaving, upload in Media, then reopen the article to find the
image in its Photo select. Builder URL fields can use the readonly **Image address**
under each available image. The legacy Builder upload POST delegates to the same
validated service and returns to the Builder Media link.

## Build a photo page

On an active Builder website, open **Media → Create a photo page** or choose
that option when starting a blank page with photos already in the library.
After **Upload photos**, you can also start with the confirmed batch in its
reviewed order. Finish the queue or remove unsent files first. Files already
in Media are reused and repeated receipts count once.

- Choose up to twelve images. Search and page through Media without losing
  the selection. Use the arrows to move a photo, or remove it from the page
  without deleting it from Media. Without JavaScript, choose **Add checked
  photos** to review and edit your selection.
- Name the page and optionally add an introduction. Compare an even grid,
  a wide lead photo, a storyboard or full, uncropped frames. Layout samples
  use the first few photos. Review actual crops in Builder.
- Add captions and alt text for this page. Leaving alt text empty keeps the
  library default. Captions and overrides stay with their photo as it moves.
- **Button after gallery** links to a page or section from the current website’s
  Builder link menu. Write a short label or use the destination title.
- **Open in Builder** prepares an editable heading, gallery and any chosen button. **Create page**
  saves a draft. Review and publish the saved site separately. Existing pages,
  visitor releases and descriptions in Media stay unchanged during preparation.

Keep the tab open until you save. The unsaved selection travels in the form,
never a shared URL. On each request the server checks the direct customer,
active service, enrollment, photo identities and availability. A missing file
requires an explicit review before continuing with the remaining selection.

## Photos from a camera

**Add an image**, **Upload photos** and the Builder gallery’s **Add photos → Upload**
can prepare large JPGs locally on supported devices. Choose 2,400 px for more
detail or 1,600 px for a smaller file. This is the maximum length of the longer
side. Photos keep their shape and are never enlarged. The original on the device
is untouched. The new file ends in `-web.jpg`. Check the copy and description
before choosing Upload. Preparing a copy sends no photo to the server.

For a group, **Prepare copies** processes only the large JPGs in order, one at
a time. Other files keep their original bytes. **Stop preparing** keeps finished
copies and leaves the rest on the device. Remove a copy and choose the original
again to try a different size. A gallery upload adds photos to the website’s
public Media library. Placing them on the page, saving and publishing are
separate actions.

The existing 2 MiB upload limit still applies to each file. Local preparation
accepts JPGs up to 16 MiB, 28 megapixels and 10,000 px per side. Very detailed
photos can still exceed the limit. Try the smaller setting or export a smaller
image first. Use that same manual option for other formats or when local
preparation is unavailable. A browser without JavaScript still uses the ordinary
single-file form.

## Authority and storage

`MediaController` is explicitly registered in the application resolver. List,
image and upload routes require a fresh active customer actor, the owned service
and website, the plan's existing Builder entitlement and explicit website
enrollment. Administrator and switched Support sessions receive no new grant.
POST requires the session's body CSRF token. An upload locks current actor and
website/plan authority inside its own transaction; a failed upload rechecks
authority before returning any private filenames.

Only real PHP multipart uploads are accepted. `finfo` and image header inspection
must agree on a supported raster MIME type and positive dimensions. Client MIME
and extension do not determine the stored extension. Original names and optional
descriptions are bounded UTF-8 metadata; descriptions retain the existing module's
255-byte budget, search its 120-byte budget. The stored filename is random. Each
service directory and image must be canonical and cannot be a symlink. A trusted
configured uploads-root symlink remains supported for shared release storage.

The upload refuses ambient transactions, silent PDO errors and nontransactional
participants. MySQL metadata probes retain table-definition locks before all nine
participant engines are checked. Current image sizes are compared with the locked
plan allowance; website locking serializes concurrent uploads. This accounts for
website images, not every custom-hosting file or a new platform-wide quota system.

A new image begins as an exclusively created private file. After bytes are flushed,
its asset, service event and audit reference are written in one SQL transaction.
A confirmed failure rolls back metadata and removes only the new file. A lost
commit acknowledgement preserves bytes that might already be referenced; the
screen asks the customer to check the latest library before retrying. There is no
automatic retry. Filesystem and SQL are not crash-atomic; power/process failure
can still leave an orphan for operational cleanup. This increment adds no deletion
or orphan-collection operation.

Private thumbnails reauthorize website and asset IDs, bound reads to 2 MiB and
verify their actual content again. Responses use the actual image MIME, `nosniff`,
same-origin policy and private/no-store headers. Restored Media history reloads to
refresh authority. Public upload paths retain their established public semantics.
The picker accepts messages only from its actual same-origin popup with matching
service and random request token, then acknowledges editor application. Editor
saves independently validate the website/asset binding; picker messages grant no
server authority. No local-storage draft or auto-publication is introduced.

## Verification

`MediaWorkspaceTest.mjs` starts actual loopback PHP HTTP servers, real sessions,
the production router and disposable owned databases. It covers native multipart
content checks, CSRF, stale actors/enrollment, same-owner and foreign-site isolation,
literal search, pagination, JavaScript-disabled upload, filesystem/SQL failures,
lost acknowledgement, article and enhanced Builder round trips, forged picker
messages, explicit draft save, safe storage failure and logout/history behavior.
Phone/wide and light/dark journeys use local approved image assets and local CSS.

Set `PLAYWRIGHT_MODULE`, `CHROMIUM_BIN` and `FORMS_BOOTSTRAP_CSS`, then run:

```sh
node --test tests/Browser/MediaWorkspaceTest.mjs
```

For native MariaDB coverage, also set `SITECRITTER_MEDIA_MYSQL=1`,
`MIGRATION_TEST_ALLOW_CREATE=1`, a loopback `MIGRATION_TEST_DSN` without a database,
and explicit `MIGRATION_TEST_USER`/`MIGRATION_TEST_PASSWORD`. The fixture creates
and drops only its own randomly named database. This mode additionally exercises
nontransactional table refusal, held actor revocation and two independent HTTP
workers competing for the last image-storage slot. Never point it at application
credentials or a deployed database. Both CI PHP/MariaDB lanes run this mode.
`MEDIA_SCREENSHOT_DIR` optionally retains actual browser screenshots in an existing
directory. Screenshot inventory treats the authenticated binary preview route as
an explicit image handler; the library and unavailable screens remain HTML inputs.

These checks do not establish human novice, screen-reader, physical-device,
cross-browser or real-client acceptance. Product photos now use this library;
public Store presentation, unified profiles, staff
roles and the Foundation card's other requirements remain separate unfinished work.
