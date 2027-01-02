"""One authorized IMAPS request. Read-only unless explicitly organizing a letter or appending a draft."""
import base64
import hashlib
import imaplib
import json
import re
import resource
import secrets
import signal
import ssl
import sys
from datetime import datetime, timezone
from email import policy
from email.message import EmailMessage
from email.parser import BytesParser
from email.utils import format_datetime, parsedate_to_datetime
from html.parser import HTMLParser
from typing import NamedTuple, Optional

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


# Return metadata during a normal read. A download must independently fetch
# the same letter, with the same folder identity and current owner binding.
FILE_TYPES = {"text/plain": "txt", "image/jpeg": "jpg", "image/png": "png"}
MAX_FILE = 256 * 1024


def file_content(part):
    if part.is_multipart() or not part.is_attachment() or part.defects:
        return None
    if any(len(part.get_all(name, [])) != 1 for name in (
            "Content-Disposition", "Content-Type", "Content-Transfer-Encoding")):
        return None
    kind = FILE_TYPES.get(part.get_content_type())
    if kind is None or part["Content-Transfer-Encoding"].lower() != "base64":
        return None
    filename = part.get_filename() or ""
    suffix = filename.rpartition(".")[2].lower()
    if filename and suffix not in (("jpg", "jpeg") if kind == "jpg" else (kind,)):
        return None
    try:
        encoded = "".join(part.get_payload().splitlines())
        raw = base64.b64decode(encoded, validate=True)
        if not 0 < len(raw) <= MAX_FILE or base64.b64encode(raw).decode("ascii") != encoded:
            return None
        if kind == "txt":
            if part.get_content_charset("utf-8") not in ("us-ascii", "utf-8"):
                return None
            text = raw.decode(part.get_content_charset("utf-8"))
            if re.search(r"[\x00-\x08\x0b\x0c\x0e-\x1f\x7f-\x9f\u202a-\u202e\u2066-\u2069]", text):
                return None
        if kind == "png" and not (raw.startswith(b"\x89PNG\r\n\x1a\n") and raw.endswith(b"IEND\xaeB\x60\x82")):
            return None
        if kind == "jpg" and not (raw.startswith(b"\xff\xd8\xff") and raw.endswith(b"\xff\xd9")):
            return None
        return kind, raw
    except (UnicodeError, ValueError):
        return None


def message_files(message, literal, request):
    # Nested letters, inline resources and signed/encrypted containers are
    # outside the download contract. Index the same 20 names that we display.
    if message.get_content_type() != "multipart/mixed" or message.defects:
        return
    parts = set(message.iter_parts())
    context = [request["fileContext"], request.get("folder", ""), request["validity"], request["uid"]]
    binding = hashlib.sha256(json.dumps(context).encode("ascii") + literal).digest()
    attachments = (item for item in message.walk() if item.is_attachment() or item.get_filename())
    for index, item in enumerate(attachments):
        if index == 20:
            return
        content = file_content(item) if item in parts else None
        if content:
            kind, payload = content
            key = hashlib.sha256(binding + bytes([index])).hexdigest()
            yield {"index": index, "type": kind, "size": len(payload), "key": key}, payload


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
# Only simple quoted or atom names can be used as exact mailbox arguments.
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


class Folder(NamedTuple):
    roles: set
    delimiter: Optional[bytes]
    label: str
    depth: int


def folder_entries(lines):
    # LIST order is not hierarchical. Resolve parents only after the full
    # directory is known, including nonselectable containers and duplicates.
    entries = {}
    seen = set()
    partial = False
    for line in lines:
        if line is None:
            continue
        match = FOLDER.fullmatch(line) if isinstance(line, bytes) and len(line) <= 512 else None
        if not match:
            partial = True
            continue
        flags, separator, quoted, atom = match.groups()
        wire = quoted or atom
        if wire in seen:
            entries.pop(wire, None)
            partial = True
            continue
        seen.add(wire)
        delimiter = separator[1:2] if separator.startswith(b'"') else None
        parts = wire.split(delimiter) if delimiter else [wire]
        try:
            if len(parts) > 1 and (delimiter not in (b"/", b".") or len(parts) > 8):
                raise ValueError("Unsupported hierarchy")
            label = folder_label(wire)
            if any(not part or part != part.strip() for part in parts):
                raise ValueError("Invalid path component")
        except ValueError:
            partial = True
            continue
        entries[wire] = Folder(set(flags.lower().split()), delimiter, label, len(parts))
    return entries, partial


