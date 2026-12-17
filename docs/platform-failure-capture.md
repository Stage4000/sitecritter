# Private platform request failure capture

Opt-in and off by default. This captures errors escaping platform route dispatch,
not handled 4xx/5xx responses, PHP startup or fatal shutdown, worker jobs, or
customer site/JavaScript telemetry. It does not send alert emails.

On an isolated pilot, provision `storage/platform-diagnostics/` with mode
`0700` and its empty `requests.jsonl` with mode `0600`, both owned by the
platform PHP service account and on private local storage outside all webroots.
Enable `PLATFORM_FAILURE_CAPTURE=1` only after verifying that directory and
the approved log handling procedures. Do not share the file with clients.

The response remains HTTP 500. When a record is saved, the response contains a
random reference that an operator can find in the journal. Only a version,
reference, UTC timestamp, platform-request source, and coarse failure category
are saved. No error message, trace, file path, URL, request body, tenant ID,
cookie or other client data is captured.

The writer checks the pre-created file, uses a non-blocking lock, and stops
recording before 64 KiB. If storage is full, unavailable or busy, the same
generic 500 is returned without a reference. Operators should plan private
rotation and retention before enabling capture; the journal will not create,
rotate, send, or automatically delete files.

## Isolated verification

`php tests/Integration/PlatformFailureHttpWorkflowTest.php` runs the real
platform request entry point over an OS-assigned loopback HTTP port.
Its private synthetic journal verifies the generic 500 and opaque reference,
the authorized lookup and ordinary staff denial, the HEAD response, and
normal HTTP responses while the journal is locked. This is evidence for the
platform-side request boundary only, not a deployed collector or a hosted
client-site, native appliance, or retention acceptance test.

## Read the source coverage

The direct Super Admin Operator Alerts page distinguishes capture off, an
unavailable log, an empty current log, and retained request errors. This is a
read of the bounded current journal, not a probe of capture uptime. Failed Jobs
links to saved queue records; an attempt the worker could not persist may not
appear. Hosted client-site runtime coverage is not verified by either source.
The page adds no collection, permissions, or production setting changes.

## Find a reference

When capture is enabled, a direct Super Admin can open **Operator alerts → Look up an error reference** and enter the code from the 500 page. The lookup returns only the matching code, timestamp in UTC, and predefined error category. It neither opens raw exception details nor changes the alert queue or journal. A missing reference does not establish that the failure never happened. Requests made while the journal is locked, invalid, or unavailable return a retryable unavailable result rather than a partial record.

The blank lookup page also summarizes the current file by predefined category
and shows the latest saved UTC time. The summary distinguishes empty from
unavailable (including an unreadable, locked, or malformed file) and warns at
90% of the file limit so an operator can rotate it before collection stops.
It does not expose references or raw events in bulk. Counts are only for the
current file and do not establish capture uptime or coverage.

Future-timestamped records remain in retained totals so operators can account
for the file, but never become the latest saved error or count toward
recent history. An explicit warning asks the operator to check the clock.
No record is changed, deleted, or exported in this review.

A direct Super Admin can also browse the latest 25 fixed-field references in
the current journal and page backward in saved order. This makes a saved error
findable when its reference was not copied from the 500 page. The browser shows
only each opaque reference, UTC time and predefined category, and the existing
lookup opens one record. It does not read raw exception content, identify a
tenant or prove collection coverage. If the journal rotates and an older-page
cursor disappears, the page refuses to show a partial or misleading result;
start again from the latest saved references. Choose an error category to narrow the list before paging. Open a reference
and return without losing that category or the page. An empty category means
only that the current log has no saved matches. The aggregate JSON download
continues to omit all references and is not filtered by this browse choice.

## Hosted-site status signal (disposable fixture only)

Run `python3 tests/Integration/HostedErrorSignalTest.py --require-tools` as an
unprivileged user on a Debian/Ubuntu host with packaged Apache. Two disposable
loopback vhosts each return one intentional 503. The fixture checks the
configured source, Unix timestamp, and final HTTP status. A successful response
and an unmapped-host 503 produce no event, and no path, query, or user agent
is retained. A missing or non-private fixture sink is unavailable, not empty.

This proves that a minimal Apache-level signal is possible in this runtime.
It neither diagnoses PHP exceptions nor establishes live client telemetry,
retention, or tenant authorization. The isolated test does not modify SiteCritter
managed frontend profiles, reuse the deny-only probe log, or install a collector.
