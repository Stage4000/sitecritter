"""Native FPM lifecycle/readiness SOURCE. No executable activation entry.

System operations are real adapters but default authorization is unavailable.
Tests substitute system I/O/commands and use nonroot owned publication fixtures.
"""
if __name__ == "__main__":
    print('{"version":1,"status":"execution_disabled"}')
    raise SystemExit(78)

import contextlib
import dataclasses
import hashlib
import json
import os
from pathlib import Path
import re
import socket
import stat
import struct
import time
import uuid
import preparation_broker as prep
import request_admission as admission

PROPERTIES=("LoadState","ActiveState","SubState","MainPID","InvocationID","ControlGroup","FragmentPath","DropInPaths","NeedDaemonReload","KillMode","MemoryMax","TasksMax")

RELAY_PROPERTIES = ("LoadState", "ActiveState", "SubState", "FragmentPath", "DropInPaths",
                    "NeedDaemonReload", "Names", "Id", "Transient")
RELAY_SOCKET_PROPERTIES = RELAY_PROPERTIES + ("Listen",)
RELAY_SERVICE_PROPERTIES = RELAY_PROPERTIES + ("MainPID", "ControlGroup")
DATABASE_SOCKET = "/run/sitecritter-sql/mariadb.sock"
DATABASE_MODULES = (
    ("mysqlnd_sha256", "/usr/lib/php/20230831/mysqlnd.so"),
    ("pdo_sha256", "/usr/lib/php/20230831/pdo.so"),
    ("pdo_mysql_sha256", "/usr/lib/php/20230831/pdo_mysql.so"),
)
NOBLE_PHP_FPM = "/usr/sbin/php-fpm8.3"
RESOLUTE_RUNTIME = "ubuntu-26.04-php8.5"
RESOLUTE_PHP_FPM = "/usr/sbin/php-fpm8.5"
RESOLUTE_DATABASE_MODULES = (
    ("mysqlnd_sha256", "/usr/lib/php/20250925/mysqlnd.so"),
    ("pdo_sha256", "/usr/lib/php/20250925/pdo.so"),
    ("pdo_mysql_sha256", "/usr/lib/php/20250925/pdo_mysql.so"),
)
PING_CACHE_HEADERS={
    "expires":"Thu, 01 Jan 1970 00:00:00 GMT",
    "cache-control":"no-cache, no-store, must-revalidate, max-age=0",
}


class UnavailablePolicy:
    def assert_enabled(self): raise prep.Refused("fpm_execution_unavailable")


@dataclasses.dataclass(frozen=True)
class DatabaseProfile:
    mysqlnd_sha256: str
    pdo_sha256: str
    pdo_mysql_sha256: str
    relay_binary_sha256: str

    def __post_init__(self):
        values = (self.mysqlnd_sha256, self.pdo_sha256, self.pdo_mysql_sha256, self.relay_binary_sha256)
        if any(type(value) is not str or re.fullmatch(r"[a-f0-9]{64}", value) is None for value in values):
            raise prep.Refused("invalid_tenant_database_profile")

    @classmethod
    def from_record(cls, value):
        if type(value) is not dict or set(value) != {field.name for field in dataclasses.fields(cls)}:
            raise prep.Refused("invalid_tenant_database_profile")
        return cls(**value)


@dataclasses.dataclass(frozen=True)
class Target:
    service_id: int
    customer_id: int
    uid: int
    gid: int
    frontend_uid: int
    frontend_gid: int
    binary_sha256: str
    database: DatabaseProfile | None = None
    runtime_abi: str | None = None

    def __post_init__(self):
        if (not all(prep.positive(v) for v in (self.service_id,self.customer_id,self.uid,self.gid,self.frontend_uid,self.frontend_gid))
                or self.uid<10000 or max(self.uid,self.gid,self.frontend_uid,self.frontend_gid)>2**31-2
                or self.uid!=self.gid or self.uid==self.frontend_uid or self.gid==self.frontend_gid
                or type(self.binary_sha256) is not str or re.fullmatch(r"[a-f0-9]{64}",self.binary_sha256) is None
                or (self.database is not None and type(self.database) is not DatabaseProfile)
                or (self.runtime_abi is not None and (self.runtime_abi != RESOLUTE_RUNTIME or self.database is None))):
            raise prep.Refused("invalid_target")

    @classmethod
    def from_approval(cls, value, version):
        bare = {field.name for field in dataclasses.fields(cls)} - {"database", "runtime_abi"}
        if type(version) is not int or version not in (1, 2, 3) or type(value) is not dict:
            raise prep.Refused("artifact_approval_required")
        if version == 1 and set(value) == bare:
            return cls(**value)
        if version == 2 and set(value) == bare | {"database"}:
            return cls(**dict(value, database=DatabaseProfile.from_record(value["database"])))
        if version == 3 and set(value) == bare | {"database", "runtime_abi"} and value["runtime_abi"] == RESOLUTE_RUNTIME:
            return cls(**dict(value, database=DatabaseProfile.from_record(value["database"])))
        raise prep.Refused("artifact_approval_required")

    @property
    def fpm_binary(self):
        return RESOLUTE_PHP_FPM if self.runtime_abi == RESOLUTE_RUNTIME else NOBLE_PHP_FPM

    @property
    def database_modules(self):
        return RESOLUTE_DATABASE_MODULES if self.runtime_abi == RESOLUTE_RUNTIME else DATABASE_MODULES

    @property
    def runtime(self): return prep.Target(self.service_id,self.customer_id,prep.SITES)
    @property
    def unit(self): return f"sitecritter-fpm-{self.service_id}.service"
    @property
    def fragment(self): return "/etc/systemd/system/"+self.unit
    @property
    def config(self): return f"/etc/sitecritter/fpm/service-{self.service_id}.conf"
    @property
    def socket(self): return f"/run/sitecritter-fpm/scsite_{self.service_id}.sock"
    @property
    def cgroup(self): return "/system.slice/"+self.unit


