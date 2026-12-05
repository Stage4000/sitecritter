#!/usr/bin/env python3
"""Check the offline staging contract with a real, disposable Git object store."""
import hashlib
import importlib.util
import json
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest
from unittest.mock import patch


PROJECT = Path(__file__).resolve().parents[2]
SPEC = importlib.util.spec_from_file_location('batch', PROJECT / 'bin/stage-builder-google-font-catalog.py')
BATCH = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(BATCH)
INSTALLER = BATCH.installer_module()


def git(root, *args):
    return subprocess.check_output(['git', '-C', root, *args], stderr=subprocess.PIPE)


class OfflineFontStaging(unittest.TestCase):
    def test_pin_bytes_no_overwrite_and_continues_past_missing_family(self):
        with tempfile.TemporaryDirectory() as tempdir:
            temp = Path(tempdir)
            repo = temp / 'mirror'
            repo.mkdir()
            git(repo, 'init', '-q')
            folder = repo / 'ofl/abel'
            folder.mkdir(parents=True)
            notice = b'Fixture license bytes, not a customer font license.'
            font = b'\x00\x01\x00\x00Fixture TrueType bytes.'
            (folder / 'METADATA.pb').write_text('name: "Abel"\nlicense: "OFL"\n', encoding='ascii')
            (folder / 'OFL.txt').write_bytes(notice)
            (folder / 'OFL.txt').chmod(0o755)
            (folder / 'Abel-Regular.ttf').write_bytes(font)
            for family, name, license_id in [('yellowtail', 'Yellowtail', 'APACHE2'), ('satisfy', 'Satisfy', 'OFL')]:
                apache = repo / 'apache' / family
                apache.mkdir(parents=True)
                (apache / 'METADATA.pb').write_text(f'name: "{name}"\nlicense: "{license_id}"\n', encoding='ascii')
                (apache / 'LICENSE.txt').write_bytes(notice)
                (apache / (name + '.ttf')).write_bytes(font)
            git(repo, 'add', 'ofl', 'apache')
            git(repo, '-c', 'user.name=Fixture', '-c', 'user.email=test@example.invalid', 'commit', '-qm', 'test pin')
            pin = git(repo, 'rev-parse', 'HEAD').decode().strip()
            (folder / 'Abel-Regular.ttf').write_bytes(b'Uncommitted file must never be read.')
            target = temp / 'private'
            with self.assertRaisesRegex(ValueError, 'Pinned Git object'):
                INSTALLER.GitSnapshot(repo)
            with patch.object(INSTALLER, 'PIN', pin), patch.object(INSTALLER, 'read', side_effect=AssertionError('Network used')):
                snapshot = INSTALLER.GitSnapshot(repo)
                self.assertEqual(INSTALLER.install('abel', target, snapshot=snapshot), target / 'abel')
                self.assertEqual(INSTALLER.install('yellowtail', target, snapshot=snapshot), target / 'yellowtail')
                self.assertEqual((target / 'yellowtail/LICENSE.txt').read_bytes(), notice)
                with self.assertRaisesRegex(ValueError, 'license does not match'):
                    INSTALLER.install('satisfy', target, snapshot=snapshot)
                stale = (target / 'abel/manifest.json').read_bytes()
                manifest = json.loads(stale)
                self.assertEqual(pin, manifest['source_commit'])
                self.assertEqual(hashlib.sha256(notice).hexdigest(), manifest['license_sha256'])
                self.assertEqual(hashlib.sha256(font).hexdigest(), manifest['faces'][0]['sha256'])
                self.assertEqual(font, (target / 'abel' / manifest['faces'][0]['file']).read_bytes())
                alt = temp / 'next'
                fake_face = (b'wOF2 verified in a separate real-font fixture',
                             {'css_style':'normal','weight_min':400,'weight_max':400,'axes':{}})
                args = ['stage', str(repo), str(alt), '--family', 'inter', '--family', 'abel', '--jobs', '2']
                with patch.object(INSTALLER, 'encode_woff2', return_value=fake_face), patch.object(BATCH, 'installer_module', return_value=INSTALLER), patch.object(sys, 'argv', args):
                    self.assertEqual(BATCH.main(), 1)
                    self.assertTrue((alt / 'abel/manifest.json').is_file())
                    self.assertFalse((alt / 'inter').exists())
                    self.assertEqual(BATCH.main(), 1)
                self.assertEqual(stale, (target / 'abel/manifest.json').read_bytes())
                self.assertFalse(any(alt.glob('.font-*')))


if __name__ == '__main__':
    unittest.main()
