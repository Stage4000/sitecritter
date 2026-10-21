"""Opt-in disabled installation source. No accounts, credentials or activation.

Run only from an independently verified root-staged immutable bundle. Existing
installer is unchanged. Failed/partial installation is held for reconciliation.
"""
import sys
sys.dont_write_bytecode=True
import hashlib
import importlib.util
import json
import os
from pathlib import Path
import stat

BUNDLE='/usr/lib/sitecritter/native'
APPROVAL='/etc/sitecritter/native.install.accepted.json'
JOURNAL='/etc/sitecritter/native.install.journal.json'
INSTALL_FILES={'/etc/sitecritter/native.json','/usr/lib/tmpfiles.d/sitecritter-native.conf'}|{'/etc/systemd/system/sitecritter-native-'+name for name in ('control.socket','control.service','admission.socket','admission.service','monitor.service')}


def exclusive(parent,name,raw,mode=0o644):
    fd=os.open(name,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,mode,dir_fd=parent)
    try:
        os.fchmod(fd,mode)  # Only the newly created exclusive file, never repair/adopt.
        with os.fdopen(os.dup(fd),'wb') as stream:stream.write(raw);stream.flush();os.fsync(stream.fileno())
    finally:os.close(fd)
    os.fsync(parent)


class Installer:
    """Only fixed directories/template files. No overwrite, rollback or cleanup."""
    def __init__(self,io,root='/',owner=0):self.io=io;self.root=root;self.owner=owner
    def parent(self,path):
        fd=os.open(self.root,os.O_RDONLY|os.O_DIRECTORY)
        try:
            for part in Path(path).parent.parts[1:]:
                child=os.open(part,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW,dir_fd=fd);os.close(fd);fd=child
                info=os.fstat(fd)
                if info.st_uid!=self.owner or info.st_mode&0o022:raise RuntimeError('untrusted_install_parent')
            return fd
        except BaseException:os.close(fd);raise
    def apply(self,files,approval):
        if set(files)!=INSTALL_FILES or json.loads(files['/etc/sitecritter/native.json']).get('enabled') is not False:raise RuntimeError('invalid_install_plan')
        expected={path:hashlib.sha256(raw.encode()).hexdigest() for path,raw in files.items()}
        if (type(approval) is not dict or set(approval)!={'version','purpose','files'} or type(approval['version']) is not int or approval['version']!=1
                or approval['purpose']!='install-disabled-native-source' or approval['files']!=expected):raise RuntimeError('installation_not_approved')
        # All parents/preprovisioned role directories must already be trusted.
        # No managed paths or runtime acceptance can be silently adopted.
        for path in [JOURNAL,'/etc/sitecritter/native.accepted.json']+list(files):
            fd=self.parent(path)
            try:
                try:os.stat(Path(path).name,dir_fd=fd,follow_symlinks=False)
                except FileNotFoundError:continue
                raise RuntimeError('existing_installation_requires_reconciliation')
            finally:os.close(fd)
        fd=self.parent(JOURNAL)
        try:exclusive(fd,Path(JOURNAL).name,b'{"version":1,"state":"installing_disabled"}\n',0o600)
        finally:os.close(fd)
        # An exclusive journal survives every failure window. Repeating apply
        # refuses, including after success; operator reconciliation is explicit.
        for path,raw in files.items():
            fd=self.parent(path)
            try:exclusive(fd,Path(path).name,raw.encode())
            finally:os.close(fd)
        # Append a durable completion record, never replace or remove the fence.
        fd=self.parent(JOURNAL)
        try:
            leaf=os.open(Path(JOURNAL).name,os.O_WRONLY|os.O_APPEND|os.O_NOFOLLOW,dir_fd=fd)
            try:
                info=os.fstat(leaf)
                if info.st_uid!=self.owner or not stat.S_ISREG(info.st_mode) or info.st_nlink!=1 or stat.S_IMODE(info.st_mode)!=0o600:raise RuntimeError('install_journal')
                os.write(leaf,b'{"version":1,"state":"installed_disabled"}\n');os.fsync(leaf)
            finally:os.close(leaf)
            os.fsync(fd)
        finally:os.close(fd)


def main():
    if not sys.flags.isolated or not sys.flags.no_site or not sys.dont_write_bytecode or __file__!=BUNDLE+'/native_install.py' or os.geteuid()!=0:raise RuntimeError('trusted_install_required')
    if sys.argv[1:]!=['--install-disabled']:raise RuntimeError('explicit_opt_in_required')
    # The staged launcher and installer must already have been verified and
    # copied as immutable root code by the operator's trusted artifact bootstrap.
    def load(name):
        spec=importlib.util.spec_from_file_location(name,BUNDLE+'/'+name+'.py');module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module);return module
    # Do not load even the verifier from an application-writable path.
    for name in ('control_plane.py','native_templates.py','native_install.py'):
        path=BUNDLE+'/'+name;current=''
        for part in Path(path).parts[1:]:
            current+='/'+part;info=os.lstat(current)
            if info.st_uid!=0 or info.st_mode&0o022 or stat.S_ISLNK(info.st_mode):raise RuntimeError('untrusted_staged_code')
    control=load('control_plane');io=control.RootIO()
    manifest=control.decode(io.file(APPROVAL,0o600))
    # Installer approval pins the immutable bundle as well as all rendered files.
    if type(manifest) is not dict or set(manifest)!={'version','purpose','files','bundle'} or type(manifest['bundle']) is not dict or set(manifest['bundle'])!=set(control.FILES) or io.names()!=sorted(control.FILES):raise RuntimeError('untrusted_bundle')
    for name in control.FILES:
        if manifest['bundle'][name]!=hashlib.sha256(io.file(BUNDLE+'/'+name,limit=262144)).hexdigest():raise RuntimeError('untrusted_bundle')
    templates=load('native_templates')
    # Runtime directories, separate identities, grants and credentials are
    # independently provisioned only during an authorized disposable rehearsal.
    for role,name in control.ROLES.items():
        uid,gid=io.account(name)
        if uid<=0 or gid<=0:raise RuntimeError('identities_required')
    approval={key:value for key,value in manifest.items() if key!='bundle'}
    Installer(io).apply(templates.files(),approval)


if __name__=='__main__':
    try:main()
    except BaseException:
        print('native_installation_unconfirmed',file=sys.stderr);raise SystemExit(78)
