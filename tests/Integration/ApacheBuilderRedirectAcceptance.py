"""Verify generated Builder files and redirects behind real rootless Apache.

The selected files, FastCGI redirect responder and admission evidence belong
to a disposable fixture. No tenant PHP, TLS or host activation is involved.
"""

import argparse
import contextlib
from copy import deepcopy
from dataclasses import dataclass
import hashlib
import http.client
from html.parser import HTMLParser
import json
import os
from pathlib import Path
import re
import shutil
import socket
import struct
import subprocess
import sys
import tempfile
from urllib.parse import urlsplit
from xml.etree import ElementTree

sys.dont_write_bytecode = True

REPO = Path(__file__).resolve().parents[2]
HOST = "site.customer-1.invalid"
ORIGIN = "https://" + HOST
SITE = {"website_id": 20, "service_id": 1, "customer_id": 1, "origin": ORIGIN}
PAGE_PATHS = {"/", "/about", "/contact"}
RENAMED_PAGE_PATHS = {"/", "/about-us", "/contact"}
MODULES = ("mpm_event", "authz_core", "authn_core", "dir", "proxy", "proxy_fcgi", "authnz_fcgi", "setenvif")
PHP_PATH = r"^/((?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-][A-Za-z0-9_.-]*\.php)\z"
RENDER_CONFIG = r"""
require $argv[1] . '/tests/bootstrap.php';
$service = ['id' => 1, 'customer_id' => 1, 'service_type' => 'website_hosting'];
$target = App\Hosting\RuntimeTarget::fromService($service, $argv[2]);
$domains = [['domain_name' => 'site.customer-1.invalid', 'service_id' => 1,
    'customer_id' => 1, 'status' => 'dns_ready', 'is_primary' => 1]];
$config = (new App\Hosting\ApacheAdmissionConfig())->render($target, $domains, 'panel.control.invalid', 'active', true);
echo json_encode(['config' => $config, 'fingerprint' => $target->fingerprint()], JSON_THROW_ON_ERROR);
"""


def require(condition, message):
    if not condition:
        raise ValueError(message)


def digest(raw):
    return hashlib.sha256(raw).hexdigest()


def directory_path(path):
    return path if path == "/" else path + "/"


