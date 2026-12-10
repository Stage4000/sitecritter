"""Optional single-mailbox IMAPS read in the dedicated no-NIC Dovecot fixture."""
import grp
import imaplib
import os
from pathlib import Path
import socket
import ssl
import subprocess
import tempfile

HOST='mail.customer-1.invalid'
LOOPBACK='127.0.0.1'
PORT=19993
UID=18881
GID=18881
NAME='sc_mail_read_fixture'
MARKER=b'Only the exact synthetic mailbox can read this message.'
ENV={'PATH':'/usr/sbin:/usr/bin','LANG':'C','LC_ALL':'C'}


def run(*args):
    return subprocess.run(args,check=True,capture_output=True,timeout=20,env=ENV).stdout


def remove_fixture_group():
    try:
        group=grp.getgrnam(NAME)
    except KeyError:
        # Ubuntu userdel can remove an empty same-name primary group itself.
        return
    if group.gr_gid!=GID or group.gr_mem:
        raise RuntimeError('Fixture group identity changed before cleanup')
    run('/usr/sbin/groupdel',NAME)


def imaps_options(cleanup, work, use_lmtp=False):
    run('/usr/sbin/groupadd','--gid',str(GID),NAME)
    cleanup.callback(remove_fixture_group)
    run('/usr/sbin/useradd','--uid',str(UID),'--gid',str(GID),'--no-create-home',
        '--shell','/usr/sbin/nologin','--system',NAME)
    cleanup.callback(run,'/usr/sbin/userdel',NAME)
    area=Path(cleanup.enter_context(tempfile.TemporaryDirectory(prefix='sc-mail-imaps-',dir='/var/lib')))
    area.chmod(0o755)
    home=area/'mailbox'
    home.mkdir(mode=0o750)
    os.chown(home,UID,GID)
    folders=[home/'Maildir']+[home/'Maildir'/x for x in ('cur','new','tmp')]
    for folder in folders:
        folder.mkdir(mode=0o750)
        os.chown(folder,UID,GID)
    sample=folders[2]/'1785000000.M1P1.private-lab'
    sample.write_bytes(b'From: fixture@example.invalid\r\nTo: inbox@customer-1.invalid\r\n'
                       b'Subject: Private mailbox fixture\r\n\r\n'+MARKER+b'\r\n')
    sample.chmod(0o640)
    os.chown(sample,UID,GID)

    cert=work/'tls-fixture.pem'
    key=work/'tls-fixture.key'
    run('/usr/bin/openssl','req','-x509','-newkey','rsa:2048','-nodes','-days','1',
        '-subj','/CN='+HOST,'-addext','subjectAltName=DNS:'+HOST,'-addext','extendedKeyUsage=serverAuth',
        '-keyout',str(key),'-out',str(cert))
    key.chmod(0o600)
    context=ssl.create_default_context(cafile=str(cert))
    context.minimum_version=ssl.TLSVersion.TLSv1_2
    assert context.check_hostname and context.verify_mode==ssl.CERT_REQUIRED
    config=f"""ssl_server_cert_file = {cert}
ssl_server_key_file = {key}
ssl_min_protocol = TLSv1.2
mail_path = {home}/Maildir
mail_driver = maildir
"""
    if use_lmtp:
        settings=work/'delivery-userdb.lua'
        settings.write_text(f'return {{uid="{UID}", gid="{GID}", home="{home}"}}\n')
        settings.chmod(0o644)
        config+=f"""userdb lua {{
  lua_file = {work}/auth.lua
  use_worker = yes
}}
"""
    else:
        config+=f"""userdb static {{
  fields {{
    uid = {UID}
    gid = {GID}
    home = {home}
  }}
}}
"""
    return config,context


class LoopbackImaps(imaplib.IMAP4_SSL):
    def _create_socket(self, timeout):
        if self.host != HOST or self.port != PORT:
            raise RuntimeError('Only the fixed isolated IMAPS service is allowed')
        plain=socket.create_connection((LOOPBACK,PORT),timeout)
        try:
            return self.ssl_context.wrap_socket(plain,server_hostname=HOST)
        except BaseException:
            plain.close()
            raise


def assert_mail_listeners(optional_imaps):
    rows=run('/usr/bin/ss','-H','-lnt').splitlines()
    if not optional_imaps:
        assert not rows
    else:
        assert len(rows)==1 and rows[0].split()[3]==b'127.0.0.1:19993', 'Unexpected listener in isolated fixture'


def prove_private_imaps(context, address, password, foreign, foreign_password, database_change):
    def denial(user,pw):
        with LoopbackImaps(HOST,PORT,ssl_context=context,timeout=6) as mail:
            try:
                mail.login(user,pw)
            except imaplib.IMAP4.error:
                return
        raise RuntimeError('The private IMAPS listener admitted an out-of-scope mailbox')
    with LoopbackImaps(HOST,PORT,ssl_context=context,timeout=6) as mail:
        assert mail.login(address,password)[0]=='OK'
        assert mail.select('INBOX',readonly=True)==('OK',[b'1'])
        status,mails=mail.fetch('1','(BODY.PEEK[])')
        assert status=='OK' and sum(isinstance(item,tuple) and MARKER in item[1] for item in mails)==1
    denial(foreign,foreign_password)
    database_change(True)
    try:
        denial(address,password)
    finally:
        database_change(False)
    with LoopbackImaps(HOST,PORT,ssl_context=context,timeout=6) as mail:
        assert mail.login(address,password)[0]=='OK'
    print('SC_REAL_DOVECOT_PRIVATE_CERTIFICATE_CHECKED_INBOX_READ_VERIFIED',flush=True)