def listed_parents(entries, wire, delimiter):
    while delimiter and delimiter in wire:
        wire = wire.rsplit(delimiter, 1)[0]
        parent = entries.get(wire)
        if not parent or parent.delimiter != delimiter:
            return False
        if {b"\\nonexistent", b"\\noinferiors", b"\\hasnochildren"}.intersection(parent.roles):
            return False
    return True


def folders(client, drafts=None):
    lines = checked(client.list('""', '"*"'))
    overflow = len(lines) > 512
    if overflow:
        # Avoid losing the top-level choices on unusually large accounts.
        lines = checked(client.list('""', '"%"'))
    entries, partial = folder_entries(lines[:512])
    partial |= overflow
    choices = {}
    # Preserve top-level slots and server order within each depth.
    for wire, entry in sorted(entries.items(), key=lambda pair: pair[1].depth):
        if wire.upper() == b"INBOX":
            continue
        roles, delimiter, label, depth = entry
        if {b"\\noselect", b"\\nonexistent"}.intersection(roles):
            continue
        if not listed_parents(entries, wire, delimiter):
            partial = True
            continue
        if len(choices) >= 100:
            partial = True
            break
        key = hashlib.sha256(wire).hexdigest()
        choices[key] = (wire.decode("ascii"), label)
        if drafts is not None and b"\\drafts" in roles:
            # Browsing a child must never grant it automatic APPEND.
            if depth != 1 or {b"\\trash", b"\\junk", b"\\sent", b"\\all", b"\\archive"}.intersection(roles):
                partial = True
            drafts.append(key)
    return choices, partial


# Explicit, append-only saves. A server draft is a standalone message,
# without a reply chain, attachments or any data from the letter being read.
def draft_address(value):
    if not isinstance(value, str) or not value.isascii() or not 3 <= len(value) <= 254:
        return False
    local, _, domain = value.partition("@")
    return (0 < len(local) <= 64
            and re.fullmatch(r"[a-zA-Z0-9!#$%&'*+/=?^_\x60{|}~-]+(?:\.[a-zA-Z0-9!#$%&'*+/=?^_\x60{|}~-]+)*", local)
            and all(re.fullmatch(r"[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?", label)
                    for label in domain.split(".")))


def valid_draft(to, copies, subject, body):
    if not all(isinstance(value, str) for value in (to, subject, body)):
        return False
    if not isinstance(copies, list) or len(copies) > 5:
        return False
    addresses = ([to] if to else []) + copies
    return (all(draft_address(address) for address in addresses)
            and len({value.lower() for value in addresses}) == len(addresses)
            and len(subject.encode("utf-16-le")) <= 640 and clean(subject, 320) == subject
            and len(body.encode("utf-16-le")) <= 120000 and bool(body.strip() or subject or addresses)
            and not re.search(r"[\x00-\x08\x0b-\x1f\x7f-\x9f\u202a-\u202e\u2066-\u2069]", body))


def draft_copy(message, owner):
    """Only offer a copy of a supported plain draft; never silently drop hidden recipients or parts."""
    try:
        names = [name.lower() for name in message.keys()]
        if (message.defects or message.is_multipart() or len(names) != len(set(names))
                or set(names) - {"subject", "from", "to", "cc", "date", "mime-version", "message-id",
                                 "content-type", "content-transfer-encoding", "x-sitecritter-draft"}
                or str(message["X-SiteCritter-Draft"]) != "1" or str(message["From"]) != owner
                or message.get_content_type() != "text/plain" or message.get_content_charset() != "utf-8"
                or message.get_filename() or str(message["Content-Transfer-Encoding"]) != "base64"):
            return None
        body = base64.b64decode("".join(message.get_payload().splitlines()), validate=True).decode("utf-8")
        to = str(message.get("To", ""))
        cc = str(message["Cc"]).split(", ") if "Cc" in message else []
        subject = str(message["Subject"])
        if not valid_draft(to, cc, subject, body):
            return None
        return {"to": to, "cc": cc, "subject": subject, "body": body}
    except (ValueError, TypeError, AttributeError, IndexError):
        return None


