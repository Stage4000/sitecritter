"""Same-handshake TLS measurement for the dormant native serving observer.

Only local numeric endpoints corroborated by fresh kernel listener evidence are
probed. Trust bytes are separately approved constructor composition. This scope
does not install certificates, publish proof or supply an activation capability.
"""
if __name__ == '__main__':
    raise SystemExit(78)

import base64
import dataclasses
import hashlib
import ipaddress
import os
import re
import socket
import sys
import time

import request_admission as admission


MAX_TRUST = 4 * 1024 * 1024
MAX_TRUST_TOTAL = 8 * 1024 * 1024
MAX_CHAIN = 1024 * 1024
MAX_CERTIFICATES = 64
MAX_TARGETS = 6401  # v2's 64 services * 100 names, plus the panel.
CONNECT_SECONDS = 2.0
RESOLUTE_TLS_ABI = 'ubuntu-26.04-cpython3.14'
NOBLE_TLS_RUNTIME = ((3, 12), '/usr/lib/python3.12/ssl.py',
                     '/usr/lib/python3.12/lib-dynload/_ssl.cpython-312-x86_64-linux-gnu.so')
RESOLUTE_TLS_RUNTIME = ((3, 14), '/usr/lib/python3.14/ssl.py',
                        '/usr/lib/python3.14/lib-dynload/_ssl.cpython-314-x86_64-linux-gnu.so')
PEM = re.compile(rb'\s*-----BEGIN CERTIFICATE-----\s+([A-Za-z0-9+/=\r\n]+)-----END CERTIFICATE-----\s*')


def refuse(code):
    raise admission.Denied('frontend_tls_' + code)


def positive(value):
    return type(value) is int and 0 < value <= admission.MAX_ID


@dataclasses.dataclass(frozen=True)
class Trust:
    pem: bytes
    sha256: str


@dataclasses.dataclass(frozen=True)
class Target:
    sni: str
    address: str
    port: int
    namespace_inode: int
    trust: Trust


class Clock(admission.BootClock):
    def utc(self):
        return int(time.time())


def namespace():
    return os.stat('/proc/self/ns/net').st_ino


def trust_bytes(trust):
    if (type(trust) is not Trust or type(trust.pem) is not bytes or not 0 < len(trust.pem) <= MAX_TRUST
            or type(trust.sha256) is not str or re.fullmatch('[0-9a-f]{64}', trust.sha256) is None
            or hashlib.sha256(trust.pem).hexdigest() != trust.sha256):
        refuse('trust')
    offset, count = 0, 0
    try:
        while offset < len(trust.pem):
            match = PEM.match(trust.pem, offset)
            if match is None or not base64.b64decode(re.sub(rb'\s+', b'', match[1]), validate=True):
                refuse('trust_pem')
            count += 1; offset = match.end()
            if count > 1024:
                refuse('trust_pem')
        return trust.pem.decode('ascii')
    except (ValueError, UnicodeError) as error:
        raise admission.Denied('frontend_tls_trust_pem') from error


def runtime(abi):
    if abi is None:
        return NOBLE_TLS_RUNTIME
    if type(abi) is str and abi == RESOLUTE_TLS_ABI:
        return RESOLUTE_TLS_RUNTIME
    refuse('runtime_abi')


def context(trust, *, runtime_abi=None):
    # Lazy import: verified native module loading performs no TLS setup or I/O.
    import ssl
    import _ssl
    required_version, stdlib, extension = runtime(runtime_abi)
    certificate_type = getattr(_ssl, 'Certificate', None)
    if (sys.implementation.name != 'cpython' or sys.version_info[:2] != required_version
            or ssl.__file__ != stdlib or _ssl.__file__ != extension
            or not ssl.HAS_NEVER_CHECK_COMMON_NAME or not ssl.HAS_SNI
            or not all(hasattr(certificate_type, key) for key in ('public_bytes', 'get_info'))
            or not hasattr(_ssl._SSLSocket, 'get_verified_chain')):
        refuse('interpreter')
    value = ssl.SSLContext(ssl.PROTOCOL_TLS_CLIENT)
    value.verify_mode = ssl.CERT_REQUIRED
    value.check_hostname = True
    value.hostname_checks_common_name = False
    value.minimum_version = ssl.TLSVersion.TLSv1_2
    value.verify_flags = ssl.VERIFY_X509_STRICT | ssl.VERIFY_X509_TRUSTED_FIRST
    value.keylog_filename = None
    if value.cert_store_stats()['x509'] != 0 or value.security_level < 2:
        refuse('context')
    value.load_verify_locations(cadata=trust_bytes(trust))
    return value


