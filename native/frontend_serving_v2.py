"""Versioned serving contract shared by the dormant producer and request gate.

No listener or default host observer/source is supplied. Source, observation and
storage capabilities are trusted constructor composition, never request fields.
V1 evidence and disabled-generation receipts cannot enter this contract.
"""
import contextlib
import dataclasses
import hashlib
import json
import re
import time

import request_admission as a
import frontend_listener_observation as listener_observation
import frontend_tls_observation as tls_observation
import frontend_module_observation as module_observation
import frontend_cohort_observation as cohort_observation
import frontend_cutover_observation as cutover_observation
import frontend_process_observation as process_observation

ROOT = '/var/lib/sitecritter/frontend-serving-v2'
ACCEPTED = '/etc/sitecritter/frontend-serving-v2.accepted.json'
PROFILE = '/etc/sitecritter/frontend-serving-v2.profile.json'
LIMIT = 4 * 1024 * 1024
SCOPES = {'process', 'modules', 'listeners', 'cohort', 'drain', 'cutover', 'tls', 'routing'}
PROFILE_VERSION = 4
PROSPECTIVE_PROFILE_VERSION = 5
CONTEXT_KEYS = {'activation_id', 'service_id', 'customer_id', 'job_id', 'attempt_id', 'runtime_job_id',
                'runtime_attempt_id', 'epoch_before', 'epoch_after', 'payload', 'origin', 'pins',
                'fpm_binding', 'notice_activation_id'}
SQL_EXTRA = {'activation_id', 'activation_context_sha256', 'activation_receipt_sha256', 'activation_lease_sequence', 'activation_claim_status'}


def refuse(code):
    raise a.Denied('frontend_v2_' + code)


def digest(raw):
    return hashlib.sha256(raw).hexdigest()


def canonical(value):
    return json.dumps(value, sort_keys=True, separators=(',', ':'), ensure_ascii=True, allow_nan=False).encode()


def php_json(value):
    # The SQL activation context uses PHP insertion order and unescaped slashes.
    return json.dumps(value, separators=(',', ':'), ensure_ascii=True, allow_nan=False).encode()


def decode(raw, limit=LIMIT, *, ordered=False):
    def pairs(items):
        result = {}
        for key, value in items:
            if key in result:
                refuse('duplicate')
            result[key] = value
        return result
    if type(raw) is not bytes or not 0 < len(raw) <= limit:
        refuse('size')
    try:
        value = json.loads(raw, object_pairs_hook=pairs,
                           parse_float=lambda _: refuse('number'), parse_constant=lambda _: refuse('number'))
        if (php_json(value) if ordered else canonical(value)) != raw:
            refuse('canonical')
        return value
    except (ValueError, UnicodeError, RecursionError) as error:
        raise a.Denied('frontend_v2_json') from error


def keys(value, expected):
    if type(value) is not dict or set(value) != set(expected):
        refuse('fields')


def sha(value):
    if type(value) is not str or re.fullmatch('[a-f0-9]{64}', value) is None:
        refuse('digest')
    return value


def counter(value):
    if type(value) is not int or not 0 <= value <= a.MAX_ID:
        refuse('counter')
    return value


def identity(value):
    if not a.positive(value):
        refuse('identity')
    return value


def hosts(value):
    if type(value) is not list or not 1 <= len(value) <= 100 or any(type(item) is not str for item in value):
        refuse('hosts')
    if value != sorted(set(value)):
        refuse('hosts')
    for host in value:
        a.hostname(host)
    return value


def workers(value):
    if type(value) is not list or len(value) > 128:
        refuse('workers')
    for worker in value:
        keys(worker, {'pid', 'started_ticks'})
        identity(worker['pid']); identity(worker['started_ticks'])
    if value != sorted(value, key=lambda row: row['pid']) or len({row['pid'] for row in value}) != len(value):
        refuse('workers')
    return value


def route_context(raw, names):
    if type(raw) is not str:
        refuse('context')
    value = decode(raw.encode(), 16384, ordered=True)
    reproof = type(value) is dict and 'reproof_of' in value
    keys(value, CONTEXT_KEYS | ({'reproof_of'} if reproof else set()))
    for key in CONTEXT_KEYS - {'payload', 'origin', 'pins', 'fpm_binding'}:
        identity(value[key])
    before, after = value['epoch_before'], value['epoch_after']
    expected_payload = dict(service_id=value['service_id'], expected_customer_id=value['customer_id'],
                            origin_job_id=value['runtime_job_id'], origin_attempt_id=value['runtime_attempt_id'], intent_epoch=before)
    if reproof:
        keys(value['reproof_of'], {'activation_id', 'context_sha256', 'receipt_sha256'})
        previous = identity(value['reproof_of']['activation_id'])
        if previous >= value['activation_id'] or after != before:
            refuse('epoch_edge')
        sha(value['reproof_of']['context_sha256']); sha(value['reproof_of']['receipt_sha256'])
        expected_payload.update(mode='reproof', previous_activation_id=previous)
    elif before >= a.MAX_ID or after != before + 1:
        refuse('epoch_edge')
    if type(value['payload']) is not dict or php_json(value['payload']) != php_json(expected_payload):
        refuse('payload')
    keys(value['pins'], {'generation', 'profile_sha256', 'bundle_sha256', 'source_sha256', 'inventory_sha256'})
    identity(value['pins']['generation'])
    for key in ('profile_sha256', 'bundle_sha256', 'source_sha256', 'inventory_sha256'):
        sha(value['pins'][key])
    binding = a.binding(value['fpm_binding'])
    for key, expected in [('service_id', value['service_id']), ('customer_id', value['customer_id']),
                          ('job_id', value['runtime_job_id']), ('attempt_id', value['runtime_attempt_id']), ('intent_epoch', after)]:
        if binding[key] != expected:
            refuse('fpm_binding')
    sid, cid = value['service_id'], value['customer_id']
    paths = [sid, cid, f'/var/lib/sitecritter/tenants/service-{sid}/public', f'/var/lib/sitecritter/tenants/service-{sid}/data']
    # Existing FPM fingerprints use PHP's default slash escaping, unlike context JSON.
    fingerprint = digest(php_json(paths).replace(b'/', b'\\/'))
    host_digest = digest(php_json(hosts(names)))
    if binding['target_fingerprint'] != fingerprint or binding['hosts_sha256'] != host_digest:
        refuse('target')
    keys(value['origin'], {'intent_epoch', 'service_id', 'customer_id', 'job_id', 'attempt_id', 'type', 'status', 'website_path', 'hosts_sha256'})
    origin = value['origin']
    if (any(type(origin[k]) is not int or origin[k] != expected for k, expected in
            [('intent_epoch', before), ('service_id', sid), ('customer_id', cid), ('job_id', binding['job_id']), ('attempt_id', binding['attempt_id'])])
            or origin['type'] not in ('service.provision', 'service.reactivate') or origin['status'] != 'completed'
            or origin['website_path'] != paths[2] or origin['hosts_sha256'] != host_digest
            or value['notice_activation_id'] > value['activation_id']):
        refuse('origin')
    core = {key: value[key] for key in ('activation_id', 'service_id', 'customer_id', 'job_id', 'attempt_id',
                                      'runtime_job_id', 'runtime_attempt_id', 'epoch_before', 'epoch_after')}
    core.update(payload_sha256=digest(php_json(value['payload'])), target_fingerprint=fingerprint, hosts_sha256=host_digest,
                **{key: value['pins'][key] for key in ('profile_sha256', 'bundle_sha256', 'source_sha256')})
    return value, digest(canonical(core))


