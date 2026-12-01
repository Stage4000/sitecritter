# Platform owner and delegated Super admins

The private installer binds its first administrator as the original owner in the same database transaction that creates the account and roles. Public registration does not bind anyone. An original owner can grant or revoke an existing active administrator's Super admin access after confirming their current password. Delegated Super admins can read audit logs and the platform configuration overview but cannot manage grants or replace the owner. Platform-originated audit writes do not require a signed-in Super admin.

## Existing deployments: migration before activation

1. Verify the intended installation. `php bin/platform-owner.php inspect` can report the first persisted user ID, active/admin booleans, and binding status without reading or printing any email. Independently verify the exact ID and login address of the first account. That account must still be active and already hold the administrator role. Never assume an ID, and never select a later account just because it is an admin.
2. Stage this source and apply migration 056 to the intended database, while the previous app build remains active. Existing data gets an empty binding. Keep production changes separate and preserve a rollback unit.
3. Run `php bin/platform-owner.php check EXPECTED_USER_ID` on that deployment with the verified sign-in email on standard input. This validates the first record without changing it. When verified and explicitly approved, repeat with `adopt`; repeat `check` and require “Expected owner is bound.”
4. Only then activate the app build. Check a direct owner session can load Audit and Platform settings, a normal admin cannot, and delegated grants work as authorized. Do not enable the new build if ownership could not be verified or hand it to open public registration. No owner binding is removed or replaced through this feature.

The UI shows configured/hidden indicators only. It does not disclose credential values or provide web-based key rotation; existing deployment tooling remains the settings write path. OS/hosting root access remains outside the application role boundary.
