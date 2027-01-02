# Ubuntu quickstart (source candidate; VM acceptance pending)

The quickstart installs the **control plane**, not an accepted production hosting
appliance. It targets a fresh, systemd-booted **Ubuntu24.04 LTS** machine. Ubuntu's
repositories supply PHP8.3/Apache/MariaDB; no third-party PHP repository is added.
This 24.04 entrypoint rejects Ubuntu26.04 and all other releases. The separate
[experimental Ubuntu26.04 FPM companion](ubuntu26-companion.md) has its own
entrypoint; neither path has completed real-host acceptance.
Prerequisites: root via sudo, an interactive terminal, systemd boot, Python3 for
release verification, standard Ubuntu base tools (bash/tar/flock/stat), network
access to configured Ubuntu APT repositories, and the reviewed local release bundle.
No preexisting Apache/MariaDB/platform installation is accepted.

## Ubuntu package matrix

On November 14, 2026, the Ubuntu `amd64` archive indexes contained all 16
packages requested by each quickstart. The Ubuntu 24.04 PHP metapackages select
the PHP 8.3 CLI and Apache module on a clean system. Both paths need the official
`main` and `universe` components enabled. Package availability is verified.
Clean-host installation, first login, reboot and recovery still need acceptance.

| Ubuntu release | Web server and PHP | Database | Packages from `universe` |
| --- | --- | --- | --- |
| 24.04 LTS (Noble) | Apache 2.4 with PHP 8.3 CLI and `mod_php` | MariaDB 10.11 | `mariadb-server`, `php-mbstring`, `php-zip` |
| 26.04 LTS (Resolute) | Apache 2.4 with PHP 8.5 CLI and FPM | MariaDB 11.8 | `php8.5-fpm`, `php8.5-zip` |

