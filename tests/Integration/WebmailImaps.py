"""An offline TLS IMAP conversation with a private certificate and no listener."""
import base64
import hashlib
import concurrent.futures
import json
import runpy
import socket
import ssl
import subprocess
import tempfile
from email import policy
from email.message import EmailMessage
from email.parser import BytesParser
from pathlib import Path
from unittest.mock import patch

reader = runpy.run_path(str(Path(__file__).resolve().parents[2] / "bin/webmail-read.py"))
host = "inbox.example.invalid"
request = dict(address="office@example.invalid", password="synthetic only", host=host,
               view="unread", uid=0, before=0, validity=0)


def verify_sender_fields():
    def parsed(headers):
        return BytesParser(policy=policy.default).parsebytes(headers + b"\r\nBody\r\n")

    valid = parsed(b"From: Studio <team@example.invalid>\r\nSubject: Example\r\n")
    assert reader["metadata"](valid, 17, [], 100)["from"] == "team@example.invalid"
    assert reader["reply_details"](valid)["reply"] == "team@example.invalid"
    for value in (b"From: Studio <team@example.invalid>\r\nFrom: Other <else@example.invalid>\r\n",
                  b"From: one@example.invalid, two@example.invalid\r\n",
                  b"From: local\r\n",
                  b"From: " + b"a" * 4097 + b" <team@example.invalid>\r\n"):
        msg = parsed(value + b"Subject: Still readable\r\n")
        result = reader["metadata"](msg, 17, [], 100)
        assert result["from"] == "" and result["name"] == ""
        assert result["subject"] == "Still readable"
        assert reader["reply_details"](msg)["reply"] == ""
        assert reader["reading"](msg)["text"] == "Body"

    for reply in (b"Reply-To: local\r\n", b"Reply-To: \r\n",
                  b"Reply-To: one@example.invalid\r\nReply-To: two@example.invalid\r\n"):
        msg = parsed(b"From: team@example.invalid\r\n" + reply)
        assert reader["reply_details"](msg)["reply"] == ""
    msg = parsed(b"From: team@example.invalid\r\nReply-To: support@example.invalid\r\n")
    assert reader["reply_details"](msg)["reply"] == "support@example.invalid"


def verify_directories():
    class Directory:
        def __init__(self, rows):
            self.rows = rows

        def capability(self):
            return "OK", [b"IMAP4rev1 UIDPLUS MOVE"]

        def list(self, root, scope):
            assert root == '""'
            if scope == '"%"':
                assert len(self.rows) > 512
                return "OK", [b'() "/" "Reports"']
            assert scope == '"*"'
            return "OK", self.rows

    def draft_labels(rows):
        result = reader["read_inbox"](Directory(rows), {"view": "folders"})
        return [item["label"] for item in result["folders"] if item.get("isDrafts")]

    role = b'(\\Drafts) "/" "Brouillons"'
    guess = b'() "/" "Drafts"'
    assert draft_labels([guess, role]) == ["Brouillons"]
    assert not draft_labels([guess])
    assert not draft_labels([role, b'(\\Drafts) "/" "Other"'])
    assert not draft_labels([role, b'() "/" "Missing/child"'])
    assert not draft_labels([b'(\\Drafts \\Trash) "/" "Mixed"'])
    assert not draft_labels([b'() "/" "Work"', b'(\\Drafts) "/" "Work/Drafts"'])

    paths = [b'() "." "Orders.&ZeVnLIqe-.Open"', b'(\\Noselect) "." "Orders.&ZeVnLIqe-"',
             b'() "." Orders', b'() "/" "INBOX/Orders"', b'() "/" "INBOX"']
    choices, partial = reader["folders"](Directory(paths))
    assert not partial and len(choices) == 3
    wire = b"Orders.&ZeVnLIqe-.Open"
    key = hashlib.sha256(wire).hexdigest()
    assert choices[key] == (wire.decode(), "Orders.日本語.Open")
    # Losing a parent must stop before SELECT, even when a child is still listed.
    for replacement in ([], [b'() "/" Orders'], [b'(\\NonExistent) "." Orders'],
                        [b'(\\Noinferiors) "." Orders'], [paths[2], paths[2]]):
        changed = Directory(paths[:2] + replacement)
        assert reader["read_inbox"](changed, dict(request, folder=key)) == {"state": "folder_changed"}
        move = dict(request, action="move", uid=17, validity=43, folder="", destination=key)
        assert reader["organize"](changed, move) == {"state": "folder_changed"}
    choices, partial = reader["folders"](Directory([b'() "/" "A"', b'() "/" "A/"', b'() "/" "A/  Lost"',
                                                    b'() "/" "A//Lost"', b'() "/" "A/B/C/D/E/F/G/H/I"']))
    assert partial and list(choices.values()) == [("A", "A")]
    rows = [b'() "/" "Reports/%d"' % i for i in range(100)] + [b'() "/" "Reports"']
    choices, partial = reader["folders"](Directory(rows))
    assert partial and len(choices) == 100 and next(iter(choices.values())) == ("Reports", "Reports")
    choices, partial = reader["folders"](Directory(rows * 6))
    assert partial and list(choices.values()) == [("Reports", "Reports")]


