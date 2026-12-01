"""Read-only mapped-image scope; no profile approval, activation or commands.

All inputs are trusted native composition, never request fields. A future full
observer must bind the complete image closure to independently accepted policy.
Mapped code is not proof of LoadModule registration, configuration or routing.
"""
if __name__ == '__main__':
    raise SystemExit(78)

import contextlib
import dataclasses
import hashlib
import json
import os
import re
import stat

import request_admission as admission
import frontend_listener_observation as listener


MAX_MAPS = 4 * 1024 * 1024
MAX_ROWS = 16384
MAX_IMAGES = 256
MAX_IMAGE = 64 * 1024 * 1024
MAX_TOTAL = 128 * 1024 * 1024
MODULE_ROOT = '/usr/lib/apache2/modules/'
MODULE = re.compile(r'/usr/lib/apache2/modules/mod_[a-z0-9_]+\.so\Z')


def refuse(code):
    raise admission.Denied('frontend_modules_' + code)


def image_path(value):
    return (type(value) is str and len(value) <= 240 and value.startswith('/usr/')
            and re.fullmatch(r'/[A-Za-z0-9_./+-]+', value) is not None
            and all(part not in ('', '.', '..') for part in value[1:].split('/')))


def image_digest(images):
    return hashlib.sha256(json.dumps(images,sort_keys=True,separators=(',',':'),ensure_ascii=True,allow_nan=False).encode()).hexdigest()


def image_approval(modules, images, executable_sha256):
    if (type(modules) is not dict or not 1 <= len(modules) <= 128
            or any(type(p) is not str or MODULE.fullmatch(p) is None or not listener.sha(h) for p,h in modules.items())
            or type(images) is not dict or not 1 <= len(images) <= MAX_IMAGES
            or any(not image_path(p) or not listener.sha(h) for p,h in images.items())
            or {p:h for p,h in images.items() if p.startswith(MODULE_ROOT)} != modules
            or not listener.sha(executable_sha256) or executable_sha256 not in images.values()):
        refuse('input')


@dataclasses.dataclass(frozen=True)
class Mapping:
    start: int
    end: int
    permissions: str
    offset: int
    major: int
    minor: int
    inode: int
    path: str


def mappings(raw):
    """Keep every executable image and every Apache module segment, not prefixes alone."""
    if type(raw) is not bytes or not 0 < len(raw) <= MAX_MAPS:
        refuse('maps_limit')
    try:
        lines = raw.decode('ascii').splitlines()
        if not 1 <= len(lines) <= MAX_ROWS:
            refuse('maps_limit')
        result, previous, kernel = [], 0, set()
        for line in lines:
            match = re.fullmatch(r'([0-9a-f]{1,16})-([0-9a-f]{1,16}) ([r-][w-][x-][ps]) '
                                 r'([0-9a-f]{1,16}) ([0-9a-f]{2,8}):([0-9a-f]{2,8}) ([0-9]+)(?:[ \t]+(.*))?', line)
            if match is None:
                refuse('maps_row')
            row = Mapping(int(match[1],16),int(match[2],16),match[3],int(match[4],16),
                          int(match[5],16),int(match[6],16),int(match[7]),match[8] or '')
            if not 0 < row.start < row.end <= 2**64-1 or row.start < previous or row.inode > 2**64-1:
                refuse('maps_address')
            previous = row.end
            executable = row.permissions[2] == 'x'
            if executable:
                if row.permissions[1] == 'w':
                    refuse('writable_code')
                if row.path in ('[vdso]','[vsyscall]'):
                    if (row.path in kernel or row.inode != 0 or row.major != 0 or row.minor != 0 or row.offset != 0
                            or row.permissions not in ('r-xp','--xp')):
                        refuse('kernel_image')
                    kernel.add(row.path)
                    result.append(row)
                    continue
                if row.permissions[0] != 'r' or not row.inode or not image_path(row.path):
                    refuse('executable_image')
            if executable or row.path.startswith(MODULE_ROOT):
                if not image_path(row.path) or not row.inode:
                    refuse('image_path')
                if row.path.startswith(MODULE_ROOT) and MODULE.fullmatch(row.path) is None:
                    refuse('module_path')
                result.append(row)
        if not result:
            refuse('empty_maps')
        return tuple(result)
    except (UnicodeError, ValueError, OverflowError) as error:
        raise admission.Denied('frontend_modules_maps_parse') from error


def file_identity(info):
    return (info.st_dev,info.st_ino,info.st_uid,info.st_gid,info.st_mode,info.st_nlink,
            info.st_size,info.st_mtime_ns,info.st_ctime_ns)


class Image:
    def __init__(self, fd, ancestors, path):
        self.fd, self.ancestors, self.path = fd, ancestors, path
        self.identity = file_identity(os.fstat(fd))

    def read(self, limit):
        before = file_identity(os.fstat(self.fd))
        os.lseek(self.fd,0,os.SEEK_SET)
        data = bytearray()
        while len(data) <= limit:
            part = os.read(self.fd,min(65536,limit+1-len(data)))
            if not part:
                break
            data.extend(part)
        if not data or len(data) > limit or before != self.identity or file_identity(os.fstat(self.fd)) != before:
            refuse('image_changed')
        return bytes(data)


