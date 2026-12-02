# Email alert preference saves

The Email alerts page saves on an explicit **Save email settings** action and confirms the result in the same document when the enhancement is available. The native POST/redirect form remains available without JavaScript or fetch. Saving preferences does not send an email or enable platform delivery.

A save carries the original user, customer, service and website identity plus a decimal revision. The transaction checks the current active customer role, session and website ownership before locking and updating preferences. Its public receipt includes only that scope, revision, requested address, enabled flag and whether platform sending is active. Revision strings retain PHP's integer precision in JavaScript.

Changing preferences cancels alerts that have not started sending, in the same transaction as the settings and value-free audit. A repeated request for values already saved is an acknowledged no-op: it does not increment the revision, add an audit or cancel alerts created after the first request. Internal callers retain strict revision conflict handling.

The browser keeps typing made during an in-flight request, allows only one save at a time, and never retries automatically. Address validation permits a corrected explicit save. A conflict, invalid receipt, changed account, missing session, storage error or uncertain network response pauses Save and retains the original draft and revision. Review the saved settings in a fresh tab; if they already match the intended change, no second save is needed. Apply only remaining edits in that fresh tab. Restoring a page from browser history invalidates pending callbacks and uses the same recovery path.

`FormsSettingsInlineTest.php` covers receipts, authorization, validation, repeat safety and rollback. `FormsDeliveryWorkflowTest.php` checks real MariaDB locks, independent connections, current actor bindings and atomic cancellation. `EmailAlertSettingsInlineTest.mjs` uses the actual routed controller, SQLite, templates and assets with disposable data and sending disabled; it covers themes, native fallback, retained typing, conflicting tabs, delayed validation and unconfirmed responses. Its restored-page case dispatches a synthetic persisted event; it is not a physical-device back/forward cache test. Existing Forms and workspace navigation suites continue to exercise the native fallback.

Automated Chromium, contrast and layout checks do not complete the separate novice walkthrough, physical device or real screen-reader acceptance tasks on Trello.