def pair(artifact_raw, manifest_raw):
    artifact, manifest = decode(artifact_raw), decode(manifest_raw)
    shared = {'generation', 'parent_generation', 'profile_sha256', 'bundle_sha256', 'source_sha256',
              'inventory_sha256', 'legacy_cutover_sha256', 'candidate_sha256'}
    keys(artifact, shared | {'version', 'purpose', 'fragments'})
    keys(manifest, shared | {'version', 'purpose', 'artifact_sha256', 'inventory', 'retained', 'publication', 'routes'})
    if (type(artifact['version']) is not int or artifact['version'] != 2 or manifest['version'] != 2
            or type(manifest['version']) is not int or artifact['purpose'] != 'frontend-artifact-inventory'
            or manifest['purpose'] != 'frontend-serving-manifest'):
        refuse('version')
    identity(manifest['generation']); counter(manifest['parent_generation'])
    if manifest['parent_generation'] >= manifest['generation'] or any(type(artifact[key]) is not type(manifest[key]) or artifact[key] != manifest[key] for key in shared):
        refuse('generation')
    for key in shared - {'generation', 'parent_generation'}:
        sha(manifest[key])
    if manifest['artifact_sha256'] != digest(artifact_raw):
        refuse('artifact_link')
    inventory = manifest['inventory']
    if type(inventory) is not list or len(inventory) > 10000 or digest(canonical(inventory)) != manifest['inventory_sha256']:
        refuse('inventory')
    current, ownership = {}, {}
    for row in inventory:
        keys(row, {'domain_name', 'service_id', 'customer_id', 'status', 'is_primary'})
        host = a.hostname(row['domain_name']); identity(row['service_id']); identity(row['customer_id'])
        if (host in current or type(row['status']) is not str or not 1 <= len(row['status']) <= 64
                or type(row['is_primary']) is not int or row['is_primary'] not in (0, 1)):
            refuse('inventory')
        current[host] = row
        ownership[host] = (row['service_id'], row['customer_id'])
    if list(current) != sorted(current):
        refuse('inventory_order')
    retained = manifest['retained']
    if type(retained) is not list or len(retained) > 64:
        refuse('retained')
    retained_ids = []
    for row in retained:
        keys(row, {'service_id', 'customer_id', 'hosts'})
        owner = (identity(row['service_id']), identity(row['customer_id'])); retained_ids.append(owner[0])
        for host in hosts(row['hosts']):
            if host in ownership and ownership[host] != owner:
                refuse('ownership')
            ownership[host] = owner
    if retained_ids != sorted(set(retained_ids)):
        refuse('retained_order')
    routes, projected, contexts = manifest['routes'], {}, {}
    if type(routes) is not list or len(routes) > 64:
        refuse('routes')
    route_ids = []
    for route in routes:
        if type(route) is not dict or route.get('mode') not in ('admission', 'held', 'retired'):
            refuse('route')
        admitted = route['mode'] == 'admission'
        keys(route, {'mode', 'service_id', 'customer_id', 'hosts'} | ({'context_json', 'route_core_sha256', 'held_hosts'} if admitted else set()))
        sid, cid = identity(route['service_id']), identity(route['customer_id']); route_ids.append(sid)
        selected_hosts = hosts(route['hosts'])
        held_hosts = route['held_hosts'] if admitted else []
        if held_hosts != []:
            hosts(held_hosts)
        for host in selected_hosts + held_hosts:
            if host in projected or ownership.get(host) != (sid, cid):
                refuse('route_inventory')
            projected[host] = (sid, cid)
        if admitted:
            context, core = route_context(route['context_json'], route['hosts'])
            if (context['service_id'] != sid or context['customer_id'] != cid or route['route_core_sha256'] != core
                    or context['pins']['generation'] > manifest['generation']
                    or context['pins']['generation'] == manifest['generation'] and context['pins']['inventory_sha256'] != manifest['inventory_sha256']
                    or any(context['pins'][key] != manifest[key] for key in ('profile_sha256', 'bundle_sha256', 'source_sha256'))
                    or any(host not in current or current[host]['status'] != 'dns_ready' for host in route['hosts'])
                    or sum(row['is_primary'] for host, row in current.items() if host in route['hosts']) != 1):
                refuse('route_context')
            contexts[sid] = context
    if route_ids != sorted(set(route_ids)) or projected != ownership:
        refuse('route_coverage')
    fragments = artifact['fragments']
    expected_names = ['000-deny.conf', '010-panel.conf'] + [f'100-service-{sid}.conf' for sid in route_ids]
    if type(fragments) is not list or len(fragments) != len(expected_names):
        refuse('fragments')
    for row, name in zip(fragments, expected_names):
        keys(row, {'name', 'sha256', 'uid', 'gid', 'mode'})
        if row['name'] != name or any(type(row[key]) is not int or row[key] != expected for key, expected in [('uid', 0), ('gid', 0), ('mode', 0o644)]):
            refuse('fragment_metadata')
        sha(row['sha256'])
    publication = manifest['publication']
    keys(publication, {'mode', 'service_id', 'customer_id', 'job_id', 'attempt_id', 'activation_id', 'context_sha256'})
    for key in ('service_id', 'customer_id', 'job_id', 'attempt_id'):
        identity(publication[key])
    if publication['mode'] == 'activation':
        identity(publication['activation_id']); sha(publication['context_sha256'])
        context = contexts.get(publication['service_id'])
        if (context is None or any(publication[key] != context[key] for key in ('activation_id', 'customer_id', 'job_id', 'attempt_id'))
                or context['pins']['generation'] != manifest['generation']
                or publication['context_sha256'] != digest(php_json(context))):
            refuse('publication')
    elif (publication['mode'] != 'retirement' or publication['activation_id'] is not None or publication['context_sha256'] is not None
          or not any(row['service_id'] == publication['service_id'] and row['customer_id'] == publication['customer_id']
                     and row['mode'] in ('held', 'retired') for row in routes)):
        refuse('publication')
    return artifact, manifest, contexts


