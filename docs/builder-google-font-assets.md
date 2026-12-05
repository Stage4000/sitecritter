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

The catalog remains searchable independently of acquisition. This foundation
does not claim all families are installed or implement the publication
consumer.