def verify_candidate(value):
    require(isinstance(value, dict) and set(value) == {"id", "manifestJson", "files"}, "Invalid artifact framing")
    require(isinstance(value["manifestJson"], str) and isinstance(value["files"], dict), "Invalid artifact types")
    manifest_bytes = value["manifestJson"].encode("utf-8")
    require(digest(manifest_bytes) == value["id"], "Invalid manifest digest")
    manifest = json.loads(manifest_bytes)
    fields = {"format", "site", "pages", "redirects", "files"}
    require(isinstance(manifest, dict) and set(manifest) in (fields, fields | {"appearance"}),
            "Invalid manifest framing")
    if "appearance" in manifest:
        appearance = manifest["appearance"]
        require(isinstance(appearance, dict) and set(appearance) == {"name", "accent", "footer_text"}
                and all(isinstance(value, str) for value in appearance.values())
                and re.fullmatch(r"#(?:[0-9a-f]{3}|[0-9a-f]{6})", appearance["accent"], re.I),
                "Invalid website appearance")
    # SHA-256 identifies bytes. This separate fixed fixture binding supplies the site and origin.
    site = manifest["site"]
    require(type(manifest["format"]) is int and manifest["format"] == 1 and site == SITE
            and all(type(site[key]) is int for key in ("website_id", "service_id", "customer_id")),
            "Wrong release site")

    pages = manifest["pages"]
    require(isinstance(pages, list) and len(pages) == len(PAGE_PATHS), "Invalid fixture page inventory")
    paths = set()
    page_ids = set()
    for page in pages:
        require(isinstance(page, dict) and set(page) == {"page_id", "revision_id", "path", "canonical"},
                "Invalid page binding")
        path = page["path"]
        require(isinstance(path, str) and path in PAGE_PATHS | RENAMED_PAGE_PATHS and path not in paths, "Invalid page path")
        require(type(page["page_id"]) is int and page["page_id"] > 0 and page["page_id"] not in page_ids
                and type(page["revision_id"]) is int and page["revision_id"] > 0, "Invalid revision binding")
        require(page["canonical"] == ORIGIN + directory_path(path), "Wrong canonical address")
        paths.add(path)
        page_ids.add(page["page_id"])

    require(paths in (PAGE_PATHS, RENAMED_PAGE_PATHS), "Invalid fixed fixture page set")

    files = {}
    expected_files = {directory_path(path).lstrip("/") + "index.html" for path in paths} | {"sitemap.xml"}
    media_files = set(value["files"]) - expected_files
    require(all(isinstance(path, str) and re.fullmatch(r"media/[a-f0-9]{64}\.(?:png|jpe?g|gif|webp)", path)
                for path in media_files), "Invalid immutable media path")
    require(isinstance(manifest["files"], dict) and set(manifest["files"]) == set(value["files"]) == expected_files | media_files,
            "Invalid fixture file inventory")
    for path, text in value["files"].items():
        require(isinstance(text, (str, bytes)), "Invalid fixture file type")
        raw = text if isinstance(text, bytes) else text.encode("utf-8")
        limit = 2097152 if path in media_files else 524288
        require(0 < len(raw) <= limit and manifest["files"][path] == {"size": len(raw), "sha256": digest(raw)},
                "Invalid fixture file bytes")
        if path in media_files:
            require(path.split("/")[1].split(".")[0] == digest(raw), "Media name does not bind its bytes")
        files[path] = raw
    require(sum(map(len, files.values())) <= 6291456, "Fixture release size exceeded")

    rules = {}
    allowed_targets = {directory_path(path) for path in paths}
    require(isinstance(manifest["redirects"], list) and 1 <= len(manifest["redirects"]) <= 20,
            "Invalid redirect inventory")
    for rule in manifest["redirects"]:
        require(isinstance(rule, dict) and set(rule) == {"from", "to"}, "Invalid redirect record")
        source = rule["from"]
        target = rule["to"]
        require(isinstance(source, str) and re.fullmatch(r"/[a-z0-9][a-z0-9_-]*(?:/[a-z0-9][a-z0-9_-]*)*", source)
                and len(source) <= 255 and source not in paths and source not in rules, "Invalid redirect source")
        require(isinstance(target, str) and target in allowed_targets, "Invalid redirect destination")
        rules[source] = ORIGIN + target
    return manifest_bytes, files, rules


@dataclass(frozen=True)
class Release:
    identifier: str
    sites_root: Path
    rules: dict
    request_rules: dict


class FixtureSelection:
    def __init__(self, root):
        self.root = root
        self.current = None

    def select(self, delivery):
        require(isinstance(delivery, dict) and set(delivery) == {"artifact", "redirects"}, "Invalid delivery framing")
        candidate = delivery["artifact"]
        manifest, files, rules = verify_candidate(candidate)
        request_rules = delivery["redirects"]
        expected = {path: destination for source, destination in rules.items() for path in (source, source + "/")}
        require(isinstance(request_rules, dict) and request_rules == expected, "Invalid redirect request paths")
        release = self.root / candidate["id"]
        public = release / "sites/service-1/public"
        if not release.exists():
            public.mkdir(parents=True, mode=0o700)
            (public.parent / "data").mkdir(mode=0o700)
            for name, raw in files.items():
                target = public / name
                target.parent.mkdir(parents=True, exist_ok=True)
                with target.open("xb") as stream:
                    require(stream.write(raw) == len(raw), "Short fixture write")
            with (release / "manifest.json").open("xb") as stream:
                require(stream.write(manifest) == len(manifest), "Short manifest write")

        require((release / "manifest.json").read_bytes() == manifest, "Manifest read-back mismatch")
        paths = list(public.rglob("*"))
        require(all(not path.is_symlink() for path in paths), "Unexpected fixture symbolic link")
        observed = {path.relative_to(public).as_posix(): path.read_bytes() for path in paths if path.is_file()}
        require(observed == files, "Candidate read-back mismatch")
        self.current = Release(candidate["id"], release / "sites", rules, request_rules)
        return self.current


def request(port, host, path, method="GET"):
    status, headers, body = request_with_headers(port, host, path, method)
    return status, headers.get("location"), body


