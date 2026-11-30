"""Owned policy fixtures for the read-only denied Apache observation adapter."""

import contextlib
import dataclasses
import json
import os
from pathlib import Path
import sys
import tempfile
import unittest
from unittest import mock

sys.dont_write_bytecode = True
sys.path.insert(0, str(Path(__file__).resolve().parents[2] / "native"))
import frontend_denied_observer as a


class Fixture:
    def __init__(self):
        self.number = 4
        self.key = "c" * 64
        self.records = {}
        self.reads = []
        self.unit_values = dict(LoadState="loaded", ActiveState="active", SubState="running", MainPID="1000",
                                InvocationID="3" * 32, ControlGroup=f"/system.slice/{a.UNIT}", FragmentPath=a.UNIT_PATH,
                                DropInPaths="", NeedDaemonReload="no", Names=a.UNIT, Id=a.UNIT, Transient="no")
        self.worker = 33
        self.policy = mock.Mock(role="root", assert_enabled=mock.Mock())
        self.dependencies = {a.apache.APACHE: ("a" * 64, 1, 10)}
        for i, name in enumerate(sorted(a.REQUIRED_MODULES), start=20):
            self.dependencies[a.MODULE_ROOT + f"mod_{name}.so"] = ("b" * 64, 1, i)
        self.modules = {path: identity[1:] for path, identity in self.dependencies.items() if path != a.apache.APACHE}

        self.directory = f"{a.generation.GENERATIONS}/{self.number}/"
        self.fragment_data = {
            "000-deny.conf": "Require all denied\n",
            "010-panel.conf": "Require all denied\n# panel\n",
            "100-service-2.conf": "Require all denied\n# second\n",
            "100-service-10.conf": "Require all denied\n# tenth\n",
        }
        self.fragment_paths = [self.directory + name for name in self.fragment_data]
        for path, value in zip(self.fragment_paths, self.fragment_data.values()):
            self.put(path, value.encode())
        self.manifest_data = dict(version=1, generation=self.number, history=[],
                                  context=dict(generation=self.number, candidate_sha256=a.generation.digest(
                                      json.dumps(self.fragment_data, separators=(",", ":")).encode())),
                                  fragments=[dict(path=path, sha256=a.generation.digest(self.records[path].raw))
                                             for path in self.fragment_paths])
        self.build_selection()
        module_lines = [f'LoadModule {name}_module "{a.MODULE_ROOT}mod_{name}.so"\n'
                        for name in sorted(a.REQUIRED_MODULES)]
        self.put(a.PROFILE, "".join(module_lines + [f'Include "{a.generation.SELECTOR}"\n',
                                                     f'Include "{a.SIDECAR}"\n']).encode())
        self.put(a.COHORT_KEY, (self.key + "\n").encode())
        self.put(a.UNIT_PATH, b"[Service]\n# Independently reviewed stock foreground unit\n")
        self.seal()
        self.observer = mock.Mock(boot_id="11111111-1111-1111-1111-111111111111", parent_identity=(1, 45))
        self.cohort = a.apache.Cohort((self.observer.boot_id, 1000, 45), a.apache.DeniedWorker(self.number, self.manifest, 1001, 46),
                                      2, (a.apache.Worker(1001, 46, False, False),))
        self.observer.observe_cohort.return_value = self.cohort
        self.observer_factory = mock.Mock(return_value=self.observer)
        self.adapter = a.ApprovedDeniedObserver(self.policy, host_factory=lambda: contextlib.nullcontext(self),
                                               observer_factory=self.observer_factory)

    def put(self, path, raw, inode=1):
        self.records[path] = a.generation.Owned(path, raw, (1, inode, len(raw), 0, 0))

    def build_selection(self):
        self.put(a.generation.SELECTOR, "".join(
            f'Include "{row["path"]}"\n' for row in self.manifest_data["fragments"]).encode())
        self.selector = self.records[a.generation.SELECTOR]
        self.manifest_path = self.directory + "manifest.json"
        self.put(self.manifest_path, a.generation.canonical(self.manifest_data))
        self.manifest = a.generation.digest(self.records[self.manifest_path].raw)
        self.put(a.SIDECAR, a.apache.render_probe_vhost(a.PROBE_PORT, a.LOG_DIRECTORY + "/" + a.apache.LOG,
                                                       self.number, self.manifest, cohort_key=self.key))

    def seal(self, **overrides):
        self.approval = dict(version=1, purpose="observe-denied-apache-cohort", generation=self.number,
                             manifest_sha256=self.manifest, selector_sha256=a.generation.digest(self.selector.raw),
                             apache_sha256=self.dependencies[a.apache.APACHE][0],
                             files={path: a.generation.digest(self.records[path].raw) for path in a.PRIVATE_FILES},
                             modules={name: self.dependencies[a.MODULE_ROOT + f"mod_{name}.so"][0]
                                      for name in a.REQUIRED_MODULES})
        self.approval.update(overrides)
        self.put(a.APPROVAL, a.generation.canonical(self.approval))

    def snapshot(self, path, mode):
        self.reads.append((path, mode))
        return self.records[path]

    def dependency(self, path, mode):
        self.reads.append((path, mode))
        return self.dependencies[path]

    def unit(self):
        return "".join(f"{key}={value}\n" for key, value in self.unit_values.items()).encode()

    def loaded_modules(self, pid):
        if pid != 1000:
            raise AssertionError("Unapproved process")
        return self.modules.copy()

    def worker_uid(self):
        return self.worker

    @contextlib.contextmanager
    def log_directory(self):
        yield 9

    def observe(self):
        with mock.patch.object(a.os, "geteuid", return_value=0, create=True):
            return self.adapter.observe_disabled(self.number, self.manifest, self.selector)


