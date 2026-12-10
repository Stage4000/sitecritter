# Managed mail records in authoritative DNS

Before requesting generated mail DNS records with BIND enabled, configure MAIL_HOST as a real mail hostname, MAIL_IP as the actual IPv4 address for the mail ingress, and MAIL_DKIM_PUBLIC_KEY as the base64 public-key material only. Do not include the DKIM record prefix, PEM headers or private key. The generated DKIM selector remains default.

The managed-mail path rejects built-in examples, malformed settings and missing DKIM public-key material before creating a new zone for that request. Simulated fixtures still use their example data. An internal deployment may use a private IPv4 and a real internal DNS hostname. Passing these checks does not confirm that the address is reachable, that the public key matches your signer, or that existing mail DNS has been updated.
