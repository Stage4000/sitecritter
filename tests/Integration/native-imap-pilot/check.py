import imaplib
import os
import ssl
import subprocess

def sql(statement):
    subprocess.run(["mariadb", "--protocol=socket", "sc_imap_fixture"], input=statement, text=True, check=True, stdout=subprocess.DEVNULL)

alpha = "test@alpha.example"
beta = "test@beta.example"
first, second, rotated = (os.environ[key] for key in ("SC_FIRST", "SC_SECOND", "SC_ROTATED"))

context = ssl.create_default_context(cafile="/run/sc-mail-guest/cert.pem")

def connect_login(user, password, expected, folder=None, temporary=False):
    with imaplib.IMAP4_SSL("127.0.0.1", 11430, ssl_context=context, timeout=10) as mail:
        try:
            result, _ = mail.login(user, password)
            authenticated = result == "OK"
        except imaplib.IMAP4.error as error:
            authenticated = False
            if temporary != ("UNAVAILABLE" in str(error).upper()):
                raise AssertionError("Wrong temporary versus ordinary IMAP error category") from error
        if authenticated != expected:
            raise AssertionError("Unexpected IMAP login decision")
        if folder:
            if mail.select("INBOX", readonly=True) != ("OK", [b"1"]):
                raise AssertionError("Unexpected mailbox selection")
            result, payload = mail.fetch("1", "(BODY.PEEK[HEADER.FIELDS (SUBJECT)])")
            if result != "OK" or ("Subject: " + folder).encode() not in payload[0][1]:
                raise AssertionError("Selected the wrong tenant's mailbox")
    print(f"SC_IMAP_{'ALLOW' if expected else 'DENY'} {user}", flush=True)

connect_login(alpha, first, True, "Alpha fixture")
connect_login(beta, second, True, "Beta fixture")
connect_login(beta, first, False)
connect_login("alias@alpha.example", first, False)
sql("UPDATE mailboxes SET service_hold=1 WHERE id=101")
connect_login(alpha, first, False)
connect_login(beta, second, True, "Beta fixture")
sql("UPDATE mailboxes SET service_hold=0 WHERE id=101")
connect_login(alpha, first, True, "Alpha fixture")
sql("UPDATE services SET status='suspended' WHERE id=11")
connect_login(alpha, first, False)
sql("UPDATE services SET status='active' WHERE id=11")
sql("UPDATE domains SET service_id=21 WHERE id=1001")
connect_login(alpha, first, False)
connect_login(beta, second, True, "Beta fixture")
sql("UPDATE domains SET service_id=11 WHERE id=1001")
digest = subprocess.check_output(["php", "-r", 'echo password_hash(getenv("SC_ROTATED"), PASSWORD_DEFAULT);']).decode()
assert len(digest) == 60 and digest.startswith("$2y$")
sql(f"UPDATE mailboxes SET password_hash='{digest}' WHERE id=101")
connect_login(alpha, first, False)
connect_login(alpha, rotated, True, "Alpha fixture")
subprocess.run(["systemctl", "stop", "mariadb.service"], check=True)
connect_login(alpha, rotated, False, temporary=True)
print("SC_IMAP_PRIVATE_PILOT_OK", flush=True)