def origin_coverage(manifest, panel):
    a.hostname(panel); suffixes = {}; names = []
    for route in manifest['routes']:
        for host in route['hosts'] + route.get('held_hosts', []):
            suffix = '.'.join(host.split('.')[-2:])
            if suffix == '.'.join(panel.split('.')[-2:]) or suffix in suffixes and suffixes[suffix] != route['service_id']:
                refuse('origin_overlap')
            suffixes[suffix] = route['service_id']; names.append(host)
    return sorted(names)


class Clock(a.BootClock):
    def utc(self):
        return int(time.time())


class Unavailable:
    def __getattr__(self, name):
        refuse('capability_unavailable')


@dataclasses.dataclass(frozen=True)
class Snapshot:
    acceptance: bytes
    profile: bytes
    floor: bytes
    proof: bytes
    artifact: bytes
    manifest: bytes


def profile(snapshot):
    accepted, value = decode(snapshot.acceptance, 8192), decode(snapshot.profile)
    keys(accepted, {'version', 'purpose', 'profile_sha256', 'bundle_sha256', 'source_sha256', 'producer_sha256', 'boot_id', 'minimum_generation', 'evidence_sha256'})
    keys(value, {'version', 'purpose', 'panel_host', 'bootstrap_mpm_generation', 'executable_images', 'apache_configuration', 'expected'})
    if (type(accepted['version']) is not int or accepted['version'] not in (PROFILE_VERSION, PROSPECTIVE_PROFILE_VERSION)
            or type(value['version']) is not int or value['version'] != accepted['version']
            or accepted['purpose'] != 'native-frontend-serving-acceptance' or value['purpose'] != 'frontend-serving-profile'
            or accepted['profile_sha256'] != digest(snapshot.profile)
            or type(accepted['boot_id']) is not str or re.fullmatch('[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}', accepted['boot_id']) is None):
        refuse('acceptance')
    for key in ('profile_sha256', 'bundle_sha256', 'source_sha256', 'producer_sha256', 'evidence_sha256'):
        sha(accepted[key])
    identity(accepted['minimum_generation']); counter(value['bootstrap_mpm_generation']); a.hostname(value['panel_host'])
    keys(value['expected'], SCOPES - {'cohort', 'drain'})
    process_observation.policy(value['apache_configuration'])
    process = value['expected']['process']
    keys(process, {'pid', 'started_ticks', 'uid', 'executable_sha256', 'argv_sha256', 'config_sha256'})
    modules = value['expected']['modules']
    keys(modules, {'modules', 'executable_images_sha256'})
    module_observation.image_approval(modules['modules'], value['executable_images'], process['executable_sha256'])
    if (value['executable_images'].get('/usr/sbin/apache2') != process['executable_sha256']
            or modules['executable_images_sha256'] != module_observation.image_digest(value['executable_images'])):
        refuse('image_approval')
    return accepted, value


def arm(raw, context, artifact_sha256, manifest_sha256, generation, *, observed=False):
    if type(raw) is not str:
        refuse('arm')
    value = decode(raw.encode(), 4096, ordered=True)
    keys(value, {'version', 'purpose', 'context_sha256', 'generation', 'artifact_sha256', 'manifest_sha256'})
    if (type(value['version']) is not int or value['version'] != 2
            or value['purpose'] != ('observed-frontend-v2' if observed else 'serving-frontend-v2')
            or type(value['generation']) is not int or value['generation'] != context['pins']['generation']
            or value['context_sha256'] != digest(php_json(context))):
        refuse('arm')
    sha(value['artifact_sha256']); sha(value['manifest_sha256'])
    if value['generation'] == generation and (value['artifact_sha256'] != artifact_sha256 or value['manifest_sha256'] != manifest_sha256):
        refuse('arm_manifests')
    value['purpose'] = 'serving-frontend-v2'
    return value


def resolve(value, bindings):
    if type(value) is str and value.startswith('$'):
        if value[1:] not in bindings:
            refuse('profile_reference')
        return bindings[value[1:]]
    if type(value) is dict:
        return {key: resolve(item, bindings) for key, item in value.items()}
    if type(value) is list:
        return [resolve(item, bindings) for item in value]
    if type(value) not in (str, int) or type(value) is int and not 0 <= value <= a.MAX_ID:
        refuse('profile_value')
    return value


class ProfileProcessObservation:
    """Hold independently accepted configuration while its private probe is used."""
    def __init__(self, approval=None, collector=None, clock=None):
        self.approval = approval
        self.clock = clock if clock is not None else Clock()
        self.collector = collector if collector is not None else process_observation.ProcessObservation(clock=self.clock)

    @contextlib.contextmanager
    def capture(self, accepted_raw, profile_raw, frame):
        if self.approval is None:
            refuse('process_approval_unavailable')
        boot, start = self.clock.sample()
        if type(start) is not int or not 0 < start <= a.MAX_ID:
            refuse('process_observation_time')
        expected = accepted_raw, profile_raw
        if self.approval.inputs() != expected:
            refuse('process_approval_changed')
        accepted, plan = profile(Snapshot(accepted_raw, profile_raw, b'', b'', b'', b''))
        if accepted['boot_id'] != boot or type(frame) is not Frame:
            refuse('process_approval_boot')
        artifact, manifest, _ = pair(frame.artifact, frame.manifest)
        if (type(frame.candidate) is not bytes or digest(frame.candidate) != manifest['candidate_sha256']
                or any(manifest[k] != accepted[k] for k in ('profile_sha256', 'bundle_sha256', 'source_sha256'))):
            refuse('process_frame')
        config_sha = process_observation.configuration_digest(plan['apache_configuration'], manifest['generation'],
                                                               artifact['fragments'], digest(frame.manifest))
        bindings = dict(generation=manifest['generation'], parent_generation=manifest['parent_generation'], boot_id=boot,
                        manifest_sha256=digest(frame.manifest), artifact_sha256=digest(frame.artifact),
                        candidate_sha256=manifest['candidate_sha256'], configuration_sha256=config_sha)
        process = resolve(plan['expected']['process'], bindings)
        if process['config_sha256'] != config_sha: refuse('process_configuration')
        captured = None
        try:
            with self.collector.capture(process, plan['apache_configuration'], manifest['generation'], artifact['fragments'],
                                         digest(frame.manifest), plan['expected']['modules']['modules'], manifest['candidate_sha256']) as captured:
                captured._approval_pending = True
                yield captured
            measured = captured._completed_scope()
            if self.approval.inputs() != expected: refuse('process_approval_changed')
            end_boot, end = self.clock.sample()
            if (end_boot != boot or type(end) is not int or type(measured['started_ns']) is not int
                    or type(measured['completed_ns']) is not int
                    or not start <= measured['started_ns'] <= measured['completed_ns'] <= end < start + a.LEASE_NS
                    or canonical(measured['facts']) != canonical(process)):
                refuse('process_observation_time')
            captured._scope = start, end
            captured._approval_pending = False
        except BaseException:
            if captured is not None:
                captured._scope = None; captured._approval_pending = False
            raise


