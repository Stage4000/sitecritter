# Same-origin Builder font acquisition

The import command is an operator-only build step, not a web route:

```sh
stage="$(mktemp -d)"
python3 bin/install-builder-google-font.py inter "$stage"
python3 bin/install-builder-google-font.py abel "$stage"
```

The [official Google Fonts repository](https://github.com/google/fonts) is
pinned by full commit. A catalog ID is authorized by the checked-in catalog;
the expected upstream family name and license must match its metadata. Only
top-level TrueType faces and the corresponding OFL, Apache, or UFL notice are
acquired. The tool verifies the Git blob identity and uses the verified original
bytes unchanged (no subsetting, recompression, or font renaming). Each file's
full SHA-256 and byte size are recorded. There is no request from a customer
browser to Google. If the catalog and pinned repository do not agree, or a
family exceeds the validation limits, installation fails closed. The catalog
may display such a family, but it is not yet installed or publishable.

## Release contract

- Save stable catalog IDs in Builder settings and block/text styles. Do not
  save user-supplied URLs, CSS, license values, paths, or display names as
  authoritative identities.
- The staging result is an inventory, not permission to publish every face.
  A future manifest consumer must validate the requested face style and weight
  (including the actual variable axis range), filename, size, and SHA-256.
  Missing/unsupported faces need an explicit fallback; do not guess axis
  ranges from filenames.
- Stage the selected, verified assets **and the original license notice**
  into the same-origin checked release alongside other immutable assets.
  Include their digests in the release candidate and its race/review checks.
  CSS uses only a Builder-generated family alias and release-local URLs;
  use `font-display: swap` and retain system fallback stacks. Do not read
  mutable staging storage from a public release. The original font files
  and notice must remain available together when serving/replaying an older
  checked release.
- Keep the installer out of HTTP request paths. Install on demand or in a
  deliberate operator-managed batch. An unavailable font must never make
  preview unreadable or silently contact Google. Do not install every catalog
  family on each deployment.

The catalog remains searchable independently of acquisition. This first command
stages original TrueType files for inspection. For Builder preview and checked
publication, use the verified WOFF2 packages and the activation steps below.
A catalog listing does not mean the family is installed.

## Optional full-coverage WOFF2 packages

Use a disposable virtual environment (Python 3.12, Linux x86_64 for the
checked wheel hashes). No system-wide package installation is required:

```sh
env="$(mktemp -d)"
python3.12 -m venv "$env"
"$env/bin/python" -m pip install --only-binary=:all: --require-hashes \
  -r bin/builder-google-font-woff2-requirements.txt
"$env/bin/python" bin/install-builder-google-font.py --woff2 inter "$stage"
```

Use a fresh staging directory rather than overwriting the original package.
The original license notice is included unchanged, and font family/name
tables are not edited. Conversion is to WOFF2 without subsetting. The
installer compares the decoded font table inventory, glyph order, character
mapping, default outlines and horizontal advances with the source. This
does not replace font-specific license review if a later step changes
glyphs, naming, or other font data.

Manifest version 2 records the stable family ID, exact source pin,
license filename/provenance/hash and optional transform. Each face has its
upstream filename, source SHA-256, output filename/format/hash/byte size.
WOFF2 faces also declare `css_style` and bounded `weight_min`/`weight_max`,
plus source variable axis triples (min/default/max). The checked release
should accept only a supported manifest version and use verified WOFF2
face metadata, not the upstream filename, to generate CSS. Uncompressed
TTF staging remains supported, but lacks the optional CSS descriptors.

## Applying installed fonts to reusable text styles

This default-off path is limited to one website with an existing checked-release
binding. Use operator configuration only: `BUILDER_GOOGLE_FONTS_ROOT` is the
canonical, non-web package directory and `BUILDER_GOOGLE_FONTS_WEBSITE` is the
bound website ID. Leave both unset to disable new selections. Do not change
production configuration just to test the pilot.

After installing packages with the pinned WOFF2 tool, run
`php bin/index-builder-google-fonts.php PRIVATE_PACKAGE_ROOT` against the same
directory. The command verifies packages offline and atomically replaces
`installed-fonts-v1.json`. Run it again after adding or removing packages.
The web app reads only this small metadata index to show assignable families.
The index alone cannot authorize a save: each newly selected package is verified
again; choosing from a stale index cannot save a missing or invalid file.

Open the shared searchable catalog from one of the five reusable text styles.
The picker shows the entire catalog and only offers **Use** for listed installed
families. It places a single selection into the active style without saving
the form. A heading and a paragraph can use different styles without changing
their markup. If JavaScript is unavailable, saved choices and device fonts
remain usable in the native settings form.

The authenticated saved preview only serves content-addressed WOFF2 files
referenced by that page and checks customer, site, page and preview-state access.
Checked releases freeze font bytes and license notices. Removing an installed
package cannot change an already published release; new publishing fails for
any unavailable family actually used on a page. A private preview using a
fallback explains it.

Browsable does not mean installed. Each used installed family still contributes
all verified faces, not just the exact face fetched by a browser. The existing
checked-release size limits remain unchanged. The protected site must be tested
with its own verified inventory before enabling customer rollout.

## Batch staging from a local mirror

The optional offline batch command avoids an HTTP API request per family. Use a
fully fetched, operator-owned Google Fonts mirror with the exact commit pinned
in the installer. Provision space for the upstream snapshot and staged binaries;
a shallow fetch without blob filtering avoids unrelated history, but still
downloads the full snapshot. Do not use this as a deployment hook.

```sh
# A separate acquisition step; not needed when the exact mirror already exists.
git init --bare "$private_mirror"
git -C "$private_mirror" fetch --no-tags --depth=1 \
  https://github.com/google/fonts.git 4662aa00aa3cbe69de11428b65ead922c2ab9683

# Use the same isolated WOFF2 dependencies as the single-family command.
"$env/bin/python" bin/stage-builder-google-font-catalog.py \
  "$private_mirror" "$stage" --jobs 2 --family abel --family inter
php bin/index-builder-google-fonts.php "$stage"
```

Omit the family filters to stage the whole catalog. Staging requires all
selected font and license blobs to exist locally; it cannot fetch missing blobs,
replace existing packages, index a live site, or enable the pilot. Each family
gets its own result, and the batch exits nonzero if any could not be staged.
An existing package is skipped, not assumed valid. Existing and new packages
must both pass the separate release-index verification. Families with license
notices pinned in separate upstream repositories can still use the individual
installer, and families exceeding release asset limits stay unavailable.
