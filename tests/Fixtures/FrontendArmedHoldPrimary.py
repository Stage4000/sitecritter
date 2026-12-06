"""Disposable MariaDB to owned Python E0/E1 test, never serving observation."""
import os
from pathlib import Path
import tempfile
import types

from FrontendPreparedHoldPrimary import receive, send, integration, v, s, fpm_artifacts, fpm_lifecycle, frontend_prepared_hold


def render(raw, inventory, data):
    context = v.decode(raw, 16384, ordered=True)
    sid = context['service_id']
    hosts = [row['domain_name'] for row in inventory if row['service_id'] == sid and row['status'] == 'dns_ready']
    _, core = v.route_context(raw.decode(), hosts)
    routes = []
    ids = sorted({row['service_id'] for row in inventory})
    for current in ids:
        rows = [row for row in inventory if row['service_id'] == current]
        route = dict(mode='held', service_id=current, customer_id=rows[0]['customer_id'],
                     hosts=[row['domain_name'] for row in rows])
        if current == sid:
            route.update(mode='admission', hosts=hosts, context_json=raw.decode(), route_core_sha256=core,
                         held_hosts=[row['domain_name'] for row in rows if row['domain_name'] not in hosts])
        routes.append(route)
    names = ['000-deny.conf', '010-panel.conf'] + [f'100-service-{sid}.conf' for sid in ids]
    candidate = v.php_json({name: f'# no real vhost: {name}\n' for name in names})
    shared = dict(parent_generation=0, **context['pins'], legacy_cutover_sha256=v.decode(data['manifest'])['legacy_cutover_sha256'],
                  candidate_sha256=v.digest(candidate))
    artifact = v.canonical(dict(version=2, purpose='frontend-artifact-inventory', **shared,
                                 fragments=[dict(name=name, sha256=v.digest(body.encode()), uid=0, gid=0, mode=0o644)
                                            for name, body in v.decode(candidate, ordered=True).items()]))
    publication = dict(mode='activation', **{key:context[key] for key in ('service_id','customer_id','job_id','attempt_id','activation_id')},
                       context_sha256=v.digest(raw))
    manifest = v.canonical(dict(version=2, purpose='frontend-serving-manifest', **shared,
                                 artifact_sha256=v.digest(artifact), inventory=inventory, retained=[], publication=publication, routes=routes))
    return artifact, manifest, candidate


def main():
    data = integration.fixture()
    send({'profile_sha256': v.digest(data['plan'])})
    prepared_id = receive()
    held_reads = 0
    armed_reads = 0
    active = []

    def e0(*requested):
        nonlocal held_reads
        if list(requested) != prepared_id:
            raise RuntimeError('fixture_wrong_prepared_claim')
        held_reads += 1
        send({'e0':list(requested)})
        reply = receive()
        v.keys(reply, {'context_json', 'inventory_json'})
        return {key: reply[key].encode() for key in reply}

    def e1(*requested):
        nonlocal armed_reads
        armed_reads += 1
        send({'e1':list(requested),'leases':active})
        reply = receive()
        if reply == {'refused':True}:
            v.refuse('fixture_db_revoked')
        v.keys(reply, {'context_json','receipt_json','inventory_json'})
        return {key:value.encode() for key,value in reply.items()}

    with tempfile.TemporaryDirectory(prefix='sitecritter-primary-e1-') as root:
        owned = Path(root)
        for path, raw in integration.bootstrap(data).items():
            target = owned / path.lstrip('/')
            target.parent.mkdir(mode=0o755,parents=True,exist_ok=True)
            target.write_bytes(raw); target.chmod(0o644)
        lock = owned / (v.ROOT+'/private/producer.lock').lstrip('/')
        lock.parent.mkdir(mode=0o755,parents=True); lock.touch(mode=0o600)
        artifacts = owned / 'journal'; artifacts.mkdir(mode=0o700)
        files = fpm_artifacts.Files(root,os.getuid(),os.getgid())
        journal = fpm_lifecycle.ArtifactJournal(artifacts,os.getuid())
        old_lease = journal.lease

        @integration.contextlib.contextmanager
        def track(service):
            with old_lease(service):
                active.append(service)
                try: yield
                finally: active.pop()

        journal.lease = track
        try:
            store = s.PublicationStore(s.OwnedIO(files)); clock = integration.Clock()
            policy = types.SimpleNamespace(role='root',assert_enabled=lambda:None)
            prepared = frontend_prepared_hold.PreparedHoldSource(primary=e0,store=store,journal=journal,clock=clock,
                policy=policy,activation_id=prepared_id[0],job_id=prepared_id[1],attempt_id=prepared_id[2],
                context_sha256=prepared_id[3])
            reservation = store.hold(prepared,policy,clock)
            send({'held':held_reads})
            observe = receive(); v.keys(observe,{'context_json','inventory_json'})
            rendered = render(observe['context_json'].encode(),v.decode(observe['inventory_json'].encode()),data)
            send(dict(artifact_sha256=v.digest(rendered[0]),manifest_sha256=v.digest(rendered[1])))
            start = receive(); v.keys(start,{'receipt_sha256'})
            source = frontend_prepared_hold.BootstrapArmedSource(primary=e1,rendered=lambda:rendered,
                store=store,journal=journal,clock=clock,policy=policy,reservation=reservation,
                receipt_sha256=start['receipt_sha256'])
            frame = source.collect()
            try:
                with source.lease(frame):
                    if source.revalidate() != frame:
                        raise RuntimeError('fixture_not_current')
            except v.a.Denied as error:
                if str(error) != 'frontend_v2_fixture_db_revoked':
                    raise
                outcome = 'revoked'
            else:
                outcome = 'current'
            floor = s.OwnedIO(files).owned(v.ROOT+'/floor.json')
            assert s.OwnedIO(files).owned(v.ROOT+'/floor.json') == reservation.held
            assert v.decode(floor[0])['state'] == 'held'
            assert not (owned/(v.ROOT+'/current.json').lstrip('/')).exists()
            send(dict(outcome=outcome,reads=armed_reads,floor='held'))
        finally:
            journal.close(); files.close()


if __name__ == '__main__':
    main()
