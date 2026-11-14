# Repeatable system and builder screenshot coverage

The capture runner writes browser screenshots, a Markdown index and a JSON
manifest in a new output directory. The manifest identifies the exact source
revision and records the SHA-256 of each screenshot.

The test inventories the real GET/POST registry in `bootstrap/app.php`, every
non-layout PHP view, and every starter in `TemplateService::seedDefaults()`.
This catalog covers 21 GET routes, 20 non-layout views, and ten starters with
30 pages. The 52 PHP-rendered screens include the 21 route screens, the 404 view
and all 30 starter pages. A successful browser run produces 104 PNGs. The report
lists all 43 POST actions as excluded. The catalog covers the default view states
and seeded starters.

`render-screenshot-fixtures.php` uses disposable synthetic SQLite rows and the
actual PHP views and builder seed/apply/preview implementation. The public,
customer and administrator roles are injected view contexts, **not authenticated
login/controller acceptance**. No environment file, live DB, form submission,
registrar operation, hosting activation or real customer data is used.

CI runs inventory regressions, renders all inputs and validates hashes/coverage.
It retains HTML, `manifest.json` and `coverage.json` for14 days as
`synthetic-screenshot-inputs-<commit>`. This is an input artifact, not a screenshot
suite pass. Missing routes/views/templates/pages, duplicate identities, foreign
template names, malformed paths and changed HTML hashes cause failure.
Direct `router()` discovery tolerates whitespace, line breaks, method case,
comments around the router invocation and either literal quote style. Within
these direct calls, unsupported/computed/interpolated/escaped route declarations
and duplicate method/path pairs fail closed rather than reducing coverage. This
is a bounded static registry, not a PHP parser: dynamic router access, aliases,
indirect registration or registrations moved to other files require an explicit
inventory update. Keep the bootstrap declarations direct and static.

The coverage report records exact revision, source hashes, timestamp, exclusions,
errors, expected captures and **capture_stage=unrun**.

## Reproduce inventory without a browser

Requires existing PHP8.2/PDO SQLite and Node. Use a fresh owned empty directory:

```sh
node --test tests/Browser/ScreenshotInventoryTest.mjs tests/Browser/ScreenshotCoverageCheckTest.mjs
mkdir "$SCREENSHOT_FIXTURE_DIR"
php tests/Browser/render-screenshot-fixtures.php "$SCREENSHOT_FIXTURE_DIR"
node tests/Browser/ScreenshotCoverageCheck.mjs
```

Set `SCREENSHOT_SOURCE_REVISION` to the exact40-character source/base commit;
input hashes distinguish a working tree from that revision. Never reuse an old
fixture directory or silently approve a visual baseline.

## Capture the desktop and mobile screenshots

`ScreenshotCapture.mjs` is the repeatable capture runner. It requires an already
permitted Chromium/Playwright installation and the exact application Bootstrap5.3.3
stylesheet locally. Set `PLAYWRIGHT_MODULE`, `CHROMIUM_BIN`,
`SCREENSHOT_BOOTSTRAP_CSS`, `SCREENSHOT_FIXTURE_DIR`, `SCREENSHOT_SOURCE_REVISION`
and a new `SCREENSHOT_OUTPUT_DIR`, then run:

```sh
node tests/Browser/ScreenshotCapture.mjs
```

It captures1440×1000 desktop and390×844 mobile images, locally fulfills fixture
and exact CSS requests, refuses unexpected requests, waits for fonts/images,
disables animation and records page/console/missing-asset/blank-load failures.
The generated index records route/template/page, viewport, revision, timestamp,
input and PNG hashes; launch/session/cleanup failures are recorded as failures,
never capture passes. CSS, configuration and module-import preflight errors stop
before the capture report exists; retain their nonzero command output as evidence.
Screenshots require visual review and do not prove functionality.

Use `dist/css/bootstrap.min.css` from the Bootstrap `5.3.3` package for
`SCREENSHOT_BOOTSTRAP_CSS`. The browser receives that file locally. Use the
capture manifest to verify the screenshot count and hashes after the run.
