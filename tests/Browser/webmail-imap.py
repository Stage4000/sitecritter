"""Exercise the shipped IMAP and MIME path without a network, server, or real mailbox."""
from email.message import EmailMessage
from email.policy import SMTP
from pathlib import Path
import base64
import hashlib
import json
import runpy
import sys

reader = runpy.run_path(str(Path(__file__).resolve().parents[2] / "bin/webmail-read.py"))


def headers(number):
    message = box[str(number)]
    number = message["original"]
    if message["archive"]:
        return {"FROM": "Nora Álvarez <nora@example.invalid>", "SUBJECT": f"Archive proof {number}"}
    if request["address"] != "office@custom.example.invalid":
        subject = "Reservation details" if request["address"].startswith("booking@") else "Shipping labels"
        return {"FROM": "Desk <desk@example.invalid>", "SUBJECT": f"{subject} {number}"}
    return {
        "FROM": "Nora Álvarez <nora@example.invalid>" if number == 28 else "Studio <studio@example.invalid>",
        "SUBJECT": {
            28: "Courtyard photos · Final selection", 27: "Your winter catalog",
            26: "Order confirmation", 25: "Portfolio files", 24: "W" * 210,
        }.get(number, "Edition " + str(number)),
    }


class SyntheticInbox:
    def list(self, root, scope):
        assert root == '""' and scope == '"*"'
        if has_drafts:
            return "OK", [b'(\\Drafts) "/" "Brouillons"', b'() "/" "Other"']
        children = []
        if owned:
            children = [b'() "/" "Studio/Invoices"', b'(\\Noselect) "/" "Studio"',
                        b'(\\Noselect) "/" "Clients"', b'() "/" "Clients/Invoices"']
        return "OK", [*children, b'(\\HasNoChildren) "/" "INBOX"', b'(\\Archive) "/" "Studio Archive"',
                      b'(\\Noselect) "/" "Private container"', b'() "/" "Parent/Hidden child"',
                      b'(\\NonExistent) "/" Gone', b'() "/" "&ZeVnLIqe-"', b'() "/" "Wood &- Stone"',
                      b'() "/" "x <img>"', b'() "/" "Bad\\name"', b'() "/" "Bad\r\nname"']

    def capability(self):
        return "OK", [b"IMAP4rev1 UIDPLUS MOVE"]

    def append(self, name, flags, stamp, raw):
        assert saving and has_drafts and name == '"Brouillons"' and flags == r"(\Draft \Seen)" and stamp is None
        if request["subject"] == "Over quota":
            return "NO", [b"[OVERQUOTA] mailbox full"]
        uid = str(1 + max([int(k) for k in box] + [100]))
        box[uid] = {"raw": raw.decode("ascii"), "flags": ["\\draft", "\\seen"]}
        state_file.write_text(json.dumps(state))
        if request["subject"] != "Lost receipt":
            self.saved = f"1903 {uid}".encode()
        return "OK", [b"stored"]

    def select(self, folder, readonly):
        if box is account.get("drafts"):
            assert folder == '"Brouillons"' and readonly
            return "OK", [str(len(box)).encode()]
        assert folder == selected and readonly == (not writing)
        return "OK", [b"28"]

    def response(self, key):
        if key == "APPENDUID":
            receipt, self.saved = getattr(self, "saved", None), None
            return key, [receipt]
        if key == "COPYUID":
            receipt, self.receipt = getattr(self, "receipt", None), None
            return key, [receipt]
        assert key == "UIDVALIDITY"
        return key, [b"1903"]

    def uid(self, action, key, query, *criteria):
        if writing:
            assert action in ("FETCH", "STORE", "MOVE")
            flags = box.get(key, {}).get("flags")
            if action == "FETCH":
                assert query == "(UID FLAGS)"
                if flags is None:
                    return "OK", [None]
                return "OK", [f"1 (UID {key} FLAGS ({' '.join(flags)}))".encode()]
            if action == "STORE":
                flag = criteria[0][1:-1].decode()
                assert query in ("+FLAGS.SILENT", "-FLAGS.SILENT")
                if query.startswith("+"):
                    flags.append(flag)
                else:
                    flags.remove(flag)
            if action == "MOVE":
                target = account[boxes[query]]
                new_key = str(1 + max([int(k) for k in target] + [100]))
                target[new_key] = box.pop(key)
                self.receipt = f"1903 {key} {new_key}".encode()
            state_file.write_text(json.dumps(state))
            return "OK", [None]
        if action == "SEARCH":
            term = ""
            if criteria:
                assert (key, query) == ("CHARSET", "UTF-8")
                query, field = criteria
                assert field in ("FROM", "SUBJECT")
                term = self.literal.decode("utf-8").casefold()
                if term == "not supported" and field == "SUBJECT":
                    return "NO", []
            else:
                assert key is None
            assert query.startswith("UNDELETED")
            ids = [int(n) for n in box]
            if "FLAGGED" in query:
                ids = [n for n in ids if "\\flagged" in box[str(n)]["flags"]]
            if "UNSEEN" in query:
                ids = [n for n in ids if "\\seen" not in box[str(n)]["flags"]]
            if " UID 1:" in query:
                ids = [number for number in ids if number <= int(query.split(":")[-1])]
            if term:
                ids = [number for number in ids if term in headers(number)[field].casefold()]
            return "OK", [" ".join(map(str, reversed(ids))).encode()]
        assert action == "FETCH" and "BODY.PEEK[" in query
        body = "BODY.PEEK[]" in query
        if not body:
            assert "HEADER.FIELDS" in query
        result = []
        for number in map(int, key.split(",")):
            if str(number) not in box or (number == 2 and body):
                continue
            uid = number
            entry = box[str(uid)]
            if "raw" in entry:
                raw = entry["raw"].encode("ascii")
                data = raw if body else raw.split(b"\r\n\r\n", 1)[0] + b"\r\n\r\n"
                flags = " ".join(entry["flags"]).encode()
                attrs = b"1 (UID %d FLAGS (%s) RFC822.SIZE %d BODY[]<0> {%d}" % (uid, flags, len(raw), len(data))
                result.extend([(attrs, data), b")"])
                continue
            number = entry["original"]
            mail = EmailMessage(policy=SMTP)
            mail["Date"] = "Wed, 16 Dec 2026 08:20:00 -0800"
            mail["From"] = headers(uid)["FROM"]
            mail["Message-ID"] = f"<note.{number}@example.invalid>"
            if number == 28:
                mail["To"] = 'Office <office@custom.example.invalid>, "Team <img>" <team@example.invalid>'
                mail["Cc"] = "Partners <partners@example.invalid>"
                mail["Bcc"] = "hidden-recipient@example.invalid"
                mail["Delivered-To"] = "private-envelope@example.invalid"
            if number == 27:
                mail["To"] = "office@custom.example.invalid, other@example.invalid"
            if number == 24:
                # Delivered to this inbox, but the mailbox is not visibly addressed.
                mail["To"] = "other@example.invalid, client@example.invalid"
            if number == 22:
                mail["To"] = "office@custom.example.invalid, " + ", ".join(
                    f"guest{i}@example.invalid" for i in range(6))
            if number == 21:
                mail["To"] = "Office@custom.example.invalid, friend@example.invalid"
                mail["Cc"] = "FRIEND@example.invalid, studio@example.invalid, desk@example.invalid"
            if number == 19:
                mail["To"] = ", ".join(f"review{i}@example.invalid" for i in range(11))
                mail["Cc"] = "staff@example.invalid"
            if number == 18:
                mail["To"] = "undisclosed-recipients:;"
                mail["Cc"] = "incomplete"
            if number == 27:
                mail["Reply-To"] = "Bookings <visits@example.invalid>"
            if number == 26:
                mail["Reply-To"] = "one@example.invalid, two@example.invalid"
            mail["Subject"] = headers(uid)["SUBJECT"]
            if entry["archive"]:
                mail.set_content("Filed at the studio.")
            elif number == 27:
                mail.set_content('<html><head><style>PRIVATE STYLE</style></head><body><h2>A new collection</h2>'
                                 '<img src="https://outside.invalid/beacon"><script>PRIVATE SCRIPT</script>'
                                 '<p>Visit the new studio.</p></body></html>', subtype="html")
            elif number == 20:
                mail.set_content("Crème [5/7] — first proof\n" + ("Line of workshop notes\n" * 600)
                                 + "CRÈME [5/7] — revised <img src=outside> 🙂\n" + ("x" * 64000)
                                 + "Omitted final sentence")
            else:
                mail.set_content("Here are the new photographs.\n\nLet’s use the courtyard at sunset.\n\nThanks,\nNora")
                mail.add_attachment(b"NEVER-RETURN-ATTACHMENT", maintype="image", subtype="png",
                                    filename='photo <img src="outside">.png')
            if number in (28, 24) and request.get("fileContext") and not entry["archive"]:
                # A sender can repeat a name, add markup or lie about a type.
                for data in ("First invitation · Zoë\r\n", "Second invitation\r\n"):
                    mail.add_attachment(data.encode(), maintype="text", subtype="plain",
                                        filename="../☁ <img>.txt")
                mail.add_attachment(b"<script>untrusted</script>", maintype="text", subtype="html", filename="read.txt")
                mail.add_attachment(b"x" * 262145, maintype="text", subtype="plain", filename="large.txt")
                mail.add_attachment(base64.b64decode(
                    "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII="),
                    maintype="image", subtype="png", filename="photo.png")
                mail.add_attachment(b"\xff\xd8\xffbad\xff\xd9", maintype="image", subtype="jpeg", filename="bad.jpg")
                mail.add_attachment(base64.b64decode(
                    "/9j/4AAQSkZJRgABAQEAYABgAAD//gA+Q1JFQVRPUjogZ2QtanBlZyB2MS4wICh1c2luZyBJSkcgSlBFRyB2ODApLCBkZWZh"
                    "dWx0IHF1YWxpdHkK/9sAQwAIBgYHBgUIBwcHCQkICgwUDQwLCwwZEhMPFB0aHx4dGhwcICQuJyAiLCMcHCg3KSwwMTQ0NB8n"
                    "OT04MjwuMzQy/9sAQwEJCQkMCwwYDQ0YMiEcITIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIy"
                    "MjIyMjIy/8AAEQgAAQABAwEiAAIRAQMRAf/EAB8AAAEFAQEBAQEBAAAAAAAAAAABAgMEBQYHCAkKC//EALUQAAIBAwMCBAMF"
                    "BQQEAAABfQECAwAEEQUSITFBBhNRYQcicRQygZGhCCNCscEVUtHwJDNicoIJChYXGBkaJSYnKCkqNDU2Nzg5OkNERUZHSElK"
                    "U1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6g4SFhoeIiYqSk5SVlpeYmZqio6Slpqeoqaqys7S1tre4ubrCw8TFxsfIycrS09TV"
                    "1tfY2drh4uPk5ebn6Onq8fLz9PX29/j5+v/EAB8BAAMBAQEBAQEBAQEAAAAAAAABAgMEBQYHCAkKC//EALURAAIBAgQEAwQH"
                    "BQQEAAECdwABAgMRBAUhMQYSQVEHYXETIjKBCBRCkaGxwQkjM1LwFWJy0QoWJDThJfEXGBkaJicoKSo1Njc4OTpDREVGR0hJ"
                    "SlNUVVZXWFlaY2RlZmdoaWpzdHV2d3h5eoKDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT"
                    "1NXW19jZ2uLj5OXm5+jp6vLz9PX29/j5+v/aAAwDAQACEQMRAD8A87ooorvPLP/Z"),
                    maintype="image", subtype="jpeg", filename="studio.jpg")
                mail.add_attachment(b"not a document", maintype="text", subtype="plain", filename="report.exe")
                mail.set_boundary("fixture-deterministic")
            raw = mail.as_bytes()
            size = 4200000 if number == 25 else len(raw)
            flags = " ".join(entry["flags"]).encode()
            data = raw if body else raw.split(b"\r\n\r\n", 1)[0] + b"\r\n\r\n"
            attrs = b"1 (UID %d FLAGS (%s) RFC822.SIZE %d BODY[]<0> {%d}" % (uid, flags, size, len(data))
            result.extend([(attrs, data), b")"])
        return "OK", result


