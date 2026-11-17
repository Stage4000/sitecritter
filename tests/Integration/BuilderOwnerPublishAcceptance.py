"""Actual owner controllers select the only artifacts consumed by rootless Apache.

Disposable SQLite/app bridge and existing synthetic admission only. No host activation.
"""
import argparse
import base64
from copy import deepcopy
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import tempfile
import ApacheBuilderRedirectAcceptance as apache

REPO = Path(__file__).resolve().parents[2]


def main(required):
    php = shutil.which("php")
    if php is None or not Path("/usr/sbin/apache2").is_file():
        print("[UNVERIFIED] Existing rootless Apache/PHP tools unavailable")
        return int(required)
    if os.geteuid() == 0:
        raise RuntimeError("Refusing to run the fixture as root")
    process = subprocess.Popen([php, str(REPO / "tests/Browser/builder-publication-fixture.php"), "--apache"],
                               stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True)

    def call(method="GET", path="/services/1/builder/releases", form=None, **controls):
        process.stdin.write(json.dumps({"method": method, "path": path, "form": form or {}, **controls}) + "\n")
        process.stdin.flush()
        line = process.stdout.readline()
        if not line or not line.startswith("{"):
            raise AssertionError("Owner controller fixture did not produce a JSON response: " + line[:200])
        result = json.loads(line)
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
        with tempfile.TemporaryDirectory(prefix="sc-owner-publish-") as directory:
            root = Path(directory)
            selection = apache.FixtureSelection(root / "releases")
            state = call()
            assert state["selected"] is None
            state = action(state, "save", redirects="/old -> /contact")
            assert state["status"] == 200 and state["selected"] is None
            state = publish(state)
            first = state["selected"]
            seed = base64.b64decode("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aN1kAAAAASUVORK5CYII=")
            first_media = {"media/" + apache.digest(seed) + ".png": seed}
            assert {path: raw for path, raw in first["files"].items() if path.startswith("media/")} == first_media

            def consume_and_probe(state, paths, expected, documents, generation):
                # Selection is never an independently built candidate: only the application's selected output.
                assert state["selected"] is not None
                apache.PAGE_PATHS = paths
                delivery = {"artifact": state["selected"], "redirects": state["redirects"]}
                release = selection.select(delivery)
                media = next(path for path in state["selected"]["files"] if path.startswith("media/"))
                tampered = deepcopy(delivery)
                tampered["artifact"]["files"][media] += b"altered-upload"
                apache.exercise(php, root, selection, release, generation, expected, "", (tampered,), documents=documents)

            docs = {"/": "Release fixture home", "/contact/": "Previous contact destination", "/about/": "Previous about copy"}
            consume_and_probe(state, {"/", "/contact", "/about"}, {"/old": apache.ORIGIN + "/contact/"}, docs, 11)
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
            consume_and_probe(refused, {"/", "/contact", "/about"}, {"/old": apache.ORIGIN + "/contact/"}, docs, 12)
            state = publish(state)
            second = state["selected"]
            changed_bytes = seed + b"changed-upload-bytes"
            next_media = {"media/" + apache.digest(changed_bytes) + ".png": changed_bytes}
            assert next_media != first_media
            assert {path: raw for path, raw in second["files"].items() if path.startswith("media/")} == next_media
            next_docs = {"/": "Release fixture home", "/contact/": "Previous contact destination", "/team/": "Next team destination"}
            next_rules = {source: apache.ORIGIN + "/team/" for source in ("/old", "/about", "/archive/earlier")}
            consume_and_probe(state, {"/", "/contact", "/team"}, next_rules, next_docs, 13)
            contact = next(page for page in state["pages"] if page["slug"] == "/contact")
            state = action(state, "save", redirects=rules + "\n/contact/ -> /team", omitted=[str(contact["id"])])
            assert state["selected"] == second
            state = publish(state)
            removed_rules = {**next_rules, "/contact": apache.ORIGIN + "/team/"}
            consume_and_probe(state, {"/", "/team"}, removed_rules,
                              {"/": "Release fixture home", "/team/": "Next team destination"}, 14)
            state = action(state, "rollback", release=first["id"], confirm="1")
            assert state["status"] == 200 and state["selected"] == first
            assert {path: raw for path, raw in state["selected"]["files"].items() if path.startswith("media/")} == first_media
            consume_and_probe(state, {"/", "/contact", "/about"}, {"/old": apache.ORIGIN + "/contact/"}, docs, 15)
            assert any(page["slug"] == "/team" for page in state["pages"]), "Rollback rewrote an editor draft"
            state = action(state, "withdraw", confirm="1")
            assert state["selected"] is None and state["redirects"] is None
        print("[PASS] Owner save/rename/remove/review/publish/rollback drove five rootless Apache selections; drafts, changed uploads and rejected approvals retained old HTTP routes/bytes")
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