def unit_text(target):
    base=target.runtime.base
    extensions = "" if target.database is None else "".join(" -d extension=" + path for _, path in target.database_modules)
    return f"""# Native source only; no installation or activation.
[Unit]
Description=SiteCritter isolated PHP service {target.service_id}
[Service]
Type=exec
ExecStart=/usr/bin/env -i PATH=/usr/sbin:/usr/bin LANG=C {target.fpm_binary} -n{extensions} -F -y {target.config}
Restart=no
KillMode=control-group
SendSIGKILL=yes
TimeoutStartSec=5s
TimeoutStopSec=3s
MemoryMax=256M
TasksMax=16
CPUQuota=100%
Delegate=no
NoNewPrivileges=yes
PrivateTmp=yes
PrivateDevices=yes
ProtectHome=yes
ProtectSystem=strict
RestrictAddressFamilies=AF_UNIX
ReadWritePaths={base}/public {base}/data /run/sitecritter-fpm /var/log/sitecritter/fpm
""".encode()


def fpm_text(target):
    base=target.runtime.base;identity=f"scsite_{target.service_id}"
    config = f"""; Standalone native source. No include, global php.ini or extension loading.
[global]
pid = /run/sitecritter-fpm/service-{target.service_id}.pid
error_log = /var/log/sitecritter/fpm/service-{target.service_id}.log
daemonize = no
[sitecritter_{target.service_id}]
user = {identity}
group = {identity}
listen = {target.socket}
listen.owner = www-data
listen.group = www-data
listen.mode = 0600
pm = ondemand
pm.max_children = 2
pm.process_idle_timeout = 10s
pm.max_requests = 500
ping.path = /__sitecritter_health
ping.response = {target.runtime.fingerprint}
request_terminate_timeout = 60s
request_terminate_timeout_track_finished = yes
rlimit_core = 0
chroot = {base}
chdir = /public
clear_env = yes
catch_workers_output = no
security.limit_extensions = .php
php_admin_value[memory_limit] = 128M
php_admin_value[open_basedir] = /public:/data
php_admin_value[upload_tmp_dir] = /data/tmp
php_admin_value[sys_temp_dir] = /data/tmp
php_admin_value[session.save_path] = /data/sessions
php_admin_value[session.save_handler] = files
php_admin_value[error_log] = /data/php-error.log
php_admin_value[cgi.fix_pathinfo] = 0
php_admin_value[opcache.file_cache] = ""
php_admin_flag[opcache.enable] = off
php_admin_flag[display_errors] = off
php_admin_flag[log_errors] = on
php_admin_flag[expose_php] = off
php_admin_flag[allow_url_include] = off
"""
    if target.database is not None:
        config = config.replace("No include, global php.ini or extension loading.", "Only pinned database extensions.")
        socket_directory = DATABASE_SOCKET.rsplit("/", 1)[0]
        config = config.replace("open_basedir] = /public:/data", f"open_basedir] = /public:/data:{socket_directory}")
        config += f"php_admin_value[pdo_mysql.default_socket] = {DATABASE_SOCKET}\n"
    return config.encode()


class FpmCommandRunner(prep.CommandRunner):
    def allowed(self,argv,payload):
        if payload:return False
        if len(argv)==4 and argv[:2] in (["/usr/bin/systemctl","start"],["/usr/bin/systemctl","stop"]) and argv[2]=="--":
            return re.fullmatch(r"sitecritter-fpm-[1-9][0-9]{0,18}\.service",argv[3]) is not None
        if len(argv) == 4 and argv[:2] == ["/usr/bin/systemctl", "show"]:
            relay = re.fullmatch(r"sitecritter-tenant-sql-[1-9][0-9]{0,18}\.(socket|service)", argv[2])
            if relay is not None:
                expected = RELAY_SOCKET_PROPERTIES if relay[1] == "socket" else RELAY_SERVICE_PROPERTIES
                return argv[3] == "--property=" + ",".join(expected)
        return (len(argv)==4 and argv[:2]==["/usr/bin/systemctl","show"]
                and re.fullmatch(r"sitecritter-fpm-[1-9][0-9]{0,18}\.service",argv[2]) is not None
                and argv[3]=="--property="+",".join(PROPERTIES))


def properties(raw,expected=PROPERTIES):
    if not isinstance(raw,bytes) or len(raw)>8192:raise prep.Refused("invalid_unit_observation")
    lines=raw.decode("ascii").splitlines()
    if any("=" not in line for line in lines):raise prep.Refused("invalid_unit_observation")
    values=prep.no_duplicates(line.split("=",1) for line in lines)
    if set(values)!=set(expected):raise prep.Refused("incomplete_unit_observation")
    return values


class SystemIO:
    """Fixed derived paths only. No cached health or fixture/environment mode."""
    def file(self,path,limit=65536):return prep.trusted_file(path,limit,False)
    def proc(self,pid,leaf):
        if not prep.positive(pid) or leaf not in ("stat","status","cgroup"):raise prep.Refused("invalid_proc")
        with open(f"/proc/{pid}/{leaf}","rb",buffering=0) as stream:
            raw=stream.read(65537)
        if len(raw)>65536:raise prep.Refused("proc_limit")
        return raw
    def executable(self,pid):return os.readlink(f"/proc/{pid}/exe")
    def cgroup(self,target,leaf):
        if leaf not in ("cgroup.procs","cgroup.events"):raise prep.Refused("invalid_cgroup")
        try:
            with open("/sys/fs/cgroup"+target.cgroup+"/"+leaf,"rb",buffering=0) as stream:raw=stream.read(4097)
        except FileNotFoundError:return None
        if len(raw)>4096:raise prep.Refused("cgroup_limit")
        return raw
    def socket_info(self,target):
        prep.trusted_directory("/run/sitecritter-fpm",0o755)
        try:info=os.stat(target.socket,follow_symlinks=False)
        except FileNotFoundError:return None
        if (not stat.S_ISSOCK(info.st_mode) or info.st_uid!=target.frontend_uid or info.st_gid!=target.frontend_gid
                or stat.S_IMODE(info.st_mode)!=0o600 or info.st_nlink!=1):raise prep.Refused("socket_identity")
        return (info.st_dev,info.st_ino)


