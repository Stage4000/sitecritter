# SiteCritter web gateway

The first test gateway is **sc-dev**, an existing OVH host. Wait until the SiteCritter hosting server is running on the isolated RMS network before connecting the two hosts or using sc-dev as a gateway. RMS initiates WireGuard to sc-dev. The RMS Apache server selects the customer site and terminates TLS. Development keeps its separate Cloudflare Access route. A fixed public gateway address allows ordinary A records for customer domains.

The initial rehearsal is private. Early customer use requires measured capacity, proven separation from development, tested DNS, mail and recovery, and release approval. Hillsboro is an optional replacement if sc-dev falls short. Obtain approval for any new costs before ordering.

The renderer produces review files only. It cannot change the hosting adapter, issue a certificate, update DNS, start billing or put a customer online. An HAProxy health check confirms a transport connection only. Continue to require the [native pilot](native-single-server-pilot-acceptance.md) and a separate-target recovery on the same service.

## Prerequisites

1. Review the existing sc-dev service without making changes. Confirm fixed IPv4, PTR management, incoming TCP 25 for MX service, a viable outbound mail path, bandwidth accounting, transit limits and independent secondary DNS. Treat 500 Mbps as a planning estimate. Check the actual contract separately from adapter speed.
2. Reserve two private host addresses outside office, provider and tenant ranges. Record one gateway ID, one server ID and their private addresses. Site assignments belong to the server. Moving a gateway must preserve the website and service identities.
3. Use a dedicated hosting network isolated from office devices. No inbound office router rules, public listener on the office IP, site-to-site LAN routes, default route changes or forwarding between office devices and the tunnel. Each peer has just one /32 route.
4. Keep the private administration path and test environment separate from the customer gateway. Store each private key on its own machine only, root-owned with mode 0600. The renderer takes public keys only. Never copy keys into evidence, source control or Trello.
5. On the actual RMS server verify private administration from changing client addresses, local recovery access, network isolation, a cold restart, the web stack and a synthetic worker job. Keep enrollment off. The gateway test waits for RMS readiness and the sc-dev review.

## Safe use of the shared gateway

- The sc-dev Apache configuration already listens on wildcard ports 80 and 443. Preserve the development Access tunnel, its local listener, current applications and certificate renewal paths. Keep the gateway identity, keys, service account, logs and customer traffic isolated from development. Review the trust boundary before using a development server for paying customers.
- Check available disk space, inode capacity, retention, queue sizing, rate limits and alerting before starting. Allow for an RMS outage and sustained log growth. Resolve storage pressure before accepting mail. Do not remove existing data to make room without a separate review.
- After RMS is ready, use only synthetic domains and data through the loopback web profile. Confirm that ports 18080 and 18443 are available locally. Local users on the gateway can reach loopback. Keep the test limited to trusted operators. Verify Apache and Access before and after the rehearsal. A private test does not demonstrate public reachability.
- Only after the private rehearsal, map every current listener, virtual host, DNS binding and certificate dependency. Rehearse a reversible handoff on a disposable host. To use a separate IP, first confirm that existing wildcard listeners will not also claim it. Otherwise preserve existing services on reviewed private listeners and plan the public handoff in an approved maintenance window. If this cannot be done safely, keep the rehearsal private and evaluate a dedicated gateway.
- Do not rebuild, restart or repurpose the live development host during a rehearsal. To reverse a private rehearsal, stop only the dedicated test proxy and peers, retain route guards, then confirm the original Apache and Access configuration remains healthy.

## Prepare the web configuration

On a trusted workstation with Python 3.10 or newer, supply the assigned IP and public keys from the deployment inventory. The private addresses below are examples and must be checked for local conflicts. Choose a new, private output directory.

```bash
python3 -IB install/ovh-gateway/render.py \
  --web-bind loopback --public-ip "$GATEWAY_IPV4" \
  --gateway-link 10.87.40.1 --office-link 10.87.40.2 \
  --gateway-public-key "$GATEWAY_PUBLIC_KEY" \
  --office-public-key "$OFFICE_PUBLIC_KEY" \
  --output "$NEW_REVIEW_DIRECTORY"
```

