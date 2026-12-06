"""Actual stock Apache cutover on a strictly disposable, networkless Ubuntu guest."""
import dataclasses
import hashlib
import http.client
import os
from pathlib import Path
import re
import socket
import subprocess
import sys
import tempfile
import time

sys.dont_write_bytecode = True
sys.path.insert(0,str(Path(__file__).resolve().parents[2]/'native'))
import frontend_cutover_observation as cutover
import frontend_listener_observation as listeners

SYSTEMCTL = '/usr/bin/systemctl'
APACHE = '/usr/sbin/apache2'
EXPECTED_HOST = 'sc-resolute-cutover'
MASK = Path('/etc/systemd/system/apache2.service')
ENV = dict(PATH='/usr/sbin:/usr/bin',LANG='C',LC_ALL='C')


def require(ok, message):
    if not ok:
        raise RuntimeError(message)


def isolated():
    require(os.geteuid() == 0 and os.environ.get('SITECRITTER_ISOLATED_CUTOVER') == '1'
            and socket.gethostname() == EXPECTED_HOST and os.listdir('/sys/class/net') == ['lo'],
            'Exact offline disposable guest required')
    release = Path('/etc/os-release').read_text()
    require(re.search(r'(?m)^ID=ubuntu$',release) and re.search(r'(?m)^VERSION_ID="26.04"$',release),
            'Ubuntu 26.04 release required')


class GuestPolicy:
    role = 'root'

    def assert_enabled(self):
        isolated()


def run(*args):
    result = subprocess.run(args,capture_output=True,check=True,timeout=8,env=ENV)
    return result.stdout


def main():
    isolated()
    require(not MASK.exists() and not MASK.is_symlink(), 'Existing mask or override refused')
    require(re.search(r'(?m)^Listen 80$', Path('/etc/apache2/ports.conf').read_text()), 'Unexpected legacy listener policy')
    guest = GuestPolicy(); reader = cutover.UnitReader(guest,runtime_profile=cutover.RESOLUTE_ALIAS_PROFILE); proc = listeners.LinuxProc()
    observer = cutover.CutoverObservation(reader,proc=proc)
    live_unit = reader.read()
    print('STOCK_CUTOVER_UNIT_LIVE',repr(live_unit),flush=True)
    old = cutover.unit(live_unit,False)
    group = cutover.CgroupReader().read()
    require(group is not None and group.populated == 1 and int(old['MainPID']) in group.pids, 'Stock service is not live')
    previous = []
    for pid in group.pids:
        with proc.open(pid) as entry:
            previous.append(entry.process())
    with proc.open(int(old['MainPID'])) as entry:
        parent, owned = entry.process(), entry.sockets()
        rows = [row for row in entry.listeners() if row.inode in owned]
    require(len(rows) == 1 and rows[0].port == 80 and rows[0].address in ('0.0.0.0','::'), 'Unapproved old Apache listener')
    endpoints = [dict(address=rows[0].address,port=80,protocol='http',namespace_inode=parent.namespace_inode,
                      owner_pid=parent.pid,owner_started_ticks=parent.started_ticks)]
    baseline = observer.capture(tuple(previous),endpoints)
    print('[PASS] Captured real stock Apache service cgroup, parent/workers and port 80 socket.',flush=True)
    masked = False
    try:
        run(SYSTEMCTL,'stop',cutover.UNIT)
        run(SYSTEMCTL,'mask',cutover.UNIT)
        masked = True
        print('STOCK_CUTOVER_UNIT_MASKED',repr(reader.read()),flush=True)
        with tempfile.TemporaryDirectory(prefix='sitecritter-cutover-guest-') as name:
            root = Path(name); root.chmod(0o755)
            with socket.socket(socket.AF_INET,socket.SOCK_STREAM) as waiter:
                waiter.bind(('127.0.0.1',0));port = waiter.getsockname()[1]
            cfg = root/'httpd.conf'
            raw = (f'ServerRoot "{root}"\nServerName localhost\nListen 127.0.0.1:{port}\n'
                   f'PidFile "{root}/httpd.pid"\nDefaultRuntimeDir "{root}"\nErrorLog "{root}/error.log"\n'
                   'LoadModule mpm_event_module /usr/lib/apache2/modules/mod_mpm_event.so\n'
                   'LoadModule authz_core_module /usr/lib/apache2/modules/mod_authz_core.so\n'
                   'User www-data\nGroup www-data\n<Location />\n    Require all denied\n</Location>\n').encode()
            cfg.write_bytes(raw);cfg.chmod(0o644)
            run(APACHE,'-t','-f',str(cfg))
            with (root/'start.log').open('wb') as log:
                child=subprocess.Popen([APACHE,'-DFOREGROUND','-f',str(cfg)],stdout=log,stderr=log,env=ENV)
                try:
                    for _ in range(50):
                        if child.poll() is not None: raise RuntimeError('Replacement Apache exited')
                        try:
                            with socket.create_connection(('127.0.0.1',port),timeout=0.2):
                                break
                        except OSError:
                            time.sleep(0.1)
                    else:
                        raise RuntimeError('Replacement listener not ready')
                    with proc.open(child.pid) as entry:
                        identity=dataclasses.asdict(entry.process())
                    ns = identity.pop('namespace_inode')
                    identity.update(config_sha256=hashlib.sha256(raw).hexdigest())
                    facts=observer.observe(baseline,identity)['facts']
                    require(len(facts['legacy_listeners'])==1 and facts['legacy_listeners'][0]['port']==80
                            and facts['remaining_processes']==[] and facts['remaining_listeners']==[],
                            'Legacy process/socket survives cutover')
                    actual=[dict(address='127.0.0.1',port=port,protocol='http',namespace_inode=ns,
                                 owner_pid=identity['pid'],owner_started_ticks=identity['started_ticks'])]
                    require(listeners.ListenerObservation(proc=proc).observe(identity,actual)['facts']==actual,
                            'Replacement listener ownership mismatch')
                    client=http.client.HTTPConnection('127.0.0.1',port,timeout=2)
                    try:
                        client.request('GET','/',headers={'Host':'default.fixture.invalid'})
                        require(client.getresponse().status==403,'Replacement default route not held')
                    finally:
                        client.close()
                    print('[PASS] Actual systemd mask and owned Linux observations exclude the old Apache cohort and TCP inode; fresh default route denied.',flush=True)
                finally:
                    child.terminate()
                    try: child.wait(5)
                    except subprocess.TimeoutExpired: child.kill();child.wait(2)
    finally:
        if masked:
            run(SYSTEMCTL,'unmask',cutover.UNIT)
            require(not MASK.exists() and not MASK.is_symlink(), 'Disposable mask cleanup failed')


if __name__=='__main__':
    main()
