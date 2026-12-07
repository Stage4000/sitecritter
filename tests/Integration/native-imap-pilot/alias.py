from email.message import EmailMessage
import imaplib
import os
import secrets
import smtplib
import ssl
import subprocess

alpha = "test@alpha.example"
beta = "test@beta.example"
alias = "alias@alpha.example"
tls = ssl.create_default_context(cafile="/run/sc-mail-guest/cert.pem")
secret_alpha = os.environ["SC_ROTATED"]
secret_beta = os.environ["SC_SECOND"]
token = secrets.token_hex(8)

def sql(statement):
    subprocess.run(["mariadb", "--protocol=socket", "sc_imap_fixture"], input=statement,
                   text=True, check=True, stdout=subprocess.DEVNULL)

def deliver(address, marker, allowed):
    msg = EmailMessage()
    msg["From"] = "fixture-sender@fixture.example"
    msg["To"] = address
    msg["Subject"] = marker + "-" + token
    msg.set_content("Synthetic local alias delivery.")
    with smtplib.LMTP("/run/sc-lmtp-pilot/lmtp", timeout=12) as lmtp:
        try:
            result = lmtp.send_message(msg, from_addr="fixture-sender@fixture.example", to_addrs=[address])
        except smtplib.SMTPRecipientsRefused as error:
            if allowed or error.recipients.get(address, (0, b""))[0] != 550:
                raise
        else:
            assert allowed and not result, "Unexpected delivery or partial refusal"

def hits(address, password, marker):
    with imaplib.IMAP4_SSL("127.0.0.1", 11430, ssl_context=tls, timeout=10) as imap:
        assert imap.login(address, password)[0] == "OK"
        assert imap.select("INBOX", readonly=True)[0] == "OK"
        status, messages = imap.search(None, "HEADER", "Subject", marker + "-" + token)
        assert status == "OK"
        return len(messages[0].split())

sql("UPDATE mail_forwarders SET status='active' WHERE source_address='alias@alpha.example'")
sql("""INSERT INTO mail_forwarders(service_id,domain_id,source_address,destination_address,status,created_at,updated_at) VALUES
(12,1001,'chain@alpha.example','alias@alpha.example','active',NOW(),NOW()),
(12,1001,'outside@alpha.example','outside@external.example','active',NOW(),NOW()),
(12,1001,'foreign@alpha.example','test@beta.example','active',NOW(),NOW()),
(12,1001,'cyclea@alpha.example','cycleb@alpha.example','active',NOW(),NOW()),
(12,1001,'cycleb@alpha.example','cyclea@alpha.example','active',NOW(),NOW())""")
deliver(alias, "local-alias", True)
assert hits(alpha, secret_alpha, "local-alias") == 1
assert hits(beta, secret_beta, "local-alias") == 0
with imaplib.IMAP4_SSL("127.0.0.1", 11430, ssl_context=tls, timeout=10) as imap:
    try:
        imap.login(alias, secret_alpha)
    except imaplib.IMAP4.error as error:
        assert "AUTHENTICATIONFAILED" in str(error).upper()
    else:
        raise AssertionError("An alias accepted an inbox password")
print("SC_NATIVE_ALIAS_TARGET_ONLY", flush=True)

for blocked in ["chain@alpha.example","outside@alpha.example","foreign@alpha.example","cyclea@alpha.example"]:
    deliver(blocked, "blocked-alias", False)
sql("UPDATE mailboxes SET service_hold=1 WHERE id=101")
deliver(alias, "blocked-alias", False)
sql("UPDATE mailboxes SET service_hold=0 WHERE id=101")
sql("UPDATE mail_forwarders SET domain_id=2001 WHERE source_address='alias@alpha.example'")
deliver(alias, "blocked-alias", False)
sql("UPDATE mail_forwarders SET domain_id=1001 WHERE source_address='alias@alpha.example'")
sql("INSERT INTO mail_forwarders(service_id,domain_id,source_address,destination_address,status,created_at,updated_at) VALUES (12,1001,'test@alpha.example','test@beta.example','active',NOW(),NOW())")
deliver(alpha, "direct-inbox", True)
assert hits(alpha, secret_alpha, "direct-inbox") == 1
assert hits(beta, secret_beta, "direct-inbox") == 0
assert hits(alpha, secret_alpha, "blocked-alias") == 0
assert hits(beta, secret_beta, "blocked-alias") == 0
print("SC_NATIVE_LOCAL_ALIAS_OK", flush=True)
