"""Kernel maps, protected backing files and actual owned Apache; no host activation.

Fixture dependency pins are observed locally, not independently accepted policy.
Only the static fixture LoadModule list is expected. No service/package/config
installation, privileged listener, customer traffic or serving proof is supplied.
"""
import contextlib
import dataclasses
import hashlib
import json
import os
from pathlib import Path
import pwd
import grp
import socket
import stat
import subprocess
import sys
import tempfile
import time
import types
import unittest
from unittest import mock

sys.dont_write_bytecode=True
REPO=Path(__file__).resolve().parents[2]
sys.path.insert(0,str(REPO/'native'))
import frontend_module_observation as observed
import frontend_listener_observation as listener

REQUIRE_TOOLS='--require-tools' in sys.argv
if REQUIRE_TOOLS:sys.argv.remove('--require-tools')
APACHE='/usr/sbin/apache2'
BASE=('mpm_event','authz_core')
EXE='/usr/sbin/apache2'
MOD='/usr/lib/apache2/modules/mod_mpm_event.so'
LIB='/usr/lib/x86_64-linux-gnu/libc.so.6'
DATA={EXE:b'fixture apache bytes',MOD:b'fixture module bytes',LIB:b'fixture library bytes'}
H=lambda data:hashlib.sha256(data).hexdigest()
IMAGES={p:H(d) for p,d in DATA.items()}
MODULES={MOD:IMAGES[MOD]}
PROCESS=listener.Process(7000,1234,1000,42,IMAGES[EXE],'a'*64)


def identity(process=PROCESS):
    return {**{k:getattr(process,k) for k in ('pid','started_ticks','uid','executable_sha256','argv_sha256')},'config_sha256':'b'*64}


def rows():
    return tuple(observed.Mapping(0x1000+i*0x2000,0x2000+i*0x2000,'r-xp',0,8,1,100+i,path)
                 for i,path in enumerate(sorted(DATA)))


def raw_maps(rows=rows()):
    return ''.join(f'{r.start:08x}-{r.end:08x} {r.permissions} {r.offset:08x} {r.major:02x}:{r.minor:02x} {r.inode} {r.path}\n'
                   for r in rows).encode('ascii')


class Clock:
    def __init__(self,end=101,boot='boot',start=100):
        self.samples=iter([('boot',start),(boot,end)])
    def sample(self):return next(self.samples)


class Entry:
    def __init__(self):
        self.processes=[PROCESS]*3
        self.contexts=[(50,8,2)]*3
        self.views=[rows()]*3
    def process(self):return self.processes.pop(0)
    def context(self):return self.contexts.pop(0)
    def maps(self):return self.views.pop(0)


class Proc:
    def __init__(self,entry):self.entry=entry
    @contextlib.contextmanager
    def open(self,pid):yield self.entry


class Image:
    def __init__(self,path,data,number):
        self.path,self.data=path,data
        self.identity=(os.makedev(8,1),number,0,0,stat.S_IFREG|0o644,1,len(data),1,1)
    def read(self,limit):
        if len(self.data)>limit:observed.refuse('image_changed')
        return self.data


class Files:
    def __init__(self):
        self.images={p:Image(p,DATA[p],100+i) for i,p in enumerate(sorted(DATA))}
        self.calls=[]
    @contextlib.contextmanager
    def open(self,path):
        self.calls.append(('open',path))
        yield self.images[path]
    def verify(self,image):self.calls.append(('verify',image.path))


