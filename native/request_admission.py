"""Disabled request-admission source. No listener, health probe or activation API.

Trusted composition must supply a fresh primary authority reader. Readiness is
read-only root evidence, never created or refreshed by a request.
"""
import hashlib
import json
import os
from pathlib import Path
import re
import socket
import stat
import struct
import time

MAX_ID = 2**63 - 1
LEASE_NS = 5_000_000_000
ROOT = "/var/lib/sitecritter/admission"
BINDING = {"service_id", "customer_id", "job_id", "attempt_id", "generation", "target_fingerprint", "hosts_sha256", "intent_epoch"}


class Denied(RuntimeError): pass


def positive(value): return type(value) is int and 0 < value <= MAX_ID


def canonical(value): return json.dumps(value, sort_keys=True, separators=(",", ":"), ensure_ascii=True).encode()


def decode(raw):
    def pairs(items):
        result = {}
        for key, value in items:
            if key in result: raise Denied("duplicate")
            result[key] = value
        return result
    if not isinstance(raw, bytes) or not 0 < len(raw) <= 4096: raise Denied("size")
    try:
        return json.loads(raw.decode("utf-8"), object_pairs_hook=pairs,
                          parse_constant=lambda _: (_ for _ in ()).throw(Denied("number")))
    except (ValueError, UnicodeError, RecursionError) as error: raise Denied("json") from error


def hostname(value):
    if (not isinstance(value, str) or not 1 <= len(value) <= 253 or value != value.lower()
            or re.fullmatch(r"(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]", value) is None):
        raise Denied("host")
    return value


def request(raw):
    value = decode(raw)
    if (type(value) is not dict or set(value) != {"version", "operation", "host", "service_id", "customer_id", "frontend_generation"}
            or type(value["version"]) is not int or value["version"] != 1 or value["operation"] != "admit"
            or not positive(value["service_id"]) or not positive(value["customer_id"]) or not positive(value["frontend_generation"])): raise Denied("request")
    hostname(value["host"])
    return value


def binding(value):
    if type(value) is not dict or set(value) != BINDING: raise Denied("binding")
    for key in BINDING:
        if key in ("target_fingerprint", "hosts_sha256"):
            if not isinstance(value[key], str) or re.fullmatch(r"[0-9a-f]{64}", value[key]) is None: raise Denied("hash")
        elif not positive(value[key]): raise Denied("identity")
    return value


class BootClock:
    def sample(self):
        # No CLOCK_MONOTONIC/wall-clock fallback: suspend time must count.
        boot = Path("/proc/sys/kernel/random/boot_id").read_text().strip()
        if re.fullmatch(r"[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}", boot) is None: raise Denied("boot")
        return boot, time.clock_gettime_ns(time.CLOCK_BOOTTIME)


def lease_evidence(target, boot, started_ns, completed_ns, healthy):
    """Pure producer interface; does not probe health, write or grant authority.

    Future root monitor supplies observation START, not publication/refresh time.
    A successful observation taking the whole lease interval cannot mint a lease.
    """
    binding(target)
    if (healthy is not True or type(started_ns) is not int or type(completed_ns) is not int
            or not 0 < started_ns <= completed_ns < started_ns + LEASE_NS <= MAX_ID
            or not isinstance(boot, str) or re.fullmatch(r"[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}", boot) is None):
        raise Denied("health_unconfirmed")
    return dict(version=1, binding=target.copy(), held=False, healthy=True, boot_id=boot,
                observed_ns=started_ns, expires_ns=started_ns + LEASE_NS)


def validate_evidence(raw, clock):
    value = decode(raw)
    if (type(value) is not dict or set(value) != {"version", "binding", "held", "healthy", "boot_id", "observed_ns", "expires_ns"}
            or type(value["version"]) is not int or value["version"] != 1
            or value["held"] is not False or value["healthy"] is not True): raise Denied("held")
    binding(value["binding"])
    boot, now = clock.sample()
    if (type(now) is not int or not 0 < now <= MAX_ID or value["boot_id"] != boot
            or type(value["observed_ns"]) is not int or type(value["expires_ns"]) is not int
            or not 0 < value["observed_ns"] <= now < value["expires_ns"] <= MAX_ID
            or value["expires_ns"] - value["observed_ns"] != LEASE_NS): raise Denied("expired")
    return value["binding"]


