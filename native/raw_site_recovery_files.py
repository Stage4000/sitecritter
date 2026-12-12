"""Bounded private file capture for a future raw hosting recovery worker.

This captures files only from a caller-held, already authorized and quiesced
tenant public-directory descriptor. It has no pathname entry point, backend
authority, SQL, restore, publication, or public download integration.
"""
import base64
import hashlib
import json
import os
import re
import stat


MAX_ENTRIES = 1024
MAX_BYTES = 8 * 1024 * 1024
MAX_DEPTH = 16
MAX_INVENTORY_BYTES = 64 * 1024 * 1024
_NAME = re.compile('[A-Za-z0-9_][A-Za-z0-9_. -]{0,95}')
_RESERVED = re.compile(r'(?:CON|PRN|AUX|NUL|COM[0-9]|LPT[0-9])(?:\..*|)', re.I)
_DIR_FLAGS = os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW | os.O_CLOEXEC
_FILE_FLAGS = os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK | os.O_CLOEXEC


class CaptureRefused(RuntimeError):
    """Does not disclose tenant filenames, filesystem paths or bytes."""


def _id(value):
    return type(value) is int and 0 < value <= 2**31 - 2


def _identity(info):
    return (info.st_dev, info.st_ino, info.st_mode, info.st_uid, info.st_gid,
            info.st_nlink, info.st_size, info.st_ctime_ns, info.st_mtime_ns)


def _owned(info, device, uid, gid):
    if (info.st_dev != device or info.st_uid != uid or info.st_gid != gid
            or info.st_mode & 0o7022):
        raise CaptureRefused('foreign_or_unsafe_entry')
    if stat.S_ISDIR(info.st_mode):
        return 'directory'
    if stat.S_ISREG(info.st_mode) and info.st_nlink == 1:
        return 'file'
    raise CaptureRefused('unsafe_entry_type')


def _name(value):
    if (_NAME.fullmatch(value) is None or value.endswith((' ', '.'))
            or _RESERVED.fullmatch(value)):
        raise CaptureRefused('unsupported_filename')


def _read_exact(fd, size):
    actual = bytearray()
    while len(actual) <= size:
        part = os.read(fd, min(65536, size+1-len(actual)))
        if not part:
            break
        actual.extend(part)
    if len(actual) != size:
        raise CaptureRefused('source_changed')
    return bytes(actual)


class _Walk:
    def __init__(self, device, uid, gid, capture, *, measure_only=False):
        self.device, self.uid, self.gid, self.capture = device, uid, gid, capture
        self.measure_only = measure_only
        self.max_bytes = MAX_INVENTORY_BYTES if measure_only else MAX_BYTES
        self.count, self.size, self.depth = 0, 0, 0
        self.observed, self.entries = [], []

    def scan(self, fd, path='', depth=0):
        before = _identity(os.fstat(fd))
        if depth > MAX_DEPTH:
            raise CaptureRefused('capture_limit')
        self.depth = max(self.depth, depth)
        names = []
        with os.scandir(fd) as listing:
            for item in listing:
                _name(item.name)
                self.count += 1
                if self.count > MAX_ENTRIES:
                    raise CaptureRefused('capture_limit')
                names.append(item.name)
        if len({name.casefold() for name in names}) != len(names):
            raise CaptureRefused('ambiguous_filename')
        for name in sorted(names):
            prefix = path+'/'+name if path else name
            if len(prefix) > 1024:
                raise CaptureRefused('capture_limit')
            info = os.stat(name, dir_fd=fd, follow_symlinks=False)
            kind = _owned(info, self.device, self.uid, self.gid)
            expected = _identity(info)
            child = os.open(name, _DIR_FLAGS if kind == 'directory' else _FILE_FLAGS, dir_fd=fd)
            try:
                if _identity(os.fstat(child)) != expected:
                    raise CaptureRefused('source_changed')
                if kind == 'directory':
                    self.observed.append((prefix, expected, None))
                    if self.capture:
                        self.entries.append({'path': prefix, 'kind': kind})
                    self.scan(child, prefix, depth+1)
                else:
                    self.size += info.st_size
                    if not 0 <= info.st_size <= self.max_bytes or self.size > self.max_bytes:
                        raise CaptureRefused('capture_limit')
                    if self.measure_only:
                        self.observed.append((prefix, expected, None))
                    else:
                        data = _read_exact(child, info.st_size)
                        digest = hashlib.sha256(data).hexdigest()
                        self.observed.append((prefix, expected, digest))
                        if self.capture:
                            self.entries.append({'path': prefix, 'kind': kind, 'bytes': len(data),
                                                 'sha256': digest,
                                                 'contents_b64': base64.b64encode(data).decode('ascii')})
                if (_identity(os.fstat(child)) != expected
                        or _identity(os.stat(name, dir_fd=fd, follow_symlinks=False)) != expected):
                    raise CaptureRefused('source_changed')
            finally:
                os.close(child)
        if _identity(os.fstat(fd)) != before:
            raise CaptureRefused('source_changed')


