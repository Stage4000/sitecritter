# Saved DNS records download

From a website's saved DNS records, its signed-in customer can download the
currently displayed type/host result set as a CSV. It contains the saved zone,
type, host, value, TTL seconds and optional priority. Website, customer and
domain bindings are checked at the read, not inferred from request filters.
An assisted session cannot download it. No DNS record, domain, nameserver or
certificate is checked or changed; this is not a live zone backup or a
provider-import format.

Some text cells receive a leading apostrophe to keep spreadsheets from treating
them as formulas. Use the panel's individual Copy controls when exact DNS
strings are needed for manual entry. Invalid filters or more than 1,000 saved
records return an error, never a broadened or partial download.


Choose JSON when another tool needs the exact saved values rather than
spreadsheet-safe CSV text. Both formats use the same direct-customer,
current domain and selected website checks and the same type/host filters.
JSON preserves exact TXT whitespace, quotes, nulls and numeric TTL or
priority. The private attachment explicitly marks the snapshot as not
live-verified. It neither changes records nor certifies a provider import.
