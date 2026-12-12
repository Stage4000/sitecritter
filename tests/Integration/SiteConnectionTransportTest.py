#!/usr/bin/env python3
"""Real production DNS child and cURL in a disposable user/net/mount namespace.

No external route, host resolver/CA/listener changes, policy overrides or target-port seams.
Run: python3 tests/Integration/SiteConnectionTransportTest.py
"""
import collections,gzip,http.server,json,os,socket,ssl,struct,subprocess,sys,tempfile,threading,time
from pathlib import Path

SOURCE=Path(__file__).resolve().parents[2]
ID='a'*32
PROOF='sitecritter-connection-v1\n'+'b'*64+'\n'
PUBLIC='93.184.216.34'
V6='2606:4700:4700::1111'

def run(*args):
    return subprocess.run(list(args),check=True,capture_output=True,text=True)

def name_bytes(name):
    return b''.join(bytes([len(part)])+part.encode('ascii') for part in name.split('.'))+b'\0'

class DNS:
    def __init__(self):
        self.sock=socket.socket(socket.AF_INET,socket.SOCK_DGRAM);self.sock.bind(('127.0.0.1',53));self.sock.settimeout(.1)
        self.counts=collections.Counter();self.stopping=False
        self.thread=threading.Thread(target=self.serve,daemon=True);self.thread.start()
    def serve(self):
        while not self.stopping:
            try: data,peer=self.sock.recvfrom(8192)
            except socket.timeout: continue
            except OSError: break
            offset=12;labels=[]
            while data[offset]:
                length=data[offset];offset+=1;labels.append(data[offset:offset+length].decode('ascii'));offset+=length
            offset+=1;kind,_=struct.unpack('!HH',data[offset:offset+4]);end=offset+4;host='.'.join(labels)
            self.counts[(host,kind)]+=1
            if host=='timeout.connection.invalid': continue
            answers=[];rcode=0
            if host=='error.connection.invalid': rcode=2
            elif host in ('cname.connection.invalid','loop.connection.invalid','loop2.connection.invalid'):
                target={'cname.connection.invalid':'origin.connection.invalid','loop.connection.invalid':'loop2.connection.invalid','loop2.connection.invalid':'loop.connection.invalid'}[host]
                if kind in (1,5,28): answers=[(5,name_bytes(target))]
            elif kind==1:
                addresses=[PUBLIC]
                if host=='private.connection.invalid': addresses=['127.0.0.1']
                elif host=='mixed.connection.invalid': addresses=[PUBLIC,'127.0.0.1']
                elif host=='metadata.connection.invalid': addresses=['168.63.129.16']
                elif host=='many.connection.invalid': addresses=['93.184.216.'+str(n) for n in range(1,10)]
                elif host in ('ipv6.connection.invalid','empty.connection.invalid'): addresses=[]
                elif host=='rebind.connection.invalid' and self.counts[(host,kind)]>1: addresses=['127.0.0.1']
                answers=[(1,socket.inet_pton(socket.AF_INET,ip)) for ip in addresses]
            elif kind==28 and host in ('ipv6.connection.invalid','dual.connection.invalid'): answers=[(28,socket.inet_pton(socket.AF_INET6,V6))]
            header=data[:2]+struct.pack('!HHHHH',0x8180|rcode,1,len(answers),0,0)
            payload=header+data[12:end]
            for rr,body in answers: payload+=b'\xc0\x0c'+struct.pack('!HHIH',rr,1,1,len(body))+body
            self.sock.sendto(payload,peer)
    def close(self):
        self.stopping=True;self.sock.close();self.thread.join(timeout=1)

