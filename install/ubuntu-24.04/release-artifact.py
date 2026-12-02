#!/usr/bin/env python3
"""Credential-free local release packaging, proof verification and safe extraction.

No network, key creation or installer execution. Git is required only to pack.
The verifier must itself come from trusted reviewed source, never from an
unverified archive. Limits deliberately bound memory, expansion and file count.
"""
import argparse
import base64
from contextlib import contextmanager
import gzip
import hashlib
import io
import json
import os
from pathlib import Path
import re
import shutil
import stat
import subprocess
import tarfile
import tempfile
import zlib

HEX40 = re.compile(r'[a-f0-9]{40}\Z')
HEX64 = re.compile(r'[a-f0-9]{64}\Z')
MANIFEST = 'sitecritter-release.json'
MAX_ARCHIVE = 64 * 1024 * 1024
MAX_TOTAL = 128 * 1024 * 1024
MAX_FILE = 16 * 1024 * 1024
MAX_PROOF = 8 * 1024 * 1024
MAX_FILES = 20000
ROOT_FILES = {'.env.example', 'README.md'}
ROOT_DIRS = {'bin', 'bootstrap', 'config', 'docs', 'install', 'migrations', 'public', 'src', 'views'}
REQUIRED = {'bin/seed-catalog.php', 'bin/install-initial-admin.php', 'src/Installer/InitialAdmin.php', 'src/Installer/InitialCatalog.php', 'bin/install-render.php', 'bin/migrate.php', 'bin/install-healthcheck.php', 'bootstrap/app.php', 'public/index.php', 'install/ubuntu-24.04/bootstrap.sh', 'install/ubuntu-24.04/release-artifact.py'}


def require(condition, message):
    if not condition:
        raise ValueError(message)


def object_hash(kind, data):
    return hashlib.sha1(kind.encode() + b' ' + str(len(data)).encode() + b'\0' + data).hexdigest()


def safe_path(name):
    require(isinstance(name, str) and 0 < len(name) <= 240 and re.fullmatch(r'[A-Za-z0-9_./-]+', name), 'Unexpected release path')
    require(all(part not in {'', '.', '..'} and not part.startswith('-') for part in name.split('/')), 'Unexpected release path')
    return name


def included(name):
    parts = name.split('/')
    lower = [part.lower() for part in parts]
    if not (name in ROOT_FILES or len(parts) > 1 and parts[0] in ROOT_DIRS):
        return False
    if name == '.env.example':
        return True
    if any(part in {'storage', 'uploads', 'backups', 'secrets', 'credentials', 'sessions', 'cache', '.git', '__pycache__'} or part.startswith('.env') for part in lower):
        return False
    if any(part.rsplit('.', 1)[0] in {'secrets', 'credentials'} for part in lower):
        return False
    return not name.lower().endswith(('.key', '.pem', '.p12', '.pfx', '.sqlite', '.sqlite3', '.db', '.log', '.tar', '.gz', '.zip', '.pyc'))


def decode(encoded):
    require(isinstance(encoded, str) and len(encoded) <= MAX_PROOF, 'Invalid Git proof')
    return base64.b64decode(encoded, validate=True)


def proof_files(proof, commit):
    require(isinstance(proof, dict) and set(proof) == {'format', 'commit', 'commit_object', 'trees'} and type(proof['format']) is int and proof['format'] == 1 and proof['commit'] == commit, 'Release manifest identity mismatch')
    raw_commit = decode(proof['commit_object'])
    require(len(raw_commit) <= 262144 and object_hash('commit', raw_commit) == commit, 'Git commit proof mismatch')
    first = raw_commit.split(b'\n', 1)[0]
    require(re.fullmatch(b'tree [a-f0-9]{40}', first), 'Invalid Git commit tree')
    trees = proof['trees']
    require(isinstance(trees, dict) and 0 < len(trees) <= MAX_FILES, 'Invalid Git tree proof')
    files, seen_trees, names = {}, set(), set()

    def visit(sha, prefix='', depth=0):
        require(depth <= 32 and sha in trees, 'Incomplete Git tree proof')
        raw = decode(trees[sha])
        require(object_hash('tree', raw) == sha, 'Git tree proof mismatch')
        seen_trees.add(sha)
        offset, siblings = 0, set()
        while offset < len(raw):
            end = raw.find(b'\0', offset)
            require(end >= 0 and end + 21 <= len(raw), 'Invalid Git tree entry')
            header = raw[offset:end].split(b' ', 1)
            require(len(header) == 2 and header[0] in {b'40000', b'100644', b'100755'}, 'Git links or special entries are forbidden')
            name = header[1].decode('ascii')
            require('/' not in name and name not in siblings, 'Duplicate Git tree entry')
            siblings.add(name)
            path = safe_path(prefix + name)
            require(path.lower() not in names and len(names) < MAX_FILES, 'Colliding or excessive Git paths')
            names.add(path.lower())
            child = raw[end + 1:end + 21].hex()
            offset = end + 21
            if header[0] == b'40000':
                visit(child, path + '/', depth + 1)
            elif included(path):
                files[path] = child
    visit(first[5:].decode())
    require(seen_trees == set(trees), 'Unexpected Git tree proof objects')
    require(REQUIRED <= set(files), 'Release is incomplete')
    return files