class PreparedTargets:
    """Root-only prepared registry + root-approved binary fingerprint.

    Nothing supplied by a worker chooses an account, path, executable or config.
    The manifest and registry must be separately installed/accepted; this task
    never creates either. Application-writable code is never loaded as root.
    """
    def __init__(self, *, runtime_abi=None):
        if runtime_abi not in (None, RESOLUTE_RUNTIME):
            raise prep.Refused("target_runtime_unavailable")
        self.runtime_abi = runtime_abi

    def resolve(self,snapshot,operation,*,frontend_generation=None):
        if operation not in ('start','stop','refresh'):raise prep.Refused("invalid_operation")
        sid=snapshot['service_id']
        if not prep.positive(sid):raise prep.Refused("invalid_target")
        manifest=prep.decode(prep.trusted_file(f"/etc/sitecritter/fpm-targets/service-{sid}.json"))
        target=self.resolve_manifest(snapshot,operation,manifest)
        if operation!='stop':require_installed_artifacts(target,frontend_generation=frontend_generation)
        return target

    @contextlib.contextmanager
    def lease(self,target,operation):
        # Configuration reload is manager-wide; serialize start/health with every
        # coordinated publication, not only this service's writes. Stop is kept
        # outside this gate so broken installation state cannot prevent denial.
        if operation not in ('start','refresh'):raise prep.Refused('invalid_operation')
        journal=open_artifact_journal()
        try:
            with journal.lease(0),journal.lease(target.service_id):
                journal.assert_clear()
                if not journal.installed(target):raise prep.Refused('artifact_installation_not_confirmed')
                yield
        finally:journal.close()

    def resolve_manifest(self,snapshot,operation,manifest):
        """Verify preparation against independent approved data, without installing it."""
        if operation not in ('start','stop','refresh'):raise prep.Refused("invalid_operation")
        sid,cid=snapshot['service_id'],snapshot['customer_id']
        if not prep.positive(sid) or not prep.positive(cid):raise prep.Refused("invalid_target")
        keys = {"version", "service_id", "customer_id", "binary_sha256"}
        version = manifest.get("version") if type(manifest) is dict else None
        expected = (keys if version == 1 else keys | {"database"}) | ({"runtime_abi"} if version == 3 else set())
        if (type(version) is not int or version not in (1, 2, 3)
                or set(manifest) != expected
                or (version == 3 and manifest["runtime_abi"] != RESOLUTE_RUNTIME)
                or manifest.get("runtime_abi") != self.runtime_abi
                or not prep.positive(manifest["service_id"]) or not prep.positive(manifest["customer_id"])
                or manifest["service_id"] != sid or manifest["customer_id"] != cid):
            raise prep.Refused("target_acceptance_required")
        database = DatabaseProfile.from_record(manifest["database"]) if version in (2, 3) else None
        import pwd
        import grp
        prep.trusted_directory(prep.REGISTRY,0o700)
        # A health read must never bootstrap a missing preparation ledger.
        fd=os.open(prep.REGISTRY+'/registry.sqlite',os.O_RDONLY|os.O_NOFOLLOW)
        try:
            info=os.fstat(fd)
            if not stat.S_ISREG(info.st_mode) or info.st_uid!=0 or stat.S_IMODE(info.st_mode)!=0o600 or info.st_nlink!=1:raise prep.Refused("preparation_registry_untrusted")
        finally:os.close(fd)
        registry=prep.Registry(prep.REGISTRY)
        filesystem=None
        try:
            row=registry.db.execute('SELECT target,uid,gid FROM tenants WHERE service=?',(sid,)).fetchone()
            if row is None:raise prep.Refused("preparation_missing")
            target=Target(sid,cid,row[1],row[2],pwd.getpwnam('www-data').pw_uid,grp.getgrnam('www-data').gr_gid,
                          manifest['binary_sha256'],database,self.runtime_abi)
            if row[0]!=target.runtime.fingerprint:raise prep.Refused("prepared_target_rebound")
            # Suspension must not depend on tenant-writable directory health or
            # application website paths. Root ledger + manifest bind the unit.
            if operation=='stop':return target
            if snapshot['website_path'] not in (None,target.runtime.base+'/public'):raise prep.Refused("prepared_target_rebound")
            filesystem=prep.NativeFilesystem(prep.SITES);accounts=prep.NativeAccounts(None)
            verify_prepared_resources(target,registry,filesystem,accounts)
            return target
        finally:
            if filesystem is not None:filesystem.close()
            registry.close()


def verify_prepared_resources(target,registry,filesystem,accounts):
    """Shared observation boundary, without choosing identities or granting effects."""
    specs=target.runtime.specs(target.uid,target.gid,target.frontend_gid)
    for step in prep.STEPS:
        spec=specs[step];record=registry.resource(target.service_id,step)
        actual=filesystem.observe(spec) if spec['kind']=='directory' else accounts.observe(spec)
        if (record is None or record[1]!='ready' or record[0]!=prep.canonical(spec)
                or actual is None or record[2]!=prep.canonical(actual)):raise prep.Refused('preparation_not_verified')


