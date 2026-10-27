"""Disabled root renewal sequence store; never observes or activates a host.

Explicit trusted observation and protected-primary adapters are mandatory. Missing
prior independently verified v2 serving state cannot be bootstrapped from SQL.
"""
if __name__=='__main__':raise SystemExit(78)

import hashlib
import os
import re
import frontend_generation as g

p=g.p
ROOT='/var/lib/sitecritter/frontend-readiness/renewals'


def sha(raw):return hashlib.sha256(raw).hexdigest()
def php_json(value):
    # Context/receipt hashes use PHP ledger insertion-order JSON, not sorted JSON.
    import json
    return json.dumps(value,separators=(',',':'),ensure_ascii=True).encode()


class Unavailable:
    def __getattr__(self,name):raise p.Refused('frontend_renewal_unavailable')


class Primary:
    def __init__(self,channel):self.channel=channel
    def read(self,request):return self.channel.call('renewal',request)
    def read_current(self,request):return self.channel.call('renewal-check',request)


class Journal(p.Registry):
    """Existing private SQLite/lease primitives; uncertain writes never replay."""
    def __init__(self,directory,owner=0):
        first=not os.path.lexists(str(directory)+'/registry.sqlite');super().__init__(directory,owner)
        try:
            if first:
                self.db.execute('CREATE TABLE renewal(service INTEGER PRIMARY KEY,generation INTEGER NOT NULL,core TEXT NOT NULL,sequence INTEGER NOT NULL,phase TEXT NOT NULL,record TEXT NOT NULL)')
            elif self.db.execute("SELECT name FROM sqlite_master WHERE type='table' AND name='renewal'").fetchall()!=[('renewal',)]:raise p.ReconciliationRequired('renewal_journal_reconciliation')
        except BaseException:self.close();raise
    def row(self,service):return self.db.execute('SELECT generation,core,sequence,phase,record FROM renewal WHERE service=?',(service,)).fetchone()
    def reserve(self,state):
        ctx=state['context'];lease=state['lease'];service=ctx['service_id'];generation=ctx['pins']['generation'];core=lease['context_sha256']
        self.db.execute('BEGIN IMMEDIATE')
        try:
            if self.db.execute("SELECT 1 FROM renewal WHERE phase!='complete' LIMIT 1").fetchone():raise p.ReconciliationRequired('renewal_uncertain')
            old=self.row(service)
            if old:
                if generation<old[0] or generation==old[0] and (core!=old[1] or lease['sequence']!=old[2]+1):raise p.Refused('renewal_floor')
                previous=p.decode(old[4].encode(),65536);prior=previous['lease']
                if generation==old[0] and php_json(previous['receipt'])!=php_json(state['receipt']):raise p.Refused('renewal_receipt_rebound')
                if generation==old[0] and (lease['boot_id']!=prior['boot_id'] or lease['observed_ns']<=prior['observed_ns']):raise p.Refused('renewal_replay')
            if (old is None or generation>old[0]) and lease['sequence']!=1:raise p.Refused('renewal_floor_missing')
            self.db.execute('INSERT OR REPLACE INTO renewal VALUES(?,?,?,?,?,?)',(service,generation,core,lease['sequence'],'pending',php_json(state).decode()))
            self.db.execute('COMMIT')
        except BaseException:
            if self.db.in_transaction:self.db.execute('ROLLBACK')
            raise
    def complete(self,state):
        ctx=state['context'];lease=state['lease']
        q=self.db.execute("UPDATE renewal SET phase='complete' WHERE service=? AND generation=? AND core=? AND sequence=? AND phase='pending' AND record=?",
            (ctx['service_id'],ctx['pins']['generation'],lease['context_sha256'],lease['sequence'],php_json(state).decode()))
        if q.rowcount!=1:raise p.ReconciliationRequired('renewal_completion_uncertain')


