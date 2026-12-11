# Saved storage observations for a mailbox pilot

The default customer view shows the saved quota, not measured usage.
No collection job, mailbox login, network access, or enforcement change is
introduced. Leave the switches and the migration off in shared or production
environments pending actual native-host and operational acceptance.

An explicitly configured, disposable mail pilot can save an informational
aggregate from an already authenticated, trusted quota observer. The IMAP
[STORAGE resource](https://www.rfc-editor.org/rfc/rfc9208.html#name-storage) is
in units of 1,024 octets and may include server-specific overhead. It is not a
message count, a live usage promise, or permission to deliver or reject mail.
Do not compute this value from paths, messages, credentials, or application
estimates; collect it only for the exact provisioned account from a trusted
observer. This patch does not install that observer or collect anyone's mail.

## Local operator workflow (synthetic or specifically approved pilot only)

Use an exact customer and linked email service. The CLI is off unless
`SITECRITTER_PRIVATE_MAIL_STORAGE_IMPORT=1`; pin it with
`MAIL_STORAGE_PILOT_CUSTOMER` and `MAIL_STORAGE_PILOT_SERVICE`.
Configure a dedicated non-root MariaDB account over a Unix socket using
`SITECRITTER_PILOT_MAIL_STORAGE_DSN`,
`SITECRITTER_PILOT_MAIL_STORAGE_DB_USER`, and
`SITECRITTER_PILOT_MAIL_STORAGE_DB_PASSWORD`. Limit grants to SELECT on the
authority tables (including customer ID and account status), and
SELECT/INSERT/UPDATE on the new observation table.
The panel needs only normal scoped SELECT access and enables display for the
single separately pinned `MAIL_STORAGE_SHOW_PILOT_SERVICE`, with no write or runtime commands.

Run `php bin/mailbox-storage-sample.php --binding MAILBOX_ID` before the
measurement to record the exact current provisioning identity. It returns
only internal IDs, the provisioning time, a fingerprint of the address and
physical mailbox identity, and the saved quota. Do not send this private
binding to a customer or log raw server responses. Following a trusted,
account-specific STORAGE reading, add three fields to the binding JSON before
sending that small object on stdin to `--record`:

- `observed_at`: UTC time the observer actually read the value, canonical
  `YYYY-MM-DDTHH:MM:SSZ`.
- `usage_kib`: server-reported nonnegative STORAGE use.
- `limit_kib`: server-reported positive limit, matching the saved quota.

The importer never accepts an arbitrary service in the payload. It rechecks
customer, service, linked hosting, domain, readiness, provisioned mailbox
and physical binding when it stores the sample. An inactive customer or a
recorded hold on the email service or its parent website blocks reservation,
recording and display. Existing history is not erased; the saved quota is
not changed. Only a newer accepted sample
can update the latest row. An `unchanged` result does not confirm that a
sample was accepted. The reader verifies the same relationships again;
changing a mailbox binding or quota hides old evidence. An absent sample
is unknown, not zero. The portal labels samples older than 24 hours as stale
and never links the reading to an enforcement decision. For the same
authorized pilot, **Mailbox storage to review** opens the mailbox list filtered
to fresh saved warnings. It can be combined with an address, domain or status
filter, and does not list unknown or stale measurements as failures. Neither
the filter nor a link enables the pilot or performs a new measurement.

There is no hosted mailbox access, production migration, billing change, or
native rollout approval in this source change.
