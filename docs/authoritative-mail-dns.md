# Managed mail records in authoritative DNS

Before requesting generated mail DNS records with BIND enabled, configure MAIL_HOST as a real mail hostname, MAIL_IP as the actual IPv4 address for the mail ingress, and MAIL_DKIM_PUBLIC_KEY as the base64 public-key material only. Do not include the DKIM record prefix, PEM headers or private key. The generated DKIM selector remains default.

The managed-mail path rejects built-in examples, malformed settings and missing DKIM public-key material before creating a new zone for that request. Simulated fixtures still use their example data. An internal deployment may use a private IPv4 and a real internal DNS hostname. Passing these checks does not confirm that the address is reachable, that the public key matches your signer, or that existing mail DNS has been updated.

The BIND provisioning path requires a complete RSA public key of at least
1024 bits and recommends 2048 bits for new keys
([RFC 8301](https://www.rfc-editor.org/rfc/rfc8301.html#section-3.2)).
Set the base64 body of the public SubjectPublicKeyInfo or PKCS#1 RSA public
key without PEM markers. The check does not run for simulated fixtures.
If the value is rejected, replace it with the public key from your signer
before retrying. Do not share or publish the signing key.
