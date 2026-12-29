"""Read one authorized mailbox request. No CLI credentials, files, or writes to IMAP."""
import imaplib
import json
import re
import resource
import signal
import ssl
import sys
from datetime import timezone
from email import policy
from email.parser import BytesParser
from email.utils import parsedate_to_datetime
from html.parser import HTMLParser

PAGE = 25
MAX_MESSAGE = 1_048_576
VIEWS = {"inbox": "UNDELETED", "starred": "UNDELETED FLAGGED", "unread": "UNDELETED UNSEEN"}


def clean(value, limit):
    # Never allow directional overrides or control sequences to disguise a sender.
    return re.sub(r"[\x00-\x1f\x7f-\x9f\u202a-\u202e\u2066-\u2069]", " ", str(value or ""))[:limit].strip()


class ReadingText(HTMLParser):
    """Render text only. Discard markup, navigation targets and remote content."""
    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.parts = []
        self.skip = []

    def handle_starttag(self, tag, attrs):
        if tag in {"script", "style", "head", "svg", "template", "iframe"}:
            self.skip.append(tag)
        if not self.skip and tag in {"p", "div", "br", "li", "tr", "h1", "h2", "h3", "blockquote"}:
            self.parts.append("\n")

    def handle_endtag(self, tag):
        if self.skip and self.skip[-1] == tag:
            self.skip.pop()

    def handle_data(self, data):
        if not self.skip:
            self.parts.append(data)


def metadata(message, uid, flags, size):
    stamp = ""
    try:
        date = parsedate_to_datetime(str(message.get("Date", "")))
        if date.tzinfo is not None:
            stamp = date.astimezone(timezone.utc).isoformat()
    except (TypeError, ValueError, OverflowError):
        pass
    sender = message.get("From")
    addresses = getattr(sender, "addresses", ())
    address = addresses[0] if len(addresses) == 1 else None
    return {
        "uid": uid, "size": size, "date": stamp,
        "name": clean(address.display_name if address else "", 100),
        "from": clean(address.addr_spec if address else "", 254),
        "subject": clean(message.get("Subject"), 300),
        "unread": b"\\seen" not in flags, "starred": b"\\flagged" in flags,
    }


def reply_details(message):
    # Never silently pick the first address in a list or ignore a supplied Reply-To.
    values = message.get_all("Reply-To", []) or message.get_all("From", [])
    target = ""
    if len(values) == 1 and not values[0].defects and len(values[0].addresses) == 1:
        candidate = values[0].addresses[0].addr_spec
        if len(candidate) <= 254 and re.fullmatch(
                r"[A-Za-z0-9!#$%&'*+/=?^_~{|}.\x60-]+@[A-Za-z0-9.-]+", candidate):
            target = candidate
    ids = message.get_all("Message-ID", [])
    parent = str(ids[0]) if len(ids) == 1 else ""
    if not re.fullmatch(r"<[a-zA-Z0-9+_.-]{1,128}@[a-zA-Z0-9.-]{1,128}>", parent):
        parent = ""
    return {"reply": target, "parent": parent}


def reading(message):
    part = message.get_body(preferencelist=("plain", "html"))
    text = ""
    if part is not None and not part.get_filename() and not part.is_attachment():
        try:
            text = part.get_content(errors="replace")
        except (LookupError, UnicodeError):
            text = (part.get_payload(decode=True) or b"").decode("utf-8", errors="replace")
        if part.get_content_subtype() == "html":
            parser = ReadingText()
            parser.feed(text)
            parser.close()
            text = "".join(parser.parts)
    text = text.replace("\r\n", "\n").replace("\r", "\n").strip()
    names = [clean(item.get_filename(), 160) or "Attachment"
             for item in message.walk() if item.is_attachment() or item.get_filename()]
    return {
        **reply_details(message),
        "text": re.sub(r"[\x00-\x08\x0b-\x1f\x7f-\x9f\u202a-\u202e\u2066-\u2069]", "", text[:64000]),
        "shortened": len(text) > 64000,
        "attachments": names[:20], "attachmentCount": len(names),
    }