| File | Placement after review | Checks |
|---|---|---|
| gateway.conf | Gateway WireGuard interface named gateway | Reads /etc/wireguard/gateway.key. Only this peer has a fixed UDP listener on 51820. |
| office.conf | Hosting WireGuard interface named office | Reads /etc/wireguard/office.key. The office initiates the connection and maintains the NAT binding. |
| gateway.nft and office.nft | Each peer receives only its matching filter | Require the named interface, reserved address pair and web ports. Deny forwarding and fallback routes. |
| haproxy.cfg | Dedicated gateway HAProxy service | Check the loopback bindings, private target and dedicated service account. Validate with haproxy -c -f before use. |

The default `--web-bind loopback` renders HAProxy only on 127.0.0.1 ports 18080 and 18443. The public IP supplies the WireGuard endpoint for RMS. The WireGuard service still needs its approved UDP listener on the gateway when activated. To prepare public review files later, use `--web-bind public` and a new output directory. This explicitly selects the assigned IPv4 address on 80 and 443. Never apply that profile while Apache owns those sockets.

Apply this configuration only on an isolated, approved deployment. Do not overwrite shared resolver, BIND, HAProxy or WireGuard settings. Check each host's rules with `nft -c -f` before loading them through the site firewall manager. Use a fresh table on each host. Review any previous table for atomic replacement. Never flush the shared ruleset. Load the filters before starting the peers and retain them even when a peer stops. These supplemental filters assume exclusive use of the reserved addresses and interface names. They do not configure a base firewall. Apply default-deny host policy separately, allowing UDP 51820 on the gateway for the approved link, established replies and private administration. Introduce public web ingress only at an approved handoff. Keep office WAN ingress closed.

Bring up the gateway peer first. Confirm the single-peer route and authenticated handshake on both ends before starting the web gateway. Confirm the tunnel survives boot and loss of the office address.

### Apache integration

Use separate private listeners on the hosting peer, 8080 for HTTP and 8443 for HTTPS. Bind them only to the hosting peer's tunnel address and restrict their incoming traffic to the gateway peer and WireGuard interface. Load mod_remoteip and set `RemoteIPProxyProtocol On` consistently on all virtual hosts sharing each of these listeners. Never enable it on a public or administrative listener. Do not trust client-supplied forwarding headers.

Retain the native frontend's host inventory, default deny, per-tenant authorization, hold and TLS checks. Keep cleartext and TLS ports distinct. Update the reviewed native listener and module inventory before accepting this new layout. The loopback test uses independent synthetic virtual hosts. It does not certify the live native renderer or grant activation. The primary and www names each require valid bindings and certificates. Confirm client address attribution in Apache and in application rate limits.

### DNS, mail and recovery boundaries

SiteCritter controls BIND publication. Publish the gateway address as the website target, with an independently reachable secondary nameserver. Confirm parent referral, both serials, individual A and MX answers and TLS renewal after a DNS change. Preserve existing records and unrelated domains. No CNAME flattening is required.

The web filters intentionally permit only web traffic. Provide separately reviewed rules or dedicated private links for DNS transfers and mail. Require authenticated zone transfers. Keep the office LAN off all peer routes.

| Mail flow | Required path |
|---|---|
| Internet to SiteCritter | The MX hostname resolves to the fixed gateway. Its Postfix relay accepts incoming SMTP on TCP 25 for validated recipients only. Queue on durable storage when the office is offline. |
| Gateway to mailboxes | Deliver through a dedicated private route to the hosting server. Keep native Postfix and Dovecot, account holds, quota accounting and webmail. Verify queued delivery when the office reconnects. |
| SiteCritter to other providers | The gateway sends to recipient MX hosts on TCP 25. Check PTR and forward DNS on the actual sending IP. |
| Optional outbound relay | If direct delivery is unavailable, evaluate authenticated submission over TCP 587 with verified STARTTLS. Get explicit approval for any service and its cost. Inbound MX still needs port 25. |