class ContractTests(unittest.TestCase):
    def observe(self,entry=None,files=None,clock=None,process=None,modules=None,images=None):
        return observed.ModuleObservation(Proc(entry or Entry()),files or Files(),clock or Clock()).observe(
            identity() if process is None else process,MODULES if modules is None else modules,IMAGES if images is None else images)

    def test_complete_scope_has_v2_shape_and_only_measured_module_facts(self):
        files=Files();result=self.observe(files=files)
        self.assertEqual({'started_ns':100,'completed_ns':101,'facts':{'modules':MODULES,'executable_images_sha256':observed.image_digest(IMAGES)}},result)
        self.assertEqual(sorted(IMAGES),[p for action,p in files.calls if action=='open'])
        self.assertEqual(sorted(IMAGES),[p for action,p in files.calls if action=='verify'])

    def test_parser_keeps_all_executable_images_and_non_executable_module_segments(self):
        source=list(rows())
        source.append(observed.Mapping(0x8000,0x9000,'rw-p',0x1000,8,1,101,MOD))
        source.append(observed.Mapping(0xa000,0xb000,'rw-p',0,0,0,0,'[heap]'))
        source.append(observed.Mapping(0xc000,0xd000,'r-xp',0,0,0,0,'[vdso]'))
        source.append(observed.Mapping(0xffffffffff600000,0xffffffffff601000,'--xp',0,0,0,0,'[vsyscall]'))
        result=observed.mappings(raw_maps(source))
        self.assertEqual(tuple(r for r in source if r.path!='[heap]'),result)
        self.assertEqual(2,sum(r.path==MOD for r in result))

    def test_malformed_overlapping_duplicate_and_unbounded_maps_refuse(self):
        valid=raw_maps()
        cases=[b'',b'broken\n',valid+valid,valid.replace(b'r-xp',b'r-xq'),valid.replace(b'08:01',b'08:zz'),
               raw_maps([dataclasses.replace(rows()[0],end=1)]),b'x'*(observed.MAX_MAPS+1),
               valid.replace(b'00000000 08:',b'nothex 08:')]
        for data in cases:
            with self.subTest(data=data[:60]),self.assertRaises(observed.admission.Denied):observed.mappings(data)
        with mock.patch.object(observed,'MAX_ROWS',1),self.assertRaises(observed.admission.Denied):observed.mappings(valid)

    def test_anonymous_deleted_escaped_aliased_and_writable_code_refuse(self):
        for path in ('','[heap]','[anon:jit]','/memfd:code (deleted)',EXE+' (deleted)',
                     '/usr/lib/a b.so','/usr/lib/a\\012b.so','/usr/lib/../lib/code.so','/tmp/code.so'):
            with self.subTest(path=path),self.assertRaises(observed.admission.Denied):
                observed.mappings(raw_maps([dataclasses.replace(rows()[0],path=path)]))
        shared=dataclasses.replace(rows()[0],permissions='r-xs')
        self.assertEqual((shared,),observed.mappings(raw_maps([shared])))
        for perms in ('rwxp','--xp'):
            with self.subTest(perms=perms),self.assertRaises(observed.admission.Denied):
                observed.mappings(raw_maps([dataclasses.replace(rows()[0],permissions=perms)]))
        with self.assertRaises(observed.admission.Denied):
            observed.mappings(raw_maps([dataclasses.replace(rows()[0],path=MOD+'.old')]))

    def test_kernel_pseudo_images_are_exact_and_cannot_hide_file_backed_code(self):
        base=dataclasses.replace(rows()[0],major=0,minor=0,inode=0,path='[vdso]')
        self.assertEqual((base,),observed.mappings(raw_maps([base])))
        for row in (dataclasses.replace(base,inode=3),dataclasses.replace(base,offset=1),dataclasses.replace(base,permissions='rwxs')):
            with self.assertRaises(observed.admission.Denied):observed.mappings(raw_maps([row]))
        with self.assertRaises(observed.admission.Denied):
            observed.mappings(raw_maps([base,dataclasses.replace(base,start=0x9000,end=0xa000)]))

    def test_extra_missing_and_unapproved_executable_images_refuse(self):
        for views in (rows()[:-1],rows()+(dataclasses.replace(rows()[-1],start=0x9000,end=0xa000,path='/usr/lib/extra.so'),)):
            entry=Entry();entry.views[0]=views
            with self.assertRaisesRegex(observed.admission.Denied,'image_inventory'):self.observe(entry=entry)
        for images in ({p:h for p,h in IMAGES.items() if p!=LIB},{**IMAGES,'/usr/lib/not-loaded.so':'c'*64}):
            with self.assertRaisesRegex(observed.admission.Denied,'image_inventory'):self.observe(images=images)

    def test_non_executable_unapproved_module_segments_are_not_ignored(self):
        entry=Entry();entry.views[0]+=(dataclasses.replace(rows()[-1],start=0x9000,end=0xa000,permissions='r--p',path='/usr/lib/apache2/modules/mod_status.so'),)
        with self.assertRaisesRegex(observed.admission.Denied,'image_inventory'):self.observe(entry=entry)

    def test_second_and_third_mapping_or_process_passes_refuse_drift(self):
        for index in (1,2):
            entry=Entry();entry.views[index]=rows()[:-1]
            with self.assertRaisesRegex(observed.admission.Denied,'changed'):self.observe(entry=entry)
            for change in (dict(started_ticks=999),dict(uid=999),dict(namespace_inode=999),dict(argv_sha256='c'*64),dict(executable_sha256='c'*64)):
                entry=Entry();entry.processes[index]=dataclasses.replace(PROCESS,**change)
                with self.subTest(index=index,change=change),self.assertRaisesRegex(observed.admission.Denied,'changed'):self.observe(entry=entry)
            entry=Entry();entry.contexts[index]=(51,8,2)
            with self.assertRaisesRegex(observed.admission.Denied,'changed'):self.observe(entry=entry)

    def test_initial_process_substitution_refuses(self):
        for key,value in [('pid',7001),('started_ticks',999),('uid',1),('argv_sha256','c'*64)]:
            with self.subTest(key=key),self.assertRaisesRegex(observed.admission.Denied,'process_identity'):
                self.observe(process={**identity(),key:value})

    def test_matching_path_and_digest_cannot_substitute_a_different_backing_inode(self):
        for major,minor,inode in ((8,2,100),(9,1,100),(8,1,999)):
            entry=Entry();first=entry.views[0][0]
            changed=(dataclasses.replace(first,major=major,minor=minor,inode=inode),)+entry.views[0][1:]
            entry.views=[changed]*3
            with self.assertRaisesRegex(observed.admission.Denied,'mapped_inode'):self.observe(entry=entry)

    def test_hash_replacement_and_read_size_limits_refuse(self):
        files=Files();files.images[MOD].data=b'changed same inode'
        with self.assertRaisesRegex(observed.admission.Denied,'image_digest'):self.observe(files=files)
        files=Files();files.verify=lambda _:observed.refuse('image_replaced')
        with self.assertRaisesRegex(observed.admission.Denied,'image_replaced'):self.observe(files=files)
        with mock.patch.object(observed,'MAX_IMAGE',1),self.assertRaises(observed.admission.Denied):self.observe()
        with mock.patch.object(observed,'MAX_TOTAL',1),self.assertRaises(observed.admission.Denied):self.observe()

    def test_expiry_boot_change_and_invalid_clock_refuse(self):
        for clock in (Clock(end=100+observed.admission.LEASE_NS),Clock(end=99),Clock(boot='reboot'),Clock(start=0)):
            with self.assertRaises(observed.admission.Denied):self.observe(clock=clock)

    def test_invalid_inputs_refuse_before_process_or_filesystem_access(self):
        cases=[({},MODULES,IMAGES),(identity(),{},IMAGES),(identity(),MODULES,{}),
               ({**identity(),'uid':True},MODULES,IMAGES),(identity(),{MOD:True},IMAGES),
               (identity(),MODULES,{**IMAGES,MOD:'c'*64}),(identity(),MODULES,{**IMAGES,'/tmp/code.so':'a'*64}),
               (identity(),MODULES,{**IMAGES,EXE:'c'*64}),(identity(),{MOD+' (deleted)':IMAGES[MOD]},IMAGES)]
        proc=mock.Mock()
        for process,modules,images in cases:
            with self.assertRaises(observed.admission.Denied):observed.ModuleObservation(proc=proc).observe(process,modules,images)
        proc.open.assert_not_called()

    def test_input_maps_are_snapshots_not_mutable_approval_channels(self):
        process,modules,images=identity(),MODULES.copy(),IMAGES.copy()
        files=Files();original=files.open
        @contextlib.contextmanager
        def changed(path):
            modules.clear();images.clear();process['uid']=1
            with original(path) as image:yield image
        files.open=changed
        result=self.observe(files=files,process=process,modules=modules,images=images)
        self.assertEqual(MODULES,result['facts']['modules'])
        self.assertEqual(observed.image_digest(IMAGES),result['facts']['executable_images_sha256'])

    def test_default_observer_has_no_approval_and_direct_cli_exits_unavailable(self):
        with self.assertRaises(observed.admission.Denied):observed.ModuleObservation().observe({}, {}, {})
        result=subprocess.run([sys.executable,str(REPO/'native/frontend_module_observation.py')],capture_output=True,timeout=3)
        self.assertEqual(78,result.returncode);self.assertEqual(b'',result.stdout+result.stderr)


