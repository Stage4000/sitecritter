import imaplib
import os
import secrets
import smtplib
import ssl
import time
from email.message import EmailMessage

host = "127.0.0.1"
port = 11587
alpha = "test@alpha.example"
beta = "test@beta.example"
tls = ssl.create_default_context(cafile="/run/sc-mail-guest/cert.pem")
alpha_secret, beta_secret = os.environ["SC_ROTATED"], os.environ["SC_SECOND"]

def connect():
    conn = smtplib.SMTP(host, port, timeout=10)
    assert conn.ehlo()[0] == 250
    assert not conn.has_extn("auth"), "AUTH must not be advertised before TLS"
    conn.starttls(context=tls)
    assert conn.ehlo()[0] == 250 and conn.has_extn("auth")
    return conn

def refused(code, message):
    assert 500 <= code < 600, message

with connect() as conn:
    sender, recipient = conn.mail(alpha)
    if sender < 500:
        refused(conn.rcpt(beta)[0], "Unauthenticated submission was accepted")
    else:
        refused(sender, "Unauthenticated submission was accepted")
print("SC_SMTP_REQUIRES_AUTH", flush=True)

with connect() as conn:
    try:
        conn.login(alpha, beta_secret)
    except smtplib.SMTPAuthenticationError as error:
        refused(error.smtp_code, "Wrong password returned a non-permanent result")
    else:
        raise AssertionError("Another mailbox's password was accepted")
print("SC_SMTP_WRONG_PASSWORD_DENIED", flush=True)

with connect() as conn:
    assert conn.login(alpha, alpha_secret)[0] == 235
    spoof_code = conn.mail(beta)[0]
    if spoof_code < 500:
        refused(conn.rcpt(alpha)[0], "Spoofed authenticated sender was accepted")
    else:
        refused(spoof_code, "Spoofed authenticated sender was accepted")
    conn.rset()
    assert conn.mail(alpha)[0] == 250
    refused(conn.rcpt("sink@outside.example")[0], "The fixture permitted external relay")
    conn.rset()
    message = EmailMessage()
    subject = "sc-smtp-fixture-" + secrets.token_hex(10)
    message["Subject"] = subject
    message["From"] = alpha
    message["To"] = beta
    message.set_content("Sent from the isolated authenticated SMTP fixture.")
    assert conn.send_message(message, from_addr=alpha, to_addrs=[beta]) == {}
print("SC_SMTP_LOCAL_RECIPIENT_ONLY", flush=True)

deadline = time.monotonic() + 25
while True:
    with imaplib.IMAP4_SSL(host, 11430, ssl_context=tls, timeout=8) as inbox:
        assert inbox.login(beta, beta_secret)[0] == "OK"
        assert inbox.select("INBOX", readonly=True)[0] == "OK"
        status, payload = inbox.search(None, "HEADER", "Subject", subject)
        assert status == "OK" and len(payload[0].split()) <= 1
        if payload[0].strip():
            status, result = inbox.fetch(payload[0].split()[0], "(BODY.PEEK[TEXT])")
            assert status == "OK" and b"Sent from the isolated authenticated SMTP fixture." in result[0][1]
            break
    if time.monotonic() >= deadline:
        raise AssertionError("Postfix accepted a message but the recipient did not receive it")
    time.sleep(0.5)
print("SC_SMTP_TLS_AUTH_LOCAL_DELIVERY_OK", flush=True)
