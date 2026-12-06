"""Assemble six native topology scopes under one owned process capture."""
import contextlib
import copy

import frontend_cohort_observation as cohorts
import frontend_cutover_observation as cutover
import frontend_listener_observation as listeners
import frontend_serving_v2 as v
import frontend_tls_observation as tls

SCOPES = {'process','modules','listeners','cohort','drain','cutover'}


class LiveTopology:
    """Can remeasure listener ownership while the approved process is held."""
    def __init__(self, read, assert_current):
        self._read, self._assert_current = read, assert_current
        self._live, self._scopes = True, None

    def listeners(self):
        if not self._live:
            v.refuse('topology_closed')
        self._assert_current()
        result = self._read()
        self._assert_current()
        return result

    @property
    def scopes(self):
        if self._live or self._scopes is None:
            v.refuse('topology_incomplete')
        return copy.deepcopy(self._scopes)


class TopologyObservation:
    """No installed factory, protocol, listener, or public authorization.

    The caller must already own the source and publication leases and supply
    a protected acceptance reader and pre-cutover baseline. A future TLS or
    routing collector may use the live listener reader during the context,
    but cannot take a completed scope until all process checks close cleanly.
    """
    def __init__(self, *, approval, policy, baseline, clock=None, process=None, modules=None,
                 listener=None, cohort=None, cutoff=None):
        self.approval, self.policy, self.baseline = approval, policy, baseline
        self.clock = clock if clock is not None else v.Clock()
        self.process = process if process is not None else v.ProfileProcessObservation(approval,clock=self.clock)
        self.modules = modules if modules is not None else v.ProfileModuleObservation(approval,clock=self.clock)
        self.listener = listener if listener is not None else listeners.ListenerObservation(clock=self.clock)
        self.cohort = cohort if cohort is not None else lambda probe: cohorts.CohortObservation(probe,clock=self.clock)
        self.cutoff = cutoff if cutoff is not None else cutover.CutoverObservation(cutover.UnitReader(policy),clock=self.clock)

    @contextlib.contextmanager
    def capture(self, frame, accepted_raw, profile_raw, previous):
        inputs = accepted_raw,profile_raw
        boot,start = self.clock.sample()
        v.identity(start)
        accepted,plan = v.profile(v.Snapshot(*inputs,b'',b'',b'',b''))
        artifact,manifest,_ = v.checked_frame(frame)
        current_generation = manifest['generation']
        if (accepted['boot_id'] != boot
                or any(manifest[key] != accepted[key] for key in ('profile_sha256','bundle_sha256','source_sha256'))):
            v.refuse('topology_pins')
        if previous is None:
            if manifest['parent_generation'] != 0 or current_generation != accepted['minimum_generation']:
                v.refuse('topology_history')
            prior = dict(generation=0,mpm_generation=0,workers=[],renewal=False)
        else:
            if (type(previous) is not v.Snapshot or (previous.acceptance,previous.profile) != inputs):
                v.refuse('topology_history')
            old,_,proof = v.validate(previous,self.clock,_historical=True)
            previous_generation = old['generation']
            renewal = current_generation == previous_generation
            if (renewal and (previous.manifest,previous.artifact) != (frame.manifest,frame.artifact)
                    or not renewal and (manifest['parent_generation'] != previous_generation
                                        or current_generation != previous_generation + 1)):
                v.refuse('topology_history')
            facts = proof['observations']['cohort']['facts']
            prior = dict(generation=previous_generation,mpm_generation=facts['mpm_generation'],workers=facts['workers'],renewal=renewal)
        bindings = dict(generation=current_generation,parent_generation=manifest['parent_generation'],boot_id=boot,
                        manifest_sha256=v.digest(frame.manifest),artifact_sha256=v.digest(frame.artifact),
                        candidate_sha256=manifest['candidate_sha256'])
        bindings['configuration_sha256'] = v.process_observation.configuration_digest(
            plan['apache_configuration'],current_generation,artifact['fragments'],bindings['manifest_sha256'])
        expected = {scope:v.resolve(plan['expected'][scope],bindings) for scope in SCOPES-{'cohort','drain'}}

        def guard():
            self.policy.assert_enabled()
            end_boot,now = self.clock.sample()
            if (self.policy.role != 'root' or self.approval.inputs() != inputs or end_boot != boot
                    or type(now) is not int or not start <= now < start+v.a.LEASE_NS):
                v.refuse('topology_changed')
            return now

        def check(scope, record):
            v.keys(record,{'started_ns','completed_ns','facts'})
            now = guard()
            if (type(record['started_ns']) is not int or type(record['completed_ns']) is not int
                    or not start <= record['started_ns'] <= record['completed_ns'] <= now
                    or scope in expected and v.canonical(record['facts']) != v.canonical(expected[scope])):
                v.refuse('topology_scope')
            return copy.deepcopy(record)

        guard()
        measured = {}
        state = None
        try:
            with self.process.capture(*inputs,frame) as process:
                identity = process.identity
                if v.canonical(identity) != v.canonical(expected['process']):
                    v.refuse('topology_process')

                def current():
                    guard()
                    if process.identity != identity:
                        v.refuse('topology_process')

                def read():
                    return check('listeners',self.listener.observe(identity,expected['listeners']))

                state = LiveTopology(read,current)
                measured['listeners'] = state.listeners()
                measured['modules'] = check('modules',self.modules.observe(*inputs,bindings))
                pair = self.cohort(process).observe(identity,current_generation,bindings['manifest_sha256'],
                                                    prior,plan['bootstrap_mpm_generation'])
                v.keys(pair,{'cohort','drain'})
                for scope in ('cohort','drain'):
                    measured[scope] = check(scope,pair[scope])
                measured['cutover'] = check('cutover',self.cutoff.observe(self.baseline(),identity))
                current()
                yield state
                measured['listeners'] = state.listeners()
                measured['modules'] = check('modules',self.modules.observe(*inputs,bindings))
                current()
            measured['process'] = check('process',process.scope)
            guard()
        except BaseException:
            if state is not None:
                state._live = False
            raise
        state._scopes = measured
        state._live = False