def draft_bytes(owner, fields):
    if not draft_address(owner) or not valid_draft(fields["to"], fields["cc"], fields["subject"], fields["body"]):
        return None
    mail = EmailMessage(policy=policy.SMTP)
    mail["X-SiteCritter-Draft"] = "1"
    mail["Date"] = format_datetime(datetime.now(timezone.utc))
    mail["Message-ID"] = "<" + secrets.token_hex(16) + "@" + owner.partition("@")[2] + ">"
    mail["From"] = owner
    if fields["to"]:
        mail["To"] = fields["to"]
    if fields["cc"]:
        mail["Cc"] = ", ".join(fields["cc"])
    mail["Subject"] = fields["subject"]
    mail.set_content(fields["body"].encode("utf-8"), maintype="text", subtype="plain", cte="base64")
    mail.set_param("charset", "utf-8")
    raw = mail.as_bytes()
    # Refuse a lossy round trip before writing anything.
    return raw if draft_copy(BytesParser(policy=policy.default).parsebytes(raw), owner) == fields else None


def save_draft(client, request):
    fields = {name: request[name] for name in ("to", "cc", "subject", "body")}
    raw = draft_bytes(request["address"], fields)
    if raw is None:
        return {"state": "invalid_draft"}
    if b"UIDPLUS" not in b" ".join(checked(client.capability())).upper().split():
        return {"state": "no_drafts"}
    # Never guess a localized folder name, create a folder, or use a
    # client-supplied destination. A partial directory may hide ambiguity.
    drafts = []
    choices, partial = folders(client, drafts)
    if partial or len(drafts) != 1:
        return {"state": "no_drafts"}
    key = drafts[0]
    wire, label = choices[key]
    name = '"' + wire + '"'
    client.response("APPENDUID")
    status, data = client.append(name, r"(\Draft \Seen)", None, raw)
    if status == "NO" and data and isinstance(data[0], bytes) and data[0].upper().startswith(b"[OVERQUOTA]"):
        return {"state": "quota"}
    unknown = {"state": "draft_unconfirmed"}
    receipt = client.response("APPENDUID")[1]
    if status != "OK" or len(receipt) != 1 or not isinstance(receipt[0], bytes):
        return unknown
    match = re.fullmatch(rb"([1-9]\d{0,9}) ([1-9]\d{0,9})", receipt[0])
    if not match or any(int(n) > 4294967295 for n in match.groups()):
        return unknown
    validity, uid = map(int, match.groups())
    # Verify the new UID in the designated folder with a read-only fetch.
    saved = read_inbox(client, dict(request, folder=key, validity=validity, view="inbox", uid=uid),
                       expected_wire=raw)
    letter = saved.get("message", {})
    if (letter.get("draft") != {k: fields[k] for k in ("to", "cc", "subject")}
            or letter.get("text") != fields["body"] or letter.get("uid") != uid):
        return unknown
    return {"state": "ok", "folder": key, "label": label, "validity": validity, "uid": uid}


