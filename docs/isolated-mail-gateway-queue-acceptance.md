# Isolated mail-gateway queue acceptance (Card 13)

This is an acceptance contract, not a deployed gateway or configuration. The
web gateway, private RMS link, mail-host install, and standalone IMAP migration
tests are separate. Keep real MX, mailboxes, traffic and the existing running
gateway unchanged until the applicable operational approval and dependencies.

Run the offline oracle:

    python3 tests/Integration/GatewayQueueAdmissionFixture.py

It uses synthetic recipients, a temporary SQLite queue, simulated available
space and a simulated receiving mailbox. It tests acceptance decisions, a
pre-commit failure, close/reopen durability, ownership review and acknowledgement
ambiguity. It cannot establish actual SMTP responses, Postfix spool persistence,
recipient-map freshness, real disk admission or mailbox delivery.

## Required separate operational rehearsal

Use a disposable no-external-network gateway and RMS receiver with fixture-only
addresses. Confirm production process ownership, mail route, relay restrictions,
snapshot version/expiry, actual queue filesystem and independent alert path
before any rollout. Do not use actual user messages or shared development disks.

| Scenario | Required observed result |
| --- | --- |
| RMS link absent, complete fresh recipient view | Known active inbox and approved alias can be accepted; known nonexistent recipient is rejected at RCPT. Final DATA success only follows durable queue acceptance. |
| Freshness expired or view incomplete | Unknown or potentially valid recipient eligibility is temporarily deferred, not permanently rejected based on an uncertain list. |
| Spool at byte or inode safety floor | New mail temporarily deferred; accepted queue stays intact. No deliberate filling of a shared or production filesystem. |
| Gateway restarts with RMS still unavailable | Queue IDs, metadata and content digests remain recoverable; no premature delivery or silent discard. |
| Recipient held, removed or rebound while queued | Revalidate current authority and ownership, preserve queued original and record a reviewable disposition. Do not forward to a new tenant or silently delete accepted mail. |
| Normal recovery after a fresh authorized snapshot | The accepted fixture inbox and alias messages each have one matching receiving receipt, body/attachment digest and destination; no extra manual replay. |
| Inbound final reply lost | Sender acceptance is uncertain even though the gateway may have queued the message. Inspect queue and receiving evidence; do not claim exactly once. |
| Downstream final reply lost | Record queue/receiver evidence separately; SMTP can duplicate after lost acknowledgement. Don't manually force a replay to make the evidence look complete. |

Record build, isolated environment, snapshot revision and age, timestamped response
class and stage (RCPT/DATA), accepted queue identifiers, free bytes/inodes and
reserve, age/outage interval, recipient ownership and holds, message/attachment
digests, receiver counts, recovery and disposition. Use redacted synthetic
evidence. Record sender-side retry behavior independently of the receiving
gateway's queue. A fixture-level capacity estimate is not verified live capacity.

Before public mail, verify actual inbound TCP 25, selected egress and admission
policy, TLS and DNS/mail authentication, authenticated submission, externally
monitored recovery and the distinct mailbox restore and migration checks.
No changes to production DNS, relay transport, external traffic or billing are
authorized by this file.

References: [Postfix recipient maps](https://www.postfix.org/postconf.5.html#relay_recipient_maps)
and [RFC 5321 section 6.1](https://www.rfc-editor.org/rfc/rfc5321.html#section-6.1),
including [lost acknowledgement](https://www.rfc-editor.org/rfc/rfc5321.html#section-4.5.3.2.6).
