# Customer module recovery screens

Articles, Forum, Messages, Store, Paid Access, Media and Statistics share one
recovery panel and the existing panel appearance tokens. The response status
supplied by `Application::render()` is authoritative: 503 describes a temporary
load failure; 403 describes unavailable actions; 404 describes unavailable access
without identifying an unverified website or item. Existing controller statuses,
authorization and JSON responses are unchanged.

The only action opens `/dashboard` with GET. There is no reload, automatic retry,
POST replay or guessed website link. Editable modules advise keeping original
draft tabs open and checking saved state before repeating an interrupted action;
an error screen does not claim a write failed or succeeded. Exception text and
request-provided labels are not displayed. Source-owned module labels and useful
document titles remain available without JavaScript or illustrations.

Media retains its standalone, database-independent fallback when the normal
authenticated shell cannot render, with the same dashboard action label.

The PHP regressions check actual application rendering for all three statuses,
conflicting legacy flags, redaction, omitted Forum flags and routed Store
authorization/database failures. Native Chromium checks all seven panels in
light/dark appearance, forced colors and 320px/200% text without JavaScript,
including contrast, focus, target size, overflow and actual dashboard navigation.
These synthetic fixtures do not establish human usability, assistive-technology
acceptance, native hosting or provider delivery.
