"""Exercise real Apache, chrooted FPM and scoped MariaDB on a disposable Ubuntu guest."""

from collections import deque
from contextlib import ExitStack, contextmanager
from dataclasses import replace
import hashlib
import http.client
import json
import os
from pathlib import Path
import re
import secrets
import socket
import subprocess
import sys
import tempfile
import threading
import time

sys.dont_write_bytecode = True

import TenantSqlSocketAcceptance as sql
from NativeAdmissionTest import AdmissionTest, BOOT, a, gate

fpm = sql.fpm
SYSTEMCTL = "/usr/bin/systemctl"
APACHE = "/usr/sbin/apache2"
ROOT = Path(__file__).resolve().parents[2]
HOSTS = ("www.fixture-alpha.invalid", "www.fixture-beta.invalid")
MODULES = ("mpm_event", "authz_core", "authn_core", "dir", "proxy", "proxy_fcgi", "authnz_fcgi", "setenvif")
AUTHORIZER_PORT = 991


def digest(path):
    return hashlib.sha256(Path(path).read_bytes()).hexdigest()


def new_directory(resources, path, mode, uid=0, gid=0):
    path.mkdir(mode=mode)
    resources.callback(path.rmdir)
    os.chown(path, uid, gid)
    path.chmod(mode)


def write(resources, path, content, mode=0o644, gid=0, uid=0):
    with path.open("xb") as handle:
        resources.callback(path.unlink)
        handle.write(content)
    os.chown(path, uid, gid)
    path.chmod(mode)


def database_targets(targets):
    abi = sql.runtime_for_release(Path("/etc/os-release").read_text(), os.getenv("SITECRITTER_FIXTURE_RUNTIME"))
    binary = fpm.RESOLUTE_PHP_FPM if abi else fpm.NOBLE_PHP_FPM
    modules = fpm.RESOLUTE_DATABASE_MODULES if abi else fpm.DATABASE_MODULES
    profile = fpm.DatabaseProfile(**{name: digest(path) for name, path in modules},
                                  relay_binary_sha256=digest(sql.relay.PROXY))
    return tuple(replace(target, database=profile, binary_sha256=digest(binary), runtime_abi=abi)
                 for target in targets)

class GuestPolicy:
    """Permit the existing allowlisted adapter from this explicit guest-only test."""

    def assert_enabled(self):
        sql.require(os.geteuid() == 0 and os.getenv(sql.OPT_IN) == "1", "Disposable root guest required")


def stage_fpm(resources, targets, private_scope=None, *, public_files=None):
    config = Path("/etc/sitecritter")
    log = Path("/var/log/sitecritter")
    for path in (config, log):
        if not path.exists():
            new_directory(resources, path, 0o755)
        sql.prep.trusted_directory(str(path), 0o755)
    for path in (config / "fpm", log / "fpm", Path("/run/sitecritter-fpm")):
        new_directory(resources, path, 0o755)
    resources.callback(sql.run, SYSTEMCTL, "daemon-reload")
    source = ROOT / "tests/Fixtures/TenantPhpDatabase/index.php"
    for target, other in (targets, targets[::-1]):
        state = sql.run(SYSTEMCTL, "show", "-p", "LoadState", "--value", target.unit, allowed_failure=True)
        sql.require(state.stdout.strip() == "not-found", "FPM fixture unit is already reserved")
        for spec in target.runtime.specs(target.uid, target.gid, target.frontend_gid).values():
            if spec["kind"] == "directory" and spec["relative"] != Path(target.runtime.base).name:
                new_directory(resources, Path(sql.prep.SITES) / spec["relative"], spec["mode"], spec["uid"], spec["gid"])

        account, schema = sql.account_and_schema(target)
        data = Path(target.runtime.base) / "data"
        payload = {"account": account, "schema": schema, "foreign_schema": sql.account_and_schema(other)[1]}
        write(resources, data / "fixture.json", json.dumps(payload).encode(), 0o640, target.gid)
        files = (public_files or {}).get(target.service_id, {"index.php": source.read_bytes()})
        sql.require(set(files) in ({"index.php"}, {"index.php", "fixture-asset.css"}),
                    "Unexpected public files for the disposable fixture")
        for name, content in files.items():
            write(resources, Path(target.runtime.base) / "public" / name, content,
                  0o640, target.frontend_gid, target.uid)
        if private_scope is not None and target == targets[0]:
            write(resources, data / "private-probe.json", json.dumps(
                {**private_scope, 'account': account, 'schema': schema}).encode(), 0o640, target.gid)
            write(resources, Path(target.runtime.base) / "public/prospective-probe.php",
                  source.with_name('prospective-probe.php').read_bytes(), 0o640, target.frontend_gid, target.uid)
        write(resources, Path(target.config), fpm.fpm_text(target))
        write(resources, Path(target.fragment), fpm.unit_text(target))
        resources.callback((data / "php-error.log").unlink, missing_ok=True)
        resources.callback((log / "fpm" / f"service-{target.service_id}.log").unlink, missing_ok=True)
    sql.run(SYSTEMCTL, "daemon-reload")
    backend = fpm.SystemBackend(fpm.FpmCommandRunner(GuestPolicy()))
    for target in targets:
        resources.callback(sql.run, SYSTEMCTL, "stop", target.unit)
        backend.change(target, "start")
        for _ in range(30):
            if Path(target.socket).is_socket():
                break
            time.sleep(0.1)
        backend.healthy(target)
    return backend


