#!/usr/bin/env python3
"""Acquire one catalog family from a pinned official source, for operator use only."""
import argparse
import hashlib
import io
import math
import os
import json
from pathlib import Path
import re
import tempfile
import subprocess
import urllib.error
import urllib.parse
import urllib.request

PIN = '4662aa00aa3cbe69de11428b65ead922c2ab9683'
LICENSES = {'ofl': ('OFL', 'OFL.txt'), 'apache': ('APACHE2', 'LICENSE.txt'), 'ufl': ('UFL', 'UFL.txt')}
# Exact OFL notices for families whose Google mirror omits the notice.
# Upstream repositories/revisions are bound by the family's pinned METADATA.pb.
NOTICE_SOURCES = {
    'kumar-one-outline': ('google/fonts', PIN, 'ofl/kumarone/OFL.txt', '1c8d1256b2e6e016a247c175cef111130fd5ccc2'),
    'm-plus-rounded-1c': ('coz-m/MPLUS_FONTS', 'eb604901d6f04b6f7f2a84b0378c58df84a9dba6', 'OFL.txt', 'b038fd111aff94bffc3fc21f239a556a84209a07'),
    'playwrite-nz-basic-guides': ('googlefonts/Playwrite', 'fbc8d9790feeba3a5d0c0b4ccdcf246d3c41526e', 'OFL.txt', '1efea058d1f0a4b42bfb660f2077256bc43d6079'),
    'tinos': ('googlefonts/tinos', '3b4482a99b80ea5fc75f187b1be3120a3f5905b3', 'OFL.txt', 'e91137c77e543b84502bc37822aadff61b2de4e8'),
}
UFL_ALTERNATE = {'ubuntu-sans', 'ubuntu-sans-mono'}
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


class GitSnapshot:
    """Read a fully fetched operator-owned mirror, with no checkout or network."""

    def __init__(self, repository):
        self.repository = repository.resolve(strict=True)
        if not self.repository.is_dir() or self.git('rev-parse', '--verify', f'{PIN}^{{commit}}').strip() != PIN.encode():
            raise ValueError('Local mirror does not contain the exact pinned Google Fonts commit')

    def git(self, *args, stdin=None):
        env = {key: value for key, value in os.environ.items() if not key.startswith('GIT_')}
        env.update(GIT_CONFIG_NOSYSTEM='1', GIT_CONFIG_GLOBAL=os.devnull, GIT_NO_REPLACE_OBJECTS='1',
                   GIT_NO_LAZY_FETCH='1', GIT_ALLOW_PROTOCOL='')
        result = subprocess.run(['git', '-C', self.repository, *args], env=env, input=stdin, capture_output=True, timeout=20)
        if result.returncode:
            raise ValueError('Pinned Git object is unavailable from the local mirror')
        return result.stdout

    def entries(self, directory):
        # The slash selects the directory contents; no recursion or checkout.
        packed = self.git('ls-tree', '-z', PIN, '--', directory + '/')
        entries = {}
        prefix = directory + '/'
        for record in packed.split(b'\0'):
            if not record:
                continue
            header, path = record.split(b'\t', 1)
            mode, kind, sha = header.decode('ascii').split()
            # Git may mark a notice executable. Read its pinned bytes as data;
            # still refuse symlinks, submodules, or any other object type.
            if mode not in ('100644', '100755') or kind != 'blob':
                continue
            decoded = path.decode('utf-8')
            if not decoded.startswith(prefix):
                raise ValueError('Unexpected path in local Git tree')
            name = decoded[len(prefix):]
            if '/' in name or (not name.endswith('.ttf') and name not in ('METADATA.pb','OFL.txt','LICENSE.txt','LICENCE.txt','UFL.txt')):
                continue
            if not re.fullmatch(r'[0-9a-f]{40}', sha):
                raise ValueError('Invalid pinned Git blob identifier')
            entries[name] = {'type': 'file', 'name': name, 'path': decoded, 'sha': sha}
        if not entries:
            return entries
        sizes = self.git('cat-file', '--batch-check=%(objectname) %(objecttype) %(objectsize)',
                         stdin=''.join(entry['sha'] + '\n' for entry in entries.values()).encode()).splitlines()
        if len(sizes) != len(entries):
            raise ValueError('Required pinned font object is missing from the local mirror')
        for entry, check in zip(entries.values(), sizes, strict=True):
            fields = check.decode('ascii').split()
            if len(fields) != 3 or fields[:2] != [entry['sha'], 'blob'] or not fields[2].isdecimal():
                raise ValueError('Required pinned font object is missing from the local mirror')
            entry['size'] = int(fields[2])
        return entries

    def blob(self, sha):
        if not re.fullmatch(r'[0-9a-f]{40}', sha):
            raise ValueError('Invalid pinned Git blob identifier')
        return self.git('cat-file', 'blob', sha)