REQUESTS=[]
class Handler(http.server.BaseHTTPRequestHandler):
    protocol_version='HTTP/1.1'
    def log_message(self,*args): pass
    def do_GET(self):
        host=self.headers.get('Host');REQUESTS.append({'host':host,'address':self.connection.getsockname()[0],'path':self.path,'cookie':self.headers.get('Cookie'),'auth':self.headers.get('Authorization'),'encoding':self.headers.get('Accept-Encoding')})
        body=PROOF.encode();status=200;headers={}
        if self.path!='/sitecritter-connection-'+ID+'.txt': status=404;body=b'wrong-path'
        elif host=='mismatch.connection.invalid': body=b'wrong-proof'
        elif host=='redirect.connection.invalid': status=302;headers['Location']='https://127.0.0.1/forbidden'
        elif host=='bodylimit.connection.invalid': body=b'x'*513
        elif host=='headerlimit.connection.invalid': headers['X-Limit']='x'*9000
        elif host=='gzip.connection.invalid': body=gzip.compress(body);headers['Content-Encoding']='gzip'
        self.send_response(status)
        for key,value in headers.items(): self.send_header(key,value)
        self.send_header('Content-Length',str(len(body)));self.end_headers()
        if host=='slow.connection.invalid': time.sleep(7)
        try:self.wfile.write(body)
        except (BrokenPipeError,ConnectionResetError,ssl.SSLError):pass
class Server(http.server.ThreadingHTTPServer):
    daemon_threads=True
class Server6(Server): address_family=socket.AF_INET6

def assert_no_external_route():
    assert {name for _, name in socket.if_nameindex()} == {'lo'}
    assert run('ip','route','show','default').stdout == ''
    assert run('ip','-6','route','show','default').stdout == ''

def assert_ci_namespace(parent_net, parent_mnt):
    assert os.readlink('/proc/self/ns/net') != parent_net
    assert os.readlink('/proc/self/ns/mnt') != parent_mnt
    assert_no_external_route()
    nameservers = [line.split() for line in Path('/etc/resolv.conf').read_text().splitlines()
                   if line.split()[:1] == ['nameserver']]
    assert nameservers == [['nameserver', '127.0.0.1']]

def fixture_tls_context(certificate, private_key):
    """Use an explicit protocol floor for the isolated HTTPS fixture."""
    context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
    context.minimum_version = ssl.TLSVersion.TLSv1_2
    context.load_cert_chain(certificate, private_key)
    return context