Canonical recommends FPM on 26.04 because Apache's service hardening prevents
the in-process PHP module from allocating JIT memory. [Ubuntu 26.04 release notes](https://documentation.ubuntu.com/release-notes/26.04/changes-since-previous-interim/#apache2-security-hardening-breaks-the-mod-php-jit)

The package matrix uses the base release indexes. The installer selects the
patch versions available from the host's configured Ubuntu repositories.
[Noble main](https://archive.ubuntu.com/ubuntu/dists/noble/main/binary-amd64/Packages.xz), [Noble universe](https://archive.ubuntu.com/ubuntu/dists/noble/universe/binary-amd64/Packages.xz), [Resolute main](https://archive.ubuntu.com/ubuntu/dists/resolute/main/binary-amd64/Packages.xz), [Resolute universe](https://archive.ubuntu.com/ubuntu/dists/resolute/universe/binary-amd64/Packages.xz)

Both quickstarts refresh the package lists and check the install plan before
installing dependencies. If the refresh fails, check network and repository
access. If Ubuntu cannot resolve the packages without removing installed
software, read the APT error and check that `main` and `universe` are enabled for
the host's release. Correct the issue and rerun the same quickstart.

## Check the destination before installing

On a new disposable Ubuntu 24.04 host, use the reviewed installer files and run
`sudo bash install/ubuntu-24.04/quickstart.sh --check-host` in a terminal.
Use the [26.04 companion](ubuntu26-companion.md) on its matching release.

Run this check alone. It checks host prerequisites and looks for signs of a
previous installation without initializing state or reading credentials. It
does not verify the release archive, resolve packages or prove that installation
will succeed. The installer checks the destination again after artifact
verification and once it holds the installer lock.

If the check reports an interruption, keep the original receipts, files and
database together for offline review. Use a different fresh destination for
a new installation. An existing release directory counts as staged even if
empty. A package-only retry still requires the normal host and ownership checks.

## Install from a reviewed bundle

First acquire the exact reviewed installer directories and package/verify the
archive using the [local artifact guide](appliance-installation.md#local-artifact-acquisition-and-packaging).
The archive must contain the secure identity/catalog helpers; an older release
will be refused. From that trusted release bundle:

```sh
sudo bash install/ubuntu-24.04/quickstart.sh \
  --target <reviewed-40-character-commit> \
  --archive /absolute/path/to/release.tar.gz \
  --sha256 <independently-verified-archive-sha256>
```

The commit/archive identity is release packaging information, not another setup
wizard. The private repository cannot be anonymously downloaded. Do not use an
unreviewed `curl | bash` command or put a GitHub token in command arguments.
A production release still needs trusted bundle distribution and clean-VM
acceptance before this can honestly be advertised as a supported one-command install.

## What the operator enters

Only **admin email (the sign-in name)** and a hidden password, entered twice.
The application currently authenticates by email; this does not invent a second
username field or silently change authentication. Passwords must be14–72 bytes;
there is no default password. The password is immediately bcrypt-hashed via stdin,
never passed in argv, exported to the environment, logged, or saved as plaintext.
The private initial identity holds only email/hash and is removed after account
creation. No demo customers or default demo credentials are seeded.

The script generates a random database password, installs dependencies, creates
an isolated database and account, runs schema migrations, creates the first
administrator, configures worker/scheduler services, and checks database/path,
service, Apache, actual socket binding, and HTTP login health.

## First access and integrations

Before completing, quickstart checks that Apache, MariaDB, the worker and the
scheduler timer are running and enabled for boot. The 26.04 companion also
checks PHP-FPM. If acceptance names a unit, inspect its systemd status and boot
configuration before retrying. A fresh-host reboot test is still required.

The final check gives the local sign-in page up to ten seconds to return its
rendered form with a session token. If it cannot connect, check that Apache is
running and run the same quickstart with `--status` to see which stage failed.
If the endpoint returns an HTTP error or an unexpected page, check the Apache
configuration, PHP handler, and SiteCritter logs before retrying.

The panel binds **127.0.0.1:8080 only**, checked from the actual listening socket.
Use an existing SSH connection with forwarding:

```sh
ssh -L8080:127.0.0.1:8080 your-user@your-server
```

Then visit `http://127.0.0.1:8080/login` on your computer. Package installation can briefly start the generic Apache default page on port80;
the loopback-only guarantee is for the SiteCritter panel, not whole-host network
isolation. The installer does not
create SSH keys/access, modify a firewall, or open a public bootstrap page.
Configure a real domain, HTTPS/reverse proxy and appropriate access controls
before exposing the panel remotely. NameSilo, DNS delegation, outbound email,
SSL, payments, offsite backup and the hosting runtime still need genuine operator
configuration and acceptance; those external credentials cannot be manufactured.
Their setup UI completeness is a separate platform task—not guaranteed here.

## Existing installations and interruptions

Existing platform files/services, database installation, system account or Apache
installation are refused rather than adopted or overwritten. A root-owned state
marker permits repeating dependency preparation after an interrupted first run;
completed package/account steps are reusable. Once shared application state,
a staged release, an initial identity, or migration state exists, automatic
continuation is deliberately refused. Inspect and recover the partial installation
with backups; never delete these guards merely to make a retry proceed.
Existing private identity files (including partial files and dangling links) are
refused before asking for another email or password. Preserve that evidence for
reviewed recovery. Before creating the MariaDB database or account, the installer
records the exact target in `migration-pending` and marks rollback as `manual
recovery required`. Database setup can partially commit before application
migrations begin. Recover that state through a reviewed offline procedure.

Once Quickstart takes ownership of the panel configuration, systemd gates Apache,
the worker and the scheduler on installer acceptance. Those units stay stopped
through migrations. After candidate health checks, the live installer can start
them for the real HTTP acceptance probe. An interruption during that window
closes the gate and keeps `migration-pending` for offline recovery. Reboot cannot
reopen the window. A successful install atomically promotes the marker to the
root-private `runtime-accepted` receipt. MariaDB and PHP-FPM remain available
as system dependencies for diagnosis.

The scheduler runs on five-minute calendar boundaries and also starts two
minutes after boot. Its persistent calendar timer catches up on a missed run
after downtime. Acceptance includes a future scheduled invocation after reboot,
because an active timer can otherwise remain elapsed without running again.

The advanced `bootstrap.sh` path also uses hash-only initial identity and no demo
account seed. Legacy password-bearing saved configuration is refused, preserved
and requires reviewed offline migration; see [secret retirement](installer-secret-retirement.md).
No existing host credentials or files are automatically changed.

## Acceptance still required

Disposable VM checks must cover fresh install, successful admin login, wrong-password
rejection, external8080 rejection, loopback tunnel access, service restart/reboot,
repeat invocation, failure at package/release/database/migration/activation stages,
absence of plaintext admin passwords in logs/process arguments/environment/state,
and recovery instructions. Unit/mocked tests are **not** this VM acceptance.

References checked for the target/platform packages:
- https://documentation.ubuntu.com/release-notes/24.04/
- https://ubuntu.com/server/docs/how-to-install-and-configure-php/

- https://ubuntu.com/about/release-cycle (24.04LTS standard maintenance through May2029)