class ReadinessStore:
    """Descriptor-relative no-follow reader. Default requires root-owned evidence.

    Alternate directory/owner are trusted composition for nonroot fixtures only;
    neither value is a protocol field. No writer, repair or refresh operation.
    """
    def __init__(self, directory=ROOT, owner=0): self.directory = directory; self.owner = owner

    def read(self, service):
        if not positive(service): raise Denied("identity")
        fd = os.open("/", os.O_RDONLY | os.O_DIRECTORY)
        try:
            parts = Path(self.directory).parts
            if not parts or parts[0] != "/" or any(p in (".", "..") for p in parts): raise Denied("path")
            # For owned fixtures only, /tmp and fixture ancestors can be outside
            # the fixture owner boundary; production checks every ancestor.
            for part in parts[1:]:
                child = os.open(part, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW, dir_fd=fd)
                os.close(fd); fd = child; info = os.fstat(fd)
                if self.owner == 0 and (info.st_uid != 0 or info.st_mode & 0o022): raise Denied("ancestor")
            info = os.fstat(fd)
            if info.st_uid != self.owner or info.st_mode & 0o022: raise Denied("directory")
            file = os.open(f"service-{service}.json", os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK, dir_fd=fd)
            try:
                info = os.fstat(file)
                if (not stat.S_ISREG(info.st_mode) or info.st_uid != self.owner or info.st_nlink != 1
                        or stat.S_IMODE(info.st_mode) not in (0o600,0o640,0o644) or not 0 < info.st_size <= 4096): raise Denied("file")
                return os.read(file,4097)
            finally: os.close(file)
        finally: os.close(fd)


class Admission:
    def __init__(self, authority=None, readiness=None, clock=None, enabled=False,frontend=None):
        self.authority = authority; self.readiness = readiness; self.clock = clock or BootClock(); self.enabled = enabled;self.frontend=frontend

    def allow(self, raw):
        try:
            if self.enabled is not True or self.authority is None or self.readiness is None or self.frontend is None: raise Denied("disabled")
            req = request(raw)
            before = self.readiness.read(req["service_id"])
            root = validate_evidence(before,self.clock)
            if root["service_id"] != req["service_id"] or root["customer_id"] != req["customer_id"]: raise Denied("tenant")
            frontend=self.frontend.read();self.frontend.check(frontend,req,root,self.clock)
            # Exactly one NEW primary statement per decision. Generation is a
            # server/frontend condition, never a replacement SQL authority field.
            current = self.authority.current({k:v for k,v in req.items() if k!='frontend_generation'})
            if type(current) is not dict or set(current) != BINDING | {"host"} or current["host"] != req["host"]: raise Denied("authority")
            if binding({key:current[key] for key in BINDING}) != root: raise Denied("generation")
            frontend_after=self.frontend.read()
            if frontend_after!=frontend:raise Denied('frontend_changed')
            self.frontend.check(frontend_after,req,root,self.clock)
            after = self.readiness.read(req["service_id"])
            if before != after or validate_evidence(after,self.clock) != root: raise Denied("changed")
            return True
        except Exception:
            return False  # No diagnostics/SQL/evidence/request data in denial.

    def handle(self, raw):
        return canonical(dict(version=1,status="allow" if self.allow(raw) else "deny")) + b"\n"


def authorizer_parameters(params, server_ports=("80", "443")):
    """Apache authz integration boundary; vhost IDs are server-set, not headers.

    Transport endpoint protection and Apache configuration are NOT installed here.
    Never use client HTTP headers to fill the two SITECRITTER_* server variables.
    """
    if (type(params) is not dict or len(params)>64 or sum(len(k)+len(v) for k,v in params.items())>4096
            or params.get("FCGI_ROLE")!="AUTHORIZER" or params.get("FCGI_APACHE_ROLE")!="AUTHORIZER"
            or "REMOTE_PASSWD" in params): raise Denied("role")
    port=params.get("SERVER_PORT")
    host=params.get("HTTP_HOST", "").lower()
    if port not in server_ports:raise Denied("port")
    if ":" in host:
        host,suffix=host.rsplit(":",1)
        if suffix!=port:raise Denied("port")
    ids=[]
    for key in ("SITECRITTER_SERVICE_ID","SITECRITTER_CUSTOMER_ID","SITECRITTER_FRONTEND_GENERATION"):
        value=params.get(key,"")
        if re.fullmatch(r"[1-9][0-9]{0,18}",value) is None or not positive(int(value)):raise Denied("identity")
        ids.append(int(value))
    raw=canonical(dict(version=1,operation="admit",host=host,service_id=ids[0],customer_id=ids[1],frontend_generation=ids[2]))
    request(raw)
    return raw


def handle_authorizer(params, admission, server_ports=("80", "443")):
    try: allowed=admission.allow(authorizer_parameters(params, server_ports))
    except Exception: allowed=False
    return b"Status: 200\r\n\r\n" if allowed else b"Status: 403\r\n\r\n"


def fcgi_parameters(raw):
    """Bounded FastCGI name/value decoder, rejecting duplicate or truncated keys."""
    if len(raw)>4096:raise Denied("size")
    position=0;values={}
    def length():
        nonlocal position
        if position>=len(raw):raise Denied("length")
        first=raw[position];position+=1
        if first & 128:
            if position+3>len(raw):raise Denied("length")
            value=struct.unpack("!I",raw[position-1:position+3])[0]&0x7fffffff;position+=3
            if value<128:raise Denied("noncanonical_length")
            return value
        return first
    while position<len(raw):
        ks,vs=length(),length()
        if not 0<ks<=128 or vs>4096 or position+ks+vs>len(raw) or len(values)>=64:raise Denied("parameter")
        key=raw[position:position+ks].decode("ascii");position+=ks
        value=raw[position:position+vs].decode("utf-8");position+=vs
        if re.fullmatch(r"[A-Z][A-Z0-9_]*",key) is None or key in values or "\x00" in value:raise Denied("parameter")
        values[key]=value
    return values


