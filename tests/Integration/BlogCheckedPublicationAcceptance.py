"""Serve only the checked Blog generation over disposable loopback HTTP."""

import base64
import hashlib
import http.client
from http.server import BaseHTTPRequestHandler, HTTPServer
import json
from mimetypes import guess_type
from pathlib import Path
import re
import shutil
import subprocess
import threading


HOST = "site.customer-1.invalid"
FIXTURE = Path(__file__).parent / "fixtures" / "blog-checked-publication.php"


def run():
    php = shutil.which("php")
    if php is None:
        raise RuntimeError("PHP is required for checked Blog delivery acceptance")
    process = subprocess.Popen([php, str(FIXTURE)], stdin=subprocess.PIPE,
                               stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True)
    lock = threading.Lock()

    def fixture(op, **values):
        with lock:
            process.stdin.write(json.dumps({"op": op, **values}) + "\n")
            process.stdin.flush()
            line = process.stdout.readline()
            if not line:
                raise RuntimeError("The checked Blog fixture ended without a reply")
            return json.loads(line)["value"]

    class Delivery(BaseHTTPRequestHandler):
        def log_message(self, *_):
            pass

        def respond(self, status, content=b"", content_type="text/html", location=None):
            self.send_response(status)
            self.send_header("Content-Type", content_type)
            self.send_header("Content-Length", str(len(content)))
            if location is not None:
                self.send_header("Location", location)
            self.end_headers()
            self.wfile.write(content)

        def do_GET(self):
            # Site identity is fixed inside the synthetic composition, never derived from Host.
            path = self.requestline.split()[1]
            if self.headers.get_all("Host") != [HOST] or not re.fullmatch(r"/[a-z0-9/_.-]*", path) or "//" in path or ".." in path:
                return self.respond(404)
            delivery = fixture("delivery")
            if path in delivery["redirects"]:
                return self.respond(308, location=delivery["redirects"][path])
            if path.endswith("/"):
                name = path[1:] + "index.html"
            elif re.fullmatch(r"/(blog/)?media/[a-f0-9]{64}\.(png|jpe?g|gif|webp)", path) or path == "/sitemap.xml":
                name = path[1:]
            else:
                return self.respond(404)
            encoded = delivery["files"].get(name)
            if encoded is None:
                return self.respond(404)
            return self.respond(200, base64.b64decode(encoded, validate=True), guess_type(name)[0] or "application/octet-stream")

    server = HTTPServer(("127.0.0.1", 0), Delivery)
    thread = threading.Thread(target=server.serve_forever, daemon=True)
    thread.start()

    def get(path, host=HOST):
        conn = http.client.HTTPConnection("127.0.0.1", server.server_port, timeout=7)
        try:
            conn.request("GET", path, headers={"Host": host})
            response = conn.getresponse()
            return response.status, dict(response.getheaders()), response.read()
        finally:
            conn.close()

    def select(article, revision):
        candidate = fixture("prepare", article=article, revision=revision)
        assert fixture("select", article=article, revision=revision, **candidate) == candidate["id"]
        return candidate["id"]

    try:
        first = fixture("draft", title="First article", body="Exact first published body.", asset=1, revision=0)
        second = fixture("draft", title="Other private draft", body="Keep private until selected.", revision=0)
        home = get("/")
        contact = get("/contact/")
        redirect = get("/old")
        assert home[0] == contact[0] == 200 and redirect[0] == 308
        assert redirect[1]["Location"] == f"https://{HOST}/contact/"
        assert get("/blog/")[0] == 404
        previous = select(first, 1)
        index = get("/blog/")
        article = get("/blog/first-article/")
        assert index[0] == article[0] == 200
        assert b"/blog/first-article/" in index[2] and b"Other private draft" not in index[2]
        assert b"Exact first published body." in article[2]
        assert f'<link rel="canonical" href="https://{HOST}/blog/first-article/">'.encode() in article[2]
        photo = re.search(rb'src="(/blog/media/([a-f0-9]{64})\.png)"', article[2])
        assert photo is not None
        path = photo[1].decode()
        image = get(path)
        assert image[0] == 200 and image[1]["Content-Type"] == "image/png"
        assert hashlib.sha256(image[2]).hexdigest() == photo[2].decode()
        assert get("/blog/", "foreign.invalid")[0] == 404
        assert get("/%62log/")[0] == 404
        assert get("/blog/other-private-draft/")[0] == 404
        fixture("draft", title="New first article", body="Private updated body.", asset=1, article=first, revision=1)
        fixture("image")
        assert get("/blog/first-article/")[2] == article[2] and get(path)[2] == image[2]
        select(second, 1)
        assert get("/blog/other-private-draft/")[0] == 200
        assert get("/blog/first-article/")[2] == article[2] and get(path)[2] == image[2]
        fixture("rollback", generation=2, id=previous)
        assert get("/blog/")[2] == index[2] and get("/blog/other-private-draft/")[0] == 404
        assert get("/")[2] == home[2] and get("/contact/")[2] == contact[2]
        assert get("/old/")[1]["Location"] == redirect[1]["Location"]
        fixture("hold")
        assert all(get(path)[0] == 404 for path in ("/", "/old", "/blog/", path))
        print("[PASS] Checked Blog selection, article and image bytes, rollback and admission over disposable loopback HTTP")
    finally:
        server.shutdown()
        server.server_close()
        thread.join(timeout=5)
        process.stdin.close()
        process.wait(timeout=12)
        assert process.returncode == 0, process.stderr.read()


if __name__ == "__main__":
    run()
