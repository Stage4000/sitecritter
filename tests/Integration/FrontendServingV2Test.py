"""V2 contract/state tests. SQLite, primary and OS observations are explicit fakes.

The owned-tree cases exercise real POSIX descriptors only; none starts services,
binds protected ports, installs acceptance, or constitutes Apache/host proof.
"""
import contextlib
import copy
import dataclasses
import functools
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import types
import unittest
from unittest import mock

sys.dont_write_bytecode = True
REPO = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(REPO / 'native'))
import frontend_serving_v2 as v
import frontend_serving_store as s

HOST = 'site.customer.invalid'
PANEL = 'panel.sitecritter.invalid'
BOOT = '11111111-1111-4111-8111-111111111111'
H = 'a' * 64


class Clock:
    now = 100_000_000_000
    wall = 1_800_000_000
    boot = BOOT

    def sample(self):
        return self.boot, self.now

    def utc(self):
        return self.wall


class MemoryIO:
    """Deterministic storage/crash seam; not ownership or filesystem proof."""
    def __init__(self, values):
        self.values = {key: (value, index) for index, (key, value) in enumerate(values.items(), 1)}
        self.serial = len(values)
        self.events = []
        self.fail = None
        self.locked = False

    def owned(self, path, limit=v.LIMIT):
        return self.values[path]

    def read(self, path, limit):
        return self.owned(path, limit)[0]

    def same(self, path, expected):
        if self.values.get(path) != expected:
            v.refuse('fixture_changed')

    def event(self, label):
        self.events.append(label)
        if self.fail == label:
            raise RuntimeError('simulated power loss')

    def write(self, path, raw):
        if path in self.values:
            v.refuse('fixture_collision')
        self.serial += 1
        self.values[path] = (raw, self.serial)
        self.event('write:' + path)
        return self.values[path]

    def replace(self, path, previous, staged_path, staged):
        self.same(path, previous); self.same(staged_path, staged)
        self.values[path] = self.values.pop(staged_path)
        self.event('replace:' + path + ':' + v.decode(staged[0]).get('state', 'proof'))
        return self.values[path]

    @contextlib.contextmanager
    def writer_lease(self):
        if self.locked:
            v.refuse('fixture_locked')
        self.locked = True
        try:
            yield
        finally:
            self.locked = False


@functools.lru_cache(maxsize=None)
def php(mode, profile_sha, artifact_sha, manifest_sha, inventory_sha):
    result = subprocess.run(['php', str(REPO / 'tests/Fixtures/FrontendServingContext.php'), mode,
                             profile_sha, artifact_sha, manifest_sha, inventory_sha],
                            capture_output=True, check=True, timeout=20)
    return json.loads(result.stdout)


def probe(host, protocol, handler, *, sid=0, cid=0, sni=None, authorizer='$generation'):
    return dict(host=host, sni=(host if protocol == 'https' else '') if sni is None else sni,
                protocol=protocol, status=200 if handler in ('fpm', 'panel') else 403,
                body_sha256=H, frontend_generation='$generation', authorizer_generation=authorizer,
                service_id=sid, customer_id=cid, handler=handler)


@functools.lru_cache(maxsize=2)
def fixture(second_held=False, cutover_raw=None, profile_version=4, denied_marker=None):
    inventory = [dict(domain_name=HOST, service_id=1, customer_id=2, status='dns_ready', is_primary=1)]
    cutover = v.decode(cutover_raw) if cutover_raw is not None else dict(legacy_processes=[], remaining_processes=[], legacy_listeners=[], remaining_listeners=[])
    routing = {}
    for protocol in ('http', 'https'):
        routing['default:' + protocol] = probe('unknown.example.invalid', protocol, 'denied')
        routing['panel:' + protocol] = probe(PANEL, protocol, 'panel')
        case = HOST + ':' + protocol
        routing[case] = probe(HOST, protocol, 'fpm', sid=1, cid=2)
        if profile_version == 5:
            routing[case].pop('body_sha256')
            routing[case]['marker_sha256'] = '$prospective:' + case
    routing[HOST + ':wrong-sni'] = probe(HOST, 'https', 'denied', sni='wrong.example.invalid')
    routing[HOST + ':old-authorizer'] = probe(HOST, 'https', 'denied', authorizer=0)
    if second_held:
        second = 'held.second.invalid'
        inventory.append(dict(domain_name=second, service_id=2, customer_id=3, status='pending', is_primary=1))
        inventory.sort(key=lambda row: row['domain_name'])
        for kind in ('http', 'https', 'wrong-sni', 'old-authorizer'):
            routing[second + ':' + kind] = probe(second, 'http' if kind == 'http' else 'https', 'denied',
                                                sni='wrong.example.invalid' if kind == 'wrong-sni' else None,
                                                authorizer=0 if kind == 'old-authorizer' else '$generation')
    images={'/usr/sbin/apache2':H,'/usr/lib/apache2/modules/mod_authnz_fcgi.so':H,'/usr/lib/x86_64-linux-gnu/libc.so.6':'1'*64}
    expected = dict(process=dict(pid=7000, started_ticks=100, uid=0, executable_sha256=H, argv_sha256=H,
                                 config_sha256='$configuration_sha256'),
                    modules=dict(modules={'/usr/lib/apache2/modules/mod_authnz_fcgi.so':H},
                                 executable_images_sha256=v.module_observation.image_digest(images)),
                    listeners=[dict(address='127.0.0.1', port=port, protocol=protocol, namespace_inode=42,
                                    owner_pid=7000, owner_started_ticks=100) for port, protocol in ((80, 'http'), (443, 'https'))],
                    cutover=cutover,
                    tls={host: dict(sni=host, certificate_sha256=H, chain_sha256=H, trust_sha256=H,
                                    not_before_utc_s=1_700_000_000, not_after_utc_s=1_900_000_000) for host in (HOST, PANEL)},
                    routing=routing)
    if denied_marker is not None:
        namespace, pid, ticks, http_port, https_port, body_digest = denied_marker
        for protocol, port in (('http', http_port), ('https', https_port)):
            row = expected['routing']['default:' + protocol]
            row['body_sha256'] = body_digest
            expected['listeners'][0 if protocol == 'http' else 1].update(
                namespace_inode=namespace,owner_pid=pid,owner_started_ticks=ticks,port=port)
    configuration = dict(files={v.process_observation.LAYOUT.master:H}, environment_sha256=H,
                         cohort_key_sha256=H, worker_uid=33, probe_port=990)
    plan = v.canonical(dict(version=profile_version, purpose='frontend-serving-profile', panel_host=PANEL,
                            bootstrap_mpm_generation=0, executable_images=images, apache_configuration=configuration, expected=expected))
    inventory_sha = v.digest(v.canonical(inventory))
    initial = php('accepted', v.digest(plan), 'e' * 64, 'f' * 64, inventory_sha)
    context = json.loads(initial['row']['context_json'])
    _, core = v.route_context(initial['row']['context_json'], [HOST])
    publication = dict(mode='activation', **{key: context[key] for key in ('service_id', 'customer_id', 'job_id', 'attempt_id', 'activation_id')},
                       context_sha256=v.digest(v.php_json(context)))
    candidate = v.php_json({name: '# fixture ' + name + '\n' for name in
                            ('000-deny.conf', '010-panel.conf', '100-service-1.conf') + (('100-service-2.conf',) if second_held else ())})
    shared = dict(generation=9, parent_generation=0, profile_sha256=v.digest(plan), bundle_sha256='b' * 64,
                  source_sha256='c' * 64, inventory_sha256=inventory_sha, legacy_cutover_sha256=v.digest(v.canonical(cutover)),
                  candidate_sha256=v.digest(candidate))
    artifact = v.canonical(dict(version=2, purpose='frontend-artifact-inventory', **shared,
                               fragments=[dict(name=name, sha256=v.digest(body.encode()), uid=0, gid=0, mode=0o644)
                                          for name, body in v.decode(candidate, ordered=True).items()]))
    routes = [dict(mode='admission', service_id=1, customer_id=2, hosts=[HOST], held_hosts=[],
                   context_json=initial['row']['context_json'], route_core_sha256=core)]
    if second_held:
        routes.append(dict(mode='held', service_id=2, customer_id=3, hosts=['held.second.invalid']))
    manifest = v.canonical(dict(version=2, purpose='frontend-serving-manifest', **shared,
                               artifact_sha256=v.digest(artifact), inventory=inventory, retained=[], publication=publication,
                               routes=routes))
    accepted = v.canonical(dict(version=profile_version, purpose='native-frontend-serving-acceptance', profile_sha256=v.digest(plan),
                               bundle_sha256='b' * 64, source_sha256='c' * 64, producer_sha256='d' * 64,
                               boot_id=BOOT, minimum_generation=9, evidence_sha256=H))
    results = {mode: php(mode, v.digest(plan), v.digest(artifact), v.digest(manifest), inventory_sha)
               for mode in ('prepared', 'armed', 'accepted')}
    assert results['armed']['row']['context_json'] == initial['row']['context_json']
    assert results['accepted']['row']['context_json'] == initial['row']['context_json']
    prepared = results['prepared']
    if prepared['private_hold'] != prepared['row']['context_json']:
        raise AssertionError('Prepared primary projection changed canonical context bytes')
    held_context = json.loads(prepared['private_hold'])
    held = v.HoldFrame(v.canonical(v.hold_identity(held_context)), held_context['pins']['generation'])
    return dict(artifact=artifact, manifest=manifest, candidate=candidate, acceptance=accepted, plan=plan,
                context=context, results=results, held=held)


class Source:
    def __init__(self, data):
        self.data = data
        self.renewal = False
        self.frame = None
        self.calls = 0
        self.hook = None

    def collect_hold(self):
        return self.data['held']

    def collect(self):
        return self.revalidate()

    def revalidate(self):
        self.calls += 1
        if self.hook:
            self.hook(self)
        if self.frame is not None:
            return self.frame
        manifest = v.decode(self.data['manifest'])
        activation = manifest['publication']['mode'] == 'activation'
        primary = dict(version=2, source_sha256='c' * 64, inventory=manifest['inventory'], publication=manifest['publication'],
                       status='completed' if self.renewal else 'running',
                       authority='accepted-readonly' if self.renewal else ('armed-activation' if activation else 'current-lifecycle-stop'),
                       rows=[self.data['results']['accepted' if self.renewal or not activation else 'armed']['row']],
                       hold_identity=v.decode(self.data['held'].identity))
        return v.Frame(self.data['artifact'], self.data['manifest'], self.data['candidate'], v.canonical(primary))

    @contextlib.contextmanager
    def lease(self, frame):
        assert frame == self.collect()
        yield

    @contextlib.contextmanager
    def lease_hold(self, frame):
        assert frame == self.collect_hold()
        yield


