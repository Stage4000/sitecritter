"""Dovecot auth socket + PHP session authority in a no-NIC synthetic guest only."""
import base64
from contextlib import ExitStack
import json
import os
from pathlib import Path
import pwd
import secrets
import shutil
import socket
import struct
import subprocess
import sys
import threading
import time

ROOT = Path(__file__).resolve().parents[2]
RUNDIR = Path('/run/sitecritter-mail-auth-rehearsal')
DB = 'sitecritter_dovecot_auth_fixture'
SQL_SOCKET = '/run/mysqld/mysqld.sock'
READER = 'sc_dovecot_auth_fixture'
DELIVERY_READER = 'sc_dovecot_delivery_fixture'
ADDRESS = 'inbox@customer-1.invalid'
FOREIGN = 'other@customer-2.invalid'
PATH = '/usr/sbin:/usr/bin'
ENV = {'PATH':PATH,'LANG':'C','LC_ALL':'C'}


def run(argv, data=None, timeout=30, **options):
    return subprocess.run(argv, input=data, capture_output=True, check=True,
                          timeout=timeout, env=ENV, **options).stdout


def isolated():
    if (not __debug__ or sys.platform != 'linux' or os.geteuid() != 0
            or socket.gethostname() != 'sc-native-dovecot-auth-proof'
            or os.environ.get('SITECRITTER_NATIVE_DOVECOT_AUTH_REHEARSAL') != '1'
            or sorted(os.listdir('/sys/class/net')) != ['lo']
            or 'VERSION_ID="26.04"' not in Path('/usr/lib/os-release').read_text().splitlines()
            or os.path.lexists('/etc/sitecritter/native.accepted.json')):
        raise RuntimeError('Explicit offline disposable Ubuntu 26.04 guest required')
    mounts = subprocess.run(['/usr/bin/findmnt','-rn','-t','9p,virtiofs,nfs,nfs4,cifs'],
                            env=ENV,capture_output=True,timeout=5)
    if mounts.returncode not in (0,1) or mounts.stdout or mounts.stderr:
        raise RuntimeError('Shared mounts are refused')
    if any(run(['/usr/sbin/ip',family,'route','show','default']) for family in ('-4','-6')):
        raise RuntimeError('A default network route is forbidden')


def sql(statement, db=None, timeout=30):
    args = ['/usr/bin/mariadb','--no-defaults','--protocol=socket','--socket='+SQL_SOCKET,'--user=root',
            '--batch','--skip-column-names']
    if db: args.append(db)
    return run(args,statement.encode(),timeout=timeout)


def hash_password(password):
    output = run(['/usr/bin/php','-r','echo password_hash(stream_get_contents(STDIN), PASSWORD_DEFAULT);'],
                 password.encode()).decode()
    if not output.isascii() or not output.startswith('$') or any(c in output for c in "'\\\n\r"):
        raise RuntimeError('Fixture hash has unexpected format')
    return output


def seed(cleanup, reader_password, original, foreign, delivery_password=None):
    sql('CREATE DATABASE '+DB)
    cleanup.callback(sql,'DROP DATABASE '+DB)
    sql('\n\n'.join(migration.read_text() for migration in sorted((ROOT/'migrations').glob('*.sql'))),DB,timeout=120)
    # Every record and filesystem marker is synthetic; no domain is queried externally.
    sql(f"""
INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES
(1,'Synthetic one','one@example.invalid',NOW(),NOW()),(2,'Synthetic two','two@example.invalid',NOW(),NOW());
INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES
(1,'Synthetic hosting','website_hosting',NOW(),NOW()),(2,'Synthetic mail','email_service',NOW(),NOW());
INSERT INTO plans(id,product_id,name,price_monthly,currency,created_at,updated_at) VALUES
(1,1,'Site',10,'USD',NOW(),NOW()),(2,2,'Mail',2,'USD',NOW(),NOW());
INSERT INTO services(id,customer_id,plan_id,parent_service_id,name,service_type,status,billing_status,created_at,updated_at) VALUES
(11,1,1,NULL,'Owner web','website_hosting','active','current',NOW(),NOW()),
(12,1,2,11,'Owner inbox','email_service','active','current',NOW(),NOW()),
(21,2,1,NULL,'Neighbor web','website_hosting','active','current',NOW(),NOW()),
(22,2,2,21,'Neighbor inbox','email_service','active','current',NOW(),NOW());
INSERT INTO domains(id,customer_id,service_id,domain_name,status,created_at,updated_at) VALUES
(11,1,11,'customer-1.invalid','dns_ready',NOW(),NOW()),(21,2,21,'customer-2.invalid','dns_ready',NOW(),NOW());
INSERT INTO mailboxes(id,service_id,domain_id,local_part,email_address,password_hash,quota_mb,status,mailbox_path,provisioned_at,created_at,updated_at) VALUES
(11,12,11,'inbox','{ADDRESS}','{hash_password(original)}',64,'active','/synthetic/owner/Maildir',NOW(),NOW(),NOW()),
(21,22,21,'other','{FOREIGN}','{hash_password(foreign)}',64,'active','/synthetic/neighbor/Maildir',NOW(),NOW(),NOW());
""",DB)
    sql(f"CREATE USER '{READER}'@'localhost' IDENTIFIED BY '{reader_password}'")
    cleanup.callback(sql,f"DROP USER '{READER}'@'localhost'")
    grants()
    if delivery_password is not None:
        sql(f"CREATE USER '{DELIVERY_READER}'@'localhost' IDENTIFIED BY '{delivery_password}'")
        cleanup.callback(sql,f"DROP USER '{DELIVERY_READER}'@'localhost'")
        grants(delivery=True)


