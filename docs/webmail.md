# Private webmail reader

The customer mailbox directory only offers **Open webmail** for the explicitly bound service. This is a read-only IMAPS client, separate from the staff Support inbox, customer website inquiries, mailbox provisioning and outbound mail. Leave both settings empty unless an operator has approved the specific service and verified its mail server. This change does not turn on any mail service.

## Before binding a service

- Verify the canonical HTTPS `APP_URL` origin, secure session handling and PHP subprocess support. Disable request and response body capture for this route in proxies, tracing and error reporting. Every read uses the native mailbox password over same-origin HTTPS. The script holds it in tab memory while unlocked. Never provide a password in configuration.
- Verify that the trusted hostname matches `mail.host`, presents a valid certificate to the system CA store on port 993 and supports IMAP over TLS 1.2 or newer, SASL PLAIN inside TLS, EXAMINE, UIDVALIDITY and UID FETCH with BODY.PEEK. The local helper needs `/usr/bin/python3` and its standard library. Keep outbound access limited to approved destinations.
- In an authorized isolated environment bind `WEBMAIL_SERVICE_ID` to one approved email service and `WEBMAIL_IMAPS_HOST` to that exact hostname. Test with an existing synthetic active mailbox and direct customer session. Check a second customer, staff impersonation, service hold, password rotation during a read, unavailable server and hostname mismatch. Confirm that flags and unread state do not change. Test recovery after removing both settings. Removing the binding rejects further requests. It cannot recall content already displayed or downloaded.

## Customer boundaries

The inbox fetches up to 25 headers per page. Search filters the current page. Text previews show up to 64,000 characters from messages at most 1 MiB. Remote images, executable markup and attachment content are never rendered. Drafts stay in the tab until discarded, locked or left. An explicitly downloaded unsent draft remains on the device. Use an email app for sending, attachments, other folders and larger messages.

The offline browser tests exercise synthetic account scope, the MIME reader, a private TLS socket pair and browser behavior. They do not certify a deployed IMAP service, sender delivery or operational readiness.
