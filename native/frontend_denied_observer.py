"""Root-approved, read-only observation of a selected denied Apache generation."""

if __name__ == "__main__":
    raise SystemExit(78)

import contextlib
import json
import os
from pathlib import Path
import re
import stat

import apache_denied_observation as apache
import control_plane
import frontend_generation as generation
import frontend_inputs as inputs
import fpm_lifecycle as fpm


ROOT = generation.ROOT
APPROVAL = ROOT + "/denied-observer.approved.json"
PROFILE = ROOT + "/apache-denied.conf"
SIDECAR = ROOT + "/denied-probe.conf"
COHORT_KEY = ROOT + "/denied-probe.key"
LOG_DIRECTORY = "/var/log/sitecritter/frontend-observation"
UNIT = "sitecritter-frontend.service"
UNIT_PATH = "/etc/systemd/system/" + UNIT
PROBE_PORT = 990
MODULE_ROOT = "/usr/lib/apache2/modules/"
REQUIRED_MODULES = {"mpm_event", "authz_core", "status"}
OPTIONAL_MODULES = {"authn_core", "authz_host", "authnz_fcgi", "dir", "headers", "proxy",
                    "proxy_fcgi", "rewrite", "setenvif"}
UNIT_PROPERTIES = ("LoadState", "ActiveState", "SubState", "MainPID", "InvocationID", "ControlGroup",
                   "FragmentPath", "DropInPaths", "NeedDaemonReload", "Names", "Id", "Transient")
MAX_MAPS_BYTES = 256 * 1024
PRIVATE_FILES = {PROFILE: 0o600, SIDECAR: 0o600, COHORT_KEY: 0o600, UNIT_PATH: 0o644}


def approved_profile(raw, number, manifest_digest, selector_digest):
    value = generation.p.decode(raw, 32768)
    if (type(value) is not dict or set(value) != {"version", "purpose", "generation", "manifest_sha256",
            "selector_sha256", "apache_sha256", "files", "modules"}
            or type(value["version"]) is not int or value["version"] != 1
            or value["purpose"] != "observe-denied-apache-cohort"
            or type(value["generation"]) is not int or value["generation"] != number
            or value["manifest_sha256"] != manifest_digest or value["selector_sha256"] != selector_digest
            or type(value["files"]) is not dict or set(value["files"]) != set(PRIVATE_FILES)
            or type(value["modules"]) is not dict
            or not REQUIRED_MODULES <= set(value["modules"]) <= REQUIRED_MODULES | OPTIONAL_MODULES
            or any(not inputs.sha(digest) for digest in
                   [value["apache_sha256"], *value["files"].values(), *value["modules"].values()])
            or generation.canonical(value) != raw):
        raise apache.ObservationRefused("apache_observer_approval")
    return value


def selected_fragments(host, manifest, number, selector):
    value = generation.p.decode(manifest, 65536)
    if (type(value) is not dict or set(value) != {"version", "generation", "context", "history", "fragments"}
            or type(value["version"]) is not int or value["version"] != 1
            or type(value["generation"]) is not int or value["generation"] != number
            or type(value["context"]) is not dict or type(value["history"]) is not list
            or type(value["context"].get("generation")) is not int or value["context"]["generation"] != number
            or type(value["fragments"]) is not list or not 2 <= len(value["fragments"]) <= 66
            or generation.canonical(value) != manifest):
        raise apache.ObservationRefused("apache_observer_manifest")

    directory = f"{generation.GENERATIONS}/{number}/"
    fragments = {}
    paths = []
    services = []
    for index, entry in enumerate(value["fragments"]):
        if (type(entry) is not dict or set(entry) != {"path", "sha256"}
                or type(entry["path"]) is not str or not entry["path"].startswith(directory)
                or not inputs.sha(entry["sha256"])):
            raise apache.ObservationRefused("apache_observer_fragment")
        name = entry["path"][len(directory):]
        if index < 2:
            if name != ("000-deny.conf", "010-panel.conf")[index]:
                raise apache.ObservationRefused("apache_observer_fragment_order")
        else:
            service = re.fullmatch(r"100-service-([1-9][0-9]{0,18})\.conf", name)
            if service is None or not generation.p.positive(int(service[1])):
                raise apache.ObservationRefused("apache_observer_fragment_name")
            services.append(int(service[1]))
        paths.append(entry["path"])
        owned = host.snapshot(entry["path"], 0o644)
        if generation.digest(owned.raw) != entry["sha256"]:
            raise apache.ObservationRefused("apache_observer_fragment_digest")
        fragments[name] = owned

    if services != sorted(set(services)):
        raise apache.ObservationRefused("apache_observer_fragment_order")
    if selector.raw != "".join(f'Include "{path}"\n' for path in paths).encode("ascii"):
        raise apache.ObservationRefused("apache_observer_selector_include")
    candidate = json.dumps({name: owned.raw.decode("utf-8") for name, owned in fragments.items()},
                           separators=(",", ":"), ensure_ascii=True).encode("utf-8")
    if generation.digest(candidate) != value["context"].get("candidate_sha256"):
        raise apache.ObservationRefused("apache_observer_candidate_digest")
    return tuple(fragments.values())