def process(io,pid,target,master=False,*,executable=None,cgroup=None):
    executable = target.fpm_binary if executable is None else executable
    raw=io.proc(pid,"stat").decode("ascii")
    # comm can contain spaces and parentheses; starttime is field22.
    end=raw.rfind(") ");fields=raw[end+2:].split()
    if end<0 or raw.split(" ",1)[0]!=str(pid) or len(fields)<20 or fields[0] not in ("R","S") or not fields[19].isdigit():raise prep.Refused("process_identity")
    status=io.proc(pid,"status").decode("ascii").splitlines()
    uids=[line.split()[1:] for line in status if line.startswith("Uid:")]
    gids=[line.split()[1:] for line in status if line.startswith("Gid:")]
    groups=[line.split()[1:] for line in status if line.startswith("Groups:")]
    privilege=[line.split()[1:] for line in status if line.startswith("NoNewPrivs:")]
    capabilities=[line.split()[1:] for line in status if line.startswith("CapEff:")]
    uid,gid=(0,0) if master else (target.uid,target.gid)
    if (uids!=[[str(uid)]*4] or gids!=[[str(gid)]*4] or len(groups)!=1 or any(value!=str(gid) for value in groups[0])
            or privilege!=[['1']] or (not master and capabilities!=[['0000000000000000']])):raise prep.Refused("process_credentials")
    if io.proc(pid,"cgroup")!=f"0::{cgroup or target.cgroup}\n".encode() or io.executable(pid)!=executable:raise prep.Refused("process_scope")
    return (pid,int(fields[19]))


class FpmPing:
    def probe(self,target,pid):
        deadline=time.clock_gettime_ns(time.CLOCK_BOOTTIME)+1_000_000_000
        def budget(stream):
            seconds=(deadline-time.clock_gettime_ns(time.CLOCK_BOOTTIME))/1_000_000_000
            if seconds<=0:raise prep.Refused("ping_timeout")
            stream.settimeout(seconds)
        def record(kind,body):return struct.pack("!BBHHBB",1,kind,1,len(body),0,0)+body
        values={"REQUEST_METHOD":"GET","SCRIPT_NAME":"/__sitecritter_health","SCRIPT_FILENAME":"/__sitecritter_health","REQUEST_URI":"/__sitecritter_health","SERVER_PROTOCOL":"HTTP/1.1"}
        params=b"".join(bytes([len(k),len(v)])+k.encode()+v.encode() for k,v in values.items())
        with socket.socket(socket.AF_UNIX) as stream:
            budget(stream);stream.connect(target.socket)
            peer=struct.unpack("3i",stream.getsockopt(socket.SOL_SOCKET,socket.SO_PEERCRED,12))
            if peer!=(pid,0,0):raise prep.Refused("ping_peer")
            budget(stream);stream.sendall(record(1,b"\x00\x01"+bytes(6))+record(4,params)+record(4,b"")+record(5,b""))
            def exact(size):
                result=bytearray()
                while len(result)<size:
                    budget(stream);chunk=stream.recv(size-len(result))
                    if not chunk:raise prep.Refused("truncated_ping")
                    result.extend(chunk)
                return bytes(result)
            output=bytearray();ended=False;stdout_ended=False
            for _ in range(16):
                version,kind,rid,size,padding,reserved=struct.unpack("!BBHHBB",exact(8))
                if version!=1 or rid!=1 or reserved or size>4096:raise prep.Refused("ping_frame")
                body=exact(size);exact(padding)
                if kind==6:
                    if stdout_ended:raise prep.Refused("ping_stdout_order")
                    output.extend(body);stdout_ended=not body
                    if len(output)>4096:raise prep.Refused("ping_output_limit")
                elif kind==7:
                    if body:raise prep.Refused("ping_stderr")
                elif kind==3:
                    # PHP-FPM can finish its final STDOUT record directly with END_REQUEST.
                    # Its final three bytes are reserved, outside the exit statuses.
                    if len(body)!=8 or body[:5]!=bytes(5) or not output:raise prep.Refused("ping_end")
                    ended=True;break
                else:raise prep.Refused("ping_frame")
            if not ended:raise prep.Refused("ping_record_limit")
            return parse_ping(bytes(output),target)


def parse_ping(raw,target):
    if len(raw)>4096 or raw.count(b"\r\n\r\n")!=1:raise prep.Refused("ping_response")
    headers,body=raw.split(b"\r\n\r\n")
    pairs=[]
    for line in headers.decode("ascii").split("\r\n"):
        if ":" not in line:raise prep.Refused("ping_header")
        key,value=line.split(":",1);pairs.append((key.lower(),value.strip()))
    values=prep.no_duplicates(pairs)
    cache_headers={name:values[name] for name in PING_CACHE_HEADERS if name in values}
    if (set(values)-{"content-type","status",*PING_CACHE_HEADERS} or (cache_headers and cache_headers!=PING_CACHE_HEADERS)
            or values.get("status","200").split(" ",1)[0]!="200"
            or values.get("content-type","").lower() not in ("text/plain","text/plain; charset=utf-8","text/plain;charset=utf-8")
            or body!=target.runtime.fingerprint.encode()):raise prep.Refused("ping_response")
    return True