def chain_facts(secured, hostname, trust_sha256):
    """Pinned CPython verified X509 objects, not the unverified wire chain.

    There is no leaf-only fallback. The accepted native installation pins the
    Python ssl.py and _ssl extension used by these internal, versioned methods.
    """
    import ssl
    import _ssl
    try:
        if secured.version() not in ('TLSv1.2', 'TLSv1.3') or secured.session_reused:
            refuse('handshake')
        chain = secured._sslobj.get_verified_chain()
        if type(chain) is not list or not 1 <= len(chain) <= MAX_CERTIFICATES:
            refuse('chain')
        encoded, intervals, size = [], [], 0
        for certificate in chain:
            der = certificate.public_bytes(_ssl.ENCODING_DER)
            info = certificate.get_info()
            if type(der) is not bytes or not der or type(info) is not dict:
                refuse('chain')
            size += len(der)
            if size > MAX_CHAIN:
                refuse('chain_limit')
            start, end = (ssl.cert_time_to_seconds(info[key]) for key in ('notBefore', 'notAfter'))
            if not positive(start) or not positive(end) or start >= end:
                refuse('chain_dates')
            intervals.append((start, end)); encoded.append(der)
        if encoded[0] != secured.getpeercert(binary_form=True) or len(set(encoded)) != len(encoded):
            refuse('chain_leaf')
        # Length-prefix every DER certificate; concatenation boundaries and path
        # ordering are part of the digest, including the chosen trust anchor.
        joined = b''.join(len(der).to_bytes(4, 'big') + der for der in encoded)
        latest = max(start for start, _ in intervals)
        earliest = min(end for _, end in intervals)
        if latest >= earliest:
            refuse('chain_dates')
        return dict(sni=hostname, certificate_sha256=hashlib.sha256(encoded[0]).hexdigest(),
                    chain_sha256=hashlib.sha256(joined).hexdigest(), trust_sha256=trust_sha256,
                    not_before_utc_s=latest, not_after_utc_s=earliest)
    except (AttributeError, TypeError, ValueError, KeyError, OverflowError) as error:
        raise admission.Denied('frontend_tls_chain_api') from error


def listener_rows(observed, now):
    if (type(observed) is not dict or set(observed) != {'started_ns', 'completed_ns', 'facts'}
            or not positive(observed['started_ns']) or not positive(observed['completed_ns'])
            or not observed['started_ns'] <= observed['completed_ns'] <= now
            or type(observed['facts']) is not list or not 1 <= len(observed['facts']) <= 16):
        refuse('listeners')
    seen = set()
    for row in observed['facts']:
        if (type(row) is not dict or set(row) != {'address', 'port', 'protocol', 'namespace_inode', 'owner_pid', 'owner_started_ticks'}
                or type(row['address']) is not str or not positive(row['port']) or row['port'] >= 65536
                or row['protocol'] not in ('http', 'https')
                or any(not positive(row[key]) for key in ('namespace_inode', 'owner_pid', 'owner_started_ticks'))):
            refuse('listeners')
        try:
            family = socket.AF_INET6 if ':' in row['address'] else socket.AF_INET
            if socket.inet_ntop(family, socket.inet_pton(family, row['address'])) != row['address']:
                refuse('listener_address')
        except (ValueError, OSError) as error:
            raise admission.Denied('frontend_tls_listener_address') from error
        key = row['address'], row['port']
        if key in seen:
            refuse('listeners')
        seen.add(key)
    return observed['facts']