def private_probe_decision(params, identity, protocols, allowed, observe):
    """Report only a sanitized result from the real private authz phase.

    A trusted isolated caller supplies the listener map and a bounded in-process
    sink. CGI path/query select the probe, never its service or authorization.
    No installer, listener, response header, raw query or durable log is added.
    """
    protocol = protocols.get(params.get("SERVER_PORT"))
    query = params.get("QUERY_STRING", "")
    if (protocol not in ("http", "https") or params.get("REQUEST_METHOD") != "GET"
            or re.fullmatch(r"nonce=[0-9a-f]{64}", query) is None
            or params.get("REQUEST_URI") != "/prospective-probe.php?" + query):
        return
    boot, observed = BootClock().sample()
    observe(dict(host=identity["host"], protocol=protocol, service_id=identity["service_id"],
                 customer_id=identity["customer_id"], generation=identity["frontend_generation"],
                 allowed=allowed, challenge_sha256=hashlib.sha256(query[6:].encode("ascii")).hexdigest(),
                 boot_id=boot, observed_ns=observed))


def serve_fastcgi(connection, admission, server_ports=("80", "443"), *,
                  private_protocols=None, observe_private=None):
    """One authorizer request on an ALREADY accepted trusted transport.

    No bind/listen/credential policy. Deployment must protect the TCP endpoint
    against substitution; loopback or request parameters alone cannot do that.
    The two-second deadline prevents late successes, including after slow SQL;
    authority implementations must separately bound their own blocking I/O.
    """
    deadline=time.clock_gettime_ns(time.CLOCK_BOOTTIME)+2_000_000_000
    request_id=1
    def remaining():
        value=(deadline-time.clock_gettime_ns(time.CLOCK_BOOTTIME))/1_000_000_000
        if value<=0:raise Denied("timeout")
        connection.settimeout(value)
    def exact(size):
        raw=bytearray()
        while len(raw)<size:
            remaining();part=connection.recv(size-len(raw))
            if not part:raise Denied("truncated")
            raw.extend(part)
        return bytes(raw)
    def record(kind,body):return struct.pack("!BBHHBB",1,kind,request_id,len(body),0,0)+body
    with connection:
        try:
            version,kind,request_id,size,padding,reserved=struct.unpack("!BBHHBB",exact(8))
            if version!=1 or kind!=1 or not request_id or size!=8 or reserved:raise Denied("begin")
            begin=exact(size);exact(padding)
            if begin!=b"\x00\x02"+bytes(6):raise Denied("role_or_keepalive")
            raw=bytearray()
            for _ in range(64):
                version,kind,rid,size,padding,reserved=struct.unpack("!BBHHBB",exact(8))
                if version!=1 or kind!=4 or rid!=request_id or reserved or len(raw)+size>4096:raise Denied("record")
                raw.extend(exact(size));exact(padding)
                if size==0:break
            else:raise Denied("record_count")
            params=fcgi_parameters(bytes(raw))
            # Reject already-buffered multiplexed requests or unsolicited bodies.
            connection.setblocking(False)
            try:
                extra=connection.recv(1,socket.MSG_PEEK)
                if extra:raise Denied("extra_record")
            except BlockingIOError:pass
            if params.get("FCGI_APACHE_ROLE")=="AUTHENTICATOR":
                # Apache authz requires a request user even for public sites.
                # This separate authn phase only permits a fixed server-defined
                # guest identity; it NEVER performs/caches an admission decision.
                authorizer_parameters(dict(params,FCGI_APACHE_ROLE="AUTHORIZER"),server_ports)
                response=b"Status: 200\r\n\r\n" if admission.enabled is True else b"Status: 403\r\n\r\n"
            elif observe_private is None:
                response=handle_authorizer(params,admission,server_ports)
            else:
                validated = authorizer_parameters(params, server_ports)
                allowed = admission.allow(validated) is True
                remaining()  # A timed-out authority decision is not evidence.
                try:
                    private_probe_decision(params, request(validated), private_protocols or {},
                                           allowed, observe_private)
                except Exception:
                    pass  # Missing evidence refuses the probe pair, not ordinary authorization.
                response = b"Status: 200\r\n\r\n" if allowed else b"Status: 403\r\n\r\n"
            remaining()  # Never send a late allow after blocking authority I/O.
        except Exception:
            response=b"Status: 403\r\n\r\n"
        try:
            connection.settimeout(0.25)
            connection.sendall(record(6,response)+record(6,b"")+record(3,bytes(8)))
        except OSError:pass


if __name__ == "__main__":
    print('{"version":1,"status":"deny"}')
    raise SystemExit(78)  # No listener or environment switch to enable execution.