class SystemBackend:
    def __init__(self,runner,io=None,ping=None):self.runner=runner;self.io=io or SystemIO();self.ping=ping or FpmPing()
    def configuration(self,target):
        if (self.io.file(target.fragment)!=unit_text(target) or self.io.file(target.config)!=fpm_text(target)
                or hashlib.sha256(self.io.file(target.fpm_binary,32*1024*1024)).hexdigest()!=target.binary_sha256):raise prep.Refused("configuration_drift")
    def unit(self,target):
        self.configuration(target)
        values=properties(self.runner.run(["/usr/bin/systemctl","show",target.unit,"--property="+",".join(PROPERTIES)]))
        if (values['LoadState']!='loaded' or values['FragmentPath']!=target.fragment or values['DropInPaths'] or values['NeedDaemonReload']!='no'
                or values['KillMode']!='control-group' or values['MemoryMax']!='268435456' or values['TasksMax']!='16'):raise prep.Refused("effective_unit_drift")
        return values
    def database(self, target):
        if target.database is None:
            return
        import tenant_sql_socket as relay

        for name, path in target.database_modules:
            if hashlib.sha256(self.io.file(path, 64 * 1024 * 1024)).hexdigest() != getattr(target.database, name):
                raise prep.Refused("tenant_database_module_drift")

        relay.verify_prepared_transport(target, target.database.relay_binary_sha256)
        listener = relay.listener_identity(target)
        socket_running = relay_running = False
        for name, expected in relay.units(target).items():
            fragment = "/etc/systemd/system/" + name
            if self.io.file(fragment) != expected.encode():
                raise prep.Refused("tenant_database_relay_drift")
            is_socket = name.endswith(".socket")
            keys = RELAY_SOCKET_PROPERTIES if is_socket else RELAY_SERVICE_PROPERTIES
            state = properties(self.runner.run(["/usr/bin/systemctl", "show", name, "--property=" + ",".join(keys)]), keys)
            if (state["LoadState"] != "loaded" or state["FragmentPath"] != fragment or state["DropInPaths"]
                    or state["NeedDaemonReload"] != "no" or state["Names"] != name or state["Id"] != name
                    or state["Transient"] != "no"):
                raise prep.Refused("tenant_database_effective_relay_drift")
            if is_socket:
                if (state["ActiveState"] != "active" or state["SubState"] not in ("listening", "running")
                        or state["Listen"] != f"{relay.endpoint(target)} (Stream)"):
                    raise prep.Refused("tenant_database_listener_unavailable")
                socket_running = state["SubState"] == "running"
            else:
                relay_running = self.relay_process(target, relay.PROXY, name, state)
        if socket_running and not relay_running:
            raise prep.Refused("tenant_database_relay_unavailable")
        if listener != relay.listener_identity(target):
            raise prep.Refused("tenant_database_listener_changed")

    def relay_process(self, target, executable, name, state):
        pair = (state["ActiveState"], state["SubState"])
        if pair == ("inactive", "dead") and state["MainPID"] == "0" and not state["ControlGroup"]:
            return False  # Socket activation may leave the approved relay idle.
        cgroup = "/system.slice/" + name
        if (pair != ("active", "running") or state["ControlGroup"] != cgroup
                or re.fullmatch(r"[1-9][0-9]*", state["MainPID"]) is None or int(state["MainPID"]) <= 1):
            raise prep.Refused("tenant_database_relay_unavailable")
        process(self.io, int(state["MainPID"]), target, executable=executable, cgroup=cgroup)
        return True

    def change(self,target,operation):
        if operation not in ("start","stop"):raise prep.Refused("operation")
        self.unit(target)  # Revalidate accepted configuration before the effect.
        if operation == "start":
            self.database(target)
        self.runner.run(["/usr/bin/systemctl",operation,"--",target.unit])
    def healthy(self,target):
        self.database(target)
        before=self.unit(target)
        if (before['ActiveState']!='active' or before['SubState']!='running' or before['ControlGroup']!=target.cgroup
                or re.fullmatch(r"[0-9a-f]{32}",before['InvocationID']) is None or re.fullmatch(r"[1-9][0-9]*",before['MainPID']) is None):raise prep.Refused("unit_not_running")
        pid=int(before['MainPID'])
        if pid<=1:raise prep.Refused("invalid_master_pid")
        identity=process(self.io,pid,target,True);node=self.io.socket_info(target)
        if node is None:raise prep.Refused("missing_socket")
        if self.ping.probe(target,pid) is not True:raise prep.Refused("ping_unconfirmed")
        after=self.unit(target)
        if before!=after or identity!=process(self.io,pid,target,True) or node!=self.io.socket_info(target):raise prep.Refused("runtime_changed_during_ping")
        raw=self.io.cgroup(target,"cgroup.procs")
        if raw is None:raise prep.Refused("missing_cgroup")
        pids=raw.decode("ascii").split()
        if not 2<=len(pids)<=16 or len(set(pids))!=len(pids) or any(re.fullmatch(r"[1-9][0-9]*",v) is None for v in pids) or str(pid) not in pids:raise prep.Refused("process_inventory")
        workers=[process(self.io,int(value),target) for value in pids if int(value)!=pid]
        if self.io.cgroup(target,"cgroup.events")!=b"populated 1\nfrozen 0\n":raise prep.Refused("cgroup_not_live")
        self.database(target)
        return dict(master=identity,workers=workers,invocation=before['InvocationID'],socket=node)
    def stopped(self,target):
        before=self.unit(target)
        if before['ActiveState']!='inactive' or before['SubState']!='dead' or before['MainPID']!='0' or before['ControlGroup'] not in ('',target.cgroup):raise prep.Refused("stop_unconfirmed")
        if self.io.cgroup(target,"cgroup.procs") not in (None,b"") or self.io.cgroup(target,"cgroup.events") not in (None,b"populated 0\nfrozen 0\n") or self.io.socket_info(target) is not None:raise prep.Refused("stop_resources_remain")
        if self.unit(target)!=before:raise prep.Refused("stop_changed")
        return True


