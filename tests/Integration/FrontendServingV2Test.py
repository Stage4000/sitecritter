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
def fixture(second_held=False, cutover_raw=None):
    inventory = [dict(domain_name=HOST, service_id=1, customer_id=2, status='dns_ready', is_primary=1)]
    cutover = v.decode(cutover_raw) if cutover_raw is not None else dict(legacy_processes=[], remaining_processes=[], legacy_listeners=[], remaining_listeners=[])
    routing = {}
    for protocol in ('http', 'https'):
        routing['default:' + protocol] = probe('unknown.example.invalid', protocol, 'denied')
        routing['panel:' + protocol] = probe(PANEL, protocol, 'panel')
        routing[HOST + ':' + protocol] = probe(HOST, protocol, 'fpm', sid=1, cid=2)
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
    configuration = dict(files={v.process_observation.LAYOUT.master:H}, environment_sha256=H,
                         cohort_key_sha256=H, worker_uid=33, probe_port=990)
    plan = v.canonical(dict(version=4, purpose='frontend-serving-profile', panel_host=PANEL,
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
    accepted = v.canonical(dict(version=4, purpose='native-frontend-serving-acceptance', profile_sha256=v.digest(plan),
                               bundle_sha256='b' * 64, source_sha256='c' * 64, producer_sha256='d' * 64,
                               boot_id=BOOT, minimum_generation=9, evidence_sha256=H))
    results = {mode: php(mode, v.digest(plan), v.digest(artifact), v.digest(manifest), inventory_sha)
               for mode in ('prepared', 'armed', 'accepted')}
    assert results['armed']['row']['context_json'] == initial['row']['context_json']
    assert results['accepted']['row']['context_json'] == initial['row']['context_json']
    held = v.HoldFrame(v.canonical(v.hold_identity(json.loads(results['prepared']['row']['context_json']))), 9)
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
        facts = {key: v.resolve(value, bindings) for key, value in plan['expected'].items()}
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

    def test_held_floor_survives_restart_without_adoption(self):
        reservation = self.store.hold(self.source, self.policy, self.clock)
        self.assertEqual('held', v.decode(self.io.read(v.ROOT + '/floor.json', v.LIMIT))['state'])
        restarted = s.PublicationStore(self.io)
        with self.assertRaises(v.a.Denied): restarted.head(self.clock)
        with self.assertRaises(v.a.Denied): restarted.head(self.clock, reservation)
        with self.assertRaises(v.a.Denied): restarted.hold(self.source, self.policy, self.clock)
        with self.assertRaises(v.a.Denied): self.store.head(self.clock, dataclasses.replace(reservation))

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