def request_with_headers(port, host, path, method="GET", request_headers=None):
    with contextlib.closing(http.client.HTTPConnection("127.0.0.1", port, timeout=3)) as connection:
        connection.request(method, path, headers={**(request_headers or {}), "Host": host})
        result = connection.getresponse()
        return result.status, {key.lower(): value for key, value in result.getheaders()}, result.read()


class CanonicalParser(HTMLParser):
    def __init__(self):
        super().__init__()
        self.links = []

    def handle_starttag(self, tag, attrs):
        attributes = dict(attrs)
        if tag == "link" and attributes.get("rel") == "canonical":
            self.links.append(attributes.get("href"))


def verify_document(port, path, expected_text=None):
    status, location, body = request(port, HOST, path)
    assert (status, location) == (200, None), (path, status, location)
    parser = CanonicalParser()
    parser.feed(body.decode("utf-8"))
    assert parser.links == [ORIGIN + path], (path, parser.links)
    if expected_text is not None:
        assert expected_text in body.decode("utf-8"), (path, expected_text)


def configure(php, release, auth_port, generation):
    pattern = "^(?:" + "|".join(re.escape(path) for path in sorted(release.request_rules)) + r")\z"
    return configure_responder(php, release.sites_root, auth_port, generation, pattern)


def configure_responder(php, sites_root, auth_port, generation, pattern, checked_site=False):
    result = subprocess.run([php, "-r", RENDER_CONFIG, str(REPO), str(sites_root)],
                            capture_output=True, text=True, check=True, timeout=10)
    fixture = json.loads(result.stdout)
    # Only the generated static index belongs to this release.
    rendered = fixture["config"].replace("DirectoryIndex index.php index.html", "DirectoryIndex index.html")
    location = f'<LocationMatch "{PHP_PATH}">'
    assert rendered.count(location) == 1
    end = rendered.index("</LocationMatch>", rendered.index(location)) + len("</LocationMatch>")
    gate = rendered[rendered.index(location):end]
    assert "Require SiteCritterAdmission_1_1" in gate
    # Add only a fixture responder mapping, copying the exact native admission controls.
    rendered = rendered[:end] + "\n    " + gate.replace(PHP_PATH, pattern, 1) + rendered[end:]
    proxy = f'ProxyPassMatch "{PHP_PATH}"'
    assert rendered.count(proxy) == 1
    end = rendered.index("\n", rendered.index(proxy))
    start = rendered.rfind("\n", 0, rendered.index(proxy)) if checked_site else end
    endpoint = "checked-response" if checked_site else "redirect"
    route = f'\n            ProxyPassMatch "{pattern}" "unix:/run/sitecritter-fpm/scsite_1.sock|fcgi://localhost/{endpoint}"'
    rendered = rendered[:start] + route + rendered[end:]
    assert rendered.count("fcgi://127.0.0.1:991/") == 2
    rendered = rendered.replace("fcgi://127.0.0.1:991/", f"fcgi://127.0.0.1:{auth_port}/")
    assert rendered.count("SITECRITTER_CUSTOMER_ID=1\n") == 1
    rendered = rendered.replace("SITECRITTER_CUSTOMER_ID=1\n",
                                f"SITECRITTER_CUSTOMER_ID=1 SITECRITTER_FRONTEND_GENERATION={generation}\n")
    return rendered, fixture["fingerprint"]


def fastcgi_responder(path, respond):
    from ApacheRequestAcceptance import Backend, exact, parameters

    class ResponseBackend(Backend):
        def run(self):
            while not self.stopped.is_set():
                try:
                    client, _ = self.listener.accept()
                except socket.timeout:
                    continue
                try:
                    with client:
                        client.settimeout(3)
                        raw = bytearray()
                        for _ in range(64):
                            version, kind, rid, size, padding, reserved = struct.unpack("!BBHHBB", exact(client, 8))
                            assert version == 1 and rid == 1 and reserved == 0
                            body = exact(client, size)
                            exact(client, padding)
                            if kind == 4:
                                raw.extend(body)
                            if kind == 5 and not body:
                                break
                        else:
                            raise RuntimeError("Fixture FastCGI request exceeded record limit")

                        values = parameters(raw)
                        self.calls.append(values)
                        response = respond(values)
                        for offset in range(0, len(response), 65535):
                            payload = response[offset:offset + 65535]
                            client.sendall(struct.pack("!BBHHBB", 1, 6, 1, len(payload), 0, 0) + payload)
                        client.sendall(struct.pack("!BBHHBB", 1, 6, 1, 0, 0, 0))
                        client.sendall(struct.pack("!BBHHBB", 1, 3, 1, 8, 0, 0) + bytes(8))
                except Exception as error:
                    self.errors.append(repr(error))

    return ResponseBackend(path)