def validate_config(raw, approved_modules):
    # The independent approval is for this entire profile, not an arbitrary
    # Apache configuration language or an externally parsed live include tree.
    includes = []
    modules = []
    for line in raw.decode("ascii").splitlines():
        words = line.strip().split(None, 1)
        if not words or words[0].startswith("#"):
            continue
        directive = words[0].lower()
        if directive in ("include", "includeoptional"):
            includes.append(line.strip())
        elif directive == "loadmodule":
            module = re.fullmatch(r'LoadModule ([a-z0-9_]+)_module "(/usr/lib/apache2/modules/mod_[a-z0-9_]+\.so)"',
                                  line.strip())
            if module is None or module[2] != MODULE_ROOT + f"mod_{module[1]}.so":
                raise apache.ObservationRefused("apache_observer_profile_module")
            modules.append(module[1])
        elif directive == "loadfile" or line.rstrip().endswith("\\"):
            raise apache.ObservationRefused("apache_observer_profile_directive")
    if includes != [f'Include "{generation.SELECTOR}"', f'Include "{SIDECAR}"']:
        raise apache.ObservationRefused("apache_observer_profile_include")
    if len(modules) != len(set(modules)) or set(modules) != set(approved_modules):
        raise apache.ObservationRefused("apache_observer_profile_module")


def unit_state(raw):
    state = fpm.properties(raw, UNIT_PROPERTIES)
    if (state["LoadState"] != "loaded" or (state["ActiveState"], state["SubState"]) != ("active", "running")
            or state["FragmentPath"] != UNIT_PATH or state["DropInPaths"] or state["NeedDaemonReload"] != "no"
            or state["Names"] != UNIT or state["Id"] != UNIT or state["Transient"] != "no"
            or state["ControlGroup"] != f"/system.slice/{UNIT}"
            or re.fullmatch(r"[0-9a-f]{32}", state["InvocationID"]) is None
            or re.fullmatch(r"[1-9][0-9]{0,9}", state["MainPID"]) is None or int(state["MainPID"]) <= 1):
        raise apache.ObservationRefused("apache_observer_effective_unit")
    return state


class RootHost:
    """Read through the existing protected metadata primitives."""

    def __init__(self, files):
        self.files = files
        self.io = control_plane.RootIO()

    def snapshot(self, path, mode):
        return self.files.snapshot(path, mode)

    def dependency(self, path, mode):
        before = os.stat(path, follow_symlinks=False)
        raw = self.io.file(path, mode, limit=64 * 1024 * 1024)
        after = os.stat(path, follow_symlinks=False)
        stable = ("st_dev", "st_ino", "st_mtime_ns", "st_ctime_ns", "st_size")
        if any(getattr(before, field) != getattr(after, field) for field in stable):
            raise apache.ObservationRefused("apache_observer_dependency_changed")
        return (generation.digest(raw), after.st_dev, after.st_ino)

    def unit(self):
        return control_plane.bounded_process(
            ["/usr/bin/systemctl", "show", UNIT, "--property=" + ",".join(UNIT_PROPERTIES)], b"")

    def worker_uid(self):
        return self.io.account("www-data")[0]

    def loaded_modules(self, pid):
        with open(f"/proc/{pid}/maps", "rb") as stream:
            raw = stream.read(MAX_MAPS_BYTES + 1)
        if len(raw) > MAX_MAPS_BYTES:
            raise apache.ObservationRefused("apache_observer_modules_limit")
        modules = {}
        for line in raw.decode("utf-8").splitlines():
            parts = line.split(None, 5)
            if len(parts) != 6 or not parts[5].startswith(MODULE_ROOT):
                continue
            path = parts[5]
            if re.fullmatch(re.escape(MODULE_ROOT) + r"mod_[a-z0-9_]+\.so", path) is None:
                raise apache.ObservationRefused("apache_observer_loaded_module")
            major, minor = (int(value, 16) for value in parts[3].split(":"))
            identity = (os.makedev(major, minor), int(parts[4]))
            if modules.setdefault(path, identity) != identity:
                raise apache.ObservationRefused("apache_observer_loaded_module_changed")
        return modules

    @contextlib.contextmanager
    def log_directory(self):
        fd = self.files.parent(LOG_DIRECTORY + "/" + apache.LOG)
        try:
            value = os.fstat(fd)
            if (value.st_uid, value.st_gid, stat.S_IMODE(value.st_mode)) != (0, 0, 0o700):
                raise apache.ObservationRefused("apache_observer_log_directory")
            yield fd
            self.files.named_parent(LOG_DIRECTORY + "/" + apache.LOG, fd)
        finally:
            os.close(fd)


