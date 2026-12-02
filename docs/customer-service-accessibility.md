# Customer service navigation and mailbox context

The service overview uses the same private workspace palette as Dashboard and
Plans. Its nested cards, fields, tables, links and actions stay readable in Light,
Dark and the device theme when JavaScript is disabled. This palette remains scoped
to those private page classes; public website and builder themes are separate.

Service-card titles and status badges wrap. Domain registration, mailbox creation,
forwarding and existing-mailbox controls size their columns to the available card
width rather than the viewport. Text and buttons remain available at enlarged
text sizes. Form controls and submit buttons have a minimum height of 44px.

Each existing mailbox has an address heading and a named section. Password and
automatic-reply fields describe the mailbox address; update, suspend/reactivate
and save buttons include that address in their accessible names. The email launch
progress names the checklist and exposes the completed-step count. Existing form
routes, POST methods, CSRF tokens, values and password autocomplete remain intact.
This presentation change does not alter account, domain, mailbox or provider work.

`CustomerServiceNavigationTest.mjs` renders production views, layout and onboarding
rules with synthetic owned data. Keyboard journeys connect Dashboard, custom
website setup, domain attachment, email and return links. Tests check Chromium's
accessibility-tree descriptions for two mailboxes, scoped native form targets,
focus, 44px controls and measured text contrast. The native cases include 320px
and desktop layouts with 200% text, empty-mailbox creation and forced colors.
Contrast checks include keyboard-focused outline actions and links inside alerts;
alert links inherit the alert's own palette, including the native device theme.
Synthetic registrar, certificate and mailbox failures check that provider-error
text remains readable on each surface in Light, Dark and the native device theme.
The fixture rejects every non-GET request; no service action is submitted.

The original tests reproduced an unnamed progress indicator and overflowing
service cards. Visual review additionally found 1.30:1 mailbox-heading contrast
in Dark mode; the contrast regression fails before the palette repair.

These are Chromium checks with emulated widths and themes. They do not replace
the first-time human customer walkthrough, supported-phone hardware checks or
human screen-reader acceptance on the UI card:
https://trello.com/c/tlHhdtH4 .
