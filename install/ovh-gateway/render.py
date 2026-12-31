#!/usr/bin/env python3
"""Render one isolated SiteCritter web gateway for review. Never activate it."""
import argparse
import base64
import binascii
from ipaddress import IPv4Address, IPv4Network
from pathlib import Path

PRIVATE = tuple(map(IPv4Network, ("10.0.0.0/8", "172.16.0.0/12", "192.168.0.0/16")))


def peer_key(value):
    try:
        decoded = base64.b64decode(value, validate=True)
    except (ValueError, binascii.Error):
        decoded = b""
    if len(decoded) != 32 or not any(decoded) or base64.b64encode(decoded).decode() != value:
        raise argparse.ArgumentTypeError("expected the peer's canonical WireGuard public key")
    return value


def web_config(bind, origin, ports=(80, 443, 8080, 8443)):
    http, https, internal_http, internal_https = ports
    return f"""# Rendered for the OVH gateway. No certificate or tenant data here.
global
    log stdout format raw local0
    user haproxy
    group haproxy
    maxconn 4096

defaults
    log global
    mode tcp
    option tcplog
    timeout connect 5s
    timeout client 120s
    timeout server 120s
    timeout check 3s

listen sites_http
    bind {bind}:{http}
    server office {origin}:{internal_http} send-proxy-v2 check inter 5s fall 3 rise 2

listen sites_https
    bind {bind}:{https}
    server office {origin}:{internal_https} send-proxy-v2 check inter 5s fall 3 rise 2
"""


def link_config(address, peer, public_key, endpoint=None):
    # wg-quick applies PostUp after setconf. Private keys stay local to the node.
    listen = "" if endpoint else "ListenPort = 51820\n"
    dial = f"Endpoint = {endpoint}:51820\nPersistentKeepalive = 25\n" if endpoint else ""
    return f"""[Interface]
Address = {address}/32
{listen}PostUp = wg set %i private-key /etc/wireguard/%i.key

[Peer]
PublicKey = {public_key}
AllowedIPs = {peer}/32
{dial}"""


def web_guard(interface, address, peer):
    """Scope filtering to the reserved addresses and interface, including when down."""
    web = 'tcp dport { 8080, 8443 }'
    replies = 'ct state established tcp sport { 8080, 8443 }'
    incoming, outgoing = (web, replies) if interface == 'office' else (replies, web)
    return f"""# Load before starting WireGuard. Retain through tunnel shutdown.
table inet sc_{interface}_web {{
    chain input {{
        type filter hook input priority -5; policy accept;
        iifname "{interface}" ip saddr {peer} ip daddr {address} {incoming} accept
        iifname "{interface}" counter drop
        ip daddr {address} counter drop
        ip saddr {peer} counter drop
    }}
    chain output {{
        type filter hook output priority -5; policy accept;
        oifname "{interface}" ip saddr {address} ip daddr {peer} {outgoing} accept
        oifname "{interface}" counter drop
        ip daddr {peer} counter drop
        ip saddr {address} counter drop
    }}
    chain forward {{
        type filter hook forward priority -5; policy accept;
        iifname "{interface}" counter drop
        oifname "{interface}" counter drop
    }}
}}
"""


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--public-ip", required=True, type=IPv4Address)
    parser.add_argument("--web-bind", choices=("loopback", "public"), default="loopback",
                        help="HAProxy only. Default to 127.0.0.1 on 18080/18443. "
                             "Use public only after planning the 80/443 handoff.")
    parser.add_argument("--gateway-link", required=True, type=IPv4Address)
    parser.add_argument("--office-link", required=True, type=IPv4Address)
    parser.add_argument("--gateway-public-key", required=True, type=peer_key)
    parser.add_argument("--office-public-key", required=True, type=peer_key)
    parser.add_argument("--output", required=True, type=Path)
    args = parser.parse_args()
    if not args.public_ip.is_global or args.public_ip.is_multicast or args.public_ip.is_reserved:
        parser.error("the gateway requires a dedicated global unicast IPv4 address")
    peers = args.gateway_link, args.office_link
    if peers[0] == peers[1] or not all(any(ip in net for net in PRIVATE) for ip in peers):
        parser.error("choose two distinct private RFC 1918 tunnel addresses")
    if args.gateway_public_key == args.office_public_key:
        parser.error("each node requires a distinct peer key")

    # sc-dev already runs Apache on 80/443. A private rehearsal still needs
    # the real gateway endpoint for the outbound WireGuard peer at RMS.
    proxy = (web_config(args.public_ip, args.office_link) if args.web_bind == "public"
             else web_config("127.0.0.1", args.office_link, (18080, 18443, 8080, 8443)))
    files = {
        "haproxy.cfg": proxy,
        "gateway.conf": link_config(*peers, args.office_public_key),
        "office.conf": link_config(args.office_link, args.gateway_link,
                                   args.gateway_public_key, args.public_ip),
        "gateway.nft": web_guard("gateway", *peers),
        "office.nft": web_guard("office", args.office_link, args.gateway_link),
    }
    try:
        args.output.mkdir(mode=0o700)
        for name, body in files.items():
            with (args.output / name).open("x", encoding="ascii") as stream:
                stream.write(body)
    except OSError as error:
        parser.error(f"could not stage a new bundle. Do not install partial output. {error}")
    print("Generated review files only. No WireGuard, DNS, mail or hosting changes.")


if __name__ == "__main__":
    main()