def checked(result):
    status, data = result
    if status != "OK":
        raise ValueError("IMAP command unavailable")
    return data


def read_inbox(client, request):
    checked(client.select("INBOX", readonly=True))
    validity = int(client.response("UIDVALIDITY")[1][0])
    if not 0 < validity <= 4294967295:
        raise ValueError("Missing mailbox identity")
    if request["validity"] and validity != request["validity"]:
        return {"state": "changed"}
    response = {"state": "ok", "validity": validity}
    uid = request["uid"]
    if uid:
        expected = [uid]
        fields = "(UID FLAGS RFC822.SIZE BODY.PEEK[]<0.1048576>)"
    else:
        query = VIEWS[request["view"]]
        before = request["before"]
        if before == 1:
            return dict(response, items=[], older=0)
        if before:
            query += " UID 1:" + str(before - 1)
        found = checked(client.uid("SEARCH", None, query))[0].split()
        if not found:
            return dict(response, items=[], older=0)
        # Do not assume a particular SEARCH order. Keep the newest UIDs on this page.
        expected = sorted(int(value) for value in found)[-PAGE:]
        if any(number <= 0 or number > 4294967295 or (before and number >= before) for number in expected):
            raise ValueError("Invalid result")
        response["older"] = min(expected) if len(found) > PAGE else 0
        fields = "(UID FLAGS RFC822.SIZE BODY.PEEK[HEADER.FIELDS (FROM SUBJECT DATE)]<0.8192>)"

    records = {}
    for entry in checked(client.uid("FETCH", ",".join(map(str, expected)), fields)):
        if not isinstance(entry, tuple):
            continue  # Closing delimiters and unsolicited flag changes carry no body.
        attributes, literal = entry
        number = int(re.search(rb"\bUID (\d+)\b", attributes, re.I)[1])
        size = int(re.search(rb"\bRFC822\.SIZE (\d+)\b", attributes, re.I)[1])
        flags = re.search(rb"\bFLAGS \(([^)]*)\)", attributes, re.I)[1].lower().split()
        if number not in expected or number in records:
            raise ValueError("Inconsistent response")
        if uid and (size > MAX_MESSAGE or len(literal) != size):
            return {"state": "large"}
        if not uid and len(literal) > 8192:
            raise ValueError("Header exceeds limit")
        message = BytesParser(policy=policy.default).parsebytes(literal, headersonly=not uid)
        item = metadata(message, number, flags, size)
        if uid:
            item.update(reading(message))
        records[number] = item
    if set(expected) != set(records):
        return {"state": "changed"}
    if uid:
        return dict(response, message=records[uid])
    return dict(response, items=[records[number] for number in sorted(records, reverse=True)])


def run(request):
    context = ssl.create_default_context()
    context.minimum_version = ssl.TLSVersion.TLSv1_2
    with imaplib.IMAP4_SSL(request["host"], 993, ssl_context=context, timeout=5) as client:
        if "AUTH=PLAIN" not in client.capabilities:
            raise ValueError("Mailbox authentication unavailable")
        checked(client.authenticate("PLAIN", lambda _: b"\0" + request["address"].encode("ascii")
                                   + b"\0" + request["password"].encode("utf-8")))
        return read_inbox(client, request)


if __name__ == "__main__":
    resource.setrlimit(resource.RLIMIT_CORE, (0, 0))
    resource.setrlimit(resource.RLIMIT_AS, (134217728, 134217728))
    signal.alarm(9)
    try:
        answer = run(json.loads(sys.stdin.buffer.read(4097)))
        print(json.dumps(answer, ensure_ascii=False, separators=(",", ":")))
    except Exception:
        print('{"state":"offline"}')
