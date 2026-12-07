import imaplib
import os
import re
import secrets
import smtplib
import ssl
import subprocess
import time
from email.message import EmailMessage
from email.parser import BytesParser
from email.policy import default
from pathlib import Path

ACCOUNT = "owned.inbox@gamma.example"
PASSWORD = os.environ["SC_PROVISION"]
UID = GID = 41999
CONTEXT = ssl.create_default_context(cafile="/run/sc-mail-guest/cert.pem")
DESTINATION = Path("/var/lib/sc-mail-pilot/mail/service-32/domains/gamma.example/mailboxes/owned.inbox")

def require(value, message):
    if not value:
        raise AssertionError(message)

def app(action):
    subprocess.run(["setpriv", "--reuid", str(UID), "--regid", str(GID), "--clear-groups",
                    "php", "-d", "zend.exception_ignore_args=1", "/run/sc-mail-app-code/application-fixture.php", action],
                   check=True, timeout=30)

def inbox():
    return imaplib.IMAP4_SSL("127.0.0.1", 11430, ssl_context=CONTEXT, timeout=10)

def deny():
    with inbox() as conn:
        try:
            conn.login(ACCOUNT, PASSWORD)
        except imaplib.IMAP4.error as error:
            require("UNAVAILABLE" not in str(error).upper(), "Queued mailbox check unexpectedly lost its database")
        else:
            raise AssertionError("Queued mailbox admitted a login before the worker ran")

app("create-within-seat-limit")
deny()
print("SC_APPLICATION_MAILBOX_QUEUED_SEAT_FENCED", flush=True)
require(not DESTINATION.exists(), "The customer request should not provision the inbox inline")
app("run-only-mailbox-job")
require(DESTINATION.is_dir() and (DESTINATION / "Maildir/new").is_dir(), "The real worker did not create the canonical Maildir")
require(DESTINATION.stat().st_uid == UID, "The mail runtime does not own its application-created storage")
print("SC_APPLICATION_MAILBOX_WORKER_CREATED_NATIVE_STORAGE", flush=True)
app("provisioned-evidence")

message = EmailMessage()
subject = "Application mailbox provisioning proof"
message["From"] = "local-test@fixture.example"
message["To"] = ACCOUNT
message["Subject"] = subject
message.set_content("The app created this inbox within its purchased limit.")
with smtplib.LMTP("/run/sc-lmtp-pilot/lmtp", timeout=10) as client:
    require(client.send_message(message) == {}, "LMTP did not accept the application-provisioned mailbox")
with inbox() as conn:
    require(conn.login(ACCOUNT, PASSWORD)[0] == "OK", "Native IMAP refused the application-provisioned mailbox")
    require(conn.select("INBOX", readonly=True) == ("OK", [b"1"]), "Expected one actual locally delivered message")
    result, parts = conn.fetch("1", "(BODY.PEEK[])")
    require(result == "OK" and any(isinstance(row, tuple) and re.search(rb"The app created this inbox", row[1])
                for row in parts), "Native IMAP did not return the exact delivered payload")
print("SC_APPLICATION_PROVISIONED_NATIVE_MAILBOX_OK", flush=True)


app("create-owned-forwarder")
ALIAS = "owned.alias@gamma.example"
SENDER = "test@alpha.example"
sender_secret = os.environ["SC_ROTATED"]
with inbox() as conn:
    try:
        conn.login(ALIAS, PASSWORD)
    except imaplib.IMAP4.error as error:
        require("UNAVAILABLE" not in str(error).upper(), "Alias login check lost its backing service")
    else:
        raise AssertionError("An app-created forwarding address must not be a login identity")

message = EmailMessage()
subject = "sc-app-forwarder-" + secrets.token_hex(12)
payload = "A forwarding address saved in the panel delivered to its canonical purchased inbox."
message["From"], message["To"], message["Subject"] = SENDER, ALIAS, subject
message.set_content(payload)
with smtplib.SMTP("127.0.0.1", 11587, timeout=10) as submit:
    require(submit.ehlo()[0] == 250 and not submit.has_extn("auth"), "The fixture must require TLS for authentication")
    submit.starttls(context=CONTEXT)
    require(submit.ehlo()[0] == 250 and submit.has_extn("auth"), "The native submission service did not advertise TLS authentication")
    require(submit.login(SENDER, sender_secret)[0] == 235, "Synthetic sender did not authenticate")
    require(submit.send_message(message, from_addr=SENDER, to_addrs=[ALIAS]) == {}, "SMTP did not accept the application-created forwarder")

deadline = time.monotonic() + 25
while True:
    with inbox() as conn:
        require(conn.login(ACCOUNT, PASSWORD)[0] == "OK", "Canonical inbox login failed after adding a forwarder")
        require(conn.select("INBOX", readonly=True)[0] == "OK", "Canonical inbox did not open")
        status, found = conn.search(None, "HEADER", "Subject", subject)
        require(status == "OK" and len(found[0].split()) <= 1, "Alias delivery appeared more than once")
        if found[0].strip():
            status, parts = conn.fetch(found[0].split()[0], "(BODY.PEEK[])")
            parsed = [BytesParser(policy=default).parsebytes(row[1]) for row in parts if isinstance(row, tuple)]
            require(status == "OK" and len(parsed) == 1, "Canonical inbox did not return one alias message")
            body = parsed[0].get_body(preferencelist=("plain",))
            require(str(parsed[0]["To"]) == ALIAS and body is not None and body.get_content().strip() == payload,
                    "Canonical inbox did not contain the exact alias recipient and decoded payload")
            break
    if time.monotonic() >= deadline:
        raise AssertionError("Accepted forwarder mail did not reach its canonical inbox")
    time.sleep(0.5)

with inbox() as neighbor:
    require(neighbor.login("test@beta.example", os.environ["SC_SECOND"])[0] == "OK", "Neighbor positive-control login failed")
    require(neighbor.select("INBOX", readonly=True)[0] == "OK", "Neighbor mailbox did not open")
    require(neighbor.search(None, "HEADER", "Subject", subject) == ("OK", [b""]), "Forwarder mail reached another tenant")
print("SC_APPLICATION_NATIVE_FORWARDER_DELIVERY_OK", flush=True)
