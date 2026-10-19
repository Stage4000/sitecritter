# Backup restore destination checks

The restore worker requires the restore record and backup record to belong to the same service. Before changing website records or output, it checks the snapshot service ID, website path, page slugs and existing output destinations.

Accepted snapshots must name the configured canonical `paths.sites/service-{id}/public` directory. Snapshots from another installation, an old storage location, or another service fail closed; there is no automatic path remapping. Operator-reviewed relocation/import remains separate work. Page paths must be `/` or slash-separated letters, digits, underscores and hyphens. Existing destination directories and output files must not be symbolic links; each nested page directory is checked.

Run `php bin/test.php` on the supported non-root Linux appliance/CI environment for link and filesystem regressions. Windows runs the portable destination tests; Linux-only link tests are excluded there. Database and provider interactions in these regressions use synthetic fixtures.

These preflight checks assume trusted directory ownership and no concurrent replacement of destination directories or files between validation and publication. They do not provide an atomic filesystem/database restore or defend against hard-link aliases created by a privileged process. A production restore still needs isolated PHP/MySQL lifecycle tests and backup/rollback acceptance.

The existing backup format contains builder metadata and revisions. It does not contain complete custom PHP files, application databases, uploaded assets or mailbox contents. This change does not establish full-site or migration recovery readiness.
