"""Internal root-side E0 source. No dispatch, configuration, or observer."""
import contextlib
import dataclasses

import frontend_serving_v2 as v
from frontend_serving_store import CompletePredecessor


@dataclasses.dataclass(frozen=True)
class _Plan:
    frame: v.HoldFrame
    inventory: bytes
    predecessor: CompletePredecessor
    services: tuple[int, ...]


class PreparedHoldSource:
    """Correlate a trusted primary reader with protected history and leases.

    The injected reader must be the trusted local adapter for the exact
    CurrentFrontendInventory::readPreparedHold projection, not a wire callback.
    The journal is the existing global ArtifactJournal; this source never opens
    or initializes it. Only the publication store may change the floor.
    """

    def __init__(self, *, primary, store, journal, clock, policy, activation_id, job_id, attempt_id, context_sha256):
        self.primary, self.store, self.journal, self.clock, self.policy = primary, store, journal, clock, policy
        self.claim = tuple(v.identity(part) for part in (activation_id, job_id, attempt_id))
        self.context_sha256 = v.sha(context_sha256)
        self._planned = self._leased = None

    def _read(self):
        self.policy.assert_enabled()
        if self.policy.role != 'root':
            v.refuse('hold_source_role')
        predecessor = self.store.complete_predecessor(self.clock)
        result = self.primary(*self.claim, self.context_sha256)
        v.keys(result, {'context_json', 'inventory_json'})
        raw, inventory = result['context_json'], result['inventory_json']
        context = v.decode(raw, 16384, ordered=True)
        v.keys(context, v.CONTEXT_KEYS)
        if (v.digest(raw) != self.context_sha256
                or tuple(v.identity(context[k]) for k in ('activation_id', 'job_id', 'attempt_id')) != self.claim
                or type(context['epoch_after']) is not int or context['epoch_after'] != 0
                or context['fpm_binding'] is not None or v.identity(context['notice_activation_id']) != self.claim[0]):
            v.refuse('hold_source_claim')
        held = v.hold_identity(context)
        pins = context['pins']
        accepted = v.decode(predecessor.head[0], 8192)
        previous_generation = v.decode(predecessor.head[2])['generation']
        generation = v.identity(pins['generation'])
        if (generation != (previous_generation + 1 if previous_generation else accepted['minimum_generation'])
                or any(pins[k] != accepted[k] for k in ('profile_sha256', 'bundle_sha256', 'source_sha256'))):
            v.refuse('hold_source_pins')
        rows = v.decode(inventory)
        if type(rows) is not list or len(rows) > 10000 or v.digest(inventory) != pins['inventory_sha256']:
            v.refuse('hold_source_inventory')
        services = set(predecessor.service_ids) | {held['service_id']}
        last = ''
        claim_hosts = False
        for row in rows:
            v.keys(row, {'domain_name', 'service_id', 'customer_id', 'status', 'is_primary'})
            host, sid, cid = v.a.hostname(row['domain_name']), v.identity(row['service_id']), v.identity(row['customer_id'])
            if (host <= last or type(row['status']) is not str or not 1 <= len(row['status']) <= 64
                    or type(row['is_primary']) is not int or row['is_primary'] not in (0, 1)
                    or sid == held['service_id'] and cid != held['customer_id']):
                v.refuse('hold_source_inventory')
            claim_hosts |= sid == held['service_id']
            last = host
            services.add(sid)
        if not claim_hosts or self.store.complete_predecessor(self.clock) != predecessor:
            v.refuse('hold_source_changed')
        return _Plan(v.HoldFrame(v.canonical(held), generation), inventory, predecessor, tuple(sorted(services)))

    def collect_hold(self):
        if self._leased is None:
            self._planned = None
            self._planned = self._read()
            return self._planned.frame
        self.journal.assert_clear()
        if self._read() != self._leased:
            v.refuse('hold_source_changed')
        self.journal.assert_clear()
        return self._leased.frame

    @contextlib.contextmanager
    def lease_hold(self, frame):
        initial = self._planned
        self._planned = None
        if self._leased is not None or initial is None or frame != initial.frame:
            v.refuse('hold_source_lease')
        with self.journal.lease(0), contextlib.ExitStack() as locks:
            self.journal.assert_clear()
            if self._read() != initial:
                v.refuse('hold_source_changed')
            for sid in initial.services:
                locks.enter_context(self.journal.lease(sid))
            self.journal.assert_clear()
            if self._read() != initial:
                v.refuse('hold_source_changed')
            self._leased = initial
            try:
                yield
            finally:
                self._leased = None


@dataclasses.dataclass(frozen=True)
class _ArmedPlan:
    frame: v.Frame
    services: tuple[int, ...]
    inputs: tuple[bytes, bytes]


