# Panel field labels

Nineteen Builder and staff fields have explicit associations between their visible labels and controls. This covers page/template selection, page settings, legacy page content, site import, starter templates and the staff suspension reason. Hero body and Content body have distinct names. Existing feature/gallery element IDs remain compatible with the editor scripts and media chooser.

Slug, feature/gallery, import and template-page guidance is associated with the relevant field. A rejected Builder slug keeps both its existing server-error reference and the path hint, alongside retained input. HTTP field names, values, validation requirements and form actions remain unchanged.

`PanelFieldLabelsTest.mjs` audits names, control IDs and label/help references in all 83 signed-in panel fixtures, including controls in expanded disclosures. It checks real browser label activation, accessible-name lookup, the native file chooser, distinct body fields and create/edit validation recovery. The screenshot fixture now includes an explicitly injected synthetic owner, checked through the real policy on its disposable SQLite database, so owner-only controls enter the rendered coverage. This is not login, privilege, live-operation or screen-reader acceptance.

Both hosted browser lanes run the checks and retain the report and three focused captures. Their job budget is 25 minutes: the prior merged-main run reached its 15-minute execution limit during settlement acceptance and skipped later checks. The complete check sequence remains in place.