@contextlib.contextmanager
def root_host():
    files = generation.Files()
    try:
        yield RootHost(files)
    finally:
        files.close()


class ApprovedDeniedObserver:
    """One coordinator-compatible, read-only API. No write or reload operations."""

    def __init__(self, policy=None, *, host_factory=root_host, observer_factory=apache.Observer):
        self.policy = policy
        self.host_factory = host_factory
        self.observer_factory = observer_factory

    def assert_available(self):
        if self.policy is None or self.policy.role != "root" or os.geteuid() != 0:
            raise apache.ObservationRefused("apache_observer_unavailable")
        self.policy.assert_enabled()

    def observe_disabled(self, number, manifest_sha256, selector):
        self.assert_available()
        apache.validate_marker(number, manifest_sha256)
        if type(selector) is not generation.Owned or selector.path != generation.SELECTOR:
            raise apache.ObservationRefused("apache_observer_selector")

        with self.host_factory() as host:
            selected = host.snapshot(generation.SELECTOR, 0o644)
            if selected != selector:
                raise apache.ObservationRefused("apache_observer_selector_changed")
            approval = host.snapshot(APPROVAL, 0o600)
            approved = approved_profile(approval.raw, number, manifest_sha256, generation.digest(selector.raw))
            manifest = host.snapshot(f"{generation.GENERATIONS}/{number}/manifest.json", 0o600)
            if generation.digest(manifest.raw) != manifest_sha256:
                raise apache.ObservationRefused("apache_observer_manifest_digest")
            fragments = selected_fragments(host, manifest.raw, number, selector)
            staged = {path: host.snapshot(path, mode) for path, mode in PRIVATE_FILES.items()}
            if any(generation.digest(owned.raw) != approved["files"][path] for path, owned in staged.items()):
                raise apache.ObservationRefused("apache_observer_profile_digest")
            validate_config(staged[PROFILE].raw, approved["modules"])
            key = staged[COHORT_KEY].raw.decode("ascii").removesuffix("\n")
            if staged[COHORT_KEY].raw != key.encode("ascii") + b"\n":
                raise apache.ObservationRefused("apache_observer_key_encoding")
            expected = apache.render_probe_vhost(PROBE_PORT, LOG_DIRECTORY + "/" + apache.LOG,
                                                 number, manifest_sha256, cohort_key=key)
            if staged[SIDECAR].raw != expected:
                raise apache.ObservationRefused("apache_observer_sidecar")

            dependencies = {apache.APACHE: (0o755, approved["apache_sha256"])}
            dependencies.update((MODULE_ROOT + f"mod_{name}.so", (0o644, digest))
                                for name, digest in approved["modules"].items())
            observed = {path: host.dependency(path, mode) for path, (mode, _) in dependencies.items()}
            if any(observed[path][0] != digest for path, (_, digest) in dependencies.items()):
                raise apache.ObservationRefused("apache_observer_dependency_digest")
            expected_modules = {path: identity[1:] for path, identity in observed.items() if path != apache.APACHE}
            state = unit_state(host.unit())
            pid = int(state["MainPID"])
            worker_uid = host.worker_uid()
            if host.loaded_modules(pid) != expected_modules:
                raise apache.ObservationRefused("apache_observer_loaded_modules")

            self.assert_available()
            with host.log_directory() as fd:
                observer = self.observer_factory(PROBE_PORT, fd, pid, worker_uid, PROFILE)
                cohort = observer.observe_cohort(number, manifest_sha256, key)
                if (type(cohort) is not apache.Cohort
                        or cohort.parent != (observer.boot_id, pid, observer.parent_identity[1])
                        or cohort.observed_by.generation != number
                        or cohort.observed_by.manifest_sha256 != manifest_sha256
                        or not any((worker.pid, worker.started) == (cohort.observed_by.pid, cohort.observed_by.started)
                                   and not worker.old for worker in cohort.workers)):
                    raise apache.ObservationRefused("apache_observer_cohort")
                observer.check_parent()
                if unit_state(host.unit()) != state:
                    raise apache.ObservationRefused("apache_observer_unit_changed")
                if host.worker_uid() != worker_uid or host.loaded_modules(pid) != expected_modules:
                    raise apache.ObservationRefused("apache_observer_runtime_changed")

            if any(host.dependency(path, mode) != observed[path] for path, (mode, _) in dependencies.items()):
                raise apache.ObservationRefused("apache_observer_dependency_changed")
            checked = [(selected, 0o644), (approval, 0o600), (manifest, 0o600)]
            checked.extend((staged[path], mode) for path, mode in PRIVATE_FILES.items())
            checked.extend((fragment, 0o644) for fragment in fragments)
            if any(host.snapshot(owned.path, mode) != owned for owned, mode in checked):
                raise apache.ObservationRefused("apache_observer_artifact_changed")
            self.assert_available()
        return generation.DisabledObservation(number, manifest_sha256, selector)
