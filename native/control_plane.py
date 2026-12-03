"""Fixed-location native composition. No imports from application releases.

Executable services require independently accepted root installation/configuration.
Tests call pure policy/handlers with explicit fakes, never a fixture CLI switch.
"""
import sys
sys.dont_write_bytecode=True
import contextlib
import hashlib
import importlib.util
import json
import os
from pathlib import Path
import pwd
import grp
import re
import selectors
import signal
import socket
import stat
import struct
import subprocess
import threading
import time
import types
from concurrent.futures import ThreadPoolExecutor, wait, FIRST_COMPLETED

BUNDLE='/usr/lib/sitecritter/native'
CONFIG='/etc/sitecritter/native.json'
ACCEPTED='/etc/sitecritter/native.accepted.json'
CONTROL='/run/sitecritter-native/control.sock'
READY='/var/lib/sitecritter/admission'
FPM_STATE='/var/lib/sitecritter/fpm-state'
FILES=('trial-entitlement.php','control_plane.py','native_templates.py','native_install.py','preparation_broker.py','request_admission.py','fpm_lifecycle.py','fpm_artifacts.py','tenant_sql_socket.py','current-authority.php','current-admission.php','current-fpm.php','conditional-acceptance.php','sql-bridge.php','frontend_inputs.py','frontend_transport.py','frontend_generation.py','frontend_renewal.py','frontend-activation.php','apache_denied_observation.py','frontend_denied_observer.py','frontend_listener_observation.py','frontend_tls_observation.py','frontend_module_observation.py','frontend_cohort_observation.py','frontend_cutover_observation.py','frontend_process_observation.py','frontend_serving_v2.py','frontend_serving_store.py')
EXTENSIONS=(
    '/usr/lib/php/20230831/mysqlnd.so',
    '/usr/lib/php/20230831/pdo.so',
    '/usr/lib/php/20230831/pdo_mysql.so',
    '/usr/lib/php/20230831/posix.so',
)
PYTHON_TLS=('/usr/lib/python3.12/ssl.py','/usr/lib/python3.12/lib-dynload/_ssl.cpython-312-x86_64-linux-gnu.so')
DEPENDENCIES=('/usr/bin/python3.12','/usr/bin/php8.3','/usr/bin/setpriv','/usr/bin/systemctl','/usr/sbin/php-fpm8.3','/usr/sbin/groupadd','/usr/sbin/useradd')+EXTENSIONS+PYTHON_TLS
ROLES={'admission':'sitecritter-admission','db':'sitecritter-native-db','worker':'sitecritter-worker'}
INSTALLATION=tuple('/etc/systemd/system/sitecritter-native-'+name for name in ('control.socket','control.service','admission.socket','admission.service','monitor.service'))+('/usr/lib/tmpfiles.d/sitecritter-native.conf',)
RENEWAL_OPERATIONS=('frontend-renewal-write','frontend-renewal-pending','frontend-renewal-current')
ATTESTATIONS=['capacity','fpm_isolation','primary_grants','protected_endpoint','reboot']


class Unavailable(RuntimeError):pass


_BASE_MODULES=('preparation_broker','request_admission','fpm_lifecycle','fpm_artifacts','tenant_sql_socket')
_FRONTEND_MODULES=('frontend_inputs','frontend_transport','frontend_generation','frontend_renewal')
_DENIED_MODULES=_BASE_MODULES+_FRONTEND_MODULES[:3]+('apache_denied_observation','frontend_denied_observer')
_SERVING_MODULES=_BASE_MODULES+('frontend_listener_observation','frontend_tls_observation','frontend_module_observation','apache_denied_observation','frontend_cohort_observation','frontend_cutover_observation','frontend_process_observation','frontend_serving_v2','frontend_serving_store')
_MODULES={}
_MODULE_LOCK=threading.RLock()
_MODULE_UNCERTAIN=False


def decode(raw,limit=65536):
    def pairs(values):
        result={}
        for key,value in values:
            if key in result:raise Unavailable('duplicate')
            result[key]=value
        return result
    if type(raw) is not bytes or not 0<len(raw)<=limit:raise Unavailable('size')
    return json.loads(raw,object_pairs_hook=pairs,parse_constant=lambda _:(_ for _ in ()).throw(Unavailable('number')))


def positive(value):return type(value) is int and 0<value<2**63