class Images:
    """Root-owned distribution files, no-follow ancestors and stable named identity."""
    @contextlib.contextmanager
    def open(self, path):
        if not image_path(path):
            refuse('image_path')
        directory = os.open('/',os.O_RDONLY|os.O_DIRECTORY|os.O_CLOEXEC)
        ancestors=[]
        try:
            root=os.fstat(directory)
            if root.st_uid != 0 or root.st_mode & 0o022:
                refuse('image_ancestor')
            ancestors.append(file_identity(root))
            parts=path[1:].split('/')
            for part in parts[:-1]:
                child=os.open(part,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW|os.O_CLOEXEC,dir_fd=directory)
                os.close(directory);directory=child
                info=os.fstat(directory)
                if info.st_uid != 0 or info.st_mode & 0o022:
                    refuse('image_ancestor')
                ancestors.append(file_identity(info))
            fd=os.open(parts[-1],os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK|os.O_CLOEXEC,dir_fd=directory)
            try:
                info=os.fstat(fd)
                if not stat.S_ISREG(info.st_mode) or info.st_uid != 0 or info.st_nlink != 1 or info.st_mode & 0o022:
                    refuse('image_metadata')
                yield Image(fd,tuple(ancestors),path)
            finally:
                os.close(fd)
        finally:
            os.close(directory)

    def verify(self, image):
        with self.open(image.path) as current:
            if (current.identity != image.identity or current.ancestors != image.ancestors
                    or file_identity(os.fstat(image.fd)) != image.identity):
                refuse('image_replaced')


class Entry:
    def __init__(self, process):
        self.entry=process

    def process(self):
        return self.entry.process()

    def context(self):
        namespace=os.stat('ns/mnt',dir_fd=self.entry.directory).st_ino
        root=os.stat('root',dir_fd=self.entry.directory)
        local=os.stat('/')
        # Private service mount namespaces are supported only when every image
        # still correlates to our protected backing descriptors. A different
        # filesystem root cannot borrow our canonical distribution paths.
        if not listener.positive(namespace) or (root.st_dev,root.st_ino) != (local.st_dev,local.st_ino):
            refuse('process_filesystem')
        return namespace,root.st_dev,root.st_ino

    def maps(self):
        return mappings(listener.read_fd(self.entry.directory,'maps',MAX_MAPS))


class LinuxProc:
    @contextlib.contextmanager
    def open(self, pid):
        with listener.LinuxProc().open(pid) as entry:
            yield Entry(entry)


class ModuleObservation:
    """Measure module backing files under a complete independently approved code closure.

    The supplied process/config facts are verified by separate accepted scopes.
    This collector brackets their kernel identity and never invents a config or
    registers a module. Default inputs cannot authorize a serving producer.
    """
    def __init__(self, proc=None, files=None, clock=None):
        self.proc=proc if proc is not None else LinuxProc()
        self.files=files if files is not None else Images()
        self.clock=clock if clock is not None else admission.BootClock()

    def observe(self, process, modules, images):
        required={'pid','started_ticks','uid','executable_sha256','argv_sha256','config_sha256'}
        if any(type(value) is not dict for value in (process,modules,images)):
            refuse('input')
        process,modules,images=process.copy(),modules.copy(),images.copy()
        if (type(process) is not dict or set(process) != required or not listener.positive(process['pid'])
                or not listener.positive(process['started_ticks']) or type(process['uid']) is not int
                or not 0 <= process['uid'] <= admission.MAX_ID
                or any(not listener.sha(process[k]) for k in ('executable_sha256','argv_sha256','config_sha256'))):
            refuse('input')
        image_approval(modules,images,process['executable_sha256'])
        boot,start=self.clock.sample()
        if type(start) is not int or not 0 < start <= admission.MAX_ID:
            refuse('clock')
        try:
            with self.proc.open(process['pid']) as entry, contextlib.ExitStack() as held:
                before=entry.process();context=entry.context()
                if any(getattr(before,k) != process[k] for k in required-{'config_sha256'}):
                    refuse('process_identity')
                rows=entry.maps()
                executable={r.path for r in rows if r.permissions[2]=='x' and r.inode}
                module_paths={r.path for r in rows if r.path.startswith(MODULE_ROOT)}
                if executable != set(images) or module_paths != set(modules):
                    refuse('image_inventory')
                opened={};measured_images={};total=0
                for path in sorted(images):
                    image=held.enter_context(self.files.open(path))
                    data=image.read(MAX_IMAGE);total+=len(data)
                    measured_images[path]=hashlib.sha256(data).hexdigest()
                    if total > MAX_TOTAL or measured_images[path] != images[path]:
                        refuse('image_digest')
                    device,inode=image.identity[:2]
                    if any((r.major,r.minor,r.inode) != (os.major(device),os.minor(device),inode) for r in rows if r.path==path):
                        refuse('mapped_inode')
                    opened[path]=image
                if entry.maps() != rows or entry.context() != context or entry.process() != before:
                    refuse('changed')
                for image in opened.values():
                    self.files.verify(image)
                if entry.maps() != rows or entry.context() != context or entry.process() != before:
                    refuse('changed')
                end_boot,end=self.clock.sample()
                if (end_boot != boot or type(end) is not int or not start <= end < start+admission.LEASE_NS):
                    refuse('expired')
                return dict(started_ns=start,completed_ns=end,
                            facts=dict(modules={p:measured_images[p] for p in sorted(modules)},
                                       executable_images_sha256=image_digest(measured_images)))
        except (OSError, ValueError, UnicodeError) as error:
            raise admission.Denied('frontend_modules_unavailable') from error
