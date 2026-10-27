"""Owned synthetic root endpoint. No root commands, NSS/chown, services or listeners.

PHP parent answers fresh authority requests on pipes using the actual PDO readers.
Persistent ledgers/files below the supplied owned fixture root exercise source
broker/artifact/lifecycle code. This program is never a native runtime entry.
"""
import contextlib
import hashlib
import json
import os
from pathlib import Path
import socket
import struct
import sys
import types
from unittest import mock
sys.dont_write_bytecode=True
sys.path.insert(0,str(Path(__file__).resolve().parents[2]/'native'))
import control_plane as c
import preparation_broker as p
import fpm_lifecycle as f
import fpm_artifacts as a


def json_file(path,default):return json.loads(path.read_text()) if path.exists() else default


class OwnedFixture:
    def __init__(self,root,sql):
        self.root=Path(root);self.sql=sql
        self.sites=self.root/'tenants';self.reg=self.root/'preparation';self.art=self.root/'artifacts';self.life=self.root/'lifecycle';self.ready=self.root/'readiness'
        for path in [self.sites,self.reg,self.art,self.life,self.ready,self.sites/'.prepare-staging',self.root/'etc/sitecritter/fpm',self.root/'etc/sitecritter/fpm-targets',self.root/'etc/systemd/system']:
            path.mkdir(mode=0o700,parents=True,exist_ok=True)
        self.meta=json_file(self.root/'virtual.json',dict(ids={},accounts={},running=False,loaded=False,events=[]))
        self.policy=types.SimpleNamespace(assert_enabled=lambda:None,config=dict(uid_min=20000,uid_max=20010,frontend_gid=33,worker_uid=os.getuid(),readiness_gid=os.getgid()),accepted=dict(unpublished_root=dict(inventory_confirmed=True)))
    def save(self): (self.root/'virtual.json').write_text(json.dumps(self.meta))
    def event(self,value):self.meta['events'].append(value);self.save()
    def ids(self,fd):
        info=os.fstat(fd);return self.meta['ids'].get(f'{info.st_dev}:{info.st_ino}',[os.getuid(),os.getgid()])
    def chown(self,fd,uid,gid):
        info=os.fstat(fd);self.meta['ids'][f'{info.st_dev}:{info.st_ino}']=[uid,gid];self.save()
    def accounts(self):
        fixture=self
        class Accounts:
            def used_ids(self):return [(v.get('uid',v.get('gid')),v.get('uid',v.get('gid'))+1) for v in fixture.meta['accounts'].values()]
            def observe(self,spec):return fixture.meta['accounts'].get(spec['kind']+':'+spec['name'])
            def create(self,spec):
                key=spec['kind']+':'+spec['name']
                if key in fixture.meta['accounts']:raise p.Refused('fixture_collision')
                fixture.meta['accounts'][key]=dict(spec);fixture.event('prepare:'+spec['kind'])
        return Accounts()
    def filesystem(self):return p.NativeFilesystem(str(self.sites),self,os.getuid())
    def target(self,snapshot,manifest,operation):
        registry=p.Registry(str(self.reg),os.getuid());filesystem=None
        try:
            row=registry.db.execute('SELECT target,uid,gid FROM tenants WHERE service=?',(snapshot['service_id'],)).fetchone()
            if row is None:raise p.Refused('preparation_missing')
            target=f.Target(snapshot['service_id'],snapshot['customer_id'],row[1],row[2],33,33,manifest['binary_sha256'])
            if row[0]!=target.runtime.fingerprint or manifest!={'version':1,'service_id':target.service_id,'customer_id':target.customer_id,'binary_sha256':target.binary_sha256}:raise p.Refused('prepared_rebound')
            if operation=='stop':return target
            if snapshot['website_path'] not in (None,target.runtime.base+'/public'):raise p.Refused('prepared_rebound')
            filesystem=self.filesystem();f.verify_prepared_resources(target,registry,filesystem,self.accounts());return target
        finally:
            if filesystem is not None:filesystem.close()
            registry.close()
    def targets(self):
        fixture=self
        class Targets:
            def resolve_manifest(self,snapshot,operation,manifest):return fixture.target(snapshot,manifest,operation)
            def resolve(self,snapshot,operation):
                files=a.Files(str(fixture.root),os.getuid(),os.getgid())
                try:manifest=p.decode(files.read(f"/etc/sitecritter/fpm-targets/service-{snapshot['service_id']}.json",0o600))
                finally:files.close()
                target=self.resolve_manifest(snapshot,operation,manifest)
                if operation!='stop':
                    journal=f.ArtifactJournal(str(fixture.art),os.getuid())
                    try:
                        journal.assert_clear()
                        if not journal.installed(target):raise p.Refused('installation_missing')
                    finally:journal.close()
                return target
            @contextlib.contextmanager
            def lease(self,target,operation):
                journal=f.ArtifactJournal(str(fixture.art),os.getuid())
                try:
                    with journal.lease(0),journal.lease(target.service_id):
                        journal.assert_clear()
                        if not journal.installed(target):raise p.Refused('installation_missing')
                        yield
                finally:journal.close()
        return Targets()
    def prepare(self,request):
        registry=p.Registry(str(self.reg),os.getuid());filesystem=self.filesystem();fixture=self
        class Authority:
            def current(self,attempt):return p.target_from_authority(fixture.sql('prepare',attempt),attempt,str(fixture.sites))
        class Guard:
            def check(self,target):
                if fixture.meta['loaded'] or (fixture.root/'etc/sitecritter/fpm'/f'service-{target.service_id}.conf').exists():raise p.Refused('published_target')
        try:
            result=p.Broker(self.policy,Authority(),registry,self.accounts(),filesystem,Guard()).prepare(p.Request(request['job_id'],request['attempt_id']))
            self.event('prepared');return result
        finally:filesystem.close();registry.close()
    def installer(self,authority,targets,journal,files):
        fixture=self
        class Approvals:
            def read(self,service):
                # Explicit synthetic root-approved target, never application data.
                fixture.event('installation-approval');snapshot=authority.current(fixture.attempt,'start');registry=p.Registry(str(fixture.reg),os.getuid())
                try:
                    row=registry.db.execute('SELECT uid,gid FROM tenants WHERE service=?',(service,)).fetchone()
                    t=f.Target(service,snapshot['customer_id'],row[0],row[1],33,33,'a'*64)
                    return dict(version=1,purpose='install-disabled-tenant-fpm',job_id=fixture.attempt.job_id,attempt_id=fixture.attempt.attempt_id,**f.artifact_plan(t))
                finally:registry.close()
        class Backend:
            def preflight(self,target):
                if fixture.meta['loaded']:raise p.Refused('fixture_existing_unit')
            def reload(self):fixture.meta['loaded']=True;fixture.event('artifact-reload')
            def verify_disabled(self,target):return fixture.meta['loaded'] and not fixture.meta['running']
            def verify_managed(self,target):return fixture.meta['loaded']
        return a.Installer(authority,targets,journal,files,Approvals(),Backend(),fixture.policy)
    def start(self,request,operation):
        fixture=self;authority=types.SimpleNamespace(current=lambda attempt,op:self.sql(op,attempt));targets=self.targets()
        class Backend:
            def change(self,target,op):
                fixture.meta['running']=op=='start';fixture.event('fpm:'+op)
            def healthy(self,target):
                if not fixture.meta['running']:raise p.Refused('fixture_not_running')
                fixture.event('healthy')
                return dict(master=(100,1000),workers=[(101,1010)],invocation='a'*32,socket=(1,500))
            def stopped(self,target):return not fixture.meta['running']
        class Ownership:
            def chown(self,fd,uid,gid):
                if (uid,gid)!=(os.getuid(),os.getgid()):raise AssertionError('real chown prohibited')
        journal=f.Journal(str(self.life),os.getuid());publisher=f.Publisher(str(self.ready),os.getuid(),os.getgid(),Ownership())
        try:
            lifecycle=f.Lifecycle(authority,targets,journal,publisher,Backend(),policy=self.policy)
            return lifecycle.run(p.Request(request['job_id'],request['attempt_id']),operation)
        finally:publisher.close();journal.close()
    @contextlib.contextmanager
    def factory(self,operation):
        if operation=='prepare':yield self.prepare;return
        if operation!='provision-held':yield lambda request:self.start(request,'refresh' if operation=='renew' else operation);return
        # Same composed helper as the native root factory; OS adapters are fakes.
        authority=types.SimpleNamespace(current=lambda attempt,op:self.sql(op,attempt));targets=self.targets()
        yield lambda request:c.provision_held(request,authority,targets,self.factory,lambda:self.install(request),f)
    def install(self,request):
        self.attempt=p.Request(request['job_id'],request['attempt_id'])
        journal=f.ArtifactJournal(str(self.art),os.getuid());files=a.Files(str(self.root),os.getuid(),os.getgid())
        try:self.installer(types.SimpleNamespace(current=lambda attempt,op:self.sql(op,attempt)),self.targets(),journal,files).ensure(self.attempt)
        finally:files.close();journal.close()


