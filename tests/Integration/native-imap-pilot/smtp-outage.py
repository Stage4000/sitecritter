from email.message import EmailMessage
import imaplib
import os
import secrets
import smtplib
import ssl
import subprocess
import time

host = "127.0.0.1"
tls = ssl.create_default_context(cafile="/run/sc-mail-guest/cert.pem")
sender = "test@beta.example"
recipient = "test@alpha.example"
beta = os.environ["SC_SECOND"]
alpha = os.environ["SC_ROTATED"]
subject = "sc-smtp-recovered-" + secrets.token_hex(8)

def queue_empty():
    return not subprocess.check_output(["postqueue", "-j"], timeout=5).strip()

def connect():
    smtp = smtplib.SMTP(host, 11587, timeout=12)
    try:
        smtp.ehlo()
        smtp.starttls(context=tls)
        smtp.ehlo()
        assert smtp.login(sender, beta)[0] == 235
        return smtp
    except BaseException:
        smtp.close()
        raise

deadline = time.monotonic() + 10
while not queue_empty():
    if time.monotonic() >= deadline:
        raise AssertionError("Previous successful fixture messages did not leave the queue")
    time.sleep(.3)

with connect() as smtp:
    assert smtp.mail(sender)[0] == 250
    subprocess.run(["systemctl", "stop", "mariadb.service"], check=True, timeout=20)
    try:
        code, _ = smtp.rcpt(recipient)
        assert 400 <= code < 500, f"Database outage did not produce temporary SMTP refusal: {code}"
        assert queue_empty(), "An SMTP queue entry appeared without a successful recipient or DATA"
        print("SC_SMTP_DB_OUTAGE_TEMPFAIL_NO_QUEUE", flush=True)
    finally:
        subprocess.run(["systemctl", "start", "mariadb.service"], check=True, timeout=45)

m = EmailMessage()
m["From"] = sender
m["To"] = recipient
m["Subject"] = subject
m.set_content("Synthetic SMTP delivery after fixture database recovery.")
deadline = time.monotonic() + 35
while True:
    try:
        with connect() as smtp:
            result = smtp.send_message(m, from_addr=sender, to_addrs=[recipient])
            assert result == {}
        break
    except (smtplib.SMTPAuthenticationError, smtplib.SMTPRecipientsRefused) as error:
        if isinstance(error, smtplib.SMTPAuthenticationError):
            temporary = 400 <= error.smtp_code < 500
        else:
            temporary = all(400 <= status < 500 for status, _ in error.recipients.values())
        if not temporary or time.monotonic() >= deadline:
            raise
        time.sleep(.5)

deadline = time.monotonic() + 25
while True:
    with imaplib.IMAP4_SSL(host, 11430, ssl_context=tls, timeout=8) as imap:
        assert imap.login(recipient, alpha)[0] == "OK"
        assert imap.select("INBOX", readonly=True)[0] == "OK"
        status, data = imap.search(None, "HEADER", "Subject", subject)
        assert status == "OK"
        if data[0].strip():
            assert len(data[0].split()) == 1
            break
    if time.monotonic() >= deadline:
        raise AssertionError("SMTP did not recover end to end after the fixture database restarted")
    time.sleep(.4)
print("SC_SMTP_DB_RECOVERY_DELIVERY_OK", flush=True)
