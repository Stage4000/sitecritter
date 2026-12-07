from __future__ import annotations

import email
import hashlib
import imaplib
import os
from pathlib import Path
import re
import shutil
import ssl
import subprocess
import time
from email.message import EmailMessage
from email.policy import default

ALPHA = "test@alpha.example"
BETA = "test@beta.example"
COPY = "restore-test@alpha.example"
BASE = Path("/var/lib/sc-mail-pilot")
SOURCE = BASE / "mail/service-12/domains/alpha.example/mailboxes/test"
DEST = SOURCE.with_name("restore-test")
PROOF = BASE / "recovery-proof"
SNAPSHOT = PROOF / "snapshot"
MUTATED = PROOF / "changed"
MESSAGE_ID = "<sc-native-mail-recovery@fixture.example>"
FILE = b"\x00SiteCritter isolated attachment\xff\n"
PIN = hashlib.sha256(FILE).hexdigest()
UID = GID = 41999
TLS = ssl.create_default_context(cafile="/run/sc-mail-guest/cert.pem")

def require(value, description):
    if not value:
        raise AssertionError(description)

def open_inbox():
    return imaplib.IMAP4_SSL("127.0.0.1", 11430, ssl_context=TLS, timeout=10)

def denied(user, password):
    with open_inbox() as conn:
        try:
            conn.login(user, password)
        except imaplib.IMAP4.error:
            return
        raise AssertionError("Unexpected native IMAP admission")

def message_snapshot(conn, folder):
    require(conn.select(folder, readonly=True)[0] == "OK", "Cannot select synthetic recovery folder")
    code, ids = conn.uid("SEARCH", None, "HEADER", "Message-ID", MESSAGE_ID)
    require(code == "OK" and len(ids[0].split()) == 1, "Expected exactly one recovery marker")
    code, payload = conn.uid("FETCH", ids[0], "(FLAGS BODY.PEEK[])")
    require(code == "OK", "Could not retrieve recovered bytes")
    records = [item for item in payload if isinstance(item, tuple)]
    require(len(records) == 1, "Unexpected recovery response")
    state, raw = records[0]
    flags = set(imaplib.ParseFlags(state)) - {b"\\Recent"}
    require({b"\\Flagged", b"\\Seen", b"ScRecoveryLabel"} <= flags, "Flagged/seen state or the test label was not retained")
    parsed = email.message_from_bytes(raw, policy=default)
    parts = list(parsed.iter_attachments())
    require(len(parts) == 1 and parts[0].get_filename() == "isolated-recovery.bin", "Recovered attachment metadata changed")
    require(hashlib.sha256(parts[0].get_payload(decode=True)).hexdigest() == PIN, "Recovered attachment bytes changed")
    return flags, raw

def tree_manifest(root):
    files = {}
    for file in sorted(root.rglob("*")):
        if file.is_symlink() or (not file.is_file() and not file.is_dir()):
            raise AssertionError("Unsafe fixture snapshot entry")
        if file.is_file():
            files[str(file.relative_to(root))] = hashlib.sha256(file.read_bytes()).hexdigest()
    return files

def restore_if_matching(source, dest, expected):
    if not expected or tree_manifest(source) != expected:
        return False
    require(not dest.exists(), "Restore target must be brand new")
    shutil.copytree(source, dest)
    require(tree_manifest(dest) == expected, "Restore copy differs from its capture")
    for path in [dest, *dest.rglob("*")]:
        path.chmod(0o700 if path.is_dir() else 0o600)
        os.chown(path, UID, GID)
    return True

require(not PROOF.exists() and not DEST.exists() and SOURCE.is_dir(), "Expected untouched disposable recovery paths")
PROOF.mkdir(mode=0o710)
os.chown(PROOF, 0, GID)
# The guest sets umask 077. Permit only the runtime group to traverse the parent.
PROOF.chmod(0o710)
SNAPSHOT.mkdir(mode=0o700)
os.chown(SNAPSHOT, UID, GID)
source_pass, beta_pass, copy_pass = (os.environ[key] for key in ("SC_ROTATED", "SC_SECOND", "SC_RESTORE"))

payload = EmailMessage()
payload["Subject"] = "SiteCritter native recovery proof"
payload["Message-ID"] = MESSAGE_ID
payload["From"] = "fixture@alpha.example"
payload.set_content("Only the isolated recovery inbox should restore this payload.")
payload.add_attachment(FILE, maintype="application", subtype="octet-stream", filename="isolated-recovery.bin")