class Journal(prep.Registry):
    """Separate root-only directory, durable floors and never-unlinked leases."""
    def __init__(self,directory,owner=0):
        first=not os.path.lexists(str(Path(directory)/"registry.sqlite"))
        super().__init__(directory,owner)
        try:
            if first:
                self.db.execute("CREATE TABLE fpm(service INTEGER PRIMARY KEY, customer INTEGER NOT NULL, fingerprint TEXT NOT NULL, job INTEGER NOT NULL, attempt INTEGER NOT NULL, generation INTEGER NOT NULL, phase TEXT NOT NULL, binding TEXT NOT NULL)")
            elif self.db.execute("SELECT name FROM sqlite_master WHERE type='table' AND name='fpm'").fetchall()!=[("fpm",)]:raise prep.Refused("lifecycle_registry_reconciliation_required")
        except BaseException:self.close();raise
    def row(self,service):
        return self.db.execute("SELECT customer,fingerprint,job,attempt,generation,phase,binding FROM fpm WHERE service=?",(service,)).fetchone()
    def reserve(self,target,request,hosts,epoch):
        self.db.execute("BEGIN IMMEDIATE")
        try:
            row=self.row(target.service_id)
            if row and (row[0]!=target.customer_id or row[1]!=target.runtime.fingerprint or (request.job_id,request.attempt_id)<(row[2],row[3])):raise prep.Refused("stale_or_rebound")
            generation=1 if row is None else row[4]+1
            if generation>prep.MAX_ID:raise prep.Refused("generation_exhausted")
            bind=dict(service_id=target.service_id,customer_id=target.customer_id,job_id=request.job_id,attempt_id=request.attempt_id,generation=generation,intent_epoch=epoch,target_fingerprint=target.runtime.fingerprint,hosts_sha256=hosts)
            admission.binding(bind)
            self.db.execute("INSERT OR REPLACE INTO fpm VALUES(?,?,?,?,?,?,?,?)",(target.service_id,target.customer_id,target.runtime.fingerprint,request.job_id,request.attempt_id,generation,'holding',prep.canonical(bind)))
            self.db.execute("COMMIT");return bind
        except BaseException:self.db.execute("ROLLBACK");raise
    def phase(self,bind,phase):
        changed=self.db.execute("UPDATE fpm SET phase=? WHERE service=? AND generation=? AND binding=?",(phase,bind['service_id'],bind['generation'],prep.canonical(bind)))
        if changed.rowcount!=1:raise prep.Refused("publication_fenced")
    def current(self,bind,phases):
        row=self.row(bind['service_id'])
        return row is not None and row[4]==bind['generation'] and row[5] in phases and row[6]==prep.canonical(bind)


ARTIFACT_STATE='/var/lib/sitecritter/fpm-artifacts'


def artifact_files(target):
    manifest=dict(version=1,service_id=target.service_id,customer_id=target.customer_id,binary_sha256=target.binary_sha256)
    if target.database is not None:
        manifest.update(version=2, database=dataclasses.asdict(target.database))
    if target.runtime_abi is not None:
        manifest.update(version=3, runtime_abi=target.runtime_abi)
    return {target.config:(fpm_text(target),0o644),target.fragment:(unit_text(target),0o644),
            f"/etc/sitecritter/fpm-targets/service-{target.service_id}.json":((prep.canonical(manifest)+'\n').encode(),0o600)}


def artifact_plan(target):
    record = dataclasses.asdict(target)
    if target.database is None:
        del record["database"]
    if target.runtime_abi is None:
        del record["runtime_abi"]
    return dict(target=record,files={path:hashlib.sha256(raw).hexdigest() for path,(raw,mode) in artifact_files(target).items()})


class ArtifactJournal(prep.Registry):
    """A separate private journal. Pending installation blocks every coordinated reload."""
    def __init__(self,directory,owner=0):
        first=not os.path.lexists(str(Path(directory)/'registry.sqlite'))
        super().__init__(directory,owner)
        try:
            if first:self.db.execute('CREATE TABLE artifacts(service INTEGER PRIMARY KEY,job INTEGER NOT NULL,attempt INTEGER NOT NULL,plan TEXT NOT NULL,phase TEXT NOT NULL)')
            elif self.db.execute("SELECT name FROM sqlite_master WHERE type='table' AND name='artifacts'").fetchall()!=[('artifacts',)]:raise prep.ReconciliationRequired('artifact_journal_reconciliation_required')
        except BaseException:self.close();raise
    def row(self,service):return self.db.execute('SELECT job,attempt,plan,phase FROM artifacts WHERE service=?',(service,)).fetchone()
    def assert_clear(self,frontend_generation=None):
        if frontend_generation is not None and not prep.positive(frontend_generation):raise prep.Refused('frontend_guard_token')
        if self.db.execute("SELECT name FROM sqlite_master WHERE type='table' AND name='frontend_guard'").fetchone():
            rows=self.db.execute('SELECT generation,phase FROM frontend_guard').fetchall()
            if len(rows)>1 or any(phase!='clear' and (phase!='pending' or generation!=frontend_generation) for generation,phase in rows):raise prep.ReconciliationRequired('frontend_generation_uncertain')
        if self.db.execute("SELECT 1 FROM artifacts WHERE phase!='installed_disabled' LIMIT 1").fetchone():raise prep.ReconciliationRequired('artifact_installation_uncertain')
    def frontend_begin(self,generation):
        self.assert_clear()
        self.db.execute('CREATE TABLE IF NOT EXISTS frontend_guard(id INTEGER PRIMARY KEY CHECK(id=1),generation INTEGER NOT NULL,phase TEXT NOT NULL)')
        self.db.execute("INSERT OR REPLACE INTO frontend_guard VALUES(1,?,'pending')",(generation,))
    def frontend_clear(self,generation):
        q=self.db.execute("UPDATE frontend_guard SET phase='clear' WHERE id=1 AND generation=? AND phase='pending'",(generation,))
        if q.rowcount!=1:raise prep.Refused('frontend_guard_fenced')
    def begin(self,target,request):
        self.db.execute('INSERT INTO artifacts VALUES(?,?,?,?,?)',(target.service_id,request.job_id,request.attempt_id,prep.canonical(artifact_plan(target)),'writing'))
    def phase(self,target,request,phase):
        changed=self.db.execute('UPDATE artifacts SET phase=? WHERE service=? AND job=? AND attempt=? AND plan=?',
            (phase,target.service_id,request.job_id,request.attempt_id,prep.canonical(artifact_plan(target))))
        if changed.rowcount!=1:raise prep.Refused('artifact_publication_fenced')
    def advance(self,target,request):
        changed=self.db.execute("UPDATE artifacts SET job=?,attempt=?,phase='verifying' WHERE service=? AND phase='installed_disabled' AND plan=? AND (job<? OR (job=? AND attempt<=?))",
            (request.job_id,request.attempt_id,target.service_id,prep.canonical(artifact_plan(target)),request.job_id,request.job_id,request.attempt_id))
        if changed.rowcount!=1:raise prep.Refused('artifact_publication_fenced')
    def installed(self,target):
        row=self.row(target.service_id)
        return row is not None and row[2]==prep.canonical(artifact_plan(target)) and row[3]=='installed_disabled'


