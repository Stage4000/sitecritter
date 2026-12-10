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
This does not prove public delegation, actual CA reachability, or
production HTTPS activation; those remain separate pilot gates. The manual
rehearsal does not add packages or time to the regular CI workflow.
