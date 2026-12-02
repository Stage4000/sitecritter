#!/usr/bin/env python3
"""Run the existing recovery cases through actual disposable Apache/FPM."""
import json
import os
from pathlib import Path
import pwd
import shutil
import socket
import subprocess
import sys
import tempfile
import time
import unittest
import urllib.error
import urllib.request

sys.dont_write_bytecode = True
sys.path.insert(0, str(Path(__file__).resolve().parent))
import MariaDbRecoveryTest as base

RENDER = r'''<?php
require '/source/tests/bootstrap.php';
[$script, $work, $sites, $service] = $argv;
$id = (int)$service;
if (!in_array($service, ['1', '2'], true)) { throw new RuntimeException('Fixture service required'); }
$target = App\Hosting\RuntimeTarget::fromService(['id'=>$id,'customer_id'=>2,
    'service_type'=>'website_hosting'], $sites);
$fpm = (new App\Hosting\PhpFpmPoolConfig())->render($target);
$apache = (new App\Hosting\ApacheSiteConfig())->render($target, [
    ['service_id'=>$id,'customer_id'=>2,'domain_name'=>'recovery-a.test',
     'is_primary'=>1,'status'=>'dns_ready'],
], 'panel.control.invalid', 'active');
$translated = str_replace('<VirtualHost *:80>', '<VirtualHost 127.0.0.1:18759>', $apache, $count);
if ($count !== 1) { throw new RuntimeException('Unexpected fixture vhost'); }
file_put_contents("$work/pool.conf", $fpm);
file_put_contents("$work/tenant.conf", $translated);
'''