def open_artifact_journal():
    # A start/health read cannot bootstrap a missing journal.
    prep.trusted_directory(ARTIFACT_STATE,0o700)
    prep.trusted_file(ARTIFACT_STATE+'/registry.sqlite',32*1024*1024)
    return ArtifactJournal(ARTIFACT_STATE)


def require_installed_artifacts(target,*,frontend_generation=None):
    # A manifest published just before an installer crash is not a completion.
    journal=open_artifact_journal()
    try:
        journal.assert_clear(frontend_generation=frontend_generation)
        if not journal.installed(target):raise prep.Refused('artifact_installation_not_confirmed')
    finally:journal.close()


class Publisher:
    """Atomic descriptor-relative root publication; no cleanup or adoption API."""
    def __init__(self,directory,owner=0,group=0,ownership=None):
        self.owner=owner;self.group=group;self.ownership=ownership or prep.Ownership()
        self.fd=os.open("/",os.O_RDONLY|os.O_DIRECTORY)
        try:
            parts=Path(directory).parts
            if not parts or parts[0]!="/" or any(part in ('.','..') for part in parts):raise prep.Refused("publication_path")
            for part in parts[1:]:
                child=os.open(part,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW,dir_fd=self.fd)
                os.close(self.fd);self.fd=child;info=os.fstat(self.fd)
                if owner==0 and (info.st_uid!=0 or info.st_mode&0o022):raise prep.Refused("publication_ancestor")
        except BaseException:os.close(self.fd);raise
        info=os.fstat(self.fd)
        if info.st_uid!=owner or info.st_mode&0o022:os.close(self.fd);raise prep.Refused("unsafe_publication_directory")
    def close(self):os.close(self.fd)
    def write(self,bind,value,journal,phases):
        if not journal.current(bind,phases):raise prep.Refused("publication_fenced")
        name=f"service-{bind['service_id']}.json"
        try:
            fd=os.open(name,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK,dir_fd=self.fd)
        except FileNotFoundError:fd=None
        if fd is not None:
            try:
                info=os.fstat(fd)
                if not stat.S_ISREG(info.st_mode) or info.st_uid!=self.owner or info.st_nlink!=1 or stat.S_IMODE(info.st_mode)!=0o640:raise prep.Refused("unmanaged_publication")
                old=prep.decode(os.read(fd,4097))
                if (type(old) is not dict or set(old)!={'version','binding','held','healthy','boot_id','observed_ns','expires_ns'}
                        or type(old['version']) is not int or old['version']!=1 or type(old['held']) is not bool or type(old['healthy']) is not bool):raise prep.Refused("unmanaged_publication")
                previous=admission.binding(old['binding'])
                if (previous['service_id']!=bind['service_id'] or previous['customer_id']!=bind['customer_id']
                        or previous['target_fingerprint']!=bind['target_fingerprint'] or previous['generation']>bind['generation']
                        or (bind['generation']==1 and phases==('holding',))):raise prep.Refused("publication_rebound")
            finally:os.close(fd)
        temp=".publish-"+uuid.uuid4().hex
        fd=os.open(temp,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o600,dir_fd=self.fd)
        try:
            self.ownership.chown(fd,self.owner,self.group);os.fchmod(fd,0o640)
            raw=admission.canonical(value)
            if len(raw)>4096:raise prep.Refused("publication_limit")
            with os.fdopen(os.dup(fd),"wb") as stream:stream.write(raw);stream.flush();os.fsync(stream.fileno())
            if not journal.current(bind,phases):raise prep.Refused("publication_fenced")
            os.replace(temp,name,src_dir_fd=self.fd,dst_dir_fd=self.fd);os.fsync(self.fd)
        finally:os.close(fd)
        # Failed staging files are preserved, never recursively deleted.