def _capture_stable(source_fd, root, tenant_uid, tenant_gid):
    first = _Walk(root.st_dev, tenant_uid, tenant_gid, True)
    first.scan(source_fd)
    final = _Walk(root.st_dev, tenant_uid, tenant_gid, False)
    final.scan(source_fd)
    if first.observed != final.observed or _identity(os.fstat(source_fd)) != _identity(root):
        raise CaptureRefused('source_changed')
    return first.entries


def _measure_stable(source_fd, root, tenant_uid, tenant_gid):
    first = _Walk(root.st_dev, tenant_uid, tenant_gid, False, measure_only=True)
    first.scan(source_fd)
    final = _Walk(root.st_dev, tenant_uid, tenant_gid, False, measure_only=True)
    final.scan(source_fd)
    if first.observed != final.observed or _identity(os.fstat(source_fd)) != _identity(root):
        raise CaptureRefused('source_changed')
    return {'source_bytes': first.size, 'entries': first.count, 'max_directory_depth': first.depth,
            'within_source_byte_limit': first.size <= MAX_BYTES}


def _bound_root(source_fd, service_id, customer_id, tenant_uid, tenant_gid):
    if (type(source_fd) is not int or source_fd < 3
            or not all(_id(v) for v in (service_id, customer_id, tenant_uid, tenant_gid))
            or tenant_uid < 10000 or tenant_gid < 10000):
        raise CaptureRefused('missing_bound_source')
    root = os.fstat(source_fd)
    if _owned(root, root.st_dev, tenant_uid, tenant_gid) != 'directory':
        raise CaptureRefused('missing_bound_source')
    return root


def measure_files(source_fd, *, service_id, customer_id, tenant_uid, tenant_gid):
    """Measure only aggregate metadata for an authorized quiesced source.

    Same descriptor and identity requirements as capture_files. No file
    contents are read, no archive or receipt is issued, and the byte verdict
    says nothing about SQL, serialization, storage or restore eligibility.
    """
    try:
        root = _bound_root(source_fd, service_id, customer_id, tenant_uid, tenant_gid)
        return _measure_stable(source_fd, root, tenant_uid, tenant_gid)
    except (OSError, UnicodeError, ValueError):
        raise CaptureRefused('source_unavailable') from None


def capture_files(source_fd, *, service_id, customer_id, tenant_uid, tenant_gid):
    """Return archive bytes and digest, never an availability/restore decision.

    Caller must derive identity and the held descriptor from the same protected
    authorization, keep an offline/quiesced source for the entire read, and
    custody/encrypt the resulting private archive separately. Tenant HTTP or
    job payloads must never provide any of these arguments. No source writes.
    """
    try:
        root = _bound_root(source_fd, service_id, customer_id, tenant_uid, tenant_gid)
        entries = _capture_stable(source_fd, root, tenant_uid, tenant_gid)
    except (OSError, UnicodeError, ValueError):
        raise CaptureRefused('source_unavailable') from None
    packed = json.dumps({'version': 1, 'scope': 'raw_site_public_files_only', 'service_id': service_id,
                         'customer_id': customer_id, 'entries': entries},
                        separators=(',', ':'), sort_keys=True, ensure_ascii=True).encode('ascii')
    return packed, hashlib.sha256(packed).hexdigest()