def read_inbox(client, request, *, expected_wire=None):
    mailbox = "INBOX"
    drafts = []
    key = request.get("folder", "")
    if request["view"] == "folders" or key:
        choices, partial = folders(client, drafts)
        if request["view"] == "folders":
            # Only identify the same unambiguous mailbox role used by save_draft.
            # A localized display name is never evidence of a folder's role.
            target = drafts[0] if not partial and len(drafts) == 1 else None
            rows = []
            for token, (_, name) in choices.items():
                item = {"key": token, "label": name}
                if token == target:
                    item["isDrafts"] = True
                rows.append(item)
            return {"state": "ok", "partial": partial, "folders": rows}
        if key not in choices:
            return {"state": "folder_changed"}
        if partial:
            drafts.clear()
        mailbox = '"' + choices[key][0] + '"'
    checked(client.select(mailbox, readonly=True))
    validity = int(client.response("UIDVALIDITY")[1][0])
    if not 0 < validity <= 4294967295:
        raise ValueError("Missing mailbox identity")
    if request["validity"] and validity != request["validity"]:
        return {"state": "changed"}
    response = {"state": "ok", "validity": validity}
    uid = request["uid"]
    download = request["view"] == "attachment"
    files = bool(request.get("fileContext") and uid and request["validity"])
    if download and (not files or not request.get("attachment")):
        return {"state": "file_unavailable"}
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
        # A stale UID can refer to a previous save with identical text.
        # Require this append's bytes, including the fresh Message-ID.
        if expected_wire is not None and literal != expected_wire:
            return {"state": "changed"}
        if not uid and len(literal) > 8192:
            raise ValueError("Header exceeds limit")
        message = BytesParser(policy=policy.default).parsebytes(literal, headersonly=not uid)
        item = metadata(message, number, flags, size)
        if drafts == [key] and b"\\draft" in flags and b"\\deleted" not in flags:
            item["isDraft"] = True
        if uid and files and b"\\deleted" not in flags:
            if download:
                for detail, payload in message_files(message, literal, request):
                    if detail["key"] == request["attachment"]:
                        item = {"attachment": detail["key"], "type": detail["type"],
                                "content": base64.b64encode(payload).decode("ascii")}
                        break
            else:
                item["files"] = [detail for detail, _ in message_files(message, literal, request)]
        if uid and not download:
            item.update(reading(message))
            if item.get("isDraft"):
                copy = draft_copy(message, request["address"])
                if copy is not None:
                    # Keep one exact copy of the body in the bounded reply.
                    # Reading normally trims whitespace, editing must not.
                    item["text"] = copy.pop("body")
                    item["draft"] = copy
        records[number] = item
    if set(expected) != set(records):
        return {"state": "changed"}
    if download:
        if "attachment" not in records[uid]:
            return {"state": "file_unavailable"}
        return dict(response, **records[uid])
    if uid:
        return dict(response, message=records[uid])
    return dict(response, items=[records[number] for number in sorted(records, reverse=True)])


# This table is the entire flag vocabulary. Never replace the flag set or
# infer an edit from opening a message, a search, or a list response.
FLAG_ACTIONS = {
    "read": (b"\\seen", True),
    "unread": (b"\\seen", False),
    "star": (b"\\flagged", True),
    "unstar": (b"\\flagged", False),
}


def message_flags(client, uid):
    rows = checked(client.uid("FETCH", str(uid), "(UID FLAGS)"))
    found = None
    for row in rows:
        if row is None:
            continue
        if not isinstance(row, bytes):
            raise ValueError("Invalid flag result")
        # Other clients may trigger untagged updates without a UID.
        identity = re.search(rb"\bUID (\d+)\b", row, re.I)
        if not identity or int(identity[1]) != uid:
            continue
        flags = re.search(rb"\bFLAGS \(([^)]*)\)", row, re.I)
        if not flags or found is not None:
            raise ValueError("Ambiguous flag result")
        found = set(flags[1].lower().split())
    return found