with open_inbox() as native:
    native.login(ALPHA, source_pass)
    code, listing = native.list()
    require(code == "OK", "Cannot determine native folder hierarchy")
    separators = {m.group(1).decode() for row in listing if isinstance(row, bytes)
                  if (m := re.match(rb'\([^)]*\) "([./])" ', row))}
    require(len(separators) == 1, "Unexpected native folder namespace")
    folder = "RecoveryProof" + separators.pop() + "Nested"
    require(native.create("RecoveryProof")[0] == "OK", "Unable to create synthetic parent folder")
    require(native.create(folder)[0] == "OK", "Unable to create synthetic nested folder")
    require(native.append(folder, "(\\Seen \\Flagged ScRecoveryLabel)", None, payload.as_bytes(policy=email.policy.SMTP))[0] == "OK",
            "Failed to append test bytes through native IMAP")
    original = message_snapshot(native, folder)

start = time.monotonic()
# Fixed disposable paths only. This is a one-way native Maildir copy, never a sync back into the source.
subprocess.run(["doveadm", "-c", "/run/sc-mail-guest/dovecot.conf", "-o", "mail_home=" + str(SOURCE),
                "backup", "--no-userdb-lookup", "-l", "5", "maildir:" + str(SNAPSHOT / "Maildir")],
               check=True, timeout=30)
capture_seconds = time.monotonic() - start
require(any(":2," in f.name for f in SNAPSHOT.rglob("*") if f.is_file()), "Native Maildir flag-bearing file not captured")
source_state = tree_manifest(SNAPSHOT)
shutil.copytree(SNAPSHOT, MUTATED)
changed = sorted(path for path in MUTATED.rglob("*") if path.is_file())[0]
changed.write_bytes(changed.read_bytes() + b"invalid fixture mutation")
require(not restore_if_matching(MUTATED, DEST, source_state) and not DEST.exists(), "Invalid capture was not refused before the target existed")
start = time.monotonic()
require(restore_if_matching(SNAPSHOT, DEST, source_state), "Valid native copy was rejected")
restoration_seconds = time.monotonic() - start

digest = subprocess.check_output(["php", "-r", 'echo password_hash(getenv("SC_RESTORE"), PASSWORD_DEFAULT);'], text=True)
require(re.fullmatch(r"\$2y\$\d{2}\$[./a-zA-Z0-9]{53}", digest), "Invalid disposable password digest")
subprocess.run(["mariadb", "--protocol=socket", "sc_imap_fixture"], check=True, text=True, input=f"""
INSERT INTO mailboxes(id,service_id,domain_id,local_part,email_address,password_hash,status,mailbox_path,provisioned_at,created_at,updated_at)
VALUES (190,12,1001,'restore-test','restore-test@alpha.example','{digest}','active',
        '/var/lib/sc-mail-pilot/mail/service-12/domains/alpha.example/mailboxes/restore-test',NOW(),NOW(),NOW());
""")
start = time.monotonic()
with open_inbox() as copy:
    copy.login(COPY, copy_pass)
    restored_flags, restored_message = message_snapshot(copy, folder)
    original_flags, original_message = original
    require(restored_message == original_message, "Restored complete message bytes differ")
    # Packaged dsync can recompute only this built-in MIME indicator when it
    # writes a known attachment. No other lost or added flag is tolerated.
    require(restored_flags == original_flags or restored_flags == original_flags | {b"$HasAttachment"},
            "Restored user flags or keywords differ")
with open_inbox() as source:
    source.login(ALPHA, source_pass)
    require(message_snapshot(source, folder) == original, "Copy or restore changed the original source message")
with open_inbox() as beta:
    beta.login(BETA, beta_pass)
    code, listing = beta.list()
    require(code == "OK" and all(b"RecoveryProof" not in row for row in listing if isinstance(row, bytes)),
            "Adjacent tenant unexpectedly sees recovered folder")
denied(COPY, source_pass)
denied(COPY, beta_pass)
verify_seconds = time.monotonic() - start
print(f"SC_NATIVE_MAIL_RESTORE_TIMING capture_s={capture_seconds:.3f} restore_s={restoration_seconds:.3f} verify_s={verify_seconds:.3f}", flush=True)
print("SC_NATIVE_MAIL_RECOVERY_OK", flush=True)
