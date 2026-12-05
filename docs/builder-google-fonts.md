# Google Fonts for the Builder

This draft checks in a local index of all 1,961 open-source families listed by
Google Fonts on 2026-12-05. The index contains names and categories only, not
third-party code, images, font files, or CSS. Accessing the index does not automatically contact
Google. An opt-in catalog browser appears in website settings; saved typography and published sites are unchanged by this
first commit.

## Refresh

Obtain a snapshot of [Google Fonts' catalog metadata][metadata] in a development
environment. After saving it to a local file, regenerate and review the index:

```sh
python3 bin/refresh-builder-google-fonts.py /path/to/google-fonts.json > /tmp/builder-google-fonts.json
diff -u public/assets/builder-google-fonts.json /tmp/builder-google-fonts.json
# After reviewing the diff, copy it into public/assets/ and update the expected test count.
php tests/Unit/BuilderGoogleFontCatalogTest.php
```

The snapshot hash identifies the input. IDs are derived from the upstream names,
not catalog rank; the generator rejects collisions and incomplete downloads.
A future rename or removal requires preserving IDs already used by saved sites.

## Still needed in this draft

- Connect indexed search to the settings UI after the existing typography branch
  lands. Keep the system-font options, native form and explicit publication.
- Deliver only the chosen family and required faces. Prefer same-origin assets
  with license notices, readable fallback, and no new visitor calls to Google.
- Verify multilingual fallback, 200%/mobile controls and immutable checked
  releases before marking the full feature ready.

[metadata]: https://fonts.google.com/metadata/fonts