def grants(delivery=False):
    # Column-level reader for the exact production lookup only.
    for table, fields in (
        ('customers','id,status'),
        ('services','id,parent_service_id,customer_id,service_type,status,parent_hold_service_id,suspension_reason'),
        ('domains','id,service_id,customer_id,domain_name,status'),
        ('mailboxes','id,email_address,local_part,quota_mb,password_hash,service_id,domain_id,status,service_hold,provisioned_at,mailbox_path'),
    ):
        username=DELIVERY_READER if delivery else READER
        sql(f"GRANT SELECT ({fields.replace('password_hash,','') if delivery else fields}) ON {DB}.{table} TO '{username}'@'localhost'")


class Authority:
    def __init__(self, auth, reader_password, delivery_password):
        self.worker = auth
        self.account = pwd.getpwnam('nobody')
        self.reader_password = reader_password
        self.delivery_password = delivery_password
        self.socket = socket.socket(socket.AF_UNIX,socket.SOCK_STREAM)
        self.socket_path = RUNDIR/'authority.sock'
        self.socket.bind(str(self.socket_path))
        os.chown(self.socket_path,0,auth.pw_gid)
        self.socket_path.chmod(0o660)
        self.socket.listen(8)
        self.socket.settimeout(.2)
        self.stop = threading.Event()
        self.calls = []
        self.thread = threading.Thread(target=self.serve)
        self.thread.start()

    def serve(self):
        while not self.stop.is_set():
            try:
                peer,_ = self.socket.accept()
            except TimeoutError:
                continue
            with peer:
                peer.settimeout(5)
                try:
                    _,uid,_ = struct.unpack('3i',peer.getsockopt(socket.SOL_SOCKET,socket.SO_PEERCRED,12))
                    if uid != self.worker.pw_uid:
                        peer.sendall(b'T')
                        continue
                    with peer.makefile('rb') as stream:
                        opcode = stream.readline(3)
                        address_size = stream.readline(6)
                        password_size = stream.readline(6)
                        if not all(line.endswith(b'\n') and line[:-1].isdigit() for line in (address_size,password_size)):
                            peer.sendall(b'T')
                            continue
                        a, p = int(address_size), int(password_size)
                        delivery=opcode==b'R\n'
                        if (not 1 <= a <= 254
                                or (delivery and (p != 0 or self.delivery_password is None))
                                or (not delivery and (opcode != b'A\n' or not 1 <= p <= 4096))):
                            peer.sendall(b'T')
                            continue
                        address, password = stream.read(a), stream.read(p)
                    if len(address) != a or len(password) != p:
                        peer.sendall(b'T')
                        continue
                    request = address+b'\n' if delivery else json.dumps({'address':address.decode(),'password':password.decode()}).encode()
                    runner = ['bin/mailbox-recipient-plan.php','1','12'] if delivery else ['bin/mailbox-auth-plan.php','1','12','--session']
                    username = DELIVERY_READER if delivery else READER
                    secret = self.delivery_password if delivery else self.reader_password
                    proof = subprocess.run(['/usr/bin/php',str(ROOT/runner[0]),*runner[1:]],
                            input=request,capture_output=True,timeout=4,
                            user=self.account.pw_uid,group=self.account.pw_gid,extra_groups=[],
                            env=ENV|{'SITECRITTER_PRIVATE_MAIL_PILOT':'1',
                            'SITECRITTER_PILOT_MAIL_DSN':f'mysql:unix_socket={SQL_SOCKET};dbname={DB};charset=utf8mb4',
                            'SITECRITTER_PILOT_MAIL_DB_USER':username,'SITECRITTER_PILOT_MAIL_DB_PASSWORD':secret})
                    if proof.returncode == 0 and proof.stdout:
                        result = json.loads(proof.stdout)
                        if delivery:
                            allowed={'eligible':True,'relativeMaildir':'service-12/domains/customer-1.invalid/mailboxes/inbox/Maildir','quotaMb':64}
                            answer=b'A' if result==allowed else (b'D' if result=={'eligible':False} else b'T')
                        elif result == {'authenticated':False}:
                            answer=b'D'
                        elif result == {'authenticated':True,'session':{'recipient':ADDRESS,
                              'relativeMaildir':'service-12/domains/customer-1.invalid/mailboxes/inbox/Maildir','quotaMb':64}}:
                            answer=b'A'
                        else:
                            answer=b'T'
                    else:
                        answer=b'T'
                    self.calls.append(answer)
                    peer.sendall(answer)
                except (OSError,ValueError,subprocess.TimeoutExpired):
                    try:
                        peer.sendall(b'T')
                    except OSError:
                        pass

    def close(self):
        self.stop.set()
        self.thread.join(timeout=7)
        self.socket.close()
        assert not self.thread.is_alive()


