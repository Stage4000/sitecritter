# Check a protected development settlement

Use `php bin/dev-sandbox-receipt.php` only during an approved private sandbox exercise on the verified development release. It checks one USD invoice and looks for conflicting references across Stripe payments and invoice receipts in the development database. It cannot initiate Checkout, record a payment, deliver a webhook or contact Stripe.

## Before a delivery

- Independently confirm the revision, the development primary database and the protected delivery path. Keep Access in front of every path. Use an isolated sandbox invoice, a SELECT-only connection and the protected application environment. A configured URL cannot prove database identity.
- Verify that the installed settlement handler records the first paid sandbox event digest in `billing.invoice_paid`. Older handlers and events without that receipt stay unverified. Never backfill audit data to get a match.
- Record the expected invoice, customer, positive total in USD cents, service state and coverage in the private test session. Check [registration writes](development-registration-window.md) separately.

## Match the first settlement and check replay

1. After approved delivery, compute the lowercase SHA-256 digest of the first paid event ID without a newline in the private session. Use the event ID from the sandbox delivery record. Do not derive the expected value from the database.
2. Pipe one ASCII line to the command over private standard input, ending the stream immediately. Use four fields separated by single spaces in this order. The first three are positive decimal integers without leading zeroes.

   ```text
   invoice_id customer_id total_usd_cents event_id_sha256
   ```

   Keep the input, event IDs, headers, payloads and connection details out of command arguments, history, files and shared logs. The tool refuses interactive terminal input.
3. Independently verify the expected service transition and coverage. After approved redelivery, repeat the observation with the **same** expected values. Check that no additional coverage, job or notification resulted. Retain only the revision, redacted outcomes and times.

| Exit | Report | Meaning |
| --- | --- | --- |
| 0 | `matched` | One paid invoice and order, one matching Stripe payment for the saved Checkout and a matching sandbox receipt. |
| 3 | `unverified` | Evidence is missing or inconsistent. Extra payments or paid audits on the invoice, another Stripe payment with the same Checkout reference, or a second paid invoice audit with the same event digest all require private reconciliation. |
| 2 | No report | Input, environment or read failed. Discard the observation. |

The database session is read-only. The single observation has a five-second statement limit. The result never identifies another invoice or customer. A timeout means the check is inconclusive. Even two matches cannot establish the actual provider delivery, Access policy, signature verification, service transition or an unchanged database between observations. A missing match never authorizes another payment.