RENDER = r"""
require $argv[1];
$input = json_decode($argv[2], true, 512, JSON_THROW_ON_ERROR);
$domains = array_map(
    static fn($site) => [
        'service_id' => $site['id'], 'customer_id' => $site['customer_id'],
        'is_primary' => 1, 'domain_name' => $site['host'], 'status' => 'dns_ready',
    ],
    $input['sites']
);
foreach ($input['sites'] as $site) {
    $target = App\Hosting\RuntimeTarget::fromService(
        ['id' => $site['id'], 'customer_id' => $site['customer_id'], 'service_type' => 'website_hosting'],
        $input['root']
    );
    echo (new App\Hosting\ApacheAdmissionConfig())->render(
        $target, $domains, 'panel.hosting.invalid', 'active', true
    );
}
"""


def render_sites(targets, port, hosts=HOSTS):
    inputs = {"root": sql.prep.SITES, "sites": [
        {"id": target.service_id, "customer_id": target.customer_id, "host": host}
        for target, host in zip(targets, hosts)
    ]}
    output = sql.run("/usr/bin/php", "-r", RENDER, str(ROOT / "tests/bootstrap.php"), json.dumps(inputs)).stdout
    sql.require(output.count("<VirtualHost *:80>") == len(targets), "Unexpected Apache fixture mapping")
    output, added = re.subn(r"(SITECRITTER_CUSTOMER_ID=\d+)\n",
                            r"\1 SITECRITTER_FRONTEND_GENERATION=7\n", output)
    sql.require(added == len(targets), "Missing Apache fixture generation binding")
    # Relocate the HTTP listener. Keep the fixed authorizer and chroot socket mapping.
    return output.replace("<VirtualHost *:80>", f"<VirtualHost 127.0.0.1:{port}>")


class FixtureAdmission:
    enabled = True

    def __init__(self, targets, hosts=HOSTS):
        self.by_service = {}
        self.lock = threading.Lock()
        self.decisions = deque(maxlen=32)
        self.private_receipts = deque(maxlen=32)
        for target, host in zip(targets, hosts):
            fixture = AdmissionTest()
            fixture.setUp()
            fixture.target.update(service_id=target.service_id, customer_id=target.customer_id,
                                  target_fingerprint=target.runtime.fingerprint,
                                  hosts_sha256=hashlib.sha256(a.canonical([host])).hexdigest())
            fixture.evidence = a.lease_evidence(fixture.target, BOOT, fixture.clock.now, fixture.clock.now, True)
            fixture.engine.frontend = gate(fixture.target, host, fixture.clock)
            fixture.authority.current.return_value = dict(fixture.target, host=host)
            fixture.authority.current.side_effect = None
            self.by_service[target.service_id] = fixture

    def allow(self, raw):
        identity = a.request(raw)
        with self.lock:
            fixture = self.by_service.get(identity["service_id"])
            allowed = fixture is not None and fixture.engine.allow(raw)
            # Lab-only trace: sanitized FastCGI decision fields, not HTTP
            # headers, paths, credentials, query values or live evidence.
            self.decisions.append((identity['host'],identity['service_id'],identity['customer_id'],
                                   identity['frontend_generation'],allowed))
            return allowed

    def observed(self):
        with self.lock:
            output = tuple(self.decisions)
            self.decisions.clear()
            return output

    def record_private(self, decision):
        with self.lock:
            self.private_receipts.append(decision)

    def take_private(self, challenge_sha256):
        with self.lock:
            matches = [row for row in self.private_receipts if row["challenge_sha256"] == challenge_sha256]
            self.private_receipts = deque((row for row in self.private_receipts
                                           if row["challenge_sha256"] != challenge_sha256), maxlen=32)
            return matches[0] if len(matches) == 1 else None

    def expect_frontend_generation(self, target, host, generation):
        with self.lock:
            fixture = self.by_service[target.service_id]
            fixture.engine.frontend = gate(fixture.target,host,fixture.clock,generation)

    def hold(self, target, value):
        with self.lock:
            self.by_service[target.service_id].evidence["held"] = value