def current_snapshot(authority,request,operation,*,frontend=False):
    """One shared exact-pair authority boundary for lifecycle and artifact installation."""
    if (operation not in ('start','stop','refresh') or not prep.positive(getattr(request,'job_id',None))
            or not prep.positive(getattr(request,'attempt_id',None))):raise prep.Refused('invalid_request')
    snapshot=authority.current(request,operation)
    publication=frontend is True and operation=='start' and type(snapshot) is dict and snapshot.get('type')=='service.frontend_publish'
    extra={'runtime_job_id','runtime_attempt_id'} if publication else set()
    if publication and 'previous_activation_id' in snapshot:extra.add('previous_activation_id')
    if (type(snapshot) is not dict or set(snapshot)!={'service_id','customer_id','job_id','attempt_id','type','status','website_path','hosts_sha256','intent_epoch'}|extra
            or not all(prep.positive(snapshot[key]) for key in extra)
            or not all(prep.positive(snapshot[key]) for key in ('service_id','customer_id','job_id','attempt_id','intent_epoch'))
            or snapshot['job_id']!=request.job_id or snapshot['attempt_id']!=request.attempt_id
            or snapshot['type'] not in (('service.suspend',) if operation=='stop' else ('service.frontend_publish',) if publication else ('service.provision','service.reactivate'))
            or snapshot['status'] not in (('running','completed') if operation=='refresh' else ('running',))
            or not isinstance(snapshot['hosts_sha256'],str) or re.fullmatch(r'[a-f0-9]{64}',snapshot['hosts_sha256']) is None):raise prep.Refused("invalid_authority")
    return snapshot


class Lifecycle:
    """Current authority and prepared-target resolver are trusted root interfaces.

    Concrete system backend never accepts a cached health boolean. No runtime
    receipt or SQL acceptance writer is exposed by this component.
    """
    def __init__(self,authority,targets,journal,publisher,backend,clock=None,policy=None):
        self.authority=authority;self.targets=targets;self.journal=journal;self.publisher=publisher;self.backend=backend
        self.clock=clock or admission.BootClock();self.policy=policy or UnavailablePolicy()
    def hold(self,target,request,hosts,epoch,phase='held'):
        bind=self.journal.reserve(target,request,hosts,epoch)
        try:boot=self.clock.sample()[0]
        except Exception:boot=''  # Denial publication must not depend on health clocks.
        value=dict(version=1,binding=bind,held=True,healthy=False,boot_id=boot,observed_ns=0,expires_ns=0)
        self.publisher.write(bind,value,self.journal,('holding',));self.journal.phase(bind,phase)
        return bind
    def run(self,request,operation,renew=False):
        self.policy.assert_enabled()
        if type(renew) is not bool or (renew and operation!='refresh') or operation not in ('start','stop','refresh'):raise prep.Refused("operation")
        snapshot=current_snapshot(self.authority,request,operation)
        target=self.targets.resolve(snapshot,operation)
        with (self.targets.lease(target,operation) if operation!='stop' else contextlib.nullcontext()),self.journal.lease(target.service_id):
            def current():
                self.policy.assert_enabled()
                if self.authority.current(request,operation)!=snapshot or self.targets.resolve(snapshot,operation)!=target:raise prep.Refused("authority_changed")
                self.policy.assert_enabled()
            current();row=self.journal.row(target.service_id)
            if row and row[5] not in ('ready','stopped','held'):
                self.hold(target,request,snapshot['hosts_sha256'],snapshot['intent_epoch'],'uncertain');raise prep.ReconciliationRequired("uncertain_lifecycle_effect")
            same=row is not None and (row[2],row[3])==(request.job_id,request.attempt_id)
            if operation=='refresh' and (not same or row[5] not in ('ready','held')):raise prep.Refused("refresh_requires_completed_start")
            if same and row[5]=='ready' and (operation=='start' or renew) and prep.decode(row[6].encode()).get('intent_epoch')==snapshot['intent_epoch']:
                bind=prep.decode(row[6].encode())
                if bind['hosts_sha256']!=snapshot['hosts_sha256']:self.hold(target,request,snapshot['hosts_sha256'],snapshot['intent_epoch']);raise prep.Refused("domain_binding_changed")
            else:
                bind=self.hold(target,request,snapshot['hosts_sha256'],snapshot['intent_epoch'])
            try:
                if operation=='stop':
                    if not (same and row[5]=='stopped'):
                        self.journal.phase(bind,'pending_stop');current();self.backend.change(target,'stop');current()
                    if self.backend.stopped(target) is not True:raise prep.Refused("stop_unconfirmed")
                    current();self.journal.phase(bind,'stopped');return bind
                if operation!='refresh' and not (same and row[5]=='ready'):
                    # An unavailable SQL prerequisite precedes any possible FPM start.
                    if target.database is not None:
                        self.backend.database(target)
                    self.journal.phase(bind,'pending_start');current();self.backend.change(target,'start');current()
                boot,started=self.clock.sample();proof=self.backend.healthy(target);current()
                if type(proof) is not dict or set(proof)!={'master','workers','invocation','socket'} or not proof['workers']:raise prep.Refused("health_unconfirmed")
                ended_boot,ended=self.clock.sample()
                if boot!=ended_boot:raise prep.Refused("boot_changed")
                value=admission.lease_evidence(bind,boot,started,ended,True)
                self.journal.phase(bind,'publishing');current()
                check_boot,check_time=self.clock.sample()
                if check_boot!=boot or not started<=check_time<value['expires_ns']:raise prep.Refused("publication_expired")
                self.publisher.write(bind,value,self.journal,('publishing',))
                check_boot,check_time=self.clock.sample()
                if check_boot!=boot or not started<=check_time<value['expires_ns']:raise prep.Refused("publication_expired")
                self.journal.phase(bind,'ready');return bind
            except BaseException:
                # Known failure invalidates admission before returning. Preserve
                # pending/crash uncertainty; never replay an unknown OS effect.
                phase=self.journal.row(target.service_id)[5]
                self.hold(target,request,snapshot['hosts_sha256'],snapshot['intent_epoch'],'uncertain' if phase in ('pending_start','pending_stop','publishing') else 'held')
                raise
