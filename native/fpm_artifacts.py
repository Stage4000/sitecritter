"""Disabled per-tenant FPM artifact installation SOURCE, never an activation entry.

No caller-selected paths, starts, enablement, account changes or acceptance proof.
Production wiring and independently approved root staging remain separate gates.
"""
if __name__ == '__main__':
    print('{"version":1,"status":"execution_disabled"}')
    raise SystemExit(78)

import dataclasses
import hashlib
import os
from pathlib import Path
import stat
import fpm_lifecycle as f

prep=f.prep
INSTALL_PROPERTIES=f.PROPERTIES+('UnitFileState','Names','Id','Transient')


class Approvals:
    def read(self,service):
        return prep.decode(prep.trusted_file(f'/etc/sitecritter/fpm-install-approvals/service-{service}.json'))


def approved_target(value,snapshot,request):
    if (type(value) is not dict or set(value)!={'version','purpose','job_id','attempt_id','target','files'}
            or type(value['version']) is not int or value['version']!=1 or value['purpose']!='install-disabled-tenant-fpm'
            or not prep.positive(value['job_id']) or not prep.positive(value['attempt_id'])
            or (value['job_id'],value['attempt_id'])!=(request.job_id,request.attempt_id)
            or type(value['target']) is not dict or set(value['target'])!={field.name for field in dataclasses.fields(f.Target)}):
        raise prep.Refused('artifact_approval_required')
    try:target=f.Target(**value['target'])
    except (TypeError,ValueError) as error:raise prep.Refused('artifact_approval_required') from error
    if (target.service_id!=snapshot['service_id'] or target.customer_id!=snapshot['customer_id']
            or value['files']!=f.artifact_plan(target)['files']):raise prep.Refused('artifact_approval_mismatch')
    return target


class Files:
    """Descriptor-relative fixed derived paths; never overwrite/adopt/delete files.

    root/owner/group are constructor-only fixture seams, not request/env switches.
    Production requires pre-provisioned trusted root ancestors and directories.
    """
    def __init__(self,root='/',owner=0,group=0):
        self.root=root;self.owner=owner;self.group=group
        self.fd=os.open(root,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW)
        try:self.check_parent(self.fd)
        except BaseException:os.close(self.fd);raise
    def close(self):os.close(self.fd)
    def check_parent(self,fd):
        info=os.fstat(fd)
        if info.st_uid!=self.owner or info.st_gid!=self.group or info.st_mode&0o022:raise prep.Refused('artifact_parent_untrusted')
    def parent(self,path):
        parts=Path(path).parts
        if not parts or parts[0]!='/' or str(Path(path))!=path or any(p in ('.','..') for p in parts):raise prep.Refused('artifact_path')
        named=os.open(self.root,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW)
        try:
            if self.identity(os.fstat(named))!=self.identity(os.fstat(self.fd)):raise prep.Refused('artifact_root_changed')
        finally:os.close(named)
        fd=os.dup(self.fd)
        try:
            self.check_parent(fd)
            for part in parts[1:-1]:
                child=os.open(part,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW,dir_fd=fd);os.close(fd);fd=child;self.check_parent(fd)
            return fd
        except BaseException:os.close(fd);raise
    @staticmethod
    def identity(info):return info.st_dev,info.st_ino
    def named_parent(self,path,fd):
        named=self.parent(path)
        try:
            if self.identity(os.fstat(named))!=self.identity(os.fstat(fd)):raise prep.Refused('artifact_parent_changed')
        finally:os.close(named)
    def unreferenced(self,target):
        # Reject pre-existing aliases, enablement links and drop-ins, including
        # dangling wants/requires links before this unit's fragment exists.
        directories=('/etc/systemd/system','/etc/systemd/system.control','/run/systemd/system','/run/systemd/system.control',
            '/run/systemd/transient','/run/systemd/generator.early','/run/systemd/generator','/run/systemd/generator.late',
            '/usr/local/lib/systemd/system','/usr/lib/systemd/system')
        count=0
        def scan(fd,base,dependencies=False):
            nonlocal count
            with os.scandir(fd) as entries:
                for entry in entries:
                    count+=1
                    if count>4096:raise prep.Refused('artifact_unit_inventory_limit')
                    if entry.name==target.unit+'.d':raise prep.Refused('artifact_unit_reference')
                    if entry.name==target.unit and (dependencies or base!='/etc/systemd/system'):raise prep.Refused('artifact_unit_reference')
                    if entry.is_symlink() and (entry.name==target.unit or Path(os.readlink(entry.name,dir_fd=fd)).name==target.unit):raise prep.Refused('artifact_unit_reference')
                    if not dependencies and entry.name.endswith(('.wants','.requires','.upholds')):
                        child=os.open(entry.name,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW,dir_fd=fd)
                        try:self.check_parent(child);scan(child,base,True)
                        finally:os.close(child)
        for directory in directories:
            try:fd=self.parent(directory+'/.inventory')
            except FileNotFoundError:continue
            try:scan(fd,directory)
            finally:os.close(fd)

    def absent(self,path):
        fd=self.parent(path)
        try:
            try:os.stat(Path(path).name,dir_fd=fd,follow_symlinks=False)
            except FileNotFoundError:return
            raise prep.Refused('artifact_collision')
        finally:os.close(fd)
    def read(self,path,mode):
        parent=self.parent(path);fd=None
        try:
            fd=os.open(Path(path).name,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK,dir_fd=parent);info=os.fstat(fd)
            if (not stat.S_ISREG(info.st_mode) or info.st_uid!=self.owner or info.st_gid!=self.group or info.st_nlink!=1
                    or stat.S_IMODE(info.st_mode)!=mode or info.st_size>65536):raise prep.Refused('artifact_file_untrusted')
            raw=os.read(fd,65537);after=os.fstat(fd)
            if (len(raw)!=info.st_size or (info.st_size,info.st_mtime_ns,info.st_ctime_ns)!=(after.st_size,after.st_mtime_ns,after.st_ctime_ns)
                    or self.identity(info)!=self.identity(os.stat(Path(path).name,dir_fd=parent,follow_symlinks=False))):raise prep.Refused('artifact_file_changed')
            self.named_parent(path,parent);return raw
        finally:
            if fd is not None:os.close(fd)
            os.close(parent)
    def write(self,path,raw,mode):
        if type(raw) is not bytes or not 0<len(raw)<=65536 or mode not in (0o600,0o644):raise prep.Refused('artifact_content')
        parent=self.parent(path);fd=None
        try:
            self.named_parent(path,parent)
            fd=os.open(Path(path).name,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,mode,dir_fd=parent)
            os.fchmod(fd,mode) # Newly created descriptor only; no repair or adoption.
            info=os.fstat(fd)
            if info.st_uid!=self.owner or info.st_gid!=self.group:raise prep.Refused('artifact_owner')
            offset=0
            while offset<len(raw):
                written=os.write(fd,raw[offset:])
                if written<1:raise prep.Refused('artifact_short_write')
                offset+=written
            os.fsync(fd);os.fsync(parent);self.named_parent(path,parent)
        finally:
            if fd is not None:os.close(fd)
            os.close(parent)
        if self.read(path,mode)!=raw:raise prep.Refused('artifact_write_unconfirmed')


