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
