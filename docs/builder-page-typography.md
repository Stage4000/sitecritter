# Builder page typography

In **Website Builder → Site tools → Site settings**, choose **Page typography**, save settings, then use a page's saved-draft preview. Publishing is a separate reviewed action. This setting applies to Builder pages; Blog, Forum, Store and the platform shell retain their existing typography.

| Choice | Headings | Body |
| --- | --- | --- |
| Template default | Existing template fonts | Existing template fonts |
| Modern | Device system sans | Device system sans |
| Editorial | Georgia, Times New Roman, serif | Device system sans |
| Humanist | Trebuchet MS, Verdana, Arial, sans-serif | Same stack |

Fonts come from the device and may differ slightly across operating systems. There are no remote font URLs, downloads or arbitrary CSS. The fixed choice is stored as `font_pair` in existing website theme JSON; no migration is needed. Missing or invalid legacy values render as Template default. Explicit invalid submissions are refused before writes; omitted fields preserve the saved choice, including older form submissions.

The public settings snapshot includes the choice in its site-bound version. The native form and inline enhancement retain existing authorization, CSRF, stale-version comparison, newer edits during pending saves, lost-acknowledgement recovery and privacy behavior. An unsupported or missing font in an inline acknowledgement cannot mark the draft saved. Validation errors retain other public edits and stay associated with the select; inline recovery removes the old error description while retaining its help description.

Nondefault font rules appear after page/template styles, wrap long text and leave code font rules alone. Template default emits no extra CSS or body attribute: existing default preview and checked release bytes remain unchanged. Font changes are captured in checked HTML file hashes, without changing the shared three-field appearance metadata. Saving another choice cannot mutate an already selected artifact. Explicit publication captures the new choice; rollback restores exact earlier bytes while leaving the current settings draft alone.

## Reproducible isolated verification

Use a clean checkout and the repository's existing test dependencies. All fixtures contain synthetic data and disposable local output; browser requests are intercepted off-network.

```sh
php bin/test.php
node --test tests/Browser/BuilderSettingsInlineTest.mjs
node --test tests/Browser/ScreenshotInventoryTest.mjs tests/Browser/ScreenshotHeadRoutesTest.mjs
php tests/Browser/render-screenshot-fixtures.php /absolute/path/to/new-empty-fixture-directory
```

The browser suite requires `PLAYWRIGHT_MODULE`, `FORMS_BOOTSTRAP_CSS` (Bootstrap 5.3.3) and `CHROMIUM_BIN`, using the same existing CI setup. `SETTINGS_INLINE_SCREENSHOTS` optionally records synthetic images. It covers four page choices at 320px, new styles at 200% text, existing 390/1440px light/dark settings flows, pending typing, stale comparisons, lost replies, scoped receipts, invalid tokens, inline recovery and native JavaScript/fetch fallback. The default page keeps legacy rendering; enlarged-text wrapping assertions apply to the three new styles.

`BuilderTypographyTest.php` uses the real router/service/SQLite/release fixtures to check all tokens, omissions, malformed input, privacy, immutable selected delivery, explicit publish/rollback and late audit rollback. Existing settings, failure, release and publication regressions remain intact. A separate comparison against main verifies the complete default preview and release (manifest plus files) byte for byte.

The existing guarded `tests/Integration/BuilderSettingsTransactionTest.php` adds native MariaDB proof of font receipts, omitted-field preservation, invalid-token refusal and idempotent uncertain retries. Its existing late-write faults now include a typography choice. Run only through the configured disposable hosted CI fixture with its existing explicit server guard; this is not permission to create a local database or enable a service. Local SQLite/browser evidence is not native MariaDB proof.

Human novice, screen-reader and physical-device acceptance remain separate from these automated checks. This increment does not complete the broader Foundation epic or activate/deploy a site.