class Observer:
    def __init__(self, clock):
        self.clock = clock
        self.transform = lambda value: value

    def observe(self, frame, acceptance, profile, previous):
        manifest = v.decode(frame.manifest); plan = v.decode(profile)
        bindings = dict(generation=manifest['generation'], manifest_sha256=v.digest(frame.manifest),
                        artifact_sha256=v.digest(frame.artifact), boot_id=BOOT, parent_generation=manifest['parent_generation'],
                        candidate_sha256=manifest['candidate_sha256'])
        bindings['configuration_sha256'] = v.process_observation.configuration_digest(
            plan['apache_configuration'], manifest['generation'], v.decode(frame.artifact)['fragments'], v.digest(frame.manifest))
        markers = {}
        if plan['version'] == 5:
            _, _, contexts = v.pair(frame.artifact,frame.manifest)
            markers = v.prospective_rows(manifest,contexts)
            bindings.update({f'prospective:{name}':marker for name,marker in markers.items()})
        facts = {key: v.resolve(value, bindings) for key, value in plan['expected'].items()}
        for name in markers:
            facts['routing'][name]['challenge_body_sha256'] = v.digest(f'{name}:{self.clock.now}'.encode())
        old = v.decode(previous.proof) if previous is not None else None
        old_cohort = old['observations']['cohort']['facts'] if old else None
        new = old is not None and old['generation'] != manifest['generation']
        facts['cohort'] = dict(parent_pid=7000, parent_started_ticks=100, generation=manifest['generation'],
                               manifest_sha256=v.digest(frame.manifest), mpm_generation=old_cohort['mpm_generation'] + int(new) if old else 0,
                               workers=([dict(pid=7002, started_ticks=120)] if new else old_cohort['workers']) if old else [dict(pid=7001, started_ticks=110)])
        facts['drain'] = dict(parent_generation=old['generation'] if old else 0,
                              previous_workers=old_cohort['workers'] if old else [], remaining_workers=[])
        return self.transform({key: dict(started_ns=self.clock.now - 100, completed_ns=self.clock.now - 10, facts=value)
                               for key, value in facts.items()})


def bootstrap(data):
    floor = dict(version=2, state='complete', generation=0, sequence=0, manifest_sha256='0' * 64,
                 artifact_sha256='0' * 64, proof_sha256='0' * 64, previous_generation=0,
                 previous_workers=[], previous_mpm_generation=0, previous_ownership={})
    return {v.ACCEPTED: data['acceptance'], v.PROFILE: data['plan'], v.ROOT + '/floor.json': v.canonical(floor)}


def retirement(data):
    artifact = v.decode(data['artifact']); manifest = v.decode(data['manifest'])
    for value in (artifact, manifest): value.update(generation=10, parent_generation=9)
    manifest['publication'] = dict(mode='retirement', service_id=2, customer_id=3, job_id=22, attempt_id=32,
                                   activation_id=None, context_sha256=None)
    manifest['inventory'] = [row for row in manifest['inventory'] if row['service_id'] != 2]
    manifest['retained'] = [dict(service_id=2, customer_id=3, hosts=['held.second.invalid'])]
    manifest['routes'][1]['mode'] = 'retired'
    for value in (artifact, manifest): value['inventory_sha256'] = v.digest(v.canonical(manifest['inventory']))
    data['artifact'] = v.canonical(artifact); manifest['artifact_sha256'] = v.digest(data['artifact'])
    data['manifest'] = v.canonical(manifest)
    data['held'] = v.HoldFrame(v.canonical(dict(mode='retirement', service_id=2, customer_id=3, job_id=22,
                                               attempt_id=32, activation_id=None, authority_sha256=H)), 10)