class Coordinator:
    """Only readiness-lease writes, never config/service/manifest effects.

    observers.verify(state) must freshly verify independently accepted prior root
    v2 core/profile/bundle/route/generation/boot and all parser/worker/drain/TLS/
    serving evidence. No implementation is supplied. A fake is a test seam only.
    The channel supplies independently pinned primary/profile/bundle identities.
    """
    def __init__(self,primary=None,observer=None,files=None,journal=None,global_journal=None):
        self.primary=primary if primary is not None else Unavailable();self.observer=observer if observer is not None else Unavailable()
        self.files=files if files is not None else Unavailable();self.journal=journal if journal is not None else Unavailable()
        self.global_journal=global_journal if global_journal is not None else Unavailable()
    def validate(self,state,request):
        if type(state) is not dict or set(state)!={'context','receipt','lease'}:raise p.Refused('renewal_state')
        ctx,receipt,lease=(state[k] for k in ('context','receipt','lease'))
        if not all(type(x) is dict for x in (ctx,receipt,lease)):raise p.Refused('renewal_state')
        if (not all(p.positive(ctx.get(k)) for k in ('activation_id','job_id','attempt_id')) or ctx.get('activation_id')!=request['activation_id'] or ctx.get('job_id')!=request['job_id'] or ctx.get('attempt_id')!=request['attempt_id']
                or not p.positive(ctx.get('service_id')) or type(ctx.get('pins')) is not dict or not p.positive(ctx['pins'].get('generation'))):raise p.Refused('renewal_identity')
        core=sha(php_json(ctx));receipt_hash=sha(php_json(receipt));pins=ctx['pins'];channel=self.primary.channel
        if channel.anchor is None:raise p.Refused('renewal_source')
        staged,source=channel.anchor
        if any(pins.get(k)!=v for k,v in (('profile_sha256',staged.profile_sha256),('bundle_sha256',staged.bundle_sha256),('source_sha256',source))):raise p.Refused('renewal_source')
        if (set(receipt)!={'version','purpose','context_sha256','manifest_sha256','artifact_sha256','generation'} or type(receipt['version']) is not int or receipt['version']!=2
                or not p.positive(receipt['generation']) or receipt['purpose']!='serving-frontend-v2' or receipt['context_sha256']!=core or receipt['generation']!=pins['generation']
                or not all(g.transport.inputs.sha(receipt[k]) for k in ('manifest_sha256','artifact_sha256'))):raise p.Refused('renewal_receipt')
        if (set(lease)!={'version','purpose','context_sha256','receipt_sha256','generation','sequence','boot_id','observed_ns','expires_ns'} or type(lease['version']) is not int or lease['version']!=1
                or lease['purpose']!='frontend-observation-renewal' or lease['context_sha256']!=core or lease['receipt_sha256']!=receipt_hash
                or not p.positive(lease['generation']) or lease['generation']!=pins['generation'] or not p.positive(lease['sequence']) or lease['sequence']!=request['sequence']
                or type(lease['boot_id']) is not str or re.fullmatch(r'[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}',lease['boot_id']) is None):raise p.Refused('renewal_lease')
        boot,now=self.observer.sample()
        if (type(now) is not int or not p.positive(now) or boot!=lease['boot_id'] or not p.positive(lease['observed_ns']) or not p.positive(lease['expires_ns'])
                or not lease['observed_ns']<=now<lease['expires_ns'] or lease['expires_ns']-lease['observed_ns']!=5000000000):raise p.Refused('renewal_expired')
        self.observer.verify(state)
    def fresh(self,state,request,*,completed=False):
        current=self.primary.read_current(request) if completed else self.primary.read(request)
        if php_json(current)!=php_json(state):raise p.Refused('renewal_primary_changed')
        self.validate(current,request)
    @staticmethod
    def path(state):return ROOT+'/'+state['lease']['context_sha256']+'-'+str(state['lease']['sequence'])+'.json'
    def run(self,request):
        if (type(request) is not dict or set(request)!={'activation_id','job_id','attempt_id','sequence'} or not all(p.positive(v) for v in request.values())):raise p.Refused('renewal_request')
        state=self.primary.read(request);self.validate(state,request);service=state['context']['service_id']
        # Global then service lease follows existing coordinator lock ordering.
        with self.global_journal.lease(0),self.global_journal.lease(service),self.journal.lease(0),self.journal.lease(service):
            self.global_journal.assert_clear()
            self.fresh(state,request);self.journal.reserve(state)
            # Pending is durable before any owned readiness write. Every exception
            # retains it, even if a later syscall's outcome cannot be determined.
            self.fresh(state,request);path=self.path(state);self.files.write(path,php_json(state['lease']),0o644)
            self.fresh(state,request)
            if self.files.read(path,0o644)!=php_json(state['lease']):raise p.ReconciliationRequired('renewal_write_uncertain')
            self.journal.complete(state);self.assert_current(state,request,pending=True)
            return state['lease']
    def assert_current(self,state,request,*,pending=False):
        self.global_journal.assert_clear();self.fresh(state,request,completed=not pending);ctx=state['context'];lease=state['lease'];row=self.journal.row(ctx['service_id'])
        if row!=(ctx['pins']['generation'],lease['context_sha256'],lease['sequence'],'complete',php_json(state).decode()):raise p.Refused('renewal_floor_changed')
        if self.files.read(self.path(state),0o644)!=php_json(lease):raise p.Refused('renewal_file_changed')
        self.fresh(state,request,completed=not pending);self.global_journal.assert_clear()


# Extends the existing protected connection handler; no new listener or service.
def peer_factory(coordinator=None):
    import contextlib
    c=g.transport.control
    @contextlib.contextmanager
    def factory(operation):
        if operation not in c.RENEWAL_OPERATIONS or coordinator is None:raise p.Refused('frontend_renewal_unavailable')
        def handle(request):
            fields={k:request[k] for k in ('activation_id','job_id','attempt_id','sequence')}
            if operation=='frontend-renewal-write':coordinator.run(fields)
            pending=operation!='frontend-renewal-current'
            state=coordinator.primary.read(fields) if pending else coordinator.primary.read_current(fields)
            coordinator.assert_current(state,fields,pending=pending)
            return dict(version=1,purpose='frontend-renewal-confirmation',operation=operation,**fields,
                context_sha256=state['lease']['context_sha256'],receipt_sha256=state['lease']['receipt_sha256'],generation=state['lease']['generation'])
        yield handle
    return factory


