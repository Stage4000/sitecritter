# Public form attempt replays

A newly published contact form with JavaScript creates an opaque, random
attempt value when the visitor submits it. Repeated submits on that same
unchanged form carry the same value; editing a field starts another attempt.
This value is not authentication and does not bypass the current published
page check, form validation or request limits. Existing published pages,
no-JavaScript browsers and unkeyed API calls continue to work without it.

The message limit counts each textarea line break once. Browsers submit
a carriage return and a line feed for a single break. This adjustment
applies only to the length check. The inbox retains the original line
endings and exact retries must still match the stored message.

The inbox records only the digest of the attempt value, tied to its own site,
source page and published revision. If the durable message already exists,
an exact retry returns the same ordinary receipt without another message,
alert intent, or audit entry. Different text or a changed revision never
overwrites the saved message. An uncertain response is not a confirmation;
browser history may not preserve the attempt if the page is fully reloaded.
Applications must not retry unkeyed POSTs automatically.
