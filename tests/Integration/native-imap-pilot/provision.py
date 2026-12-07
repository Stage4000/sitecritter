import imaplib
import os
import re
import smtplib
import ssl
import subprocess
from email.message import EmailMessage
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
