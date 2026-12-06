"""Disposable PHP/MariaDB to Python E0 integration peer. No deployed wiring."""
import json
import os
from pathlib import Path
import sys
import tempfile
import types

sys.dont_write_bytecode = True
sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'Integration'))
import FrontendServingV2Test as integration
import fpm_artifacts
import fpm_lifecycle
import frontend_prepared_hold

v, s = integration.v, integration.s


def receive():
    raw = sys.stdin.buffer.readline(65537)
    if not raw.endswith(b'\n') or len(raw) > 65536:
        raise RuntimeError('fixture_request')
    return json.loads(raw)


def send(value):
    print(json.dumps(value, separators=(',', ':')), flush=True)


def main():
    data = integration.fixture()
    send({'profile_sha256': v.digest(data['plan'])})
    identity = receive()
    if type(identity) is not list or len(identity) != 4:
        raise RuntimeError('fixture_identity')
    reads = 0

    def primary(*requested):
        nonlocal reads
        if list(requested) != identity:
            raise RuntimeError('fixture_wrong_claim')
        reads += 1
        send({'read': list(requested)})
        reply = receive()
        if reply == {'refused': True}:
            v.refuse('fixture_primary_revoked')
        v.keys(reply, {'context_json', 'inventory_json'})
        return {key: reply[key].encode() for key in reply}

    with tempfile.TemporaryDirectory(prefix='sitecritter-primary-e0-') as root:
        owned = Path(root)
        floor = owned / (v.ROOT + '/floor.json').lstrip('/')
        for path, raw in integration.bootstrap(data).items():
            target = owned / path.lstrip('/')
            target.parent.mkdir(mode=0o755, parents=True, exist_ok=True)
            target.write_bytes(raw)
            target.chmod(0o644)
        lock = owned / (v.ROOT + '/private/producer.lock').lstrip('/')
        lock.parent.mkdir(mode=0o755, parents=True)
        lock.touch(mode=0o600)
        artifacts = owned / 'journal'; artifacts.mkdir(mode=0o700)
        files = fpm_artifacts.Files(root, os.getuid(), os.getgid())
        journal = fpm_lifecycle.ArtifactJournal(artifacts, os.getuid())
        try:
            store = s.PublicationStore(s.OwnedIO(files)); clock = integration.Clock()
            policy = types.SimpleNamespace(role='root', assert_enabled=lambda: None)
            source = frontend_prepared_hold.PreparedHoldSource(primary=primary, store=store, journal=journal,
                clock=clock, policy=policy, activation_id=identity[0], job_id=identity[1],
                attempt_id=identity[2], context_sha256=identity[3])
            initial = store.complete_predecessor(clock)
            try:
                reservation = store.hold(source, policy, clock)
            except v.a.Denied as error:
                if str(error) != 'frontend_v2_fixture_primary_revoked':
                    raise
                result = dict(outcome='refused', reads=reads, untouched=store.complete_predecessor(clock) == initial,
                              reservation=store.reservation is not None)
            else:
                result = dict(outcome=v.decode(floor.read_bytes())['state'], reads=reads,
                              untouched=floor.read_bytes() == initial.head[2], reservation=store.reservation is reservation)
            journal.assert_clear()
        finally:
            journal.close()
            files.close()
    send(result)


if __name__ == '__main__':
    main()
