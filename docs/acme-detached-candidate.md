# Detached certificate candidates (not an activation)

The private ACME rehearsal can ask the adapter to issue in a new, empty
operator-owned mode-0700 directory. The adapter requires an explicit CA and
uses only that attempt's Certbot config, work and log directories, an empty CLI
config, and no directory hooks. The existing Certbot live lineage and serving
configuration are not used as destinations. An existing or partially prepared
candidate directory is not reused; reconcile its outcome before a new attempt.
Keep candidate keys under operator control and outside the web root.

An isolated candidate returns `not_published`; it is not a verified
replacement, does not update customer readiness/expiry, and is not wired into
the legacy renewal worker. The acceptance rehearsal checks that it has a different
leaf and matching private key without changing the active lineage. This tests
issuance isolation only. Protecting the live site also requires exact authority
and certificate/key checks, a separately owned serving generation, reload and
served-fingerprint verification, and an explicit reconciliation path for
uncertain publication. Do not use this as a reason to enable live issuance.
