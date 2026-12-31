"""Exercise the shipped IMAP and MIME path without a network, server, or real mailbox."""
from email.message import EmailMessage
from email.policy import SMTP
from pathlib import Path
import json
import runpy
import sys

reader = runpy.run_path(str(Path(__file__).resolve().parents[2] / "bin/webmail-read.py"))


def headers(number):
    if request.get("folder"):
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
        assert root == '""' and scope == '"%"'
        return "OK", [b'(\\HasNoChildren) "/" "INBOX"', b'(\\Archive) "/" "Studio Archive"',
                      b'(\\Noselect) "/" "Private container"', b'() "/" "Parent/Hidden child"',
                      b'(\\NonExistent) "/" Gone', b'() "/" "&ZeVnLIqe-"', b'() "/" "Wood &- Stone"',
                      b'() "/" "x <img>"', b'() "/" "Bad\\name"', b'() "/" "Bad\r\nname"']

    def select(self, folder, readonly):
        assert folder == ('"Studio Archive"' if request.get("folder") else "INBOX") and readonly
        return "OK", [b"28"]

    def response(self, key):
        assert key == "UIDVALIDITY"
        return key, [b"1903"]

    def uid(self, action, key, query, *criteria):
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
            ids = list(range(1, 29))
            if "FLAGGED" in query:
                ids = [27]
            if "UNSEEN" in query:
                ids = [26, 28]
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
            if number == 2 and body:
                continue
            mail = EmailMessage(policy=SMTP)
            mail["Date"] = "Wed, 16 Dec 2026 08:20:00 -0800"
            mail["From"] = headers(number)["FROM"]
            mail["Message-ID"] = f"<note.{number}@example.invalid>"
            if number == 28:
                mail["To"] = 'Office <office@custom.example.invalid>, "Team <img>" <team@example.invalid>'
                mail["Cc"] = "Partners <partners@example.invalid>"
                mail["Bcc"] = "hidden-recipient@example.invalid"
                mail["Delivered-To"] = "private-envelope@example.invalid"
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
            mail["Subject"] = headers(number)["SUBJECT"]
            if request.get("folder"):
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
            raw = mail.as_bytes()
            size = 4200000 if number == 25 else len(raw)
            flags = b'\\Seen \\Flagged' if number == 27 else b'' if number in (26, 28) else b'\\Seen'
            data = raw if body else raw.split(b"\r\n\r\n", 1)[0] + b"\r\n\r\n"
            attrs = b"1 (UID %d FLAGS (%s) RFC822.SIZE %d BODY[]<0> {%d}" % (number, flags, size, len(data))
            result.extend([(attrs, data), b")"])
        return "OK", result


request = json.load(sys.stdin)
assert request["host"] == "mail.example.invalid"
assert request["password"] == {
    "office@custom.example.invalid": "fictional-inbox",
    "booking@custom.example.invalid": "fictional-reservations",
    "desk@foreign.example.invalid": "fictional-shipping",
}[request["address"]]
if request["uid"] == 23:
    raise SystemExit(2)
print(json.dumps(reader["read_inbox"](SyntheticInbox(), request)))
