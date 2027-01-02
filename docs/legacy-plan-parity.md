# Review a legacy hosting pilot before cutover

For a Starter and a Pro rehearsal, compare independently reviewed, redacted
observations of the legacy service and its staged SiteCritter counterpart:

```sh
php bin/review-legacy-plan-parity.php < starter-observations.json
php bin/review-legacy-plan-parity.php --expected-source LOWERCASE_SHA256 < starter-observations.json
```

Retain the reported source SHA-256 separately when first reviewing the legacy
numbers. Use it on the final comparison so a change to both sets of observations
cannot hide drift. Repeat for Pro. Advertised plan values are not evidence of
any customer's allowance or invoice. Record the allowance from the actual
legacy record; count individually provisioned inboxes separately from aliases.

Use JSON lists for both inventories, including `[]` for a confirmed empty
inventory. An object with numbered fields is not a list. A repeated field at
any depth blocks comparison, even if both values agree or one field name uses
JSON escapes. Return to the source export to resolve the ambiguity. Keep the
original source checkpoint when repeating the comparison.

Version 1 accepts one JSON object with keys `version` (numeric 1), `before`, and
`after`. Each side has these exact fields:

| Field | Required input |
| --- | --- |
| `tenant_key` | Same opaque 16-character lowercase hex reference on both sides; not an account name or email |
| `allowance` | Observed inbox allowance, as an integer, independently of the number of aliases |
| `currency`, `invoice_total_minor` | Saved currency code and the exact saved total in that currency’s minor units, never calculated from today’s plan |
| `next_renewal_utc` | Exact recorded renewal instant in canonical UTC, such as `2027-01-01T08:00:00Z` |
| `mailboxes` | List of `{"reference":1,"quota_mib":1024}` rows. Map each observed inbox to the same opaque positive integer before and after; no addresses |
| `aliases` | List of `{"reference":20,"mailbox_reference":1}` rows, with unique aliases pointing to observed inbox references for the same tenant |

Do not substitute invented dates, guess alias mappings, or include addresses,
credentials, platform exports, or personal data. External forwarding or an
unknown quota or renewal is outside this bounded comparison and needs operator
review. The command reads at most 256 KiB on stdin and makes no network, account,
provider, storage, or payment changes.

Exit 0 means the supplied observations match. Exit 2 means a specific parity
check blocked or the input could not be verified. The output names mismatched
fields and shows aggregate counts without exposing identities, addresses,
invoice amounts or renewal timestamps. It does not authenticate observed
records, verify live delivery or actually migrate an account. Keep payment,
mail, runtime, rollback and traffic-cutover approval separate.
