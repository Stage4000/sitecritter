"""Disabled candidate input validation; no renderer execution or host effects.

Root staging hashes identify source bytes, never live Apache/panel acceptance.
The separate source transport can compose this provider, with defaults unavailable.
Readonly refresh consumes completed exact pairs; it grants no lifecycle effect.
"""
if __name__ == '__main__':
    print('{"version":1,"status":"execution_disabled"}')
    raise SystemExit(78)

import dataclasses
import hashlib
import json
import re
import fpm_lifecycle as f

prep=f.prep
BUNDLE='/usr/lib/sitecritter/frontend-source'
APPROVAL='/etc/sitecritter/frontend-source.accepted.json'
PROFILE='/etc/sitecritter/frontend-source-profile.json'
FILES=('trial-entitlement.php','ApacheAdmissionConfig.php','ApacheFrontendCandidate.php','ApacheRenderTarget.php','ApacheSiteConfig.php','RuntimeTarget.php','current-frontend-inventory.php','current-fpm.php','frontend-activation.php','frontend-bridge.php')


def digest(raw):
    if type(raw) is not bytes:raise prep.Refused('frontend_input_bytes')
    return hashlib.sha256(raw).hexdigest()
def sha(value):return type(value) is str and re.fullmatch(r'[a-f0-9]{64}',value) is not None


class Unavailable:
    def assert_enabled(self):raise prep.Refused('frontend_inputs_unavailable')
    def read(self,*args):raise prep.Refused('frontend_inputs_unavailable')
    def current(self,*args):raise prep.Refused('frontend_inputs_unavailable')
    def resolve(self,*args):raise prep.Refused('frontend_inputs_unavailable')


class RootStaging:
    """Fixed-path, independent root staging data; no defaults read a real host.

    Production composition must supply existing fpm_artifacts.Files('/',0,0),
    whose reads enforce descriptor-relative root ownership, no-follow parents,
    exact mode/link/identity/stability checks. Tests supply an in-memory reader.
    This object never imports/executes the pinned PHP and has no write method.
    Caller/worker data cannot choose an anchor, source path or manifest schema.
    """
    def __init__(self,files=None):self.files=files if files is not None else Unavailable()
    def read(self):
        anchor=self.files.read(APPROVAL,0o644)
        value=prep.decode(anchor,65536)
        if (type(value) is not dict or set(value)!={'version','purpose','revision','profile_sha256','files'}
                or type(value['version']) is not int or value['version']!=1 or value['purpose']!='disabled-apache-source-staging'
                or not prep.positive(value['revision']) or not sha(value['profile_sha256'])
                or type(value['files']) is not dict or set(value['files'])!=set(FILES)
                or not all(sha(v) for v in value['files'].values())):raise prep.Refused('frontend_staging_approval')
        if anchor!=prep.canonical(value).encode():raise prep.Refused('frontend_staging_encoding')
        profile_raw=self.files.read(PROFILE,0o644)
        if digest(profile_raw)!=value['profile_sha256']:raise prep.Refused('frontend_profile_drift')
        profile=prep.decode(profile_raw)
        validate_profile(profile)
        if profile_raw!=prep.canonical(profile).encode():raise prep.Refused('frontend_profile_encoding')
        for name in FILES:
            if digest(self.files.read(BUNDLE+'/'+name,0o644))!=value['files'][name]:raise prep.Refused('frontend_bundle_drift')
        if self.files.read(APPROVAL,0o644)!=anchor:raise prep.Refused('frontend_staging_changed')
        # Retain canonical immutable bytes. Root metadata checks are the adapter's
        # independent evidence; matching worker-supplied hashes alone are not.
        return Staged(prep.canonical(profile).encode(),digest(profile_raw),digest(prep.canonical(value['files']).encode()),digest(anchor),value['revision'])


def validate_profile(profile):
    if (type(profile) is not dict or set(profile)!={'version','panel_host','panel_public','panel_socket'}
            or type(profile['version']) is not int or profile['version']!=1):raise prep.Refused('frontend_profile')
    try:f.admission.hostname(profile['panel_host'])
    except f.admission.Denied as error:raise prep.Refused('frontend_profile') from error
    for key in ('panel_public','panel_socket'):
        path=profile[key]
        if (type(path) is not str or len(path)>4096
                or re.fullmatch(r'/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*',path) is None):raise prep.Refused('frontend_profile')
    public,socket=profile['panel_public'],profile['panel_socket']
    if (not public.endswith('/public') or public=='/public' or public.startswith('/run/')
            or re.fullmatch(r'/run/sitecritter-panel/[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*\.sock',socket) is None):raise prep.Refused('frontend_profile')
    # Match the candidate's conservative panel/tenant root separation even before
    # a service is selected. RuntimeTarget's native root is fixed, never caller text.
    base=public.rsplit('/',1)[0]
    if base==prep.SITES or base.startswith(prep.SITES+'/') or prep.SITES.startswith(base+'/'):raise prep.Refused('frontend_profile_overlap')


@dataclasses.dataclass(frozen=True)
class Staged:
    profile_json: bytes
    profile_sha256: str
    bundle_sha256: str
    approval_sha256: str
    revision: int


