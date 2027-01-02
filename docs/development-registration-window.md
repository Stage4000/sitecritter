# Check for registration writes during a private development review

Use this command only in an approved observation window on the verified development release. It reads aggregate database state and makes no network request to the website or identity provider. Keep Cloudflare Access in front of every path.

## Before starting

- Confirm privately that the application points to the intended development primary. A replica can lag. The command requires the exact HTTPS development origin, explicit MySQL connection settings and four InnoDB tables. The configured URL alone cannot prove database identity.
- Use the protected application environment. Keep connection details out of command arguments, screenshots and shared logs. The command requires only SELECT privileges. It sets the session to read-only and bounds each observation to five seconds.
- Pause other signup tests, imports and schema work. Record the reviewed revision and observation window. Keep a separate administrator signed in for recovery.

## Observe the approved checks

1. Run `php bin/dev-registration-window.php` from the release root. Wait for **Window open**. The command keeps the baseline in memory without holding a transaction open.
2. During the scheduled review, record the independent Access decisions for anonymous registration GET and POST, a fresh Admin session and a fresh nonmember session. Confirm the denied requests did not reach the origin. The Admin should still need a SiteCritter login. Retain only the method, outcome and UTC time. Never copy cookies, identity claims, form contents or tokens into evidence.
3. After the requests finish, type `compare` and press Enter within five minutes. Save the single JSON result alongside the revision and the separately observed outcomes. Repeat after any approved rollback or tunnel restart.

| Exit | Result | Interpretation |
| --- | --- | --- |
| 0 | `unchanged` | No movement observed in the registration counters. |
| 3 | `changed` | Stop and reconcile. Concurrent activity or an aborted insert can also explain the change. |
| 2 | No report | The target, schema, read or operator window could not be verified. Discard this observation. |

The registration and sandbox receipt commands each require a read-only session with autocommit and repeatable read. Each query sees committed rows as of its own snapshot. The registration command holds no transaction open while you check the browser. A write still pending at the final read can commit later.

The two reads compare counts and latest IDs for customers, users and signup audits, the number of role assignments and the next customer and user IDs. Allocating an ID can survive a rollback. Other audit actions alone do not invalidate the result. The command never selects names, addresses, password data or audit payloads.

**Keep Access acceptance separate.** Even an empty POST that reaches SiteCritter can be rejected without a signup write. The report always sets `access_verified` to false. It cannot identify an actor, detect every transient or in-place change, establish a tunnel restart, or confirm [sandbox settlement](stripe-billing-environments.md). Missing edge or origin evidence keeps the review open.

The disposable MariaDB suite in `tests/Integration/AuthPrivacyTest.php` runs the CLI against a second connection while dispatching real signup requests. It checks committed signup, rollback, rejected requests, audit-only changes, invalid targets, interrupted input and an incomplete schema.

For the separate billing check, see [Match one sandbox receipt](development-sandbox-receipt.md).
