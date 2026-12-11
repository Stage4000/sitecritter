"""Raw site file component: no provision, SQL, restore, runtime enablement."""
import base64
from hashlib import sha256
import json
import os
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch
import sys

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'native'))
import raw_site_recovery_files as cap


class CaptureTest(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.path = Path(self.tmp.name, 'site')
        self.path.mkdir(mode=0o750)
        self.fd = os.open(self.path, os.O_RDONLY|os.O_DIRECTORY|os.O_CLOEXEC)
        self.addCleanup(os.close, self.fd)

    def bound(self):
        # Test-only uid/GID threshold is kept intact on product entry. The
        # ordinary development runner checks walk semantics with its own IDs.
        uid, gid = os.geteuid(), os.getegid()
        return dict(service_id=311, customer_id=71, tenant_uid=max(10000, uid), tenant_gid=max(10000, gid))

    def walk(self):
        st = os.fstat(self.fd)
        walk = cap._Walk(st.st_dev, st.st_uid, st.st_gid, True)
        walk.scan(self.fd)
        return walk

    def test_nested_binary_and_blank_files_round_trip_as_bytes(self):
        assets = self.path / 'uploads'
        assets.mkdir(mode=0o750)
        blob = b'\x00\xd9\xff\n'
        (assets / 'demo.bin').write_bytes(blob)
        (self.path / 'index.php').write_bytes(b'')
        prior = self.walk()
        self.assertEqual([row['path'] for row in prior.entries], ['index.php', 'uploads', 'uploads/demo.bin'])
        file = prior.entries[-1]
        self.assertEqual(base64.b64decode(file['contents_b64'], validate=True), blob)
        self.assertEqual(file['sha256'], sha256(blob).hexdigest())
        self.assertEqual((assets/'demo.bin').read_bytes(), blob)
        self.assertEqual(self.walk().entries, prior.entries)

    def test_symlink_hardlink_and_fifo_refused(self):
        other = Path(self.tmp.name, 'neighbor')
        other.write_text('private neighbor')
        for kind in ('symlink', 'hardlink', 'fifo'):
            p = self.path / 'untrusted'
            if kind == 'symlink':
                p.symlink_to(other)
            elif kind == 'hardlink':
                p.hardlink_to(other)
            else:
                os.mkfifo(p)
            with self.subTest(kind=kind), self.assertRaises(cap.CaptureRefused):
                self.walk()
            p.unlink()
        self.assertEqual(other.read_text(), 'private neighbor')

    def test_case_collisions_hidden_names_and_world_writable_files_refused(self):
        for entries in (('logo.PNG', 'logo.png'), ('.env',), ('CON.txt',), ('outside ',)):
            for name in entries:
                (self.path/name).touch()
            with self.subTest(entries=entries), self.assertRaises(cap.CaptureRefused):
                self.walk()
            for name in entries:
                (self.path/name).unlink()
        (self.path/'public.txt').touch()
        (self.path/'public.txt').chmod(0o666)
        with self.assertRaisesRegex(cap.CaptureRefused, 'foreign_or_unsafe_entry'):
            self.walk()

    def test_size_and_entry_caps_refuse_instead_of_returning_partial(self):
        (self.path/'one').write_bytes(b'1234')
        (self.path/'two').write_bytes(b'5')
        with patch.object(cap, 'MAX_BYTES', 4), self.assertRaisesRegex(cap.CaptureRefused, 'capture_limit'):
            self.walk()
        with patch.object(cap, 'MAX_ENTRIES', 1), self.assertRaisesRegex(cap.CaptureRefused, 'capture_limit'):
            self.walk()

    def test_same_size_mutation_refuses_even_if_stat_timestamps_do_not_change(self):
        entry = self.path/'file'
        entry.write_bytes(b'old')
        original = cap._read_exact
        def racing(fd, size):
            data = original(fd, size)
            entry.write_bytes(b'new')
            return data
        root = os.fstat(self.fd)
        identity = cap._identity
        # Model writes within one filesystem timestamp tick.
        with (patch.object(cap, '_read_exact', side_effect=racing),
              patch.object(cap, '_identity', side_effect=lambda info: identity(info)[:-2]),
              self.assertRaisesRegex(cap.CaptureRefused, 'source_changed')):
            cap._capture_stable(self.fd, root, root.st_uid, root.st_gid)

    def test_missing_binding_or_foreign_root_refused(self):
        with self.assertRaisesRegex(cap.CaptureRefused, 'missing_bound_source'):
            cap.capture_files(self.fd, **(self.bound() | {'service_id':True}))
        foreign = self.bound() | {'tenant_uid': max(10000, os.geteuid()+1)}
        with self.assertRaisesRegex(cap.CaptureRefused, 'foreign_or_unsafe_entry'):
            cap.capture_files(self.fd, **foreign)


if __name__ == '__main__':
    unittest.main()