class RootIO:
    """Root-owned no-follow files, immutable ancestors, exact leaf modes."""
    def file(self,path,mode=0o644,gid=None,limit=65536):
        if str(Path(path))!=path or not path.startswith('/'):raise Unavailable('path')
        fd=os.open('/',os.O_RDONLY|os.O_DIRECTORY)
        try:
            parts=Path(path).parts[1:]
            for part in parts[:-1]:
                child=os.open(part,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW,dir_fd=fd);os.close(fd);fd=child
                info=os.fstat(fd)
                if info.st_uid!=0 or info.st_mode&0o022:raise Unavailable('ancestor')
            leaf=os.open(parts[-1],os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK,dir_fd=fd)
            try:
                info=os.fstat(leaf)
                if not stat.S_ISREG(info.st_mode) or info.st_uid!=0 or info.st_nlink!=1 or stat.S_IMODE(info.st_mode)!=mode or (gid is not None and info.st_gid!=gid):raise Unavailable('file')
                raw=bytearray()
                while len(raw)<=limit:
                    part=os.read(leaf,min(65536,limit+1-len(raw)))
                    if not part:break
                    raw.extend(part)
                if len(raw)>limit:raise Unavailable('size')
                return bytes(raw)
            finally:os.close(leaf)
        finally:os.close(fd)
    def control_endpoint(self,gid):
        """Snapshot only the fixed root-owned control endpoint and ancestors."""
        if not positive(gid):raise Unavailable('socket_group')
        fd=os.open('/',os.O_RDONLY|os.O_DIRECTORY);identity=[]
        try:
            for part in Path(CONTROL).parent.parts[1:]:
                child=os.open(part,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW,dir_fd=fd);os.close(fd);fd=child;info=os.fstat(fd)
                if info.st_uid!=0 or info.st_mode&0o022:raise Unavailable('socket_parent')
                identity.append((info.st_dev,info.st_ino,info.st_uid,info.st_gid,info.st_mode))
            info=os.stat(Path(CONTROL).name,dir_fd=fd,follow_symlinks=False)
            if not stat.S_ISSOCK(info.st_mode) or info.st_uid!=0 or info.st_gid!=gid or stat.S_IMODE(info.st_mode)!=0o660 or info.st_nlink!=1:raise Unavailable('control_endpoint')
            identity.append((info.st_dev,info.st_ino,info.st_uid,info.st_gid,info.st_mode,info.st_nlink))
            return tuple(identity)
        finally:os.close(fd)

    def directory(self,path,mode,gid=0):
        fd=os.open('/',os.O_RDONLY|os.O_DIRECTORY)
        try:
            for part in Path(path).parts[1:]:
                child=os.open(part,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW,dir_fd=fd);os.close(fd);fd=child;info=os.fstat(fd)
                if info.st_uid!=0 or info.st_mode&0o022:raise Unavailable('directory')
            info=os.fstat(fd)
            if stat.S_IMODE(info.st_mode)!=mode or info.st_gid!=gid:raise Unavailable('directory')
        finally:os.close(fd)
    def names(self):return sorted(os.listdir(BUNDLE))
    def local_identities(self):
        text=self.file('/etc/nsswitch.conf').decode()
        for database in ('passwd','group','shadow'):
            entries=[line.split(':',1)[1].split('#',1)[0].split() for line in text.splitlines() if line.startswith(database+':')]
            if len(entries)!=1 or not entries[0] or any(value not in ('files','systemd') for value in entries[0]):raise Unavailable('identity_backend')
    def account(self,name):
        value=pwd.getpwnam(name);inventory=pwd.getpwall()
        if len(inventory)>100000 or [entry.pw_name for entry in inventory if entry.pw_uid==value.pw_uid]!=[name]:raise Unavailable('identity_alias')
        return value.pw_uid,value.pw_gid
    def group(self,name):
        value=grp.getgrnam(name);inventory=grp.getgrall()
        if len(inventory)>100000 or [entry.gr_name for entry in inventory if entry.gr_gid==value.gr_gid]!=[name]:raise Unavailable('group_alias')
        return value.gr_gid
    def inventory(self):
        info=os.stat('/var/lib/sitecritter/tenants',follow_symlinks=False)
        return dict(device=info.st_dev,inode=info.st_ino,inventory_confirmed=True)
    def endpoint_floor(self):return int(Path('/proc/sys/net/ipv4/ip_unprivileged_port_start').read_text().strip())


