# Public website and plan selection

The guest homepage presents active website hosting plans, separates email add-ons
from initial website selection, and explains account creation, plan review and
setup. It uses the existing Critter asset, native links, scoped Light/Dark colors,
keyboard focus and a layout that reflows with large text. No availability, uptime,
instant provisioning or real-host acceptance is implied by account creation.

A website plan link carries `plan=<id>` to `/register`. The bounded canonical
positive-decimal hint survives the alternative sign-in link, native form POST,
both header entry links,
CSRF rejection, validation, duplicate signup, login failure and rate-limit redirects.
The hint is not a quote, reservation, cart, return URL or order instruction. Names
and prices come from the current active catalog; email/domain/retired/unknown plan
hints do not become selected website plans. Structured, signed, leading-zero and
URL-shaped values are discarded. No price or external redirect destination is
accepted from the entry form.

After successful signup or customer sign-in with a hint, the destination is
`/catalog?plan=<id>#plan-<id>`. The catalog revalidates the choice, displays the
current price and highlights the matching website plan. Withdrawal shows an
unavailable message and leaves other plans available. `Create order` remains an
explicit POST with its existing CSRF, authorization and server-side price checks.
The existing email website hint and tenant-scoped parent service choices are
independent and retained.

Existing authenticated customer sessions go to the dashboard or selected plan
review; admins go to their admin area. This also applies to a stale login/signup
POST after valid CSRF, avoiding accidental replacement of an existing identity.
Invalid CSRF retains the existing rejection behavior. Noncredential old-input
policy, password clearing, rate limits and support-cookie rules are unchanged.
No passwords, prices or plan selection are added to session old-input storage.

`SignupFunnelTest.mjs` drives actual controllers, registration transactions,
password hashing/checks and catalog SQL on a disposable SQLite schema. Its identity
lookup replaces MySQL-only GROUP_CONCAT syntax. As in the existing Workspace/Forms
fixtures, actual redirect responses are recorded and followed using a Refresh
navigation because Chromium bypasses route interception after fulfilled redirects.
`Integration/AuthPrivacyTest.php` verifies actual MariaDB auth, plan continuity,
current pricing, withdrawn plans and the absence of orders/invoices/jobs. No real
customer registration or charge is needed for these component proofs.

This is the public entry and plan-review flow. Provider-backed hosting activation,
payment acceptance, accessibility review with users, real devices and production
launch remain separate acceptance work.