request = json.load(sys.stdin)
assert request["host"] == "mail.example.invalid"
assert request["password"] == {
    "office@custom.example.invalid": "fictional-inbox",
    "booking@custom.example.invalid": "fictional-reservations",
    "desk@foreign.example.invalid": "fictional-shipping",
}[request["address"]]
if request.get("uid") == 23:
    raise SystemExit(2)
writing = sys.argv[1:] == ["--organize"]
state_file = Path(__file__).with_name("flags.json")
owned = Path(__file__).is_symlink()
has_drafts = owned and Path(__file__).with_name("drafts").exists()
saving = sys.argv[1:] == ["--save-draft"]
assert not writing or owned
assert not saving or has_drafts
state = json.loads(state_file.read_text()) if owned and state_file.exists() else {}
account = state.setdefault(request["address"], {})
for folder in ("inbox", "archive"):
    if folder not in account:
        account[folder] = {}
        for n in range(1, 29):
            flags = ["\\seen", "\\flagged"] if n == 27 else [] if n in (26, 28) else ["\\seen"]
            account[folder][str(n)] = {"flags": flags, "archive": folder == "archive", "original": n}
boxes = {"INBOX": "inbox", '"Studio Archive"': "archive"}
if owned:
    for path in ("Studio/Invoices", "Clients/Invoices"):
        boxes[f'"{path}"'] = path
        account.setdefault(path, {})
selected = "INBOX"
if request.get("folder"):
    selected = next((wire for wire in boxes if hashlib.sha256(wire.strip('"').encode()).hexdigest()
                     == request["folder"]), None)
box = account.get(boxes.get(selected), {})
if saving or request.get("folder") == hashlib.sha256(b"Brouillons").hexdigest():
    box = account.setdefault("drafts", {})
operation = "save_draft" if saving else "organize" if writing else "read_inbox"
print(json.dumps(reader[operation](SyntheticInbox(), request)))
