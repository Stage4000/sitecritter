"""Readonly frontend admission evidence; no producer, publication or activation.

Staged/candidate hashes are not serving acceptance. Default reader is unavailable;
future composition must independently verify root ownership/immutable file reads.
"""
import dataclasses
import hashlib
import json
import preparation_broker as p
import request_admission as a

ROOT='/var/lib/sitecritter/frontend-readiness'
ACCEPTED='/etc/sitecritter/frontend-serving.accepted.json'
MANIFEST_LIMIT=4*1024*1024


def sha(value):return type(value) is str and len(value)==64 and all(c in '0123456789abcdef' for c in value)
def digest(raw):return hashlib.sha256(raw).hexdigest()


class Unavailable:
    def read(self,path,limit):raise a.Denied('frontend_unavailable')


@dataclasses.dataclass(frozen=True)
class Snapshot:
    acceptance: bytes
    floor: bytes
    proof: bytes
    manifest: bytes


class Store:
    """Fixed names only. Injected reader is trusted composition, not request data.

    Reader must perform descriptor-relative no-follow root-owned regular/single-
    link/mode checks and reject changes/oversize reads. This source has no real
    reader/factory by default and never creates or repairs these evidence files.
    """
    def __init__(self,reader=None):self.reader=reader if reader is not None else Unavailable()
    def read(self):
        acceptance=self.reader.read(ACCEPTED,4096)
        floor=self.reader.read(ROOT+'/floor.json',4096)
        proof=self.reader.read(ROOT+'/current.json',4096)
        value=p.decode(proof)
        if type(value) is not dict or not sha(value.get('manifest_sha256')):raise a.Denied('frontend_manifest')
        manifest=self.reader.read(ROOT+'/manifests/'+value['manifest_sha256']+'.json',MANIFEST_LIMIT)
        return Snapshot(acceptance,floor,proof,manifest)
    def check(self,snapshot,request,root,clock):
        if type(snapshot) is not Snapshot:raise a.Denied('frontend_snapshot')
        accepted=p.decode(snapshot.acceptance);floor=p.decode(snapshot.floor);proof=p.decode(snapshot.proof)
        if (type(accepted) is not dict or set(accepted)!={'version','purpose','profile_sha256','bundle_sha256','evidence_sha256'}
                or type(accepted['version']) is not int or accepted['version']!=1 or accepted['purpose']!='native-frontend-serving-acceptance'
                or not all(sha(accepted[k]) for k in ('profile_sha256','bundle_sha256','evidence_sha256'))):raise a.Denied('frontend_acceptance')
        if (type(floor) is not dict or set(floor)!={'version','generation','manifest_sha256'} or type(floor['version']) is not int or floor['version']!=1
                or not a.positive(floor['generation']) or not sha(floor['manifest_sha256'])):raise a.Denied('frontend_floor')
        keys={'version','purpose','generation','profile_sha256','bundle_sha256','candidate_sha256','manifest_sha256','held','healthy','boot_id','observed_ns','expires_ns'}
        if (type(proof) is not dict or set(proof)!=keys or type(proof['version']) is not int or proof['version']!=1 or proof['purpose']!='observed-frontend-serving'
                or proof['held'] is not False or proof['healthy'] is not True or not a.positive(proof['generation'])
                or not all(sha(proof[k]) for k in ('profile_sha256','bundle_sha256','candidate_sha256','manifest_sha256'))
                or proof['generation']!=request['frontend_generation'] or proof['generation']!=floor['generation']
                or proof['manifest_sha256']!=floor['manifest_sha256'] or proof['profile_sha256']!=accepted['profile_sha256'] or proof['bundle_sha256']!=accepted['bundle_sha256']):raise a.Denied('frontend_held_or_stale')
        boot,now=clock.sample()
        if (type(now) is not int or not 0<now<=a.MAX_ID or proof['boot_id']!=boot
                or type(proof['observed_ns']) is not int or type(proof['expires_ns']) is not int
                or not 0<proof['observed_ns']<=now<proof['expires_ns']<=a.MAX_ID
                or proof['expires_ns']-proof['observed_ns']!=a.LEASE_NS):raise a.Denied('frontend_expired')
        if digest(snapshot.manifest)!=proof['manifest_sha256']:raise a.Denied('frontend_manifest_hash')
        manifest=p.decode(snapshot.manifest,MANIFEST_LIMIT)
        if (type(manifest) is not dict or set(manifest)!={'version','generation','profile_sha256','bundle_sha256','candidate_sha256','routes'}
                or type(manifest['version']) is not int or manifest['version']!=1 or not a.positive(manifest['generation'])
                or any(manifest[k]!=proof[k] for k in ('generation','profile_sha256','bundle_sha256','candidate_sha256'))
                or type(manifest['routes']) is not list or not 1<=len(manifest['routes'])<=64):raise a.Denied('frontend_manifest')
        seen=set();services=set();match=False
        for route in manifest['routes']:
            if type(route) is not dict or set(route)!={'binding','hosts'}:raise a.Denied('frontend_route')
            binding=route['binding'];hosts=route['hosts']
            if (type(binding) is not dict or set(binding)!={'service_id','customer_id','target_fingerprint','hosts_sha256'}
                    or not a.positive(binding['service_id']) or not a.positive(binding['customer_id'])
                    or not sha(binding['target_fingerprint']) or not sha(binding['hosts_sha256'])):raise a.Denied('frontend_target')
            if type(hosts) is not list or not 1<=len(hosts)<=100 or hosts!=sorted(set(hosts)):raise a.Denied('frontend_hosts')
            for host in hosts:
                a.hostname(host)
                if host in seen:raise a.Denied('frontend_duplicate_host')
                seen.add(host)
            if binding['service_id'] in services:raise a.Denied('frontend_duplicate_service')
            services.add(binding['service_id'])
            if digest(json.dumps(hosts,separators=(',',':')).encode())!=binding['hosts_sha256']:raise a.Denied('frontend_host_digest')
            if binding=={key:root[key] for key in binding} and request['host'] in hosts:match=True
        if not match:raise a.Denied('frontend_route_binding')