def git_object(repository, kind, sha):
    env = {**os.environ, 'GIT_NO_REPLACE_OBJECTS': '1', 'GIT_NO_LAZY_FETCH': '1', 'GIT_ALLOW_PROTOCOL': '', 'GIT_TERMINAL_PROMPT': '0'}
    result = subprocess.run(['git', '-C', str(repository), 'cat-file', kind, sha], env=env, capture_output=True, check=True)
    require(object_hash(kind, result.stdout) == sha, 'Source Git object identity mismatch')
    return result.stdout


def make_proof(repository, commit):
    raw = git_object(repository, 'commit', commit)
    root = raw.split(b'\n', 1)[0]
    require(re.fullmatch(b'tree [a-f0-9]{40}', root), 'Invalid source commit')
    trees = {}

    def collect(sha, depth=0):
        require(depth <= 32 and len(trees) < MAX_FILES, 'Source tree limit exceeded')
        if sha in trees:
            return
        data = git_object(repository, 'tree', sha)
        trees[sha] = base64.b64encode(data).decode()
        offset = 0
        while offset < len(data):
            end = data.index(b'\0', offset)
            if data[offset:end].startswith(b'40000 '):
                collect(data[end + 1:end + 21].hex(), depth + 1)
            offset = end + 21
    collect(root[5:].decode())
    return {'format': 1, 'commit': commit, 'commit_object': base64.b64encode(raw).decode(), 'trees': trees}


