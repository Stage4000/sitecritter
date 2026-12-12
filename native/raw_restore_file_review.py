"""Verify the private native file component before considering a restore.

No path, filesystem, store, destination authorization, or execution entry.
A caller must independently authenticate the archive and expected source.
"""
import base64
from hashlib import sha256
from hmac import compare_digest
import json
import re

from raw_site_recovery_files import CaptureRefused, MAX_BYTES, MAX_DEPTH, MAX_ENTRIES, _id, _name


MAX_ARCHIVE_BYTES = 12 * 1024 * 1024
_SHA = re.compile(r'[a-f0-9]{64}')


class FileReviewRefused(RuntimeError):
    """Categorical reason only; never includes archive content or paths."""


def _unique(pairs):
    result = {}
    for name, value in pairs:
        if name in result:
            raise FileReviewRefused('raw_file_archive_duplicate_field')
        result[name] = value
    return result


def _pin(value):
    return type(value) is str and _SHA.fullmatch(value) is not None and value != '0' * 64


def review(raw, trusted_sha256, *, service_id, customer_id):
    """Return aggregate verification and a neutral content fingerprint, not permission."""
    if (type(raw) is not bytes or not 0 < len(raw) <= MAX_ARCHIVE_BYTES
            or not _pin(trusted_sha256) or not _id(service_id) or not _id(customer_id)
            or not compare_digest(sha256(raw).hexdigest(), trusted_sha256)):
        raise FileReviewRefused('raw_file_archive_unconfirmed')
    # Valid entry strings contain no raw structural delimiters. Bound
    # the number of decoded objects/tokens before asking JSON to allocate.
    if (raw.count(b'{') > MAX_ENTRIES + 1 or raw.count(b'[') != 1
            or max(raw.count(b':'), raw.count(b',')) > 5 * (MAX_ENTRIES + 1)):
        raise FileReviewRefused('raw_file_archive_invalid')
    try:
        archive = json.loads(raw.decode('ascii'), object_pairs_hook=_unique)
    except (ValueError, RecursionError):
        raise FileReviewRefused('raw_file_archive_invalid') from None
    if (type(archive) is not dict or set(archive) != {'version','scope','service_id','customer_id','entries'}
            or type(archive['version']) is not int or archive['version'] != 1
            or archive['scope'] != 'raw_site_public_files_only'
            or not _id(archive['service_id']) or archive['service_id'] != service_id
            or not _id(archive['customer_id']) or archive['customer_id'] != customer_id
            or type(archive['entries']) is not list or len(archive['entries']) > MAX_ENTRIES):
        raise FileReviewRefused('raw_file_archive_binding')

    names, directories, facts = set(), {''}, []
    total = files = 0
    for entry in archive['entries']:
        if type(entry) is not dict or type(entry.get('path')) is not str:
            raise FileReviewRefused('raw_file_entry_invalid')
        path, kind = entry['path'], entry.get('kind')
        if not 0 < len(path) <= 1024:
            raise FileReviewRefused('raw_file_entry_invalid')
        parts = path.split('/', MAX_DEPTH + 1)
        try:
            for component in parts:
                _name(component)
        except CaptureRefused:
            raise FileReviewRefused('raw_file_entry_invalid') from None
        parent = '/'.join(parts[:-1])
        folded = path.casefold()
        if (parent not in directories or folded in names
                or len(parts) > MAX_DEPTH + (kind == 'file')):
            raise FileReviewRefused('raw_file_entry_invalid')
        names.add(folded)
        if kind == 'directory' and set(entry) == {'path','kind'}:
            directories.add(path)
            facts.append([path, 'directory'])
            continue
        if (kind != 'file' or set(entry) != {'path','kind','bytes','sha256','contents_b64'}
                or type(entry['bytes']) is not int or not _pin(entry['sha256'])
                or type(entry['contents_b64']) is not str):
            raise FileReviewRefused('raw_file_entry_invalid')
        size, encoded, digest = entry['bytes'], entry['contents_b64'], entry['sha256']
        if not 0 <= size <= MAX_BYTES - total or len(encoded) != 4 * ((size + 2) // 3):
            raise FileReviewRefused('raw_file_content_unconfirmed')
        try:
            contents = base64.b64decode(encoded, validate=True)
        except ValueError:
            raise FileReviewRefused('raw_file_content_unconfirmed') from None
        if (len(contents) != size or not compare_digest(sha256(contents).hexdigest(), digest)
                or base64.b64encode(contents).decode('ascii') != encoded):
            raise FileReviewRefused('raw_file_content_unconfirmed')
        total += size
        files += 1
        facts.append([path, 'file', size, digest])

    canonical = json.dumps(['native-public-file-content-v1', sorted(facts)], separators=(',', ':'),
                           ensure_ascii=True).encode('ascii')
    return {'public_files_sha256': sha256(canonical).hexdigest(), 'source_bytes': total, 'file_count': files,
            'directory_count': len(directories) - 1, 'restore_authorized': False}
