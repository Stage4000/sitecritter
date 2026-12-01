# Panel appearance

The shared SiteCritter header offers Device setting, Light and Dark. Device
setting follows the operating system, including changes while the page is open.
An explicit choice overrides the device setting and is remembered in this browser
under `sitecritter:appearance`. Other open panel tabs follow changes to that key.
This is a browser preference, shared by people using that browser; it is not an
account setting and contains no account or customer data.

The head resolves the theme before loading styles. Bootstrap's existing dark
palette and the panel's header, notices, authentication, dashboard/catalog and
embedded staff-inbox palettes use the same resolved theme. Media, Statistics,
messages, the launch checklist, backups, website navigation and shared article
controls also honor explicit choices instead of following only the device.
With JavaScript
disabled, the control stays hidden and the existing CSS device preference still
applies. If browser storage is blocked, changing appearance still works in the
current tab. Customer-owned public website themes and standalone support widget
branding are separate from this panel preference.
Revised stylesheet URLs keep new page loads from reusing the earlier panel,
Media or inbox styles from the browser cache.

`tests/Browser/WorkspaceNavigationTest.mjs` exercises the real rendered panel in
Chromium at 390px and 1440px. Its five appearance cases cover keyboard selection,
both explicit overrides, automatic device changes, reload persistence, tab sync,
blocked storage, the JavaScript-disabled fallback and both overrides across the
site panels and article controls. The primary CI workflow
already runs this suite. Set `PANEL_APPEARANCE_SCREENSHOT_DIR` to an existing
directory to retain light/dark viewport captures. These are automated synthetic
browser checks, not human novice or supported-device acceptance.
`PANEL_COMPONENT_SCREENSHOT_DIR` retains the individual panel/control captures.
