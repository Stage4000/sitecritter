#!/usr/bin/env python3
"""Owner routes, downloaded file, actual DNS/TLS443, SQL results and recovery; no external routes."""
import base64
from datetime import datetime, timezone
import functools
import http.server
import importlib.util
import json
import os
from pathlib import Path
import re
import ssl
import subprocess
import sys
import tempfile
import threading
from html.parser import HTMLParser

sys.dont_write_bytecode = True
SOURCE = Path(__file__).resolve().parents[2]
SPEC = importlib.util.spec_from_file_location('connection_transport', Path(__file__).with_name('SiteConnectionTransportTest.py'))
TRANSPORT = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(TRANSPORT)
OWNER = '/services/10/connection'

class Forms(HTMLParser):
    def __init__(self, html):
        super().__init__(); self.forms = []; self.current = None; self.feed(html)
    def handle_starttag(self, tag, values):
        attrs = dict(values)
        if tag == 'form': self.current = {}
        if tag == 'input' and self.current is not None and attrs.get('type') == 'hidden' and attrs.get('name'):
            self.current[attrs['name']] = attrs.get('value', '')
    def handle_endtag(self, tag):
        if tag == 'form' and self.current is not None: self.forms.append(self.current); self.current = None
    def action(self, action):
        matches = [f for f in self.forms if f.get('action') == action]
        assert len(matches) == 1, 'Expected one native owner action'
        return dict(matches[0])