Confirm both directions of SMTP for the actual sc-dev service. If evaluating a replacement VPS, check the exact offer because the OVH [VPS FAQ](https://docs.us.ovhcloud.com/en/bare-metal-cloud/vps/faq) and [mail guide](https://docs.us.ovhcloud.com/en/bare-metal-cloud/dedicated-servers/mail-sending-optimization) conflict on default port 25 restrictions. Distinguish [server delivery from submission](https://www.rfc-editor.org/rfc/rfc6409.html). Verify the actual egress and envelope with the [mail admission procedure](native-mail-admission.md). The application currently requires a single verified IPv4 sender and a supported SPF policy. Multiple shared outbound addresses or include-only SPF do not meet this profile. Test authorized delivery, bounces, outage and queue recovery, mailbox access and a complete restore with approved recipients before opening enrollment.

Confirm recovery from a different machine, including database rows, files, mail, keys from their approved store and encrypted offsite copies.

## Reproduce the isolated checks

Use an ordinary Linux user with HAProxy 2.8+, Apache 2.4 and its Ubuntu modules, OpenSSL, Python, WireGuard tools, nftables, nsenter, iproute2 and unprivileged network namespaces enabled. The HAProxy executable can also be supplied through the HAPROXY environment variable. These isolated checks do not connect to the RMS server or activate a gateway.

```bash
python3 -IB tests/Integration/OvhGatewayTest.py
bash tests/Integration/OvhGatewayWireGuard.sh
```

The first suite checks invalid inputs and non-overwrite behavior, then runs real HAProxy and Apache on random loopback ports. Ten requests verify distinct sites, held and default refusal, client IP propagation, verified TLS and neighbor continuity. The second test uses temporary keys in isolated network namespaces. It checks the routes and a change of source IP and UDP port, carries HTTP between two separate network stacks using the generated filters, then verifies a packet drop on a fallback route after shutdown. Both tests clean up their processes or namespace on exit.

## Before enabling a customer

- Measure RMS-to-sc-dev latency at busy and quiet times. Prefer under 20 ms. Record the actual simultaneous upload and download, CPU, p95 request time, error rate and spare office capacity. Calculate capacity from sustained performance with development and office traffic present. Never assume that copying traffic through a proxy halves an advertised rate.
- Rehearse at twice the forecast peak. Set a sustained utilization alert at 70% of measured usable capacity. Record a second-gateway assignment plan. A single gateway is a failure point.
- Exercise an actual IP change, office outage, gateway replacement, cold boot, certificate renewal, suspension and separate restore. Verify both authorities and the mail queue during outages. Stop on an unexplained discrepancy.
- Record the last working release and exact gateway configuration before changes. Pause admission and new orders on failure. Restore the previous approved pair of gateway and listener configurations, verify native holds, sites, mail, DNS and job state, then reconcile writes and payment events before resuming. Never replay an uncertain provider action automatically.

## Listener handoff and reversal

The development host is currently a **hold** for gateway activation.
Apache owns both wildcard web ports. The protected test application uses
a separate loopback listener with a required Access audience at the tunnel.
The legacy HTTP virtual host also serves the certificate webroot. The tunnel
does not depend on that legacy certificate. Record the certificate owner and
verify a private renewal or retirement plan before changing the HTTP listener.

1. Record the active Apache sites, listeners and service dependencies. Keep
   private copies of the working listener configuration, certificate references
   and service enablement state. Confirm independent administrative access.
   Leave the tunnel DNS, audience, fallback and its loopback listener unchanged.
2. First rehearse on a disposable host. After RMS commissioning, use the
   default loopback profile for the private trial. Require working HTTP and TLS
   for two synthetic tenants, correct client addresses, a held tenant, intact
   development access and a tested rollback before considering public ports.
3. Inventory all existing wildcard virtual hosts. Assign every continuing
   service a tested replacement path and resolve webroot renewal first.
   If any service still needs those wildcard listeners, stop the handoff.
   Do not remove a listener or claim a second address on the assumption
   that all existing sites have moved.
4. In an approved change window, keep customer DNS unchanged. Validate both
   configurations, restrict Apache to the retained addresses, confirm the
   intended address and ports are free, then activate the candidate proxy.
   Check the synthetic sites, Admin sign-in, blocked anonymous registration,
   legacy services, disk reservations, logs and rollback access again.
5. On any failed check, stop only the staged proxy, confirm that it released
   the target listeners and restore the recorded Apache configuration.
   Validate configuration before reloading. Recheck the original listeners,
   private origin and Access enforcement. If those checks fail, keep the
   affected service closed and escalate. Never revert to unprotected DNS.

### Storage acceptance

Measure peak log growth, the configured outage window, mail ingress including
attachments and temporary backup space on **each** filesystem. Reserve enough
space for the worst concurrent use, retention and the operating-system margin.
Record the volume owner, byte and inode thresholds, monitored free capacity,
alert destination and a recovery drill. Stop admission when a reservation
cannot be met. Test queue pressure on disposable storage. Do not delete
development data, backups or queued messages to manufacture headroom.