def auth_result(path,address,password):
    token=base64.b64encode(b'\x00'+address.encode()+b'\x00'+password.encode())
    with socket.socket(socket.AF_UNIX,socket.SOCK_STREAM) as s:
        s.settimeout(8)
        s.connect(str(path))
        s.sendall(f'VERSION\t1\t2\nCPID\t{os.getpid()}\n'.encode())
        with s.makefile('rb') as stream:
            lines=[]
            for _ in range(20):
                line=stream.readline(4097)
                if line==b'DONE\n': break
                if not line or len(line)>4096: raise RuntimeError('Invalid auth handshake')
                lines.append(line)
            else:
                raise RuntimeError('No complete auth handshake')
            assert any(line.startswith(b'VERSION\t1\t') for line in lines)
            assert any(line.startswith(b'MECH\tPLAIN\t') for line in lines)
            s.sendall(b'AUTH\t1\tPLAIN\tservice=imap\tsecured\tresp='+token+b'\n')
            result=stream.readline(4097)
    fields=result.rstrip(b'\n').split(b'\t')
    if len(fields)<2 or fields[1]!=b'1': raise RuntimeError('Unexpected auth protocol result')
    return fields


def stop(proc):
    if proc.poll() is None:
        proc.terminate()
    try:
        proc.wait(5)
    except subprocess.TimeoutExpired:
        proc.kill()
        proc.wait(3)


