# Ubuntu 26.04 native component profile

This is an optional source-only profile. It neither installs nor enables any
native services, replaces Noble approvals, opens public admission, or
constitutes an independently accepted host. The default root control-plane
composition still uses the existing Ubuntu 24.04 trust and launcher policy.

For a database-backed FPM tenant, a separate version 3 install approval and
matching protected target manifest may name exactly `ubuntu-26.04-php8.5`.
The root-selected target resolver must explicitly select the same profile;
a v3 manifest alone cannot change it. The profile selects the fixed
`/usr/sbin/php-fpm8.5` path and `/usr/lib/php/20250925` MySQL modules. Artifact
hashes, effective systemd configuration, raw executable identity, and module
hashes must still agree before serving. The legacy v1/v2 artifact bytes and
journal plans contain no profile field and remain on the existing 8.3 ABI.
Mixing the two profiles is rejected rather than guessed or repaired.

A future TLS observer may separately select `ubuntu-26.04-cpython3.14` only
under a commissioned root profile that pins the interpreter, standard library
and extension bytes. There is no environment or request selector in native
code. The existing same-handshake verified-chain checks, hostname verification,
independent trust bundle, listener correlations and expiry apply unchanged.
An unrecognized or mismatched interpreter cannot fall back to a leaf-only
check, system trust, or an unverified chain.

On CPython 3.14, the native account check reads only the named account through
a bounded root-only libc shadow lookup, verifies the returned identity and
reports only whether the password field is locked. A missing result or
unexpected native pointer denies the account. Noble retains its existing check.

The disposable fixture can explicitly select this runtime on a real Ubuntu
26.04 guest without an external network interface. This changes the fixture
only. It still uses controlled admission and cannot authorize customer serving.
The worker bridge, root launcher, installation acceptance and complete protected
observer remain separate gates; no production runtime is migrated by this source.
