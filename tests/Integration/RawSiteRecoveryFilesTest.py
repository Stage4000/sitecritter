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

    def measure(self):
        root = os.fstat(self.fd)
        if min(root.st_uid, root.st_gid) >= 10000:
            return cap.measure_files(self.fd, **self.bound())
        return cap._measure_stable(self.fd, root, root.st_uid, root.st_gid)

    def capture(self):
        root = os.fstat(self.fd)
        if min(root.st_uid, root.st_gid) >= 10000:
            packed, digest = cap.capture_files(self.fd, **self.bound())
            self.assertEqual(sha256(packed).hexdigest(), digest)
            return json.loads(packed)['entries']
        return cap._capture_stable(self.fd, root, root.st_uid, root.st_gid)

    def test_exact_source_byte_limit_round_trips_into_separate_fixture_files(self):
        gallery = self.path / 'gallery'
        gallery.mkdir(mode=0o750)
        prefix = b'index bytes\n'
        (self.path / 'index.php').write_bytes(prefix)
        payload = (bytes(range(256)) * 32768)[:-len(prefix)]
        image = gallery / 'main.jpg'
        image.write_bytes(payload)
        with patch.object(cap, '_read_exact', side_effect=AssertionError('Size review opened file contents')):
            self.assertEqual(self.measure(), {'source_bytes': 8 * 1024 * 1024, 'entries': 3,
                                              'max_directory_depth': 1, 'within_source_byte_limit': True})
        entries = self.capture()
        restored = Path(self.tmp.name, 'disposable-destination')
        restored.mkdir()
        for entry in entries:
            dest = restored / entry['path']
            if entry['kind'] == 'directory':
                dest.mkdir()
            else:
                decoded = base64.b64decode(entry['contents_b64'], validate=True)
                self.assertEqual(entry['bytes'], len(decoded))
                self.assertEqual(entry['sha256'], sha256(decoded).hexdigest())
                dest.write_bytes(decoded)
        self.assertEqual((restored / 'index.php').read_bytes(), prefix)
        self.assertEqual((restored / 'gallery' / 'main.jpg').read_bytes(), payload)
        with image.open('ab') as file:
            file.write(b'+')
        self.assertFalse(self.measure()['within_source_byte_limit'])
        with self.assertRaisesRegex(cap.CaptureRefused, 'capture_limit'):
            self.capture()
        self.assertEqual((restored / 'gallery' / 'main.jpg').read_bytes(), payload)

    def test_photo_tree_sizing_counts_metadata_only_with_an_explicit_ceiling(self):
        gallery = self.path / 'gallery'
        gallery.mkdir(mode=0o750)
        for i in range(12):
            with (gallery / f'photo-{i}.jpg').open('wb') as file:
                file.truncate(4 * 1024 * 1024)
        with patch.object(cap, '_read_exact', side_effect=AssertionError('Size review opened file contents')):
            self.assertEqual(self.measure(), {'source_bytes': 48 * 1024 * 1024, 'entries': 13,
                                              'max_directory_depth': 1, 'within_source_byte_limit': False})
            with (gallery / 'photo-12.jpg').open('wb') as file:
                file.truncate(16 * 1024 * 1024 + 1)
            with self.assertRaisesRegex(cap.CaptureRefused, 'capture_limit'):
                self.measure()
        with self.assertRaisesRegex(cap.CaptureRefused, 'capture_limit'):
            self.capture()

    def test_measure_preserves_unsafe_entry_and_source_stability_checks(self):
        source = self.path / 'entry.txt'
        source.write_bytes(b'initial')
        scan = cap._Walk.scan
        def mutate(walk, fd, path='', depth=0):
            scan(walk, fd, path, depth)
            if walk.measure_only and depth == 0:
                with source.open('ab') as file:
                    file.write(b'+')
        with patch.object(cap._Walk, 'scan', mutate), self.assertRaisesRegex(cap.CaptureRefused, 'source_changed'):
            self.measure()
        source.unlink()
        source.symlink_to('/dev/null')
        with self.assertRaisesRegex(cap.CaptureRefused, 'unsafe_entry_type|foreign_or_unsafe_entry'):
            self.measure()
        with self.assertRaisesRegex(cap.CaptureRefused, 'missing_bound_source'):
            cap.measure_files(self.fd, **(self.bound() | {'service_id': True}))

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