def organize(client, request):
    action = request["action"]
    uid, validity = request["uid"], request["validity"]
    source, destination = request["folder"], request["destination"]
    if any(type(n) is not int or not 0 < n <= 4294967295 for n in (uid, validity)):
        return {"state": "changed"}
    if action == "move":
        if destination is None or destination == source:
            return {"state": "refused"}
        # Server capabilities can change at authentication. Never emulate
        # MOVE with a copy, a delete flag or a mailbox-wide expunge.
        caps = b" ".join(checked(client.capability())).upper().split()
        if b"MOVE" not in caps or b"UIDPLUS" not in caps:
            return {"state": "refused"}
    elif action not in FLAG_ACTIONS or destination is not None:
        return {"state": "refused"}

    names = {"": "INBOX"}
    if source or destination:
        choices, _ = folders(client)
        names.update({key: '"' + wire + '"' for key, (wire, _) in choices.items()})
    if source not in names or (action == "move" and destination not in names):
        return {"state": "folder_changed"}
    try:
        checked(client.select(names[source], readonly=False))
    except (imaplib.IMAP4.readonly, ValueError):
        # Consume a refused SELECT so imaplib can send LOGOUT.
        client.response("READ-ONLY")
        return {"state": "refused"}
    if client.response("UIDVALIDITY")[1] != [str(validity).encode("ascii")]:
        return {"state": "changed"}
    current = message_flags(client, uid)
    if current is None or b"\\deleted" in current:
        return {"state": "changed"}

    receipt = {"state": "ok", "action": action, "uid": uid, "validity": validity,
               "folder": source, "destination": destination}
    if action == "move":
        # Ignore any previous response code. A tagged OK alone can mean
        # zero messages matched after a concurrent client moved this UID.
        client.response("COPYUID")
        status, _ = client.uid("MOVE", str(uid), names[destination])
        if status != "OK":
            return {"state": "unconfirmed"}
        receipts = client.response("COPYUID")[1]
        if len(receipts) != 1 or not isinstance(receipts[0], bytes):
            return {"state": "unconfirmed"}
        identity = re.fullmatch(rb"([1-9]\d{0,9}) ([1-9]\d{0,9}) ([1-9]\d{0,9})", receipts[0])
        if not identity or int(identity[2]) != uid or any(int(n) > 4294967295 for n in identity.groups()):
            return {"state": "unconfirmed"}
        if message_flags(client, uid) is not None:
            return {"state": "unconfirmed"}
        return receipt

    flag, wanted = FLAG_ACTIONS[action]
    after = current
    if (flag in current) != wanted:
        op = "+FLAGS.SILENT" if wanted else "-FLAGS.SILENT"
        status, _ = client.uid("STORE", str(uid), op, b"(" + flag + b")")
        if status != "OK":
            return {"state": "unconfirmed"}
        after = message_flags(client, uid)
        if after is None or b"\\deleted" in after or (flag in after) != wanted:
            return {"state": "unconfirmed"}
    return dict(receipt, unread=b"\\seen" not in after, starred=b"\\flagged" in after)


def run(request, *, writing=False, saving=False):
    context = ssl.create_default_context()
    context.minimum_version = ssl.TLSVersion.TLSv1_2
    with imaplib.IMAP4_SSL(request["host"], 993, ssl_context=context, timeout=5) as client:
        if "AUTH=PLAIN" not in client.capabilities:
            raise ValueError("Mailbox authentication unavailable")
        checked(client.authenticate("PLAIN", lambda _: b"\0" + request["address"].encode("ascii")
                                   + b"\0" + request["password"].encode("utf-8")))
        if saving:
            return save_draft(client, request)
        return organize(client, request) if writing else read_inbox(client, request)


if __name__ == "__main__":
    resource.setrlimit(resource.RLIMIT_CORE, (0, 0))
    resource.setrlimit(resource.RLIMIT_AS, (134217728, 134217728))
    signal.alarm(9)
    try:
        if sys.argv[1:] not in ([], ["--organize"], ["--save-draft"]):
            raise ValueError("Unexpected mode")
        saving = sys.argv[1:] == ["--save-draft"]
        limit = 262144 if saving else 4096
        data = sys.stdin.buffer.read(limit + 1)
        if len(data) > limit:
            raise ValueError("Input exceeds limit")
        answer = run(json.loads(data), writing=sys.argv[1:] == ["--organize"], saving=saving)
        print(json.dumps(answer, ensure_ascii=False, separators=(",", ":")))
    except Exception:
        print('{"state":"offline"}')