class ProfileModuleObservation:
    """Read the accepted image policy before/after its actual kernel measurement.

    Approval is an explicitly supplied protected reader (for example the owned
    PublicationStore inputs capability), never a request or discovered inventory.
    This is a component, not a full observer or authority to activate a profile.
    """
    def __init__(self, approval=None, collector=None, clock=None):
        self.approval = approval
        self.clock = clock if clock is not None else Clock()
        self.collector = collector if collector is not None else module_observation.ModuleObservation(clock=self.clock)

    def observe(self, accepted_raw, profile_raw, bindings=None):
        if self.approval is None:
            refuse('module_approval_unavailable')
        boot, start = self.clock.sample()
        if type(start) is not int or not 0 < start <= a.MAX_ID:
            refuse('module_observation_time')
        expected = (accepted_raw, profile_raw)
        if self.approval.inputs() != expected:
            refuse('module_approval_changed')
        accepted, plan = profile(Snapshot(accepted_raw, profile_raw, b'', b'', b'', b''))
        if accepted['boot_id'] != boot:
            refuse('module_approval_boot')
        process = resolve(plan['expected']['process'], {} if bindings is None else bindings)
        measured = self.collector.observe(process, plan['expected']['modules']['modules'], plan['executable_images'])
        keys(measured, {'started_ns', 'completed_ns', 'facts'})
        if canonical(measured['facts']) != canonical(plan['expected']['modules']):
            refuse('module_images')
        if self.approval.inputs() != expected:
            refuse('module_approval_changed')
        end_boot, end = self.clock.sample()
        before, after = measured['started_ns'], measured['completed_ns']
        if (end_boot != boot or type(end) is not int or type(before) is not int or type(after) is not int
                or not 0 < start <= before <= after <= end < start + a.LEASE_NS):
            refuse('module_observation_time')
        return dict(started_ns=start, completed_ns=end, facts=measured['facts'])


def prospective_marker_digest(host, protocol, service_id, customer_id, attempt_id, generation):
    if a.hostname(host) != host or protocol not in ('http', 'https'):
        refuse('prospective_marker')
    return digest(canonical(dict(purpose='private-frontend-probe-body', host=host, protocol=protocol,
                                 service_id=identity(service_id), customer_id=identity(customer_id),
                                 runtime_attempt_id=identity(attempt_id), fpm_generation=identity(generation))))


def prospective_rows(manifest, contexts):
    output = {}
    for route in manifest['routes']:
        if route['mode'] != 'admission':
            continue
        sid, cid = route['service_id'], route['customer_id']
        binding = contexts[sid]['fpm_binding']
        for host in route['hosts']:
            for proto in ('http', 'https'):
                output[f'{host}:{proto}'] = prospective_marker_digest(host, proto, sid, cid, binding['attempt_id'],
                                                                        binding['generation'])
    return output


def review_challenges(routing, markers):
    """Compare only the stable projection, after checking each distinct wire digest."""
    if type(routing) is not dict:
        refuse('prospective_routing')
    checked, seen = dict(routing), set()
    forbidden = set(markers.values()) | {'0' * 64, digest(b'')}
    for name, marker in markers.items():
        row = routing.get(name)
        if type(row) is not dict or row.get('marker_sha256') != marker or 'body_sha256' in row:
            refuse('prospective_marker')
        challenge = sha(row.get('challenge_body_sha256'))
        if challenge in seen or challenge in forbidden:
            refuse('prospective_challenge')
        seen.add(challenge)
        checked[name] = {k:v for k,v in row.items() if k != 'challenge_body_sha256'}
    return checked


def challenges(proof):
    # Called only with a complete proof already validated against its profile.
    return {row['challenge_body_sha256'] for row in proof['observations']['routing']['facts'].values()
            if 'challenge_body_sha256' in row}


