"""Owned fixture bridge only: actual lifecycle journal/publication, fake OS effects."""
import json
import os
from pathlib import Path
import sys
sys.dont_write_bytecode=True
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'Integration'))
import FpmLifecycleTest as fixture
f=fixture.f
if os.geteuid()==0:raise RuntimeError('nonroot owned fixture required')
root=Path(sys.argv[1]);operation=sys.argv[2];snapshot=json.load(sys.stdin)
for name in ('private','public'):(root/name).mkdir(mode=0o700,exist_ok=True)
withheld=f.Journal(str(root/'private'),os.getuid())
publisher=f.Publisher(str(root/'public'),os.getuid(),os.getgid(),fixture.NoChown())
try:
    authority=fixture.Authority();authority.current=lambda request,op:snapshot
    t=f.Target(snapshot['service_id'],snapshot['customer_id'],20001,20001,33,33,fixture.hashlib.sha256(fixture.BIN).hexdigest())
    targets=fixture.Targets();targets.resolve=lambda current,op:t
    lifecycle=f.Lifecycle(authority,targets,withheld,publisher,fixture.Backend(),fixture.Clock(),fixture.Policy())
    request=f.prep.Request(snapshot['job_id'],snapshot['attempt_id'])
    binding=lifecycle.run(request,operation)
    # Exercise actual readiness validation; no fake health may bypass the reader.
    raw=f.admission.ReadinessStore(str(root/'public'),os.getuid()).read(binding['service_id'])
    document=f.admission.decode(raw)
    assert f.admission.validate_evidence(raw,fixture.Clock())==binding
    print(json.dumps(binding))
finally:publisher.close();withheld.close()