class Policy:
    def __init__(self,role,io=None):
        self.role=role;self.io=io or RootIO();self.anchor=None;self.assert_enabled()
    def assert_enabled(self):
        if _MODULE_UNCERTAIN:raise Unavailable('native_modules_uncertain')
        config_raw=self.io.file(CONFIG);config=decode(config_raw)
        keys={'version','enabled','mode','worker_uid','db_uid','admission_uid','control_gid','readiness_gid','frontend_gid','uid_min','uid_max','control_plane_host','max_services'}
        if type(config) is dict and 'admission_policy' in config:
            if config['admission_policy']!='activation-v2':raise Unavailable('admission_policy')
            keys=keys|{'admission_policy'}
        if type(config) is dict and 'trial_entitlements_version' in config:
            if type(config['trial_entitlements_version']) is not int or config['trial_entitlements_version']!=1:raise Unavailable('trial_policy')
            keys=keys|{'trial_entitlements_version'}
        coexist=type(config) is dict and bool({'frontend_read_version','frontend_uid'}&set(config))
        if coexist:
            if type(config.get('frontend_read_version')) is not int or config.get('frontend_read_version')!=1 or not positive(config.get('frontend_uid')) or config['frontend_uid']>2**31-2 or 'grant_policy' in config:raise Unavailable('frontend_identity')
            keys=keys|{'frontend_read_version','frontend_uid'}
        if type(config) is dict and 'grant_policy' in config:
            if config['grant_policy']!='activation-read-v1':raise Unavailable('grant_policy')
            keys=keys|{'grant_policy'}
        if (type(config) is not dict or set(config)!=keys or type(config['version']) is not int or config['version']!=1 or config['enabled'] is not True or config['mode']!='accepted-native-source'
                or not all(positive(config[key]) for key in ('worker_uid','db_uid','admission_uid','control_gid','readiness_gid','frontend_gid','uid_min','uid_max','max_services'))
                or not 10000<=config['uid_min']<=config['uid_max']<=2**31-2 or config['uid_max']-config['uid_min']>1000000 or config['max_services']>64
                or not isinstance(config['control_plane_host'],str) or re.fullmatch(r'(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]',config['control_plane_host']) is None):raise Unavailable('disabled')
        if self.role not in ('root','db','admission','worker'):raise Unavailable('role')
        self.io.local_identities()
        identities={key:self.io.account(name) for key,name in ROLES.items()}
        if coexist:identities['frontend']=self.io.account('sitecritter-frontend-read')
        if (not all(positive(v) for pair in identities.values() for v in pair) or len({value[0] for value in identities.values()}|{0,self.io.account('www-data')[0]})!=(6 if coexist else 5)
                or any(identities[key][0]!=config[key+'_uid'] for key in identities)
                or len({identities['db'][1],identities['admission'][1],config['control_gid'],config['readiness_gid'],config['frontend_gid']})!=5
                or self.io.group('sitecritter-control')!=config['control_gid'] or self.io.group('sitecritter-readiness')!=config['readiness_gid']
                or self.io.group('www-data')!=config['frontend_gid'] or any(self.io.group(ROLES[role])!=identities[role][1] for role in ('db','admission'))):raise Unavailable('identities')
        if coexist and (identities['frontend'][1] in {0,identities['worker'][1],identities['db'][1],identities['admission'][1],config['control_gid'],config['readiness_gid'],config['frontend_gid']} or self.io.group('sitecritter-frontend-read')!=identities['frontend'][1]):raise Unavailable('frontend_groups')
        expected_uid=0 if self.role=='root' else config[self.role+'_uid']
        if os.geteuid()!=expected_uid:raise Unavailable('identity')
        if self.role!='root':
            primary=identities[self.role][1];required=({config['control_gid']} if self.role=='worker' else {config['readiness_gid']}|({config['control_gid']} if self.role=='db' else set()))
            if os.getegid()!=primary or not required<=set(os.getgroups()) or not set(os.getgroups())<=required|{primary}:raise Unavailable('groups')
        accepted_raw=self.io.file(ACCEPTED);accepted=decode(accepted_raw)
        anchor=(hashlib.sha256(config_raw).hexdigest(),hashlib.sha256(accepted_raw).hexdigest())
        if self.anchor is not None and self.anchor!=anchor:raise Unavailable('accepted_installation_changed')
        if (type(accepted) is not dict or set(accepted)!={'version','purpose','config_sha256','files','dependencies','db_configs','installation','unpublished_root','attestations','evidence_sha256'}
                or type(accepted['version']) is not int or accepted['version']!=1 or accepted['purpose']!='native-runtime-acceptance'
                or accepted['attestations']!=ATTESTATIONS or not isinstance(accepted['evidence_sha256'],str) or re.fullmatch('[a-f0-9]{64}',accepted['evidence_sha256']) is None
                or accepted['config_sha256']!=hashlib.sha256(config_raw).hexdigest() or self.io.names()!=sorted(FILES)
                or type(accepted['files']) is not dict or set(accepted['files'])!=set(FILES)
                or type(accepted['dependencies']) is not dict or set(accepted['dependencies'])!=set(DEPENDENCIES)
                or type(accepted['installation']) is not dict or set(accepted['installation'])!=set(INSTALLATION)
                or type(accepted['db_configs']) is not dict or set(accepted['db_configs'])!=({'db','admission','frontend'} if coexist else {'db','admission'})):raise Unavailable('acceptance')
        for name in FILES:
            if accepted['files'][name]!=hashlib.sha256(self.io.file(BUNDLE+'/'+name,limit=262144)).hexdigest():raise Unavailable('code')
        for path in DEPENDENCIES:
            # Distribution executable/library files must be immutable regular files.
            mode=0o644 if path in EXTENSIONS+PYTHON_TLS else 0o755
            if accepted['dependencies'][path]!=hashlib.sha256(self.io.file(path,mode,limit=64*1024*1024)).hexdigest():raise Unavailable('dependency')
        for path in INSTALLATION:
            if accepted['installation'][path]!=hashlib.sha256(self.io.file(path)).hexdigest():raise Unavailable('installation')
        self.io.directory(BUNDLE,0o755)
        if self.role!='worker':self.io.directory(READY,0o750,config['readiness_gid'])
        if self.role in ('root','db','worker'):self.io.directory('/run/sitecritter-native',0o750,config['control_gid'])
        if self.role=='root':
            for path,mode in [('/var/lib/sitecritter/tenants',0o711),('/var/lib/sitecritter/preparation',0o700),('/var/lib/sitecritter/tenants/.prepare-staging',0o700),(FPM_STATE,0o700),('/var/lib/sitecritter/fpm-artifacts',0o700),('/run/sitecritter-fpm',0o755),('/etc/sitecritter/fpm',0o755),('/etc/sitecritter/fpm-targets',0o700),('/var/log/sitecritter/fpm',0o755)]:self.io.directory(path,mode)
        for role in (tuple(accepted['db_configs']) if self.role=='root' else () if self.role=='worker' else (self.role,)):
            raw=self.io.file('/etc/sitecritter/native-'+role+'-db.json',0o640,identities[role][1])
            if accepted['db_configs'][role]!=hashlib.sha256(raw).hexdigest():raise Unavailable('database')
        if not 991<self.io.endpoint_floor()<=65535:raise Unavailable('unprotected_endpoint')
        self.config=config;self.identities=identities;self.accepted=accepted;self.anchor=anchor


