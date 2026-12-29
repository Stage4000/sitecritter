# Before enabling outbound application mail

Native PHP mail requires an explicit sender binding and a current DNS check.
This covers account resets, notices, operator alerts using the transactional
service and Forms alerts. It cannot police an independent SMTP client,
mailbox forwarder or other software on the server. Local recording makes
no DNS request and sends no email.

## Upgrade and operator checks

1. Inventory the transports on the web process and every queue worker.
   With no binding, native submissions stop, including password reset
   requests. Keep a tested operator access and recovery path before rollout.
   Do not enable live delivery as part of source verification.
2. Verify the actual envelope sender domain and outbound IPv4 of the final
   relay independently. The operator must ensure the relay uses those values
   and preserves the From address. Configure `MAIL_OUTBOUND_DOMAIN` with the
   exact domain of `MAIL_FROM_ADDRESS` and `MAIL_OUTBOUND_IPV4` with that
   single egress address in the private process environment. Never infer
   either from the inbound MX IP, a web request or a customer's domain.
   The application cannot observe or enforce subsequent relay rewrites.
3. Confirm the live policy matches a supported profile below. Other valid
   provider configurations can be refused. Leave mail off if the domain,
   egress or policy is uncertain, including multiple relays or IPv6 egress.
4. Separately obtain approval for an isolated operational test. Check the
   final envelope, egress, SPF and DMARC results and actual receipt with
   a controlled mailbox. Prove refusal on a missing binding and failed
   lookup, then recovery. Measure resolver latency and monitor worker
   backlog, refusals and unknown outcomes. A successful PHP handoff alone
   cannot establish delivery.
5. On a discrepancy, stop new submissions through the approved operational
   procedure, retain receipts and investigate. Do not replay an uncertain
   handoff or roll back to an unchecked sender.

## Installer and local health

The advanced Ubuntu 24.04 wizard defaults to local recording. Select
`mail` only after independent relay verification. It prompts for
`INSTALLER_MAIL_OUTBOUND_DOMAIN` and `INSTALLER_MAIL_OUTBOUND_IPV4` with no
inferred defaults. Quickstart stays on `log`. Selecting native mail does
not enable Forms delivery or generate an account recovery key.

The ordinary `bin/install-healthcheck.php` checks the local binding for
notifications and enabled Forms when a native transport is selected.
An invalid binding or unsupported transport fails the check. Review
`config:notifications.sender` and `config:forms_delivery.sender` in its
output. Log-only or disabled channels have no native check. This step
never tests DNS, queue processing, the final envelope or delivery. Do
those separately under the approval conditions above.

## Supported single-server profile

Each submission asks the host resolver for absolute owner names. The
application keeps no positive authorization between attempts. Resolver
caches and timeouts still apply. DNS requests contain only the configured
sender domain and, for the managed profile, the configured mail host.

- One sender-domain TXT policy must match `v=spf1 ip4:<outbound-ipv4> -all`
  or the managed `v=spf1 mx a:<mail-host> -all` profile. The latter requires
  `MAIL_HOST`, one MX pointing there and an A answer containing the egress.
- One TXT at `_dmarc.<sender-domain>` must start with `v=DMARC1` followed
  by `p=none`, `p=quarantine` or `p=reject`. Monitoring alone grants no
  sending authority. Supported optional tags are `sp`, `adkim`, `aspf`
  and one `rua` mailto address.
- Missing, conflicting, unsupported or unavailable answers stop submission.
  The supported subset excludes SPF includes, redirects, inherited DMARC
  and general policy evaluation. See [SPF](https://www.rfc-editor.org/rfc/rfc7208.html)
  and [DMARC](https://www.rfc-editor.org/rfc/rfc9989.html).

## Failure and retry

A missing local binding disables new reset requests without looking up
accounts. The same condition pauses Forms alerts and hides retry while
leaving preferences and saved messages available. The worker checks live DNS after claiming a job. A refused reset
leaves no usable new link. A customer can request a fresh one after recovery.
Existing links retain [their original safeguards](account-password-recovery.md).
Ordinary notices use existing bounded refusal handling. Forms keeps the
inquiry in the private inbox. An authorized customer can retry a known
pre-submission failure. A lost acknowledgement remains uncertain and
cannot be retried from the inbox.

The offline unit and MariaDB fixtures use synthetic DNS and captured or
disabled transport. They cannot certify resolver, relay or provider behavior.