def validate(snapshot, clock, *, _historical=False):
    if type(snapshot) is not Snapshot:
        refuse('snapshot')
    accepted, plan = profile(snapshot)
    artifact, manifest, contexts = pair(snapshot.artifact, snapshot.manifest)
    names = origin_coverage(manifest, plan['panel_host'])
    floor, proof = decode(snapshot.floor), decode(snapshot.proof)
    keys(floor, {'version', 'state', 'generation', 'sequence', 'manifest_sha256', 'artifact_sha256', 'proof_sha256',
                 'previous_generation', 'previous_workers', 'previous_mpm_generation', 'previous_ownership'})
    keys(proof, {'version', 'purpose', 'generation', 'sequence', 'manifest_sha256', 'artifact_sha256', 'profile_sha256',
                 'bundle_sha256', 'source_sha256', 'producer_sha256', 'boot_id', 'observed_ns', 'expires_ns',
                 'observed_utc_s', 'completed_utc_s', 'route_leases', 'route_arms', 'observations'})
    if (type(floor['version']) is not int or floor['version'] != 2 or floor['state'] != 'complete'
            or type(proof['version']) is not int or proof['version'] != 2 or proof['purpose'] != 'observed-frontend-serving-v2'):
        refuse('floor')
    identity(proof['sequence']); identity(proof['generation'])
    for key in ('generation', 'sequence', 'manifest_sha256', 'artifact_sha256'):
        if type(floor[key]) is not type(proof[key]) or floor[key] != proof[key]:
            refuse('floor_binding')
    if (floor['proof_sha256'] != digest(snapshot.proof) or proof['manifest_sha256'] != digest(snapshot.manifest)
            or proof['artifact_sha256'] != digest(snapshot.artifact) or proof['generation'] != manifest['generation']
            or proof['generation'] < accepted['minimum_generation']
            or any(proof[key] != accepted[key] for key in ('profile_sha256', 'bundle_sha256', 'source_sha256', 'producer_sha256', 'boot_id'))
            or any(proof[key] != manifest[key] for key in ('profile_sha256', 'bundle_sha256', 'source_sha256'))):
        refuse('proof_binding')
    boot, now = clock.sample(); utc = clock.utc()
    if (boot != proof['boot_id'] or type(now) is not int or not 0 < now <= a.MAX_ID
            or type(proof['observed_ns']) is not int or type(proof['expires_ns']) is not int
            or not 0 < proof['observed_ns'] <= now or not proof['observed_ns'] < proof['expires_ns'] <= a.MAX_ID
            or not _historical and now >= proof['expires_ns']
            or proof['expires_ns'] - proof['observed_ns'] != a.LEASE_NS
            or type(utc) is not int or type(proof['observed_utc_s']) is not int or type(proof['completed_utc_s']) is not int
            or not 0 < proof['observed_utc_s'] <= proof['completed_utc_s'] <= utc
            or proof['completed_utc_s'] > proof['observed_utc_s'] + 6
            or not _historical and utc > proof['observed_utc_s'] + 6):
        refuse('expired')
    counter(floor['previous_generation'])
    renewed = proof['sequence'] > 1
    if floor['previous_generation'] != (manifest['generation'] if renewed else manifest['parent_generation']):
        refuse('previous_generation')
    workers(floor['previous_workers']); counter(floor['previous_mpm_generation'])
    prior = floor['previous_ownership']
    if type(prior) is not dict or len(prior) > 6400:
        refuse('retained_floor')
    for host, owner in prior.items():
        a.hostname(host)
        if type(owner) is not list or len(owner) != 2 or not all(a.positive(part) for part in owner):
            refuse('retained_floor')
    ownership = {host: [row['service_id'], row['customer_id']] for row in manifest['routes'] for host in row['hosts'] + row.get('held_hosts', [])}
    if any(ownership.get(host) != owner for host, owner in prior.items()):
        refuse('retained_floor')
    leases = proof['route_leases']
    if type(leases) is not dict or set(leases) != {str(sid) for sid in contexts}:
        refuse('route_leases')
    for sequence in leases.values():
        counter(sequence)
    arms = proof['route_arms']
    if type(arms) is not dict or set(arms) != set(leases):
        refuse('route_arms')
    for sid, context in contexts.items():
        arm(arms[str(sid)], context, proof['artifact_sha256'], proof['manifest_sha256'], manifest['generation'])
    observations = proof['observations']; keys(observations, SCOPES)
    starts = []
    bindings = {key: proof[key] for key in ('generation', 'manifest_sha256', 'artifact_sha256', 'boot_id')}
    bindings.update(parent_generation=manifest['parent_generation'], candidate_sha256=manifest['candidate_sha256'])
    bindings['configuration_sha256'] = process_observation.configuration_digest(
        plan['apache_configuration'], manifest['generation'], artifact['fragments'], digest(snapshot.manifest))
    for sid, context in contexts.items():
        bindings.update({f'route:{sid}:{key}': value for key, value in context['fpm_binding'].items()})
        bindings[f'route:{sid}:activation_id'] = context['activation_id']
        bindings[f'route:{sid}:context_sha256'] = digest(php_json(context))
    markers = prospective_rows(manifest, contexts) if plan['version'] == PROSPECTIVE_PROFILE_VERSION else {}
    for name, marker in markers.items():
        bindings[f'prospective:{name}'] = marker
    measured = {}
    for scope, observation in observations.items():
        keys(observation, {'started_ns', 'completed_ns', 'facts'})
        start, end = observation['started_ns'], observation['completed_ns']
        if (type(start) is not int or type(end) is not int or not 0 < start <= end <= now or end >= start + a.LEASE_NS
                or not _historical and now >= start + a.LEASE_NS):
            refuse('observation_time')
        starts.append(start); measured[scope] = observation['facts']
        projected = (review_challenges(measured[scope], markers)
                     if scope == 'routing' and plan['version'] == PROSPECTIVE_PROFILE_VERSION else measured[scope])
        if scope not in ('cohort', 'drain') and canonical(projected) != canonical(resolve(plan['expected'][scope], bindings)):
            refuse('observation_scope')
    if proof['observed_ns'] != min(starts):
        refuse('observation_start')
    process = measured['process']; keys(process, {'pid', 'started_ticks', 'uid', 'executable_sha256', 'argv_sha256', 'config_sha256'})
    identity(process['pid']); identity(process['started_ticks']); counter(process['uid'])
    for key in ('executable_sha256', 'argv_sha256', 'config_sha256'):
        sha(process[key])
    if process['config_sha256'] != bindings['configuration_sha256']:
        refuse('process_configuration')
    module_facts = measured['modules']
    keys(module_facts, {'modules', 'executable_images_sha256'})
    if module_facts['executable_images_sha256'] != module_observation.image_digest(plan['executable_images']):
        refuse('image_approval')
    modules = module_facts['modules']
    if type(modules) is not dict or not 1 <= len(modules) <= 128:
        refuse('modules')
    for path, value in modules.items():
        if re.fullmatch(r'/usr/lib/apache2/modules/mod_[a-z0-9_]+\.so', path) is None:
            refuse('module_path')
        sha(value)
    cohort = measured['cohort']; keys(cohort, {'parent_pid', 'parent_started_ticks', 'generation', 'manifest_sha256', 'mpm_generation', 'workers'})
    identity(cohort['parent_pid']); identity(cohort['parent_started_ticks']); identity(cohort['generation'])
    members = workers(cohort['workers'])
    if (not members or cohort['parent_pid'] != process['pid'] or cohort['parent_started_ticks'] != process['started_ticks']
            or cohort['generation'] != manifest['generation'] or cohort['manifest_sha256'] != digest(snapshot.manifest)
            or type(cohort['mpm_generation']) is not int or cohort['mpm_generation'] < 0
            or any(row['pid'] == process['pid'] for row in members)):
        refuse('cohort')
    drain = measured['drain']; keys(drain, {'parent_generation', 'previous_workers', 'remaining_workers'})
    if (type(drain['parent_generation']) is not int or drain['parent_generation'] != floor['previous_generation']
            or canonical(drain['previous_workers']) != canonical(floor['previous_workers']) or drain['remaining_workers'] != []
            or not renewed and any(row in members for row in floor['previous_workers'])
            or cohort['mpm_generation'] != (plan['bootstrap_mpm_generation'] if floor['previous_generation'] == 0 else floor['previous_mpm_generation'] + (0 if renewed else 1))):
        refuse('drain')
    listeners = measured['listeners']
    if type(listeners) is not list or not 1 <= len(listeners) <= 16:
        refuse('listeners')
    endpoints = set()
    owners = {(process['pid'], process['started_ticks'])} | {(row['pid'], row['started_ticks']) for row in members}
    for listener in listeners:
        keys(listener, {'address', 'port', 'protocol', 'namespace_inode', 'owner_pid', 'owner_started_ticks'})
        if (type(listener['address']) is not str or not listener['address'] or type(listener['port']) is not int
                or not 0 < listener['port'] < 65536 or listener['protocol'] not in ('http', 'https')
                or (listener['owner_pid'], listener['owner_started_ticks']) not in owners):
            refuse('listener')
        identity(listener['namespace_inode']); endpoint = (listener['address'], listener['port'])
        if endpoint in endpoints:
            refuse('listener')
        endpoints.add(endpoint)
    if {row['protocol'] for row in listeners} != {'http', 'https'}:
        refuse('listeners')
    cutover = measured['cutover']; keys(cutover, {'legacy_processes', 'remaining_processes', 'legacy_listeners', 'remaining_listeners'})
    workers(cutover['legacy_processes'])
    if (cutover['remaining_processes'] != [] or cutover['remaining_listeners'] != []
            or type(cutover['legacy_listeners']) is not list
            or any((row['pid'], row['started_ticks']) in owners for row in cutover['legacy_processes'])
            or digest(canonical(cutover)) != manifest['legacy_cutover_sha256']):
        refuse('cutover')
    legacy_ids = {(row['pid'], row['started_ticks']) for row in cutover['legacy_processes']}
    for listener in cutover['legacy_listeners']:
        keys(listener, {'address', 'port', 'protocol', 'namespace_inode', 'owner_pid', 'owner_started_ticks'})
        if (type(listener['address']) is not str or not listener['address'] or type(listener['port']) is not int or not 0 < listener['port'] < 65536
                or listener['protocol'] not in ('http', 'https') or (listener['owner_pid'], listener['owner_started_ticks']) not in legacy_ids):
            refuse('cutover_listener')
        identity(listener['namespace_inode'])
    tls = measured['tls']
    tls_hosts = {host for row in manifest['routes'] if row['mode'] == 'admission' for host in row['hosts']} | {plan['panel_host']}
    if type(tls) is not dict or set(tls) != tls_hosts:
        refuse('tls_coverage')
    for host, certificate in tls.items():
        keys(certificate, {'sni', 'certificate_sha256', 'chain_sha256', 'trust_sha256', 'not_before_utc_s', 'not_after_utc_s'})
        if (certificate['sni'] != host or type(certificate['not_before_utc_s']) is not int or type(certificate['not_after_utc_s']) is not int
                or not 0 < certificate['not_before_utc_s'] <= proof['observed_utc_s'] <= proof['completed_utc_s'] < certificate['not_after_utc_s']
                or not _historical and utc >= certificate['not_after_utc_s']):
            refuse('tls')
        for key in ('certificate_sha256', 'chain_sha256', 'trust_sha256'):
            sha(certificate[key])
    routing = measured['routing']; expected_cases = {'default:http', 'default:https', 'panel:http', 'panel:https'}
    expected_cases |= {f'{host}:{case}' for host in names for case in ('http', 'https', 'wrong-sni', 'old-authorizer')}
    if type(routing) is not dict or set(routing) != expected_cases:
        refuse('probe_coverage')
    admitted_hosts = {host: row for row in manifest['routes'] if row['mode'] == 'admission' for host in row['hosts']}
    for case, probe in routing.items():
        common = {'host', 'sni', 'protocol', 'status', 'frontend_generation', 'authorizer_generation', 'service_id', 'customer_id', 'handler'}
        keys(probe, common | ({'marker_sha256', 'challenge_body_sha256'} if case in markers else {'body_sha256'}))
        if (probe['protocol'] not in ('http', 'https') or type(probe['status']) is not int or probe['status'] != 0 and not 100 <= probe['status'] < 600
                or type(probe['frontend_generation']) is not int or probe['frontend_generation'] != manifest['generation']
                or probe['handler'] not in ('denied', 'fpm', 'panel', 'tls-refused') or type(probe['host']) is not str or type(probe['sni']) is not str):
            refuse('probe')
        if case not in markers:
            sha(probe['body_sha256'])
        counter(probe['authorizer_generation']); counter(probe['service_id']); counter(probe['customer_id'])
        host, kind = case.rsplit(':', 1)
        expected_protocol = 'http' if kind == 'http' else 'https'
        if (probe['protocol'] != expected_protocol or expected_protocol == 'http' and probe['sni'] != ''
                or expected_protocol == 'https' and kind != 'wrong-sni' and probe['sni'] != probe['host']):
            refuse('probe_protocol')
        if host not in ('default', 'panel'):
            if probe['host'] != host:
                refuse('probe_host')
            if kind == 'wrong-sni' and (a.hostname(probe['sni']) == host or probe['sni'] == plan['panel_host']):
                refuse('probe_sni')
            if kind == 'old-authorizer' and probe['authorizer_generation'] >= manifest['generation']:
                refuse('probe_authorizer')
        rejected = (probe['status'], probe['handler']) in ((403, 'denied'), (0, 'tls-refused'))
        if probe['status'] == 0 and (probe['protocol'] != 'https' or probe['handler'] != 'tls-refused' or probe.get('body_sha256') != digest(b'')):
            refuse('tls_refusal')
        if case.startswith('default:') and (not rejected or probe['service_id'] != 0 or probe['customer_id'] != 0
                                            or a.hostname(probe['host']) in names + [plan['panel_host']]):
            refuse('default_probe')
        if case.endswith(('wrong-sni', 'old-authorizer')) and not rejected:
            refuse('separation_probe')
        if case.startswith('panel:') and (probe['host'] != plan['panel_host'] or probe['status'] != 200 or probe['handler'] != 'panel'
                                         or probe['service_id'] != 0 or probe['customer_id'] != 0):
            refuse('panel_probe')
        if case.endswith((':http', ':https')) and not case.startswith(('default:', 'panel:')):
            host = case.rsplit(':', 1)[0]; route = admitted_hosts.get(host)
            if route is not None:
                if (probe['host'] != host or probe['status'] != 200 or probe['handler'] != 'fpm'
                        or probe['service_id'] != route['service_id'] or probe['customer_id'] != route['customer_id']
                        or probe['authorizer_generation'] != manifest['generation']):
                    refuse('admitted_probe')
            elif not rejected:
                refuse('held_probe')
    return manifest, contexts, proof


