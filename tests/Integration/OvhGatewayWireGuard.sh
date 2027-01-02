#!/usr/bin/env bash
# Run two disposable peers inside one disconnected network namespace.
set -euo pipefail
if [[ $EUID == 0 ]]; then
    echo "Run as an ordinary user with unprivileged user and network namespaces." >&2
    exit 1
fi
for tool in unshare nsenter ip nft wg wg-quick python3; do command -v "$tool" >/dev/null; done
root="$(cd "$(dirname "$0")/../.." && pwd)"
umask 077
work="$(mktemp -d /tmp/sc-ovh-fixture.XXXXXXXX)"
trap 'rm -rf -- "$work"' EXIT
export work root
unshare --user --map-root-user --net --fork bash -seu <<'NAMESPACE'
set -o pipefail
trap 'echo "Stopped at fixture line $LINENO"; wg show all latest-handshakes | cut -f1,3; wg show all endpoints | cut -f1,3' ERR
cd "$work"
[[ $(ip -o link show | wc -l) == 1 && -z $(ip route show) ]]
ip link set lo up
# Never contact this address. It belongs only to loopback inside the empty namespace.
ip address add 93.184.216.34/32 dev lo
for peer in gateway office; do
    wg genkey > "$peer.key"
    wg pubkey < "$peer.key" > "$peer.pub"
done
python3 -IB "$root/install/ovh-gateway/render.py" --public-ip 93.184.216.34 \
    --gateway-link 10.87.40.1 --office-link 10.87.40.2 --output staged \
    --gateway-public-key "$(cat gateway.pub)" --office-public-key "$(cat office.pub)"
for peer in gateway office; do
    # Keep both synthetic private keys and interface files inside the scratch directory.
    sed "s|/etc/wireguard/|$work/|" "staged/$peer.conf" > "$peer.conf"
    wg-quick up "$work/$peer.conf"
done
[[ -z $(ip route show default) ]]
[[ $(wg show office allowed-ips | awk '{print $2}') == 10.87.40.1/32 ]]
[[ $(wg show gateway allowed-ips | awk '{print $2}') == 10.87.40.2/32 ]]
# Trigger only an empty authenticated keepalive. No application data or external peer.
wg set office peer "$(cat gateway.pub)" persistent-keepalive 1
for attempt in {1..50}; do
    if [[ $(wg show gateway latest-handshakes | awk '{print $2}') -gt 0 &&
          $(wg show office latest-handshakes | awk '{print $2}') -gt 0 ]]; then
        break
    fi
    sleep 0.1
done
[[ $(wg show gateway latest-handshakes | awk '{print $2}') -gt 0 ]]
[[ $(wg show office latest-handshakes | awk '{print $2}') -gt 0 ]]
[[ $(wg show gateway endpoints | awk '{print $2}') == 93.184.216.34:* ]]
# Change the office source address as well as its stateful NAT mapping.
ip address add 192.0.2.67/32 dev lo
ip route replace local 93.184.216.34/32 dev lo table local src 192.0.2.67
original="$(wg show office listen-port)"
wg set office peer "$(cat gateway.pub)" persistent-keepalive 0
wg set office listen-port 21987
wg set office peer "$(cat gateway.pub)" endpoint 93.184.216.34:51820
wg set office peer "$(cat gateway.pub)" persistent-keepalive 1
changed="$(wg show office listen-port)"
[[ $original != "$changed" && "$changed" == 21987 ]]
for attempt in {1..50}; do
    if [[ $(wg show gateway endpoints | awk '{print $2}') == "192.0.2.67:$changed" ]]; then break; fi
    sleep 0.1
done
[[ $(wg show gateway endpoints | awk '{print $2}') == "192.0.2.67:$changed" ]]
# WireGuard keeps its encrypted transport in its birth namespace. Move the
# decrypted office side into an independent stack with its own routes and rules.
unshare --net sleep 60 &
office_pid=$!
backend_pid=
cleanup_peers() {
    if [[ -n $backend_pid ]]; then kill "$backend_pid" 2>/dev/null || true; fi
    kill "$office_pid" 2>/dev/null || true
    wait || true
}
trap cleanup_peers EXIT
for attempt in {1..50}; do
    if [[ $(readlink "/proc/$office_pid/ns/net") != "$(readlink /proc/self/ns/net)" ]]; then break; fi
    sleep 0.05
done
inside=(nsenter --target "$office_pid" --net)
[[ $("${inside[@]}" ip -o link show | wc -l) == 1 ]]
"${inside[@]}" nft -f staged/office.nft
nft -f staged/gateway.nft
ip link set office netns "$office_pid"
"${inside[@]}" ip link set lo up
"${inside[@]}" ip link set office up
"${inside[@]}" ip address replace 10.87.40.2/32 dev office
"${inside[@]}" ip route replace 10.87.40.1/32 dev office
[[ -z $("${inside[@]}" ip route show default) ]]
# Serve only synthetic data. Keep the private key files outside the web root.
mkdir site
echo fixture >site/status
"${inside[@]}" python3 -IB -m http.server 8080 --bind 10.87.40.2 --directory site >server.log 2>&1 &
backend_pid=$!
python3 -IB - <<'CLIENT'
import http.client
import time
for attempt in range(30):
    client = http.client.HTTPConnection("10.87.40.2", 8080, timeout=2)
    try:
        client.request("GET", "/status")
        response = client.getresponse()
        if response.status != 200 or response.read() != b"fixture\n":
            raise SystemExit("unexpected fixture response")
        break
    except ConnectionRefusedError:
        time.sleep(0.1)
    finally:
        client.close()
else:
    raise SystemExit("office fixture failed to start")
CLIENT
kill "$backend_pid"
wait "$backend_pid" || true
backend_pid=
"${inside[@]}" wg-quick down "$work/office.conf"
wg-quick down "$work/gateway.conf"
# Once the route disappears, a fallback route must never carry the peer traffic.
ip route add 10.87.40.2/32 dev lo src 127.0.0.1
python3 -IB - <<'CLIENT'
import socket
with socket.socket() as client:
    client.settimeout(1)
    outcome = client.connect_ex(("10.87.40.2", 8080))
    if outcome == 0:
        raise SystemExit("gateway did not refuse the fallback route")
CLIENT
nft list chain inet sc_gateway_web output | grep -Eq 'ip daddr 10[.]87[.]40[.]2 counter packets [1-9][0-9]* bytes [0-9]+ drop'
echo "PASS: isolated handshake, roaming IP and port, filtered HTTP across two stacks and closed fallback."
NAMESPACE
