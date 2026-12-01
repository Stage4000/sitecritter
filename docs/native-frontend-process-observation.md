# Protected Apache configuration capture

`frontend_process_observation.ProcessObservation` measures current Apache parent
identity, environment and protected configuration provenance. Its context holds
the complete configuration closure while the private cohort probe is used.
`frontend_serving_v2.ProfileProcessObservation` binds that capture to exact
protected acceptance/profile bytes and the current immutable source frame.
This is not proof of a historical load/reload or a complete serving observer.
No service/installer/default source selects it; direct CLI exits78 before imports.

## Version4 policy and fixed paths

Acceptance and profile require format4. Older/mixed profiles refuse; artifact,
manifest, proof and floor remain format2 at their existing fixed locations.
The new `apache_configuration` policy has exactly:

- `files`: static configuration path/SHA256 map, at most32 entries, including
  `/etc/sitecritter/apache-frontend.conf`. Paths are literal canonical `.conf`
  names below `/etc/sitecritter/`, excluding the reserved `frontend/` subtree.
- `environment_sha256`: exact approved kernel environment byte digest.
- `cohort_key_sha256`: SHA256 of the private64-character lowercase hex key,
  excluding the file's required single trailing newline. No key is in the profile.
- `worker_uid`: positive approved Apache worker UID.
- `probe_port`: exact independently approved private probe port.

All policy hashes are static; expressions, arbitrary paths and `$binding`
substitutions cannot supply code/config/environment/key approval. The existing
`expected.process.config_sha256` may use `$configuration_sha256`, derived by the
validator from this policy and current artifact/manifest. Both producer and gate
independently require this full provenance digest; a candidate-only hash refuses.

The master must use exactly the canonical Apache argv with `-f` selecting that
file and `-DFOREGROUND`. No alternative executable, extra flag or startup snippet
is accepted. Parent PID/start/all-UID/executable/argv, environment, root identity
and mount namespace are bracketed. The supported reader requires the same mount
namespace/root as the observer; private mount layouts have no permissive fallback.
Environment entries are bounded NUL-terminated unique valid names, with an exact
raw-byte digest. The value bytes are neither returned nor logged.

## Complete held include closure

Static configuration is a bounded literal include tree. Every approved file must
be reachable exactly once; cycles, duplicate or unknown includes refuse. Only
these derived dynamic inputs may escape the static set:

- `/etc/sitecritter/frontend/frontend.conf`: exact ordered Include lines for
  `/etc/sitecritter/frontend/generations/GENERATION/NAME`, derived from the current
  artifact's deny/panel/numerically ordered service fragments.
- `/etc/sitecritter/frontend/cohort-probe.conf`: exact private probe template for
  the current generation/manifest and independently approved key.

Each candidate fragment's full bytes/hash, ownership and mode are checked and
the ordered PHP-compatible candidate JSON digest must equal the manifest.
Fragments cannot introduce includes or module loads. Static declared module
paths must exactly match the accepted module subset, without duplicate loads.
Optional/variable/continued includes, macro use, Define/Undefine and LoadFile
refuse. This structural check does not replace independent semantic review of
the complete static bytes, generated directives and supported module set.

The key is read only from `/etc/sitecritter/frontend/cohort-probe.key`, exact
0600 and canonical encoding. Probe config is exact0600; other config is0644.
All held leaves are owned by root/group0, regular and single-link, below no-follow
owned non-writable ancestors. Reopened named identities and held metadata are
rechecked during probes and on exit. Bounds:64KiB per file/environment,8MiB total
config bytes,66 candidate fragments and32 static files. No directory discovery,
wildcard expansion, private-key output or ambient configuration is used.

The new private log directory is
`/var/lib/sitecritter/frontend-serving-v2/private/probe-log`, root/group0 mode0700,
with the existing private access-log policy. No path under a group-writable
`/var/log` ancestor is borrowed. Nothing creates that directory or moves live logs.
Its ancestors and held descriptor are also rechecked. The returned in-process
probe is usable only while its capture is active and only for the bound markers.
`capture.identity` supplies a freshly rechecked copy for other in-process scope
collectors while active; it is not a completed process scope or permission.

## Digest and lease semantics

The configuration fingerprint hashes canonical JSON containing the complete
static/selector/fragment path-to-measured-SHA256 map plus a private-probe
descriptor. That descriptor binds probe/key paths, the approved measured key hash
and the exact rendered probe-template digest with its key replaced by64 zeroes.
The actual private bytes must match the template rendered with the measured key.
This represents exact canonical secret-bearing bytes without exposing the key or
creating a profile -> manifest -> probe -> profile self-reference. It is a
provenance digest, not a concatenated raw configuration-file hash.

The profile wrapper requires protected acceptance/profile bytes unchanged before
and after the entire capture. Its default refuses before clock/filesystem access.
The scope remains unavailable until file cleanup and the final protected-policy
read succeed; failures invalidate both scope and probe. Independent kernel/file
checks and the shared boot-bound five-second lease cover the complete operation.
This is a cooperative expiry check, not a hard interrupt of a filesystem syscall.

## Verification and remaining requirements

Both CI lanes require the process suite:30 tests including two actual rootless
Apache cases. An owned temporary config tree is measured with the live parent,
environment, private cohort, mapped images and kernel listener scopes inside one
capture; changing config after a real nonce probe
invalidates the capture. Constructor-only owned-base/layout/UID substitutions are
explicit fixtures, not protocol fields, root ownership or independent approval.
Seam tests cover closure/path/module/permission/identity/environment/namespace/key/
template faults, policy races, cleanup failures, expiry and no early scope escape.
Serving tests reject the old candidate-only hash before SQL. Pinned imports
reject foreign/drifted process code, preserve shared types and default refusal.

The changed pinned native bundle has27 files; existing26-file or old-profile
acceptance cannot authorize it. Independent full profile/config approval and
controlled configuration-test/reload execution under current source/root leases
are still required. Current files and a matching nonce marker alone cannot prove
all directives historically loaded. Complete cutover/routing/FPM observations,
source/publication/guarded activation and original platform-managed Apache/FPM
full-site recovery remain open. No native runtime is installed/activated. Routine
customer backups remain Builder-only; mailbox/human acceptance is unverified.
