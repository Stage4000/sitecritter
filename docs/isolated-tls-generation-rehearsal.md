# Isolated serving-generation rehearsal

Run the existing private DNS-01 rehearsal in a fresh loopback-only network
namespace. The serving-generation checks operate inside that rehearsal's
temporary directory and restart only their own OpenSSL listener. They copy
the two fixture leaf/key pairs into separate generation directories; the
listener reads the currently selected pair rather than Certbot's live path.

Three distinct outcomes are checked using a new local handshake in each case:

1. A pinned candidate mismatch refuses to change the serving selector.
2. An injected post-switch fingerprint mismatch restores the previous selector
   and confirms that a restarted listener serves the previous leaf.
3. A matching candidate switches to the second generation and still serves
   the same leaf after a further listener restart.

This demonstrates generation selection and rollback in a fixture, not
authority for a production reload. It does not prove that Apache uses these
paths, enforce generation authority, guarantee crash durability, or represent
a root coordinator. The protected appliance must independently confirm the
generation, vhost and exact certificate before treating real activation or
rollback as complete.
