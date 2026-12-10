"""Disposable Ubuntu 26.04 fixture: Apache TLS, tenant PHP/SQL and live hold.

Run only inside a fresh, intentionally named no-NIC VM. The PHP/SQL I/O and
loopback HTTPS are real; readiness records and request authority are synthetic.
This does not commission, activate, or attest a real hosting profile.
"""
from contextlib import ExitStack
from dataclasses import replace
import hashlib
import http.client
import json
import os
from pathlib import Path
import shutil
import socket
import ssl
import subprocess
import sys
import tempfile
import threading
import time

EXPECTED_HOST = 'sc-native-tls-fpm-proof'
ROOT = Path(__file__).resolve().parents[2]
ENV = {'PATH': '/usr/sbin:/usr/bin', 'LANG': 'C', 'LC_ALL': 'C'}


def isolated():
    if (not __debug__ or sys.platform != 'linux' or os.geteuid() != 0
            or os.environ.get('SITECRITTER_NATIVE_TLS_REHEARSAL') != '1'
            or os.environ.get('SITECRITTER_TENANT_SQL_DISPOSABLE') != '1'
            or socket.gethostname() != EXPECTED_HOST or sorted(os.listdir('/sys/class/net')) != ['lo']
            or not any(line == 'VERSION_ID="26.04"' for line in Path('/usr/lib/os-release').read_text().splitlines())
            or os.path.lexists('/etc/sitecritter/native.accepted.json')):
        raise RuntimeError('Explicit offline disposable Ubuntu 26.04 fixture required')
    mounts = subprocess.run(['/usr/bin/findmnt','-rn','-t','9p,virtiofs,nfs,nfs4,cifs'],
                            env=ENV,capture_output=True,timeout=5)
    if mounts.returncode not in (0,1) or mounts.stdout or mounts.stderr:
        raise RuntimeError('Shared mounts are not permitted in the fixture')


sys.dont_write_bytecode=True
sys.path.insert(0,str(ROOT/'tests/Integration'))
import TenantSqlSocketAcceptance as sql
import NativeAdmissionTest as fixture_module
from fpm_lifecycle import DatabaseProfile, RESOLUTE_RUNTIME, fpm_text, unit_text
import frontend_listener_observation as listener_observation

HOST='site.customer-1.invalid'
PANEL='panel.control.invalid'
BASIC_MODULES=('mpm_event','authz_core','authn_core','dir','proxy','proxy_fcgi','authnz_fcgi','setenvif','ssl')
A=fixture_module.a

def sha(data):
    return hashlib.sha256(data).hexdigest()

class PrivateAuthorizer:
    def __init__(self, engine, ports):
        self.engine=engine
        self.ports=ports
        self.socket=socket.socket()
        self.socket.bind(('127.0.0.1',0))
        self.port=self.socket.getsockname()[1]
        self.socket.listen(8)
        self.socket.settimeout(.15)
        self.stop=threading.Event()
        self.calls=0
        self.fail=None
        self.thread=threading.Thread(target=self.serve)
        self.thread.start()
    def serve(self):
        try:
            while not self.stop.is_set():
                try:
                    peer,_=self.socket.accept()
                except TimeoutError:
                    continue
                self.calls+=1
                A.serve_fastcgi(peer,self.engine,tuple(self.ports),private_protocols=self.ports)
        except Exception as error:
            self.fail=error
    def close(self):
        self.stop.set()
        self.thread.join(6)
        self.socket.close()
        assert not self.thread.is_alive() and self.fail is None,self.fail

def request(port, path, host=HOST, *, context=None, address='127.0.0.1'):
    # All traffic stays on the isolated guest's loopback. TLS verification
    # uses the intended hostname for SNI and certificate validation.
    with socket.create_connection((address,port),timeout=4) as tcp:
        with (context.wrap_socket(tcp,server_hostname=host) if context else tcp) as stream:
            stream.sendall(f'GET {path} HTTP/1.1\r\nHost: {host}\r\nConnection: close\r\n\r\n'.encode())
            response=http.client.HTTPResponse(stream)
            response.begin()
            return response.status,response.read(65536)