def regular_open(path):
    # Python 3.12 reports resolution loops as RuntimeError rather than OSError.
    try:
        canonical = Path(path).is_absolute() and str(Path(path).resolve()) == str(Path(path))
    except RuntimeError:
        raise ValueError('Archive path must be absolute and canonical') from None
    require(canonical, 'Archive path must be absolute and canonical')
    fd = os.open(path, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
    try:
        require(stat.S_ISREG(os.fstat(fd).st_mode), 'Archive must be a regular local file')
        return os.fdopen(fd, 'rb')
    except BaseException:
        os.close(fd)
        raise


def pack(repository, commit, output):
    require(HEX40.fullmatch(commit), 'A lowercase immutable 40-character commit is required')
    proof = make_proof(repository, commit)
    files = proof_files(proof, commit)
    manifest = json.dumps(proof, sort_keys=True, separators=(',', ':')).encode()
    require(len(manifest) <= MAX_PROOF, 'Release proof is too large')
    output = Path(output).absolute()
    require(output.parent.resolve() == output.parent, 'Output parent must be canonical')
    require(not os.path.lexists(output), 'Output already exists')
    fd, temporary = tempfile.mkstemp(prefix='.release-', dir=output.parent)
    try:
        total = len(manifest)
        with os.fdopen(fd, 'wb') as stream, gzip.GzipFile(filename='', mode='wb', fileobj=stream, mtime=0, compresslevel=9) as compressed, tarfile.open(fileobj=compressed, mode='w|', format=tarfile.USTAR_FORMAT) as archive:
            def add(name, data):
                entry = tarfile.TarInfo(name)
                entry.size, entry.mode, entry.mtime = len(data), 0o644, 0
                archive.addfile(entry, io.BytesIO(data))
            add(MANIFEST, manifest)
            for name, sha in sorted(files.items()):
                data = git_object(repository, 'blob', sha)
                total += len(data)
                require(len(data) <= MAX_FILE and total <= MAX_TOTAL, 'Release size limit exceeded')
                add('sitecritter/' + name, data)
        require(os.path.getsize(temporary) <= MAX_ARCHIVE, 'Compressed release size limit exceeded')
        # No overwrite, including an output created concurrently or a symlink.
        with regular_open(temporary) as stream:
            digest = hashlib.sha256(stream.read()).hexdigest()
        os.link(temporary, output)
        return digest
    finally:
        os.unlink(temporary)


def unique_object(pairs):
    result = {}
    for key, value in pairs:
        require(key not in result, 'Duplicate release manifest key')
        result[key] = value
    return result


@contextmanager
def tar_stream(stream):
    # Exactly one gzip member, bounded before parsing any tar metadata. Reject
    # hidden concatenated members and expansion made only of archive padding.
    decoder = zlib.decompressobj(16 + zlib.MAX_WBITS)
    expanded = 0
    limit = MAX_TOTAL + MAX_FILES * 1024 + 10240
    with tempfile.TemporaryFile() as output:
        while True:
            chunk = stream.read(65536)
            if not chunk:
                break
            data = decoder.decompress(chunk, limit - expanded + 1)
            expanded += len(data)
            require(expanded <= limit and not decoder.unconsumed_tail and not decoder.unused_data, 'Invalid or excessive gzip release data')
            output.write(data)
        require(decoder.eof, 'Truncated gzip release data')
        output.seek(0)
        yield output


def verified_files(stream, commit):
    files, proof, total, seen = {}, None, 0, set()
    # Parse only canonical regular-file USTAR entries. Never use extractall or
    # tarfile's extension/link/sparse handling on an operator-supplied archive.
    with tar_stream(stream) as archive:
        while True:
            block = archive.read(512)
            require(len(block) == 512, 'Truncated release archive')
            if block == bytes(512):
                require(archive.read(512) == bytes(512), 'Invalid archive terminator')
                tail = archive.read(10241)
                require(len(tail) <= 10240 and not any(tail), 'Unexpected trailing archive data')
                break
            entry = tarfile.TarInfo.frombuf(block, 'utf-8', 'strict')
            require(len(seen) < MAX_FILES and entry.name not in seen, 'Duplicate or excessive archive entries')
            seen.add(entry.name)
            require(entry.type == tarfile.REGTYPE and 0 <= entry.size <= (MAX_PROOF if entry.name == MANIFEST else MAX_FILE), 'Unexpected archive entry type or size')
            canonical = tarfile.TarInfo(entry.name)
            canonical.size, canonical.mode, canonical.mtime = entry.size, 0o644, 0
            require(block == canonical.tobuf(format=tarfile.USTAR_FORMAT), 'Unexpected archive metadata')
            require(entry.name == MANIFEST or entry.name.startswith('sitecritter/'), 'Unexpected archive root')
            if entry.name != MANIFEST:
                safe_path(entry.name[len('sitecritter/'):])
            total += entry.size
            require(total <= MAX_TOTAL, 'Expanded release size limit exceeded')
            data = archive.read(entry.size)
            require(len(data) == entry.size, 'Truncated archive entry')
            padding = archive.read((-entry.size) % 512)
            require(len(padding) == (-entry.size) % 512 and not any(padding), 'Invalid archive padding')
            if entry.name == MANIFEST:
                proof = json.loads(data, object_pairs_hook=unique_object)
            else:
                files[entry.name[len('sitecritter/'):]] = data
    require(proof is not None, 'Missing release manifest')
    expected = proof_files(proof, commit)
    require(set(expected) == set(files), 'Release payload paths do not match source policy')
    for name, data in files.items():
        require(object_hash('blob', data) == expected[name], 'Release file does not match the immutable source')
    return files


def verified_payload(archive, commit, digest):
    """Return proven source bytes without installing or executing the payload."""
    require(HEX40.fullmatch(commit) and HEX64.fullmatch(digest), 'Expected immutable commit and SHA-256 are required')
    # Take one bounded private snapshot: hash and inspect/extract the same bytes,
    # even if the operator's original file is concurrently changed or replaced.
    with regular_open(archive) as source, tempfile.TemporaryFile() as snapshot:
        total, sha = 0, hashlib.sha256()
        while True:
            chunk = source.read(1024 * 1024)
            if not chunk:
                break
            total += len(chunk)
            require(total <= MAX_ARCHIVE, 'Compressed release size limit exceeded')
            sha.update(chunk)
            snapshot.write(chunk)
        require(sha.hexdigest() == digest, 'Archive SHA-256 mismatch')
        snapshot.seek(0)
        return verified_files(snapshot, commit)


def verify(archive, commit, digest, destination=None, check_installer_scripts=False, check_quickstart=False, check_quickstart26=False):
    files = verified_payload(archive, commit, digest)
    if check_installer_scripts:
        directory = Path(__file__).absolute().parent
        for name in ['bootstrap.sh', 'release-artifact.py']:
            with regular_open(directory / name) as script:
                require(script.read(MAX_FILE + 1) == files['install/ubuntu-24.04/' + name], 'Installer scripts do not match the chosen source commit')
    if check_quickstart:
        directory = Path(__file__).absolute().parent
        required = ['install/ubuntu-24.04/quickstart.sh', 'bin/install-initial-admin.php',
                    'src/Installer/InitialAdmin.php', 'src/Installer/InstallerConfig.php',
                    'src/Installer/InstallerRenderer.php']
        require(all(name in files for name in required), 'Release lacks secure quickstart components')
        with regular_open(directory / 'quickstart.sh') as script:
            require(script.read(MAX_FILE + 1) == files['install/ubuntu-24.04/quickstart.sh'],
                    'Quickstart script does not match the chosen source commit')
    if check_quickstart26:
        require(check_installer_scripts and check_quickstart, 'Companion verification requires core checks')
        name = 'install/ubuntu-26.04/quickstart.sh'
        require(name in files, 'Release lacks Ubuntu26 companion')
        companion = Path(__file__).absolute().parent.parent / 'ubuntu-26.04' / 'quickstart.sh'
        with regular_open(companion) as script:
            require(script.read(MAX_FILE + 1) == files[name], 'Ubuntu26 companion differs from chosen commit')
    if destination is not None:
        target = Path(destination)
        require(target.is_absolute() and str(target.parent.resolve()) == str(target.parent), 'Extraction parent must be canonical')
        parent = target.parent.stat()
        require(parent.st_uid == os.geteuid() and parent.st_mode & 0o022 == 0, 'Extraction parent must be owned and protected by the caller')
        require(not os.path.lexists(target), 'Extraction destination already exists')
        staging = Path(tempfile.mkdtemp(prefix='.verified-release-', dir=target.parent))
        try:
            for name, data in files.items():
                output = staging / name
                output.parent.mkdir(parents=True, exist_ok=True)
                with output.open('xb') as stream:
                    stream.write(data)
                output.chmod(0o644)
            # Caller owns/protects the parent; refuse an existing destination.
            require(not os.path.lexists(target), 'Extraction destination already exists')
            os.rename(staging, target)
        finally:
            if staging.exists():
                shutil.rmtree(staging)
    return len(files)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    commands = parser.add_subparsers(dest='command', required=True)
    package = commands.add_parser('pack')
    package.add_argument('--repository', required=True)
    package.add_argument('--commit', required=True)
    package.add_argument('--output', required=True)
    for command in ['verify', 'extract']:
        check = commands.add_parser(command)
        check.add_argument('--archive', required=True)
        check.add_argument('--commit', required=True)
        check.add_argument('--sha256', required=True)
        check.add_argument('--check-installer-scripts', action='store_true')
        check.add_argument('--check-quickstart', action='store_true')
        check.add_argument('--check-quickstart26', action='store_true')
        if command == 'extract':
            check.add_argument('--destination', required=True)
    args = parser.parse_args()
    try:
        require(HEX40.fullmatch(args.commit), 'A lowercase immutable 40-character commit is required')
        if args.command == 'pack':
            digest = pack(args.repository, args.commit, args.output)
            print(json.dumps({'commit': args.commit, 'sha256': digest}))
        else:
            count = verify(args.archive, args.commit, args.sha256, getattr(args, 'destination', None), args.check_installer_scripts, args.check_quickstart, args.check_quickstart26)
            print(json.dumps({'commit': args.commit, 'sha256': args.sha256, 'files': count, 'verified': True}))
    except (OSError, ValueError, TypeError, KeyError, UnicodeError, RecursionError, EOFError, zlib.error, tarfile.TarError, subprocess.SubprocessError):
        parser.exit(1, 'Release artifact rejected; inspect the reviewed source, expected identities and local files. No installation was executed.\n')


if __name__ == '__main__':
    main()