@contextmanager
def protected_authorizer(targets, server_ports, *, private_protocols=None, hosts=HOSTS):
    floor = int(Path("/proc/sys/net/ipv4/ip_unprivileged_port_start").read_text())
    sql.require(floor > AUTHORIZER_PORT, "Fixture authorizer port must be privilege-protected")
    engine = FixtureAdmission(targets, hosts)
    stop = threading.Event()
    with socket.socket() as listener:
        listener.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
        listener.bind(("127.0.0.1", AUTHORIZER_PORT))
        listener.listen(8)
        listener.settimeout(0.1)

        def execute():
            while not stop.is_set():
                try:
                    connection, _ = listener.accept()
                except socket.timeout:
                    continue
                a.serve_fastcgi(connection, engine, server_ports, private_protocols=private_protocols,
                                observe_private=engine.record_private if private_protocols is not None else None)

        thread = threading.Thread(target=execute)
        thread.start()
        try:
            yield engine
        finally:
            stop.set()
            thread.join(5)
            sql.require(not thread.is_alive(), "Protected fixture authorizer did not close")


@contextmanager
def apache_fixture(targets, *, tls_fixture=None, hosts=HOSTS):
    with tempfile.TemporaryDirectory(prefix="sitecritter-php-db-apache-") as temp:
        root = Path(temp)
        root.chmod(0o755)
        with socket.socket() as available:
            available.bind(("127.0.0.1", 0))
            port = available.getsockname()[1]
            if tls_fixture:
                tls_fixture.reserve_port()
        config = root / "apache.conf"
        module_names = MODULES + (("ssl",) if tls_fixture else ())
        modules = "".join(f'LoadModule {name}_module "/usr/lib/apache2/modules/mod_{name}.so"\n'
                          for name in module_names)
        rendered = f"""
ServerRoot "{root}"
ServerName localhost
Listen 127.0.0.1:{port}
PidFile "{root}/apache.pid"
DefaultRuntimeDir "{root}"
ErrorLog "{root}/apache-error.log"
User www-data
Group www-data
{modules}
<VirtualHost 127.0.0.1:{port}>
    ServerName default.hosting.invalid
    <Location "/">
        Require all denied
    </Location>
</VirtualHost>
""" + render_sites(targets, port, hosts)
        if tls_fixture:
            rendered = tls_fixture.configuration(rendered, port)
        config.write_text(rendered, encoding="ascii")
        argv = [APACHE, "-f", str(config)]
        sql.run(*argv, "-t")
        ports = ("80", str(port))
        if tls_fixture:
            ports += ("443", str(tls_fixture.port))
        private_protocols = ({str(port): "http", "80": "http", str(tls_fixture.port): "https", "443": "https"}
                             if tls_fixture else None)
        with protected_authorizer(targets, ports, private_protocols=private_protocols, hosts=hosts) as admission, (root / "startup.log").open("wb") as log:
            process = subprocess.Popen(argv + ["-DFOREGROUND"], env=sql.ENV, stdout=log, stderr=log)
            try:
                for _ in range(50):
                    if process.poll() is not None:
                        raise RuntimeError("Temporary Apache exited: " + (root / "startup.log").read_text())
                    try:
                        with socket.create_connection(("127.0.0.1", port), timeout=0.2):
                            break
                    except OSError:
                        time.sleep(0.1)
                else:
                    raise RuntimeError("Temporary Apache did not become ready")
                if tls_fixture:
                    tls_fixture.apache_started(process.pid, port)
                yield port, admission
            except Exception:
                if tls_fixture:
                    errors = root / "apache-error.log"
                    if errors.is_file():
                        tls_fixture.failure(errors.read_text(errors="replace"))
                raise
            finally:
                if process.poll() is None:
                    process.terminate()
                    try:
                        process.wait(timeout=10)
                    except subprocess.TimeoutExpired:
                        process.kill()
                        process.wait(timeout=5)


def request(port, host, method="GET", path="/index.php"):
    with http_client(port) as connection:
        connection.request(method, path, headers={"Host": host})
        with connection.getresponse() as response:
            return response.status, response.read(8192)


@contextmanager
def http_client(port):
    connection = http.client.HTTPConnection("127.0.0.1", port, timeout=5)
    try:
        yield connection
    finally:
        connection.close()


def assert_site(target, response, rows):
    status, body = response
    account, _ = sql.account_and_schema(target)
    sql.require(status == 200, f"Unexpected status from tenant PHP: {status}")
    sql.require(json.loads(body) == {"principal": f"{account}@localhost", "rows": sorted(rows),
                                     "foreign_denied": True, "control_denied": True,
                                     "auth_meta_clear": True, "sapi": "fpm-fcgi"},
                "PHP returned the wrong tenant identity, database state or isolation result")



