# Check a website connection

Open a hosting service’s Launch checklist and choose **Check website connection**.
The connection workspace works with a custom site and does not require Builder.
Opening it only reads saved state. It keeps three observations separate:

- **Public DNS:** the hostname returned addresses admitted by the checker’s
  conservative public-address policy.
- **HTTPS connection:** one selected address completed a trusted TLS connection
  for the exact saved hostname.
- **Verification file:** that connection returned the exact current file.

These results describe one observation at its recorded time. They do not prove
overall availability, application correctness, native hosting isolation, backup
recovery or readiness to launch. Saved nameserver and certificate records remain
separate from observations, and failures retain their original result as they age.

## Owner workflow

1. Connect the intended primary domain in the service overview. The connection
   workspace always uses that saved target; it accepts no URL or port field.
2. Prepare a verification file. Download the plain-text attachment and keep its
   exact filename and contents. Its proof expires after one hour.
3. Place the file beside the site’s home page using the existing upload or
   deployment method. The filename is
   `sitecritter-connection-CHALLENGE_ID.txt`; the workspace shows the exact address.
   No extra folder or Builder conversion is needed.
4. Choose **Run check**. The synchronous check records its start before network
   work and its result afterward. DNS and HTTPS have separate time limits, with
   a combined transport budget below ten seconds. No background job is queued.
5. Read each result and follow its same-site next step. Correcting an external
   site, domain or certificate is a separate action. A current unexpired file can
   be checked again after the cooldown; there is no automatic retry or polling.

Replacing a valid file requires explicit confirmation. A new file invalidates
the old proof for later checks without deleting anything from the external site.
Changing the primary target also requires a fresh file. A completed earlier check
stays in history and never becomes evidence for the new target. Remove obsolete
verification files through the site’s existing deployment method when appropriate.

An interrupted or unconfirmed check is shown honestly. Refresh to inspect its
saved state before explicitly starting a new check when permitted. Replaying the
same recorded request never runs the observer again. Current owners retain their
history when a hosting service is paused; new actions require an active service
without a hold. No DNS, certificate, mail, publication, backup or native-runtime
state is repaired or activated by this workflow.

## Authority and stored data

Every action refreshes the active direct customer, role, service/customer binding
and singular owned primary domain. No support/admin switch or Builder enrollment
grants access. A nullable website identity is included in the target binding.
Authority and the active attempt are checked before observation and before saving
the outcome. No SQL transaction remains open during DNS or HTTPS.

Migration085 adds a service-keyed expiring challenge head and an operation ledger
with durable request keys. Prepare/reset receipts and check attempts share that
ledger; only check operations appear in observation history and rate counts.
The current file proof is available only through the authenticated attachment.
Audit records and rendered pages never include it. The ledger stores only fixed,
validated DNS/TLS/content codes and bounded structural metadata, with no response
bodies, remote headers, certificate diagnostics or address lists.

Checks have a service cooldown and an hourly customer limit. Different requests,
duplicate submissions, lost commit acknowledgements, replacement files and late
results are bound to the recorded revision, actor, target and challenge. Unknown
storage outcomes do not trigger an automatic network replay.

## Transport boundary

The app-owned resolver runs as a fixed local PHP CLI child using the server’s
existing DNS configuration, with bounded output and a three-second deadline.
It follows a bounded CNAME chain and rejects cycles or excessive depth. Every
returned A/AAAA address must pass the public-address policy before HTTPS starts.
IPv4 is preferred when both families are available; an IPv6-only site is supported.

The HTTPS request uses port443 and the fixed root filename, pins the selected
address, verifies the actual peer address, hostname and CA trust, and requires
TLS1.2 or later. On runtimes with the [cURL pre-request callback](https://curl.se/libcurl/c/CURLOPT_PREREQFUNCTION.html),
SiteCritter also checks the connected address and port before sending the file
request. Older runtimes retain address pinning and the post-transfer check.
Proxy environment variables, redirects, authentication, cookies
and response decompression are disabled. Header/body/connect/total limits apply.
Only an exact200 response with the current bytes passes the file observation.
Private, reserved, mapped, transition, documentation and platform-special addresses
are refused. No configurable provider, remote resolver or fallback bypass is added.

The policy and implementation were checked against the
[IANA IPv4](https://www.iana.org/assignments/iana-ipv4-special-registry/) and
[IPv6](https://www.iana.org/assignments/iana-ipv6-special-registry/) registries,
[libcurl address pinning](https://curl.se/libcurl/c/CURLOPT_RESOLVE.html),
[explicit proxy disabling](https://curl.se/libcurl/c/CURLOPT_PROXY.html), and
[Azure’s platform virtual address](https://learn.microsoft.com/en-us/azure/virtual-network/what-is-ip-address-168-63-129-16).
The new client releases its handle without the
[PHP8.5-deprecated curl_close](https://www.php.net/manual/en/function.curl-close.php).

## Verification

Unit and real SQL fixtures exercise authority, durable replay, concurrency,
expiry, staleness, replacement, incomplete attempts and atomic audit outcomes.
The actual DNS/HTTPS transport suite runs inside a disposable user/network/mount
namespace with no external route, local DNS and a private CA/TLS443 listener. It
does not modify the host resolver, CA store or listener. Owner browser fixtures
use typed structural observations and real routed responses; they do not claim
live customer login, provider or human usability acceptance.

Run `python3 tests/Integration/SiteConnectionTransportTest.py` on Linux with the
required local namespace, DNS, TLS and PHP tools. Run `php bin/test.php` and the
dedicated native database and browser suites in the CI lanes. No customer website
is contacted by these fixture tests or by deploying the release.


## Share a saved result when asking for help

From **Latest recorded check**, download a plain-text connection summary. It
includes the checked hostname, recorded time, freshness note, the three saved
results, and general next steps. It omits account details and verification-file
credentials. No new check is run, and the attachment is not proof of current
availability. Only the same authorized customer who can read the workspace can
request the summary; SiteCritter does not send or share it automatically.


## Compare saved checks

When two checks have completed against the same saved target and verification
file, the latest result lists any steps that changed status since the previous
saved check. You can also select an eligible earlier result from history and
return to the same history page and filter. The comparison is hidden while an
attempt is unsettled or the service is held. Replacing the file starts a new
comparison history for that file.

If both verification checks failed, the comparison also shows a change when
both checks have a saved HTTP response code and the codes differ. For example,
404 to 200 can mean the file is now reachable but its contents still do not
match. Follow the latest result's explanation; a successful HTTP response by
itself is not proof of verification. These are saved observations only;
opening the comparison runs no new check.

When supported by the current TLS library, a successful HTTPS step saves the
expiration timestamp of the leaf certificate actually presented during that
check. It retains no PEM, chain, fingerprint or issuer data. A file check can
still fail even if the HTTPS connection and observed expiration are trustworthy.
If the date cannot be extracted, the normal verification result remains
unchanged and no date is invented. This is a dated observation, not a guarantee
that the same certificate will be served later or that saved renewal records
were updated.

When a saved check found multiple public DNS addresses, the workspace and
private reports state how many it found and that HTTPS sampled only one.
Comparable saved checks also show a change in address count, even if the three
step statuses match. No address values are exposed. The count is not proof that
every address is current or serves the site.