class ProtectedImageTests(unittest.TestCase):
    def test_mount_namespace_is_bracketed_without_requiring_shared_service_namespace(self):
        entry=observed.Entry(types.SimpleNamespace(directory=7))
        root=types.SimpleNamespace(st_dev=8,st_ino=2)
        def metadata(path,**kwargs):
            if path=='ns/mnt':return types.SimpleNamespace(st_ino=50)
            return root
        with mock.patch.object(observed.os,'stat',side_effect=metadata):
            self.assertEqual((50,8,2),entry.context())
        with mock.patch.object(observed.os,'stat',side_effect=[types.SimpleNamespace(st_ino=50),root,types.SimpleNamespace(st_dev=8,st_ino=3)]):
            with self.assertRaisesRegex(observed.admission.Denied,'process_filesystem'):entry.context()

    def test_real_distribution_file_descriptor_and_named_identity_are_bracketed(self):
        if not Path(APACHE).is_file():
            if REQUIRE_TOOLS:self.fail('Distribution Apache required')
            self.skipTest('Distribution Apache required')
        files=observed.Images()
        with files.open(APACHE) as image:
            self.assertEqual(Path(APACHE).read_bytes(),image.read(observed.MAX_IMAGE));files.verify(image)
            with self.assertRaises(observed.admission.Denied):image.read(1)

    def test_symlink_leaf_or_unsafe_root_file_metadata_refuses(self):
        if not Path(APACHE).is_file():
            if REQUIRE_TOOLS:self.fail('Distribution Apache required')
            self.skipTest('Distribution Apache required')
        target=os.stat(APACHE);real=os.fstat
        for change in ({'st_uid':1},{'st_nlink':2},{'st_mode':stat.S_IFREG|0o666}):
            def altered(fd,change=change):
                value=real(fd)
                if (value.st_dev,value.st_ino)==(target.st_dev,target.st_ino):
                    attributes={name:getattr(value,name) for name in dir(value) if name.startswith('st_')}
                    return types.SimpleNamespace(**(attributes|change))
                return value
            with mock.patch.object(observed.os,'fstat',side_effect=altered),self.assertRaises(observed.admission.Denied):
                with observed.Images().open(APACHE):pass
        if Path('/usr/bin/python3').is_symlink():
            with self.assertRaises(OSError):
                with observed.Images().open('/usr/bin/python3'):pass

    def test_an_unsafe_distribution_ancestor_refuses_before_reading_the_image(self):
        if not Path(APACHE).is_file():
            if REQUIRE_TOOLS:self.fail('Distribution Apache required')
            self.skipTest('Distribution Apache required')
        target=os.stat('/usr');real=os.fstat
        for change in ({'st_uid':1},{'st_mode':stat.S_IFDIR|0o777}):
            def altered(fd,change=change):
                value=real(fd)
                if (value.st_dev,value.st_ino)==(target.st_dev,target.st_ino):
                    attributes={name:getattr(value,name) for name in dir(value) if name.startswith('st_')}
                    return types.SimpleNamespace(**(attributes|change))
                return value
            with mock.patch.object(observed.os,'fstat',side_effect=altered),self.assertRaisesRegex(observed.admission.Denied,'image_ancestor'):
                with observed.Images().open(APACHE):pass