class ServingTests(unittest.TestCase):
    def setUp(self):
        self.data = copy.deepcopy(fixture()); self.clock = Clock()
        self.io = MemoryIO(bootstrap(self.data)); self.store = s.PublicationStore(self.io)
        self.source = Source(self.data); self.observer = Observer(self.clock)
        self.policy = types.SimpleNamespace(role='root', assert_enabled=lambda: None)

    def publish(self):
        reservation = self.store.hold(self.source, self.policy, self.clock)
        self.producer = v.Producer(self.source, self.observer, self.store, self.policy, self.clock, reservation)
        return self.producer.publish()

    def gate(self):
        evidence = v.a.canonical(v.a.lease_evidence(self.data['context']['fpm_binding'], BOOT, self.clock.now - 100, self.clock.now, True))
        self.readiness = types.SimpleNamespace(read=lambda sid: evidence)
        self.sql = copy.deepcopy(self.data['results']['accepted']['sql']); self.queries = []
        def current(request):
            self.queries.append(request)
            return self.sql
        self.authority = types.SimpleNamespace(current_activated=current)
        self.engine = v.Admission(self.authority, self.readiness, self.clock, True, v.Store(self.io))
        self.request = v.a.canonical(dict(version=1, operation='admit', host=HOST, service_id=1, customer_id=2, frontend_generation=9))
        return self.engine.allow(self.request)

    def rewrite(self, snapshot, part, change):
        value = v.decode(getattr(snapshot, part)); change(value)
        snapshot = dataclasses.replace(snapshot, **{part: v.canonical(value)})
        if part == 'proof':
            floor = v.decode(snapshot.floor); floor['proof_sha256'] = v.digest(snapshot.proof)
            snapshot = dataclasses.replace(snapshot, floor=v.canonical(floor))
        return snapshot

    def test_actual_php_context_receipt_and_one_fresh_sql_statement(self):
        snapshot = self.publish()
        manifest, contexts, proof = v.validate(snapshot, self.clock)
        self.assertEqual(self.data['context'], contexts[1])
        self.assertEqual(self.data['results']['accepted']['row']['receipt_json'], proof['route_arms']['1'])
        self.assertTrue(self.gate())
        self.assertEqual(1, len(self.queries)); self.assertNotIn('frontend_generation', self.queries[0])
        self.assertEqual(9, manifest['generation']); self.assertEqual(5, contexts[1]['fpm_binding']['generation'])

    def test_internal_readback_returns_only_current_exact_serving_attempt(self):
        snap = self.publish()
        self.assertTrue(self.gate())
        self.queries.clear()
        row = self.engine.readback(self.request)
        _, contexts, proof = v.validate(snap, self.clock)
        context = contexts[1]
        self.assertEqual((HOST, 1, 2, context['activation_id']), (row.host, row.service_id, row.customer_id, row.activation_id))
        self.assertEqual((context['job_id'], context['attempt_id']), (row.frontend_job_id, row.frontend_attempt_id))
        self.assertEqual((context['runtime_job_id'], context['runtime_attempt_id']), (row.runtime_job_id, row.runtime_attempt_id))
        self.assertEqual((9, self.sql['activation_lease_sequence'], self.sql['activation_claim_status']),
                         (row.frontend_generation, row.lease_sequence, row.claim_status))
        self.assertEqual(v.digest(v.php_json(context)), row.context_sha256)
        self.assertEqual(v.digest(proof['route_arms']['1'].encode()), row.receipt_sha256)
        self.assertEqual(1, len(self.queries))
        self.assertNotIn('frontend_generation', self.queries[0])
        self.sql['activation_id'] += 1
        with self.assertRaises(v.a.Denied):
            self.engine.readback(self.request)
        self.assertFalse(self.engine.allow(self.request))

    def test_disabled_gate_cannot_return_an_internal_readback(self):
        with self.assertRaises(v.a.Denied):
            v.Admission().readback(b'{}')

    def test_cutover_measurement_enters_complete_proof_and_matches_independent_manifest_hash(self):
        # Unit, cgroup and kernel capabilities are explicit fakes here. The
        # separate cutover suite exercises real child/socket retirement.
        import FrontendCutoverObservationTest as fixture_cutover
        captured = fixture_cutover.Fixture()
        baseline = captured.capture(); captured.retired()
        facts = captured.observe(baseline)['facts']
        self.data = fixture(cutover_raw=v.canonical(facts))
        self.io = MemoryIO(bootstrap(self.data)); self.store = s.PublicationStore(self.io)
        self.source = Source(self.data)
        def collected(rows):
            expected = rows['process']['facts']
            captured.proc.current.value = v.listener_observation.Process(
                expected['pid'], expected['started_ticks'], expected['uid'], 42,
                expected['executable_sha256'], expected['argv_sha256'])
            captured.observer.clock = self.clock
            measured = captured.observe(baseline, expected)
            self.assertEqual(facts, measured['facts'])
            rows['cutover'] = measured
            return rows
        self.observer.transform = collected
        snapshot = self.publish()
        v.validate(snapshot, self.clock)
        self.assertTrue(self.gate())
        self.assertEqual(v.digest(v.canonical(facts)), v.decode(snapshot.manifest)['legacy_cutover_sha256'])
        altered = self.rewrite(snapshot, 'proof', lambda proof: proof['observations']['cutover']['facts'].update(legacy_listeners=[]))
        with self.assertRaises(v.a.Denied): v.validate(altered, self.clock)

    def test_cohort_component_output_enters_complete_proof_without_adapting_its_facts(self):
        # Explicit kernel/probe fakes here; actual reload/drain is exercised by
        # ApacheDeniedObservationTest. Other serving scopes remain fixture data.
        c = v.cohort_observation
        calls = []
        def collected(rows):
            process = rows['process']['facts']
            parent = c.listener.Process(process['pid'], process['started_ticks'], process['uid'], 42,
                                        process['executable_sha256'], process['argv_sha256'])
            @contextlib.contextmanager
            def opened(pid):
                self.assertEqual(parent.pid, pid)
                yield types.SimpleNamespace(process=lambda: parent)
            facts = rows['cohort']['facts']
            members = tuple(c.apache.Worker(w['pid'], w['started_ticks'], False, False) for w in facts['workers'])
            report = c.apache.Cohort((BOOT, parent.pid, parent.started_ticks),
                                     c.apache.DeniedWorker(9, facts['manifest_sha256'], members[0].pid, members[0].started),
                                     0, members)
            def probe(number, digest):
                calls.append((number, digest))
                return report
            collector = c.CohortObservation(types.SimpleNamespace(observe=probe),
                                            types.SimpleNamespace(open=opened), clock=self.clock)
            rows.update(collector.observe(process, 9, facts['manifest_sha256'],
                                           dict(generation=0, mpm_generation=0, workers=[], renewal=False), 0))
            return rows
        self.observer.transform = collected
        snapshot = self.publish()
        v.validate(snapshot, self.clock)
        self.assertTrue(self.gate())
        self.assertEqual(2, len(calls))
        self.assertEqual(1, len(self.queries))

    def test_disabled_unavailable_and_v1_never_authorize(self):
        self.assertFalse(v.Admission().allow(b'{}'))
        with self.assertRaises(v.a.Denied): v.Producer().publish()
        with self.assertRaises(v.a.Denied): s.PublicationStore().hold(self.source, self.policy, self.clock)
        self.publish(); self.assertTrue(self.gate())
        self.engine.enabled = False; self.assertFalse(self.engine.allow(self.request))
        self.engine.enabled = True; self.engine.frontend = types.SimpleNamespace(read=self.store.read)
        self.assertFalse(self.engine.allow(self.request))
        self.engine.frontend = v.Store(self.io)
        self.io.values[v.ROOT + '/current.json'] = (v.canonical(dict(version=1, healthy=True)), 999)
        self.assertFalse(self.engine.allow(self.request))

    def test_all_sql_projection_fields_revoke(self):
        self.publish(); self.assertTrue(self.gate())
        original = copy.deepcopy(self.sql)
        for key, value in original.items():
            with self.subTest(field=key):
                self.sql = dict(original, **{key: value + 1 if type(value) is int else 'revoked'})
                self.assertFalse(self.engine.allow(self.request))
        self.sql = dict(original, extra=True); self.assertFalse(self.engine.allow(self.request))
        self.sql = dict(original, activation_id=True); self.assertFalse(self.engine.allow(self.request))

    def test_tenant_host_generation_and_held_names_deny_before_sql(self):
        self.publish(); self.assertTrue(self.gate()); self.queries.clear()
        request = json.loads(self.request)
        for key, value in [('host', PANEL), ('host', 'foreign.example.invalid'), ('service_id', 2), ('customer_id', 3), ('frontend_generation', 8)]:
            with self.subTest(field=key, value=value):
                self.assertFalse(self.engine.allow(v.a.canonical(dict(request, **{key: value}))))
        self.assertEqual([], self.queries)

    def test_root_fpm_races_and_expiry_deny(self):
        snapshot = self.publish(); self.assertTrue(self.gate())
        original = self.authority.current_activated
        def race(request):
            result = original(request)
            self.io.values[v.ROOT + '/floor.json'] = (b'{}', 999)
            return result
        self.authority.current_activated = race
        self.assertFalse(self.engine.allow(self.request))
        self.io.values[v.ROOT + '/floor.json'] = (snapshot.floor, 1000)
        self.authority.current_activated = original
        before = self.readiness.read(1); count = [0]
        def read(sid):
            count[0] += 1
            return before if count[0] == 1 else b'{}'
        self.readiness.read = read; self.assertFalse(self.engine.allow(self.request))
        self.readiness.read = lambda sid: before
        self.clock.now += v.a.LEASE_NS; self.assertFalse(self.engine.allow(self.request))

    def test_full_scopes_floor_and_receipts_are_mandatory(self):
        snapshot = self.publish()
        changes = [lambda p: p.update(purpose='disabled-frontend-generation'),
                   lambda p: p.update(version=True), lambda p: p['route_arms'].clear(),
                   lambda p: p['route_leases'].update({'1': True}), lambda p: p.update(boot_id='0' * 36)]
        changes += [lambda p, scope=scope: p['observations'].pop(scope) for scope in v.SCOPES]
        changes += [lambda p: p['observations']['cohort']['facts'].update(workers=[]),
                    lambda p: p['observations']['drain']['facts'].update(remaining_workers=[dict(pid=7001, started_ticks=110)]),
                    lambda p: p['observations']['routing']['facts'].pop(HOST + ':https'),
                    lambda p: p['observations']['tls']['facts'].pop(HOST),
                    lambda p: p['observations']['process']['facts'].update(pid=7002),
                    lambda p: p['observations']['modules']['facts'].clear(),
                    lambda p: p['observations']['cohort']['facts'].update(mpm_generation=1),
                    lambda p: p['observations']['routing']['facts'][HOST + ':wrong-sni'].update(status=200, handler='fpm')]
        for index, change in enumerate(changes):
            with self.subTest(case=index):
                with self.assertRaises((v.a.Denied, KeyError, TypeError)):
                    v.validate(self.rewrite(snapshot, 'proof', change), self.clock)
        for state in ('held', 'pending', 'unknown'):
            with self.assertRaises(v.a.Denied):
                v.validate(self.rewrite(snapshot, 'floor', lambda f: f.update(state=state)), self.clock)

    def test_changed_image_closure_with_unchanged_modules_denies_before_sql(self):
        snapshot = self.publish()
        self.assertTrue(self.gate()); self.queries.clear()
        original = v.decode(snapshot.proof)['observations']['modules']['facts']
        changed = self.rewrite(snapshot, 'proof', lambda p: p['observations']['modules']['facts'].update(
            executable_images_sha256='0' * 64))
        self.assertEqual(original['modules'], v.decode(changed.proof)['observations']['modules']['facts']['modules'])
        with self.assertRaises(v.a.Denied):
            v.validate(changed, self.clock)
        self.io.values[v.ROOT + '/current.json'] = (changed.proof, 999)
        self.io.values[v.ROOT + '/floor.json'] = (changed.floor, 1000)
        self.assertFalse(self.engine.allow(self.request))
        self.assertEqual([], self.queries)

    def test_candidate_only_config_hash_cannot_replace_complete_configuration_binding(self):
        snapshot = self.publish()
        self.assertTrue(self.gate()); self.queries.clear()
        old_candidate_hash = v.decode(snapshot.manifest)['candidate_sha256']
        changed = self.rewrite(snapshot, 'proof', lambda proof: proof['observations']['process']['facts'].update(
            config_sha256=old_candidate_hash))
        with self.assertRaises(v.a.Denied): v.validate(changed, self.clock)
        self.io.values[v.ROOT + '/current.json'] = (changed.proof, 999)
        self.io.values[v.ROOT + '/floor.json'] = (changed.floor, 1000)
        self.assertFalse(self.engine.allow(self.request))
        self.assertEqual([], self.queries)

    def test_inventory_route_core_fragment_and_context_tampering(self):
        for part, change in [('manifest', lambda m: m['routes'][0].update(route_core_sha256='0' * 64)),
                             ('manifest', lambda m: m['routes'][0].update(hosts=[PANEL])),
                             ('manifest', lambda m: m.update(routes=[])),
                             ('manifest', lambda m: m['inventory'][0].update(customer_id=3)),
                             ('artifact', lambda m: m['fragments'][0].update(mode=0o666)),
                             ('artifact', lambda m: m.update(purpose='frontend-serving-manifest'))]:
            with self.subTest(part=part, change=change):
                raw = v.decode(self.data[part]); change(raw)
                with self.assertRaises(v.a.Denied):
                    v.pair(v.canonical(raw) if part == 'artifact' else self.data['artifact'],
                           v.canonical(raw) if part == 'manifest' else self.data['manifest'])
        for key, value in [('epoch_after', 4), ('service_id', True), ('notice_activation_id', 2)]:
            context = copy.deepcopy(self.data['context']); context[key] = value
            with self.assertRaises(v.a.Denied): v.route_context(v.php_json(context).decode(), [HOST])
        manifest = v.decode(self.data['manifest']); context = copy.deepcopy(self.data['context'])
        context['pins']['inventory_sha256'] = '0' * 64
        manifest['routes'][0]['context_json'] = v.php_json(context).decode()
        manifest['publication']['context_sha256'] = v.digest(v.php_json(context))
        # The stable core intentionally excludes provenance, but a new activation
        # must still pin its own current inventory rather than arbitrary history.
        self.assertEqual(manifest['routes'][0]['route_core_sha256'], v.route_context(v.php_json(context).decode(), [HOST])[1])
        with self.assertRaises(v.a.Denied): v.pair(self.data['artifact'], v.canonical(manifest))

    def test_complete_predecessor_observes_inactive_routes_without_writer_anchors(self):
        self.data = copy.deepcopy(fixture(True)); self.source = Source(self.data)
        self.io = MemoryIO(bootstrap(self.data)); self.store = s.PublicationStore(self.io)
        before = self.store.complete_predecessor(self.clock)
        self.assertEqual((), before.service_ids)
        self.assertIsNone(before.head[3])
        self.assertIsNone(before.proof_identity)
        self.assertIsNone(self.store.anchors)
        self.assertFalse(self.io.events)
        published = self.publish()
        anchors = self.store.anchors
        self.io.events.clear()
        self.clock.now += v.a.LEASE_NS + 1
        self.assertRaises(v.a.Denied, v.validate, published, self.clock)
        prior = self.store.complete_predecessor(self.clock)
        self.assertEqual((1, 2), prior.service_ids)
        self.assertEqual(published, prior.head[3])
        self.assertIs(anchors, self.store.anchors)
        self.assertIsNone(self.store.reservation)
        self.assertFalse(self.io.events)
        floor = v.ROOT + '/floor.json'
        original = self.io.values[floor]
        self.io.values[floor] = (original[0], self.io.serial + 1)
        self.assertNotEqual(prior, self.store.complete_predecessor(self.clock))
        self.assertIs(anchors, self.store.anchors)

    def test_complete_predecessor_rejects_unverified_bootstrap_and_held_without_adoption(self):
        accept = self.io.values[v.ACCEPTED]
        self.io.values[v.ACCEPTED] = (v.canonical({'purpose': 'bad'}), accept[1])
        self.assertRaises(v.a.Denied, self.store.complete_predecessor, self.clock)
        self.io.values[v.ACCEPTED] = accept
        reservation = self.store.hold(self.source, self.policy, self.clock)
        anchors = self.store.anchors
        self.assertRaises(v.a.Denied, self.store.complete_predecessor, self.clock)
        self.assertIs(anchors, self.store.anchors)
        self.assertIs(reservation, self.store.reservation)

    def test_held_floor_survives_restart_without_adoption(self):
        reservation = self.store.hold(self.source, self.policy, self.clock)
        self.assertEqual('held', v.decode(self.io.read(v.ROOT + '/floor.json', v.LIMIT))['state'])
        restarted = s.PublicationStore(self.io)
        with self.assertRaises(v.a.Denied): restarted.head(self.clock)
        with self.assertRaises(v.a.Denied): restarted.head(self.clock, reservation)
        with self.assertRaises(v.a.Denied): restarted.hold(self.source, self.policy, self.clock)
        with self.assertRaises(v.a.Denied): self.store.head(self.clock, dataclasses.replace(reservation))


    def test_expected_private_probe_binding_uses_exact_held_armed_frame_without_writing(self):
        reservation = self.store.hold(self.source, self.policy, self.clock)
        context = self.data['context']
        receipt = self.data['results']['armed']['row']['receipt_json']
        before = copy.deepcopy(self.io.values), self.store.anchors, list(self.io.events)
        evidence = self.store.expected_private_probe_binding(reservation, self.source.collect(), HOST, self.clock)
        self.assertEqual(s.PrivateProbeBinding(
            HOST, 1, 2, context['activation_id'], context['job_id'], context['attempt_id'],
            9, v.digest(v.php_json(context)), v.digest(receipt.encode())), evidence)
        self.assertEqual(before, (self.io.values, self.store.anchors, self.io.events))
        sql = self.data['results']['armed']['private_probe']
        self.assertEqual({
            'activation_id': evidence.activation_id, 'host': evidence.host, 'service_id': evidence.service_id,
            'customer_id': evidence.customer_id, 'frontend_generation': evidence.frontend_generation,
            'activation_context_sha256': evidence.context_sha256, 'activation_receipt_sha256': evidence.receipt_sha256,
        }, {key: sql[key] for key in (
            'activation_id', 'host', 'service_id', 'customer_id', 'frontend_generation',
            'activation_context_sha256', 'activation_receipt_sha256')})
        self.assertEqual('running', sql['activation_claim_status'])
        self.assertEqual(0, sql['activation_lease_sequence'])
        self.assertNotEqual(sql['generation'], sql['frontend_generation'])
        self.assertFalse(self.gate())

    def test_private_probe_binding_denies_copied_or_changed_reservation_and_other_routes(self):
        reservation = self.store.hold(self.source, self.policy, self.clock)
        frame = self.source.collect()
        for store, capability, candidate, host in (
            (self.store, dataclasses.replace(reservation), frame, HOST),
            (s.PublicationStore(self.io), reservation, frame, HOST),
            (self.store, reservation, frame, 'foreign.invalid'),
            (self.store, reservation, dataclasses.replace(frame, candidate=b'{}'), HOST),
        ):
            with self.subTest(host=host), self.assertRaises(v.a.Denied):
                store.expected_private_probe_binding(capability, candidate, host, self.clock)
        primary = v.decode(frame.primary)
        primary['rows'][0]['receipt_json'] = self.data['results']['accepted']['row']['receipt_json']
        with self.assertRaises(v.a.Denied):
            self.store.expected_private_probe_binding(
                reservation, dataclasses.replace(frame, primary=v.canonical(primary)), HOST, self.clock)
        key = v.ROOT + '/floor.json'
        value, inode = self.io.values[key]
        self.io.values[key] = value, inode + 1
        with self.assertRaises(v.a.Denied):
            self.store.expected_private_probe_binding(reservation, frame, HOST, self.clock)

    def test_private_probe_binding_denies_cross_boot_or_expired_readback(self):
        reservation = self.store.hold(self.source, self.policy, self.clock)
        frame = self.source.collect()
        start = self.clock.now
        for first, last in (
            (('0' * 36, start), (BOOT, start)),
            ((BOOT, start), ('0' * 36, start + 1)),
            ((BOOT, start), (BOOT, start + v.a.LEASE_NS)),
        ):
            with self.subTest(first=first, last=last):
                values = iter((first, last))
                with self.assertRaises(v.a.Denied):
                    self.store.expected_private_probe_binding(
                        reservation, frame, HOST, types.SimpleNamespace(sample=lambda: next(values)))


    def private_readback_fixture(self):
        reservation = self.store.hold(self.source, self.policy, self.clock)
        frame = self.source.collect()
        evidence = v.a.canonical(v.a.lease_evidence(
            self.data['context']['fpm_binding'], BOOT, self.clock.now - 100, self.clock.now, True))
        return reservation, frame, evidence, self.data['results']['armed']['private_probe']

    def test_private_readback_brackets_actual_php_projection_and_fpm_without_opening_the_hold(self):
        reservation, frame, evidence, projection = self.private_readback_fixture()
        seen, reads = [], []
        def primary(identifiers):
            seen.append(identifiers)
            return copy.deepcopy(projection)
        def readiness(sid):
            reads.append(sid)
            return evidence
        before = copy.deepcopy(self.io.values), self.store.anchors
        reader = s.PrivateProspectiveReadback(self.store, types.SimpleNamespace(current_armed_probe=primary),
                                               types.SimpleNamespace(read=readiness), self.clock)
        result = reader.read(reservation, frame, HOST)
        context = self.data['context']
        self.assertEqual((1, 1), tuple(reads))
        self.assertEqual([result.expected, result.expected], seen)
        self.assertEqual((context['runtime_job_id'], context['runtime_attempt_id'], context['fpm_binding']['generation']),
                         (result.runtime_job_id, result.runtime_attempt_id, result.fpm_generation))
        self.assertEqual(before, (self.io.values, self.store.anchors))
        self.assertFalse(self.gate())

    def test_private_readback_refuses_fpm_sql_and_held_floor_drift(self):
        for change in ('claim', 'boolean_generation', 'receipt', 'fpm', 'floor', 'expired'):
            with self.subTest(change=change):
                self.setUp()
                reservation, frame, evidence, projection = self.private_readback_fixture()
                calls, reads = [], []
                def primary(identifiers):
                    calls.append(identifiers)
                    value = copy.deepcopy(projection)
                    if change == 'claim' and len(calls) == 2:
                        value['activation_claim_status'] = 'completed'
                    if change == 'boolean_generation':
                        value['frontend_generation'] = True
                    if change == 'receipt':
                        value['activation_receipt_sha256'] = '0' * 64
                    if change == 'floor' and len(calls) == 2:
                        path = v.ROOT + '/floor.json'
                        raw, identity = self.io.values[path]
                        self.io.values[path] = raw, identity + 1
                    if change == 'expired' and len(calls) == 2:
                        self.clock.now += v.a.LEASE_NS
                    return value
                def readiness(sid):
                    reads.append(sid)
                    return b'{}' if change == 'fpm' and len(reads) == 2 else evidence
                reader = s.PrivateProspectiveReadback(self.store, types.SimpleNamespace(current_armed_probe=primary),
                                                       types.SimpleNamespace(read=readiness), self.clock)
                with self.assertRaises(v.a.Denied):
                    reader.read(reservation, frame, HOST)
                self.assertEqual('held', v.decode(self.io.read(v.ROOT + '/floor.json', v.LIMIT))['state'])

    def test_producer_without_write_revalidation_fails_before_pending(self):
        reservation = self.store.hold(self.source, self.policy, self.clock)
        source = types.SimpleNamespace(collect=self.source.collect, lease=self.source.lease)
        producer = v.Producer(source, self.observer, self.store, self.policy, self.clock, reservation)
        with self.assertRaisesRegex(v.a.Denied, 'revalidation_unavailable'):
            producer.publish()
        self.assertEqual('held', v.decode(self.io.read(v.ROOT + '/floor.json', v.LIMIT))['state'])
        self.assertIsNone(self.store.reservation)

    def test_producer_requires_exact_armed_primary_and_candidate(self):
        for mutate in (lambda p: p.update(authority='accepted-readonly'),
                       lambda p: p['rows'][0].update(phase='accepted'),
                       lambda p: p['rows'][0].update(renewal_state='pending'),
                       lambda p: p['rows'][0].update(receipt_json=self.data['results']['accepted']['row']['receipt_json']),
                       lambda p: p.update(rows=[]), lambda p: p['hold_identity'].update(authority_sha256='0' * 64)):
            with self.subTest(mutate=mutate):
                self.setUp(); frame = self.source.collect(); primary = v.decode(frame.primary); mutate(primary)
                self.source.frame = dataclasses.replace(frame, primary=v.canonical(primary))
                with self.assertRaises(v.a.Denied): self.publish()
                self.assertEqual('held', v.decode(self.io.read(v.ROOT + '/floor.json', v.LIMIT))['state'])
                self.assertIsNone(self.store.reservation)
        self.setUp(); self.source.frame = dataclasses.replace(self.source.collect(), candidate=b'{}')
        with self.assertRaises(v.a.Denied): self.publish()

    def test_publication_crashes_leave_held_or_pending_and_never_replay(self):
        labels = ['replace:' + v.ROOT + '/floor.json:pending',
                  'write:' + v.ROOT + '/artifacts/' + v.digest(self.data['artifact']) + '.json',
                  'write:' + v.ROOT + '/manifests/' + v.digest(self.data['manifest']) + '.json',
                  'write:' + v.ROOT + '/private/proof-9-1.json',
                  'replace:' + v.ROOT + '/current.json:proof',
                  'write:' + v.ROOT + '/private/commit-9-1.json']
        for label in labels:
            with self.subTest(stage=label):
                self.setUp(); self.io.fail = label
                with self.assertRaises(RuntimeError): self.publish()
                self.assertEqual('pending', v.decode(self.io.read(v.ROOT + '/floor.json', v.LIMIT))['state'])
                with self.assertRaises(v.a.Denied): s.PublicationStore(self.io).head(self.clock)
                self.assertIsNone(self.store.reservation)

    def test_renewal_requires_new_observation_and_exact_accepted_primary(self):
        original = self.publish(); self.source.renewal = True; self.clock.now += 10_000_000_000; self.clock.wall += 10
        self.assertTrue(self.gate() is False)  # Old frontend lease cannot authorize.
        renewed = self.producer.publish(renewal=True)
        self.assertEqual(original.manifest, renewed.manifest); self.assertEqual(original.artifact, renewed.artifact)
        self.assertEqual(2, v.decode(renewed.proof)['sequence']); self.assertTrue(self.gate())
        with self.assertRaises(v.a.Denied): self.producer.publish(renewal=True)  # Same observation start, no replay.
        self.clock.now += 1_000_000; self.source.renewal = False
        with self.assertRaises(v.a.Denied): self.producer.publish(renewal=True)

    def test_policy_source_change_before_or_after_observation_never_completes(self):
        reservation = self.store.hold(self.source, self.policy, self.clock)
        def changed(measurements):
            self.source.frame = dataclasses.replace(self.source.collect(), primary=b'{}')
            return measurements
        self.observer.transform = changed
        producer = v.Producer(self.source, self.observer, self.store, self.policy, self.clock, reservation)
        with self.assertRaises(v.a.Denied): producer.publish()
        self.assertEqual('held', v.decode(self.io.read(v.ROOT + '/floor.json', v.LIMIT))['state'])

    def test_topology_keeps_actual_scope_capabilities_inside_one_bracket(self):
        import frontend_topology_capture as topo
        frame = self.source.collect()
        inputs = self.store.inputs()
        plan = v.decode(inputs[1])
        all_scopes = self.observer.observe(frame,*inputs,None)
        read = lambda scope: dict(started_ns=self.clock.now,completed_ns=self.clock.now,facts=all_scopes[scope]['facts'])
        events = []
        active = False

        class Process:
            @property
            def identity(capture):
                self.assertTrue(active)
                return read('process')['facts']

            @property
            def scope(capture):
                self.assertFalse(active)
                events.append('process-closed')
                return read('process')

        @contextlib.contextmanager
        def open_process(acceptance,profile,source):
            nonlocal active
            self.assertEqual((acceptance,profile,source),(*inputs,frame))
            active = True
            try:
                yield Process()
            finally:
                active = False

        def observe_listeners(identity,expected):
            self.assertTrue(active)
            self.assertEqual(identity,read('process')['facts'])
            self.assertEqual(expected,read('listeners')['facts'])
            events.append('listeners')
            return read('listeners')

        def observe_cohort(identity,generation,manifest_sha,prior,bootstrap):
            self.assertTrue(active)
            self.assertEqual(generation,9)
            self.assertEqual(manifest_sha,v.digest(frame.manifest))
            self.assertEqual(prior,dict(generation=0,mpm_generation=0,workers=[],renewal=False))
            self.assertEqual(bootstrap,plan['bootstrap_mpm_generation'])
            return {scope:read(scope) for scope in ('cohort','drain')}

        collector = topo.TopologyObservation(approval=self.store,policy=self.policy,baseline=lambda:'baseline',clock=self.clock,
            process=types.SimpleNamespace(capture=open_process), modules=types.SimpleNamespace(observe=lambda *args:read('modules')),
            listener=types.SimpleNamespace(observe=observe_listeners),
            cohort=lambda handle:types.SimpleNamespace(observe=observe_cohort),
            cutoff=types.SimpleNamespace(observe=lambda baseline,parent:read('cutover')))
        with collector.capture(frame,*inputs,None) as live:
            with self.assertRaisesRegex(v.a.Denied,'topology_incomplete'):
                live.scopes
            self.assertEqual(live.listeners(),read('listeners'))
        self.assertEqual(events,['listeners','listeners','listeners','process-closed'])
        self.assertEqual(set(live.scopes),topo.SCOPES)
        with self.assertRaisesRegex(v.a.Denied,'topology_closed'):
            live.listeners()

        def tls_factory(listener_reader):
            def observe(targets):
                self.assertTrue(active)
                self.assertEqual({target.sni for target in targets},{HOST,PANEL})
                self.assertTrue(all(target.address=='127.0.0.1' and target.port==443 for target in targets))
                self.assertEqual(listener_reader(),read('listeners'))
                return read('tls')
            return types.SimpleNamespace(observe=observe)

        transport = topo.TransportTopology(topology=collector,trust=lambda name:topo.tls.Trust(b'unused test cert',H),
                                           tls_factory=tls_factory)
        self.assertEqual(set(transport.collect(frame,*inputs,None)),topo.SCOPES|{'tls'})
        transport.trust = lambda name:topo.tls.Trust(b'wrong test cert','0'*64)
        with self.assertRaisesRegex(v.a.Denied,'topology_tls_trust'):
            transport.collect(frame,*inputs,None)

        with self.assertRaisesRegex(v.a.Denied,'topology_changed'):
            with collector.capture(frame,*inputs,None) as interrupted:
                self.policy.role = 'worker'
        with self.assertRaisesRegex(v.a.Denied,'topology_incomplete'):
            interrupted.scopes

    def test_v5_prospective_routing_binds_both_transport_markers_and_distinct_challenges(self):
        self.data = copy.deepcopy(fixture(True, profile_version=5))
        self.io = MemoryIO(bootstrap(self.data)); self.store = s.PublicationStore(self.io)
        self.source = Source(self.data)
        snapshot = self.publish()
        manifest, contexts, proof = v.validate(snapshot,self.clock)
        captures = proof['observations']['routing']['facts']
        markers = v.prospective_rows(manifest,contexts)
        first, second = HOST + ':http', HOST + ':https'
        self.assertEqual(set(markers),{first,second})
        self.assertNotEqual(markers[first],markers[second])
        self.assertTrue(all(captures[case]['marker_sha256']==marker for case,marker in markers.items()))
        self.assertNotEqual(captures[first]['challenge_body_sha256'],captures[second]['challenge_body_sha256'])
        self.assertIn('body_sha256',captures['held.second.invalid:https'])
        for mutate in (
            lambda rows: rows[first].pop('challenge_body_sha256'),
            lambda rows: rows[first].update(challenge_body_sha256=rows[second]['challenge_body_sha256']),
            lambda rows: rows[first].update(challenge_body_sha256=rows[second]['marker_sha256']),
            lambda rows: rows[first].update(marker_sha256=rows[second]['marker_sha256']),
            lambda rows: rows[first].update(body_sha256=rows[first]['marker_sha256']),
            lambda rows: rows['held.second.invalid:https'].update(challenge_body_sha256='a'*64),
        ):
            with self.subTest(mutate=mutate),self.assertRaises(v.a.Denied):
                v.validate(self.rewrite(snapshot,'proof',lambda p:mutate(p['observations']['routing']['facts'])),self.clock)

    def test_v5_renewal_rejects_fresh_timestamps_with_preceding_challenge_digest(self):
        self.data = copy.deepcopy(fixture(profile_version=5))
        self.io = MemoryIO(bootstrap(self.data)); self.store = s.PublicationStore(self.io)
        self.source = Source(self.data)
        previous = self.publish()
        old = v.decode(previous.proof)
        first = HOST + ':http'
        reused = old['observations']['routing']['facts'][first]['challenge_body_sha256']
        self.source.renewal = True; self.clock.now += 10_000_000_000; self.clock.wall += 10

        def replay(observed):
            observed['routing']['facts'][first]['challenge_body_sha256'] = reused
            return observed

        self.observer.transform = replay
        with self.assertRaisesRegex(v.a.Denied,'prospective_challenge_replay'):
            self.producer.publish(renewal=True)
        self.assertEqual(self.store.read(),previous)
        self.observer.transform = lambda value:value
        renewed = self.producer.publish(renewal=True)
        self.assertTrue(v.challenges(v.decode(renewed.proof)).isdisjoint(v.challenges(old)))

    def test_prospective_marker_identity_matches_exact_nonced_protocol_body(self):
        probe = s.PrivateProbeBinding(HOST,1,2,3,4,5,9,H,H)
        reading = s.PrivateProspectiveEvidence(probe,101,102,103,H)
        for kind,nonce in (('http','a'*64),('https','b'*64)):
            normalized = v.decode(s.PrivateProbeHandler.expected_body(reading,nonce))
            self.assertEqual(normalized.pop('nonce'),nonce)
            normalized['protocol'] = kind
            self.assertEqual(v.prospective_marker_digest(HOST,kind,1,2,102,103),v.digest(v.canonical(normalized)))

    def test_positive_authorizer_receipt_requires_exact_probe_generation_and_time(self):
        import frontend_prospective_routes as routes
        binding = s.PrivateProbeBinding(HOST,1,2,3,4,5,9,H,H)
        evidence = s.PrivateProspectiveEvidence(binding,101,102,103,H)
        challenge = v.digest(b'fresh challenge')
        receipt = routes.AuthorizerDecision(HOST,'https',1,2,9,True,challenge,'fixture-boot',105)
        checked = routes.ProspectivePair.checked_decision
        expect = (evidence,'https',challenge,'fixture-boot',100,110)
        self.assertIs(checked(receipt,*expect),receipt)
        for change in (dict(generation=8),dict(generation=10),dict(protocol='http'),
                       dict(challenge_sha256=H),dict(boot_id='earlier-boot'),dict(allowed=False),
                       dict(service_id=True),dict(customer_id=3),dict(observed_ns=99),
                       dict(observed_ns=111),dict(host='different.invalid')):
            with self.subTest(change=change), self.assertRaisesRegex(v.a.Denied,'route_authorizer_receipt'):
                checked(dataclasses.replace(receipt,**change),*expect)
        with self.assertRaisesRegex(v.a.Denied,'route_authorizer_receipt'):
            checked(None,*expect)

    def test_bound_pair_requires_an_independently_timed_receipt_for_both_probes(self):
        import frontend_prospective_routes as routes
        binding = s.PrivateProbeBinding(HOST,1,2,3,4,5,9,H,H)
        evidence = s.PrivateProspectiveEvidence(binding,101,102,103,H)
        target = routes.Target(HOST,80,443,1,2,3,routes.tls.Trust(b'fixture',H),H,H)
        challenges = ('a'*64,'b'*64)

        def run(mode):
            clock = Clock()
            expected = routes.ProspectivePair.expected(target)
            def listeners():
                return dict(started_ns=clock.now, completed_ns=clock.now, facts=list(expected.values()))
            pair = routes.ProspectivePair(types.SimpleNamespace(read=lambda *args:evidence), listeners,
                                          nonce=iter(challenges).__next__, clock=clock)
            calls = []
            def probe(_connection, request, remaining):
                remaining()
                ordinal = len(calls)
                challenge = challenges[ordinal]
                self.assertIn(('nonce='+challenge).encode('ascii'),request)
                clock.now += 10
                body = s.PrivateProbeHandler.expected_body(evidence,challenge)
                return b'HTTP/1.0 200 OK\r\n\r\n' + body

            def witness(challenge_hash):
                ordinal = len(calls)
                self.assertEqual(challenge_hash,v.digest(challenges[ordinal].encode('ascii')))
                calls.append(challenge_hash)
                receipt = routes.AuthorizerDecision(HOST,('http','https')[ordinal],1,2,9,True,challenge_hash,clock.boot,clock.now)
                if mode == 'stale' and ordinal == 1:
                    receipt = dataclasses.replace(receipt,generation=8)
                if mode == 'replay' and ordinal == 1:
                    receipt = dataclasses.replace(receipt,challenge_sha256=calls[0])
                if mode == 'expires' and ordinal == 1:
                    clock.now += v.a.LEASE_NS
                return receipt

            chain = dict(certificate_sha256=H,chain_sha256=H,not_before_utc_s=clock.wall-1,not_after_utc_s=clock.wall+1)
            with (mock.patch.object(routes.socket,'socket',return_value=mock.MagicMock()),
                    mock.patch.object(routes.tls,'namespace',return_value=target.namespace_inode),
                    mock.patch.object(routes.tls,'context',return_value=mock.MagicMock()),
                    mock.patch.object(routes.tls,'chain_facts',return_value=chain),
                    mock.patch.object(pair,'exchange',side_effect=probe)):
                return pair.collect_bound(None,None,target,witness)

        result = run('valid')
        self.assertEqual([row.marker.protocol for row in result],['http','https'])
        self.assertTrue(all(row.decision.generation==binding.frontend_generation for row in result))
        for mode,reason in (('stale','route_authorizer_receipt'),('replay','route_authorizer_receipt'),('expires','route_deadline')):
            with self.subTest(mode=mode),self.assertRaisesRegex(v.a.Denied,reason):
                run(mode)

    def test_host_owned_prospective_response_requires_one_bounded_positive_result(self):
        import frontend_prospective_routes as routes
        frame = b'HTTP/1.0 200 OK\r\nContent-Length: 2\r\n\r\n{}'
        self.assertEqual(routes.parse(frame), b'{}')
        self.assertEqual(routes.parse(b'HTTP/1.0 200 OK\r\n\r\n{}'), b'{}')
        for raw in (b'', frame+b'extra', frame.replace(b'200', b'302'),
                    frame.replace(b'Content-Length: 2', b'Content-Length: 2\r\ncontent-length: 2'),
                    frame.replace(b'Content-Length: 2', b'Transfer-Encoding: chunked'),
                    frame.replace(b'Content-Length: 2', b'Content-Encoding: gzip'),
                    frame.replace(b'Content-Length: 2', b' folded'),
                    frame.replace(b'{}', b''), frame + b'x'*routes.LIMIT):
            with self.subTest(raw=raw[:80]),self.assertRaises(v.a.Denied):
                routes.parse(raw)
        tls = routes.tls.Trust(b'fixture', H)
        target = routes.Target(HOST,80,443,1,2,3,tls,H,H)
        self.assertEqual({(row['address'], row['port'], row['protocol']) for row in routes.ProspectivePair.expected(target).values()},
                         {('127.0.0.1',80,'http'),('127.0.0.1',443,'https')})
        for change in (dict(https_port=80),dict(http_port=0),dict(http_port=True),
                       dict(host='site.customer.invalid\r\nAddress: bad'),dict(owner_pid=0),dict(chain_sha256='')):
            with self.subTest(change=change),self.assertRaises(v.a.Denied):
                routes.ProspectivePair.expected(dataclasses.replace(target,**change))

    def test_duplicate_noncanonical_and_unbounded_json_denied(self):
        for raw in (b'{"a":1,"a":2}', b'{ "a":1}', b'{"a":1.0}', b'{"a":NaN}', b'{}\n', b'', b'[]' * v.LIMIT):
            with self.subTest(raw=raw[:20]):
                with self.assertRaises(v.a.Denied): v.decode(raw)

    def test_activated_authority_never_uses_legacy_operation(self):
        calls = []
        policy = types.SimpleNamespace(role='admission', config={'admission_policy': 'activation-v2'}, assert_enabled=lambda: None)
        sql = types.SimpleNamespace(policy=policy, call=lambda operation, request: calls.append((operation, request)))
        authority = v.ActivatedAuthority(sql); authority.current_activated({'fixture': 1})
        self.assertEqual([('admit-activated', {'fixture': 1})], calls)
        for role, config in [('admission', {}), ('root', {'admission_policy': 'activation-v2'}), ('worker', {})]:
            policy.role = role; policy.config = config
            with self.assertRaises(v.a.Denied): authority.current_activated({})
        self.assertEqual(1, len(calls))

    def test_mislabeled_probe_measurements_refuse(self):
        snapshot = self.publish()
        for case, mutation in [(HOST + ':https', {'protocol': 'http'}),
                               (HOST + ':wrong-sni', {'sni': HOST}),
                               (HOST + ':old-authorizer', {'authorizer_generation': 9}),
                               (HOST + ':old-authorizer', {'status': 401}),
                               ('panel:https', {'service_id': 1}),
                               ('default:https', {'host': HOST, 'sni': HOST})]:
            with self.subTest(case=case):
                altered = self.rewrite(snapshot, 'proof', lambda p: p['observations']['routing']['facts'][case].update(mutation))
                with self.assertRaises(v.a.Denied): v.validate(altered, self.clock)

    def test_carried_activation_survives_new_generation_with_original_sql_receipt(self):
        self.data = copy.deepcopy(fixture(True)); self.source = Source(self.data)
        self.io = MemoryIO(bootstrap(self.data)); self.store = s.PublicationStore(self.io)
        original = self.publish(); self.assertTrue(self.gate())
        old_context = self.data['context']; old_receipt = self.sql['activation_receipt_sha256']
        retirement(self.data)
        self.clock.now += 1_000_000; reservation = self.store.hold(self.source, self.policy, self.clock)
        self.assertFalse(self.engine.allow(self.request))  # Hold immediately invalidates old complete proof.
        next_producer = v.Producer(self.source, self.observer, self.store, self.policy, self.clock, reservation)
        current = next_producer.publish(); _, contexts, proof = v.validate(current, self.clock)
        self.assertEqual(old_context, contexts[1]); self.assertEqual(9, contexts[1]['pins']['generation'])
        self.assertEqual(v.decode(original.proof)['route_arms'], proof['route_arms'])
        self.assertTrue(self.gate() is False)  # Old server generation must deny.
        request = json.loads(self.request); request['frontend_generation'] = 10
        self.assertTrue(self.engine.allow(v.a.canonical(request)))
        self.assertEqual(old_receipt, self.sql['activation_receipt_sha256'])
        self.assertEqual({'held.second.invalid': [2, 3], HOST: [1, 2]}, v.decode(current.floor)['previous_ownership'])
        request.update(host='held.second.invalid', service_id=2, customer_id=3)
        self.assertFalse(self.engine.allow(v.a.canonical(request)))

    def test_other_publication_cannot_replace_carried_context_or_revive_held_route(self):
        for mode in ('changed-context', 'previously-held'):
            with self.subTest(mode=mode):
                self.setUp(); self.data = copy.deepcopy(fixture(True)); self.source = Source(self.data)
                self.io = MemoryIO(bootstrap(self.data)); self.store = s.PublicationStore(self.io)
                original = self.publish()
                if mode == 'previously-held':
                    # An explicitly trusted historical-store seam models a valid
                    # previous generation where this route had no admission.
                    historical = self.store.historical
                    self.store.historical = lambda snapshot, clock: (historical(snapshot, clock)[0], {}, historical(snapshot, clock)[2])
                retirement(self.data)
                if mode == 'changed-context':
                    manifest = v.decode(self.data['manifest']); context = copy.deepcopy(self.data['context'])
                    context['activation_id'] = 2
                    raw = v.php_json(context).decode(); _, core = v.route_context(raw, [HOST])
                    manifest['routes'][0].update(context_json=raw, route_core_sha256=core)
                    self.data['manifest'] = v.canonical(manifest)
                    row = self.data['results']['accepted']['row']; row['context_json'] = raw
                    receipt = json.loads(row['receipt_json']); receipt['context_sha256'] = v.digest(raw.encode())
                    row['receipt_json'] = v.php_json(receipt).decode()
                reservation = self.store.hold(self.source, self.policy, self.clock)
                with self.assertRaisesRegex(v.a.Denied, 'carry_context'):
                    v.Producer(self.source, self.observer, self.store, self.policy, self.clock, reservation).publish()
                self.assertEqual('held', v.decode(self.io.read(v.ROOT + '/floor.json', v.LIMIT))['state'])

    def test_last_tenant_manifest_requires_retained_tombstone_and_no_grant(self):
        artifact = v.decode(self.data['artifact']); manifest = v.decode(self.data['manifest'])
        manifest.update(inventory=[], retained=[dict(service_id=1, customer_id=2, hosts=[HOST])],
                        routes=[dict(mode='retired', service_id=1, customer_id=2, hosts=[HOST])],
                        publication=dict(mode='retirement', service_id=1, customer_id=2, job_id=22, attempt_id=32,
                                         activation_id=None, context_sha256=None))
        for value in (artifact, manifest): value['inventory_sha256'] = v.digest(b'[]')
        artifact_raw = v.canonical(artifact); manifest['artifact_sha256'] = v.digest(artifact_raw)
        self.assertEqual({}, v.pair(artifact_raw, v.canonical(manifest))[2])
        manifest['routes'][0]['document_root'] = '/var/www/html'
        with self.assertRaises(v.a.Denied): v.pair(artifact_raw, v.canonical(manifest))


