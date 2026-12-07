from email.message import EmailMessage
import imaplib
import os
import secrets
import smtplib
import ssl
import subprocess
import time

host = "127.0.0.1"
alias = "alias@alpha.example"
alpha = "test@alpha.example"
beta = "test@beta.example"
alpha_password, beta_password = os.environ["SC_ROTATED"], os.environ["SC_SECOND"]
tls = ssl.create_default_context(cafile="/run/sc-mail-guest/cert.pem")
subject = "sc-dynamic-recipient-" + secrets.token_hex(8)

def change(statement):
    subprocess.run(["mariadb", "--protocol=socket", "sc_imap_fixture"], input=statement,
                   text=True, check=True, stdout=subprocess.DEVNULL)

def client():
    smtp = smtplib.SMTP(host, 11587, timeout=12)
    smtp.ehlo()
    smtp.starttls(context=tls)
    smtp.ehlo()
    assert smtp.login(beta, beta_password)[0] == 235
    return smtp

def recipient(address, accepted):
    with client() as smtp:
        assert smtp.mail(beta)[0] == 250
        status, _ = smtp.rcpt(address)
        if accepted:
            assert status == 250
        else:
            assert status in (550, 551, 553, 554), f"Unauthorized SMTP recipient not permanently rejected: {status}"

def search(mailbox, password):
    with imaplib.IMAP4_SSL(host, 11430, ssl_context=tls, timeout=8) as imap:
        assert imap.login(mailbox, password)[0] == "OK"
        assert imap.select("INBOX", readonly=True)[0] == "OK"
        status, data = imap.search(None, "HEADER", "Subject", subject)
        assert status == "OK"
        return len(data[0].split())

recipient(alias, False)
change("UPDATE mail_forwarders SET status='active' WHERE source_address='alias@alpha.example'")
recipient(alias, True)
with client() as smtp:
    m = EmailMessage()
    m["To"] = alias
    m["From"] = beta
    m["Subject"] = subject
    m.set_content("Actual current-alias submission fixture.")
    assert smtp.send_message(m, from_addr=beta, to_addrs=[alias]) == {}
deadline = time.monotonic() + 25
while search(alpha, alpha_password) != 1:
    if time.monotonic() >= deadline:
        raise AssertionError("Accepted alias was not delivered to the current canonical inbox")
    time.sleep(0.5)
assert search(beta, beta_password) == 0

change("UPDATE mailboxes SET service_hold=1 WHERE id=101")
recipient(alias, False)
recipient(alpha, False)
change("UPDATE mailboxes SET service_hold=0 WHERE id=101")
recipient(alias, True)
change("UPDATE mail_forwarders SET domain_id=2001 WHERE source_address='alias@alpha.example'")
recipient(alias, False)
change("UPDATE mail_forwarders SET domain_id=1001,status='paused' WHERE source_address='alias@alpha.example'")
recipient(alias, False)
assert search(alpha, alpha_password) == 1
assert search(beta, beta_password) == 0
print("SC_SMTP_CURRENT_RECIPIENT_AUTHORITY_OK", flush=True)
