# Private DNS-01 certificate rehearsal

Run this from the repository on a disposable Linux test computer with stock
BIND, Certbot and its RFC 2136 plugin, and the [Pebble test CA](https://github.com/letsencrypt/pebble).
The test checks the real PHP certificate adapter, not simulated issuer output.
It creates no production credentials, installs no packages, contacts no public
DNS or CA, and adds no test certificates to system trust.

    unshare -Urn bash tests/Integration/native-acme/prove.sh

If needed, point SC_BIND_BIN, SC_CERTBOT_BIN or SC_PEBBLE_BIN at local
trusted binaries. Use an already isolated test guest if user network namespaces
are unavailable. The fixture refuses to start with non-loopback networking.
It uses a fresh process-private OpenSSL certificate bundle for the test CA's
HTTPS endpoint, a new exact-label RFC 2136 key and disposable Certbot state.

The check issues and renews a certificate for the apex and wildcard. It
requires fresh DNS-01 validations at both stages, a different leaf serial and
the exact SANs, dates and matching key. It verifies that each challenge is
removed, rejects a certificate request whose challenge falls outside the DNS
key's grant, and checks that an unrelated TXT record remains unchanged.
The fixture also starts a loopback-only OpenSSL listener using Certbot's live
lineage. It compares the on-disk and served leaf fingerprints before renewal,
after renewal and after restarting that listener. It then runs the real renewal
worker, recording a synthetic delivery hold after Certbot exits but before
SiteCritter can save the replacement. It verifies that the worker rejects
publication and leaves the saved certificate and success history unchanged.
The final marker reports whether the lineage nevertheless advanced and the
restarted listener served an uncommitted leaf, or whether both disk and served
leaf kept the approved version. An advanced lineage is an unresolved
publication gap, not a passing rollback gate.

This measures a synthetic listener restart, not the appliance vhost's reload
or reboot behavior. Before accepting HTTPS recovery on a protected test
appliance, independently identify its effective certificate paths, renewal
timer and deploy hooks, then compare the actual served fingerprint and saved
evidence after successful and rejected publication. This fixture does not prove
public delegation, actual CA reachability, or production HTTPS activation.
The manual rehearsal does not add packages or time to regular CI.