def assert_private_probe(port, targets, scope):
    """Only a lab marker reader, not a trusted production prospective observer."""
    import frontend_serving_store as serving
    target = targets[0]
    binding = serving.PrivateProbeBinding(scope['host'], target.service_id, target.customer_id, 1, 1, 1, 1,
                                          '0' * 64, '0' * 64)
    evidence = serving.PrivateProspectiveEvidence(binding, 1, scope['runtime_attempt_id'], scope['fpm_generation'],
                                                  '0' * 64)
    with http_client(port) as connection:
        path = '/prospective-probe.php?nonce=' + scope['nonce']
        def get(host, url, method='GET'):
            connection.request(method, url, headers={'Host': host})
            with connection.getresponse() as response:
                return response.status, response.read(8192)
        status, body = get(HOSTS[0], path)
        sql.require(status == 200 and body == serving.PrivateProbeHandler.expected_body(evidence, scope['nonce']),
                    'Actual FPM did not return the exact private probe marker from scoped SQL')
        wrong = ('1' if scope['nonce'][0] == '0' else '0') + scope['nonce'][1:]
        for host, url, method in ((HOSTS[0], '/prospective-probe.php?nonce=' + wrong, 'GET'),
                                  (HOSTS[0], path + '&extra=1', 'GET'),
                                  (HOSTS[0], path + '&nonce=' + scope['nonce'], 'GET'),
                                  (HOSTS[0], path, 'POST'),
                                  (HOSTS[1], path, 'GET')):
            status, _ = get(host, url, method)
            sql.require(status in (403, 404), 'Wrong nonce, extra input, write method or neighbor reached private marker')
    print('[PASS] Real loopback Apache and chrooted PHP-FPM returned the exact nonce-bound marker from scoped SQL; wrong nonce, duplicate or extra input, POST, and neighbor refused.')
    print('COMPONENT_ONLY: the marker ran behind disposable fixture admission, not a commissioned protected observer.')

def rehearse(identities, datadir, *, private_probe=False, public_files=None, after_serving=None):
    targets = database_targets(identities)
    scope = (dict(host=HOSTS[0], nonce=secrets.token_hex(32), service_id=targets[0].service_id,
                  customer_id=targets[0].customer_id, runtime_attempt_id=41, fpm_generation=9)
             if private_probe else None)
    with ExitStack() as resources:
        backend = stage_fpm(resources, targets, scope, public_files=public_files)
        originals = [backend.healthy(target)["invocation"] for target in targets]
        with apache_fixture(targets) as (port, admission):
            if scope is not None:
                assert_private_probe(port, targets, scope)
            for target, host in zip(targets, HOSTS):
                starting_rows = ["own write", f"tenant {target.service_id}"]
                assert_site(target, request(port, host), starting_rows)
                assert_site(target, request(port, host, "POST"), [*starting_rows, "written by PHP"])
            sql.require(request(port, "foreign.invalid")[0] == 403, "Unrecognized Host reached tenant PHP")
            admission.hold(targets[0], True)
            held_status, _ = request(port, HOSTS[0], "POST")
            sql.require(held_status in (401, 403), f"Expected Apache to deny the held tenant, got {held_status}")
            assert_site(targets[1], request(port, HOSTS[1]),
                        ["own write", f"tenant {targets[1].service_id}", "written by PHP"])
            admission.hold(targets[0], False)
            assert_site(targets[0], request(port, HOSTS[0]),
                        ["own write", f"tenant {targets[0].service_id}", "written by PHP"])
            print("[PASS] Protected FastCGI admission, stock Apache and chrooted PHP-FPM served scoped MariaDB.")
            print("[PASS] A held tenant's PHP write was denied while its neighbor continued serving.")

            sql.run(SYSTEMCTL, "restart", sql.BACKEND_UNIT)
            sql.wait_for_backend()
            for target, host, invocation in zip(targets, HOSTS, originals):
                assert_site(target, request(port, host), ["own write", f"tenant {target.service_id}", "written by PHP"])
                sql.require(backend.healthy(target)["invocation"] == invocation, "MariaDB restart replaced an FPM pool")
            print("[PASS] Both live PHP pools reopened database sessions after the MariaDB restart.")
            if after_serving is not None:
                after_serving(targets, port)

            sql.stop_backend()
            try:
                try:
                    backend.healthy(targets[0])
                except (sql.prep.Refused, OSError):
                    pass
                else:
                    raise RuntimeError("Database-enabled FPM reported healthy while its backend was offline")
                backend.change(targets[0], "stop")
                sql.require(backend.stopped(targets[0]), "FPM could not stop during a database outage")
            finally:
                sql.start_backend(datadir)
            assert_site(targets[1], request(port, HOSTS[1]), ["own write", f"tenant {targets[1].service_id}", "written by PHP"])
            print("[PASS] Database outage held health while tenant stop and neighbor recovery still worked.")


if __name__ == "__main__":
    os.umask(0o022)
    sql.main(rehearse_php=rehearse)