def exchange(root,request,sql):
    fixture=OwnedFixture(root,sql)
    class Connection:
        def __init__(self):self.data=(json.dumps(request)+'\n').encode();self.result=None
        def __enter__(self):return self
        def __exit__(self,*args):pass
        def getsockopt(self,*args):return struct.pack('3i',os.getpid(),os.getuid(),os.getgid())
        def recv(self,size):value=self.data[:size];self.data=self.data[size:];return value
        def settimeout(self,value):pass
        def sendall(self,value):self.result=value
    connection=Connection();fixture.policy.config['worker_uid']=os.getuid();fixture.policy.config['db_uid']=os.getuid()+1
    if request['operation'] in ('refresh','renew'):fixture.policy.config['db_uid']=os.getuid();fixture.policy.config['worker_uid']=os.getuid()+1
    with mock.patch.object(p,'SITES',str(fixture.sites)),mock.patch.object(os,'fchown',side_effect=AssertionError('real chown prohibited')):
        c.control_connection(connection,fixture.policy,fixture.factory)
    fixture.save();return connection.result


if __name__=='__main__':
    if os.geteuid()==0:raise RuntimeError('owned fixture must run unprivileged')
    root=sys.argv[1];request=json.loads(sys.stdin.readline())
    def sql(operation,attempt):
        print(json.dumps(dict(fixture_sql=dict(version=1,operation=operation,job_id=attempt.job_id,attempt_id=attempt.attempt_id))),flush=True)
        value=json.loads(sys.stdin.readline())
        if set(value)!= {'result'}:raise p.Refused('synthetic_authority_denied')
        return value['result']
    reply=exchange(root,request,sql)
    sys.stdout.write(reply.decode());sys.stdout.flush()