class TransportTopology:
    """Add owned certificate observations without claiming routing evidence."""
    def __init__(self, *, topology, trust, runtime_abi=None, tls_factory=None):
        self.topology, self.trust = topology, trust
        self.tls = (tls_factory if tls_factory is not None
                    else lambda reader: tls.TLSObservation(reader,clock=topology.clock,runtime_abi=runtime_abi))

    def collect(self, frame, accepted_raw, profile_raw, previous):
        accepted,plan = v.profile(v.Snapshot(accepted_raw,profile_raw,b'',b'',b'',b''))
        _,manifest,_ = v.checked_frame(frame)
        v.origin_coverage(manifest,plan['panel_host'])
        hosts = sorted({plan['panel_host']} | {host for row in manifest['routes'] if row['mode']=='admission'
                                               for host in row['hosts']})
        expected = plan['expected']['tls']
        if type(expected) is not dict or set(expected) != set(hosts):
            v.refuse('topology_tls_coverage')
        with self.topology.capture(frame,accepted_raw,profile_raw,previous) as live:
            live_scope = live.listeners()
            endpoint = [row for row in live_scope['facts'] if row['protocol']=='https'
                        and row['address'] in ('127.0.0.1','::1')]
            if len(endpoint) != 1:
                v.refuse('topology_tls_endpoint')
            selected = endpoint[0]
            targets = []
            for host in hosts:
                v.keys(expected[host],{'sni','certificate_sha256','chain_sha256','trust_sha256',
                                       'not_before_utc_s','not_after_utc_s'})
                chain = self.trust(host)
                if (type(chain) is not tls.Trust or expected[host]['trust_sha256'] != chain.sha256
                        or expected[host]['sni'] != host):
                    v.refuse('topology_tls_trust')
                targets.append(tls.Target(host,selected['address'],selected['port'],selected['namespace_inode'],chain))
            boot,start = self.topology.clock.sample()
            measured = self.tls(live.listeners).observe(targets)
            v.keys(measured,{'facts','started_ns','completed_ns'})
            after,now = self.topology.clock.sample()
            if (boot != accepted['boot_id'] or after != boot or type(now) is not int
                    or type(measured['started_ns']) is not int or type(measured['completed_ns']) is not int
                    or not 0 < start <= measured['started_ns'] <= measured['completed_ns'] <= now < start+v.a.LEASE_NS
                    or v.canonical(measured['facts']) != v.canonical(expected)):
                v.refuse('topology_tls_observation')
        return dict(live.scopes,tls=copy.deepcopy(measured))