class ApprovedDeniedObserverTest(unittest.TestCase):
    def test_default_and_unprivileged_refuse_before_any_reads(self):
        host = mock.Mock()
        disabled = a.ApprovedDeniedObserver(host_factory=host)
        with self.assertRaisesRegex(a.apache.ObservationRefused, "unavailable"):
            disabled.observe_disabled(4, "a" * 64, None)
        host.assert_not_called()

        fixture = Fixture()
        for role, uid in (("root", 1001), ("worker", 0)):
            fixture.policy.role = role
            with mock.patch.object(a.os, "geteuid", return_value=uid, create=True):
                with self.assertRaisesRegex(a.apache.ObservationRefused, "unavailable"):
                    fixture.adapter.observe_disabled(fixture.number, fixture.manifest, fixture.selector)
        self.assertEqual([], fixture.reads)

    def test_returns_only_the_exact_held_receipt_and_uses_fixed_operands(self):
        fixture = Fixture()
        self.assertEqual(a.generation.DisabledObservation(fixture.number, fixture.manifest, fixture.selector),
                         fixture.observe())
        fixture.observer_factory.assert_called_once_with(a.PROBE_PORT, 9, 1000, 33, a.PROFILE)
        fixture.observer.observe_cohort.assert_called_once_with(fixture.number, fixture.manifest, fixture.key)
        fixture.observer.check_parent.assert_called_once_with()
        self.assertIn((a.APPROVAL, 0o600), fixture.reads)
        self.assertIn((a.COHORT_KEY, 0o600), fixture.reads)
        self.assertIn((a.apache.APACHE, 0o755), fixture.reads)
        self.assertIsNone(fixture.observe().retired_generation)

    def test_missing_wrong_or_expanded_root_approval_refuses_without_a_probe(self):
        for changes in (dict(version=True), dict(generation=5), dict(manifest_sha256="9" * 64),
                        dict(purpose="native-frontend-serving-acceptance"), dict(activation_allowed=True),
                        dict(modules={"mpm_event": "b" * 64, "php": "b" * 64})):
            with self.subTest(changes=changes):
                fixture = Fixture()
                fixture.seal(**changes)
                with self.assertRaisesRegex(a.apache.ObservationRefused, "approval"):
                    fixture.observe()
                fixture.observer_factory.assert_not_called()

        fixture = Fixture()
        del fixture.records[a.APPROVAL]
        read = fixture.snapshot

        def missing_approval(path, mode):
            if path == a.APPROVAL:
                raise FileNotFoundError(path)
            return read(path, mode)

        with mock.patch.object(fixture, "snapshot", side_effect=missing_approval):
            with self.assertRaises(FileNotFoundError):
                fixture.observe()
        fixture.observer_factory.assert_not_called()

    @unittest.skipUnless(sys.platform == "linux", "requires Linux owned-tree permissions")
    def test_owned_approval_reader_refuses_public_and_linked_leaves(self):
        with tempfile.TemporaryDirectory(prefix="sitecritter-observer-approval-") as temporary:
            tree = Path(temporary)
            # Anchor the leaf test at the owned temporary root. The adapter
            # contract tests separately check its production approval pathname.
            owner, group = os.geteuid(), os.getegid()
            os.chown(tree, -1, group)
            tree.chmod(0o700)
            leaf = "/approval.json"
            approval = tree / leaf[1:]
            approval.write_bytes(b"approval")
            approval.chmod(0o600)
            files = a.generation.Files(str(tree), owner, group)
            try:
                host = a.RootHost(files)
                self.assertEqual(b"approval", host.snapshot(leaf, 0o600).raw)
                approval.chmod(0o644)
                with self.assertRaisesRegex(a.generation.p.Refused, "artifact_file_untrusted"):
                    host.snapshot(leaf, 0o600)
                approval.chmod(0o600)
                alias = approval.with_suffix(".alias")
                approval.rename(alias)
                approval.symlink_to(alias)
                with self.assertRaises(OSError):
                    host.snapshot(leaf, 0o600)
                approval.unlink()
                os.link(alias, approval)
                with self.assertRaisesRegex(a.generation.p.Refused, "artifact_file_untrusted"):
                    host.snapshot(leaf, 0o600)

                writable = tree / "writable"
                writable.mkdir(mode=0o700)
                nested = writable / approval.name
                nested.write_bytes(b"approval")
                nested.chmod(0o600)
                writable.chmod(0o770)
                with self.assertRaisesRegex(a.generation.p.Refused, "artifact_parent_untrusted"):
                    host.snapshot("/writable" + leaf, 0o600)
            finally:
                files.close()

    def test_selected_artifact_rejects_selector_substitution_path_scope_and_candidate_drift(self):
        for kind, reason in (("stale selector", "selector_changed"), ("outside generation", "observer_fragment"),
                             ("wrong order", "fragment_order"), ("wrong bytes", "fragment_digest"),
                             ("candidate", "candidate_digest"), ("extra include", "selector_include")):
            with self.subTest(kind=kind):
                fixture = Fixture()
                if kind == "stale selector":
                    fixture.put(a.generation.SELECTOR, fixture.selector.raw, inode=2)
                elif kind == "outside generation":
                    fixture.manifest_data["fragments"][0]["path"] = a.generation.GENERATIONS + "/1/000-deny.conf"
                    fixture.build_selection()
                    fixture.seal()
                elif kind == "wrong order":
                    fixture.manifest_data["fragments"].reverse()
                    fixture.build_selection()
                    fixture.seal()
                elif kind == "wrong bytes":
                    fixture.put(fixture.fragment_paths[0], b"changed")
                elif kind == "candidate":
                    fixture.manifest_data["context"]["candidate_sha256"] = "a" * 64
                    fixture.build_selection()
                    fixture.seal()
                else:
                    fixture.put(a.generation.SELECTOR, fixture.selector.raw + b"IncludeOptional /etc/apache2/*\n")
                    fixture.selector = fixture.records[a.generation.SELECTOR]
                    fixture.seal()

                with self.assertRaisesRegex(a.apache.ObservationRefused, reason):
                    fixture.observe()
                fixture.observer_factory.assert_not_called()

    def test_profile_sidecar_and_stock_process_operands_are_enforced_before_probe(self):
        for kind, reason in (("sidecar", "sidecar"), ("extra profile include", "profile_include"),
                             ("foreign module", "profile_module"), ("module binary", "dependency_digest"),
                             ("loaded module", "loaded_modules"), ("unit drop-in", "effective_unit"),
                             ("unit alias", "effective_unit")):
            with self.subTest(kind=kind):
                fixture = Fixture()
                if kind == "sidecar":
                    fixture.put(a.SIDECAR, fixture.records[a.SIDECAR].raw.replace(b"127.0.0.1:990", b"0.0.0.0:990"))
                    fixture.seal()
                elif kind == "extra profile include":
                    fixture.put(a.PROFILE, fixture.records[a.PROFILE].raw + b"IncludeOptional /etc/apache2/*\n")
                    fixture.seal()
                elif kind == "foreign module":
                    fixture.put(a.PROFILE, fixture.records[a.PROFILE].raw + b'LoadModule php_module "/usr/lib/apache2/modules/mod_php.so"\n')
                    fixture.seal()
                elif kind == "module binary":
                    path = next(iter(fixture.modules))
                    fixture.dependencies[path] = ("f" * 64, 1, 99)
                elif kind == "loaded module":
                    path = next(iter(fixture.modules))
                    fixture.modules[path] = (1, 99)
                elif kind == "unit drop-in":
                    fixture.unit_values["DropInPaths"] = "/run/untrusted.conf"
                else:
                    fixture.unit_values["Names"] += " other.service"

                with self.assertRaisesRegex(a.apache.ObservationRefused, reason):
                    fixture.observe()
                fixture.observer_factory.assert_not_called()

    def test_cohort_and_live_and_artifact_changes_discard_an_observation(self):
        for kind, reason in (("wrong cohort", "observer_cohort"), ("unit", "unit_changed"),
                             ("worker", "runtime_changed"), ("selected inode", "artifact_changed"),
                             ("dependency", "dependency_changed"), ("policy", "policy revoked")):
            with self.subTest(kind=kind):
                fixture = Fixture()
                def during_probe(*_):
                    if kind == "wrong cohort":
                        return dataclasses.replace(fixture.cohort, observed_by=dataclasses.replace(
                            fixture.cohort.observed_by, manifest_sha256="9" * 64))
                    if kind == "unit":
                        fixture.unit_values["InvocationID"] = "4" * 32
                    elif kind == "worker":
                        fixture.worker = 44
                    elif kind == "selected inode":
                        fixture.put(a.generation.SELECTOR, fixture.selector.raw, inode=2)
                    elif kind == "dependency":
                        current = fixture.dependencies[a.apache.APACHE]
                        fixture.dependencies[a.apache.APACHE] = (current[0], current[1], 99)
                    else:
                        fixture.policy.assert_enabled.side_effect = RuntimeError("policy revoked")
                    return fixture.cohort
                fixture.observer.observe_cohort.side_effect = during_probe
                with self.assertRaisesRegex(RuntimeError, reason):
                    fixture.observe()


if __name__ == "__main__":
    unittest.main(verbosity=2)
