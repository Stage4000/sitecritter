# Native DNS cutover evidence

A recursive or child-zone NS answer does not prove the parent has delegated the
zone to those nameservers. The opposite also matters: correct delegation is not
proof that every delegated authority has loaded the expected zone.

## Disposable component proof

Run from the reviewed checkout with already available BIND (`named`,
`named-checkconf`), `dig`, `ip`, and `unshare` on a Linux environment that
permits unprivileged user and network namespaces:

```sh
bash bin/prove-dns-delegation-lab.sh
```

The script takes no domains or server addresses. It starts temporary BIND
processes for `app.lab.invalid.` in a private, route-free loopback namespace,
restarts all of them between cases so the recursive cache cannot leak, and
cleans up on exit. It refuses to run if isolation is unavailable; do not use
sudo or substitute an existing DNS server. The three expected PASS lines prove:

1. A fresh resolver and the intended children return the expected NS set even
   though the direct parent referral still contains the old nameserver.
2. The corrected referral looks good while one intended authority still
   serves the old NS set with an authoritative answer.
3. The corrected parent referral and both direct authoritative answers agree.

This is a manual component test; it does not alter CI, app state, served zones,
registrar configuration, or protected pilot acceptance.

## Evidence for a separately approved live pilot

| Claim | Evidence to retain | Keep the gate open when |
| --- | --- | --- |
| Parent delegates the correct zone | UTC time, requested apex, source of parent authority discovery, queried parent IP, response status, exact apex NS referral set, expected nameserver set and necessary in-bailiwick glue. Use the actual parent zone cut, not a hostname obtained by chopping off one label. | Any checked parent disagrees, the referral is missing or ambiguous, or only a recursive/child response is available. |
| Every intended nameserver serves the zone | Direct nonrecursive responses by endpoint for each intended nameserver, with authoritative flag, apex NS and SOA serial from the expected release, plus the zone records required for that release. | A server times out, is non-authoritative, serves the wrong serial or records, or not all intended servers were checked. |
| The site reaches the intended runtime | Independent customer-path DNS and HTTPS for the exact hostname, with expected address, certificate identity and content marker. | The response is cached/stale, belongs to another hostname, or proves reachability but not identity. |

Record each row independently as passed, failed, or not checked. Preserve the
previous known-good state and keep the [protected native pilot](native-single-server-pilot-acceptance.md)
open until all of its own gates have evidence. Do not present the synthetic lab
as proof of production readiness, propagation, DNSSEC, glue correctness, or TLS.

Background: [RFC 1034 §4.2.1](https://www.rfc-editor.org/rfc/rfc1034.html#section-4.2.1)
describes the distinction between the delegation data in the parent and
authoritative data in the child.