def _pinned_modules(policy,names):
    """Execute the exact owned bytes that were hashed, with one module identity.

    No pathname loader may reopen a different body after verification. Ambient
    native modules, including forged __file__ objects, cannot join this closure.
    Imports use only the fixed dependency order below and the isolated Python
    runtime. A partially executed closure poisons the process until restart.
    """
    global _MODULE_UNCERTAIN
    with _MODULE_LOCK:
        if _MODULE_UNCERTAIN:raise Unavailable('native_modules_uncertain')
        policy.assert_enabled()
        current=sys.modules[__name__]
        if sys.modules.setdefault('control_plane',current) is not current:raise Unavailable('native_control_loaded')
        if names not in (_BASE_MODULES,_BASE_MODULES+_FRONTEND_MODULES,_DENIED_MODULES,_SERVING_MODULES):raise Unavailable('native_module_closure')
        for name,(module,digest) in _MODULES.items():
            if sys.modules.get(name) is not module or module.__file__!=BUNDLE+'/'+name+'.py':raise Unavailable('native_module_replaced')
            if policy.accepted['files'].get(name+'.py')!=digest:raise Unavailable('native_loaded_source_changed')
        bodies={};compiled={}
        for name in names:
            if name in sys.modules and name not in _MODULES:raise Unavailable('native_ambient_module')
            path=BUNDLE+'/'+name+'.py';raw=policy.io.file(path,limit=262144)
            if type(raw) is not bytes or policy.accepted['files'].get(name+'.py')!=hashlib.sha256(raw).hexdigest():raise Unavailable('native_module_source')
            bodies[name]=raw
            if name not in _MODULES:compiled[name]=compile(raw,path,'exec',dont_inherit=True)
        # Finish the complete read/hash/compile preflight before executing any
        # new module. Dependencies already loaded remain the same objects.
        policy.assert_enabled();created={}
        try:
            for name in names:
                if name in _MODULES:continue
                module=types.ModuleType(name)
                module.__file__=BUNDLE+'/'+name+'.py';module.__package__=''
                sys.modules[name]=module;created[name]=module
                exec(compiled[name],module.__dict__)
                if sys.modules.get(name) is not module:raise Unavailable('native_module_replaced')
                _MODULES[name]=(module,hashlib.sha256(bodies[name]).hexdigest())
            # Bracket the entire import-only operation. Rehashing every native
            # dependency binary per module would consume the service deadline.
            policy.assert_enabled()
            if any(sys.modules.get(name) is not module for name,(module,_) in _MODULES.items()):raise Unavailable('native_module_replaced')
            return {name:_MODULES[name][0] for name in names}
        except BaseException:
            _MODULE_UNCERTAIN=True
            for name,module in created.items():
                if sys.modules.get(name) is module:del sys.modules[name]
                _MODULES.pop(name,None)
            raise


def modules(policy):
    return _pinned_modules(policy,_BASE_MODULES)



