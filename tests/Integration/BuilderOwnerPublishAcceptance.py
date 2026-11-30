"""Actual owner controllers and checked release responses behind rootless Apache.

Disposable SQLite/app bridge and existing synthetic admission only. No host activation.
"""
import argparse
import base64
from contextlib import ExitStack, contextmanager
from http import HTTPStatus
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import tempfile
from threading import Lock
from xml.etree import ElementTree
import ApacheBuilderRedirectAcceptance as apache

REPO = Path(__file__).resolve().parents[2]


@contextmanager
def checked_http(php, root, exchange):
    from ApacheAdmissionAcceptance import Authorizer, a, fixture_module, server

    def respond(params):
        # The chosen socket is bound to the only admitted test site. The gate
        # validates the actual request host before this fixed identity is used.
        result = exchange({"admittedRequest": {"host": apache.HOST, "method": params["REQUEST_METHOD"],
                                                "target": params["REQUEST_URI"]}})
        status = HTTPStatus(result["status"])
        headers = result["headers"]
        headers.setdefault("Content-Type", "text/plain; charset=UTF-8")
        prefix = f"Status: {status.value} {status.phrase}\r\n"
        prefix += "".join(f"{name}: {value}\r\n" for name, value in headers.items())
        return (prefix + "\r\n").encode("ascii") + base64.b64decode(result["body"], validate=True)

    sites = root / "sites"
    public = sites / "service-1" / "public"
    public.mkdir(parents=True)
    (public / "legacy.html").write_text("Unselected mutable output", encoding="utf-8")
    fixture = fixture_module.AdmissionTest()
    fixture.setUp()
    generation = 11
    backend_path = root / "checked.sock"
    with ExitStack() as cleanup:
        authorizer = Authorizer(fixture)
        cleanup.callback(authorizer.close)
        backend = apache.fastcgi_responder(backend_path, respond)
        cleanup.callback(backend.close)
        rendered, fingerprint = apache.configure_responder(php, sites, authorizer.port, generation, r"^/.*\z", checked_site=True)
        fixture.target.update(service_id=1, customer_id=1, target_fingerprint=fingerprint,
                              hosts_sha256=apache.digest(a.canonical([apache.HOST])))
        fixture.evidence = a.lease_evidence(fixture.target, fixture_module.BOOT, fixture.clock.now, fixture.clock.now, True)
        fixture.engine.frontend = fixture_module.gate(fixture.target, apache.HOST, fixture.clock, generation=generation)

        def authority(req):
            if req["host"] != apache.HOST or req["service_id"] != 1 or req["customer_id"] != 1:
                raise a.Denied("wrong fixture site")
            return dict(fixture.target, host=apache.HOST)

        fixture.authority.current.side_effect = authority
        port = cleanup.enter_context(server(root, rendered, backend_path, apache.MODULES))
        authorizer.ports = (str(port), "80")
        yield port, authorizer, fixture, backend