def inside(preconfigured=False):
    if not preconfigured:
        run('mount','--make-rprivate','/');run('ip','link','set','lo','up')
        run('ip','addr','add',PUBLIC+'/32','dev','lo');run('ip','-6','addr','add',V6+'/128','dev','lo')
    assert_no_external_route()
    with tempfile.TemporaryDirectory(prefix='sc-connection-transport-') as folder:
        folder=Path(folder);resolv=folder/'resolv.conf';resolv.write_text('nameserver 127.0.0.1\noptions timeout:5 attempts:1\n')
        if not preconfigured: run('mount','--bind',str(resolv),'/etc/resolv.conf')
        run('openssl','req','-x509','-newkey','rsa:2048','-nodes','-keyout',str(folder/'ca.key'),'-out',str(folder/'ca.crt'),'-days','1','-subj','/CN=SiteCritter disposable transport CA')
        run('openssl','req','-newkey','rsa:2048','-nodes','-keyout',str(folder/'server.key'),'-out',str(folder/'server.csr'),'-subj','/CN=fixture.connection.invalid')
        (folder/'extensions').write_text('subjectAltName=DNS:*.connection.invalid\nextendedKeyUsage=serverAuth\n')
        run('openssl','x509','-req','-in',str(folder/'server.csr'),'-CA',str(folder/'ca.crt'),'-CAkey',str(folder/'ca.key'),'-CAcreateserial','-out',str(folder/'server.crt'),'-days','1','-extfile',str(folder/'extensions'))
        context=fixture_tls_context(folder/'server.crt',folder/'server.key')
        servers=[];dns=DNS()
        for cls,address in ((Server,PUBLIC),(Server6,V6)):
            server=cls((address,443),Handler);server.socket=context.wrap_socket(server.socket,server_side=True);threading.Thread(target=server.serve_forever,daemon=True).start();servers.append(server)
        php=r'''require $argv[1].'/tests/bootstrap.php'; $https=new App\Services\SiteConnectionHttps($argv[3]==='default'?null:$argv[3]); $probe=new App\Services\SiteConnectionProbe(null,$https);echo json_encode($probe->observe($argv[2],str_repeat('a',32),"sitecritter-connection-v1\n".str_repeat('b',64)."\n"),JSON_THROW_ON_ERROR);'''
        cases=[]
        def observe(host,expected,ca=True):
            start=time.monotonic();before=len(REQUESTS)
            env={**os.environ,'HTTPS_PROXY':'http://127.0.0.1:18888','ALL_PROXY':'http://127.0.0.1:18888','NO_PROXY':''}
            response=subprocess.run(['/usr/bin/php','-r',php,str(SOURCE),host,str(folder/'ca.crt') if ca else 'default'],env=env,capture_output=True,text=True,timeout=11)
            assert response.returncode==0 and response.stderr=='',(host,response.stderr)
            result=json.loads(response.stdout)
            for part,reason in expected.items():assert result[part]['reason']==reason,(host,result)
            assert time.monotonic()-start<10.5
            cases.append({'hostname':host,'passed':True,'observation':result,'seconds':round(time.monotonic()-start,3)})
            return len(REQUESTS)-before,result
        try:
            for host in ('valid.connection.invalid','cname.connection.invalid','ipv6.connection.invalid'):
                hits,result=observe(host,{'dns':'public_addresses','tls':'verified','content':'matched'});assert hits==1 and result['httpStatus']==200
            hits,result=observe('dual.connection.invalid',{'dns':'public_addresses','tls':'verified','content':'matched'});assert hits==1 and result['addressCount']==2 and REQUESTS[-1]['address']==PUBLIC
            for host,reason in (('mismatch.connection.invalid','challenge_mismatch'),('redirect.connection.invalid','http_status'),('bodylimit.connection.invalid','response_limit'),('headerlimit.connection.invalid','response_limit'),('gzip.connection.invalid','challenge_mismatch')):
                hits,result=observe(host,{'tls':'verified','content':reason});assert hits==1
            hits,result=observe('badtls.other.invalid',{'tls':'tls_verification_failed','content':'tls_not_verified'});assert hits==0 and 'tlsExpiresAt' not in result
            hits,_=observe('untrusted.connection.invalid',{'tls':'tls_verification_failed'},False);assert hits==0
            for host,reason in (('private.connection.invalid','unsafe_address'),('mixed.connection.invalid','unsafe_address'),('metadata.connection.invalid','unsafe_address'),('many.connection.invalid','too_many_addresses'),('loop.connection.invalid','dns_error'),('empty.connection.invalid','no_addresses')):
                hits,_=observe(host,{'dns':reason,'tls':'dns_not_passed','content':'dns_not_passed'});assert hits==0
            hits,_=observe('timeout.connection.invalid',{'dns':'dns_timeout'});assert hits==0
            hits,_=observe('error.connection.invalid',{'dns':'dns_error'});assert hits==0
            hits,result=observe('rebind.connection.invalid',{'dns':'public_addresses','tls':'verified','content':'matched'});assert hits==1 and dns.counts[('rebind.connection.invalid',1)]==1
            hits,_=observe('slow.connection.invalid',{'tls':'https_timeout','content':'https_timeout'});assert hits==1
            assert all(row['path']=='/sitecritter-connection-'+ID+'.txt' and row['cookie'] is None and row['auth'] is None and row['encoding']=='identity' for row in REQUESTS)
            print(json.dumps({'passed':len(cases),'failed':0,'no_external_routes':True,'real_os_dns_child':True,'real_tls443_v4_v6':True,'private_CA_only':True,'environment_proxy_ignored':True,'rebinding_second_DNS_not_used':True,'cases':cases},indent=2))
        finally:
            dns.close()
            for server in servers:server.shutdown();server.server_close()
            if not preconfigured: run('umount','/etc/resolv.conf')

if __name__=='__main__':
    if sys.argv[1:]==['--inside']:inside()
    elif len(sys.argv) == 4 and sys.argv[1] == '--ci-namespace':
        assert_ci_namespace(*sys.argv[2:]); inside(preconfigured=True)
    else:
        process=subprocess.run(['unshare','--user','--map-root-user','--net','--mount','--fork',sys.executable,str(Path(__file__).resolve()),'--inside'],text=True,capture_output=True,timeout=90)
        sys.stdout.write(process.stdout);sys.stderr.write(process.stderr);sys.exit(process.returncode)