def frontend_client_module(policy):
    """Load the complete already-pinned client dependency closure, never app code.

    Called only by the explicit worker client command. Root service factory and
    observation defaults stay unavailable. No registration/installation occurs.
    """
    return _pinned_modules(policy,_BASE_MODULES+_FRONTEND_MODULES)['frontend_renewal']


def denied_frontend_observer(policy):
    """Explicit root-only factory for held-generation observation, never proof.

    The adapter still requires its independently approved fixed profile/sidecar,
    selector, modules, effective unit and live cohort. No service command selects
    this factory, and no reload, selector write or serving record is supplied.
    """
    if policy.role!='root' or os.geteuid()!=0:raise Unavailable('native_observer_role')
    loaded=_pinned_modules(policy,_DENIED_MODULES)
    return loaded['frontend_denied_observer'].ApprovedDeniedObserver(policy)


def frontend_serving_modules(policy):
    """Import-only v2 capability. No service entry selects this composition.

    Root callers must supply the separately accepted source and real observer.
    Admission callers must explicitly select the mandatory activated SQL policy.
    Loading modules creates no directories, acceptance, evidence or listeners.
    """
    if (policy.role not in ('root','admission') or policy.role=='root' and os.geteuid()!=0
            or policy.role=='admission' and policy.config.get('admission_policy')!='activation-v2'):
        raise Unavailable('native_serving_role')
    loaded=_pinned_modules(policy,_SERVING_MODULES)
    return loaded['frontend_serving_v2'],loaded['frontend_serving_store']


def php_argv():
    args=['/usr/bin/php8.3','-n']
    for path in EXTENSIONS:args+=['-d','extension='+path]
    return args+['-d','display_errors=0','-d','log_errors=0',BUNDLE+'/sql-bridge.php']


def bounded_process(argv,payload,seconds=1.0,limit=16384):
    """Fixed argv only at callers. No shell, inherited credentials/env or diagnostics."""
    if len(payload)>4096:raise Unavailable('request')
    child=subprocess.Popen(argv,stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.PIPE,env={'PATH':'/usr/sbin:/usr/bin','LANG':'C','LC_ALL':'C'},start_new_session=True)
    try:
        child.stdin.write(payload);child.stdin.close();output=bytearray();errors=bytearray();deadline=time.monotonic()+seconds
        with selectors.DefaultSelector() as reader:
            for stream,buffer in ((child.stdout,output),(child.stderr,errors)):
                os.set_blocking(stream.fileno(),False);reader.register(stream,selectors.EVENT_READ,buffer)
            while reader.get_map():
                if time.monotonic()>=deadline:raise Unavailable('timeout')
                for key,_ in reader.select(0.02):
                    part=os.read(key.fd,4096)
                    if not part:reader.unregister(key.fileobj)
                    else:key.data.extend(part)
                    if len(output)+len(errors)>limit:raise Unavailable('output')
        if child.wait(timeout=max(0.01,deadline-time.monotonic()))!=0:raise Unavailable('unconfirmed')
        return bytes(output)
    finally:
        if child.poll() is None:os.killpg(child.pid,signal.SIGKILL);child.wait()
        child.stdout.close();child.stderr.close()


class Sql:
    def __init__(self,policy):self.policy=policy
    def call(self,operation,request,seconds=1.0):
        started=time.monotonic();self.policy.assert_enabled()
        activated=self.policy.config.get('admission_policy')=='activation-v2'
        if (self.policy.config.get('grant_policy','legacy-v1')!='legacy-v1'
                and not (self.policy.role=='admission' and activated)):
            raise Unavailable('readonly_primary')
        admission_operation='admit-activated' if activated else 'admit'
        allowed={'root':{'prepare','start','stop','refresh'},'admission':{admission_operation},'db':{'candidates','publish'}}
        if operation not in allowed.get(self.policy.role,set()):raise Unavailable('sql_operation')
        args=php_argv()
        if self.policy.role=='root':
            uid,gid=self.policy.identities['db'];c=self.policy.config
            args=['/usr/bin/setpriv','--reuid='+str(uid),'--regid='+str(gid),'--groups='+str(c['control_gid'])+','+str(c['readiness_gid']),'--no-new-privs','--']+args
        raw=json.dumps(dict(request,operation=operation),separators=(',',':')).encode()
        remaining=seconds-(time.monotonic()-started)
        if remaining<=0:raise Unavailable('timeout')
        return decode(bounded_process(args,raw,remaining),16384)


class Authority:
    def __init__(self,sql,prep=False):self.sql=sql;self.prep=prep
    def current(self,request,operation=None):
        result=self.sql.call('prepare' if self.prep else operation,dict(version=1,job_id=request.job_id,attempt_id=request.attempt_id))
        if self.prep:
            import preparation_broker as p
            return p.target_from_authority(result,request,p.SITES)
        return result


