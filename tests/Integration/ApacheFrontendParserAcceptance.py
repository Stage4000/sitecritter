"""Real installed Apache parser/rootless HTTP against complete denied candidates.

No package installation, system config/services, real PHP, SQL, TLS or host proof.
Only owned temporary trees, loopback ephemeral ports and synthetic FastCGI canaries.
"""
import argparse
import contextlib
import grp
import hashlib
import http.client
import json
import os
from pathlib import Path
import pwd
import re
import shutil
import socket
import stat
import struct
import subprocess
import sys
import tempfile
import threading
import time
sys.dont_write_bytecode=True
from ApacheRequestAcceptance import exact

APACHE=Path('/usr/sbin/apache2')
MODULE_ROOT=Path('/usr/lib/apache2/modules')
MODULES=('mpm_event','authz_core','authn_core','dir','proxy','proxy_fcgi','authnz_fcgi','setenvif','rewrite','headers')
REPO=Path(__file__).resolve().parents[2]
CANARY=b'SITECRITTER_FIXTURE_CONTENT_CANARY'


def capabilities():
    modules={name:(MODULE_ROOT/f'mod_{name}.so').is_file() for name in MODULES}
    return dict(uid=os.geteuid(),python=sys.version.split()[0],apache=str(APACHE) if APACHE.is_file() else None,php=shutil.which('php'),modules=modules)


def validate_fixture(value):
    if type(value) is not dict or set(value)!={'version','scope','panel','hosts','stages','positive_control'} or type(value['version']) is not int or value['version']!=1 or value['scope']!='disabled-multivhost-source-fixture':raise RuntimeError('fixture framing')
    if type(value['positive_control']) is not str or not value['positive_control']:raise RuntimeError('positive control framing')
    if list(value['stages'])!=['full','held','retired','empty','rebound']:raise RuntimeError('fixture stages')
    for generation,candidate in enumerate(value['stages'].values(),7):
        if (type(candidate) is not dict or set(candidate)!={'activation_allowed','verification','generation','fragments','sha256'} or candidate['activation_allowed'] is not False
                or candidate['verification']!='unverified-disabled-http-fragments' or type(candidate['generation']) is not int or candidate['generation']!=generation):raise RuntimeError('fixture remains disabled')
        fragments=candidate['fragments']
        if type(fragments) is not dict or list(fragments)[:2]!=['000-deny.conf','010-panel.conf'] or not all(re.fullmatch(r'(?:000-deny|010-panel|100-service-[1-9][0-9]*)\.conf',k) and type(v) is str for k,v in fragments.items()):raise RuntimeError('fragment inventory')
        raw=json.dumps(fragments,separators=(',',':'),ensure_ascii=True).encode()
        if hashlib.sha256(raw).hexdigest()!=candidate['sha256']:raise RuntimeError('fragment digest')
    return value


class Canary:
    """Permissive synthetic FastCGI endpoint, never PHP or genuine admission."""
    def __init__(self,path=None):
        self.socket=socket.socket(socket.AF_UNIX if path else socket.AF_INET,socket.SOCK_STREAM)
        self.socket.bind(str(path) if path else ('127.0.0.1',0));self.socket.listen(16);self.socket.settimeout(.1)
        self.port=None if path else self.socket.getsockname()[1]
        if self.port is not None and self.port<=1023:self.socket.close();raise RuntimeError('privileged canary port')
        self.calls=[];self.errors=[];self.stop=threading.Event();self.thread=threading.Thread(target=self.run);self.thread.start()
    def run(self):
        while not self.stop.is_set():
            try:client,_=self.socket.accept()
            except socket.timeout:continue
            try:
                with client:
                    client.settimeout(2);role=None
                    for _ in range(128):
                        version,kind,rid,size,padding,_=struct.unpack('!BBHHBB',exact(client,8));body=exact(client,size);exact(client,padding)
                        assert version==1 and rid==1
                        if kind==1:role=int.from_bytes(body[:2],'big')
                        if (role==2 and kind==4 and not body) or (role==1 and kind==5 and not body):break
                    else:raise RuntimeError('canary request limit')
                    self.calls.append(role)
                    response=b'Status: 200\r\nContent-Type: text/plain\r\n\r\n'+(CANARY if role==1 else b'')
                    for kind,body in ((6,response),(6,b''),(3,bytes(8))):client.sendall(struct.pack('!BBHHBB',1,kind,1,len(body),0,0)+body)
            except Exception as error:self.errors.append(repr(error))
    def close(self):
        self.stop.set();self.thread.join(3);self.socket.close()
        if self.thread.is_alive() or self.errors:raise RuntimeError(('canary cleanup',self.errors))


