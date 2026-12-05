#!/usr/bin/env python3
"""Acquire one catalog family from a pinned official source, for operator use only."""
import argparse
import hashlib
import json
from pathlib import Path
import re
import tempfile
import urllib.error
import urllib.parse
import urllib.request

PIN = '4662aa00aa3cbe69de11428b65ead922c2ab9683'
LICENSES = {'ofl': 'OFL.txt', 'apache': 'LICENSE.txt', 'ufl': 'UFL.txt'}
ROOT = Path(__file__).resolve().parent.parent
CATALOG = ROOT / 'public/assets/builder-google-fonts.json'
MAX_FACE = 32 * 1024 * 1024
MAX_FAMILY = 128 * 1024 * 1024


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


OPENER = urllib.request.build_opener(NoRedirect())


def read(url, limit):
    with OPENER.open(urllib.request.Request(url, headers={'User-Agent': 'SiteCritter-font-acquisition'}), timeout=30) as response:
        data = response.read(limit + 1)
    if not data or len(data) > limit:
        raise ValueError('Empty or oversized upstream response')
    return data


def list_family(slug, family):
    key = slug.replace('-', '')
    for folder, license_name in LICENSES.items():
        directory = f'{folder}/{key}'
        try:
            entries = json.loads(read(f'https://api.github.com/repos/google/fonts/contents/{directory}?ref={PIN}', 1024 * 1024))
        except urllib.error.HTTPError as err:
            if err.code == 404:
                continue
            raise
        entries = {entry['name']: entry for entry in entries if entry['type'] == 'file'}
        if 'METADATA.pb' not in entries:
            continue
        metadata = source_file(directory, entries['METADATA.pb'], 256 * 1024).decode()
        if not re.search(r'^name:\s*"' + re.escape(family) + r'"\s*$', metadata, re.MULTILINE):
            continue
        if not re.search(r'^license:\s*"' + folder.upper() + r'"\s*$', metadata, re.MULTILINE):
            raise ValueError('Upstream family license does not match the allowed directory')
        if license_name not in entries:
            raise ValueError('Upstream license notice is missing')
        return directory, license_name, entries
    raise ValueError('No pinned, licensed upstream directory matched this catalog family')


def source_file(directory, entry, limit):
    name = entry['name']
    if not re.fullmatch(r'[A-Za-z0-9_.\[\],-]+', name) or name in ('.', '..'):
        raise ValueError('Invalid upstream filename')
    if entry['path'] != f'{directory}/{name}' or not 0 < entry['size'] <= limit:
        raise ValueError('Invalid upstream file path or size')
    path = urllib.parse.quote(entry['path'], safe='/')
    data = read(f'https://raw.githubusercontent.com/google/fonts/{PIN}/{path}', limit)
    blob = hashlib.sha1(f'blob {len(data)}\0'.encode() + data).hexdigest()
    if len(data) != entry['size'] or blob != entry['sha']:
        raise ValueError('Pinned upstream blob did not match its size and Git hash')
    return data


def install(slug, output):
    catalog = json.loads(CATALOG.read_bytes())['families']
    if not re.fullmatch(r'[a-z0-9]+(?:-[a-z0-9]+)*', slug) or slug not in catalog:
        raise ValueError('Choose an exact stable family ID from the local catalog')
    family = catalog[slug][0]
    directory, license_name, entries = list_family(slug, family)
    faces = sorted(name for name in entries if name.endswith('.ttf'))
    if not faces or len(faces) > 128 or sum(entries[name]['size'] for name in faces) > MAX_FAMILY:
        raise ValueError('Missing or oversized font family')
    output.mkdir(parents=True, exist_ok=True)
    target = output / slug
    if target.exists() or target.is_symlink():
        raise ValueError('Refusing to replace an existing font family')
    with tempfile.TemporaryDirectory(prefix='.font-', dir=output) as temp:
        pack = Path(temp) / slug
        pack.mkdir()
        notice = source_file(directory, entries[license_name], 256 * 1024)
        (pack / license_name).write_bytes(notice)
        assets = []
        for name in faces:
            data = source_file(directory, entries[name], MAX_FACE)
            if data[:4] != b'\x00\x01\x00\x00':
                raise ValueError('Unexpected TrueType font header')
            sha = hashlib.sha256(data).hexdigest()
            local = f'{sha}.ttf'
            (pack / local).write_bytes(data)
            assets.append({'upstream_name': name, 'file': local, 'sha256': sha, 'bytes': len(data)})
        manifest = {'family_id': slug, 'family_name': family, 'source_commit': PIN, 'source_directory': directory,
                    'license': license_name, 'license_sha256': hashlib.sha256(notice).hexdigest(), 'faces': assets}
        (pack / 'manifest.json').write_text(json.dumps(manifest, indent=2) + '\n', encoding='utf-8')
        pack.rename(target)
    return target


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('family_id')
    parser.add_argument('output', type=Path, help='Operator-controlled staging directory, not a public document root')
    args = parser.parse_args()
    try:
        print(install(args.family_id, args.output))
    except (ValueError, KeyError, OSError) as err:
        parser.exit(1, f'Font acquisition failed: {err}\n')


if __name__ == '__main__':
    main()