def serve(peer, context, term, fields, refusal, folder, wire=None):
    with context.wrap_socket(peer, server_side=True) as secured:
        with secured.makefile("rwb", buffering=0) as stream:
            stream.write(b"* OK test only\r\n")
            searches = list(fields)
            operations = max(1, len(searches)) + (0 if refusal else 1)
            if wire is not None:
                operations = 1  # One UID FETCH, without a search.
            directory = [b"LIST"] if folder else []
            for expected in [b"CAPABILITY", b"AUTHENTICATE", *directory, b"EXAMINE", *([b"UID"] * operations), b"LOGOUT"]:
                tag, command = stream.readline(1024).strip().split(b" ", 1)
                assert command.split()[0] == expected
                if command == b"CAPABILITY":
                    stream.write(b"* CAPABILITY IMAP4rev1 AUTH=PLAIN\r\n")
                elif command == b"AUTHENTICATE PLAIN":
                    stream.write(b"+ \r\n")
                    assert base64.b64decode(stream.readline(1024)) == b"\0office@example.invalid\0synthetic only"
                elif command == b'LIST "" "*"':
                    stream.write(b'* LIST (\\Archive) "/" "Studio Archive"\r\n')
                    stream.write(b'* LIST () "/" "Clients/&ZeVnLIqe-/Orders"\r\n')
                    stream.write(b'* LIST (\\Noselect) "/" "Clients/&ZeVnLIqe-"\r\n')
                    stream.write(b'* LIST (\\Noselect) "/" "Clients"\r\n')
                elif command == (b'EXAMINE "' + folder + b'"' if folder else b"EXAMINE INBOX"):
                    stream.write(b"* 1 EXISTS\r\n* OK [UIDVALIDITY 43] valid\r\n")
                elif command.startswith(b"UID SEARCH ") and term:
                    literal = term.encode("utf-8")
                    assert command == (b"UID SEARCH CHARSET UTF-8 UNDELETED UNSEEN " + searches.pop(0)
                                       + b" {%d}" % len(literal))
                    if not searches and refusal:
                        # Some servers decline the charset before asking for literal data.
                        stream.write(tag + b" " + refusal + b" Search unavailable\r\n")
                        continue
                    stream.write(b"+ continue\r\n")
                    assert stream.readline(1024) == literal + b"\r\n"
                    # A header matching both criteria must only be fetched once.
                    stream.write(b"* SEARCH 17\r\n")
                elif command == b"UID SEARCH UNDELETED UNSEEN":
                    stream.write(b"* SEARCH 17\r\n")
                elif wire is not None and command == b"UID FETCH 17 (UID FLAGS RFC822.SIZE BODY.PEEK[]<0.1048576>)":
                    stream.write(b"* 1 FETCH (UID 17 FLAGS () RFC822.SIZE %d BODY[]<0> {%d}\r\n"
                                 % (len(wire), len(wire)) + wire + b")\r\n")
                elif command.startswith(b"UID FETCH 17 "):
                    assert not searches
                    assert b"BODY.PEEK[HEADER.FIELDS (FROM SUBJECT DATE)]<0.8192>" in command
                    payload = b"Subject: =?utf-8?Q?Caf=C3=A9?=\r\nFrom: Studio <team@example.invalid>\r\n\r\n"
                    stream.write(b"* 1 FETCH (UID 17 FLAGS () RFC822.SIZE 900 BODY[HEADER.FIELDS "
                                 b"(FROM SUBJECT DATE)]<0> {%d}\r\n" % len(payload) + payload + b")\r\n")
                elif command == b"LOGOUT":
                    # Send both final responses together. imaplib may close as soon as BYE
                    # is read; a second TLS write otherwise races that valid disconnect.
                    secured.sendall(b"* BYE signing off\r\n" + tag + b" OK completed\r\n")
                    continue
                else:
                    raise AssertionError("Unexpected operation")
                stream.write(tag + b" OK completed\r\n")


