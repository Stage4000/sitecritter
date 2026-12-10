from contextlib import ExitStack
import imaplib
import os
import re
import ssl
import subprocess
import sys
import time

def sql(statement):
    subprocess.run(["mariadb", "--protocol=socket", "sc_imap_fixture"], input=statement, text=True, check=True, stdout=subprocess.DEVNULL)

alpha = "test@alpha.example"
beta = "test@beta.example"
first, second, rotated = (os.environ[key] for key in ("SC_FIRST", "SC_SECOND", "SC_ROTATED"))

context = ssl.create_default_context(cafile="/run/sc-mail-guest/cert.pem")

def connect_login(user, password, expected, folder=None, temporary=False):
    # This packaged MySQL pool can retry an unavailable primary for 60 seconds.
    # Apply the longer deadline only to that case and still require a real
    # temporary error from the server; a connection/read timeout is a failure.
    timeout = 85 if temporary else 10
    with imaplib.IMAP4_SSL("127.0.0.1", 11430, ssl_context=context, timeout=timeout) as mail:
        try:
            result, _ = mail.login(user, password)
            authenticated = result == "OK"
        except imaplib.IMAP4.error as error:
            authenticated = False
            message = str(error).upper()
            is_temporary = "[UNAVAILABLE]" in message or "TEMPORARY AUTHENTICATION FAILURE" in message
            if temporary != is_temporary:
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

def application_action(action):
    subprocess.run(["php", "mail/application-fixture.php", action], check=True)

def expect_disconnected(mail):
    try:
        mail.noop()
    except imaplib.IMAP4.abort as error:
        reply = str(error).upper()
        # imaplib strips the BYE prefix from its exception. Check that the
        # server actually sent BYE (Dovecot uses "Server shutting down.")
        # or that the connection delivered a clean EOF, never just timing out.
        if mail.untagged_responses.get("BYE") or ('EOF' in reply and 'TIMEOUT' not in reply):
            return
        raise
    raise AssertionError("The exact old session still accepted an IMAP command")


def exercise_session_revocation(action, next_password):
    # These are already authenticated sockets, not just fresh login attempts.
    # The privileged call is fixture-owned: exact prior generation, local
    # config and socket, isolated guest only. Never pass wildcard user masks.
    with ExitStack() as sessions:
        def open_inbox(user, password):
            mail = imaplib.IMAP4_SSL("127.0.0.1", 11430, ssl_context=context, timeout=5)
            sessions.callback(mail.shutdown)
            assert mail.login(user, password)[0] == "OK"
            assert mail.select("INBOX", readonly=True) == ("OK", [b"1"])
            return mail

        neighbor = open_inbox(beta, second)
        old = [open_inbox(alpha, first), open_inbox(alpha, first)]
        def generation():
            return subprocess.run(
                ["mariadb", "--protocol=socket", "-N", "sc_imap_fixture"],
                input="SELECT fixture_imap_generation FROM mailboxes WHERE id=101 AND service_id=12 AND email_address='test@alpha.example'",
                text=True, check=True, capture_output=True, timeout=6).stdout.strip()

        before = generation()
        assert re.fullmatch(r"[1-9][0-9]{0,5}", before)
        application_action(action)
        assert int(generation()) == int(before) + 1
        connect_login(alpha, first, False)
        fresh = open_inbox(alpha, next_password) if next_password else None
        # The application changes authority for new authentication. Session
        # revocation is a separate operator action in this guest.
        assert all(mail.noop()[0] == "OK" for mail in old)
        label = "scmail-101-" + before
        command = ["doveadm", "-c", "/run/sc-mail-guest/dovecot.conf"]
        socket = "/run/sc-mail-pilot/anvil"
        inventory = subprocess.run(command + ["-f", "tab", "who", "-a", socket, "-1"],
                                   capture_output=True, text=True, check=True, timeout=6).stdout.splitlines()
        assert inventory, "No session inventory from the fixture anvil"
        fields = inventory[0].split("\t")
        tracked = [field for field in ("session_label", "user_session_label") if field in fields]
        assert len(tracked) == 1, f"No exact alternate field in fixture inventory: {fields}"
        field = tracked[0]
        index = fields.index(field)
        rows = [line.split("\t") for line in inventory[1:]]
        assert sum(len(row) > index and row[index] == label for row in rows) == 2, "Old generation not tracked exactly twice"

        def kick_old_generation():
            subprocess.run(command + ["kick", "-a", socket, "-f", field, label],
                           stdout=subprocess.DEVNULL, check=True, timeout=6)

        kick_old_generation()
        # Dovecot sends its disconnect asynchronously. Wait only briefly for
        # the actual protocol result, never treat a transport timeout as proof.
        for mail in old:
            limit = time.monotonic() + 4
            while True:
                try:
                    expect_disconnected(mail)
                    break
                except AssertionError:
                    if time.monotonic() >= limit:
                        raise
                    time.sleep(0.05)
        kick_old_generation()  # A delayed/repeated job cannot disconnect a newly authenticated user.
        if fresh:
            outcome, data = fresh.fetch("1", "(BODY.PEEK[HEADER.FIELDS (SUBJECT)])")
            assert outcome == "OK" and b"Subject: Alpha fixture" in data[0][1]
        outcome, data = neighbor.fetch("1", "(BODY.PEEK[HEADER.FIELDS (SUBJECT)])")
        assert outcome == "OK" and b"Subject: Beta fixture" in data[0][1]
        if next_password:
            connect_login(alpha, next_password, True, "Alpha fixture")
        connect_login(beta, second, True, "Beta fixture")


arguments = sys.argv[1:]
if arguments not in ([], ["--before-outage"], ["--outage-only"]):
    raise SystemExit("expected no option, --before-outage, or --outage-only")
if arguments != ["--outage-only"]:
    connect_login(alpha, first, True, "Alpha fixture")
    connect_login(beta, second, True, "Beta fixture")
    connect_login(beta, first, False)
    connect_login("alias@alpha.example", first, False)
    application_action("foreign")
    connect_login(alpha, first, True, "Alpha fixture")
    application_action("suspend")
    connect_login(alpha, first, False)
    connect_login(beta, second, True, "Beta fixture")
    application_action("activate")
    connect_login(alpha, first, True, "Alpha fixture")
    exercise_session_revocation("hold", None)
    print("SC_NATIVE_IMAP_HOLD_SESSIONS_DISCONNECTED", flush=True)
    application_action("release")
    connect_login(alpha, first, True, "Alpha fixture")
    connect_login("paused@alpha.example", first, False)
    connect_login("legacy@alpha.example", first, False)
    sql("UPDATE services SET status='suspended' WHERE id=11")
    connect_login(alpha, first, False)
    sql("UPDATE services SET status='active' WHERE id=11")
    sql("UPDATE domains SET service_id=21 WHERE id=1001")
    connect_login(alpha, first, False)
    connect_login(beta, second, True, "Beta fixture")
    sql("UPDATE domains SET service_id=11 WHERE id=1001")
    exercise_session_revocation("rotate", rotated)
    print("SC_NATIVE_IMAP_ROTATED_SESSIONS_DISCONNECTED", flush=True)
    application_action("evidence")
    print("SC_APPLICATION_MAILBOX_LIFECYCLE_OK", flush=True)
if arguments != ["--before-outage"]:
    subprocess.run(["systemctl", "stop", "mariadb.service"], check=True)
    connect_login(alpha, rotated, False, temporary=True)
    print("SC_IMAP_DB_OUTAGE_TEMPFAIL", flush=True)
    print("SC_IMAP_PRIVATE_PILOT_OK", flush=True)
