from email.message import EmailMessage
import imaplib
import os
import secrets
import smtplib
import ssl
import subprocess

socket = "/run/sc-lmtp-pilot/lmtp"
tls = ssl.create_default_context(cafile="/run/sc-mail-guest/cert.pem")
alpha = "test@alpha.example"
beta = "test@beta.example"
alpha_password = os.environ["SC_ROTATED"]
beta_password = os.environ["SC_SECOND"]
token = secrets.token_hex(8)

def deliver(address, subject, allowed):
    msg = EmailMessage()
    msg["From"] = "fixture-sender@fixture.example"
    msg["To"] = address
    msg["Subject"] = subject
    msg.set_content("Synthetic local delivery body: " + subject)
    with smtplib.LMTP(socket, timeout=12) as smtp:
        try:
            result = smtp.send_message(msg, from_addr="fixture-sender@fixture.example", to_addrs=[address])
        except smtplib.SMTPRecipientsRefused as error:
            if allowed or error.recipients.get(address, (0, b""))[0] != 550:
                raise AssertionError("Wrong LMTP refusal result") from error
        else:
            if not allowed or result:
                raise AssertionError("Wrong LMTP delivery result")
    print(f"SC_LMTP_{'DELIVERY' if allowed else 'DENY'} {address}", flush=True)

def count(address, password, subject):
    with imaplib.IMAP4_SSL("127.0.0.1", 11430, ssl_context=tls, timeout=10) as imap:
        assert imap.login(address, password)[0] == "OK"
        assert imap.select("INBOX", readonly=True)[0] == "OK"
        result, payload = imap.search(None, "HEADER", "Subject", subject)
        assert result == "OK"
        return len(payload[0].split())

def sql(statement):
    subprocess.run(["mariadb", "--protocol=socket", "sc_imap_fixture"], input=statement,
                   text=True, check=True, stdout=subprocess.DEVNULL)

alpha_message = "sc-alpha-" + token
beta_message = "sc-beta-" + token
blocked_message = "sc-blocked-" + token
deliver(alpha, alpha_message, True)
deliver(beta, beta_message, True)
assert count(alpha, alpha_password, alpha_message) == 1
assert count(beta, beta_password, beta_message) == 1
assert count(alpha, alpha_password, beta_message) == 0
assert count(beta, beta_password, alpha_message) == 0

deliver("missing@alpha.example", blocked_message, False)
deliver("alias@alpha.example", blocked_message, False)
deliver("test+detail@alpha.example", blocked_message, False)
sql("UPDATE mailboxes SET service_hold=1 WHERE id=101")
deliver(alpha, blocked_message, False)
sql("UPDATE mailboxes SET service_hold=0 WHERE id=101")
sql("UPDATE domains SET service_id=21 WHERE id=1001")
deliver(alpha, blocked_message, False)
sql("UPDATE domains SET service_id=11 WHERE id=1001")
assert count(alpha, alpha_password, blocked_message) == 0
assert count(beta, beta_password, blocked_message) == 0
deliver(alpha, "sc-resumed-" + token, True)
assert count(alpha, alpha_password, "sc-resumed-" + token) == 1
print("SC_NATIVE_LOCAL_DELIVERY_OK", flush=True)