@dataclasses.dataclass(frozen=True)
class Frame:
    artifact: bytes
    manifest: bytes
    candidate: bytes
    primary: bytes


@dataclasses.dataclass(frozen=True)
class HoldFrame:
    identity: bytes
    generation: int


def hold_identity(context):
    """Stable pre-transition identity; never predicts the post-transition epoch."""
    keys(context['pins'], {'generation', 'profile_sha256', 'bundle_sha256', 'source_sha256', 'inventory_sha256'})
    sid, cid = identity(context['service_id']), identity(context['customer_id'])
    paths = [sid, cid, f'/var/lib/sitecritter/tenants/service-{sid}/public', f'/var/lib/sitecritter/tenants/service-{sid}/data']
    core = {key: context[key] for key in ('activation_id', 'service_id', 'customer_id', 'job_id', 'attempt_id',
                                       'runtime_job_id', 'runtime_attempt_id', 'epoch_before')}
    for value in core.values():
        identity(value)
    core.update(payload_sha256=digest(php_json(context['payload'])), target_fingerprint=digest(php_json(paths).replace(b'/', b'\\/')),
                hosts_sha256=sha(context['origin']['hosts_sha256']),
                **{key: sha(context['pins'][key]) for key in ('profile_sha256', 'bundle_sha256', 'source_sha256')})
    return dict(mode='activation', **{key: context[key] for key in ('service_id', 'customer_id', 'job_id', 'attempt_id', 'activation_id')},
                authority_sha256=digest(canonical(core)))