class Runner(f.FpmCommandRunner):
    def allowed(self,argv,payload):
        if payload:return False
        if argv==['/usr/bin/systemctl','daemon-reload']:return True
        if len(argv)==4 and argv[3]=='--property='+','.join(INSTALL_PROPERTIES):
            return super().allowed(argv[:3]+['--property='+','.join(f.PROPERTIES)],payload) and argv[1]=='show'
        return len(argv)==4 and argv[1]=='show' and super().allowed(argv,payload)


class Backend:
    """Allowlisted configuration reload only. No service start/stop/enable calls."""
    def __init__(self,runner,io=None):self.runner=runner;self.io=io or f.SystemIO();self.system=f.SystemBackend(runner,self.io)
    def state(self,target):
        values=f.properties(self.runner.run(['/usr/bin/systemctl','show',target.unit,'--property='+','.join(INSTALL_PROPERTIES)]),INSTALL_PROPERTIES)
        if values['Names']!=target.unit or values['Id']!=target.unit or values['Transient']!='no':raise prep.Refused('artifact_unit_alias_or_transient')
        return values
    def preflight(self,target):
        if hashlib.sha256(self.io.file('/usr/sbin/php-fpm8.3',32*1024*1024)).hexdigest()!=target.binary_sha256:raise prep.Refused('artifact_binary_drift')
        values=self.state(target)
        if (values['UnitFileState'] not in ('','not-found') or values['LoadState']!='not-found' or values['ActiveState']!='inactive' or values['SubState']!='dead'
                or values['MainPID']!='0' or values['ControlGroup'] or values['FragmentPath'] or values['DropInPaths']
                or self.io.socket_info(target) is not None):raise prep.Refused('artifact_runtime_collision')
    def reload(self):self.runner.run(['/usr/bin/systemctl','daemon-reload'])
    def verify_managed(self,target):
        before=self.state(target)
        if (before['UnitFileState']!='static' or before['LoadState']!='loaded' or before['NeedDaemonReload']!='no'
                or before['FragmentPath']!=target.fragment or before['DropInPaths']
                or (before['ActiveState'],before['SubState']) not in (('active','running'),('inactive','dead'))
                or self.state(target)!=before):raise prep.Refused('artifact_managed_state_changed')
        return True  # File installation only; lifecycle must freshly observe health.

    def verify_disabled(self,target):
        before=self.state(target)
        if before['UnitFileState']!='static':raise prep.Refused('artifact_unit_not_disabled')
        if self.system.stopped(target) is not True or self.state(target)!=before:raise prep.Refused('artifact_disabled_state_changed')
        return True


class UnavailableBackend:
    def preflight(self,target):raise prep.Refused('artifact_execution_unavailable')
    def reload(self):raise prep.Refused('artifact_execution_unavailable')
    def verify_disabled(self,target):raise prep.Refused('artifact_execution_unavailable')
    def verify_managed(self,target):raise prep.Refused('artifact_execution_unavailable')


