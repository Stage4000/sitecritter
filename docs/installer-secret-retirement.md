# Account-seed secret retirement (source candidate)

Fresh advanced installs now use the same hidden password/confirmation and
stdin-only bcrypt identity helper as quickstart. No administrator/customer
password is exported, persisted in installer.env, or rendered into application
.env. There are no demo/default-password accounts. `bin/seed.php` is now a
catalog/template-only compatibility entrypoint; InitialAdmin refuses preexisting
users rather than replacing/resetting them. Catalog defaults are unchanged and
only created when the catalog is empty; this is not a partial-catalog repair tool.
Database and external-provider secrets still need protected configuration; this
change does not claim all configuration is secret-free.

A trusted immutable local archive/SHA256 is mandatory before advanced installation;
older archives missing the secure admin/catalog helpers fail verification before
host changes. Remote-only bootstrap is retired, not silently accepted without the
helper gate. Existing install/shared/migration guards remain. No updater or
automatic recovery has been introduced.

## Existing legacy files

A saved installer.env containing either legacy account-password assignment is
refused BEFORE sourcing or rewriting it. The installer does not delete that file,
change its credentials, revoke sessions, rotate accounts, or inspect live servers.
Existing deployed .env files/passwords are not automatically sanitized by source
changes. Do not remove the guard and retry an existing or partially installed host.

For an existing host, stop and preserve private recovery material; arrange a
reviewed offline credential/configuration migration and backup/restore plan with
its owner. Treat previously saved account passwords as sensitive and assess
rotation separately. Do not paste them into tickets/chat. On a genuinely fresh
uninstalled host, an operator may archive the old file privately and prepare a
new non-account-secret configuration only after verifying no existing shared,
release, database, identity or migration state. This is a manual review, not an
automatic installer action.

## Database collision and interruption gates

The fresh-only database launcher uses explicit local root Unix socket transport,
a clean environment and no client defaults. It checks database/user names before
creation and refuses collisions. CREATE statements have no IF NOT EXISTS, so a
concurrent collision cannot silently adopt an unrelated database/account. DDL is
not transactional: a race/failure can leave only a newly created partial resource.
Stop, retain state and use reviewed offline recovery. The installer neither drops
unknown resources nor claims automatic database rollback. Existing user accounts
are never reset by the helper.

## Verification limits

Synthetic shell fixtures, SQLite catalog/admin fixtures and CI check source
behavior; actual fresh-host install/login/reboot/interruption recovery remains
required. No server changes were performed to retire these source paths.