def instrument(fragments,port,root,authorizer_port):
    output=[]
    for name,original in fragments.items():
        text=original.replace('<VirtualHost *:80>',f'<VirtualHost 127.0.0.1:{port}>').replace(":80'",f":{port}'")
        text=text.replace('fcgi://127.0.0.1:991/',f'fcgi://127.0.0.1:{authorizer_port}/')
        text=text.replace('/run/sitecritter-panel/control.sock',str(root/'backend.sock'))
        text=re.sub(r'/run/sitecritter-fpm/scsite_[1-9][0-9]*\.sock',lambda _:str(root/'backend.sock'),text)
        text=text.replace('</VirtualHost>',f'    Header always set X-SiteCritter-Fixture-Vhost "{name}"\n</VirtualHost>')
        if '/run/sitecritter' in text or ':991/' in text:raise RuntimeError('live backend reference remained')
        # Header instrumentation and endpoint relocation never alter authorization.
        before=[line.strip() for line in original.splitlines() if line.strip().startswith('Require ')]
        after=[line.strip() for line in text.splitlines() if line.strip().startswith('Require ')]
        expected=[line.replace(":80'",f":{port}'") for line in before]
        if after!=expected:raise RuntimeError('authorization changed by fixture')
        output.append(text)
    return '\n'.join(output)


def header(root,port,modules):
    user=pwd.getpwuid(os.geteuid()).pw_name;group=grp.getgrgid(os.getegid()).gr_name
    base=(f'ServerRoot "{root}"\nServerName fixture.invalid\nListen 127.0.0.1:{port}\nDefaultRuntimeDir "{root}"\n'
          f'DocumentRoot "{root}/default"\nPidFile "{root}/frontend.pid"\nErrorLog "{root}/frontend-error.log"\nUser {user}\nGroup {group}\nTimeout 2\n')
    return base+''.join(f'LoadModule {name}_module "{MODULE_ROOT}/mod_{name}.so"\n' for name in modules)


def parse(config,mode='-t'):
    result=subprocess.run([str(APACHE),mode,'-f',str(config)],capture_output=True,text=True,timeout=5,env={'PATH':'/usr/sbin:/usr/bin','LANG':'C','LC_ALL':'C'})
    return result.returncode,result.stdout+result.stderr


@contextlib.contextmanager
def server(root,config):
    with (root/'frontend-process.log').open('ab') as log:
        process=subprocess.Popen([str(APACHE),'-X','-f',str(config)],stdout=log,stderr=log,env={'PATH':'/usr/sbin:/usr/bin','LANG':'C','LC_ALL':'C'})
        try:yield process
        finally:
            process.terminate()
            try:process.wait(timeout=3)
            except subprocess.TimeoutExpired:process.kill();process.wait(timeout=3)



def ready(process,root,port):
    for _ in range(60):
        if process.poll() is not None:raise RuntimeError((root/'frontend-process.log').read_text()+(root/'frontend-error.log').read_text())
        try:
            with socket.create_connection(('127.0.0.1',port),timeout=.05):return
        except OSError:time.sleep(.05)
    raise RuntimeError('temporary Apache startup timeout')


def request(port,host,path,headers=None):
    connection=http.client.HTTPConnection('127.0.0.1',port,timeout=3)
    try:
        connection.request('GET',path,headers={'Host':host,**(headers or {})});response=connection.getresponse();body=response.read()
        return response.status,response.getheader('X-SiteCritter-Fixture-Vhost'),body
    finally:connection.close()


