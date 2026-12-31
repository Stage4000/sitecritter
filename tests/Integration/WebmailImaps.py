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


def serve(peer, context, term, fields, refusal, archive):
    with context.wrap_socket(peer, server_side=True) as secured:
        with secured.makefile("rwb", buffering=0) as stream:
            stream.write(b"* OK test only\r\n")
            searches = list(fields)
            operations = max(1, len(searches)) + (0 if refusal else 1)
            directory = [b"LIST"] if archive else []
            for expected in [b"CAPABILITY", b"AUTHENTICATE", *directory, b"EXAMINE", *([b"UID"] * operations), b"LOGOUT"]:
                tag, command = stream.readline(1024).strip().split(b" ", 1)
                assert command.split()[0] == expected
                if command == b"CAPABILITY":
                    stream.write(b"* CAPABILITY IMAP4rev1 AUTH=PLAIN\r\n")
                elif command == b"AUTHENTICATE PLAIN":
                    stream.write(b"+ \r\n")
                    assert base64.b64decode(stream.readline(1024)) == b"\0office@example.invalid\0synthetic only"
                elif command == b'LIST "" "%"':
                    stream.write(b'* LIST (\\Archive) "/" "Studio Archive"\r\n')
                elif command == (b'EXAMINE "Studio Archive"' if archive else b"EXAMINE INBOX"):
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


def exchange(server, client_trust, name, term="", field="both", fields=(), refusal=None, archive=False):
    left, right = socket.socketpair()
    left.settimeout(3)
    right.settimeout(3)
    with left, right, concurrent.futures.ThreadPoolExecutor(max_workers=1) as workers:
        task = workers.submit(serve, right, server, term, fields, refusal, archive)
        with patch.object(socket, "create_connection", return_value=left) as connect, \
                patch.object(ssl, "create_default_context", return_value=client_trust):
            try:
                key = hashlib.sha256(b"Studio Archive").hexdigest() if archive else ""
                result = reader["run"]({**request, "host": name, "search": term, "field": field, "folder": key})
            except ssl.SSLCertVerificationError:
                if name == host:
                    raise
                return
            assert name == host
            task.result(timeout=5)
            assert connect.call_count == 1 and connect.call_args.args[0] == (host, 993)
            if refusal:
                assert result == {"state": "search_unavailable"}
                return
            assert len(result["items"]) == 1
            assert result["validity"] == 43 and result["older"] == 0
            assert result["items"][0]["subject"] == "Café"
            assert result["items"][0]["unread"] and result["items"][0]["uid"] == 17
            assert "synthetic only" not in json.dumps(result)


verify_sender_fields()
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
    exchange(server_context, trust, host, archive=True)
    exchange(server_context, trust, host, 'Café · "studio" \\ December', fields=(b"FROM", b"SUBJECT"))
    exchange(server_context, trust, host, 'team@example.invalid', 'sender', (b"FROM",))
    exchange(server_context, trust, host, 'Café', 'subject', (b"SUBJECT",))
    for refusal in (b"NO", b"BAD"):
        exchange(server_context, trust, host, 'studio', fields=(b"FROM", b"SUBJECT"), refusal=refusal)
    exchange(server_context, trust, "other.example.invalid")
print("Verified IMAPS host identity, mailbox authentication and read-only summary fetch")
