"""Read one authorized mailbox request. No CLI credentials, files, or writes to IMAP."""
import base64
import hashlib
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


def single_address(message, field):
    """Return a bounded, unambiguous mailbox or leave the field unavailable."""
    raw = [value for key, value in message.raw_items() if key.lower() == field.lower()]
    if len(raw) != 1 or len(raw[0]) > 4096:
        return None
    try:
        header = message[field]
        if header.defects or len(header.addresses) != 1:
            return None
        address = header.addresses[0]
        if not address.username or not address.domain or clean(address.addr_spec, 254) != address.addr_spec:
            return None
        return address
    except Exception:
        # An address parser failure should not hide the rest of the letter.
        return None


def metadata(message, uid, flags, size):
    stamp = ""
    try:
        date = parsedate_to_datetime(str(message.get("Date", "")))
        if date.tzinfo is not None:
            stamp = date.astimezone(timezone.utc).isoformat()
    except (TypeError, ValueError, OverflowError):
        pass
    address = single_address(message, "From")
    return {
        "uid": uid, "size": size, "date": stamp,
        "name": clean(address.display_name if address else "", 100),
        "from": clean(address.addr_spec if address else "", 254),
        "subject": clean(message.get("Subject"), 300),
        "unread": b"\\seen" not in flags, "starred": b"\\flagged" in flags,
    }


def reply_details(message):
    # Never silently pick the first address in a list or ignore a supplied Reply-To.
    target = ""
    field = "Reply-To" if any(key.lower() == "reply-to" for key, _ in message.raw_items()) else "From"
    address = single_address(message, field)
    if address is not None:
        candidate = address.addr_spec
        if len(candidate) <= 254 and re.fullmatch(
                r"[A-Za-z0-9!#$%&'*+/=?^_~{|}.\x60-]+@[A-Za-z0-9.-]+", candidate):
            target = candidate
    ids = message.get_all("Message-ID", [])
    parent = str(ids[0]) if len(ids) == 1 else ""
    if not re.fullmatch(r"<[a-zA-Z0-9+_.-]{1,128}@[a-zA-Z0-9.-]{1,128}>", parent):
        parent = ""
    return {"reply": target, "parent": parent}


def visible_recipients(message, field):
    """Summarize To or Cc on an open message, never the delivery envelope."""
    raw = [value for key, value in message.raw_items() if key.lower() == field.lower()]
    if not raw:
        return {"addresses": [], "incomplete": False}
    # A broken or oversized list should not prevent reading the rest of
    # the letter. Only ask the address parser about a bounded single field.
    unavailable = {"addresses": [], "incomplete": True}
    if len(raw) != 1 or len(raw[0]) > 4096:
        return unavailable
    try:
        header = message[field]
        if header.defects:
            return unavailable
        entries = header.addresses
        addresses = []
        for item in entries[:8]:
            value = item.addr_spec
            if not item.username or not item.domain or clean(value, 254) != value:
                return unavailable
            addresses.append(value)
    except Exception:
        # Header parsing can fail even when the message body is readable.
        return unavailable
    return {"addresses": addresses, "incomplete": len(entries) > len(addresses)}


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
        "to": visible_recipients(message, "To"),
        "cc": visible_recipients(message, "Cc"),
        "text": re.sub(r"[\x00-\x08\x0b-\x1f\x7f-\x9f\u202a-\u202e\u2066-\u2069]", "", text[:64000]),
        "shortened": len(text) > 64000,
        "attachments": names[:20], "attachmentCount": len(names),
    }


def checked(result):
    status, data = result
    if status != "OK":
        raise ValueError("IMAP command unavailable")
    return data


SEARCH_FIELDS = {"both": ("FROM", "SUBJECT"), "sender": ("FROM",), "subject": ("SUBJECT",)}


