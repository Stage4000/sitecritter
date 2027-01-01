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

## Returning to a submitted form

On a normal same-tab submission the visitor script also remembers the random
attempt value in the current browser history entry, keyed by the site and
page in the platform form action. This covers browsers that restore visible
fields on Back but discard the hidden field. The script leaves unrelated
history state alone. It adds no form text, address or phone number to history
state, the URL or web storage. Browsers may retain history entries across
restarts and may restore form controls independently.

Editing a field or resetting the form discards the remembered attempt when
history access permits. The visitor still chooses whether to send. A new tab,
a cleared entry, blocked history access or disabled scripts can prevent reuse.
If a receipt confirms that a message was saved, there is no need to resend it.