@unittest.skipUnless(os.name == 'posix', 'Owned descriptor tests require POSIX.')
class OwnedStorageTests(unittest.TestCase):
    def setUp(self):
        import fpm_artifacts
        self.temp = tempfile.TemporaryDirectory(prefix='sitecritter-v2-owned-')
        self.addCleanup(self.temp.cleanup); self.root = Path(self.temp.name)
        for path in (v.ACCEPTED, v.PROFILE, v.ROOT + '/floor.json', v.ROOT + '/private/producer.lock',
                     v.ROOT + '/artifacts/empty', v.ROOT + '/manifests/empty'):
            (self.root / path.lstrip('/')).parent.mkdir(parents=True, exist_ok=True, mode=0o755)
        for path, raw in bootstrap(fixture()).items():
            target = self.root / path.lstrip('/'); target.write_bytes(raw); target.chmod(0o644)
        lock = self.root / (v.ROOT + '/private/producer.lock').lstrip('/'); lock.touch(); lock.chmod(0o600)
        self.files = fpm_artifacts.Files(str(self.root), os.getuid(), os.getgid()); self.addCleanup(self.files.close)
        self.io = s.OwnedIO(self.files)

    def real_prepared_source(self, *, mutate=None):
        import frontend_prepared_hold
        import fpm_lifecycle
        clock = Clock(); data = copy.deepcopy(fixture(True)); store = s.PublicationStore(self.io)
        # Own the matching synthetic profile in this isolated temporary tree.
        for key, raw in bootstrap(data).items():
            (self.root / key.lstrip('/')).write_bytes(raw)
        path = self.root / 'artifact-journal'; path.mkdir(mode=0o700)
        journal = fpm_lifecycle.ArtifactJournal(path, os.getuid()); self.addCleanup(journal.close)
        active = []; entered = []; reads = []
        original_lease = journal.lease

        @contextlib.contextmanager
        def track(service):
            with original_lease(service):
                entered.append(service); active.append(service)
                try:
                    yield
                finally:
                    active.pop()
        journal.lease = track
        policy = types.SimpleNamespace(role='root', assert_enabled=lambda: None)
        raw = data['results']['prepared']['private_hold'].encode()
        context = v.decode(raw, 16384, ordered=True)
        claim = tuple(context[key] for key in ('activation_id', 'job_id', 'attempt_id')) + (v.digest(raw),)
        inventory = v.canonical(v.decode(data['manifest'])['inventory'])

        def read(*requested):
            self.assertEqual(claim, requested)
            reads.append(tuple(active))
            result = dict(context_json=raw, inventory_json=inventory)
            return mutate(reads, result, store) if mutate else result

        source = frontend_prepared_hold.PreparedHoldSource(primary=read, store=store, journal=journal, clock=clock,
                    policy=policy, activation_id=claim[0], job_id=claim[1], attempt_id=claim[2], context_sha256=claim[3])
        return source, store, policy, clock, journal, entered, reads

    def test_prepared_source_brackets_floor_write_with_real_global_and_service_locks(self):
        source, store, policy, clock, journal, entered, reads = self.real_prepared_source()
        root = v.ROOT + '/floor.json'
        previous = store.complete_predecessor(clock)
        reservation = store.hold(source, policy, clock)
        self.assertEqual([0, 1, 2], entered)
        self.assertEqual([(), (0,), (0, 1, 2), (0, 1, 2)], reads)
        self.assertEqual('held', v.decode(self.io.read(root, v.LIMIT))['state'])
        self.assertEqual(previous.head[2], reservation.head[2])
        self.assertIsNone(source._leased)
        journal.assert_clear()

    def test_prepared_source_fails_on_revocation_inside_writer_and_preserves_floor(self):
        def mutate(reads, result, store):
            if len(reads) == 4:
                v.refuse('fixture_committed_suspension')
            return result
        source, store, policy, clock, journal, entered, _ = self.real_prepared_source(mutate=mutate)
        previous = store.complete_predecessor(clock)
        self.assertRaises(v.a.Denied, store.hold, source, policy, clock)
        self.assertEqual(previous, store.complete_predecessor(clock))
        self.assertIsNone(source._leased)
        self.assertIsNone(store.reservation)
        with journal.lease(0), journal.lease(1), journal.lease(2):
            journal.assert_clear()

    def test_prepared_source_refuses_busy_affected_service_until_owned_lease_releases(self):
        import preparation_broker
        source, store, policy, clock, journal, entered, _ = self.real_prepared_source()
        previous = store.complete_predecessor(clock)
        with journal.lease(2):
            with self.assertRaisesRegex(preparation_broker.Refused, 'service_busy'):
                store.hold(source, policy, clock)
        self.assertEqual([2, 0, 1], entered)
        self.assertEqual(previous, store.complete_predecessor(clock))
        self.assertIsNone(store.reservation)
        self.assertIsNotNone(store.hold(source, policy, clock))

    def test_prepared_source_refuses_uncertain_journal_and_changed_inventory(self):
        import preparation_broker
        source, store, policy, clock, journal, _, reads = self.real_prepared_source()
        previous = store.complete_predecessor(clock)
        with journal.lease(0):
            journal.frontend_begin(9)
        try:
            with self.assertRaises(preparation_broker.ReconciliationRequired):
                store.hold(source, policy, clock)
            self.assertEqual([()], reads)
        finally:
            with journal.lease(0):
                journal.frontend_clear(9)
        self.assertEqual(previous, store.complete_predecessor(clock))
        original = source.primary
        source.primary = lambda *claim: dict(original(*claim), inventory_json=b'[]')
        with self.assertRaisesRegex(v.a.Denied, 'hold_source_inventory'):
            store.hold(source, policy, clock)
        self.assertEqual(previous, store.complete_predecessor(clock))
        self.assertIsNone(store.reservation)

    def test_prepared_source_refuses_byte_identical_floor_replacement_under_global_lock(self):
        floor = self.root / (v.ROOT + '/floor.json').lstrip('/')
        def mutate(reads, result, store):
            if len(reads) == 2:
                replacement = floor.with_name('fixture-replacement')
                replacement.write_bytes(floor.read_bytes()); replacement.chmod(0o644); replacement.replace(floor)
            return result
        source, store, policy, clock, _, entered, _ = self.real_prepared_source(mutate=mutate)
        self.assertRaises(v.a.Denied, store.hold, source, policy, clock)
        self.assertEqual([0], entered)
        self.assertEqual('complete', v.decode(floor.read_bytes())['state'])
        self.assertIsNone(store.reservation)

    def test_bootstrap_armed_source_uses_full_live_initial_inventory_and_scope_locks(self):
        from frontend_prepared_hold import BootstrapArmedSource
        for change in (None, 'inventory', 'revoked-pending'):
            with self.subTest(change=change):
                if change is not None:
                    self.setUp()
                prepared, store, policy, clock, journal, entered, _ = self.real_prepared_source()
                reservation = store.hold(prepared, policy, clock)
                entered.clear()
                data = copy.deepcopy(fixture(True))
                armed = data['results']['armed']['row']
                artifact, manifest, candidate = (data[k] for k in ('artifact', 'manifest', 'candidate'))
                context = data['context']
                raw_context = armed['context_json'].encode()
                receipt = armed['receipt_json'].encode()
                self.assertEqual(v.digest(raw_context), v.decode(manifest)['publication']['context_sha256'])
                inventory = v.canonical(v.decode(manifest)['inventory'])
                calls, active = [], []
                old = journal.lease

                @contextlib.contextmanager
                def track(service):
                    with old(service):
                        active.append(service)
                        try:
                            yield
                        finally:
                            active.pop()
                journal.lease = track

                def primary(*args):
                    self.assertEqual(args, (HOST, PANEL, context['activation_id'], context['job_id'], context['attempt_id'],
                                            context['pins']['generation'], v.digest(raw_context), v.digest(receipt)))
                    phase = v.decode(self.io.read(v.ROOT + '/floor.json', v.LIMIT))['state']
                    calls.append((phase, tuple(active)))
                    if change == 'revoked-pending' and phase == 'pending':
                        v.refuse('test_committed_revocation')
                    return dict(context_json=raw_context, receipt_json=receipt,
                                inventory_json=b'[]' if change == 'inventory' else inventory)

                source = BootstrapArmedSource(primary=primary, rendered=lambda:(artifact, manifest, candidate),
                    store=store, reservation=reservation, journal=journal, clock=clock, policy=policy,
                    receipt_sha256=v.digest(receipt))
                with self.assertRaisesRegex(v.a.Denied, 'armed_source_lease'):
                    source.revalidate()
                producer = v.Producer(source, Observer(clock), store, policy, clock, reservation)
                if change == 'inventory':
                    with self.assertRaisesRegex(v.a.Denied, 'armed_source_projection'):
                        producer.publish()
                    self.assertEqual(calls, [('held', ())])
                elif change == 'revoked-pending':
                    with self.assertRaisesRegex(v.a.Denied, 'test_committed_revocation'):
                        producer.publish()
                    self.assertEqual(calls[-1], ('pending', (0, 1, 2)))
                    self.assertFalse((self.root / (v.ROOT + '/current.json').lstrip('/')).exists())
                else:
                    snapshot = producer.publish()
                    self.assertEqual(snapshot, store.read())
                    self.assertEqual(calls[-1], ('complete', (0, 1, 2)))
                    self.assertIn(('pending', (0, 1, 2)), calls)
                    self.assertEqual(entered, [0, 1, 2])
                self.assertIsNone(store.reservation)

    def test_complete_predecessor_observes_real_floor_and_proof_inode_replacement(self):
        clock = Clock(); source = Source(copy.deepcopy(fixture())); store = s.PublicationStore(self.io)
        policy = types.SimpleNamespace(role='root', assert_enabled=lambda: None)
        reservation = store.hold(source, policy, clock)
        snapshot = v.Producer(source, Observer(clock), store, policy, clock, reservation).publish()
        prior = store.complete_predecessor(clock)
        anchors = store.anchors
        for name in ('floor.json', 'current.json'):
            path = self.root / (v.ROOT + '/' + name).lstrip('/')
            substitute = path.with_name('fixture-replacement')
            substitute.write_bytes(path.read_bytes()); substitute.chmod(0o644); substitute.replace(path)
            replacement = store.complete_predecessor(clock)
            self.assertNotEqual(prior, replacement)
            self.assertEqual(prior.head, replacement.head)
            self.assertEqual(snapshot, replacement.head[3])
            self.assertIs(anchors, store.anchors)
            prior = replacement

    def test_anchored_source_is_never_reopened_after_pending_transition(self):
        for revoke in (False, True):
            with self.subTest(revoke=revoke):
                if revoke:
                    # Reinitialize an independent real store for the revoked case.
                    self.setUp()
                clock = Clock(); store = s.PublicationStore(self.io)
                policy = types.SimpleNamespace(role='root', assert_enabled=lambda: None)
                owner = self

                class Anchored(Source):
                    def __init__(self, data):
                        super().__init__(data)
                        self.reservation = None
                        self.phases = []
                        self.leased = False

                    def floor(self):
                        return v.decode(owner.io.read(v.ROOT + '/floor.json', v.LIMIT))['state']

                    def collect(self):
                        store.reserved_frame(self.reservation)
                        owner.assertEqual(self.floor(), 'held')
                        self.phases.append('anchored')
                        return super().revalidate()

                    @contextlib.contextmanager
                    def lease(self, frame):
                        owner.assertEqual(frame, self.collect())
                        self.leased = True
                        try:
                            yield
                        finally:
                            self.leased = False

                    def revalidate(self):
                        owner.assertTrue(self.leased)
                        owner.assertIsNone(store.reservation)
                        floor = self.floor()
                        owner.assertIn(floor, ('pending', 'complete'))
                        self.phases.append(floor)
                        frame = super().revalidate()
                        return dataclasses.replace(frame, primary=b'{}') if floor == 'pending' and revoke else frame

                source = Anchored(copy.deepcopy(fixture()))
                reservation = source.reservation = store.hold(source, policy, clock)
                producer = v.Producer(source, Observer(clock), store, policy, clock, reservation)
                if revoke:
                    with self.assertRaisesRegex(v.a.Denied, 'producer_changed'):
                        producer.publish()
                    self.assertEqual(source.floor(), 'pending')
                    self.assertNotIn('complete', source.phases)
                    self.assertFalse((self.root / (v.ROOT + '/current.json').lstrip('/')).exists())
                else:
                    snapshot = producer.publish()
                    self.assertEqual(self.io.read(v.ROOT + '/floor.json', v.LIMIT), snapshot.floor)
                    self.assertGreater(source.phases.count('pending'), 3)
                    self.assertEqual(source.phases[-1], 'complete')
                self.assertIn('anchored', source.phases)
                self.assertIsNone(store.reservation)

    def test_real_owned_publication_and_exclusive_writer(self):
        clock = Clock(); source = Source(copy.deepcopy(fixture())); store = s.PublicationStore(self.io)
        policy = types.SimpleNamespace(role='root', assert_enabled=lambda: None)
        with self.io.writer_lease():
            with self.assertRaises(BlockingIOError):
                with self.io.writer_lease(): pass
        reservation = store.hold(source, policy, clock)
        snapshot = v.Producer(source, Observer(clock), store, policy, clock, reservation).publish()
        self.assertEqual(snapshot, v.Store(self.io).read()); v.validate(snapshot, clock)
        source.renewal = True; clock.now += 1_000_000
        v.Producer(source, Observer(clock), store, policy, clock).publish(renewal=True)



    @contextlib.contextmanager
    def private_probe_socket(self):
        import socket
        path = self.root / s.PrivateProbeExchange.PATH.lstrip('/')
        path.parent.chmod(0o700)
        fd = self.files.parent(s.PrivateProbeExchange.PATH)
        try:
            with socket.socket(socket.AF_UNIX, socket.SOCK_STREAM) as server:
                server.bind(f'/proc/self/fd/{fd}/{path.name}')
                path.chmod(0o600)
                server.listen(1)
                server.settimeout(2)
                yield server, path
        finally:
            path.unlink(missing_ok=True)
            os.close(fd)

    def private_exchange_evidence(self):
        clock = Clock()
        source = Source(copy.deepcopy(fixture()))
        store = s.PublicationStore(self.io)
        policy = types.SimpleNamespace(role='root', assert_enabled=lambda: None)
        reservation = store.hold(source, policy, clock)
        frame = source.collect()
        context = source.data['context']
        expected = store.expected_private_probe_binding(reservation, frame, HOST, clock)
        return s.PrivateProspectiveEvidence(expected, context['runtime_job_id'], context['runtime_attempt_id'],
                                           context['fpm_binding']['generation'], 'b' * 64)

    def probe_server_reply(self, server, mode, path):
        import socket
        with server.accept()[0] as connection:
            connection.settimeout(2)
            raw = bytearray()
            while len(raw) <= 8192:
                part = connection.recv(8193 - len(raw))
                if not part:
                    break
                raw.extend(part)
            if mode == 'wrong_pid':
                self.assertEqual(b'', raw)
                return None
            self.assertTrue(raw.endswith(b'\n'))
            request = v.decode(bytes(raw[:-1]))
            self.assertEqual('private-frontend-probe', request['purpose'])
            expected_body = dict(purpose='private-frontend-probe-body', nonce=request['nonce'],
                                 host=request['host'], service_id=request['service_id'],
                                 customer_id=request['customer_id'],
                                 runtime_attempt_id=request['runtime_attempt_id'],
                                 fpm_generation=request['fpm_generation'])
            reply = dict(request, purpose='private-frontend-probe-reply', status=200,
                         body_sha256=v.digest(v.canonical(expected_body)))
            if mode == 'fabricated_body':
                reply['body_sha256'] = 'd' * 64
            if mode == 'prior_nonce_body':
                reply['body_sha256'] = v.digest(v.canonical(dict(expected_body, nonce='e' * 64)))
            if mode == 'nonce':
                reply['nonce'] = 'f' * 64
            if mode == 'generation':
                reply['frontend_generation'] += 1
            wire = v.canonical(reply) + b'\n'
            if mode == 'trailing':
                wire += b'{}\n'
            if mode == 'oversized':
                wire += b' ' * 8192
            if mode == 'replaced':
                path.unlink()
                with socket.socket(socket.AF_UNIX, socket.SOCK_STREAM) as replacement:
                    replacement.bind(str(path))
                    path.chmod(0o600)
                    connection.sendall(wire)
                return request
            connection.sendall(wire)
            return request

    @unittest.skipUnless(hasattr(__import__('socket'), 'SO_PEERCRED') and Path('/proc/self/fd').is_dir(),
                         'Private probe transport requires Linux kernel credentials.')
    def test_private_probe_uses_live_unix_credentials_and_exact_bounded_reply(self):
        import concurrent.futures
        for mode in ('valid', 'wrong_pid', 'nonce', 'generation', 'fabricated_body', 'prior_nonce_body',
                     'trailing', 'oversized', 'replaced'):
            with self.subTest(mode=mode):
                if mode != 'valid':
                    self.setUp()
                evidence = self.private_exchange_evidence()
                checks = []
                peer = s.PrivateProbePeer(os.getpid() + (1 if mode == 'wrong_pid' else 0), 10)
                guard = types.SimpleNamespace(assert_current=lambda value: checks.append(value))
                client = s.PrivateProbeExchange(self.files, peer, guard)
                with self.private_probe_socket() as (server, path), concurrent.futures.ThreadPoolExecutor(max_workers=1) as pool:
                    worker = pool.submit(self.probe_server_reply, server, mode, path)
                    if mode == 'valid':
                        expected = v.digest(s.PrivateProbeHandler.expected_body(evidence, 'c' * 64))
                        self.assertEqual(expected, client.exchange(evidence, 'c' * 64))
                        self.assertEqual([peer, peer, peer], checks)
                    elif mode in ('fabricated_body', 'prior_nonce_body'):
                        with self.assertRaisesRegex(v.a.Denied, 'probe_peer_body'):
                            client.exchange(evidence, 'c' * 64)
                    else:
                        with self.assertRaises(v.a.Denied):
                            client.exchange(evidence, 'c' * 64)
                    request = worker.result(timeout=3)
                    if request is not None:
                        self.assertEqual((HOST, 'c' * 64, evidence.runtime_attempt_id),
                                         (request['host'], request['nonce'], request['runtime_attempt_id']))


    @unittest.skipUnless(hasattr(__import__('socket'), 'SO_PEERCRED') and Path('/proc/self/fd').is_dir(),
                         'Private probe transport requires Linux kernel credentials.')
    def test_private_probe_collection_brackets_the_live_peer_exchange_with_current_evidence(self):
        import concurrent.futures
        for change in (False, True):
            with self.subTest(change=change):
                if change:
                    self.setUp()
                clock = Clock()
                source = Source(copy.deepcopy(fixture()))
                store = s.PublicationStore(self.io)
                policy = types.SimpleNamespace(role='root', assert_enabled=lambda: None)
                reservation = store.hold(source, policy, clock)
                frame = source.collect()
                binding = source.data['context']['fpm_binding']
                first = v.a.canonical(v.a.lease_evidence(binding, BOOT, clock.now - 100, clock.now, True))
                next_lease = v.a.canonical(v.a.lease_evidence(binding, BOOT, clock.now - 200, clock.now, True))
                projection = source.data['results']['armed']['private_probe']
                reads = []
                def readiness(sid):
                    reads.append(sid)
                    return next_lease if change and len(reads) > 2 else first
                readback = s.PrivateProspectiveReadback(
                    store, types.SimpleNamespace(current_armed_probe=lambda expected: copy.deepcopy(projection)),
                    types.SimpleNamespace(read=readiness), clock)
                peer = s.PrivateProbeExchange(self.files, s.PrivateProbePeer(os.getpid(), 10),
                                              types.SimpleNamespace(assert_current=lambda value: None))
                probe = s.PrivateProspectiveProbe(readback, peer)
                with self.private_probe_socket() as (server, path), concurrent.futures.ThreadPoolExecutor(max_workers=1) as pool:
                    work = pool.submit(self.probe_server_reply, server, 'valid', path)
                    if change:
                        with self.assertRaisesRegex(v.a.Denied, 'probe_observation_changed'):
                            probe.collect(reservation, frame, HOST)
                    else:
                        result = probe.collect(reservation, frame, HOST)
                        self.assertEqual(v.digest(first), result.evidence.fpm_evidence_sha256)
                    request = work.result(timeout=3)
                    if not change:
                        expected = s.PrivateProbeHandler.expected_body(result.evidence, request['nonce'])
                        self.assertEqual(v.digest(expected), result.body_sha256)
                    self.assertEqual(64, len(request['nonce']))
                    v.sha(request['nonce'])
                    self.assertEqual(v.digest(first), request['fpm_evidence_sha256'])
                    self.assertEqual([1, 1, 1, 1], reads)
                    self.assertEqual('held', v.decode(self.io.read(v.ROOT + '/floor.json', v.LIMIT))['state'])

    @unittest.skipUnless(hasattr(__import__('socket'), 'SO_PEERCRED') and Path('/proc/self/fd').is_dir(),
                         'Private probe transport requires Linux kernel credentials.')
    def test_private_probe_refuses_untrusted_permissions_and_a_spent_deadline_before_connect(self):
        import time
        evidence = self.private_exchange_evidence()
        peer = s.PrivateProbePeer(os.getpid(), 10)
        checks = []
        client = s.PrivateProbeExchange(self.files, peer, types.SimpleNamespace(assert_current=lambda p: checks.append(p)))
        with self.private_probe_socket() as (_, path):
            with self.assertRaisesRegex(v.a.Denied, 'probe_peer_timeout'):
                client.exchange(evidence, 'c' * 64, deadline=time.monotonic() - 1)
            self.assertEqual([], checks)
            path.chmod(0o666)
            with self.assertRaisesRegex(v.a.Denied, 'probe_peer_metadata'):
                client.exchange(evidence, 'c' * 64)
            path.chmod(0o600)
            path.parent.chmod(0o755)
            with self.assertRaisesRegex(v.a.Denied, 'probe_peer_metadata'):
                client.exchange(evidence, 'c' * 64)


    @unittest.skipUnless(hasattr(__import__('socket'), 'SO_PEERCRED') and Path('/proc/self/fd').is_dir(),
                         'Private probe transport requires Linux kernel credentials.')
    def test_private_handler_checks_exact_evidence_and_measured_body_before_replying(self):
        import concurrent.futures
        for mode in ('good', 'foreign_host', 'different_body'):
            with self.subTest(mode=mode):
                if mode != 'good':
                    self.setUp()
                clock = Clock()
                source = Source(copy.deepcopy(fixture()))
                store = s.PublicationStore(self.io)
                policy = types.SimpleNamespace(role='root', assert_enabled=lambda: None)
                reservation = store.hold(source, policy, clock)
                frame = source.collect()
                context = source.data['context']
                fpm_raw = v.a.canonical(v.a.lease_evidence(context['fpm_binding'], BOOT, clock.now - 100, clock.now, True))
                projection = source.data['results']['armed']['private_probe']
                readback = s.PrivateProspectiveReadback(
                    store, types.SimpleNamespace(current_armed_probe=lambda expected: copy.deepcopy(projection)),
                    types.SimpleNamespace(read=lambda sid: fpm_raw), clock)
                expected = readback.read(reservation, frame, HOST)
                peer = s.PrivateProbePeer(os.getpid(), 10)
                guard = types.SimpleNamespace(assert_current=lambda value: None)
                called = []
                def fetch(evidence, nonce, deadline):
                    called.append((evidence, nonce))
                    body = s.PrivateProbeHandler.expected_body(evidence, nonce)
                    return s.PrivateProbeBody(200, body if mode != 'different_body' else b'wrong marker')
                handler = s.PrivateProbeHandler(readback, peer, guard, types.SimpleNamespace(get=fetch))
                client = s.PrivateProbeExchange(self.files, peer, guard)
                with self.private_probe_socket() as (server, _), concurrent.futures.ThreadPoolExecutor(max_workers=1) as pool:
                    def run_handler():
                        with server.accept()[0] as stream:
                            handler.handle(stream, reservation, frame, HOST)
                    worker = pool.submit(run_handler)
                    if mode == 'good':
                        result = s.PrivateProspectiveProbe(readback, client).collect(reservation, frame, HOST)
                        worker.result(timeout=3)
                        self.assertEqual(expected, result.evidence)
                        self.assertEqual(1, len(called))
                        self.assertEqual(v.digest(s.PrivateProbeHandler.expected_body(*called[0])), result.body_sha256)
                    else:
                        bad = expected
                        if mode == 'foreign_host':
                            bad = dataclasses.replace(expected, expected=dataclasses.replace(expected.expected, host='foreign.invalid'))
                        with self.assertRaises(v.a.Denied):
                            client.exchange(bad, 'c' * 64)
                        with self.assertRaisesRegex(v.a.Denied, 'probe_handler_binding' if mode == 'foreign_host' else 'probe_handler_body'):
                            worker.result(timeout=3)
                        self.assertEqual(0 if mode == 'foreign_host' else 1, len(called))
                self.assertEqual('held', v.decode(self.io.read(v.ROOT + '/floor.json', v.LIMIT))['state'])


    @unittest.skipUnless(Path('/proc/self/fd').is_dir(), 'Private probe peer guard requires Linux procfs.')
    def test_private_peer_process_guard_pins_live_start_uid_namespace_executable_and_argv(self):
        import frontend_listener_observation as listener
        clock = v.Clock()
        boot, _ = clock.sample()
        with listener.LinuxProc().open(os.getpid()) as entry:
            measured = entry.process()
        peer = s.PrivateProbePeer(measured.pid, measured.started_ticks)
        s.PrivateProbeProcessGuard(measured, boot).assert_current(peer)
        with self.assertRaisesRegex(v.a.Denied, 'probe_peer_process_pin'):
            s.PrivateProbeProcessGuard(measured, boot).assert_current(dataclasses.replace(peer, started_ticks=peer.started_ticks + 1))
        with self.assertRaisesRegex(v.a.Denied, 'probe_peer_boot'):
            s.PrivateProbeProcessGuard(measured, '00000000-0000-0000-0000-000000000000').assert_current(peer)
        for key, val in (('namespace_inode', measured.namespace_inode + 1),
                         ('executable_sha256', '0' * 64), ('argv_sha256', '1' * 64)):
            with self.subTest(key=key), self.assertRaisesRegex(v.a.Denied, 'probe_peer_process_changed'):
                s.PrivateProbeProcessGuard(dataclasses.replace(measured, **{key: val}), boot).assert_current(peer)

    def test_private_probe_binding_refuses_byte_identical_replacement_of_real_held_floor(self):
        clock = Clock()
        source = Source(copy.deepcopy(fixture()))
        store = s.PublicationStore(self.io)
        policy = types.SimpleNamespace(role='root', assert_enabled=lambda: None)
        reservation = store.hold(source, policy, clock)
        frame = source.collect()
        floor = self.root / (v.ROOT + '/floor.json').lstrip('/')
        before = self.io.owned(v.ROOT + '/floor.json')
        evidence = store.expected_private_probe_binding(reservation, frame, HOST, clock)
        self.assertEqual(HOST, evidence.host)
        self.assertEqual(before, self.io.owned(v.ROOT + '/floor.json'))
        replacement = floor.with_name('floor-identical-bytes')
        replacement.write_bytes(before[0]); replacement.chmod(0o644)
        replacement.replace(floor)
        self.assertEqual(before[0], floor.read_bytes())
        self.assertNotEqual(before[1][:2], self.io.owned(v.ROOT + '/floor.json')[1][:2])
        with self.assertRaises(v.a.Denied):
            store.expected_private_probe_binding(reservation, frame, HOST, clock)

    def test_symlink_hardlink_mode_parent_and_path_refuse(self):
        target = self.root / v.ACCEPTED.lstrip('/'); body = target.read_bytes()
        target.chmod(0o666)
        with self.assertRaises(v.a.Denied): self.io.owned(v.ACCEPTED)
        target.chmod(0o644); alias = target.with_name('alias'); os.link(target, alias)
        with self.assertRaises(v.a.Denied): self.io.owned(v.ACCEPTED)
        alias.unlink(); target.unlink(); alias.write_bytes(body); target.symlink_to(alias.name)
        with self.assertRaises(OSError): self.io.owned(v.ACCEPTED)
        target.unlink(); target.write_bytes(body); target.chmod(0o644)
        target.parent.chmod(0o777)
        with self.assertRaises(Exception): self.io.owned(v.ACCEPTED)
        target.parent.chmod(0o755)
        for path in (v.ROOT + '/../escape', v.ROOT + '/artifacts/not-a-digest.json', v.ROOT + '/private/proof-0-1.json'):
            with self.assertRaises(v.a.Denied): self.io.read(path, v.LIMIT)

    def test_named_file_drift_collision_and_atomic_proof_replacement(self):
        original = self.io.owned(v.PROFILE)
        target = self.root / v.PROFILE.lstrip('/'); target.write_bytes(b'{}')
        with self.assertRaises(v.a.Denied): self.io.same(v.PROFILE, original)
        path = v.ROOT + '/private/proof-9-1.json'; staged = self.io.write(path, b'{}')
        with self.assertRaises(FileExistsError): self.io.write(path, b'{}')
        actual = self.io.replace(v.ROOT + '/current.json', None, path, staged)
        self.assertEqual(b'{}', actual[0]); self.assertEqual(staged[1][:2], actual[1][:2])
        with self.assertRaises(v.a.Denied): self.io.same(v.ROOT + '/current.json', None)

    def test_lock_metadata_change_during_lease_refuses(self):
        lock = self.root / (v.ROOT + '/private/producer.lock').lstrip('/')
        with self.assertRaises(v.a.Denied):
            with self.io.writer_lease(): lock.chmod(0o644)

    def test_lock_permission_drift_refuses_even_when_stat_timestamps_do_not_change(self):
        from unittest.mock import patch
        real_fstat, real_stat = os.fstat, os.stat
        def frozen_times(info):
            fields = {name: getattr(info, name) for name in ('st_dev', 'st_ino', 'st_size', 'st_mode', 'st_uid', 'st_gid', 'st_nlink')}
            return types.SimpleNamespace(**fields, st_mtime_ns=1, st_ctime_ns=1)
        lock = self.root / (v.ROOT + '/private/producer.lock').lstrip('/')
        # Keep the actual descriptor, pathname and chmod. Only timestamp
        # granularity is synthetic; authority metadata must still be checked.
        with patch.object(os, 'fstat', side_effect=lambda fd: frozen_times(real_fstat(fd))), \
             patch.object(os, 'stat', side_effect=lambda *args, **kwargs: frozen_times(real_stat(*args, **kwargs))):
            with self.assertRaises(v.a.Denied):
                with self.io.writer_lease(): lock.chmod(0o644)


if __name__ == '__main__':
    unittest.main()