def exchange(server, client_trust, name, term="", field="both", fields=(), refusal=None, folder=b"",
             wire=None, attachment=""):
    left, right = socket.socketpair()
    left.settimeout(3)
    right.settimeout(3)
    with left, right, concurrent.futures.ThreadPoolExecutor(max_workers=1) as workers:
        task = workers.submit(serve, right, server, term, fields, refusal, folder, wire)
        with patch.object(socket, "create_connection", return_value=left) as connect, \
                patch.object(ssl, "create_default_context", return_value=client_trust):
            try:
                key = hashlib.sha256(folder).hexdigest() if folder else ""
                query = {**request, "host": name, "search": term, "field": field, "folder": key}
                if wire is not None:
                    query.update(uid=17, validity=43, fileContext="a" * 64, attachment=attachment,
                                 view="attachment" if attachment else "inbox")
                result = reader["run"](query)
            except ssl.SSLCertVerificationError:
                if name == host:
                    raise
                return
            assert name == host
            task.result(timeout=5)
            assert connect.call_count == 1 and connect.call_args.args[0] == (host, 993)
            if wire is not None:
                return result
            if refusal:
                assert result == {"state": "search_unavailable"}
                return
            assert len(result["items"]) == 1
            assert result["validity"] == 43 and result["older"] == 0
            assert result["items"][0]["subject"] == "Café"
            assert result["items"][0]["unread"] and result["items"][0]["uid"] == 17
            assert "synthetic only" not in json.dumps(result)


def verify_attachments(server, trust):
    """List and fetch in separate authenticated TLS sessions. No STORE or ordinary BODY read."""
    letter = EmailMessage(policy=policy.SMTP)
    letter["From"] = "Studio <team@example.invalid>"
    letter["Subject"] = "New files"
    letter.set_content("A private message")
    payload = b"z" * (256 * 1024)
    for data in (payload, payload + b"x", b"invalid\xff", b"not\x00text", b"Valid"):
        letter.add_attachment(data, maintype="text", subtype="plain", filename="note.txt")
    letter.add_attachment(b"html", maintype="text", subtype="html", filename="index.txt")
    forwarded = EmailMessage()
    forwarded.set_content("Nested")
    forwarded.add_attachment(b"not offered", maintype="text", subtype="plain", filename="nested.txt")
    letter.add_attachment(forwarded)
    raw = letter.as_bytes()
    assert len(raw) < reader["MAX_MESSAGE"]
    opened = exchange(server, trust, host, wire=raw)["message"]
    assert [detail["index"] for detail in opened["files"]] == [0, 4]
    assert "content" not in opened and opened["unread"]
    key = opened["files"][0]["key"]
    def retrieve(wire, folder=b""):
        return exchange(server, trust, host, wire=wire, attachment=key, folder=folder)
    reply = retrieve(raw)
    assert reply == {"state": "ok", "validity": 43, "attachment": key, "type": "txt",
                     "content": base64.b64encode(payload).decode("ascii")}
    assert retrieve(raw, b"Studio Archive") == {"state": "file_unavailable"}
    assert retrieve(raw.replace(b"New files", b"Old files")) == {"state": "file_unavailable"}


