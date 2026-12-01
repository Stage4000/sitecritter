# Panel scrollbars

The shared panel and standalone staff inbox use native scrollbars with the panel
palette. Light and dark follow the device unless the panel has an explicit
`data-bs-theme` choice. Existing dashboard-table and inbox-message colors remain
matched to their own surfaces.

Widths, overlay behavior, arrow controls and keyboard scrolling stay with the
browser and operating system. No thin or hidden scrollbars, scroll interception,
or smooth-scrolling animation is introduced. Gutter reservation and layout stay
with the browser too: reserving a permanent document gutter disrupted a native
checkbox in Chromium with JavaScript disabled. Operating systems may still hide
idle overlay scrollbars.

Forced-colors mode restores automatic system colors, including the existing
dashboard and inbox overrides. Customer website and visitor-widget styles are
separate. Updated stylesheet URLs refresh cached panel/inbox styles.