def validate_hold(held):
    if type(held) is not HoldFrame:
        refuse('hold_frame')
    identity(held.generation); value = decode(held.identity, 8192)
    keys(value, {'mode', 'service_id', 'customer_id', 'job_id', 'attempt_id', 'activation_id', 'authority_sha256'})
    for key in ('service_id', 'customer_id', 'job_id', 'attempt_id'):
        identity(value[key])
    sha(value['authority_sha256'])
    if value['mode'] == 'activation':
        identity(value['activation_id'])
    elif value['mode'] != 'retirement' or value['activation_id'] is not None:
        refuse('hold_frame')
    return value


def primary(frame, manifest, contexts, *, renewal=False, held=None):
    value = decode(frame.primary)
    keys(value, {'version', 'source_sha256', 'inventory', 'publication', 'status', 'authority', 'rows', 'hold_identity'})
    if (type(value['version']) is not int or value['version'] != 2 or value['source_sha256'] != manifest['source_sha256']
            or canonical(value['inventory']) != canonical(manifest['inventory']) or canonical(value['publication']) != canonical(manifest['publication'])):
        refuse('source_frame')
    if renewal:
        if value['status'] != 'completed' or value['authority'] != 'accepted-readonly':
            refuse('renewal_authority')
    elif (value['status'] != 'running' or value['authority'] !=
          ('armed-activation' if manifest['publication']['mode'] == 'activation' else 'current-lifecycle-stop')):
        refuse('mutation_authority')
    if not renewal:
        reserved = validate_hold(held)
        if (canonical(value['hold_identity']) != canonical(reserved)
                or any(canonical(reserved[key]) != canonical(manifest['publication'][key]) for key in reserved if key != 'authority_sha256')
                or held.generation != manifest['generation']):
            refuse('hold_binding')
        if reserved['mode'] == 'activation' and hold_identity(contexts[reserved['service_id']]) != reserved:
            refuse('hold_binding')
    rows, found, leases, arms = value['rows'], set(), {}, {}
    if type(rows) is not list or len(rows) != len(contexts):
        refuse('primary_coverage')
    for row in rows:
        keys(row, {'context_json', 'receipt_json', 'phase', 'claim_status', 'lease_sequence', 'renewal_state'})
        if type(row['context_json']) is not str:
            refuse('primary_context')
        context = decode(row['context_json'].encode(), 16384, ordered=True); sid = context.get('service_id')
        if sid in found or sid not in contexts or php_json(context) != php_json(contexts[sid]) or row['renewal_state'] != 'clear':
            refuse('primary_context')
        found.add(sid); leases[str(sid)] = counter(row['lease_sequence'])
        new = not renewal and manifest['publication']['mode'] == 'activation' and sid == manifest['publication']['service_id']
        if (row['phase'], row['claim_status']) != (('armed', 'running') if new else ('accepted', 'completed')):
            refuse('primary_phase')
        arms[str(sid)] = php_json(arm(row['receipt_json'], context, digest(frame.artifact), digest(frame.manifest),
                                    manifest['generation'], observed=new)).decode()
    return leases, arms


def checked_frame(frame):
    """Validate the exact immutable manifests and matching candidate bytes."""
    if type(frame) is not Frame:
        refuse('source_frame')
    artifact, manifest, contexts = pair(frame.artifact, frame.manifest)
    candidate = decode(frame.candidate, 16 * 1024 * 1024, ordered=True)
    if (type(candidate) is not dict or list(candidate) != [row['name'] for row in artifact['fragments']]
            or digest(frame.candidate) != manifest['candidate_sha256']
            or any(type(candidate[row['name']]) is not str or not 0 < len(candidate[row['name']].encode()) <= 65536
                   or digest(candidate[row['name']].encode()) != row['sha256'] for row in artifact['fragments'])):
        refuse('candidate')
    return artifact, manifest, contexts


class Producer:
    """Only a trusted root source selects work; publish accepts no JSON argument.

    source.lease(frame) must acquire the existing global lease, affected service
    leases in ID order, and verify the root journal/hold and primary identities.
    collect() must use current primary authority, including an owned armed edge
    or separately authorized running stop, and validate the original storage
    anchor. Under the same lease revalidate() obtains a fresh authoritative frame
    without requiring the old floor or an unspent reservation after the writer
    enters pending. The store still checks each exact owned replacement. There
    is no implementation or fallback by default.
    The observer must genuinely measure all eight finite scopes, including private
    prospective admission probes. A disabled cohort cannot supply the 200/FPM
    measurements required here. Production source/observer composition is open.
    """
    def __init__(self, source=None, observer=None, store=None, policy=None, clock=None, reservation=None):
        self.source = source if source is not None else Unavailable()
        self.observer = observer if observer is not None else Unavailable()
        self.store = store if store is not None else Unavailable()
        self.policy = policy if policy is not None else Unavailable()
        self.clock = clock if clock is not None else Clock()
        self.reservation = reservation

    def publish(self, *, renewal=False):
        self.policy.assert_enabled()
        if self.policy.role != 'root' or type(renewal) is not bool:
            refuse('producer_role')
        try:
            return self._publish(renewal)
        except BaseException:
            if not renewal:
                self.store.invalidate(self.reservation)
            raise

    def _publish(self, renewal):
        initial = self.source.collect()
        artifact, manifest, contexts = checked_frame(initial)
        revalidate = getattr(self.source, 'revalidate', None)
        if not callable(revalidate):
            refuse('revalidation_unavailable')
        with self.source.lease(initial), self.store.writer_lease():
            head = self.store.head(self.clock, None if renewal else self.reservation)
            accepted_raw, profile_raw, floor_raw, previous = head
            accepted, plan = profile(Snapshot(accepted_raw, profile_raw, b'', b'', b'', b''))
            old_floor = decode(floor_raw)
            if old_floor['state'] != ('complete' if renewal else 'held'):
                refuse('uncertain')
            previous_floor = decode(old_floor['previous_floor'].encode()) if not renewal else old_floor
            prior_contexts = {}
            if previous is None:
                if renewal or previous_floor['generation'] != 0 or manifest['parent_generation'] != 0 or manifest['generation'] != accepted['minimum_generation']:
                    refuse('bootstrap')
                previous_workers, previous_mpm, previous_ownership = [], 0, {}
            else:
                old_manifest, prior_contexts, old_proof = self.store.historical(previous, self.clock)
                if (renewal and (initial.manifest != previous.manifest or initial.artifact != previous.artifact)
                        or not renewal and (manifest['parent_generation'] != old_manifest['generation'] or manifest['generation'] != old_manifest['generation'] + 1)):
                    refuse('parent')
                previous_workers = old_proof['observations']['cohort']['facts']['workers']
                previous_mpm = old_proof['observations']['cohort']['facts']['mpm_generation']
                previous_ownership = {host: [row['service_id'], row['customer_id']] for row in old_manifest['routes'] for host in row['hosts'] + row.get('held_hosts', [])}
            if not renewal:
                publication = manifest['publication']
                for sid, context in contexts.items():
                    new = publication['mode'] == 'activation' and sid == publication['service_id']
                    if not new and (sid not in prior_contexts or php_json(context) != php_json(prior_contexts[sid])):
                        refuse('carry_context')
            held_frame = self.store.reserved_frame(self.reservation) if not renewal else None
            leases, arms = primary(initial, manifest, contexts, renewal=renewal, held=held_frame)
            def checked(read):
                self.policy.assert_enabled()
                if read() != initial or self.store.inputs() != (accepted_raw, profile_raw):
                    refuse('producer_changed')

            def current():
                checked(self.source.collect)

            def during_write():
                checked(revalidate)
            current(); observed_utc = self.clock.utc()
            measurements = self.observer.observe(initial, accepted_raw, profile_raw, previous)
            completed_utc = self.clock.utc(); boot, now = self.clock.sample()
            if type(measurements) is not dict:
                refuse('observation')
            starts = [row['started_ns'] for row in measurements.values()]
            start = min(starts) if starts else 0
            if previous is not None and start <= old_proof['observed_ns']:
                refuse('observation_replay')
            sequence = previous_floor['sequence'] + 1 if renewal else 1
            proof = dict(version=2, purpose='observed-frontend-serving-v2', generation=manifest['generation'], sequence=sequence,
                         manifest_sha256=digest(initial.manifest), artifact_sha256=digest(initial.artifact),
                         **{key: accepted[key] for key in ('profile_sha256', 'bundle_sha256', 'source_sha256', 'producer_sha256')},
                         boot_id=boot, observed_ns=start, expires_ns=start + a.LEASE_NS, observed_utc_s=observed_utc,
                         completed_utc_s=completed_utc, route_leases=leases, route_arms=arms, observations=measurements)
            floor = dict(version=2, state='complete', generation=manifest['generation'], sequence=sequence,
                         manifest_sha256=proof['manifest_sha256'], artifact_sha256=proof['artifact_sha256'], proof_sha256=digest(canonical(proof)),
                         previous_generation=previous_floor['generation'], previous_workers=previous_workers,
                         previous_mpm_generation=previous_mpm, previous_ownership=previous_ownership)
            snapshot = Snapshot(accepted_raw, profile_raw, canonical(floor), canonical(proof), initial.artifact, initial.manifest)
            validate(snapshot, self.clock)
            if (previous is not None and plan['version'] == PROSPECTIVE_PROFILE_VERSION
                    and challenges(proof) & challenges(old_proof)):
                refuse('prospective_challenge_replay')
            current()
            self.store.commit(head, snapshot, current, during_write)
            during_write()
            if self.store.read() != snapshot:
                refuse('publication_unconfirmed')
            validate(snapshot, self.clock)
            return snapshot


