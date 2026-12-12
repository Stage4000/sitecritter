"""Serve only the checked Blog generation over disposable loopback HTTP."""

import base64
import hashlib
import http.client
from http.server import BaseHTTPRequestHandler, HTTPServer
import json
from pathlib import Path
import re
import shutil
import subprocess
import threading


HOST = "site.customer-1.invalid"
CONTENT_TYPES = {
    ".html": "text/html",
    ".xml": "application/xml",
    ".png": "image/png",
    ".jpg": "image/jpeg",
    ".jpeg": "image/jpeg",
    ".gif": "image/gif",
    ".webp": "image/webp",
}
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

        def respond(self, status, content=b"", suffix=".html", location=None):
            self.send_response(status)
            self.send_header("Content-Type", CONTENT_TYPES.get(suffix, "application/octet-stream"))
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
            return self.respond(200, base64.b64decode(encoded, validate=True), Path(name).suffix)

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

    def review(article, previous=None):
        path = f"/services/10/articles/{article}/release"
        response = fixture("route", path=path, query={} if previous is None else {"previous": previous})
        assert response["status"] == 200 and response["headers"]["Cache-Control"] == "private, no-store"
        return path, response["body"]

    def approval(body):
        return re.search(r'name="approval" value="([a-f0-9]{48})"', body)[1]

    def schedule_approval(body):
        return re.search(r'name="approval" value="([a-f0-9]{48})">\s*<input[^>]*name="release_action" value="schedule"', body)[1]

    def confirm(path, token, csrf="synthetic-blog-release-review", release_action="select", **options):
        return fixture("route", path=path, method="POST",
                       form={"_csrf": csrf, "approval": token, "confirm": "1", "release_action": release_action}, **options)

    def reject(path, token, **options):
        response = confirm(path, token, **options)
        assert response["status"] == 409 and 'name="approval"' not in response["body"]
        assert "Open a fresh release review" in response["body"]

    def select(article, checked=None):
        path, body = checked if checked is not None else review(article)
        response = confirm(path, approval(body))
        assert response["status"] == 303 and response["headers"]["Location"] == path
        return review(article)[1]

    try:
        fixture("website-settings", name="Published Harbor", accent="#863", footer="Harbor footer <em>public copy</em>")
        public_builder = fixture("publish-builder")
        first = fixture("draft", title="First article", body="Exact first published body. <mark>Sample text</mark>",
                        asset=1, author="Alex Rivera", topic="Field notes", revision=0)
        second = fixture("draft", title="Other private draft", body="Keep private until selected.", topic="Field notes", revision=0)
        home = get("/")
        contact = get("/contact/")
        redirect = get("/old")
        assert home[0] == contact[0] == 200 and redirect[0] == 308
        assert home[1]["Content-Type"] == contact[1]["Content-Type"] == "text/html"
        assert redirect[1]["Location"] == f"https://{HOST}/contact/"
        assert get("/blog/")[0] == 404
        preview_path = f"/services/10/articles/{first}/preview"
        preview = fixture("route", path=preview_path)
        assert preview["status"] == 200 and "Review Blog release" in preview["body"]
        path, checked = review(first)
        assert "First article" in checked and "Article version 1" in checked and "Back to saved draft preview" in checked
        assert "Reading" in checked and "Author and topic shown" in checked
        assert "Published website appearance" in checked and "Published Harbor" in checked and "#863" in checked
        assert "Harbor footer &lt;em&gt;public copy&lt;/em&gt;" in checked
        archive_link = re.search(r"(/blog/topics/[a-z0-9-]+/)", checked)
        assert archive_link is not None and "Topic archives" in checked and "Field notes" in checked
        archive_path = archive_link[1]
        assert get(archive_path)[0] == 404
        assert "Exact first published body. &lt;mark&gt;Sample text&lt;/mark&gt;" in checked
        assert '<mark>Sample text</mark>' not in checked
        assert fixture("route", path=path, actor=2)["status"] == 404
        reject(path, "not-a-review-nonce")
        reject(path, approval(review(first)[1]), expire=True)
        path, checked = review(first)
        reject(path, approval(checked), csrf="expired-session")
        assert get("/blog/")[0] == 404
        fixture("website-settings", name="Unselected Harbor", accent="#4e6aa0", footer="Unselected footer")
        selected = select(first, (path, checked))
        assert "Verified against the selected website release" in selected
        index = get("/blog/")
        article = get("/blog/first-article/")
        assert index[0] == article[0] == 200
        assert all(b"Published Harbor" in body and b"solid #863" in body
                   and b"Harbor footer &lt;em&gt;public copy&lt;/em&gt;" in body for body in (index[2], article[2]))
        assert b"Unselected Harbor" not in index[2] + article[2] and b"Unselected footer" not in index[2] + article[2]
        assert b"/blog/first-article/" in index[2] and b"Other private draft" not in index[2]
        assert b"Exact first published body." in article[2]
        assert b'class="blog-index"' in index[2] and b"By Alex Rivera" in index[2]
        assert b"By Alex Rivera" in article[2]
        assert f'href="{archive_path}">Field notes</a>'.encode() in article[2]
        assert f'href="{archive_path}">Field notes</a>'.encode() in index[2]
        archive = get(archive_path)
        assert archive[0] == 200 and b"<h1>Field notes</h1>" in archive[2]
        assert b"Published Harbor" in archive[2] and b"solid #863" in archive[2]
        assert f'<link rel="canonical" href="https://{HOST}{archive_path}">'.encode() in archive[2]
        assert b'href="/blog/first-article/"' in archive[2] and b"Other private draft" not in archive[2]
        assert get(archive_path, "foreign.invalid")[0] == 404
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
        stale_path, stale = review(second)
        fixture("draft", title="Other private draft", body="Keep private until selected.", topic="Field notes", article=second, revision=1)
        reject(stale_path, approval(stale))
        fixture("draft", title="New first article", body="Private updated body.", topic="Private topic", asset=1, article=first, revision=1)
        fixture("image")
        assert get("/blog/first-article/")[2] == article[2] and get(path)[2] == image[2]
        old_layout = review(second)
        layout_page = fixture("route", path="/services/10/builder/blog-layout")
        assert layout_page["status"] == 200
        layout_form = {name: re.search(r'name="' + name + r'" value="([^"<>]*)"', layout_page["body"])[1]
                       for name in ("_csrf", "layout_identity", "revision")}
        saved = fixture("route", path="/services/10/builder/blog-layout", method="POST",
                        form={**layout_form, "layout": "feature"})
        assert saved["status"] == 303
        reject(old_layout[0], approval(old_layout[1]))
        assert get("/blog/")[2] == index[2] and get("/blog/first-article/")[2] == article[2]
        assert get(archive_path)[2] == archive[2]
        feature = review(second)
        assert "Photo feature" in feature[1] and "Layout version 1" in feature[1] and "Author and topic hidden" in feature[1]
        reserved = review(first)
        selected = select(second, feature)
        reject(reserved[0], approval(reserved[1]))
        assert get("/blog/other-private-draft/")[0] == 200
        feature_index = get("/blog/")[2]
        feature_article = get("/blog/first-article/")[2]
        assert b'class="blog-index blog-index-feature"' in feature_index
        assert b'class="blog-article-intro-feature"' in feature_article
        assert b"By Alex Rivera" not in feature_index + feature_article and b"Topic: Field notes" not in feature_index + feature_article
        assert archive_path.encode() not in feature_index + feature_article and get(archive_path)[0] == 404
        assert b"Exact first published body." in feature_article and b"Private updated body." not in feature_article
        assert get(path)[2] == image[2]
        previous = re.search(r'\?previous=([a-f0-9]{64})', selected)[1]
        rollback_path, rollback_review = review(second, previous=previous)
        assert "Release to restore" in rollback_review and "First article" in rollback_review
        assert "Reading" in rollback_review and "Author and topic shown" in rollback_review
        assert archive_path in rollback_review
        assert "Exact first published body." in rollback_review and "Private updated body." not in rollback_review
        response = confirm(rollback_path, approval(rollback_review))
        assert response["status"] == 303 and response["headers"]["Location"] == rollback_path
        reject(rollback_path, approval(rollback_review))
        assert get("/blog/")[2] == index[2] and get("/blog/other-private-draft/")[0] == 404
        assert get(archive_path)[2] == archive[2]
        assert get("/blog/first-article/")[2] == article[2] and "Photo feature" in review(second)[1]
        assert get("/")[2] == home[2] and get("/contact/")[2] == contact[2]
        assert get("/old/")[1]["Location"] == redirect[1]["Location"]
        assert fixture("publish-builder") != public_builder
        assert get("/blog/")[0] == get(archive_path)[0] == 404
        refresh_path, refreshed = review(first)
        assert "Unselected Harbor" in refreshed and "#4e6aa0" in refreshed and "Unselected footer" in refreshed
        select(first, (refresh_path, refreshed))
        updated_blog = get("/blog/")[2]
        assert b"Unselected Harbor" in updated_blog and b"solid #4e6aa0" in updated_blog and b"Unselected footer" in updated_blog

        scheduled = fixture("draft", title="Scheduled story", body="Only visible after the planned time.", revision=0)
        plan_path = f"/services/10/articles/{scheduled}/publication-plan"

        def plan(version, minute):
            return fixture("route", path=plan_path, method="POST", form={
                "_csrf": "synthetic-blog-release-review", "action": "save", "article_revision": "1", "plan_version": str(version),
                "local_time": f"2099-05-05T10:{minute}", "timezone": "UTC", "checked_utc": f"2099-05-05T10:{minute}:00Z",
            })

        assert plan(0, "05")["status"] == 303
        time_page = fixture("route", path="/services/10/articles/time-preview", query={"article": scheduled})
        assert time_page["status"] == 200 and f'href="/services/10/articles/{scheduled}/release">Review Blog release</a>' in time_page["body"]
        schedule_path, planned = review(scheduled)
        assert "Schedule for the planned time" in planned and "2099-05-05T10:05:00Z" in planned
        assert fixture("publish-due", clock="2099-05-05T10:05:00Z") == {"selected": 0, "review": 0}
        reject(schedule_path, schedule_approval(planned))
        _, planned = review(scheduled)
        assert plan(1, "10")["status"] == 303
        reject(schedule_path, schedule_approval(planned), release_action="schedule")
        _, planned = review(scheduled)
        assert confirm(schedule_path, schedule_approval(planned), release_action="schedule")["status"] == 303
        assert "This release is scheduled for" in review(scheduled)[1]
        assert get("/blog/scheduled-story/")[0] == 404
        assert fixture("publish-due", clock="2099-05-05T10:09:59Z") == {"selected": 0, "review": 0}
        assert fixture("publish-due", clock="2099-05-05T10:10:00Z") == {"selected": 1, "review": 0}
        assert b"Only visible after the planned time." in get("/blog/scheduled-story/")[2]
        assert "The scheduler selected this release" in review(scheduled)[1]
        assert fixture("publish-due", clock="2099-05-05T10:11:00Z") == {"selected": 0, "review": 0}
        fixture("hold")
        assert all(get(address)[0] == 404 for address in ("/", "/old", "/blog/", path, archive_path))
        assert fixture("route", path=rollback_path)["status"] == 404
        print("[PASS] Checked Blog selection, article and image bytes, rollback and admission over disposable loopback HTTP")
    finally:
        server.shutdown()
        server.server_close()
        thread.join(timeout=5)
        process.stdin.close()
        process.wait(timeout=12)
        assert process.returncode == 0, process.stderr.read()

    commands = [
        {"op": "draft", "title": "Unreserved draft", "body": "Private fixture body.", "revision": 0},
        {"op": "route", "path": "/services/10/articles/1/preview"},
        {"op": "route", "path": "/services/10/articles/1/release"},
        {"op": "route", "path": "/services/10/articles/1/release", "method": "POST", "form": {"confirm": "1"}},
    ]
    unreserved = subprocess.run([php, str(FIXTURE), "--unreserved"], input="\n".join(map(json.dumps, commands)) + "\n",
                                capture_output=True, text=True, check=True, timeout=15)
    _, preview, review_page, submission = (json.loads(line)["value"] for line in unreserved.stdout.splitlines())
    assert preview["status"] == 200 and "Review Blog release" not in preview["body"]
    assert review_page["status"] == submission["status"] == 404


if __name__ == "__main__":
    run()