def main():
    isolated()
    assert not run(['/usr/bin/ss','-H','-lnt'])
    assert run(['/usr/sbin/dovecot','--version']).startswith(b'2.4.2')
    assert sql("SHOW DATABASES LIKE '"+DB+"'")==b''
    auth=pwd.getpwnam('dovecot')
    original,foreign,rotated,reader_password=[secrets.token_hex(20) for _ in range(4)]
    with ExitStack() as cleanup:
        use_imaps=os.environ.get('SITECRITTER_NATIVE_DOVECOT_IMAPS_REHEARSAL')=='1'
        use_lmtp=os.environ.get('SITECRITTER_NATIVE_DOVECOT_LMTP_REHEARSAL')=='1'
        if use_lmtp and not use_imaps:
            raise RuntimeError('The local delivery proof requires the private IMAPS reader')
        delivery_password=secrets.token_hex(20) if use_lmtp else None
        RUNDIR.mkdir(mode=0o750)
        cleanup.callback(shutil.rmtree,RUNDIR)
        os.chown(RUNDIR,0,auth.pw_gid)
        state=RUNDIR/'state'
        state.mkdir(mode=0o755)
        seed(cleanup,reader_password,original,foreign,delivery_password)
        authority=Authority(auth,reader_password,delivery_password)
        cleanup.callback(authority.close)
        plugin=RUNDIR/'auth.lua'
        plugin.write_bytes(Path(__file__).with_name('NativeMailboxDovecotAuth.lua').read_bytes())
        plugin.chmod(0o644)
        additional=''
        if use_imaps:
            from NativeMailboxPrivateImaps import imaps_options
            additional,context=imaps_options(cleanup,RUNDIR,use_lmtp)
        config=RUNDIR/'dovecot.conf'
        config.write_text(f"""dovecot_config_version = 2.4.0
dovecot_storage_version = 2.4.0
base_dir = {state}
state_dir = {state}
protocols = {'imap lmtp' if use_lmtp else 'imap'}
listen = 127.0.0.1
ssl = {"required" if use_imaps else "no"}
auth_mechanisms = plain
auth_cache_size = 0
auth_failure_delay = 0
log_path = {RUNDIR}/dovecot.log
service imap-login {{
  inet_listener imap {{
    port = 0
  }}
  inet_listener imaps {{
    port = {19993 if use_imaps else 0}
    ssl = yes
  }}
}}
service auth {{
  unix_listener auth-client {{
    mode = 0600
    user = root
    group = root
  }}
}}
service auth-worker {{
  user = dovecot
}}
passdb lua {{
  lua_file = {plugin}
  use_worker = yes
}}
""")
        if use_imaps:
            with config.open('a') as stream:
                stream.write(additional)
                if use_lmtp:
                    stream.write('''service lmtp {
  unix_listener sc-lmtp {
    mode = 0600
    user = root
    group = root
  }
}
''')
        # The optional IMAPS listener is private loopback. SMTP is never enabled.
        run(['/usr/bin/doveconf','-c',str(config),'-n'])
        proc=subprocess.Popen(['/usr/sbin/dovecot','-F','-c',str(config)],env=ENV,
                              stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
        cleanup.callback(stop,proc)
        auth_socket=state/'auth-client'
        for _ in range(60):
            if proc.poll() is not None: raise RuntimeError('Private Dovecot failed to start')
            if auth_socket.is_socket(): break
            time.sleep(.1)
        else:
            raise RuntimeError('No local auth listener')
        if use_imaps:
            from NativeMailboxPrivateImaps import assert_mail_listeners, prove_private_imaps
            assert_mail_listeners(True)
        else:
            assert not run(['/usr/bin/ss','-H','-lnt'])

        def expect(address,password,wanted):
            previous=len(authority.calls)
            result=auth_result(auth_socket,address,password)
            assert len(authority.calls)==previous+1, 'A current PHP decision is required for each request'
            assert authority.calls[-1]==wanted
            assert result[0]==(b'OK' if wanted==b'A' else b'FAIL'), 'Daemon disagreed with mailbox authority'
            if wanted==b'T':
                assert b'code=temp_fail' in result, 'Unavailable authority was not retryable'

        expect(ADDRESS,original,b'A')
        expect(ADDRESS,foreign,b'D')
        expect(FOREIGN,foreign,b'D')
        sql('UPDATE mailboxes SET service_hold=1 WHERE id=11',DB)
        expect(ADDRESS,original,b'D')
        sql('UPDATE mailboxes SET service_hold=0 WHERE id=11',DB)
        expect(ADDRESS,original,b'A')
        for block,release in (
            ("UPDATE services SET suspension_reason='synthetic site hold' WHERE id=11","UPDATE services SET suspension_reason=NULL WHERE id=11"),
            ("UPDATE services SET suspension_reason='synthetic mail hold' WHERE id=12","UPDATE services SET suspension_reason=NULL WHERE id=12"),
            ("UPDATE customers SET status='inactive' WHERE id=1","UPDATE customers SET status='active' WHERE id=1"),
        ):
            sql(block,DB)
            expect(ADDRESS,original,b'D')
            sql(release,DB)
            expect(ADDRESS,original,b'A')
        sql(f"UPDATE mailboxes SET password_hash='{hash_password(rotated)}' WHERE id=11",DB)
        expect(ADDRESS,original,b'D')
        expect(ADDRESS,rotated,b'A')
        sql(f"REVOKE SELECT (password_hash) ON {DB}.mailboxes FROM '{READER}'@'localhost'")
        expect(ADDRESS,rotated,b'T')
        grants()
        expect(ADDRESS,rotated,b'A')
        if use_imaps:
            prove_private_imaps(context,ADDRESS,rotated,FOREIGN,foreign,
                lambda held: sql(f'UPDATE mailboxes SET service_hold={int(held)} WHERE id=11',DB))
            if use_lmtp:
                from NativeMailboxPrivateLmtp import prove_private_lmtp
                def delivery_grant(enabled):
                    if enabled:
                        grants(delivery=True)
                    else:
                        sql(f"REVOKE SELECT (status) ON {DB}.mailboxes FROM '{DELIVERY_READER}'@'localhost'")
                prove_private_lmtp(state/'sc-lmtp',ADDRESS,rotated,FOREIGN,context,
                    lambda held: sql(f'UPDATE mailboxes SET service_hold={int(held)} WHERE id=11',DB),delivery_grant)
            assert_mail_listeners(True)
        else:
            assert not run(['/usr/bin/ss','-H','-lnt'])
    assert not run(['/usr/bin/ss','-H','-lnt'])
    print('SC_REAL_DOVECOT_FRESH_OWNED_MAILBOX_AUTH_VERIFIED',flush=True)


if __name__ == '__main__':
    main()