def wait_until(fn):
    for _ in range(80):
        if fn(): return
        time.sleep(.10)
    raise RuntimeError('fixture listener not ready')

def proof(targets, _):
    orig, neighbor=targets
    def file_sha(path):return sha(Path(path).read_bytes())
    dbprofile=DatabaseProfile(*(file_sha(path) for path in (
        '/usr/lib/php/20250925/mysqlnd.so','/usr/lib/php/20250925/pdo.so',
        '/usr/lib/php/20250925/pdo_mysql.so',sql.relay.PROXY)))
    target=replace(orig,database=dbprofile,runtime_abi=RESOLUTE_RUNTIME)
    account,schema=sql.account_and_schema(target)
    base=Path(target.runtime.base)
    public,data=base/'public',base/'data'
    with ExitStack() as cleanup, tempfile.TemporaryDirectory(prefix='sc-https-native-',dir='/var/tmp') as area:
        dns = None
        if os.environ.get('SITECRITTER_NATIVE_JOINED_DNS_REHEARSAL') == '1':
            from NativePrivateDnsAddress import private_dns
            dns = cleanup.enter_context(private_dns(HOST))
        work=Path(area)
        work.chmod(0o755)
        for folder in (public,data,data/'tmp',data/'sessions'):
            folder.mkdir(mode=0o750)
            if folder in (public,data): cleanup.callback(shutil.rmtree,folder)
            os.chown(folder,target.uid,target.frontend_gid if folder==public else target.gid)
        (public/'style.txt').write_text('fixed-file\n')
        (public/'probe.php').write_text('''<?php
        header('Content-Type: text/plain');
        foreach (['REMOTE_USER','AUTH_TYPE','FCGI_APACHE_ROLE','SITECRITTER_SERVICE_ID','SITECRITTER_CUSTOMER_ID','SITECRITTER_FRONTEND_GENERATION'] as $key) {
            if (isset($_SERVER[$key])) { http_response_code(500); exit('Internal fixture metadata exposed'); }
        }
        $pdo = new PDO('mysql:unix_socket=/run/sitecritter-sql/mariadb.sock;dbname='.'''+repr(schema)+''','''+repr(account)+''','',
                       [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $stmt=$pdo->prepare('INSERT INTO marker(value) VALUES (?)');
        $stmt->execute(['route-fixture-visit']);
        echo PHP_SAPI.':'.$pdo->query("SELECT COUNT(*) FROM marker WHERE value='route-fixture-visit'")->fetchColumn();
        ''')
        for item in public.iterdir():os.chown(item,target.uid,target.frontend_gid);item.chmod(0o640)
        for path,mode in (('/etc/sitecritter',0o755),('/etc/sitecritter/fpm',0o755),
                          ('/run/sitecritter-fpm',0o755),('/var/log/sitecritter',0o755),
                          ('/var/log/sitecritter/fpm',0o755)):
            node=Path(path)
            assert not node.is_symlink()
            if not node.exists():
                node.mkdir(mode=mode)
                cleanup.callback(shutil.rmtree,node)
        for path,content in ((target.config,fpm_text(target)),(target.fragment,unit_text(target))):
            node=Path(path)
            with node.open('xb') as stream:stream.write(content)
            cleanup.callback(node.unlink)
        sql.run('/usr/bin/systemctl','daemon-reload')
        sql.run('/usr/bin/systemctl','start',target.unit)
        cleanup.callback(sql.run,'/usr/bin/systemctl','stop',target.unit)
        wait_until(lambda:Path(target.socket).is_socket())
        socket_info=Path(target.socket).stat()
        assert socket_info.st_uid==target.frontend_uid and socket_info.st_mode&0o777==0o600
        config_code=r"""
        require 'tests/bootstrap.php';
        $t=App\Hosting\RuntimeTarget::fromService(['id'=>(int)$argv[1],'customer_id'=>(int)$argv[2],
            'service_type'=>'website_hosting'],$argv[3]);
        echo (new App\Hosting\ApacheAdmissionConfig())->render($t,[[
            'service_id'=>$t->serviceId,'customer_id'=>$t->customerId,'domain_name'=>$argv[4],
            'is_primary'=>1,'status'=>'dns_ready']],$argv[5],'active',true);
        """
        rendered=sql.run('/usr/bin/php','-r',config_code,str(target.service_id),str(target.customer_id),
                         str(base.parent),HOST,PANEL).stdout
        assert rendered.count('<VirtualHost *:80>')==1 and target.socket in rendered
        fixture=fixture_module.AdmissionTest();fixture.setUp()
        fixture.target.update(service_id=target.service_id,customer_id=target.customer_id,
                              target_fingerprint=target.runtime.fingerprint,generation=7,
                              hosts_sha256=sha(A.canonical([HOST])))
        fixture.evidence=A.lease_evidence(fixture.target,fixture_module.BOOT,fixture.clock.now,fixture.clock.now,True)
        fixture.engine.frontend=fixture_module.gate(fixture.target,HOST,fixture.clock)
        def authority(req):
            if req['host']!=HOST or req['service_id']!=target.service_id or req['customer_id']!=target.customer_id:
                raise A.Denied('fixture authority mismatch')
            return dict(fixture.target,host=HOST)
        fixture.authority.current.side_effect=authority
        hp,sp=18759,18760
        auth=PrivateAuthorizer(fixture.engine,{str(hp):'http',str(sp):'https','80':'http','443':'https'})
        cleanup.callback(auth.close)
        rendered=rendered.replace('fcgi://127.0.0.1:991/',f'fcgi://127.0.0.1:{auth.port}/')
        rendered=rendered.replace(f'SITECRITTER_CUSTOMER_ID={target.customer_id}\n',
                                  f'SITECRITTER_CUSTOMER_ID={target.customer_id} SITECRITTER_FRONTEND_GENERATION=7\n')
        headers,body=rendered.split('<VirtualHost *:80>',1)
        cert,key=work/'fixture.crt',work/'fixture.key'
        ca,cakey,csr,altnames=work/'ca.crt',work/'ca.key',work/'fixture.csr',work/'extensions.cnf'
        sql.run('/usr/bin/openssl','req','-x509','-newkey','rsa:2048','-nodes','-days','1',
                '-subj','/CN=Offline fixture root','-addext','basicConstraints=critical,CA:TRUE',
                '-addext','keyUsage=critical,keyCertSign,cRLSign','-addext','subjectKeyIdentifier=hash',
                '-keyout',str(cakey),'-out',str(ca))
        sql.run('/usr/bin/openssl','req','-new','-newkey','rsa:2048','-nodes',
                '-subj',f'/CN={HOST}','-keyout',str(key),'-out',str(csr))
        altnames.write_text(f'basicConstraints=critical,CA:FALSE\nsubjectAltName=DNS:{HOST}\nextendedKeyUsage=serverAuth\nkeyUsage=critical,digitalSignature,keyEncipherment\nsubjectKeyIdentifier=hash\nauthorityKeyIdentifier=keyid,issuer\n')
        sql.run('/usr/bin/openssl','x509','-req','-in',str(csr),'-CA',str(ca),'-CAkey',str(cakey),
                '-CAcreateserial','-days','1','-extfile',str(altnames),'-out',str(cert))
        sql.run('/usr/bin/openssl','verify','-x509_strict','-purpose','sslserver','-verify_hostname',HOST,
                '-CAfile',str(ca),str(cert))
        ssl_context=ssl.create_default_context(cafile=str(ca))
        ssl_context.minimum_version = ssl.TLSVersion.TLSv1_2
        assert ssl_context.check_hostname and ssl_context.verify_mode==ssl.CERT_REQUIRED
        assert ssl_context.minimum_version == ssl.TLSVersion.TLSv1_2
        cfg=work/'apache.conf'
        prefix=(f'ServerRoot "/etc/apache2"\nDefaultRuntimeDir "{work}"\nPidFile "{work}/http.pid"\n'
                f'ErrorLog "{work}/apache.log"\nServerName {PANEL}\nListen 127.0.0.1:{hp}\nListen 127.0.0.1:{sp}\n'
                'User www-data\nGroup www-data\nTimeout 3\nProxyFCGIBackendType GENERIC\n')
        pos=prefix.index('ProxyFCGIBackendType')
        mod=''.join(f'LoadModule {m}_module "/usr/lib/apache2/modules/mod_{m}.so"\n' for m in BASIC_MODULES)
        tls=f'\nSSLEngine on\nSSLCertificateFile "{cert}"\nSSLCertificateKeyFile "{key}"\n'
        cfg.write_text(prefix[:pos]+mod+prefix[pos:]+headers+f'<VirtualHost 127.0.0.1:{hp}>'+body+
                       f'<VirtualHost 127.0.0.1:{sp}>'+tls+body)
        sql.run('/usr/sbin/apache2','-t','-f',str(cfg))
        with (work/'start.log').open('wb') as logs:
            apache=subprocess.Popen(['/usr/sbin/apache2','-DFOREGROUND','-f',str(cfg)],stdout=logs,stderr=logs,env=sql.ENV)
            try:
                def live():
                    if apache.poll() is not None: raise RuntimeError((work/'apache.log').read_text()[-4000:])
                    try:
                        with socket.create_connection(('127.0.0.1',hp),timeout=.2):return True
                    except OSError:return False
                wait_until(live)
                with listener_observation.LinuxProc().open(apache.pid) as process:
                    info=process.process()
                assert info.pid==apache.pid and info.namespace_inode>0
                address = dns() if dns else '127.0.0.1'
                first=request(hp,'/style.txt',address=address)
                assert first==(200,b'fixed-file\n'),(first,(work/'apache.log').read_text()[-4000:])
                good=request(sp,'/probe.php',context=ssl_context,address=address)
                assert good==(200,b'fpm-fcgi:1'),(good,(work/'apache.log').read_text()[-4000:])
                assert request(hp,'/probe.php',address=address)==(200,b'fpm-fcgi:2')
                tested_before=auth.calls
                fixture.evidence['held']=True
                held_address = dns() if dns else address
                assert held_address == address
                for port,tlscontext in ((hp,None),(sp,ssl_context)):
                    for path in ('/style.txt','/probe.php'):
                        status,_=request(port,path,context=tlscontext,address=held_address)
                        assert status==403,(port,path,status)
                assert auth.calls>tested_before
                assert sql.backend(f"SELECT COUNT(*) FROM {schema}.marker WHERE value='route-fixture-visit'").stdout.strip()=='2'
                _,ns=sql.account_and_schema(neighbor)
                assert sql.backend(f"SELECT COUNT(*) FROM {ns}.marker WHERE value='route-fixture-visit'").stdout.strip()=='0'
                print('SC_REAL_TLS_APACHE_FPM_MARIADB_AND_LIVE_HOLD_VERIFIED',flush=True)
                if dns:
                    print('SC_REAL_PRIVATE_DNS_HTTPS_AND_LIVE_HOLD_VERIFIED',flush=True)
            finally:
                apache.terminate()
                try:apache.wait(5)
                except subprocess.TimeoutExpired:apache.kill();apache.wait(3)

def main():
    isolated()
    os.chdir(ROOT)
    sql.main(rehearse_php=proof)


if __name__ == '__main__':
    main()