@dataclasses.dataclass(frozen=True)
class CandidateInputs:
    authority_json: bytes
    inventory_json: bytes
    inventory_sha256: str
    target: f.Target
    staging: Staged
    @property
    def activation_allowed(self):return False


def canonical_inventory(rows,panel):
    if type(rows) is not list or len(rows)>10000:raise prep.Refused('frontend_inventory')
    domains={};origins={};customers={}
    suffix=lambda name:'.'.join(name.split('.')[-2:])
    for row in rows:
        if (type(row) is not dict or set(row)!={'domain_name','service_id','customer_id','status','is_primary'}
                or not prep.positive(row['service_id']) or not prep.positive(row['customer_id'])
                or type(row['is_primary']) is not int or row['is_primary'] not in (0,1)
                or type(row['status']) is not str or len(row['status'].encode())>64):raise prep.Refused('frontend_inventory')
        try:name=f.admission.hostname(row['domain_name'])
        except f.admission.Denied as error:raise prep.Refused('frontend_inventory') from error
        service,customer=row['service_id'],row['customer_id'];origin=suffix(name)
        if (name in domains or origin==suffix(panel) or origins.get(origin,service)!=service
                or customers.get(service,customer)!=customer):raise prep.Refused('frontend_inventory_binding')
        origins[origin]=service;customers[service]=customer
        # Copy scalar values before any subsequent adapter can mutate its rows.
        domains[name]=dict(row)
    return [domains[name] for name in sorted(domains)]


class Provider:
    """Bracket existing exact-pair authority; never infer acceptance from input syntax.

    All dependencies are constructor-only source/test seams, not request fields.
    Default policy refuses before a database/filesystem adapter is touched. No
    real transport is composed or added to native control_plane/SQL allowlists.
    """
    def __init__(self,primary=None,targets=None,staging=None,policy=None):
        self.primary=primary if primary is not None else Unavailable()
        self.targets=targets if targets is not None else Unavailable()
        self.staging=staging if staging is not None else RootStaging()
        self.policy=policy if policy is not None else Unavailable()
    def collect(self,request,operation,*,frontend_generation=None):
        self.policy.assert_enabled()
        if operation not in ('start','stop','refresh'):raise prep.Refused('frontend_operation')
        # Shared validation retains exact pairs; only this frontend boundary
        # permits maintenance claims with a separately bound completed origin.
        request=prep.Request(getattr(request,'job_id',None),getattr(request,'attempt_id',None))
        before=prep.decode(prep.canonical(f.current_snapshot(self.primary,request,operation,frontend=True)).encode())
        if operation=='refresh' and before['status']!='completed':raise prep.Refused('frontend_refresh_requires_completed')
        if before['website_path'] is not None and type(before['website_path']) is not str:raise prep.Refused('frontend_authority_path')
        staged=self.staging.read()
        if type(staged) is not Staged:raise prep.Refused('frontend_staging_required')
        target=self.targets.resolve(dict(before),operation,**({} if frontend_generation is None else {'frontend_generation':frontend_generation}))
        if (type(target) is not f.Target or (target.service_id,target.customer_id)!=(before['service_id'],before['customer_id'])
                or (operation!='stop' and before['website_path'] not in (None,target.runtime.base+'/public'))):raise prep.Refused('frontend_target_binding')
        profile=prep.decode(staged.profile_json);validate_profile(profile)
        source=self.primary.read(request,operation)
        if (type(source) is not dict or set(source)!={'authority','inventory'} or type(source['authority']) is not dict or prep.canonical(source['authority'])!=prep.canonical(before)):raise prep.Refused('frontend_inventory_epoch_changed')
        rows=canonical_inventory(source['inventory'],profile['panel_host'])
        own=[row for row in rows if row['service_id']==target.service_id]
        if operation!='stop':
            if (not 1<=len(own)<=100 or any(row['customer_id']!=target.customer_id or row['status']!='dns_ready' for row in own)
                    or sum(row['is_primary'] for row in own)!=1
                    or digest(json.dumps([row['domain_name'] for row in own],separators=(',',':')).encode())!=before['hosts_sha256']):raise prep.Refused('frontend_host_binding')
        # Stop still checks current inventory for foreign rebindings, but current
        # empty authority host digest is NOT historical host ownership/tombstones.
        if any(row['customer_id']!=target.customer_id for row in own):raise prep.Refused('frontend_target_binding')
        self.policy.assert_enabled()
        if self.staging.read()!=staged:raise prep.Refused('frontend_staging_changed')
        if self.targets.resolve(dict(before),operation,**({} if frontend_generation is None else {'frontend_generation':frontend_generation}))!=target:raise prep.Refused('frontend_preparation_changed')
        self.policy.assert_enabled()
        after=prep.decode(prep.canonical(f.current_snapshot(self.primary,request,operation,frontend=True)).encode())
        if prep.canonical(before)!=prep.canonical(after):raise prep.Refused('frontend_epoch_changed')
        raw=prep.canonical(rows).encode()
        return CandidateInputs(prep.canonical(before).encode(),raw,digest(raw),target,staged)