def verify_organization(server, trust):
    """Independent TLS sessions over one pair of synthetic folders."""
    archive = hashlib.sha256(b"Studio Archive").hexdigest()
    message = b"From: Test <test@example.invalid>\r\nSubject: A visit\r\n\r\nWelcome!"
    boxes = {b"INBOX": {17: {b"\\answered"}}, b'"Studio Archive"': {}}
    changes = []

    def serve_actions(peer, scenario):
        with server.wrap_socket(peer, server_side=True) as secured, secured.makefile("rwb", buffering=0) as stream:
            stream.write(b"* OK test only\r\n")
            authenticated, writable = False, False
            while True:
                tag, command = stream.readline(1024).strip().split(b" ", 1)
                if command == b"LOGOUT":
                    secured.sendall(b"* BYE signing off\r\n" + tag + b" OK completed\r\n")
                    return
                if command == b"CAPABILITY":
                    features = b" UIDPLUS MOVE" if authenticated and scenario != "unsupported" else b""
                    stream.write(b"* CAPABILITY IMAP4rev1 AUTH=PLAIN" + features + b"\r\n")
                elif command == b"AUTHENTICATE PLAIN":
                    stream.write(b"+ \r\n")
                    assert base64.b64decode(stream.readline(1024)) == b"\0office@example.invalid\0synthetic only"
                    authenticated = True
                elif not authenticated:
                    raise AssertionError("Access before authentication")
                elif command == b'LIST "" "*"':
                    stream.write(b'* LIST (\\Archive) "/" "Studio Archive"\r\n')
                elif command.startswith((b"SELECT ", b"EXAMINE ")):
                    action, mailbox = command.split(b" ", 1)
                    writable = action == b"SELECT" and scenario != "readonly"
                    stream.write(b"* %d EXISTS\r\n* OK [UIDVALIDITY 43] valid\r\n" % len(boxes[mailbox]))
                    if not writable:
                        stream.write(b"* OK [READ-ONLY] no changes\r\n")
                elif command.startswith(b"UID FETCH "):
                    _, _, uid, fields = command.split(b" ", 3)
                    flags = boxes[mailbox].get(int(uid))
                    if flags is not None:
                        prefix = b"* 1 FETCH (FLAGS (%s) UID %s" % (b" ".join(sorted(flags)), uid)
                        if fields == b"(UID FLAGS)":
                            stream.write(b"* 2 FETCH (FLAGS (\\Seen))\r\n" + prefix + b")\r\n")
                        else:
                            assert not writable and fields == b"(UID FLAGS RFC822.SIZE BODY.PEEK[]<0.1048576>)"
                            stream.write(prefix + b" RFC822.SIZE %d BODY[] {%d}\r\n" % (len(message), len(message))
                                         + message + b")\r\n")
                elif command.startswith(b"UID STORE "):
                    assert writable
                    _, _, uid, operation, flag = command.split()
                    assert operation in (b"+FLAGS.SILENT", b"-FLAGS.SILENT") and flag in (b"(\\seen)", b"(\\flagged)")
                    flags = boxes[mailbox][int(uid)]
                    changes.append(command)
                    if scenario != "ignored":
                        (flags.add if operation.startswith(b"+") else flags.discard)(flag[1:-1])
                elif command == b'UID MOVE 17 "Studio Archive"':
                    assert writable and mailbox == b"INBOX"
                    changes.append(command)
                    boxes[b'"Studio Archive"'][61] = boxes[mailbox].pop(17)
                    stream.write(b"* OK [COPYUID 43 17 61] moved\r\n" if scenario != "no-receipt"
                                 else b"* OK status unknown\r\n")
                else:
                    raise AssertionError("Unexpected mailbox command")
                stream.write(tag + b" OK completed\r\n")

    def client(action=None, uid=17, folder="", validity=43, scenario="", destination=None):
        left, right = socket.socketpair()
        left.settimeout(3)
        right.settimeout(3)
        with left, right, concurrent.futures.ThreadPoolExecutor(max_workers=1) as workers:
            task = workers.submit(serve_actions, right, scenario)
            params = dict(request, action=action, uid=uid, folder=folder, validity=validity, destination=destination)
            with patch.object(socket, "create_connection", return_value=left), \
                    patch.object(ssl, "create_default_context", return_value=trust):
                response = reader["run"](params, writing=action is not None)
            task.result(timeout=5)
            return response if action is None else response["state"]

    assert client("delete") == "refused"
    assert client("move", destination="") == "refused"
    assert client("move", destination=archive, scenario="unsupported") == "refused"
    assert client("move", destination="a" * 64) == "folder_changed"
    assert client("star", scenario="readonly") == "refused"
    assert client("star", validity=42) == "changed"
    assert client("read", uid=0) == "changed"
    assert client("read", uid=19) == "changed"
    assert client("unread") == "ok" and not changes
    assert client("read", scenario="ignored") == "unconfirmed"
    assert client("read") == "ok"
    assert client("read") == "ok" and len(changes) == 2
    assert client("star") == "ok"
    current = client()["message"]
    assert not current["unread"] and current["starred"]
    assert client("move", destination=archive) == "ok"
    assert client("move", destination=archive) == "changed"
    assert client() == {"state": "changed"}
    moved = client(uid=61, folder=archive)["message"]
    assert moved["starred"] and not moved["unread"] and moved["subject"] == current["subject"]
    assert client("unread", uid=61, folder=archive) == "ok"
    assert client("unstar", uid=61, folder=archive) == "ok"
    updated = client(uid=61, folder=archive)["message"]
    assert updated["unread"] and not updated["starred"]
    assert boxes[b'"Studio Archive"'][61] == {b"\\answered"}
    boxes[b"INBOX"][17] = {b"\\deleted"}
    assert client("read") == "changed" and len(changes) == 6
    boxes[b"INBOX"][17] = set()
    assert client("move", destination=archive, scenario="no-receipt") == "unconfirmed"
    assert len(changes) == 7


