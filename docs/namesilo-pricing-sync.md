# NameSilo weekly cost snapshot (opt-in, read-only)

This is the source foundation for standard domain cost + percentage markup.
It does not activate a schedule, change a catalog price, enable paid registrar
operations, change a subscription, or quote an exact name.

- The [NameSilo Get Prices API](https://www.namesilo.com/api-reference/pages?uid=account%2Fget-prices)
  supplies account-specific USD standard rates. This uses the default account
  scope and does not send the optional retail-price or registration-volume
  overrides. Registration, renewal and transfer costs are separate.
- One malformed, missing, zero, duplicate or unrecognized pricing entry rejects
  the complete import; a failed refresh does not replace the last valid file.
  Successful imports use a private atomic file with a UTC epoch timestamp.
- A missing, future, invalid, or eight-day-old cache must not be treated as a
  current price. A missed refresh can use the previous valid snapshot for at
  most one additional day. No interpolation or fallback to the registration
  price for renewal is performed.
- If a regular private snapshot has become corrupt, the next enabled refresh
  may replace it only after validating a complete new provider response under
  the same exclusive lock. Failed fetches keep the original bytes intact and
  estimates remain unavailable. A newer cache version, a future timestamp, an
  unreadable file, or an unsafe file type still requires operator review.
- An estimate adds the explicitly configured markup and rounds half up to USD
  cents using integer arithmetic. It remains a **standard TLD estimate**, not
  a premium, exact-name, promotional, restoration or multi-year quote. Future
  checkout integration must validate the exact domain and snapshot the approved
  final charge separately. Already issued orders and subscriptions are unaffected.

## After separate operator approval

Configure `REGISTRAR_PROVIDER=namesilo` and the existing server-only registrar
credential without exposing it in shell arguments or logs. Add these to the
private application environment:

- `NAMESILO_PRICING_SYNC_ENABLED=1` (defaults to disabled).
- `NAMESILO_PRICING_MARKUP_PERCENT` with the selected 0–100 percentage, up to
  two decimals. Zero must be explicit. There is no inferred default.

An optional systemd timer can launch `php bin/sync-namesilo-pricing.php` daily,
with `Persistent=true`, using the same account and stable release pointer as
other jobs. The command's private lock and seven-day due check keep successful
imports weekly while allowing next-day retry on a failed read. On error it exits
nonzero and leaves the last good snapshot intact; metrics or notifications can be
attached to the approved timer separately. No unit is installed by this change.

Use durable private `storage/registrar-pricing` (outside the public root, writable
only by the designated service account). If switching to a different registrar
account, archive the previous snapshot privately before enabling the schedule
for the new account; do not reuse old account costs. Monitor snapshot age and
review large cost moves before ever exposing rates to checkout.
