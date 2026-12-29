# Account password recovery

The customer sign-in page offers a self-service reset link. This is for SiteCritter platform accounts, not customer website visitor accounts or staff Support sessions. The request response is generic for known and unknown addresses. Reset links expire 30 minutes after request, work once, and invalidate older platform sessions by incrementing `auth_generation`.

## Delivery boundary

Recovery is unavailable unless all three settings are present: a trusted root HTTPS `APP_URL`, `NOTIFICATION_EMAIL_TRANSPORT=mail`, and a private `ACCOUNT_RECOVERY_KEY` containing exactly 64 lowercase hex characters (32 bytes). Generate the key with `php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'` and distribute it through the existing private application environment to both web and worker processes. Never commit or log it. The default `log` transport deliberately leaves recovery unavailable; it must not record reset links. While recovery is disabled, previously issued links cannot validate or reset a password.

New requests also require a [configured native sender](native-mail-admission.md).
The request page checks only local configuration. Missing sender configuration
hides the request form and prevents queuing. The worker rechecks the sender
and DNS at submission. Losing this binding alone does not invalidate a link
already sent.

The web request reserves its IP and address rate limits, then inserts a hash-only token record and a job containing only that record ID in one database transaction. A random nonce is retained until delivery. The worker derives the link using HMAC with the private key, verifies its stored hash and requested-address binding, then submits mail. Validation and reset also require the current account address to match the requested address; the reset transaction locks that user row so an address change cannot race the password update. Only after transport acceptance does the worker clear the nonce and retire older delivered or in-flight links. If an older email arrives after a newer accepted link, its token is already invalid. A refused send leaves a failed, unusable record; job retries keep reporting failure without resending. If transport may have accepted mail but the database cannot confirm it, the row remains `submitting`: its link stays usable for the recipient, but a retry never submits it again. Operations must review that unknown outcome; the customer can request a new link.

Rotating the key makes any still-queued links under the old key undeliverable. Keep the key stable during normal operation and treat rotation as a reviewed recovery change. A stopped worker or backlog can cause a queued link to expire before delivery; the worker then does not mail it. Monitor the job queue and test actual delivery with a synthetic account before enabling this feature in an environment. PHP `mail()` acceptance alone does not prove inbox delivery.

The existing scheduler removes at most 500 reset records per run once their expiry is more than seven days old. It emits only a count and exits with a generic error if cleanup cannot be confirmed. The expiry index bounds each batch. Confirm the scheduler is running after activation; a stopped scheduler does not provide retention enforcement.

## Verification and limits

`tests/Integration/AccountPasswordRecoveryTest.php` uses a disposable MariaDB database, fake mail sender and the real `bin/worker.php --once` entry point with an isolated fake sendmail executable. It proves generic request output, queue payloads, hash-only storage, changed-address rejection, expiry, one-use consumption, prior-session invalidation, refused transport, bounded retention and the no-resend rule after an uncertain post-send database failure. `tests/Browser/SignupFunnelTest.mjs` exercises the routed recovery forms with a local Bootstrap file at phone, tablet and desktop widths, including no JavaScript and keyboard use. These fixtures do not prove real mail delivery, running-worker health on the deployed host, deployed session-cookie behavior or a human accessibility walkthrough. Keep those gates separate from source and CI checks.
