"""Rootless Apache HTTP -> FastCGI wire acceptance; never executes tenant PHP.

Only the listener port and Unix socket are relocated from rendered production
configuration. In particular /public/$1 remains unchanged. The wire responder
implements FastCGI records, not PHP-FPM or a tenant isolation boundary.
"""
import contextlib
import http.client
import json
import os
from pathlib import Path
import pwd
import grp
import socket
import struct
import subprocess
import sys
import threading
import time


def exact(stream, size):
    result = b""
    while len(result) < size:
        part = stream.recv(size - len(result))
        if not part:
            raise RuntimeError("Truncated FastCGI record")
        result += part
    return result


def parameters(raw):
    position = 0
    result = {}

    def length():
        nonlocal position
        value = raw[position]
        position += 1
        if value & 128:
            value = struct.unpack("!I", raw[position - 1:position + 3])[0] & 0x7fffffff
            position += 3
        return value

    while position < len(raw):
        key_size, value_size = length(), length()
        key = raw[position:position + key_size].decode()
        position += key_size
        result[key] = raw[position:position + value_size].decode()
        position += value_size
    return result


class Backend:
    def __init__(self, path):
        self.listener = socket.socket(socket.AF_UNIX)
        self.listener.bind(str(path))
        self.listener.listen(8)
        self.listener.settimeout(0.1)
        self.calls = []
        self.errors = []
        self.stopped = threading.Event()
        self.thread = threading.Thread(target=self.run)
        self.thread.start()

    def run(self):
        while not self.stopped.is_set():
            try:
                client, _ = self.listener.accept()
            except socket.timeout:
                continue
            try:
                with client:
                    client.settimeout(3)
                    raw = b""
                    while True:
                        version, kind, request_id, size, padding, _ = struct.unpack("!BBHHBB", exact(client, 8))
                        assert version == 1 and request_id == 1
                        payload = exact(client, size)
                        exact(client, padding)
                        if kind == 4:
                            raw += payload
                        if kind == 5 and not payload:
                            break
                    values = parameters(raw)
                    self.calls.append(values)
                    response = b"Status: 200 OK\r\nContent-Type: application/json\r\n\r\n" + json.dumps(values).encode()
                    for kind, payload in [(6, response), (6, b""), (3, bytes(8))]:
                        client.sendall(struct.pack("!BBHHBB", 1, kind, 1, len(payload), 0, 0) + payload)
            except Exception as error:
                self.errors.append(repr(error))

    def close(self):
        self.stopped.set()
        self.thread.join(4)
        self.listener.close()
        assert not self.thread.is_alive() and not self.errors, self.errors


def request(port, host, path):
    connection = http.client.HTTPConnection("127.0.0.1", port, timeout=3)
    try:
        connection.request("GET", path, headers={"Host": host})
        response = connection.getresponse()
        return response.status, response.read()
    finally:
        connection.close()


@contextlib.contextmanager
def server(root, rendered, socket_path, modules):
    with socket.socket() as reservation:
        reservation.bind(("127.0.0.1", 0))
        port = reservation.getsockname()[1]
    assert port > 1023
    assert rendered.count("<VirtualHost *:80>") == 1
    rendered = rendered.replace("<VirtualHost *:80>", f"<VirtualHost 127.0.0.1:{port}>")
    rendered = rendered.replace(":80'", f":{port}'")
    rendered = rendered.replace("/run/sitecritter-fpm/scsite_1.sock", str(socket_path))
    config = root / "request.conf"
    header = (f'ServerRoot "{root}"\nServerName fixture.invalid\nListen 127.0.0.1:{port}\n'
              f'PidFile "{root}/request.pid"\nErrorLog "{root}/request-error.log"\n'
              f'User {pwd.getpwuid(os.getuid()).pw_name}\nGroup {grp.getgrgid(os.getgid()).gr_name}\n'
              f'DefaultRuntimeDir "{root}"\nTimeout 3\n')
    for module in modules:
        header += f'LoadModule {module}_module "/usr/lib/apache2/modules/mod_{module}.so"\n'
    if "proxy_fcgi" in modules:
        # A tenant mapping must not inherit an incompatible host-wide mode.
        header += "ProxyFCGIBackendType GENERIC\n"
    config.write_text(header + rendered)
    with (root / "request-process.log").open("ab") as log:
        process = subprocess.Popen(["/usr/sbin/apache2", "-X", "-f", str(config)], stdout=log, stderr=log)
        try:
            for _ in range(100):
                if process.poll() is not None:
                    raise RuntimeError((root / "request-process.log").read_text() + (root / "request-error.log").read_text())
                try:
                    with socket.create_connection(("127.0.0.1", port), timeout=0.1):
                        break
                except OSError:
                    time.sleep(0.05)
            else:
                raise RuntimeError("Temporary Apache did not become ready")
            yield port
        finally:
            process.terminate()
            try:
                process.wait(timeout=5)
            except subprocess.TimeoutExpired:
                process.kill()
                process.wait(timeout=5)