def main(required):
    php = shutil.which("php")
    if php is None or not Path("/usr/sbin/apache2").is_file():
        print("[UNVERIFIED] Existing rootless Apache/PHP tools unavailable")
        return int(required)
    if os.geteuid() == 0:
        raise RuntimeError("Refusing to run the fixture as root")
    process = subprocess.Popen([php, str(REPO / "tests/Browser/builder-publication-fixture.php"), "--apache"],
                               stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True)

    wire = Lock()

    def exchange(message):
        with wire:
            process.stdin.write(json.dumps(message) + "\n")
            process.stdin.flush()
            line = process.stdout.readline()
        if not line or not line.startswith("{"):
            raise AssertionError("Owner controller fixture did not produce a JSON response: " + line[:200])
        return json.loads(line)

    def call(method="GET", path="/services/1/builder/releases", form=None, **controls):
        result = exchange({"method": method, "path": path, "form": form or {}, **controls})
        if result["selected"] is not None:
            for path, value in result["selected"]["files"].items():
                if isinstance(value, dict):
                    assert set(value) == {"base64"}
                    result["selected"]["files"][path] = base64.b64decode(value["base64"], validate=True)
        return result

    def action(state, operation, **fields):
        return call("POST", form={"_csrf": "publication-fixture-token", "revision": str(state["revision"]),
                                  "action": operation, **fields})

    def publish(state):
        match = re.search(r'name="candidate" value="([a-f0-9]{64})"', state["body"])
        assert match, state["body"][-1500:]
        result = action(state, "publish", candidate=match.group(1), confirm="1")
        assert result["status"] == 200 and result["selected"] is not None
        return result

    try:
        with ExitStack() as cleanup:
            directory = cleanup.enter_context(tempfile.TemporaryDirectory(prefix="sc-owner-publish-"))
            port, authorizer, fixture, backend = cleanup.enter_context(checked_http(php, Path(directory), exchange))

            def get(path):
                return apache.request_with_headers(port, apache.HOST, path)

            state = call()
            assert state["selected"] is None
            assert get("/")[0] == 404
            state = action(state, "save", redirects="/old -> /contact")
            assert state["status"] == 200 and state["selected"] is None
            state = publish(state)
            first = state["selected"]
            seed = base64.b64decode("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aN1kAAAAASUVORK5CYII=")
            first_media = {"media/" + apache.digest(seed) + ".png": seed}
            assert {path: raw for path, raw in first["files"].items() if path.startswith("media/")} == first_media

            def consume_and_probe(state, paths, expected, documents):
                assert state["selected"] is not None
                apache.PAGE_PATHS = paths
                _, files, rules = apache.verify_candidate(state["selected"])
                assert rules == expected
                for source, destination in expected.items():
                    for path in (source, source + "/"):
                        before = authorizer.calls
                        status, headers, body = get(path)
                        assert (status, headers["location"], body) == (308, destination, b"")
                        assert headers.get("cache-control") == "no-store"
                        assert authorizer.calls >= before + 2, "Public response bypassed admission"
                        assert apache.request(port, apache.HOST, path, "HEAD") == (308, destination, b"")
                for path, text in documents.items():
                    apache.verify_document(port, path, text)
                    status, headers, raw = get(path)
                    assert status == 200 and headers.get("content-type") == "text/html; charset=UTF-8"
                    assert headers.get("cache-control") == "no-store"
                    assert raw == files[path.lstrip("/") + "index.html"]
                    assert apache.request(port, apache.HOST, path, "HEAD") == (200, None, b"")
                status, headers, raw = get("/sitemap.xml")
                assert status == 200 and headers.get("content-type") == "application/xml; charset=UTF-8"
                assert raw == files["sitemap.xml"]
                locations = ElementTree.fromstring(raw).findall("{*}url/{*}loc")
                assert sorted(node.text for node in locations) == sorted(apache.ORIGIN + path for path in documents)
                for path, raw in files.items():
                    if path.startswith("media/"):
                        status, headers, served = get("/" + path)
                        assert (status, headers.get("content-type"), served) == (200, "image/png", raw)

            docs = {"/": "Release fixture home", "/contact/": "Previous contact destination", "/about/": "Previous about copy"}
            consume_and_probe(state, {"/", "/contact", "/about"}, {"/old": apache.ORIGIN + "/contact/"}, docs)
            assert apache.request(port, apache.HOST, "/contact?from=old") == (308, apache.ORIGIN + "/contact/?from=old", b"")
            assert apache.request(port, apache.HOST, "/old?from=old") == (308, apache.ORIGIN + "/contact/", b"")
            assert get("/contact/?from=old")[2] == get("/contact/")[2]
            for path in ("//old", "/old//", "/old/extra", "/%6Fld", "/%6Fld/", "/old%2F", "/index.php", "/legacy.html"):
                status, headers, _ = get(path)
                assert status >= 400 and "location" not in headers, path
            for path in ("/", "/old/", "/sitemap.xml"):
                status, headers, _ = apache.request_with_headers(port, apache.HOST, path, "POST")
                assert status == 405 and headers.get("allow") == "GET, HEAD" and "location" not in headers
            original_media = "/" + next(iter(first_media))
            count = len(backend.calls)
            status, headers, _ = apache.request_with_headers(port, "other.customer-2.invalid", "/old/",
                                                             request_headers={"X-Forwarded-Host": apache.HOST,
                                                                              "X-Sitecritter-Service-Id": "1"})
            assert status in (401, 403) and "location" not in headers
            for path in ("/", "/old/", original_media):
                status, location, _ = apache.request(port, "other.customer-2.invalid", path)
                assert (status, location) in ((401, None), (403, None))
            fixture.evidence["held"] = True
            for path in ("/", "/old/", "/sitemap.xml", original_media):
                status, location, _ = apache.request(port, apache.HOST, path)
                assert (status, location) in ((401, None), (403, None))
            assert len(backend.calls) == count, "Held or wrong-host requests reached the responder"
            fixture.evidence["held"] = False
            changed = call(changeUpload=True)
            assert changed["selected"] == first, "An upload edit changed selected immutable bytes"
            about = next(page for page in state["pages"] if page["slug"] == "/about")
            edited = call("POST", "/services/1/builder/pages/" + str(about["id"]), {
                "_csrf": "publication-fixture-token", "access_revision": str(about["current_revision_id"]),
                "title": "Next team destination", "slug": "/team", "hero_heading": "Next team destination",
                "hero_body": "This page has a new address, reviewed before publication."})
            assert edited["selected"] == first
            state = call()
            assert "/about -&gt; /team" in state["body"]
            # Save the published canonical address as the source. Both of its request
            # spellings resolve through the same checked rule.
            rules = "/old -> /team\n/about/ -> /team\n/archive/earlier/ -> /old"
            state = action(state, "save", redirects=rules)
            assert state["status"] == 200 and state["selected"] == first
            refused = action(state, "publish", candidate=first["id"], confirm="1")
            assert refused["status"] == 409 and refused["selected"] == first
            # Renamed draft and saved redirect rules still serve the previous HTTP routes.
            consume_and_probe(refused, {"/", "/contact", "/about"}, {"/old": apache.ORIGIN + "/contact/"}, docs)
            state = publish(state)
            second = state["selected"]
            changed_bytes = seed + b"changed-upload-bytes"
            next_media = {"media/" + apache.digest(changed_bytes) + ".png": changed_bytes}
            assert next_media != first_media
            assert {path: raw for path, raw in second["files"].items() if path.startswith("media/")} == next_media
            next_docs = {"/": "Release fixture home", "/contact/": "Previous contact destination", "/team/": "Next team destination"}
            next_rules = {source: apache.ORIGIN + "/team/" for source in ("/old", "/about", "/archive/earlier")}
            consume_and_probe(state, {"/", "/contact", "/team"}, next_rules, next_docs)
            assert get(original_media)[0] == 404
            contact = next(page for page in state["pages"] if page["slug"] == "/contact")
            state = action(state, "save", redirects=rules + "\n/contact/ -> /team", omitted=[str(contact["id"])])
            assert state["selected"] == second
            state = publish(state)
            removed_rules = {**next_rules, "/contact": apache.ORIGIN + "/team/"}
            consume_and_probe(state, {"/", "/team"}, removed_rules,
                              {"/": "Release fixture home", "/team/": "Next team destination"})
            state = action(state, "rollback", release=first["id"], confirm="1")
            assert state["status"] == 200 and state["selected"] == first
            assert {path: raw for path, raw in state["selected"]["files"].items() if path.startswith("media/")} == first_media
            consume_and_probe(state, {"/", "/contact", "/about"}, {"/old": apache.ORIGIN + "/contact/"}, docs)
            assert get("/team/")[0] == 404 and get("/" + next(iter(next_media)))[0] == 404
            assert any(page["slug"] == "/team" for page in state["pages"]), "Rollback rewrote an editor draft"
            state = action(state, "withdraw", confirm="1")
            assert state["selected"] is None and state["redirects"] is None
            for path in ("/", "/about/", "/old/", "/sitemap.xml", original_media, "/legacy.html"):
                status, headers, result = get(path)
                assert status == 404 and "location" not in headers and b"Unselected mutable output" not in result
                assert headers.get("cache-control") == "no-store"
        print("[PASS] One rootless Apache listener used the product responder across owner selection, rename, removal, rollback and withdrawal")
        print("[UNVERIFIED] Synthetic authority only; no installed host, real TLS origin or production activation")
        return 0
    finally:
        process.stdin.close()
        process.wait(timeout=15)
        stderr = process.stderr.read()
        assert process.returncode == 0, stderr


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--require-tools", action="store_true")
    raise SystemExit(main(parser.parse_args().require_tools))