class Store:
    def __init__(self, reader=None):
        self.reader = reader if reader is not None else Unavailable()

    def read(self):
        accepted = self.reader.read(ACCEPTED, 8192)
        plan = self.reader.read(PROFILE, LIMIT)
        floor = self.reader.read(ROOT + '/floor.json', LIMIT)
        proof = self.reader.read(ROOT + '/current.json', LIMIT)
        value = decode(proof)
        if type(value) is not dict:
            refuse('proof')
        artifact = self.reader.read(ROOT + '/artifacts/' + sha(value.get('artifact_sha256')) + '.json', LIMIT)
        manifest = self.reader.read(ROOT + '/manifests/' + sha(value.get('manifest_sha256')) + '.json', LIMIT)
        return Snapshot(accepted, plan, floor, proof, artifact, manifest)


class ActivatedAuthority:
    def __init__(self, sql):
        self.sql = sql

    def current_activated(self, request):
        policy = self.sql.policy
        policy.assert_enabled()
        if policy.role != 'admission' or policy.config.get('admission_policy') != 'activation-v2':
            refuse('sql_policy')
        return self.sql.call('admit-activated', request)


@dataclasses.dataclass(frozen=True)
class ServingReadback:
    """Exact admission identity for trusted, internal acceptance consumers.

    Not a wire response, bearer credential, or replacement for a live probe.
    """
    host: str
    service_id: int
    customer_id: int
    activation_id: int
    frontend_job_id: int
    frontend_attempt_id: int
    runtime_job_id: int
    runtime_attempt_id: int
    frontend_generation: int
    lease_sequence: int
    claim_status: str
    context_sha256: str
    receipt_sha256: str


class Admission(a.Admission):
    def __init__(self, authority=None, readiness=None, clock=None, enabled=False, frontend=None):
        super().__init__(authority, readiness, clock if clock is not None else Clock(), enabled, frontend)

    def readback(self, raw):
        """Return the observation only after the existing full fail-closed checks."""
        if self.enabled is not True or self.authority is None or self.readiness is None or type(self.frontend) is not Store:
            refuse('disabled')
        request = a.request(raw); before = self.readiness.read(request['service_id'])
        binding = a.validate_evidence(before, self.clock)
        if binding['service_id'] != request['service_id'] or binding['customer_id'] != request['customer_id']:
            refuse('tenant')
        snapshot = self.frontend.read(); manifest, contexts, proof = validate(snapshot, self.clock)
        context = contexts.get(request['service_id'])
        route = next((row for row in manifest['routes'] if row['service_id'] == request['service_id']), None)
        if (context is None or context['customer_id'] != request['customer_id'] or route is None or request['host'] not in route['hosts']
                or request['frontend_generation'] != manifest['generation'] or context['fpm_binding'] != binding):
            refuse('route')
        current = self.authority.current_activated({key: value for key, value in request.items() if key != 'frontend_generation'})
        keys(current, a.BINDING | {'host'} | SQL_EXTRA)
        if (a.binding({key: current[key] for key in a.BINDING}) != binding or current['host'] != request['host']
                or type(current['activation_id']) is not int or current['activation_id'] != context['activation_id']
                or current['activation_context_sha256'] != digest(php_json(context))
                or current['activation_receipt_sha256'] != digest(proof['route_arms'][str(request['service_id'])].encode())
                or type(current['activation_lease_sequence']) is not int
                or current['activation_lease_sequence'] != proof['route_leases'][str(request['service_id'])]
                or current['activation_claim_status'] not in ('running', 'completed')):
            refuse('primary')
        after_snapshot = self.frontend.read()
        if after_snapshot != snapshot:
            refuse('changed')
        validate(after_snapshot, self.clock)
        after = self.readiness.read(request['service_id'])
        if before != after or a.validate_evidence(after, self.clock) != binding:
            refuse('fpm_changed')
        return ServingReadback(
            request['host'], request['service_id'], request['customer_id'],
            context['activation_id'], context['job_id'], context['attempt_id'],
            context['runtime_job_id'], context['runtime_attempt_id'], manifest['generation'],
            current['activation_lease_sequence'], current['activation_claim_status'],
            current['activation_context_sha256'], current['activation_receipt_sha256'],
        )

    def allow(self, raw):
        try:
            self.readback(raw)
            return True
        except Exception:
            return False