def main():
    sys.dont_write_bytecode = True
    from FpmRuntimePreflight import print_inventory

    print_inventory()
    root, active_file, hold_file, *preview = map(Path, sys.argv[1:])
    modules = ["mpm_event", "authz_core", "dir", "proxy", "proxy_fcgi"]
    if not Path("/usr/sbin/apache2").is_file() or any(not Path(f"/usr/lib/apache2/modules/mod_{m}.so").is_file() for m in modules):
        print("[UNVERIFIED] Installed Apache request tools absent; no packages installed")
        return
    if os.geteuid() == 0:
        raise RuntimeError("Request fixture requires an unprivileged user; refusing root execution")
    public = root / "sites/service-1/public"
    (public / "hello.txt").write_text("TENANT-ONE-STATIC")
    (public / ".secret").write_text("PRIVATE-FIXTURE")
    (public / "settings.ini").write_text("PRIVATE-FIXTURE")
    (public / "link.txt").symlink_to(root / "sites/service-2/public/index.php")
    backend = Backend(root / "backend.sock")
    host = "site.customer-1.invalid"
    checks = 0
    try:
        phases = ["active", "held", "active", "missing-proxy"]
        if preview:
            phases.append("preview")
        for phase in phases:
            rendered = (preview[0] if phase == "preview" else hold_file if phase == "held" else active_file).read_text()
            loaded = modules if phase != "missing-proxy" else modules[:3]
            with server(root, rendered, root / "backend.sock", loaded) as port:
                if phase in ["held", "missing-proxy", "preview"]:
                    for path in ["/hello.txt", "/index.php", "/"]:
                        before = len(backend.calls)
                        status, body = request(port, host, path)
                        assert status == 403 and len(backend.calls) == before, (phase, path, status, body)
                        checks += 1
                    continue
                for authority in [host, host.upper(), f"{host}:{port}"]:
                    status, body = request(port, authority, "/hello.txt")
                    assert (status, body) == (200, b"TENANT-ONE-STATIC"), (status, body)
                    checks += 1
                for path in ["/index.php?probe=1", "/nested/script.php"]:
                    status, body = request(port, host, path)
                    values = json.loads(body) if status == 200 else {}
                    # Apache's default FPM backend deliberately retains this
                    # marker; PHP-FPM strips it when resolving the jail path.
                    expected = "proxy:fcgi://localhost/public/" + path.split("?", 1)[0].lstrip("/")
                    assert status == 200 and values.get("SCRIPT_FILENAME") == expected, (path, status, body)
                    assert not values.get("PATH_INFO"), values
                    assert values.get("QUERY_STRING") == ("probe=1" if "?" in path else ""), values
                    checks += 1
                for authority in ["other.customer-2.invalid", "panel.control.invalid", "127.0.0.1", host + ".evil.invalid", host + ":81"]:
                    for path in ["/hello.txt", "/index.php"]:
                        before = len(backend.calls)
                        status, body = request(port, authority, path)
                        assert status == 403 and len(backend.calls) == before, (authority, path, status, body)
                        checks += 1
                for path in ["/.secret", "/settings.ini", "/link.txt", "/index.php/extra", "/index.PHP", "/test.phtml", "/%2e%2e/%2e%2e/etc/passwd", "/nested/%2e%2e/%2e%2e/data/secret", "/%2findex.php"]:
                    before = len(backend.calls)
                    status, body = request(port, host, path)
                    assert status in [400, 403, 404] and len(backend.calls) == before, (path, status, body)
                    assert b"PRIVATE-FIXTURE" not in body, (path, body)
                    checks += 1
        print(f"[PASS] {checks} rootless Apache HTTP checks: exact Host static/PHP mapping traversal symlink denial hold/reactivation, missing proxy and optional preview denial; synthetic FastCGI only")
        print("[UNVERIFIED] Actual FPM/chroot/account isolation not executed")
    finally:
        backend.close()


if __name__ == "__main__":
    main()
