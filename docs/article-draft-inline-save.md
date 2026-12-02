# Saving an existing article without leaving the editor

The existing article editor progressively enhances **Save draft**. Creation and
native form submission remain available when the enhancement or browser APIs are
unavailable. Saving never publishes an article, changes a publication plan or
updates a selected release.

The editor sends one request at a time while fields remain editable. A successful
receipt contains the canonical fields and revision captured by the same write
transaction, returned only after commit. It is bound to the request nonce,
account/customer/site/article identity and previous revision. Unchanged submitted
fields adopt canonical values; newer typing and photo selections stay untouched
and dirty until a subsequent explicit save. No automatic retries or revision
rebasing occur. Values restored or edited before the deferred script loads are
compared with native control defaults.

Validation rejection keeps the entries and permits an explicit correction. A
conflict, session/scope change, malformed or lost acknowledgement, actual
30-second timeout or history restoration pauses the tab. Its fields and leave
warning remain available while a separate saved copy opens without an opener.
The old tab cannot submit again. The saved-version list is identified as the
loaded snapshot; separate previews open saved data. Topic-preview links follow
the acknowledged saved topic, not a newer unsaved choice.

JSON responses are private and non-cacheable. They contain private canonical
article text and must not be logged, persisted to session storage or placed in
public diagnostic artifacts. Database failures return generic messages. The
existing customer/enrollment policy, CSRF checks, actor lock and immutable
revision/audit transaction remain enforced. The inline route also refreshes the
session identity under the write transaction and compares the loaded website.

Automated evidence uses disposable SQLite/MariaDB fixtures and Chromium, including
commit rejection, access changes, conflicts, retained newer values, response
binding, actual timeout, history and native fallback. Four phone/desktop
Light/Dark captures are separate from screenshot inventory. These checks do not
replace actual novice, supported-device or screen-reader acceptance.
