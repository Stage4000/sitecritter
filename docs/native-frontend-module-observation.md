# Mapped Apache module images

`frontend_module_observation.ModuleObservation` supplies a read-only mapped-code
component for the dormant v2 observer. Its `modules` scope facts contain `modules`,
a map of approved `/usr/lib/apache2/modules/mod_*.so` paths to measured SHA256
digests, plus `executable_images_sha256`, the SHA256 of the sorted canonical ASCII
JSON map of every measured executable image path/digest,
bracketed by boot-time measurements. It cannot approve a profile, publish a
serving proof, start/reload Apache or activate a runtime. Direct CLI exits 78.

The process facts, expected module set and complete executable-image closure
are trusted in-process inputs, never request fields. There is no production
inventory-discovery/approval generator. A future full observer must bind that
closure to independent accepted policy and hold its root/source lifecycle leases.
The existing v2 profile alone does not yet supply that additional image approval;
this component does not complete the full profile/observer composition.

The collector opens one numeric `/proc/PID`, brackets PID/start/all-UID/executable/
argv identity, records and brackets the mount namespace, and requires the same
filesystem root as the observer. A private service mount namespace is supported
only while each mapped image still matches the protected backing descriptors.
It reads the kernel memory map, retaining every executable
file mapping and every Apache module segment. The complete executable-image set
must exactly equal the accepted closure. An extra library outside Apache's module
directory cannot disappear merely because its name does not start with `mod_`.
Every module must have executable backing, with no additional mapped module.

For each image, the collector opens the canonical distribution pathname through
root-owned, non-writable, no-follow ancestors. Leaves must be root-owned regular
single-link files without group/other write access. Held descriptors supply
complete hashes and metadata; their device/inode must match every corresponding
kernel map segment. Named-file/ancestor identity, all relevant maps, filesystem
context and process identity are rechecked before success. Replacement at the
same pathname, deleted names, aliases/escaped paths, missing/inaccessible reads,
changed segments or identities and permission drift refuse the whole observation.
No partial facts or cached success are returned.

Anonymous or writable executable mappings refuse. Only exact kernel `[vdso]` and
`[vsyscall]` entries are exempt from file-image approval; their form is checked.
Non-executable heap/data allocations are not treated as newly loaded code.
The supported conservative distribution layout uses canonical `/usr/` paths;
unusual layouts, deleted mappings and JIT code have no permissive fallback.

Bounds are 4 MiB/16384 map rows, 256 executable images (at most 128 Apache modules),
64 MiB per image and 128 MiB total image bytes. The shared five-second lease
includes reads, hashing and final checks. Expired/rebooted measurements refuse;
this is not a hard interrupt of a blocking filesystem syscall. Current native
defaults still select unavailable capabilities.

## Meaning and limits

Memory maps describe mapped objects, not Apache's active module registry.
`LoadFile` can map additional libraries, while `LoadModule` also registers an
Apache module. These facts measure approved backing-file bytes and mapped-image
coverage; they do not prove registration, directives, private copy-on-write memory
integrity or functional handlers. Built-in code is bound through the independently
verified executable digest. Serving approval binds the complete
image list and digest; the optional `ProfileModuleObservation` component reads
that exact protected policy before/after measurement, derives its inputs from
the profile and brackets the entire operation in the lease. Older profile and
acceptance versions refuse; current profile/acceptance format4 also binds protected
configuration provenance. Existing artifact/proof/floor formats remain v2.
This component supplies only the mapped-image scope. Accepted full config/profile
parsing, current worker
cohort/drain, cutover, listener/TLS/routing probes and all root/source leases remain
mandatory. This does not replace those scopes or defend against hostile root/kernel
changes after the snapshot. No target memory is read, no `apache2 -M` subprocess
is invoked, and no customer HTTP request is sent.

The mapped-image collector is part of the current27-file pinned native inventory.
Old26-file acceptance documents cannot authorize this changed bundle. Import is through
the verified serving closure, preserving shared admission/listener types and
refusing ambient/replaced module bytes. No service entry chooses this collector.
Fresh independent acceptance and the original protected disposable Apache/FPM
full-site restore gate remain open. Routine customer backups stay Builder-only;
mailbox coverage is unverified.

## Verification

Run `python3 tests/Integration/FrontendModuleObservationTest.py --require-tools`
as an unprivileged Linux user. Explicit parser/race/storage fakes exercise limits,
unknown/missing images, extra non-executable module segments, anonymous/deleted/
writable executable maps, inode/path substitution, process/namespace drift,
hash/permission faults, snapshot inputs and expiry. Actual distribution-file
descriptors verify the protected reader. Owned temporary Apache processes measure
their configured module set, reject an extra real `LoadModule`, reject a separate
`LoadFile` OpenSSL library outside the module directory, and refuse a dead process.
Fixture dependency pins are observed locally for these owned processes; they are
not independent acceptance of a production image closure. Their rootless ports
do not establish protected listeners, FPM isolation or complete serving/recovery.
Both CI lanes explicitly run this suite; pinned-loader cases also reject foreign
or changed collector modules before executing their bytes.

Both lanes also run `python3 tests/Integration/FrontendImageProfileTest.py
--require-tools`. It checks strict versioning, exact approval binding, changed
nonmodule libraries with unchanged modules, protected-reader races, lease/boot
failure and real owned Apache measurements under explicit fixture profiles.
The serving suite checks a mismatched closure digest is rejected before SQL.
These fixture profiles are test data, not independently accepted host policy.

Primary references: [Linux mapped-region fields](https://man7.org/linux/man-pages/man5/proc_pid_maps.5.html),
[mapped-file link permissions](https://man7.org/linux/man-pages/man5/proc_pid_map_files.5.html),
and [Apache LoadModule/LoadFile semantics](https://httpd.apache.org/docs/2.4/mod/mod_so.html).
The reader does not require privileged `map_files` dereferencing: it correlates
the maps' device/inode with protected held backing-file descriptors instead.
