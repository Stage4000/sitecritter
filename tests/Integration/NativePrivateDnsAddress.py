"""Private parent and two authoritative BIND views for the fixed HTTPS fixture."""
from contextlib import contextmanager, ExitStack
import os
from pathlib import Path
import pwd
import re
import shutil
import subprocess
import tempfile
import time

ENV = {'PATH':'/usr/sbin:/usr/bin', 'LANG':'C', 'LC_ALL':'C'}
PARENT = '127.0.0.20'
AUTH1 = '127.0.0.21'
AUTH2 = '127.0.0.22'
RECURSOR = '127.0.0.23'
FIXTURE_WEB = '127.0.0.1'
ZONE = 'customer-1.invalid.'
SITE = 'site.' + ZONE
NAMES = {'ns1.' + ZONE, 'ns2.' + ZONE}


def run(*args):
    return subprocess.run(args, env=ENV, check=True, text=True, capture_output=True, timeout=7).stdout


def dig(server, record, name, referral=False, recursive=False):
    if server not in (PARENT, AUTH1, AUTH2, RECURSOR) or name not in (ZONE,SITE) or record not in ('NS','A'):
        raise RuntimeError('Private fixture query outside its fixed scope')
    result = run('/usr/bin/dig', '@' + server, name, record, '+time=1', '+tries=1',
                 '+recurse' if recursive else '+norecurse', '+noall', '+comments',
                 '+authority' if referral else '+answer')
    if 'status: NOERROR,' not in result:
        raise RuntimeError('Private DNS response was not successful')
    if not (referral or recursive) and not re.search(r'^;; flags: (?:[^;]* )?aa[ ;]', result, re.M):
        raise RuntimeError('Private DNS response was not authoritative')
    rows = []
    for line in result.splitlines():
        if not line or line.startswith(';'):
            continue
        fields = line.split()
        if len(fields) != 5 or fields[0] != name or fields[2:4] != ['IN',record]:
            raise RuntimeError('Private DNS response was not for the exact owner and record')
        rows.append(fields[4])
    if len(rows) != len(set(rows)):
        raise RuntimeError('Duplicate private DNS records')
    return set(rows)


def observed_address():
    if (dig(PARENT,'NS',ZONE,referral=True) != NAMES
            or dig(AUTH1,'NS',ZONE) != NAMES or dig(AUTH2,'NS',ZONE) != NAMES
            or dig(AUTH1,'A',SITE) != {FIXTURE_WEB} or dig(AUTH2,'A',SITE) != {FIXTURE_WEB}
            or dig(RECURSOR,'NS',ZONE,recursive=True) != NAMES):
        raise RuntimeError('Private parent or authorities disagree with the fixture')
    answers = dig(RECURSOR,'A',SITE,recursive=True)
    if answers != {FIXTURE_WEB}:
        raise RuntimeError('Resolved address did not identify the private listener')
    return answers.pop()


def stop(process):
    if process.poll() is None:
        process.terminate()
    try:
        process.wait(timeout=5)
    except subprocess.TimeoutExpired:
        process.kill()
        process.wait(timeout=3)


@contextmanager
def private_dns(host):
    # The parent has already checked the exact disposable hostname, opt-in,
    # UID, mount isolation and Ubuntu version before making any changes.
    if host + '.' != SITE or sorted(os.listdir('/sys/class/net')) != ['lo']:
        raise RuntimeError('Private DNS can only serve the fixed isolated fixture')
    if run('/usr/sbin/ip','-4','route','show','default') or run('/usr/sbin/ip','-6','route','show','default'):
        raise RuntimeError('Private DNS fixture has a default route')
    account = pwd.getpwnam('bind')
    with ExitStack() as cleanup:
        work = Path(tempfile.mkdtemp(prefix='sitecritter-proof-',dir='/var/cache/bind'))
        cleanup.callback(shutil.rmtree,work)
        os.chown(work,0,account.pw_gid)
        work.chmod(0o750)
        for address in (PARENT,AUTH1,AUTH2,RECURSOR):
            run('/usr/sbin/ip','addr','add',address + '/32','dev','lo')
            cleanup.callback(run,'/usr/sbin/ip','addr','del',address + '/32','dev','lo')
        (work/'parent.zone').write_text('''$TTL 5
@ IN SOA ns.invalid. hostmaster.invalid. (1 5 5 30 5)
@ IN NS ns.invalid.
ns IN A 127.0.0.20
customer-1 IN NS ns1.customer-1.invalid.
customer-1 IN NS ns2.customer-1.invalid.
ns1.customer-1 IN A 127.0.0.21
ns2.customer-1 IN A 127.0.0.22
''')
        (work/'child.zone').write_text('''$TTL 5
@ IN SOA ns1.customer-1.invalid. hostmaster.customer-1.invalid. (1 5 5 30 5)
@ IN NS ns1.customer-1.invalid.
@ IN NS ns2.customer-1.invalid.
ns1 IN A 127.0.0.21
ns2 IN A 127.0.0.22
site IN A 127.0.0.1
''')
        definitions = (
            ('parent',PARENT,'no',f'zone "invalid" {{ type primary; file "{work}/parent.zone"; }};'),
            ('ns1',AUTH1,'no',f'zone "customer-1.invalid" {{ type primary; file "{work}/child.zone"; }};'),
            ('ns2',AUTH2,'no',f'zone "customer-1.invalid" {{ type primary; file "{work}/child.zone"; }};'),
            ('resolver',RECURSOR,'yes','zone "invalid" { type static-stub; server-addresses { 127.0.0.20; }; };'),
        )
        processes = []
        for name,address,recursive,zone in definitions:
            state = work/(name+'-state')
            state.mkdir(mode=0o750)
            os.chown(state,account.pw_uid,account.pw_gid)
            conf = work/(name+'.conf')
            conf.write_text(f'''options {{
 directory "{state}"; listen-on port 53 {{ {address}; }}; listen-on-v6 {{ none; }};
 pid-file "{state}/named.pid"; session-keyfile "{state}/session.key";
 recursion {recursive}; dnssec-validation no; empty-zones-enable no;
 allow-query {{ 127.0.0.0/8; }}; allow-transfer {{ none; }}; notify no;
}};
controls {{}};
{zone}
''')
            # named drops privileges; configuration and zone data are not writable by its account.
            for f in (conf,work/'parent.zone',work/'child.zone'):
                os.chown(f,0,account.pw_gid)
                f.chmod(0o640)
            run('/usr/bin/named-checkconf','-z',str(conf))
            log = work/(name+'.log')
            stream = cleanup.enter_context(log.open('wb'))
            proc = subprocess.Popen(['/usr/sbin/named','-4','-g','-n','1','-U','1','-u','bind','-c',str(conf)],
                                    stdout=stream,stderr=stream,env=ENV)
            processes.append((proc,log))
            cleanup.callback(stop,proc)
        deadline = time.monotonic() + 12
        while True:
            try:
                observed_address()
                break
            except (RuntimeError, subprocess.CalledProcessError) as error:
                for proc, log in processes:
                    if proc.poll() is not None:
                        raise RuntimeError(log.read_text()[-2500:]) from error
                if time.monotonic() >= deadline:
                    raise RuntimeError('Private BIND proof did not become ready: ' + str(error)) from error
                time.sleep(.2)
        yield observed_address