def frame(connection):
    raw=bytearray();deadline=time.monotonic()+2
    while b'\n' not in raw and len(raw)<=4096:
        remaining=deadline-time.monotonic()
        if remaining<=0:raise Unavailable('timeout')
        connection.settimeout(remaining);part=connection.recv(4097-len(raw))
        if not part:raise Unavailable('incomplete')
        raw.extend(part)
    if not raw.endswith(b'\n') or raw.count(b'\n')!=1:raise Unavailable('frame')
    value=decode(bytes(raw[:-1]),4096)
    if type(value) is not dict or type(value.get('version')) is not int or value.get('version')!=1 or type(value.get('operation')) is not str:raise Unavailable('request')
    renewal=value['operation'] in RENEWAL_OPERATIONS
    keys={'version','operation','job_id','attempt_id'}|({'activation_id','sequence'} if renewal else set())
    if (set(value)!=keys or value['operation'] not in RENEWAL_OPERATIONS+('prepare','provision-held','start','stop','refresh','renew')
            or not all(positive(value[k]) for k in keys-{'version','operation'})):raise Unavailable('request')
    return value


def peer(connection):
    pid,uid,gid=struct.unpack('3i',connection.getsockopt(socket.SOL_SOCKET,socket.SO_PEERCRED,12))
    if pid<=0:raise Unavailable('peer')
    return uid


def control_connection(connection,policy,factory):
    with connection:
        try:
            policy.assert_enabled();uid=peer(connection);request=frame(connection);operation=request['operation']
            permitted=('prepare','provision-held','start','stop')+(RENEWAL_OPERATIONS if policy.config.get('frontend_read_version')==1 else ()) if uid==policy.config['worker_uid'] else ('refresh','renew') if uid==policy.config['db_uid'] else ()
            if operation not in permitted:raise Unavailable('peer')
            with factory(operation) as handler:
                result=handler(request)
            response=dict(version=1,status='confirmed',binding=result)
        except BaseException:response=dict(version=1,status='unconfirmed')
        try:connection.settimeout(0.25);connection.sendall(json.dumps(response,separators=(',',':')).encode()+b'\n')
        except OSError:pass


def inherited_listener(policy,kind,fd=3):
    policy.assert_enabled()
    if os.environ.get('LISTEN_PID')!=str(os.getpid()) or os.environ.get('LISTEN_FDS')!='1':raise Unavailable('activation')
    listener=socket.socket(fileno=fd)
    if listener.type!=socket.SOCK_STREAM or not listener.getsockopt(socket.SOL_SOCKET,socket.SO_ACCEPTCONN):raise Unavailable('listener')
    if kind=='control':
        info=os.lstat(CONTROL)
        if listener.family!=socket.AF_UNIX or listener.getsockname()!=CONTROL or not stat.S_ISSOCK(info.st_mode) or info.st_uid!=0 or info.st_gid!=policy.config['control_gid'] or stat.S_IMODE(info.st_mode)!=0o660 or info.st_nlink!=1:raise Unavailable('control_endpoint')
    elif kind=='admission':
        if listener.family!=socket.AF_INET or listener.getsockname()!=('127.0.0.1',991):raise Unavailable('admission_endpoint')
    else:raise Unavailable('listener')
    return listener


def readiness_client(policy,job,attempt,operation,admission):
    policy.assert_enabled()
    if policy.role!='db' or operation not in ('refresh','renew') or not positive(job) or not positive(attempt):raise Unavailable('client')
    # Validate every ancestor and exact socket ownership before connecting.
    io=RootIO();io.file(CONFIG)
    fd=os.open('/',os.O_RDONLY|os.O_DIRECTORY)
    try:
        for part in Path(CONTROL).parent.parts[1:]:
            child=os.open(part,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW,dir_fd=fd);os.close(fd);fd=child;info=os.fstat(fd)
            if info.st_uid!=0 or info.st_mode&0o022:raise Unavailable('socket_parent')
        info=os.stat('control.sock',dir_fd=fd,follow_symlinks=False)
        if not stat.S_ISSOCK(info.st_mode) or info.st_uid!=0 or info.st_gid!=policy.config['control_gid'] or stat.S_IMODE(info.st_mode)!=0o660 or info.st_nlink!=1:raise Unavailable('socket')
    finally:os.close(fd)
    with socket.socket(socket.AF_UNIX,socket.SOCK_STREAM) as connection:
        deadline=time.monotonic()+4
        connection.settimeout(4);connection.connect(CONTROL)
        if peer(connection)!=0:raise Unavailable('root_peer')
        connection.sendall(json.dumps(dict(version=1,operation=operation,job_id=job,attempt_id=attempt)).encode()+b'\n')
        raw=bytearray()
        while b'\n' not in raw and len(raw)<=4096:
            remaining=deadline-time.monotonic()
            if remaining<=0:raise Unavailable('reply_timeout')
            connection.settimeout(remaining)
            part=connection.recv(4097-len(raw))
            if not part:raise Unavailable('reply')
            raw.extend(part)
        if not raw.endswith(b'\n') or raw.count(b'\n')!=1:raise Unavailable('reply')
        value=decode(bytes(raw[:-1]),4096)
        if type(value) is not dict or set(value)!={'version','status','binding'} or type(value['version']) is not int or value['version']!=1 or value['status']!='confirmed':raise Unavailable('reply')
        binding=admission.binding(value['binding'])
        if binding['job_id']!=job or binding['attempt_id']!=attempt:raise Unavailable('binding')
        current=admission.validate_evidence(admission.ReadinessStore(READY).read(binding['service_id']),admission.BootClock())
        if binding!=current:raise Unavailable('readiness')
        policy.assert_enabled();return binding


