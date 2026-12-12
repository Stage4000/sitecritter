# Saved email DNS checklist

The email service shows a per-domain checklist of saved MX, SPF, DKIM and DMARC
entries for the same linked website. It compares only domain-bound records
already saved in SiteCritter and never calls a DNS resolver or mail server.
“Saved” does not mean a record is well-formed, authoritative, propagated or
usable for actual mail. A provider can have records not listed here.

The guide points out multiple saved SPF/DMARC entries, saved no-mail MX values
and missing or sample DKIM keys. It groups DKIM records by each selector within
its saved zone and points out a selector with both a key and a delegation,
several records of one type, or a malformed delegation destination. Separate
selectors are allowed. The checklist does not follow a CNAME, inspect live
DNS, or validate a public key.
See [RFC 6376 §3.6.2.2](https://www.rfc-editor.org/rfc/rfc6376.html#section-3.6.2.2)
and [RFC 2181 §10.1](https://www.rfc-editor.org/rfc/rfc2181.html#section-10.1). No DNS settings, authentication, delivery or sender policy
are changed by opening the checklist.

A paused forwarder is not counted as enabled in the email setup checklist.
An enabled rule is only a saved record, not proof of delivery. Forwarding
remains optional. While linked hosting is on hold, the setup screen still
shows saved mailboxes and forwarders but does not offer to create new ones
or resume a paused rule.

One saved DMARC record shows its requested policy and whether
testing is requested. [RFC 9989](https://www.rfc-editor.org/rfc/rfc9989.html#section-4.7)
defaults an otherwise valid record without an explicit policy to none; a
duplicate or unrecognized policy/testing value needs review. Reporting
addresses are not repeated here. This isn't a full DMARC validator or a
claim about receiver enforcement.