class Installer:
    def __init__(self,authority,targets,journal,files,approvals=None,backend=None,policy=None):
        self.authority=authority;self.targets=targets;self.journal=journal;self.files=files
        self.approvals=approvals or Approvals();self.backend=backend or UnavailableBackend();self.policy=policy or f.UnavailablePolicy()
    def ensure(self,request):
        """Install once or reobserve already approved immutable files for a retry.

        Fresh installation still requires an independently approved exact pair.
        Existing root manifest/preparation+journal pin bytes; a new attempt may
        observe those bytes without manufacturing a new installation approval.
        No reload, overwrite, adoption or unknown-effect replay occurs here.
        """
        self.policy.assert_enabled();snapshot=f.current_snapshot(self.authority,request,'start')
        try:target=self.targets.resolve(snapshot,'start')
        except FileNotFoundError:return self.run(request)
        manifest=prep.decode(f.artifact_files(target)[f'/etc/sitecritter/fpm-targets/service-{target.service_id}.json'][0])
        def current():
            self.policy.assert_enabled()
            if (f.current_snapshot(self.authority,request,'start')!=snapshot
                    or self.targets.resolve_manifest(snapshot,'start',manifest)!=target):raise prep.Refused('artifact_authority_changed')
            self.files.unreferenced(target)
        with self.journal.lease(0),self.journal.lease(target.service_id):
            current();self.journal.assert_clear();row=self.journal.row(target.service_id)
            if (row is None or (request.job_id,request.attempt_id)<row[:2] or row[2]!=prep.canonical(f.artifact_plan(target))):raise prep.Refused('artifact_stale_or_rebound')
            self.journal.advance(target,request)
            try:
                for path,(raw,mode) in f.artifact_files(target).items():
                    current()
                    if self.files.read(path,mode)!=raw:raise prep.Refused('artifact_installed_drift')
                if self.backend.verify_managed(target) is not True:raise prep.Refused('artifact_runtime_unconfirmed')
                current();self.journal.phase(target,request,'installed_disabled');return 'installed_disabled'
            except BaseException:
                self.journal.phase(target,request,'uncertain');raise

    def run(self,request):
        self.policy.assert_enabled()
        snapshot=f.current_snapshot(self.authority,request,'start')
        approval=self.approvals.read(snapshot['service_id']);target=approved_target(approval,snapshot,request)
        manifest=prep.decode(f.artifact_files(target)[f'/etc/sitecritter/fpm-targets/service-{target.service_id}.json'][0])
        def current():
            self.policy.assert_enabled()
            if (f.current_snapshot(self.authority,request,'start')!=snapshot or self.approvals.read(target.service_id)!=approval
                    or self.targets.resolve_manifest(snapshot,'start',manifest)!=target):raise prep.Refused('artifact_authority_changed')
            self.files.unreferenced(target)
            self.policy.assert_enabled()
        # The global lease covers all unit/config writes, observation and reloads.
        # It is retained on disk, never unlinked. Pending rows block other tenants
        # after a process crash so their reload cannot consume a partial unit.
        with self.journal.lease(0),self.journal.lease(target.service_id):
            current();self.journal.assert_clear();row=self.journal.row(target.service_id)
            if row is not None:
                if ((request.job_id,request.attempt_id)<row[:2] or row[2]!=prep.canonical(f.artifact_plan(target))):raise prep.Refused('artifact_stale_or_rebound')
                self.journal.advance(target,request)
                try:
                    for path,(raw,mode) in f.artifact_files(target).items():
                        if self.files.read(path,mode)!=raw:raise prep.ReconciliationRequired('artifact_installed_drift')
                    if self.backend.verify_disabled(target) is not True:raise prep.Refused('artifact_runtime_unconfirmed')
                    current();self.journal.phase(target,request,'installed_disabled');return 'installed_disabled'
                except BaseException:
                    self.journal.phase(target,request,'uncertain');raise
            for path in f.artifact_files(target):self.files.absent(path)
            self.backend.preflight(target);current()
            self.journal.begin(target,request) # Durable BEFORE the first exclusive write.
            try:
                items=list(f.artifact_files(target).items())
                for path,(raw,mode) in items[:-1]:current();self.files.write(path,raw,mode);current()
                self.journal.phase(target,request,'pending_reload');current();self.backend.reload();current()
                if self.backend.verify_disabled(target) is not True:raise prep.Refused('artifact_runtime_unconfirmed')
                self.journal.phase(target,request,'publishing');current()
                path,(raw,mode)=items[-1];self.files.write(path,raw,mode);current()
                for path,(raw,mode) in items:
                    if self.files.read(path,mode)!=raw:raise prep.Refused('artifact_write_unconfirmed')
                if self.backend.verify_disabled(target) is not True:raise prep.Refused('artifact_runtime_unconfirmed')
                current();self.journal.phase(target,request,'installed_disabled');return 'installed_disabled'
            except BaseException:
                self.journal.phase(target,request,'uncertain');raise