def redirect_responder(path, rules):
    def respond(values):
        method = values.get("REQUEST_METHOD")
        uri = values.get("REQUEST_URI", "").partition("?")[0]
        if method not in ("GET", "HEAD"):
            headers = "Status: 405 Method Not Allowed\r\nAllow: GET, HEAD"
        elif values.get("HTTP_HOST", "").lower() != HOST or uri not in rules:
            headers = "Status: 404 Not Found"
        else:
            headers = f"Status: 308 Permanent Redirect\r\nLocation: {rules[uri]}"
        return (headers + "\r\nContent-Type: text/plain\r\n\r\n").encode("ascii")

    return fastcgi_responder(path, respond)


def exercise(php, root, selection, release, generation, expected, about_text, invalid_candidates=(), documents=None, missing=()):
    from ApacheAdmissionAcceptance import Authorizer, a, fixture_module, server

    assert release.rules == expected
    fixture = fixture_module.AdmissionTest()
    fixture.setUp()
    authorizer = Authorizer(fixture)
    backend_path = root / f"redirect-{generation}.sock"
    with contextlib.ExitStack() as cleanup:
        cleanup.callback(authorizer.close)
        backend = redirect_responder(backend_path, release.request_rules)
        cleanup.callback(backend.close)
        rendered, fingerprint = configure(php, release, authorizer.port, generation)
        fixture.target.update(service_id=1, customer_id=1, target_fingerprint=fingerprint,
                              hosts_sha256=digest(a.canonical([HOST])))
        fixture.evidence = a.lease_evidence(fixture.target, fixture_module.BOOT, fixture.clock.now, fixture.clock.now, True)
        fixture.engine.frontend = fixture_module.gate(fixture.target, HOST, fixture.clock, generation=generation,
                                                      candidate=release.identifier)

        def authority(req):
            if req["host"] != HOST or req["service_id"] != 1 or req["customer_id"] != 1:
                raise a.Denied("wrong fixture site")
            return dict(fixture.target, host=HOST)

        fixture.authority.current.side_effect = authority
        with server(root, rendered, backend_path, MODULES) as port:
            authorizer.ports = (str(port), "80")
            for source, destination in expected.items():
                for path in (source, source + "/"):
                    before = authorizer.calls
                    assert request(port, HOST, path)[:2] == (308, destination), path
                    assert authorizer.calls >= before + 2, "Redirect bypassed admission"
                    assert request(port, HOST, path, "HEAD") == (308, destination, b""), path
                verify_document(port, urlsplit(destination).path)

            if documents is None:
                documents = {"/": "Release fixture home", "/contact/": "Previous contact destination", "/about/": about_text}
            for path, text in documents.items():
                verify_document(port, path, text)
            media = {"/" + path: (release.sites_root / "service-1/public" / path).read_bytes()
                     for path in verify_candidate_files(release) if path.startswith("media/")}
            for path, expected_bytes in media.items():
                assert request(port, HOST, path) == (200, None, expected_bytes), path
            status, location, body = request(port, HOST, "/sitemap.xml")
            assert (status, location) == (200, None)
            locations = ElementTree.fromstring(body).findall("{*}url/{*}loc")
            assert sorted(node.text for node in locations) == sorted(ORIGIN + path for path in documents)

            for path in missing:
                assert request(port, HOST, path)[:2] == (404, None), path

            for route in ("//old", "/old//", "/old/extra", "/%6Fld", "/%6Fld/", "/old%2F", "/old%2F/"):
                status, location, _ = request(port, HOST, route)
                assert status >= 400 and location is None, (route, status, location)
            for path in ("/old", "/old/"):
                assert request(port, HOST, path, "POST")[:2] == (405, None), path
            count = len(backend.calls)
            for path in ("/old", "/old/", "/about", *media):
                status, location, _ = request(port, "other.customer-2.invalid", path)
                assert (status, location) == (403, None), (path, status, location)
            fixture.evidence["held"] = True
            for path in ("/old", "/old/", "/about", "/sitemap.xml", *media):
                status, location, _ = request(port, HOST, path)
                # The native authenticator may deny before Apache reaches authorization.
                assert status in (401, 403) and location is None, (path, status, location)
            assert len(backend.calls) == count, "Denied request reached redirect responder"
            fixture.evidence["held"] = False
            assert request(port, HOST, "/old/")[:2] == (308, expected["/old"])

            for tampered in invalid_candidates:
                try:
                    selection.select(tampered)
                except ValueError:
                    pass
                else:
                    raise AssertionError("Tampered fixture was selected")
                assert selection.current is release
                assert request(port, HOST, "/old/")[:2] == (308, expected["/old"])