class NativeMariaDbRecoveryTest(base.MariaDbRecoveryTest):
    @classmethod
    def setUpClass(cls):
        if os.geteuid() != 0 or not Path('/.dockerenv').is_file():
            raise RuntimeError('Disposable hosted container required')
        if Path('/source').resolve() != base.ROOT:
            raise RuntimeError('Read-only source mount required')
        for binary in ['apache2', 'php-fpm8.3', 'ip', 'ss']:
            if not shutil.which(binary):
                raise RuntimeError('Missing native fixture runtime')
        if subprocess.check_output(['ip', 'route', 'show', 'default']).strip():
            raise RuntimeError('External network forbidden')
        if subprocess.check_output(['ip', '-6', 'route', 'show', 'default']).strip():
            raise RuntimeError('External network forbidden')
        super().setUpClass()
        # Private packages/attempts remain 0700; only the fixture HTTP workspace
        # needs traversal by Apache. No production directory is involved.
        cls.root.chmod(0o755)
        cls.versions['apache'] = subprocess.check_output(['apache2', '-v'], text=True).splitlines()[0]
        cls.versions['php_fpm'] = subprocess.check_output(['php-fpm8.3', '--version'], text=True).splitlines()[0]

    def setUp(self):
        super().setUp()
        self.http_before = self.http_observe(self.source, self.source_user, self.source_db)

    def tearDown(self):
        try:
            self.assertEqual(self.http_before,
                             self.http_observe(self.source, self.source_user, self.source_db))
        finally:
            super().tearDown()

    def expected_http_denial(self, host, path):
        if host != 'recovery-a.test' or path == '/database.sql':
            return 403, b'Fixture denied'
        return 404, b''

    def http_observe(self, site, credentials, database):
        started = time.perf_counter()
        service = 1 if site == self.source else 2
        account = pwd.getpwnam('scsite_' + str(service))
        processes = []
        with tempfile.TemporaryDirectory(prefix='http-', dir=self.root) as temporary:
            work = Path(temporary)
            work.chmod(0o755)
            sites = work / 'sites'
            sites.mkdir(mode=0o755)
            for number in (1, 2):
                owner = pwd.getpwnam('scsite_' + str(number))
                jail = sites / ('service-' + str(number))
                jail.mkdir(mode=0o755)
                for name, mode in [('public', 0o755), ('data', 0o700)]:
                    directory = jail / name
                    directory.mkdir(mode=mode)
                    os.chown(directory, owner.pw_uid, owner.pw_gid)
                marker = jail / 'data/tenant-marker'
                marker.write_text('fixture-' + str(number))
                marker.chmod(0o600)
                os.chown(marker, owner.pw_uid, owner.pw_gid)
            jail = sites / ('service-' + str(service))
            public = jail / 'public'
            # This is an unchanged verified application copy. index.php is
            # separate HTTP-adapter glue, never captured into its archive.
            for name in base.recovery.FILES - {'database.sql'}:
                target = public / name
                target.parent.mkdir(mode=0o755, parents=True, exist_ok=True)
                target.write_bytes(base.integrity.read_regular(site / name))
                target.chmod(0o644)
            (public / 'index.php').write_bytes((base.ROOT / 'tests/Fixtures/RecoverySite/fpm-entry.php').read_bytes())
            for target in public.rglob('*'):
                os.chown(target, account.pw_uid, account.pw_gid)
            foreign = sites / ('service-' + str(3 - service)) / 'data/tenant-marker'
            # Every excluded table exists, so a missing-table error cannot pass.
            excluded = [self.other_db]
            queries = ['SELECT * FROM `' + self.other_db + '`.sentinel']
            if service == 2:
                excluded.append(self.source_db)
                queries.append('SELECT * FROM `' + self.source_db + '`.products')
            config = dict(credentials, uid=account.pw_uid, marker='fixture-' + str(service),
                          dsn=base.DSN + ';dbname=' + database, foreign_file=str(foreign),
                          foreign_queries=queries)
            connection = jail / 'data/connection.json'
            connection.write_text(json.dumps(config))
            connection.chmod(0o600)
            os.chown(connection, account.pw_uid, account.pw_gid)
            for name in ('tmp', 'sessions'):
                directory = jail / 'data' / name
                directory.mkdir(mode=0o700)
                os.chown(directory, account.pw_uid, account.pw_gid)
            subprocess.run(['php', '/dev/stdin', str(work), str(sites), str(service)],
                           input=RENDER.encode(), capture_output=True, check=True, timeout=10)
            (work / 'fpm.conf').write_text('[global]\npid = ' + str(work / 'fpm.pid') +
                                          '\nerror_log = ' + str(work / 'fpm.log') +
                                          '\ninclude = ' + str(work / 'pool.conf') + '\n')
            (work / 'httpd.conf').write_text(f'''ServerRoot "/etc/apache2"
DefaultRuntimeDir "{work}"
PidFile "{work}/httpd.pid"
Listen 127.0.0.1:18759
ServerName 127.0.0.1
ServerSignature Off
LoadModule mpm_event_module /usr/lib/apache2/modules/mod_mpm_event.so
LoadModule authz_core_module /usr/lib/apache2/modules/mod_authz_core.so
LoadModule proxy_module /usr/lib/apache2/modules/mod_proxy.so
LoadModule proxy_fcgi_module /usr/lib/apache2/modules/mod_proxy_fcgi.so
LoadModule dir_module /usr/lib/apache2/modules/mod_dir.so
StartServers 1
ServerLimit 1
ThreadsPerChild 4
MaxRequestWorkers 4
MinSpareThreads 1
MaxSpareThreads 4
User www-data
Group www-data
ErrorLog "{work}/apache.log"
ErrorDocument 403 "Fixture denied"
Include "{work}/tenant.conf"
<Directory "{public}">
    FallbackResource /index.php
</Directory>
''')
            with tempfile.TemporaryFile() as diagnostics:
                try:
                    for command in [['php-fpm8.3', '-t', '-y', str(work / 'fpm.conf')],
                                    ['apache2', '-t', '-f', str(work / 'httpd.conf')]]:
                        subprocess.run(command, stdout=diagnostics, stderr=diagnostics, check=True, timeout=10)
                    endpoint = Path('/run/sitecritter-fpm/scsite_' + str(service) + '.sock')
                    if os.path.lexists(endpoint):
                        raise RuntimeError('Unexpected existing fixture socket')
                    processes.append(subprocess.Popen(['php-fpm8.3', '-F', '-y', str(work / 'fpm.conf')],
                                                       stdout=diagnostics, stderr=diagnostics))
                    for _ in range(100):
                        if endpoint.is_socket():
                            break
                        if processes[0].poll() is not None:
                            raise RuntimeError('Fixture FPM exited')
                        time.sleep(.02)
                    if not endpoint.is_socket() or endpoint.stat().st_uid != pwd.getpwnam('www-data').pw_uid or endpoint.stat().st_mode & 0o777 != 0o600:
                        raise RuntimeError('Unexpected fixture FPM endpoint')
                    processes.append(subprocess.Popen(['apache2', '-DFOREGROUND', '-f', str(work / 'httpd.conf')],
                                                       stdout=diagnostics, stderr=diagnostics))
                    for _ in range(100):
                        if processes[-1].poll() is not None:
                            raise RuntimeError('Fixture Apache exited')
                        try:
                            with socket.create_connection(('127.0.0.1', 18759), timeout=.1):
                                break
                        except OSError:
                            time.sleep(.02)
                    listeners = {line.split()[3] for line in subprocess.check_output(['ss', '-ltnH'], text=True).splitlines()}
                    self.assertEqual({'127.0.0.1:3307', '127.0.0.1:18759'}, listeners)
                    opener = urllib.request.build_opener(urllib.request.ProxyHandler({}))
                    result = {}
                    for host in ['recovery-a.test', 'recovery-b.test']:
                        for path in ['/', '/catalog', '/assets/site.css', '/uploads/logo.svg',
                                     '/database.sql', '/manifest.json', '/missing',
                                     '/data/connection.json']:
                            request = urllib.request.Request('http://127.0.0.1:18759' + path, headers={'Host': host})
                            try:
                                response = opener.open(request, timeout=4)
                            except urllib.error.HTTPError as error:
                                response = error
                            with response:
                                result[host, path] = response.status, response.read()
                                if host == 'recovery-a.test' and path in ('/', '/catalog'):
                                    self.assertEqual('fpm-fcgi', response.headers.get('X-Fixture-Sapi'))
                                    self.assertEqual(str(account.pw_uid), response.headers.get('X-Fixture-Uid'))
                                if host == 'recovery-a.test' and path == '/data/connection.json':
                                    self.assertEqual((404, b''), result[host, path])
                    print(json.dumps({'native_recovery_http': {'service': service, 'uid': account.pw_uid,
                          'requests': len(result), 'elapsed_seconds': time.perf_counter() - started,
                          'denied_schema_count': len(excluded), 'platform_activation': False}}), flush=True)
                    return result
                finally:
                    stop_failed = False
                    for process in reversed(processes):
                        if process.poll() is None:
                            process.terminate()
                        try:
                            process.wait(timeout=10)
                        except subprocess.TimeoutExpired:
                            process.kill()
                            process.wait(timeout=5)
                            stop_failed = True
                    if stop_failed:
                        raise RuntimeError('Fixture process failed to stop')


if __name__ == '__main__':
    unittest.main(verbosity=2)