def provision_held(request,authority,targets,factory,install,fpm):
    """One composed held operation; callbacks are internal accepted components."""
    attempt=fpm.prep.Request(request['job_id'],request['attempt_id'])
    snapshot=fpm.current_snapshot(authority,attempt,'start')
    if snapshot['type']!='service.provision':raise Unavailable('provision_intent_required')
    try:targets.resolve(snapshot,'start')
    except FileNotFoundError:
        with factory('prepare') as prepare:prepare(request)
    install()
    with factory('start') as start:return start(request)


def root_factory(policy,loaded):
    p=loaded['preparation_broker'];f=loaded['fpm_lifecycle'];sql=Sql(policy)
    class Runner(f.FpmCommandRunner):
        def allowed(self,argv,payload):
            # The legacy preparation runner also permits a root PHP reader.
            # Composition always drops SQL helpers to the restricted DB role.
            if argv and argv[0]=='/usr/bin/php':return False
            return super().allowed(argv,payload) or p.CommandRunner.allowed(self,argv,payload)
    @contextlib.contextmanager
    def factory(operation):
        if operation in RENEWAL_OPERATIONS:raise Unavailable('frontend_observer_unavailable')
        policy.assert_enabled();runner=Runner(policy)
        if operation=='provision-held':
            def held(request):
                attempt=p.Request(request['job_id'],request['attempt_id'])
                authority=Authority(sql);targets=f.PreparedTargets()
                def install():
                    a=loaded['fpm_artifacts'];journal=None;files=None
                    try:
                        journal=f.ArtifactJournal(f.ARTIFACT_STATE);files=a.Files()
                        installer=a.Installer(authority,targets,journal,files,backend=a.Backend(a.Runner(policy)),policy=policy)
                        installer.ensure(attempt)
                    finally:
                        if files is not None:files.close()
                        if journal is not None:journal.close()
                return provision_held(request,authority,targets,factory,install,f)
            yield held
        elif operation=='prepare':
            if policy.accepted['unpublished_root']!=policy.io.inventory() or policy.accepted['unpublished_root'].get('inventory_confirmed') is not True:raise Unavailable('unpublished_inventory_required')
            registry=None;filesystem=None
            try:
                registry=p.Registry(p.REGISTRY);filesystem=p.NativeFilesystem(p.SITES)
                broker=p.Broker(policy,Authority(sql,True),registry,p.NativeAccounts(runner),filesystem,p.UnpublishedGuard(runner))
                yield lambda request:broker.prepare(p.Request(request['job_id'],request['attempt_id']))
            finally:
                if filesystem is not None:filesystem.close()
                if registry is not None:registry.close()
        else:
            journal=None;publisher=None
            try:
                journal=f.Journal(FPM_STATE);publisher=f.Publisher(READY,group=policy.config['readiness_gid'])
                lifecycle=f.Lifecycle(Authority(sql),f.PreparedTargets(),journal,publisher,f.SystemBackend(runner),policy=policy)
                yield lambda request:lifecycle.run(p.Request(request['job_id'],request['attempt_id']),'refresh' if operation=='renew' else operation,renew=operation=='renew')
            finally:
                if publisher is not None:publisher.close()
                if journal is not None:journal.close()
    return factory