def inside(preconfigured=False):
    run = TRANSPORT.run
    if not preconfigured:
        run('mount', '--make-rprivate', '/')
        run('ip', 'link', 'set', 'lo', 'up')
        run('ip', 'addr', 'add', TRANSPORT.PUBLIC + '/32', 'dev', 'lo')
    TRANSPORT.assert_no_external_route()
    with tempfile.TemporaryDirectory(prefix='sc-connection-owner-') as directory:
        directory = Path(directory); webroot = directory / 'public'; webroot.mkdir()
        resolver = directory / 'resolv.conf'; resolver.write_text('nameserver 127.0.0.1\noptions timeout:5 attempts:1\n')
        if not preconfigured: run('mount', '--bind', str(resolver), '/etc/resolv.conf')
        run('openssl', 'req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-keyout', str(directory / 'ca.key'), '-out', str(directory / 'ca.crt'), '-days', '1', '-subj', '/CN=Disposable owner acceptance CA')
        run('openssl', 'req', '-newkey', 'rsa:2048', '-nodes', '-keyout', str(directory / 'server.key'), '-out', str(directory / 'server.csr'), '-subj', '/CN=valid.connection.invalid')
        (directory / 'extensions').write_text('subjectAltName=DNS:valid.connection.invalid,DNS:changed.connection.invalid\nextendedKeyUsage=serverAuth\n')
        run('openssl', 'x509', '-req', '-in', str(directory / 'server.csr'), '-CA', str(directory / 'ca.crt'), '-CAkey', str(directory / 'ca.key'), '-CAcreateserial', '-out', str(directory / 'server.crt'), '-days', '1', '-extfile', str(directory / 'extensions'))
        requests = []
        class Files(http.server.SimpleHTTPRequestHandler):
            def log_message(self, *_): pass
            def do_GET(self):
                requests.append({'path': self.path, 'host': self.headers.get('Host'), 'cookie': self.headers.get('Cookie'), 'auth': self.headers.get('Authorization')})
                super().do_GET()
        server = TRANSPORT.Server((TRANSPORT.PUBLIC, 443), functools.partial(Files, directory=str(webroot)))
        context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER); context.load_cert_chain(directory / 'server.crt', directory / 'server.key')
        server.socket = context.wrap_socket(server.socket, server_side=True)
        threading.Thread(target=server.serve_forever, daemon=True).start()
        dns = TRANSPORT.DNS()
        process = subprocess.Popen(['php', '-d', 'display_errors=stderr', str(SOURCE / 'tests/Integration/fixtures/site-connection-acceptance.php'), str(directory / 'ca.crt')], stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True)
        cases = []
        def call(op, **values):
            process.stdin.write(json.dumps({'op': op, **values}) + '\n'); process.stdin.flush()
            line = process.stdout.readline(); assert line, 'Owner fixture ended without a response'
            return json.loads(line)['value']
        def route(method='GET', path=OWNER, body=None):
            response = call('route', method=method, path=path, body=body or {})
            response['body'] = base64.b64decode(response.pop('body64'), validate=True)
            return response
        def current():
            response = route(); assert response['status'] == 200
            return response['body'].decode()
        def post(fields, status=303):
            response = route('POST', body=fields); assert response['status'] == status, 'Owner action status differs'
            if status == 303: assert response['headers']['Location'] == OWNER
        def install(html):
            match = re.search(r'href="(/services/10/connection/challenge/[a-f0-9]{32})"', html)
            assert match, 'Current attachment link must be present'
            response = route(path=match[1]); assert response['status'] == 200
            filename = re.search(r'filename="(sitecritter-connection-[a-f0-9]{32}\.txt)"', response['headers']['Content-Disposition'])[1]
            assert response['body'] not in html.encode(), 'Proof belongs only to the attachment'
            assert int(response['headers']['Content-Length']) == len(response['body'])
            (webroot / filename).write_bytes(response['body'])
            return match[1], filename, response['body']
        try:
            initial = call('state'); html = current(); assert requests == []
            post(Forms(html).action('prepare')); html = current(); old_url, filename, proof = install(html)
            fields = Forms(html).action('check'); post(fields)
            result = call('state'); assert result['workspace']['latest']['content']['state'] == 'passed'
            cert = ssl._ssl._test_decode_cert(str(directory / 'server.crt'))
            expiry = datetime.fromtimestamp(ssl.cert_time_to_seconds(cert['notAfter']), tz=timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ')
            assert result['workspace']['latest']['tlsExpiresAt'] == expiry
            html = current()
            assert f'datetime="{expiry}"' in html and 'Certificate presented at this check expires' in html
            assert 'BEGIN CERTIFICATE' not in html
            assert result['legacyHash'] == initial['legacyHash'] and not result['auditContainsProof']
            assert len(requests) == 1 and requests[-1]['path'] == '/' + filename
            cases.append('Real owner download is served at the saved hostname over verified pinned DNS and HTTPS443')
            before = len(requests); post(fields); assert len(requests) == before
            cases.append('Bound native POST replay returns its receipt without another DNS or HTTPS observation')
            call('advance', seconds=61); (webroot / filename).write_bytes(b'unapproved replacement')
            post(Forms(current()).action('check'))
            failed = call('state')['workspace']['latest']
            assert failed['dns']['state'] == failed['tls']['state'] == 'passed' and failed['content']['reason'] == 'challenge_mismatch'
            cases.append('Changed deployed bytes fail file verification while DNS and trusted HTTPS remain separate')
            call('advance', seconds=61); (webroot / filename).write_bytes(proof)
            post(Forms(current()).action('check')); assert call('state')['workspace']['latest']['content']['state'] == 'passed'
            cases.append('Explicit correction and recheck succeeds using the same unexpired file')
            old_fields = Forms(current()).action('check')
            reset = Forms(current()).action('reset'); reset['confirm_reset'] = '1'; post(reset)
            assert route(path=old_url)['status'] == 409
            before = len(requests); old_fields['request_key'] = 'f' * 32; post(old_fields, 409); assert len(requests) == before
            html = current(); new_url, new_filename, new_proof = install(html); assert new_proof != proof
            (webroot / filename).unlink(); call('advance', seconds=61)
            post(Forms(current()).action('check')); assert call('state')['workspace']['latest']['content']['state'] == 'passed'
            cases.append('Replacing the file fences stale action receipts and accepts only the newly downloaded proof')
            call('target'); before = len(requests); html = current()
            assert 'changed.connection.invalid' in html and 'Download verification file' not in html
            assert len(requests) == before
            call('advance', seconds=3601); assert route(path=new_url)['status'] in (409, 404)
            assert not call('state')['auditContainsProof']
            assert all(r['cookie'] is None and r['auth'] is None for r in requests)
            cases.append('Changed or expired target/file remains private and never triggers an automatic probe')
            print(json.dumps({'passed': len(cases), 'failed': 0, 'no_external_routes': True, 'real_owner_routes': True,
                'real_downloaded_file': True, 'real_os_dns': True, 'real_tls443': True, 'https_requests': len(requests),
                'no_customer_sites_contacted': True, 'cases': cases}, indent=2))
        finally:
            process.stdin.close(); process.wait(timeout=10)
            errors = process.stderr.read(); assert process.returncode == 0 and errors == '', 'Owner fixture must end cleanly'
            dns.close(); server.shutdown(); server.server_close()
            if not preconfigured: run('umount', '/etc/resolv.conf')

if __name__ == '__main__':
    if sys.argv[1:] == ['--inside']: inside()
    elif len(sys.argv) == 4 and sys.argv[1] == '--ci-namespace':
        TRANSPORT.assert_ci_namespace(*sys.argv[2:]); inside(preconfigured=True)
    else:
        result = subprocess.run(['unshare', '--user', '--map-root-user', '--net', '--mount', '--fork', sys.executable, str(Path(__file__).resolve()), '--inside'], capture_output=True, text=True, timeout=90)
        sys.stdout.write(result.stdout); sys.stderr.write(result.stderr); sys.exit(result.returncode)