def list_family(slug, family, snapshot=None):
    key = slug.replace('-', '')
    for folder, (license_id, license_name) in LICENSES.items():
        directory = f'{folder}/{key}'
        if snapshot is not None:
            entries = snapshot.entries(directory)
        else:
            try:
                entries = json.loads(read(f'https://api.github.com/repos/google/fonts/contents/{directory}?ref={PIN}', 1024 * 1024))
            except urllib.error.HTTPError as err:
                if err.code == 404:
                    continue
                raise
            entries = {entry['name']: entry for entry in entries if entry['type'] == 'file'}
        if 'METADATA.pb' not in entries:
            continue
        metadata = source_file(directory, entries['METADATA.pb'], 256 * 1024, snapshot).decode()
        if not re.search(r'^name:\s*"' + re.escape(family) + r'"\s*$', metadata, re.MULTILINE):
            continue
        if not re.search(r'^license:\s*"' + license_id + r'"\s*$', metadata, re.MULTILINE):
            raise ValueError('Upstream family license does not match the allowed directory')
        if folder == 'ufl' and slug in UFL_ALTERNATE and 'LICENCE.txt' in entries:
            license_name = 'LICENCE.txt'
        if license_name not in entries and not (folder == 'ofl' and slug in NOTICE_SOURCES):
            raise ValueError('Upstream license notice is missing')
        return directory, license_name, entries
    raise ValueError('No pinned, licensed upstream directory matched this catalog family')


def source_file(directory, entry, limit, snapshot=None):
    name = entry['name']
    if not re.fullmatch(r'[A-Za-z0-9_.\[\],-]+', name) or name in ('.', '..'):
        raise ValueError('Invalid upstream filename')
    if entry['path'] != f'{directory}/{name}' or not 0 < entry['size'] <= limit:
        raise ValueError('Invalid upstream file path or size')
    path = urllib.parse.quote(entry['path'], safe='/')
    data = snapshot.blob(entry['sha']) if snapshot is not None else read(
        f'https://raw.githubusercontent.com/google/fonts/{PIN}/{path}', limit)
    blob = git_blob(data)
    if len(data) != entry['size'] or blob != entry['sha']:
        raise ValueError('Pinned upstream blob did not match its size and Git hash')
    return data


def git_blob(data):
    return hashlib.sha1(f'blob {len(data)}\0'.encode() + data).hexdigest()


def source_notice(slug, directory, license_name, entries, snapshot=None):
    if license_name in entries:
        return source_file(directory, entries[license_name], 256 * 1024, snapshot), f'google/fonts/{PIN}/{directory}/{license_name}'
    repository, commit, path, expected_blob = NOTICE_SOURCES[slug]
    if snapshot is not None:
        if repository != 'google/fonts' or commit != PIN:
            raise ValueError('This license notice requires the documented upstream repository; stage this family separately')
        notice_dir, _, name = path.rpartition('/')
        entry = snapshot.entries(notice_dir).get(name)
        if entry is None:
            raise ValueError('Pinned exceptional font license notice is missing')
        data = source_file(notice_dir, entry, 256 * 1024, snapshot)
    else:
        data = read(f'https://raw.githubusercontent.com/{repository}/{commit}/{path}', 256 * 1024)
    if git_blob(data) != expected_blob or b'SIL OPEN FONT LICENSE' not in data.upper():
        raise ValueError('Pinned exceptional OFL notice did not pass validation')
    return data, f'{repository}/{commit}/{path}'