def serve(policy,kind,loaded):
    listener=inherited_listener(policy,kind);limits={key:threading.BoundedSemaphore(2 if kind=='control' else 4) for key in ('worker','db')}
    factory=root_factory(policy,loaded) if kind=='control' else None
    class Primary:
        def current(self,request):return Sql(policy).call('admit',request,0.7)
    admission=loaded['request_admission'].Admission(Primary(),loaded['request_admission'].ReadinessStore(READY),enabled=True)
    def handle(connection,limit):
        try:
            if kind=='control':control_connection(connection,policy,factory)
            else:
                policy.assert_enabled();loaded['request_admission'].serve_fastcgi(connection,admission)
        except BaseException:connection.close()
        finally:limit.release()
    while True:
        policy.assert_enabled();connection,_=listener.accept()
        try:category='db' if kind=='control' and peer(connection)==policy.config['db_uid'] else 'worker'
        except Exception:connection.close();continue
        limit=limits[category]
        if not limit.acquire(blocking=False):connection.close();continue
        threading.Thread(target=handle,args=(connection,limit),daemon=True).start()


def monitor_cycle(policy,sql,clock=time.monotonic):
    policy.assert_enabled();started=clock();rows=sql.call('candidates',dict(version=1),1)
    if type(rows) is not list or len(rows)>policy.config['max_services']:raise Unavailable('capacity_exceeded')
    requests=[]
    for row in rows:
        if type(row) is not dict or set(row)!={'job_id','attempt_id'} or not all(positive(value) for value in row.values()):raise Unavailable('candidate')
        requests.append(row)
    if len({(row['job_id'],row['attempt_id']) for row in requests})!=len(requests):raise Unavailable('candidate')
    deadline=started+4;pool=ThreadPoolExecutor(max_workers=2);pending=set();items=iter(requests)
    def submit_one():
        remaining=deadline-clock()
        if remaining<=0:raise Unavailable('renewal_capacity_unconfirmed')
        try:row=next(items)
        except StopIteration:return False
        pending.add(pool.submit(sql.call,'publish',dict(row,version=1),remaining));return True
    try:
        submit_one();submit_one()
        while pending:
            remaining=deadline-clock()
            if remaining<=0:raise Unavailable('renewal_capacity_unconfirmed')
            done,_=wait(pending,timeout=remaining,return_when=FIRST_COMPLETED)
            if not done:raise Unavailable('renewal_capacity_unconfirmed')
            for future in done:
                pending.remove(future);future.result();submit_one()
        if clock()>=deadline:raise Unavailable('renewal_capacity_unconfirmed')
    finally:
        for future in pending:future.cancel()
        pool.shutdown(wait=False,cancel_futures=True)

    return len(requests)



def frontend_request(stream,deadline):
    """Single bounded line plus EOF; parent must close stdin after the frame."""
    raw=bytearray();fd=stream.fileno();os.set_blocking(fd,False)
    with selectors.DefaultSelector() as selector:
        selector.register(fd,selectors.EVENT_READ)
        while True:
            remaining=deadline-time.monotonic()
            if remaining<=0:raise Unavailable('frontend_input_timeout')
            if not selector.select(remaining):raise Unavailable('frontend_input_timeout')
            part=os.read(fd,4097-len(raw))
            if not part:break
            raw.extend(part)
            if len(raw)>4096:raise Unavailable('frontend_input_limit')
    if not raw.endswith(b'\n') or raw.count(b'\n')!=1:raise Unavailable('frontend_input_frame')
    return decode(bytes(raw[:-1]),4096)


def main():
    if not sys.flags.isolated or not sys.flags.no_site or not sys.dont_write_bytecode or __file__!=BUNDLE+'/control_plane.py':raise Unavailable('trusted_launch_required')
    deadline=time.monotonic()+4
    command=sys.argv[1:]  # No configuration/path/UID/command arguments.
    role='worker' if command==['client-frontend-renewal'] else 'root' if command in (['control'],['check-root']) else 'admission' if command==['admission'] else 'db'
    policy=Policy(role);loaded=modules(policy)
    if command==['client-frontend-renewal']:
        if policy.config.get('frontend_read_version')!=1:raise Unavailable('frontend_client_profile')
        request=frontend_request(sys.stdin.buffer,deadline)
        module=frontend_client_module(policy)
        print(json.dumps(module.Connector(policy).call(request,deadline=deadline),separators=(',',':')))
        return
    if command==['check-root']:return
    if command==['control']:serve(policy,'control',loaded)
    elif command==['admission']:serve(policy,'admission',loaded)
    elif command==['monitor']:
        while True:
            try:monitor_cycle(policy,Sql(policy))
            except Exception:
                print('native_renewal_unconfirmed',file=sys.stderr);raise Unavailable('monitor_failed')
            time.sleep(0.5)
    elif len(command)==4 and command[:2] in (['client','refresh'],['client','renew']):
        if any(not value.isascii() or not value.isdigit() or str(int(value))!=value for value in command[2:]):raise Unavailable('client')
        print(json.dumps(readiness_client(policy,int(command[2]),int(command[3]),command[1],loaded['request_admission'])))
    else:raise Unavailable('command')


if __name__=='__main__':
    try:main()
    except BaseException:
        print('native_control_unavailable',file=sys.stderr);raise SystemExit(78)