def verify_candidate_files(release):
    """Only files already checked and read back by FixtureSelection are inspected."""
    public = release.sites_root / "service-1/public"
    return [path.relative_to(public).as_posix() for path in public.rglob("*") if path.is_file()]


def main(require_tools):
    php = shutil.which("php")
    available = os.name == "posix" and php is not None and Path("/usr/sbin/apache2").is_file()
    if not available or any(not Path(f"/usr/lib/apache2/modules/mod_{name}.so").is_file() for name in MODULES):
        print("[UNVERIFIED] Rootless Apache/PHP fixture tools unavailable")
        return int(require_tools)
    if os.geteuid() == 0:
        raise RuntimeError("Refusing to run Apache fixture as root")
    output = subprocess.run([php, str(REPO / "tests/Integration/fixtures/render-builder-release-candidates.php")],
                            capture_output=True, text=True, check=True, timeout=20)
    artifacts = json.loads(output.stdout)
    assert set(artifacts) == {"previous", "next"}
    assert artifacts["previous"]["artifact"]["id"] != artifacts["next"]["artifact"]["id"]
    tampered = deepcopy(artifacts["previous"])
    tampered["artifact"]["files"]["index.html"] += "\nAltered fixture output.\n"
    wrong_alias = deepcopy(artifacts["previous"])
    wrong_alias["redirects"]["/old//"] = wrong_alias["redirects"].pop("/old/")
    foreign = deepcopy(artifacts["previous"])
    manifest = json.loads(foreign["artifact"]["manifestJson"])
    manifest["site"]["customer_id"] = 2
    foreign["artifact"]["manifestJson"] = json.dumps(manifest)
    foreign["artifact"]["id"] = digest(foreign["artifact"]["manifestJson"].encode("utf-8"))
    with tempfile.TemporaryDirectory(prefix="sc-builder-redirect-") as directory:
        root = Path(directory)
        selection = FixtureSelection(root / "releases")
        previous = selection.select(artifacts["previous"])
        exercise(php, root, selection, previous, 7, {"/old": ORIGIN + "/contact/"}, "Previous about copy")
        following = selection.select(artifacts["next"])
        renamed = ORIGIN + "/about-us/"
        exercise(php, root, selection, following, 8, {"/old": renamed, "/earlier": renamed, "/about": renamed},
                 "Next about destination", (tampered, wrong_alias, foreign),
                 documents={"/": "Release fixture home", "/contact/": "Previous contact destination",
                            "/about-us/": "Next about destination"})
        rolled_back = selection.select(artifacts["previous"])
        assert rolled_back.identifier == previous.identifier
        exercise(php, root, selection, rolled_back, 9, {"/old": ORIGIN + "/contact/"}, "Previous about copy",
                 missing=("/about-us", "/about-us/"))
    print("[PASS] Rootless Apache served checked Builder files, post-admission redirects, and the prior release on rollback")
    print("[UNVERIFIED] This fixture uses synthetic authority and a redirect responder. No host activation or TLS was tested.")
    return 0


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--require-tools", action="store_true")
    sys.exit(main(parser.parse_args().require_tools))
