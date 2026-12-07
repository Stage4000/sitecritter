from email.message import EmailMessage
from email import policy
import imaplib
import os
import re
import secrets
import smtplib
import ssl
import subprocess

alpha = "test@alpha.example"
beta = "test@beta.example"
secret_alpha = os.environ["SC_ROTATED"]
secret_beta = os.environ["SC_SECOND"]
tls = ssl.create_default_context(cafile="/run/sc-mail-guest/cert.pem")
subject = "sc-quota-" + secrets.token_hex(8)
message = EmailMessage(policy=policy.SMTP)
message["Subject"] = subject
message["From"] = "fixture-sender@fixture.example"
message["To"] = alpha
message.set_content(("Synthetic quota payload " + "x" * 53 + "\n") * 17000)
payload = message.as_bytes()
assert 1024 * 1024 < len(payload) < 2 * 1024 * 1024

def change_limits(statement):
    subprocess.run(["mariadb", "--protocol=socket", "sc_imap_fixture"], input=statement,
                   text=True, check=True, stdout=subprocess.DEVNULL)

def client(address, password):
    imap = imaplib.IMAP4_SSL("127.0.0.1", 11430, ssl_context=tls, timeout=12)
    assert imap.login(address, password)[0] == "OK"
    return imap

def read_limit(imap, limit_kib):
    typ, data = imap.getquotaroot("INBOX")
    assert typ == "OK" and re.search(r"STORAGE\s+\d+\s+" + str(limit_kib) + r"\b", repr(data)), data

def has_message(imap):
    assert imap.select("INBOX", readonly=True)[0] == "OK"
    typ, data = imap.search(None, "HEADER", "Subject", subject)
    assert typ == "OK"
    return len(data[0].split())

def deliver(address, allowed):
    with smtplib.LMTP("/run/sc-lmtp-pilot/lmtp", timeout=15) as lmtp:
        try:
            result = lmtp.sendmail("fixture-sender@fixture.example", [address], payload)
        except smtplib.SMTPDataError as error:
            if allowed or error.smtp_code not in (452, 552) or b"quota" not in error.smtp_error.lower():
                raise
        except smtplib.SMTPRecipientsRefused as error:
            code, reason = error.recipients.get(address, (0, b""))
            if allowed or code not in (452, 552) or b"quota" not in reason.lower():
                raise
        else:
            assert allowed and result == {}, "An over-quota recipient accepted a message"

change_limits("UPDATE mailboxes SET quota_mb=1 WHERE id=101; UPDATE mailboxes SET quota_mb=3 WHERE id=201;")
with client(alpha, secret_alpha) as imap:
    read_limit(imap, 1024)
    status, result = imap.append("INBOX", None, None, payload)
    assert status == "NO" and b"overquota" in b" ".join(result).lower(), "IMAP append did not enforce the mailbox quota"
    assert has_message(imap) == 0
print("SC_NATIVE_IMAP_QUOTA_DENY", flush=True)

deliver(alpha, False)
deliver(beta, True)
with client(alpha, secret_alpha) as imap:
    assert has_message(imap) == 0
with client(beta, secret_beta) as imap:
    read_limit(imap, 3072)
    assert has_message(imap) == 1
print("SC_NATIVE_LMTP_QUOTA_SEPARATE", flush=True)

change_limits("UPDATE mailboxes SET quota_mb=2 WHERE id=101")
deliver(alpha, True)
with client(alpha, secret_alpha) as imap:
    read_limit(imap, 2048)
    assert has_message(imap) == 1
with client(beta, secret_beta) as imap:
    read_limit(imap, 3072)
    assert has_message(imap) == 1
print("SC_NATIVE_MAIL_QUOTA_OK", flush=True)
