# Save an existing product without leaving the editor

The Store product editor progressively enhances **Save draft** for existing
products. Native creation and submission remain available when the enhancement
or browser APIs are unavailable. Stock management, quote preparation, checkout
and public delivery remain separate actions.

One save runs at a time while fields stay editable. The same guarded product and
audit transaction captures the canonical values and new revision. It returns its
receipt only after commit, bound to the request nonce, account/site/product
identity and previous revision. Unchanged submitted fields adopt canonical names,
SKUs, USD prices and other values; newer edits remain dirty. A newer photo also
keeps its caption when an older No photo save clears the submitted caption.

Validation rejection keeps entries for an explicit correction. A conflict,
access/session change, malformed or lost response, actual 30-second timeout or
history restoration pauses the tab. The editable fields and leave warning remain
while a fresh saved copy opens without an opener. There is no automatic retry,
rebase or second submission from the paused tab. Commit uncertainty can include
an already committed product, so comparison comes before another deliberate save.

The filtered product-list context stays available. A confirmed photo prefill
removes only its `photo` URL hint, so reloading does not repeat an already saved
selection. The quote shortcut follows acknowledged saved availability. Preview
and quote guidance explains that newer unsaved details are not included.

JSON responses are private and non-cacheable. Canonical product text stays out of
session storage, logs and public diagnostics. Existing actor/enrollment checks,
CSRF, site/product/revision locks, photo ownership, SKU checks and transactional
engine requirements remain enforced. The enhanced path also rechecks the current
session and expected website within the write transaction.

Automated evidence uses disposable SQLite/MariaDB data and actual loopback HTTP
with real authentication, sessions, uploads and Chromium. It covers retained
typing/photos, commit rejection and post-commit uncertainty, stale/conflicting
writes, response binding, timeout, history and native fallback. Four Light/Dark
phone/desktop captures are separate from screenshot inventory. Actual novice,
supported-device and screen-reader acceptance remains a separate release gate.
