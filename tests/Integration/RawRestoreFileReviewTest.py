"""Only private synthetic captures; never reads a tenant site or writes a restore target."""
import base64
from hashlib import sha256
import json
import os
from pathlib import Path
import sys
import tempfile
import unittest

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'native'))
import raw_restore_file_review as subject
import raw_site_recovery_files as capture


IDS = {'service_id': 311, 'customer_id': 71}


def pack(entries, **extra):
    return json.dumps({'version': 1, 'scope': 'raw_site_public_files_only',
                       **IDS, 'entries': entries, **extra}, ensure_ascii=True,
                      sort_keys=True, separators=(',', ':')).encode('ascii')


def file(path, contents):
    return {'path': path, 'kind': 'file', 'bytes': len(contents),
            'sha256': sha256(contents).hexdigest(),
            'contents_b64': base64.b64encode(contents).decode('ascii')}


def review(raw, **extra):
    return subject.review(raw, sha256(raw).hexdigest(), **(IDS | extra))


class RawRestoreFileReviewTest(unittest.TestCase):
    def test_public_capture_at_actual_limit_gets_a_neutral_private_summary(self):
        with tempfile.TemporaryDirectory() as root:
            path = Path(root)
            (path / 'images').mkdir()
            (path / 'images' / 'image.jpg').write_bytes(bytes(range(256))*32768)
            (path / 'blank.txt').touch()
            fd = os.open(path, os.O_DIRECTORY | os.O_RDONLY)
            try:
                st = os.fstat(fd)
                if min(st.st_uid, st.st_gid) >= 10000:
                    raw, pin = capture.capture_files(fd, **IDS, tenant_uid=st.st_uid, tenant_gid=st.st_gid)
                    self.assertEqual(sha256(raw).hexdigest(), pin)
                else:
                    raw = pack(capture._capture_stable(fd, st, st.st_uid, st.st_gid))
            finally:
                os.close(fd)
            result = review(raw)
            self.assertEqual(result, {'public_files_sha256': result['public_files_sha256'], 'source_bytes': 8388608,
                                      'file_count': 2, 'directory_count': 1, 'restore_authorized': False})
            self.assertRegex(result['public_files_sha256'], '^[a-f0-9]{64}$')
            self.assertNotIn('image.jpg', json.dumps(result))
            other_source = json.loads(raw)
            other_source['service_id'] = IDS['service_id'] + 1
            moved = pack(other_source.pop('entries'), **other_source)
            self.assertEqual(result, review(moved, service_id=IDS['service_id'] + 1))

    def test_identity_pin_fields_and_content_all_have_to_match(self):
        raw = pack([file('index.php', b'next')])
        mutations = [
            (raw, 'c'*64, IDS), (raw, sha256(raw).hexdigest(), IDS | {'service_id': 312}),
            (raw, sha256(raw).hexdigest(), IDS | {'customer_id': 72}),
        ]
        for candidate in [raw.replace(b'"version":1', b'"version":true'),
                          raw.replace(b'"version":1', b'"version":1,"version":1'),
                          raw.replace(b'"bytes":4', b'"bytes":3'),
                          raw.replace(b'bmV4dA==', b'bmV4dB=='),
                          raw.replace(b'"kind":"file"', b'"kind":"file","custom_owner":0')]:
            mutations.append((candidate, sha256(candidate).hexdigest(), IDS))
        for data, digest, ids in mutations:
            with self.subTest(digest=digest[:8]), self.assertRaises(subject.FileReviewRefused):
                subject.review(data, digest, **ids)

    def test_ambiguous_tree_and_unsupported_metadata_never_get_a_success_result(self):
        directory = {'path': 'Gallery', 'kind': 'directory'}
        for entries in [
            [directory, file('gallery/image.png', b'x')],
            [directory, {'path':'gallery', 'kind':'directory'}],
            [file('Photo.png', b'x'), file('photo.png', b'x')],
            [file('gallery/photo.png', b'x')],
            [file('photo.png', b'x'), file('photo.png/extra.png', b'')],
            [{'path':'photo.png', 'kind':'symlink'}],
            [file('file-' + 'a'*100, b'')],
            [{'path':'Gallery', 'kind':'directory', 'mode':0o755}],
        ]:
            with self.subTest(entries=entries), self.assertRaises(subject.FileReviewRefused):
                review(pack(entries))

    def test_fingerprint_preserves_names_and_content_not_archive_order_or_identity(self):
        original = [file('a.txt', b'one'), file('b.txt', b'two')]
        digest = review(pack(original))['public_files_sha256']
        self.assertEqual(digest, review(pack(list(reversed(original))))['public_files_sha256'])
        for changed in [[file('a.txt', b'two'), original[1]], [file('A.txt', b'one'), original[1]],
                        original + [{'path':'empty', 'kind':'directory'}]]:
            self.assertNotEqual(digest, review(pack(changed))['public_files_sha256'])

    def test_serialized_entry_and_payload_budget_fail_before_result(self):
        entries = [file(f'item-{i}.txt', b'') for i in range(capture.MAX_ENTRIES + 1)]
        for raw in [pack(entries), pack([file('oversized.txt', b'x' * (capture.MAX_BYTES + 1))]),
                    b'x' * (subject.MAX_ARCHIVE_BYTES + 1)]:
            with self.assertRaises(subject.FileReviewRefused):
                review(raw)


if __name__ == '__main__':
    unittest.main()