@contextlib.contextmanager
def apache(modules=BASE,load_file=None):
    if sys.platform!='linux' or not Path(APACHE).is_file() or not all(Path(observed.MODULE_ROOT+'mod_'+name+'.so').is_file() for name in modules):
        if REQUIRE_TOOLS:raise AssertionError('Distribution Apache and fixture modules required')
        raise unittest.SkipTest('Distribution Apache and fixture modules required')
    if os.geteuid()==0:raise AssertionError('Run owned module fixtures as an unprivileged user')
    with tempfile.TemporaryDirectory(prefix='sitecritter-mapped-modules-') as directory, socket.socket() as reserved:
        root=Path(directory);reserved.bind(('127.0.0.1',0));port=reserved.getsockname()[1];reserved.close()
        account=pwd.getpwuid(os.getuid());group=grp.getgrgid(account.pw_gid).gr_name
        config=root/'apache.conf'
        config.write_text(f'ServerRoot "{root}"\nDefaultRuntimeDir "{root}"\nServerName localhost\nPidFile "{root}/apache.pid"\nErrorLog "{root}/error.log"\n'
                          +f'User {account.pw_name}\nGroup {group}\nListen 127.0.0.1:{port}\n'
                          +(f'LoadFile "{load_file}"\n' if load_file else '')
                          +''.join(f'LoadModule {name}_module "{observed.MODULE_ROOT}mod_{name}.so"\n' for name in modules)
                          +'StartServers 1\nServerLimit 1\nThreadsPerChild 2\nMinSpareThreads 1\nMaxSpareThreads 2\nMaxRequestWorkers 2\n'
                          +'<Location "/">\nRequire all denied\n</Location>\n')
        with (root/'stderr.log').open('wb') as errors:
            child=subprocess.Popen([APACHE,'-f',str(config),'-DFOREGROUND'],env={'PATH':'/usr/sbin:/usr/bin','LANG':'C','LC_ALL':'C'},stdout=errors,stderr=errors)
            try:
                deadline=time.monotonic()+5
                while not (root/'apache.pid').exists():
                    if child.poll() is not None:raise AssertionError((root/'stderr.log').read_text())
                    if time.monotonic()>deadline:raise AssertionError('Owned Apache did not start')
                    time.sleep(.02)
                with listener.LinuxProc().open(child.pid) as entry:process=entry.process()
                facts=identity(process);facts['config_sha256']=H(config.read_bytes())
                yield child,facts
            finally:
                if child.poll() is None:
                    child.terminate()
                    try:child.wait(timeout=3)
                    except subprocess.TimeoutExpired:child.kill();child.wait(timeout=3)


