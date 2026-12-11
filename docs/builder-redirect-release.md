# Builder redirect release candidate

`BuilderService::buildWebsiteRelease()` builds a release from the selected
website’s saved Builder pages. It requires an explicit canonical HTTPS origin
from its caller. The current caller is a disposable test fixture. Origin syntax
validation does not verify ownership or an installed HTTPS configuration.

The artifact carries the website, service, and customer IDs, each page and its
exact saved revision, and a manifest of the generated files. The generated HTML
preserves the saved page text, metadata, theme and navigation. Each page has a
canonical URL and appears in `sitemap.xml`. Redirect rules share the Builder
review validator. Rules that collide with existing pages, generated directories,
or managed paths are refused. Missing destinations, loops and long chains also
block the release. Accepted chains point directly to the canonical destination.
A members-only page or an unverifiable revision blocks the whole release.

The release ID is the SHA-256 of the manifest bytes. The manifest records the
size and SHA-256 of each generated file. Repeated builds with the same saved
pages and equivalent redirect rules produce the same ID and bytes.

The rootless Apache rehearsal verifies each artifact against its own synthetic
site and origin before selecting it. It exercises the previous and next redirect
destinations, a refused selection, and a return to the previous verified release.
The redirect responder runs after request admission. The test checks the exact
308 response and confirms held or wrong-host requests get no redirect location.

Owner activation, verified public origin binding, and production rollback remain
separate. The candidate contains generated page files, sitemap and redirects.
It does not capture uploaded asset bytes or change the existing Builder publish
path.

Among the pages included in the release, exactly one must be marked as the
homepage and it must have the root address `/`. If the saved address and homepage marker
disagree, review stops before rendering a new release. The selected release
and its public files are unchanged. Choose the intended homepage in Builder
and start a fresh review.