def main(require=False):
    cap=capabilities();print(json.dumps(dict(scope='real-parser/rootless-HTTP; not native hosting acceptance',capabilities=cap)),flush=True)
    missing=not cap['apache'] or not cap['php'] or not all(cap['modules'].values())
    if missing:
        print('[UNVERIFIED] Apache/PHP/modules absent; no installation attempted; no parsing or HTTP result claimed')
        return 1 if require else 0
    if os.geteuid()==0:raise RuntimeError('refusing root Apache fixture')
    for path in [APACHE]+[MODULE_ROOT/f'mod_{name}.so' for name in MODULES]:
        info=path.lstat()
        if not stat.S_ISREG(info.st_mode) or info.st_uid!=0 or info.st_mode&0o022:raise RuntimeError('untrusted installed parser/module')
    version=subprocess.run([str(APACHE),'-v'],capture_output=True,text=True,check=True,timeout=3).stdout.strip();print(version,flush=True)
    print(json.dumps(dict(binary_sha256=hashlib.sha256(APACHE.read_bytes()).hexdigest(),module_sha256={name:hashlib.sha256((MODULE_ROOT/f'mod_{name}.so').read_bytes()).hexdigest() for name in MODULES})),flush=True)
    counts=dict(parser_accept=0,parser_reject=0,vhost_dumps=0,http_denials=0,backend_calls=0,authorizer_calls=0,positive_control_requests=0,positive_backend_calls=0,positive_authorizer_calls=0)
    with tempfile.TemporaryDirectory(prefix='sitecritter-frontend-parser-') as directory:
        root=Path(directory)
        for name in ('default','panel/public','sites/service-1/public','sites/service-2/public','sites/service-4/public'):
            public=root/name;public.mkdir(parents=True)
            for file in ('index.php','hello.txt','.hidden'):(public/file).write_bytes(CANARY)
        for service in (1,2,4):(root/f'sites/service-{service}/data').mkdir()
        generated=subprocess.run([cap['php'],str(REPO/'tests/Fixtures/ApacheFrontendParserFixture.php'),str(root)],capture_output=True,text=True,check=True,timeout=5)
        fixture=validate_fixture(json.loads(generated.stdout));hosts={int(k):v for k,v in fixture['hosts'].items()};panel=fixture['panel']
        with contextlib.ExitStack() as cleanup:
            responder=Canary(root/'backend.sock');cleanup.callback(responder.close)
            authorizer=Canary();cleanup.callback(authorizer.close)
            # A separately rendered admission-enabled SINGLE vhost is apparatus
            # control only. The disabled candidate fragments remain untouched.
            with socket.socket() as reservation:reservation.bind(('127.0.0.1',0));control_port=reservation.getsockname()[1]
            if control_port<=1023:raise RuntimeError('privileged positive-control port')
            control=root/'positive-control.conf'
            control.write_text(header(root,control_port,MODULES)+instrument({'100-service-1.conf':fixture['positive_control']},control_port,root,authorizer.port))
            status,output=parse(control)
            if status!=0 or 'Syntax OK' not in output:raise RuntimeError(('positive-control parser',output))
            with server(root,control) as process:
                ready(process,root,control_port)
                for path in ('/hello.txt','/index.php'):
                    before=len(authorizer.calls);backend_before=len(responder.calls)
                    code,selected,payload=request(control_port,hosts[1],path)
                    if code!=200 or selected!='100-service-1.conf' or CANARY not in payload or len(authorizer.calls)<before+2:raise RuntimeError(('positive control unavailable',path,code,selected,payload[:200],authorizer.calls,responder.calls))
                    if path=='/index.php' and len(responder.calls)<=backend_before:raise RuntimeError('positive responder was not reached')
                    counts['positive_control_requests']+=1
            counts['positive_backend_calls']=len(responder.calls);counts['positive_authorizer_calls']=len(authorizer.calls)
            responder.calls.clear();authorizer.calls.clear()
            profiles=[('full',MODULES),('no-authnz',tuple(m for m in MODULES if m!='authnz_fcgi')),('no-setenvif',tuple(m for m in MODULES if m!='setenvif')),('no-authn',tuple(m for m in MODULES if m!='authn_core')),('no-proxy',tuple(m for m in MODULES if m not in ('proxy','proxy_fcgi','authnz_fcgi'))),('no-rewrite',tuple(m for m in MODULES if m!='rewrite'))]
            for stage,candidate in fixture['stages'].items():
                for profile,modules in profiles if stage=='full' else profiles[:1]:
                    with socket.socket() as reservation:reservation.bind(('127.0.0.1',0));port=reservation.getsockname()[1]
                    if port<=1023:raise RuntimeError('privileged fixture port')
                    body=instrument(candidate['fragments'],port,root,authorizer.port);config=root/'frontend.conf';config.write_text(header(root,port,modules)+body)
                    status,output=parse(config)
                    if status!=0 or 'Syntax OK' not in output:raise RuntimeError((stage,profile,'real parser',output))
                    counts['parser_accept']+=1
                    status,dump=parse(config,'-S')
                    if status!=0 or 'default server localhost' not in dump:raise RuntimeError(('deny-first default not observed',dump))
                    counts['vhost_dumps']+=1
                    config.write_text(header(root,port,modules)+body+'\nSiteCritterInvalidFixtureDirective yes\n')
                    if parse(config)[0]==0:raise RuntimeError('parser accepted invalid directive')
                    counts['parser_reject']+=1;config.write_text(header(root,port,modules)+body)
                    expected={panel:'010-panel.conf'}
                    for service,host in hosts.items():expected[host]='000-deny.conf' if stage=='empty' or stage=='rebound' and service!=1 else f'100-service-{4 if stage=="rebound" and service==1 else service}.conf'
                    expected['unknown.other.invalid']='000-deny.conf';expected['127.0.0.1']='000-deny.conf'
                    with server(root,config) as process:
                        ready(process,root,port)
                        for host,selected in expected.items():
                            for authority in (host,host.upper(),f'{host}:{port}'):
                                for path in ('/','/hello.txt','/index.php','/.hidden'):
                                    code,actual,payload=request(port,authority,path,{'Sitecritter-Frontend-Generation':'999','X-SiteCritter-Fixture-Vhost':'010-panel.conf'})
                                    if code!=403 or actual!=selected or CANARY in payload:raise RuntimeError((stage,profile,authority,path,code,actual,selected,payload[:200]))
                                    counts['http_denials']+=1
                        if responder.calls:raise RuntimeError(('denied candidate reached responder',responder.calls))
            counts['backend_calls']=len(responder.calls);counts['authorizer_calls']=len(authorizer.calls)
    print('[PASS] '+json.dumps(counts,sort_keys=True),flush=True)
    print('[UNVERIFIED] No real tenant PHP/FPM, TLS/SNI, SQL, protected endpoint, identity isolation, service manager, graceful drain or fresh-machine acceptance')
    return 0


if __name__=='__main__':
    parser=argparse.ArgumentParser();parser.add_argument('--require-tools',action='store_true');args=parser.parse_args();raise SystemExit(main(args.require_tools))
