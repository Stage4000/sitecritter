# Blog photos on managed releases

Blog review and selection copy the approved article photo into an immutable
checked release. They read the asset belonging to the selected website, rather
than accepting a path or URL from the request.

Managed server releases configure `paths.uploads` through
`release/public/uploads -> shared/uploads`. The former reader required the full
configured path to equal its canonical path, so it rejected a valid image when
the upload root was a managed link. This stopped photo-backed release review,
immediate selection and approval of scheduled releases. A due schedule also
rebuilds its approved candidate and uses the same reader. Existing selected
release delivery and rollback already read their saved immutable bytes.

The reader now resolves the trusted application-configured root once, admits a
regular owned `service-ID/filename` descendant, and binds its identity across a
bounded descriptor read. It compares device, inode, mode, size and modification
metadata before opening, on the opened descriptor and after reading. Root and
service-directory identities and the configured root's resolved destination
must also remain stable. Service-directory and image-file links are rejected.
An unreadable, replaced, oversized, malformed or wrongly scoped photo refuses
the candidate; it never falls back to another tenant, a remote URL or a mutable
public upload reference.

The existing two-MiB limit, PNG/JPEG/GIF/WebP MIME checks, asset binding and
content-addressed `/blog/media/HASH.ext` output stay intact. The `validImage`
contract shared with Store is unchanged. This repair adds no schema, route,
publication capability, native runtime activation or server configuration.
Ordinary authenticated draft preview uses its existing media path independently.

Regression coverage uses disposable files and databases. The shared checked
publication fixture has an optional managed-layout mode; its default topology
and operations remain available to existing tests. Direct reader tests include
actual PHP subprocess replacement at the open/read boundaries, while service
and browser tests exercise approved photo selection, scheduling, stale-source
recovery and immutable delivery/rollback. The browser fixture serves actual
synthetic approved image bytes and records the real controller's redirect
response separately from its browser transport.

Run the new direct and publication groups through `php bin/test.php`. With the
repository's documented local Chromium/Playwright and Bootstrap environment,
run `node --test tests/Browser/BlogManagedPhotoReviewTest.mjs`; both standard and
compatibility browser lanes include it. Synthetic publication checks do not
establish native hosting, provider delivery or human usability acceptance.