def search_uids(client, query, term, scope, before):
    # IMAP4rev1 accepts a non-ASCII search key as a synchronizing literal.
    # Only fixed criteria go on the command line, never user text. A single
    # literal terminates each search. Merge before paging so mail matching
    # both the sender and subject is fetched and displayed only once.
    if term and (len(term) > 100 or term != clean(term, 100)):
        raise ValueError("Invalid mail search")
    found = set()
    for field in SEARCH_FIELDS[scope] if term else (None,):
        if field is None:
            answer = checked(client.uid("SEARCH", None, query))
        else:
            client.literal = term.encode("utf-8")
            try:
                result, answer = client.uid("SEARCH", "CHARSET", "UTF-8", query, field)
            except imaplib.IMAP4.abort:
                raise
            except imaplib.IMAP4.error:
                return None
            finally:
                client.literal = None
            if result != "OK":
                return None
        if len(answer) != 1 or not isinstance(answer[0], bytes):
            raise ValueError("Incomplete search")
        for token in answer[0].split():
            if not token.isdigit() or len(token) > 10:
                raise ValueError("Invalid search result")
            uid = int(token)
            if not 0 < uid <= 4294967295 or (before and uid >= before):
                raise ValueError("Invalid result")
            found.add(uid)
    return sorted(found)


# The browser never supplies an IMAP name. Resolve its selection from this
# authenticated connection immediately before EXAMINE, even for a single UID.
# Limit this view to selectable top-level folders with simple wire names.
FOLDER = re.compile(rb'\(([^()]*)\) (NIL|"[^"\\]") (?:"([^"\\]{1,240})"|([^\s"\\{}()]{1,240}))', re.I)


def folder_label(wire):
    """Decode modified UTF-7 for display only. Never select a normalized name."""
    def decode(part):
        encoded = part[1]
        if not encoded:
            return "&"
        padded = encoded + "=" * (-len(encoded) % 4)
        text = base64.b64decode(padded, altchars=b"+,", validate=True).decode("utf-16-be")
        if any(ord(char) < 128 for char in text):
            raise ValueError("Invalid mailbox name")
        return text

    raw = wire.decode("ascii")
    if not re.fullmatch(r"(?:[^&]|&[A-Za-z0-9+,]*-)+", raw):
        raise ValueError("Unsupported mailbox name")
    name = re.sub(r"&([A-Za-z0-9+,]*)-", decode, raw)
    if not name or clean(name, 120) != name:
        raise ValueError("Unsupported mailbox label")
    return name


def folders(client):
    choices = {}
    partial = False
    for line in checked(client.list('""', '"%"')):
        if line is None:
            continue
        match = FOLDER.fullmatch(line) if isinstance(line, bytes) and len(line) <= 512 else None
        if not match:
            partial = True
            continue
        flags, separator, quoted, atom = match.groups()
        if {b"\\noselect", b"\\nonexistent"}.intersection(flags.lower().split()):
            continue
        wire = quoted or atom
        if wire.upper() == b"INBOX":
            continue
        if separator.startswith(b'"') and separator[1:2] in wire:
            partial = True
            continue
        try:
            label = folder_label(wire)
        except ValueError:
            partial = True
            continue
        if len(choices) >= 100:
            partial = True
            break
        choices[hashlib.sha256(wire).hexdigest()] = (wire.decode("ascii"), label)
    return choices, partial


def read_inbox(client, request):
    mailbox = "INBOX"
    key = request.get("folder", "")
    if request["view"] == "folders" or key:
        choices, partial = folders(client)
        if request["view"] == "folders":
            return {"state": "ok", "partial": partial,
                    "folders": [{"key": token, "label": name} for token, (_, name) in choices.items()]}
        if key not in choices:
            return {"state": "folder_changed"}
        mailbox = '"' + choices[key][0] + '"'
    checked(client.select(mailbox, readonly=True))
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
        found = search_uids(client, query, request.get("search", ""), request.get("field", "both"), before)
        if found is None:
            return {"state": "search_unavailable"}
        if not found:
            return dict(response, items=[], older=0)
        # Do not assume a particular SEARCH order. Keep the newest UIDs on this page.
        expected = found[-PAGE:]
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