def verify_drafts(server, trust):
    channel = hashlib.sha256(b"Brouillons").hexdigest()
    store = []
    fields = dict(to="client@example.invalid", cc=["desk@example.invalid", "shop@example.invalid"],
                  subject="Showroom · proof", body="  Keep these lines.\n\n白い花 🌷\n")
    invalid = [{"to": "a@example.invalid\nBcc: b@example.invalid"}, {"to": "a@example.invalid,other@example.invalid"},
               {"cc": ["CLIENT@example.invalid"]}, {"cc": [""]}, {"cc": ["x@example.invalid"] * 6},
               {"subject": "Subject\r\nFrom: staff@example.invalid"}, {"body": "a" * 60001},
               {"body": "🙂" * 30001}, {"body": "\0"}, {"body": "A\u202eB"}]
    for change in invalid:
        assert reader["draft_bytes"](request["address"], {**fields, **change}) is None
    for change in [dict(to="", cc=[], subject=""), dict(subject="x" * 320, body=""), dict(body="🙂" * 30000)]:
        sample = {**fields, **change}
        wire = reader["draft_bytes"](request["address"], sample)
        assert reader["draft_copy"](BytesParser(policy=policy.default).parsebytes(wire), request["address"]) == sample

    def serve_drafts(peer, scenario):
        with server.wrap_socket(peer, server_side=True) as secured, secured.makefile("rwb") as stream:
            def answer(line):
                stream.write(line + b"\r\n")
                stream.flush()
            answer(b"* OK private test only")
            while True:
                tag, command = stream.readline(1024).rstrip(b"\r\n").split(b" ", 1)
                if command == b"CAPABILITY":
                    answer(b"* CAPABILITY IMAP4rev1 AUTH=PLAIN" + (b"" if scenario == "no-plus" else b" UIDPLUS"))
                elif command == b"AUTHENTICATE PLAIN":
                    answer(b"+ ")
                    assert base64.b64decode(stream.readline(1024)) == b"\0office@example.invalid\0synthetic only"
                elif command == b'LIST "" "*"':
                    answer(b'* LIST () "/" "Drafts"')  # A name is not a role.
                    if scenario not in ("missing", "conflicting", "nested"):
                        answer(b'* LIST (\\Drafts) "/" "Brouillons"')
                    if scenario == "conflicting":
                        answer(b'* LIST (\\Drafts \\Trash) "/" "Recycling"')
                    if scenario == "ambiguous":
                        answer(b'* LIST (\\Drafts) "/" "Other"')
                    if scenario == "nested":
                        answer(b'* LIST (\\Noselect) "/" "Parent"')
                        answer(b'* LIST (\\Drafts) "/" "Parent/Drafts"')
                    if scenario == "partial":
                        answer(b'* LIST (\\Drafts) "/" "Unsupported/child"')
                elif command.startswith(b'APPEND "Brouillons" (\\Draft \\Seen) {'):
                    if scenario == "quota":
                        answer(tag + b" NO [OVERQUOTA] insufficient space")
                        continue
                    count = int(command.rsplit(b"{", 1)[1][:-1])
                    answer(b"+ draft only")
                    raw = stream.read(count)
                    assert stream.read(2) == b"\r\n"
                    parsed = BytesParser(policy=policy.default).parsebytes(raw)
                    assert reader["draft_copy"](parsed, request["address"]) == fields
                    assert b"synthetic only" not in raw and b"In-Reply-To" not in raw
                    store.append(raw)
                    if scenario != "no-receipt":
                        token = b"56 5" if scenario == "stale" else b"55 5"
                        answer(tag + b" OK [APPENDUID " + token + b"] stored")
                        continue
                elif command == b'EXAMINE "Brouillons"':
                    answer(b"* 1 EXISTS\r\n* OK [UIDVALIDITY 55] valid")
                elif command == b"UID FETCH 5 (UID FLAGS RFC822.SIZE BODY.PEEK[]<0.1048576>)":
                    raw = store[-1]
                    if scenario == "previous-copy":
                        assert store[-2] != raw
                        raw = store[-2]
                    if scenario == "tampered":
                        raw = raw.replace(b"client@", b"other@")
                    if scenario == "hidden":
                        raw = b"Bcc: hidden@example.invalid\r\n" + raw
                    flags = b"\\Seen" if scenario == "unflagged" else b"\\Draft \\Seen"
                    answer(b"* 1 FETCH (UID 5 FLAGS (" + flags + b") RFC822.SIZE %d BODY[]<0> {%d}\r\n" %
                           (len(raw), len(raw)) + raw + b")")
                elif command == b"LOGOUT":
                    answer(b"* BYE done")
                    return
                else:
                    raise AssertionError(command)
                answer(tag + b" OK complete")

    def client(scenario, save=True):
        left, right = socket.socketpair()
        left.settimeout(4)
        right.settimeout(4)
        with left, right, concurrent.futures.ThreadPoolExecutor(max_workers=1) as workers:
            task = workers.submit(serve_drafts, right, scenario)
            params = {**request, **(fields if save else dict(uid=5, validity=55, folder=channel))}
            with patch.object(socket, "create_connection", return_value=left), \
                    patch.object(ssl, "create_default_context", return_value=trust):
                reply = reader["run"](params, saving=save)
            task.result(timeout=5)
            return reply

    for mode in ("no-plus", "missing", "ambiguous", "partial", "nested", "conflicting"):
        assert client(mode) == {"state": "no_drafts"}
    assert client("quota") == {"state": "quota"} and not store
    for count, mode in enumerate(("no-receipt", "stale", "tampered", "unflagged", "previous-copy"), 1):
        assert client(mode) == {"state": "draft_unconfirmed"} and len(store) == count
    assert client("saved") == {"state": "ok", "folder": channel, "label": "Brouillons", "uid": 5, "validity": 55}
    other = client("other", save=False)["message"]
    assert other["text"] == fields["body"]
    assert other["draft"] == {key: fields[key] for key in ("to", "cc", "subject")}
    for mode in ("hidden", "unflagged", "ambiguous"):
        assert "draft" not in client(mode, save=False)["message"]
    assert len(store) == 6