def fixture_policy(pid):
    # Explicit owned fixture observation, not a production approval generator.
    with observed.LinuxProc().open(pid) as entry:view=entry.maps()
    modules={observed.MODULE_ROOT+'mod_'+name+'.so':H(Path(observed.MODULE_ROOT+'mod_'+name+'.so').read_bytes()) for name in BASE}
    paths={r.path for r in view if r.inode and r.permissions[2]=='x' and not r.path.startswith(observed.MODULE_ROOT)}|set(modules)
    images={p:H(Path(p).read_bytes()) for p in paths}
    return modules,images


class RealApacheTests(unittest.TestCase):
    def test_owned_apache_maps_match_static_module_list_and_complete_fixture_image_closure(self):
        with apache() as (child,process):
            modules,images=fixture_policy(child.pid)
            result=observed.ModuleObservation().observe(process,modules,images)
            self.assertEqual(modules,result['facts']['modules'])
            self.assertEqual(observed.image_digest(images),result['facts']['executable_images_sha256'])
            self.assertEqual(set(BASE),{Path(p).stem.removeprefix('mod_') for p in result['facts']['modules']})

    def test_an_extra_actually_loaded_module_cannot_hide_as_an_unrelated_dependency(self):
        with apache() as (child,_):modules,images=fixture_policy(child.pid)
        with apache(BASE+('status',)) as (_,process):
            with self.assertRaisesRegex(observed.admission.Denied,'image_inventory'):
                observed.ModuleObservation().observe(process,modules,images)

    def test_exited_process_never_supplies_cached_module_facts(self):
        with apache() as (child,process):modules,images=fixture_policy(child.pid)
        with self.assertRaises(observed.admission.Denied):observed.ModuleObservation().observe(process,modules,images)

    def test_loadfile_library_outside_apache_module_directory_is_also_required_in_approval(self):
        library=Path('/usr/lib/x86_64-linux-gnu/libssl.so.3')
        if not library.is_file():
            if REQUIRE_TOOLS:self.fail('Distribution OpenSSL library required')
            self.skipTest('Distribution OpenSSL library required')
        with apache() as (child,_):
            modules,images=fixture_policy(child.pid)
        self.assertNotIn(str(library),images,'Negative fixture requires a library absent from the base process.')
        with apache(load_file=library) as (_,process):
            with self.assertRaisesRegex(observed.admission.Denied,'image_inventory'):
                observed.ModuleObservation().observe(process,modules,images)


if __name__=='__main__':unittest.main()
