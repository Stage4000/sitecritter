# Panel navigation

Signed-in sessions use a vertical desktop rail at 64rem and above. On phones,
the native Menu disclosure starts closed when JavaScript is available. Account
identity, appearance and Sign out or End support session remain outside that
disclosure. Escape from an open phone menu closes it and returns focus to Menu;
desktop resizing opens the navigation automatically. This is an inline disclosure,
with no overlay, focus trap, intercepted link clicks or scroll animation.
The panel overrides inherited smooth document scrolling so native input focus
settles immediately; the unchanged no-JavaScript Forms checkbox exercises this.

Without JavaScript the native disclosure starts open and stays keyboard usable.
If closed on a phone and then resized, its summary remains available on desktop
until reopened. Desktop navigation can scroll independently at large text sizes.
Guest pages retain the public header. The existing skip link still targets main.

The existing server role/session policy still chooses the exact same links.
Platform owners retain the full panel; limited staff retain Customers, Services
and their in-house Support inbox. Customer and preview sessions retain their
account/service navigation. An active customer-support session exposes only its
customer dashboard and existing End support session POST/CSRF form. No role,
grant, authorization route, remembered session or customer feature is activated.

Current primary destinations are marked with `aria-current="page"` from the
server request path, including administrative detail routes. Query text and
fragment-only dashboard section links do not create extra current-page markers.
Native details, 44px targets, focus indicators, existing Light/Dark tokens and
system forced colors support keyboard and narrow-screen use.

`PanelSidebarTest.mjs` renders the actual shared layout and navigation policy with
disposable SQLite authority rows, synthetic authentication/content and intercepted
local assets. It covers owner, staff, customer, preview, support and guest modes,
phone/desktop layouts, native no-JavaScript controls, resizing, current destinations,
skip focus, large text and forced colors. Both primary and compatibility CI run
it. `PANEL_SIDEBAR_SCREENSHOT_DIR` retains synthetic captures. Real customer sign-in,
supported-device/screen-reader and human novice acceptance remain separate.

Dashboard and Plans palettes match their page containers through the signed-in
shell. Rendered-page regressions cover both routes at phone/desktop widths,
explicit Light/Dark against the opposite device setting, and no-JavaScript
device colors. They check canvas/card/button colors, contrast and visible focus;
an unrelated staff page keeps its own palette.