class TLSObservation:
    """Only a complete in-memory TLS scope is returned; failures are not retried.

    A production observer must obtain targets, trust and freshly measured listener
    evidence under its approved root/source leases. No request JSON, filesystem
    paths, credentials or external DNS/CA-store discovery enter this interface.
    """
    def __init__(self, listener_reader=None, clock=None, namespace_reader=None, socket_factory=None, *, runtime_abi=None):
        # A future commissioned caller must pin every selected dependency by
        # digest. An import path check is not a substitute for that approval.
        runtime(runtime_abi)
        self.runtime_abi = runtime_abi
        self.listeners = listener_reader
        self.clock = clock if clock is not None else Clock()
        self.namespace = namespace_reader if namespace_reader is not None else namespace
        self.socket = socket_factory if socket_factory is not None else socket.socket

    def observe(self, targets):
        if not callable(self.listeners):
            refuse('listener_reader')
        import ssl
        boot, start = self.clock.sample(); wall = self.clock.utc()
        if not positive(start) or not positive(wall):
            refuse('clock')
        listeners = self.listeners()
        checked_boot, checked_ns = self.clock.sample()
        if checked_boot != boot or not positive(checked_ns) or not start <= checked_ns < start + admission.LEASE_NS:
            refuse('expired')
        rows = listener_rows(listeners, checked_ns)
        if listeners['started_ns'] < start:
            refuse('cached_listeners')
        deadline = start + admission.LEASE_NS
        if type(targets) is not list or not 1 <= len(targets) <= MAX_TARGETS:
            refuse('targets')
        try:
            current_namespace = self.namespace()
        except OSError as error:
            raise admission.Denied('frontend_tls_namespace') from error
        if not positive(current_namespace):
            refuse('namespace')
        names, prepared, contexts, total_trust = [], [], {}, 0
        try:
            def remaining():
                observed_boot, now = self.clock.sample(); utc = self.clock.utc()
                if (observed_boot != boot or type(now) is not int or not start <= now < deadline
                        or type(utc) is not int or not wall <= utc <= wall + 6
                        or self.namespace() != current_namespace):
                    refuse('expired')
                return min(CONNECT_SECONDS, (deadline - now) / 1_000_000_000)

            remaining()
            for target in targets:
                remaining()
                if (type(target) is not Target or type(target.sni) is not str
                        or admission.hostname(target.sni) != target.sni or type(target.address) is not str
                        or not positive(target.port) or target.port >= 65536
                        or not positive(target.namespace_inode) or target.namespace_inode != current_namespace):
                    refuse('target')
                address = ipaddress.ip_address(target.address)
                if not address.is_loopback or str(address) != target.address:
                    refuse('target_address')
                family = socket.AF_INET6 if address.version == 6 else socket.AF_INET
                wildcard = '::' if address.version == 6 else '0.0.0.0'
                matches = [row for row in rows if row['protocol'] == 'https' and row['port'] == target.port
                           and row['namespace_inode'] == current_namespace and row['address'] in (target.address, wildcard)]
                if len(matches) != 1:
                    refuse('target_listener')
                trust_bytes(target.trust)
                if target.trust.sha256 not in contexts:
                    total_trust += len(target.trust.pem)
                    if total_trust > MAX_TRUST_TOTAL:
                        refuse('trust_limit')
                    contexts[target.trust.sha256] = context(target.trust, runtime_abi=self.runtime_abi)
                names.append(target.sni); prepared.append((target, family))
            if names != sorted(set(names)):
                refuse('target_names')

            facts = {}
            for target, family in prepared:
                timeout = remaining()
                with self.socket(family, socket.SOCK_STREAM) as raw:
                    raw.settimeout(timeout)
                    endpoint = (target.address, target.port) if family == socket.AF_INET else (target.address, target.port, 0, 0)
                    raw.connect(endpoint)
                    raw.settimeout(remaining())
                    with contexts[target.trust.sha256].wrap_socket(raw, server_hostname=target.sni) as secured:
                        result = chain_facts(secured, target.sni, target.trust.sha256)
                        remaining()
                        utc = self.clock.utc()
                        if not result['not_before_utc_s'] <= wall <= utc < result['not_after_utc_s']:
                            refuse('chain_expired')
                        facts[target.sni] = result
            before_boot, before_ns = self.clock.sample()
            if before_boot != boot or not positive(before_ns) or not start <= before_ns < deadline:
                refuse('expired')
            after = self.listeners()
            after_boot, after_ns = self.clock.sample()
            if after_boot != boot or not positive(after_ns) or not start <= after_ns < deadline:
                refuse('expired')
            listener_rows(after, after_ns)
            if after['started_ns'] < before_ns or after['started_ns'] <= listeners['completed_ns'] or after['facts'] != rows:
                refuse('listener_changed')
            remaining()
            final_boot, end = self.clock.sample()
            utc = self.clock.utc()
            if (final_boot != boot or not positive(end) or not start <= end < deadline
                    or self.namespace() != current_namespace or type(utc) is not int or not wall <= utc <= wall + 6):
                refuse('expired')
            if any(not value['not_before_utc_s'] <= utc < value['not_after_utc_s'] for value in facts.values()):
                refuse('chain_expired')
            return dict(started_ns=start, completed_ns=end, facts=facts)
        except (OSError, ssl.SSLError, ValueError) as error:
            raise admission.Denied('frontend_tls_unconfirmed') from error
