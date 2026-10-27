"""Synthetic root evidence ONLY; never install this producer or call it a host proof."""
import hashlib
import json
from pathlib import Path
import sys
sys.dont_write_bytecode=True
sys.path.insert(0,str(Path(__file__).resolve().parents[2]/'native'))
import frontend_evidence as e


class MemoryReader:
    def __init__(self,values):self.values=values;self.hook=lambda path:None
    def read(self,path,limit):
        self.hook(path);raw=self.values[path]
        if len(raw)>limit:raise e.a.Denied('fixture_limit')
        return raw


def gate(binding,host,clock,generation=7,profile='a'*64,bundle='b'*64,candidate='c'*64):
    raw=lambda value:json.dumps(value,sort_keys=True,separators=(',',':')).encode()
    static={key:binding[key] for key in ('service_id','customer_id','target_fingerprint','hosts_sha256')}
    manifest=raw(dict(version=1,generation=generation,profile_sha256=profile,bundle_sha256=bundle,candidate_sha256=candidate,routes=[dict(binding=static,hosts=[host])]))
    digest=hashlib.sha256(manifest).hexdigest();boot,now=clock.sample()
    values={e.ACCEPTED:raw(dict(version=1,purpose='native-frontend-serving-acceptance',profile_sha256=profile,bundle_sha256=bundle,evidence_sha256='e'*64)),
        e.ROOT+'/floor.json':raw(dict(version=1,generation=generation,manifest_sha256=digest)),
        e.ROOT+'/current.json':raw(dict(version=1,purpose='observed-frontend-serving',generation=generation,profile_sha256=profile,bundle_sha256=bundle,candidate_sha256=candidate,manifest_sha256=digest,held=False,healthy=True,boot_id=boot,observed_ns=now,expires_ns=now+e.a.LEASE_NS)),
        e.ROOT+'/manifests/'+digest+'.json':manifest}
    return e.Store(MemoryReader(values))


def fastcgi(params,engine):
    """Actual framing/decision with a memory connection; no sockets/listeners."""
    import struct
    def record(kind,data):return struct.pack('!BBHHBB',1,kind,1,len(data),0,0)+data
    def size(n):return bytes([n]) if n<128 else struct.pack('!I',n|0x80000000)
    values=b''.join(size(len(k.encode()))+size(len(v.encode()))+k.encode()+v.encode() for k,v in params.items())
    class Connection:
        def __init__(self):self.data=record(1,b'\x00\x02'+bytes(6))+record(4,values)+record(4,b'');self.sent=b''
        def __enter__(self):return self
        def __exit__(self,*args):pass
        def settimeout(self,v):pass
        def setblocking(self,v):pass
        def recv(self,n,*flags):
            if flags:return self.data[:n]
            part=self.data[:n];self.data=self.data[n:];return part
        def sendall(self,value):self.sent+=value
    connection=Connection();e.a.serve_fastcgi(connection,engine);return connection.sent


def owned_store(synthetic_gate,root):
    """Copy explicitly synthetic records into an owned tree; never host evidence.

    Exercises the production readonly metadata adapter, not a proof producer.
    Caller closes returned Files before deleting its owned temporary directory.
    """
    import os
    import fpm_artifacts
    files=fpm_artifacts.Files(str(root),os.getuid(),os.getgid())
    try:
        for path,raw in synthetic_gate.reader.values.items():
            (Path(root)/path.lstrip('/')).parent.mkdir(parents=True,exist_ok=True,mode=0o700)
            files.write(path,raw,0o644)
        return e.Store(e.OwnedReader(files)),files
    except BaseException:files.close();raise