class BootstrapArmedSource:
    """Compose a prospective first activation only; not a trusted factory.

    The original reservation and receipt hash must be handed in by the trusted
    hold/observation lifecycle. The injected root renderer reader re-reads exact
    owned candidate bytes and the primary reader is the local readArmedHold
    projection. No wire callers, renewal, stop, or inherited admitted routes.
    """

    def __init__(self, *, primary, rendered, store, reservation, journal, clock, policy, receipt_sha256):
        self.primary, self.rendered = primary, rendered
        self.store, self.reservation, self.journal, self.clock = store, reservation, journal, clock
        self.policy, self.receipt_sha256 = policy, v.sha(receipt_sha256)
        self._held = store.reserved_frame(reservation)
        self._planned = self._leased = None

    def _read(self, *, anchored):
        self.policy.assert_enabled()
        if self.policy.role != 'root':
            v.refuse('armed_source_role')
        inputs = self.store.inputs()
        accepted, profile = v.profile(v.Snapshot(*inputs, b'', b'', b'', b''))
        artifact_raw, manifest_raw, candidate = self.rendered()
        _, manifest, contexts = v.pair(artifact_raw, manifest_raw)
        claim = v.validate_hold(self._held)
        sid = claim['service_id']
        if (claim['mode'] != 'activation' or manifest['parent_generation'] != 0
                or manifest['generation'] != accepted['minimum_generation']
                or manifest['generation'] != self._held.generation or manifest['retained']
                or set(contexts) != {sid} or manifest['publication']['mode'] != 'activation'
                or any(row['mode'] == 'retired' for row in manifest['routes'])
                or any(manifest[key] != accepted[key] for key in ('profile_sha256', 'bundle_sha256', 'source_sha256'))):
            v.refuse('armed_source_bootstrap')
        selected = next(row for row in manifest['routes'] if row['service_id'] == sid)
        v.origin_coverage(manifest, profile['panel_host'])
        context_raw = selected['context_json'].encode()
        inventory_raw = v.canonical(manifest['inventory'])
        projection = None
        for host in selected['hosts']:
            found = self.primary(host, profile['panel_host'], claim['activation_id'],
                                 claim['job_id'], claim['attempt_id'], self._held.generation,
                                 v.digest(context_raw), self.receipt_sha256)
            v.keys(found, {'context_json', 'receipt_json', 'inventory_json'})
            if (type(found['receipt_json']) is not bytes or v.digest(found['receipt_json']) != self.receipt_sha256
                    or found['context_json'] != context_raw or found['inventory_json'] != inventory_raw
                    or projection is not None and found != projection):
                v.refuse('armed_source_projection')
            projection = found
        primary = dict(version=2, source_sha256=accepted['source_sha256'], inventory=manifest['inventory'],
                       publication=manifest['publication'], status='running', authority='armed-activation',
                       rows=[dict(context_json=context_raw.decode(), receipt_json=projection['receipt_json'].decode(),
                                  phase='armed', claim_status='running', lease_sequence=0, renewal_state='clear')],
                       hold_identity=claim)
        frame = v.Frame(artifact_raw, manifest_raw, candidate, v.canonical(primary))
        _, manifest, contexts = v.checked_frame(frame)
        v.primary(frame, manifest, contexts, held=self._held)
        if anchored:
            # Validates the same unspent in-process capability and its original
            # floor/proof metadata. Never sets the writer's anchors.
            self.store.expected_private_probe_binding(self.reservation, frame, selected['hosts'][0], self.clock)
        if self.store.inputs() != inputs:
            v.refuse('armed_source_changed')
        return _ArmedPlan(frame, tuple(sorted({row['service_id'] for row in manifest['routes']})), inputs)

    def collect(self):
        if self._leased is None:
            self._planned = None
            self._planned = self._read(anchored=True)
            return self._planned.frame
        return self._under_lease(anchored=True)

    def revalidate(self):
        if self._leased is None:
            v.refuse('armed_source_lease')
        return self._under_lease(anchored=False)

    def _under_lease(self, *, anchored):
        self.journal.assert_clear()
        if self._read(anchored=anchored) != self._leased:
            v.refuse('armed_source_changed')
        self.journal.assert_clear()
        return self._leased.frame

    @contextlib.contextmanager
    def lease(self, frame):
        initial = self._planned
        self._planned = None
        if self._leased is not None or initial is None or frame != initial.frame:
            v.refuse('armed_source_lease')
        with self.journal.lease(0), contextlib.ExitStack() as locks:
            self.journal.assert_clear()
            if self._read(anchored=True) != initial:
                v.refuse('armed_source_changed')
            for sid in initial.services:
                locks.enter_context(self.journal.lease(sid))
            self.journal.assert_clear()
            if self._read(anchored=True) != initial:
                v.refuse('armed_source_changed')
            self._leased = initial
            try:
                yield
            finally:
                self._leased = None