def encode_woff2(data):
    try:
        import brotli
        import fontTools
        from fontTools.ttLib import TTFont
    except ImportError as err:
        raise ValueError('WOFF2 requires pinned FontTools and Brotli in an isolated environment') from err
    if fontTools.__version__ != '4.62.1' or brotli.__version__ != '1.2.0':
        raise ValueError('Unexpected FontTools or Brotli version')
    with TTFont(io.BytesIO(data), recalcTimestamp=False) as original:
        css_style = 'italic' if (original['OS/2'].fsSelection & 1) else 'normal'
        axes = {axis.axisTag: [axis.minValue, axis.defaultValue, axis.maxValue]
                for axis in original['fvar'].axes} if 'fvar' in original else {}
        min_weight, default_weight, max_weight = axes.get('wght', [original['OS/2'].usWeightClass] * 3)
        if not all(math.isfinite(w) for w in (min_weight, default_weight, max_weight)) or not 1 <= min_weight <= default_weight <= max_weight <= 1000:
            raise ValueError('Unsupported CSS weight range')
        # WOFF2 §5 requires dropping the input's SFNT signature, which the
        # lossless container transformation invalidates. No other table loss
        # is permitted; the original source blob is still verified separately.
        expected_tables = set(original.keys()) - {'DSIG'}
        original.flavor = 'woff2'
        out = io.BytesIO()
        original.save(out)
        encoded = out.getvalue()
        with TTFont(io.BytesIO(encoded), recalcTimestamp=False) as check:
            if (expected_tables != set(check.keys())
                    or original.getGlyphOrder() != check.getGlyphOrder()
                    or original.getBestCmap() != check.getBestCmap()):
                raise ValueError('WOFF2 conversion changed the font inventory')
            before, after = original.getGlyphSet(), check.getGlyphSet()
            from fontTools.pens.recordingPen import RecordingPen
            # Compare every default glyph program and its horizontal metrics.
            for glyph in original.getGlyphOrder():
                old, new = RecordingPen(), RecordingPen()
                before[glyph].draw(old)
                after[glyph].draw(new)
                if old.value != new.value or before[glyph].width != after[glyph].width:
                    raise ValueError('WOFF2 conversion changed a glyph outline or advance')
    return encoded, {'css_style': css_style, 'weight_min': min_weight, 'weight_max': max_weight, 'axes': axes}


def install(slug, output, woff2=False, snapshot=None):
    catalog = json.loads(CATALOG.read_bytes())['families']
    if not re.fullmatch(r'[a-z0-9]+(?:-[a-z0-9]+)*', slug) or slug not in catalog:
        raise ValueError('Choose an exact stable family ID from the local catalog')
    family = catalog[slug][0]
    directory, license_name, entries = list_family(slug, family, snapshot)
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
        notice, notice_source = source_notice(slug, directory, license_name, entries, snapshot)
        (pack / license_name).write_bytes(notice)
        assets = []
        for name in faces:
            data = source_file(directory, entries[name], MAX_FACE, snapshot)
            if data[:4] != b'\x00\x01\x00\x00':
                raise ValueError('Unexpected TrueType font header')
            source_sha = hashlib.sha256(data).hexdigest()
            descriptor = {}
            if woff2:
                data, descriptor = encode_woff2(data)
            sha = hashlib.sha256(data).hexdigest()
            extension = 'woff2' if woff2 else 'ttf'
            local = f'{sha}.{extension}'
            (pack / local).write_bytes(data)
            assets.append({'upstream_name': name, 'source_sha256': source_sha, 'file': local, 'format': extension,
                           'sha256': sha, 'bytes': len(data), **descriptor})
        manifest = {'version': 2, 'family_id': slug, 'family_name': family, 'source_commit': PIN,
                    'source_directory': directory, 'license': license_name, 'license_source': notice_source,
                    'license_sha256': hashlib.sha256(notice).hexdigest(), 'faces': assets,
                    'transform': {'format': 'woff2', 'fonttools': '4.62.1', 'brotli': '1.2.0', 'subset': False}
                    if woff2 else None}
        (pack / 'manifest.json').write_text(json.dumps(manifest, indent=2) + '\n', encoding='utf-8')
        pack.rename(target)
    return target


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('family_id')
    parser.add_argument('output', type=Path, help='Operator-controlled staging directory, not a public document root')
    parser.add_argument('--woff2', action='store_true', help='Optionally compress the full font with pinned dependencies')
    args = parser.parse_args()
    try:
        print(install(args.family_id, args.output, args.woff2))
    except (ValueError, KeyError, OSError) as err:
        parser.exit(1, f'Font acquisition failed: {err}\n')


if __name__ == '__main__':
    main()
