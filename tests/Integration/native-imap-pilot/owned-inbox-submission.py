"""Offline native send and receive using one application-provisioned inbox."""
import imaplib
import os
import secrets
import smtplib
import ssl
import time
from email.message import EmailMessage
from email.parser import BytesParser
from email.policy import default

HOST = "127.0.0.1"
ACCOUNT = "owned.inbox@gamma.example"
PASSWORD = os.environ["SC_PROVISION"]
NEIGHBOR = "test@beta.example"
CONTEXT = ssl.create_default_context(cafile="/run/sc-mail-guest/cert.pem")


def receive(username, password, subject):
    with imaplib.IMAP4_SSL(HOST, 11430, ssl_context=CONTEXT, timeout=8) as inbox:
        assert inbox.login(username, password)[0] == "OK"
        assert inbox.select("INBOX", readonly=True)[0] == "OK"
        status, matches = inbox.search(None, "HEADER", "Subject", subject)
        assert status == "OK"
        identifiers = matches[0].split()
        assert len(identifiers) <= 1, "One SMTP submission must not create duplicate mail"
        if not identifiers:
            return None
        status, message = inbox.fetch(identifiers[0], "(BODY.PEEK[])")
        assert status == "OK"
        parts = [part[1] for part in message if isinstance(part, tuple)]
        assert len(parts) == 1
        return BytesParser(policy=default).parsebytes(parts[0])


subject = "sc-owned-inbox-" + secrets.token_hex(10)
payload = "A purchased inbox authenticated to submit and receive its own message."
assert receive(ACCOUNT, PASSWORD, subject) is None
message = EmailMessage()
message["From"], message["To"], message["Subject"] = ACCOUNT, ACCOUNT, subject
message.set_content(payload)

with smtplib.SMTP(HOST, 11587, timeout=10) as smtp:
    assert smtp.ehlo()[0] == 250 and not smtp.has_extn("auth")
    smtp.starttls(context=CONTEXT)
    assert smtp.ehlo()[0] == 250 and smtp.has_extn("auth")
    assert smtp.login(ACCOUNT, PASSWORD)[0] == 235, "The application-created inbox could not authenticate to SMTP"
    code, _ = smtp.mail(NEIGHBOR)
    if code == 250:  # Postfix can delay sender rejection until RCPT.
        code, _ = smtp.rcpt(ACCOUNT)
    assert 500 <= code < 600, "The purchased inbox must not submit using another account's sender"
    assert smtp.rset()[0] == 250
    assert smtp.send_message(message, from_addr=ACCOUNT, to_addrs=[ACCOUNT]) == {}

deadline = time.monotonic() + 25
while (delivered := receive(ACCOUNT, PASSWORD, subject)) is None and time.monotonic() < deadline:
    time.sleep(0.5)
assert delivered is not None, "The purchased inbox did not receive its authenticated SMTP message"
body = delivered.get_body(preferencelist=("plain",))
assert str(delivered["From"]) == ACCOUNT and str(delivered["To"]) == ACCOUNT
assert body is not None and body.get_content().strip() == payload
assert receive(NEIGHBOR, os.environ["SC_SECOND"], subject) is None, "The send crossed an inbox or tenant boundary"
print("SC_APPLICATION_OWNED_INBOX_SMTP_ROUNDTRIP_OK", flush=True)
