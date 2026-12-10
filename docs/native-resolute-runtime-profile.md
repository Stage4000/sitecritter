# Ubuntu 26.04 native component profile

This is an optional profile for staging native service definitions while they
remain disabled. It does not enable any native services, replace Noble
approvals, open public admission, or constitute an independently accepted host. The default root control-plane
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

### Read-only deployment review

On an independently staged, immutable amd64 Ubuntu 26.04 test image,
`/usr/bin/python3.14 -I -S -B /usr/lib/sitecritter/native/native_install.py --review-disabled-resolute`
checks a separately prepared, root-owned mode-0600
`/etc/sitecritter/native.profile.review.json`. The exact review receipt has
integer version 2, purpose `review-disabled-native-profile`, runtime profile
`ubuntu-26.04-amd64`, and complete SHA-256 maps `bundle`, `files`, and
`dependencies`. Measure and review those maps independently of the staged
system. The checker never creates a receipt or assumes acceptance from the OS
version, local paths, or environment. It verifies the complete staged bundle
before loading the renderer, then compares all disabled template bytes and all
13 immutable dependency files. Success prints the reviewed profile name only.

This is a review receipt, not authorization to install or activate. The
legacy installer rejects candidate files and does not read the review receipt.

### Stage the reviewed definitions, disabled

For a fresh **disposable** Ubuntu 26.04 amd64 appliance, the operator can
separately authorize the immutable staged bundle with a root-owned mode-0600
`/etc/sitecritter/native.resolute.install.json`. This receipt has integer
version 2, purpose `install-disabled-resolute-native-source`, runtime profile
`ubuntu-26.04-amd64`, the complete `bundle` and `files` hash maps, and
`review_sha256` over the exact separately reviewed receipt bytes. The pinned
system dependencies are rechecked; the native role accounts must already exist.

Run `/usr/bin/python3.14 -I -S -B /usr/lib/sitecritter/native/native_install.py --install-disabled-resolute`
only after those independent approvals. The only writes are the existing
exclusive root-private installer journal and seven version-pinned disabled
definitions. An existing install, interrupted attempt, already-accepted runtime,
or changed receipt is refused; there is no overwrite, repair, or retry switch.

The runtime config stays `enabled:false`. No acceptance file is produced and no
units are enabled or started. Neither receipt validates live service, PHP/DB
worker lifecycle, tenant isolation, or recovery. The root runtime still rejects
the review-only Ubuntu 26.04 profile as an active service; committing and
verifying the independent protected runtime remains a separate launch gate.

### Prospective routing proof inputs

Profile version 5 explicitly distinguishes the repeatable, protocol-bound
`marker_sha256` of the verified FPM identity from each measured response's
`challenge_body_sha256`. Neither digest substitutes for the other. Positive
HTTP and HTTPS routes must contribute separate non-replayed challenge digests;
the producer refuses any that overlap the preceding validated proof. Version 4
retains its earlier exact matching rules and does not adopt these fields.
Version 5 leaves held and negative case schemas unchanged.

This verifies the proof shape and archived binding. It does not supply the
missing root observer or independently approve its measurements. In particular,
the private positive response proves its protocol and FPM marker, not the
measured authorizer generation in the complete routing scope.


### Generation-bound positive route intake

The optional private prospective pair can require a separate authorizer receipt
for each HTTP and HTTPS marker. A trusted observer supplies only the matching
challenge digest, destination, protocol, service/customer IDs, admitted
generation and boot-clock observation. Mismatched, denied, or out-of-window
receipts invalidate the pair. A tenant response still cannot attest to the
authorizer. The unbound diagnostic path is unchanged. This interface is not
selected by any runtime config and is not a complete routing observation: an
independently pinned FastCGI receipt reader and the negative route cases still
need to be brought together on the protected guest.