def peer_exchange(connection,policy,request,*,deadline=None):
    """Connection is trusted composition; default connector/entry remains absent.

    Only fixed operation/identities cross the peer. A confirmation is scoped to
    the selected pending/clear SQL phase; it is not public serving acceptance.
    """
    import time
    c=g.transport.control
    policy.assert_enabled()
    if (policy.role!='worker' or policy.config.get('frontend_read_version')!=1 or type(request) is not dict
            or set(request)!={'version','operation','activation_id','job_id','attempt_id','sequence'} or type(request['version']) is not int or request['version']!=1
            or request['operation'] not in c.RENEWAL_OPERATIONS or not all(p.positive(request[k]) for k in ('activation_id','job_id','attempt_id','sequence'))):raise p.Refused('renewal_peer_request')
    if c.peer(connection)!=0:raise p.Refused('renewal_root_peer')
    deadline=min(deadline,time.monotonic()+2) if deadline is not None else time.monotonic()+2
    remaining=deadline-time.monotonic()
    if remaining<=0:raise p.Refused('renewal_peer_timeout')
    connection.settimeout(remaining);connection.sendall(php_json(request)+b'\n');raw=bytearray()
    while b'\n' not in raw and len(raw)<=4096:
        remaining=deadline-time.monotonic()
        if remaining<=0:raise p.Refused('renewal_peer_timeout')
        connection.settimeout(remaining);part=connection.recv(4097-len(raw))
        if not part:raise p.Refused('renewal_peer_incomplete')
        raw.extend(part)
    if not raw.endswith(b'\n') or raw.count(b'\n')!=1:raise p.Refused('renewal_peer_frame')
    response=p.decode(bytes(raw[:-1]),4096)
    if (type(response) is not dict or set(response)!={'version','status','binding'} or type(response['version']) is not int or response['version']!=1 or response['status']!='confirmed'):raise p.Refused('renewal_peer_unconfirmed')
    binding=response['binding'];keys=set(request)|{'purpose','context_sha256','receipt_sha256','generation'}
    if (type(binding) is not dict or set(binding)!=keys or binding['purpose']!='frontend-renewal-confirmation'
            or not all(type(binding[k]) is type(v) and binding[k]==v for k,v in request.items())
            or not g.transport.inputs.sha(binding['context_sha256']) or not g.transport.inputs.sha(binding['receipt_sha256']) or not p.positive(binding['generation'])):raise p.Refused('renewal_peer_binding')
    policy.assert_enabled()
    if time.monotonic()>=deadline:raise p.Refused('renewal_peer_timeout')
    return binding


class Connector:
    """Fixed-path worker client. No listener, observer, credentials or activation.

    metadata/socket constructor seams are trusted owned-fixture dependencies;
    application requests never select an endpoint or a peer identity.
    """
    def __init__(self,policy=None,metadata=None,sockets=None):
        self.policy=policy if policy is not None else Unavailable()
        self.metadata=metadata if metadata is not None else g.transport.control.RootIO()
        self.sockets=sockets
    def call(self,request,*,deadline=None):
        import socket
        import time
        deadline=min(deadline,time.monotonic()+2) if deadline is not None else time.monotonic()+2
        c=g.transport.control;self.policy.assert_enabled()
        if (self.policy.role!='worker' or self.policy.config.get('frontend_read_version')!=1 or type(request) is not dict
                or set(request)!={'version','operation','activation_id','job_id','attempt_id','sequence'} or type(request['version']) is not int or request['version']!=1
                or request['operation'] not in c.RENEWAL_OPERATIONS or not all(p.positive(request[k]) for k in ('activation_id','job_id','attempt_id','sequence'))):raise p.Refused('renewal_peer_request')
        before=self.metadata.control_endpoint(self.policy.config['control_gid'])
        factory=self.sockets if self.sockets is not None else socket.socket
        with factory(socket.AF_UNIX,socket.SOCK_STREAM) as connection:
            remaining=deadline-time.monotonic()
            if remaining<=0:raise p.Refused('renewal_peer_timeout')
            connection.settimeout(remaining);connection.connect(c.CONTROL)
            result=peer_exchange(connection,self.policy,request,deadline=deadline)
            if self.metadata.control_endpoint(self.policy.config['control_gid'])!=before:raise p.Refused('renewal_endpoint_changed')
        self.policy.assert_enabled()
        if time.monotonic()>=deadline:raise p.Refused('renewal_peer_timeout')
        return result
