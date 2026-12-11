# Review saved DNS before an authoritative cutover

Run the read-only inventory from the application checkout with an authorized database connection:

~~~sh
php bin/dns-publication-inventory.php
~~~

The command reports zone, domain, and record IDs for mismatched saved bindings; malformed A or AAAA addresses; and documentation, loopback, or unspecified addresses. It also checks saved IPv4 targets on website zones. Output omits hostnames and address values. It does not contact DNS, replace zone files, or verify public delegation.

Each page covers up to 100 zones. If the output's next_after_zone_id field has a value, run the command again with that value as --after-zone=N. Exit 0 means the current page has no findings. Exit 2 means the current page has findings. Exit 64 means invalid command usage; exit 75 means the inventory could not be read. A clean inventory does not establish that addresses are reachable or that the public zone is ready.
