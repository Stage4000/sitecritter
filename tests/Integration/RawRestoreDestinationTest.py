import os
from pathlib import Path
import stat
import sys
import tempfile
import unittest
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / "native"))
import raw_restore_destination as observer
from preparation_broker import Refused, Target


class Guard:
    def __init__(self, action=lambda _: None):
        self.action = action
        self.calls = 0

    def check(self, target):
        self.calls += 1
        self.action(self.calls)


class DestinationTest(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        self.root = Path(temp.name).resolve()
        self.jail = self.root / "service-2"
        self.jail.mkdir()
        self.public, self.data = self.jail / "public", self.jail / "data"
        for folder in (self.public, self.data):
            folder.mkdir()
        self.target = Target(2, 3, str(self.root))
        self.policy = {label: (os.getuid(), os.getgid(), stat.S_IMODE(path.stat().st_mode))
                       for label, path in (("jail", self.jail), ("public", self.public), ("data", self.data))}

    def inspect(self, guard=None, *, service=1, customer=3, target=None):
        return observer.observe(service, customer, target or self.target, self.policy, guard or Guard())

    def test_stable_readback_does_not_authorize_and_binds_source(self):
        guard = Guard()
        first = self.inspect(guard)
        self.assertEqual(3, guard.calls)
        self.assertEqual(first, self.inspect())
        self.assertNotEqual(first, self.inspect(service=4))
        self.assertFalse(first["restore_authorized"])
        self.assertEqual({"version", "filesystem_sha256", "restore_authorized"}, set(first))

    def test_same_site_foreign_owner_or_symlink_root(self):
        for args in (dict(service=2), dict(customer=8), dict(service=True)):
            with self.assertRaisesRegex(Refused, "destination_binding"):
                self.inspect(**args)
        link = self.root / "alias"
        link.symlink_to(self.root, target_is_directory=True)
        with self.assertRaisesRegex(Refused, "destination_binding"):
            self.inspect(target=Target(2, 3, str(link)))

    def test_hidden_content_and_unpublished_guard(self):
        (self.data / ".retained").touch()
        with self.assertRaisesRegex(Refused, "destination_not_empty"):
            self.inspect()
        (self.data / ".retained").unlink()

        def published(call):
            if call == 3:
                raise Refused("published_target")

        with self.assertRaisesRegex(Refused, "published_target"):
            self.inspect(Guard(published))

    def test_replacement_or_symlink_refused(self):
        def replace(call):
            if call == 2:
                self.public.rename(self.jail / "previous")
                self.public.mkdir(mode=self.policy["public"][2])

        with self.assertRaisesRegex(Refused, "destination_changed"):
            self.inspect(Guard(replace))
        self.public.rmdir()
        self.public.symlink_to(self.data, target_is_directory=True)
        with self.assertRaisesRegex(Refused, "destination_observation_failed"):
            self.inspect()

    def test_content_appearing_at_final_guard_is_refused(self):
        def changed(call):
            if call == 3:
                (self.public / "new-content").touch()

        with self.assertRaisesRegex(Refused, "destination_not_empty"):
            self.inspect(Guard(changed))

    def test_mount_change_and_permission_drift(self):
        mount = observer._mount

        def changed(fd):
            return mount(fd) + int(os.fstat(fd).st_ino == self.data.stat().st_ino)

        with patch.object(observer, "_mount", changed):
            with self.assertRaisesRegex(Refused, "destination_mount_boundary"):
                self.inspect()
        self.data.chmod(0o700 if self.policy["data"][2] != 0o700 else 0o755)
        with self.assertRaisesRegex(Refused, "destination_directory_metadata"):
            self.inspect()


if __name__ == "__main__":
    unittest.main()