verify_sender_fields()
verify_directories()
with tempfile.TemporaryDirectory() as folder:
    key, cert = Path(folder, "key"), Path(folder, "cert")
    subprocess.run(["openssl", "req", "-x509", "-nodes", "-newkey", "ec",
                    "-pkeyopt", "ec_paramgen_curve:prime256v1", "-keyout", key, "-out", cert,
                    "-subj", "/CN=" + host, "-addext", "subjectAltName=DNS:" + host, "-days", "1"],
                   check=True, stdin=subprocess.DEVNULL, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    server_context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
    server_context.load_cert_chain(cert, key)
    trust = ssl.create_default_context(cafile=cert)
    exchange(server_context, trust, host)
    verify_organization(server_context, trust)
    verify_drafts(server_context, trust)
    verify_attachments(server_context, trust)
    exchange(server_context, trust, host, folder=b"Studio Archive")
    exchange(server_context, trust, host, folder=b"Clients/&ZeVnLIqe-/Orders")
    exchange(server_context, trust, host, 'Café · "studio" \\ December', fields=(b"FROM", b"SUBJECT"))
    exchange(server_context, trust, host, 'team@example.invalid', 'sender', (b"FROM",))
    exchange(server_context, trust, host, 'Café', 'subject', (b"SUBJECT",))
    for refusal in (b"NO", b"BAD"):
        exchange(server_context, trust, host, 'studio', fields=(b"FROM", b"SUBJECT"), refusal=refusal)
    exchange(server_context, trust, "other.example.invalid")
print("Verified IMAPS host identity, mailbox authentication and read-only summary fetch")