class OwnedReader:
    """Read-only fixed-path adapter over existing owned/no-follow Files primitives.

    Constructor ownership/root is trusted composition for owned-tree fixtures.
    Production must explicitly supply root metadata access; Store never selects
    this adapter by default, and this adapter cannot create serving evidence.
    """
    def __init__(self,files):self.files=files
    def read(self,path,limit):
        import os
        from pathlib import Path
        import stat
        import fpm_artifacts
        if (type(self.files) is not fpm_artifacts.Files or type(limit) is not int or not 0<limit<=MANIFEST_LIMIT
                or not (path in (ACCEPTED,ROOT+'/floor.json',ROOT+'/current.json')
                        or path.startswith(ROOT+'/manifests/') and path.endswith('.json') and sha(path[len(ROOT+'/manifests/'):-5]))):raise a.Denied('frontend_reader_path')
        parent=self.files.parent(path);fd=None
        try:
            fd=os.open(Path(path).name,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK,dir_fd=parent);before=os.fstat(fd)
            if (not stat.S_ISREG(before.st_mode) or before.st_uid!=self.files.owner or before.st_gid!=self.files.group or before.st_nlink!=1
                    or stat.S_IMODE(before.st_mode)!=0o644 or not 0<before.st_size<=limit):raise a.Denied('frontend_reader_metadata')
            raw=b''
            while len(raw)<=limit:
                chunk=os.read(fd,min(65536,limit+1-len(raw)))
                if not chunk:break
                raw+=chunk
            after=os.fstat(fd);named=os.stat(Path(path).name,dir_fd=parent,follow_symlinks=False)
            fields=lambda info:(info.st_dev,info.st_ino,info.st_size,info.st_mtime_ns,info.st_ctime_ns)
            if len(raw)!=before.st_size or fields(before)!=fields(after) or fields(before)!=fields(named):raise a.Denied('frontend_reader_changed')
            self.files.named_parent(path,parent);return raw
        finally:
            if fd is not None:os.close(fd)
            os.close(parent)
