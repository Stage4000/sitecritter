#!/usr/bin/env python3
"""Collect reviewed, rootless component evidence; never authorize native hosting."""
import argparse
import datetime
import hashlib
import json
import os
from pathlib import Path
import platform
import re
import selectors
import shutil
import signal
import stat
import subprocess
import sys
import tempfile
import time

REVIEW_BASE = "ec6e876187b2ee67eaa997ba25f94bebdd8fb5f6"
ROOT = Path(__file__).resolve().parents[2]
OWN_FILES = {
    "tests/Integration/NativePilotEvidence.py",
    "tests/Integration/NativePilotEvidenceTest.py",
    "docs/native-single-server-pilot-acceptance.md",
}
FORMAT = "sitecritter-native-pilot-component-evidence-v1"
TIMEOUT = 180
LOG_LIMIT = 8 * 1024 * 1024
CLEANUP_GRACE = 1
PYTHON_SUITES = (
    ("admission-model", "NativeAdmissionTest.py", 10, "synthetic authority/readiness; no protected authorizer"),
    ("fastcgi-framing", "FastCgiAdmissionTest.py", 6, "owned socketpairs; no PHP/FPM execution"),
    ("fpm-lifecycle-model", "FpmLifecycleTest.py", 32, "fake privileged effects/process observations; owned journals"),
    ("composition-model", "NativeCompositionTest.py", 39, "fake installation/policy; no host installation"),
    ("sqlite-recovery", "CustomSiteRecoveryTest.py", 17, "stopped synthetic files/SQLite, loopback HTTP, separate restore target"),
    ("php-sqlite-migration", "CustomSiteMigrationRehearsalTest.py", 1, "real CLI/PDO PHP and SQLite; separate previous-version restore; no native isolation"),
)
PHP_FILES = (
    "tests/Unit/PhpFpmPoolConfigTest.php",
    "tests/Unit/ApacheSiteConfigTest.php",
    "tests/Unit/ApacheAdmissionConfigTest.php",
)
LIFECYCLE_PHP_FILES = ("tests/Unit/HostingRuntimeIntegrationTest.php",)
PROTECTED_GATES = {
    "disposable_vm_boundary": "Not attested or authorized here. Root/opt-in and a loopback address do not prove a disposable off-network VM.",
    "real_native_php_mariadb_isolation": "No accepted two-tenant UID/chroot/FPM/socket/SQL/process isolation run on a protected appliance.",
    "current_primary_and_root_admission": "Model/framing tests do not establish actual primary SQL authority, protected root leases and accepted frontend observations together.",
    "application_suspend_reactivate_delivery": "Source/model holds are not an application job -> current admission -> real frontend deny/reactivate/reboot proof.",
    "custom_site_native_recovery_integration": "Application backup/restore scopes are Builder-only (metadata/checked release); raw custom files/databases are not admitted. Offline fixture recovery is not protected native integration.",
    "operator_commissioning": "Clean install/reboot, resource/network limits, interruption reconciliation and operator acceptance remain protected gates.",
}


class Refused(RuntimeError):
    pass


class CollectionInterrupted(RuntimeError):
    def __init__(self, signum):
        self.signum = signum
        super().__init__("Collection interrupted; incomplete evidence is not accepted.")


def interrupt_collection(signum, _frame):
    raise CollectionInterrupted(signum)


def encoded(value):
    return (json.dumps(value, sort_keys=True, indent=2) + "\n").encode()


def sha(data):
    return hashlib.sha256(data).hexdigest()


def file_sha(path):
    digest = hashlib.sha256()
    with path.open("rb") as stream:
        for chunk in iter(lambda: stream.read(65536), b""):
            digest.update(chunk)
    return digest.hexdigest()


def git(*args):
    env = {"PATH": os.defpath, "LANG": "C.UTF-8", "GIT_OPTIONAL_LOCKS": "0"}
    return subprocess.check_output(
        ["git", "-c", "core.fsmonitor=false", *args], cwd=ROOT, env=env, stderr=subprocess.PIPE)


def reviewed_source():
    """Refuse unreviewed fixture/import changes BEFORE executing anything."""
    if git("status", "--porcelain", "--untracked-files=all").strip():
        raise Refused("Use a clean local commit containing only the collector handoff.")
    if git("ls-files", "--others", "--ignored", "--exclude-standard", "-z"):
        raise Refused("Ignored extra files may not supplement the reviewed execution closure.")
    rows = git("ls-tree", "-r", "-z", REVIEW_BASE).split(b"\0")
    files = {}
    baseline_paths = set()
    for row in rows:
        if not row:
            continue
        header, name = row.split(b"\t", 1)
        mode, kind, oid = header.decode().split()
        relative = name.decode()
        path = ROOT / relative
        if kind != "blob" or mode not in ("100644", "100755") or path.is_symlink() or not path.is_file():
            raise Refused("Reviewed source must remain regular repository files: " + relative)
        data = path.read_bytes()
        actual = hashlib.sha1(b"blob " + str(len(data)).encode() + b"\0" + data).hexdigest()
        if relative not in OWN_FILES and actual != oid:
            raise Refused("Reviewed baseline changed; inspect before refreshing the pin: " + relative)
        files[relative] = sha(data)
        baseline_paths.add(relative)
    current = set(git("ls-files", "-z").decode().strip("\0").split("\0"))
    if current != baseline_paths:
        raise Refused("The reviewed source inventory changed; only the collector, self-test and runbook may differ.")
    for relative in OWN_FILES:
        path = ROOT / relative
        if path.is_symlink() or not path.is_file():
            raise Refused("Collector source is not a regular file.")
        files[relative] = sha(path.read_bytes())
    return {"revision": git("rev-parse", "HEAD").decode().strip(),
            "tree": git("rev-parse", "HEAD^{tree}").decode().strip(),
            "review_base": REVIEW_BASE, "files": dict(sorted(files.items()))}


def output_directory(path):
    path = Path(path)
    if not path.is_absolute() or path.exists() or path.is_symlink():
        raise Refused("Output must be a new absolute directory; previous evidence is never overwritten.")
    parent = path.parent
    if parent.resolve(strict=True) != parent or parent.is_symlink():
        raise Refused("Output parent must be canonical.")
    info = parent.stat()
    if not stat.S_ISDIR(info.st_mode) or info.st_uid != os.geteuid() or info.st_mode & 0o022:
        raise Refused("Output parent must be owned by the current user and not group/world writable.")
    if path.is_relative_to(ROOT):
        raise Refused("Keep collected evidence outside the source checkout.")
    path.mkdir(mode=0o700)
    return path


def php_command(binary, files=PHP_FILES):
    # Execute the existing closure arrays, not a second implementation of their assertions.
    code = 'require "tests/bootstrap.php"; $pass=0; $fail=0; '
    code += 'foreach (' + '[' + ','.join(json.dumps(p) for p in files) + ']' + ' as $file) {'
    code += 'foreach (require $file as $name=>$case) { try {$case(); $pass++; echo "PASS $name\\n";} '
    code += 'catch(Throwable $e) {$fail++; echo "FAIL $name: ".$e->getMessage()."\\n";} }} '
    code += 'echo "NATIVE_PILOT_FIXTURE_RESULT=".json_encode(["tests"=>$pass+$fail,"pass"=>$pass,"fail"=>$fail,"skipped"=>0])."\\n"; exit($fail?1:0);'
    return [binary, "-d", "display_errors=stderr", "-d", "error_reporting=32767", "-r", code]


def python_command(file):
    # Some reviewed fixtures import a sibling. -I deliberately removes the script
    # directory; add only the pinned Integration directory, never PYTHONPATH/cwd.
    bootstrap = ('import runpy,sys; from pathlib import Path; '
        'script=Path.cwd()/"tests"/"Integration"/sys.argv[1]; '
        'sys.path.insert(0,str(script.parent)); sys.argv=[str(script),"-v"]; '
        'runpy.run_path(str(script),run_name="__main__")')
    return [sys.executable, "-I", "-S", "-B", "-c", bootstrap, file]


def unchanged_source(expected):
    try:
        return reviewed_source() == expected
    except (Refused, OSError, subprocess.CalledProcessError):
        return False


def classify(stdout, stderr, returncode, expected, parser):
    text = stdout + "\n" + stderr
    if returncode != 0:
        return {"status": "fail", "reason": "fixture_exit", "exit_code": returncode}
    if "UNVERIFIED" in text or re.search(r"OK\s*\(skipped=", text):
        return {"status": "unverified", "reason": "skipped_or_unverified", "exit_code": returncode}
    if parser == "unittest":
        counts = re.findall(r"(?m)^Ran (\d+) tests? in ", text)
        if len(counts) != 1 or int(counts[0]) != expected or not re.search(r"(?m)^OK\s*$", text):
            return {"status": "fail", "reason": "missing_or_changed_test_count", "exit_code": returncode}
        count = int(counts[0])
    else:
        values = re.findall(r"(?m)^NATIVE_PILOT_FIXTURE_RESULT=(.*)$", stdout)
        try:
            value = json.loads(values[0]) if len(values) == 1 else {}
        except json.JSONDecodeError:
            value = {}
        if value != {"tests": expected, "pass": expected, "fail": 0, "skipped": 0} or not all(type(v) is int for v in value.values()):
            return {"status": "fail", "reason": "invalid_php_result", "exit_code": returncode}
        count = expected
    return {"status": "pass", "tests": count, "pass": count, "fail": 0, "skipped": 0, "exit_code": 0}


def owned_group_exists(process):
    # Only the session/group created by our own Popen(start_new_session=True).
    # Never signal the collector's group, a supplied group or an ambiguous PID.
    if type(process.pid) is not int or process.pid <= 1 or process.pid == os.getpgrp():
        return None
    try:
        os.killpg(process.pid, 0)
        return True
    except ProcessLookupError:
        return False
    except OSError:
        return None


def stop_owned_group(process):
    """Reap the leader AND verify its whole owned group is gone, or refuse."""
    for requested_signal in (signal.SIGTERM, signal.SIGKILL):
        process.poll()
        exists = owned_group_exists(process)
        if exists is None:
            return False
        if not exists:
            return process.poll() is not None
        try:
            os.killpg(process.pid, requested_signal)
        except ProcessLookupError:
            return process.poll() is not None
        except OSError:
            return False
        deadline = time.monotonic() + CLEANUP_GRACE
        while time.monotonic() < deadline:
            process.poll()
            exists = owned_group_exists(process)
            if exists is None:
                return False
            if not exists:
                return process.poll() is not None
            time.sleep(0.01)
    return False


def run_suite(out, env, name, command, expected, scope, parser="unittest"):
    stdout = out / "logs" / (name + ".stdout.log")
    stderr = out / "logs" / (name + ".stderr.log")
    failure = None
    cleanup = False
    sizes = [0, 0]
    with stdout.open("wb") as first, stderr.open("wb") as second:
        process = subprocess.Popen(command, cwd=ROOT, env=env, stdin=subprocess.DEVNULL,
            stdout=subprocess.PIPE, stderr=subprocess.PIPE, start_new_session=True, bufsize=0)
        try:
            with selectors.DefaultSelector() as selected:
                for index, (stream, target) in enumerate(((process.stdout, first), (process.stderr, second))):
                    os.set_blocking(stream.fileno(), False)
                    selected.register(stream, selectors.EVENT_READ, (index, target))
                deadline = time.monotonic() + TIMEOUT
                while selected.get_map() or process.poll() is None:
                    if time.monotonic() >= deadline:
                        failure = "fixture_timeout"
                        break
                    if process.poll() is not None and owned_group_exists(process) is not False:
                        failure = "fixture_descendants_after_exit"
                        break
                    for key, _ in selected.select(timeout=0.05):
                        try:
                            chunk = os.read(key.fd, 65536)
                        except BlockingIOError:
                            continue
                        if not chunk:
                            selected.unregister(key.fileobj)
                            continue
                        index, target = key.data
                        remaining = LOG_LIMIT - sizes[index]
                        retained = chunk[:remaining]
                        target.write(retained)
                        sizes[index] += len(retained)
                        if len(chunk) > remaining:
                            failure = "fixture_output_exceeds_bound"
                            break
                    if failure:
                        break
        finally:
            try:
                cleanup = stop_owned_group(process)
            finally:
                process.stdout.close()
                process.stderr.close()
    if not cleanup:
        result = {"status": "fail", "reason": "fixture_cleanup_unconfirmed", "exit_code": process.returncode,
                  "capture_failure": failure}
    elif failure:
        result = {"status": "fail", "reason": failure, "exit_code": process.returncode}
    else:
        result = classify(stdout.read_text(errors="replace"), stderr.read_text(errors="replace"), process.returncode, expected, parser)
    result.update(name=name, command=command, expected_cases=expected, scope=scope,
                  owned_process_group_removed=cleanup, retained_log_bytes=sizes,
                  logs={p.relative_to(out).as_posix(): file_sha(p) for p in (stdout, stderr)})
    return result


def decision(suites, source_unchanged):
    passed = source_unchanged and bool(suites) and all(s["status"] == "pass" for s in suites)
    failed = not source_unchanged or any(s["status"] == "fail" for s in suites)
    return {"pilot_accepted": False, "status": "FIXTURE_FAILURE" if failed else "BLOCKED_PROTECTED_GATES",
            "safe_fixture_checks_passed": passed, "source_unchanged": source_unchanged,
            "passed_fixture_cases": sum(s.get("pass", 0) for s in suites),
            "protected_gates": PROTECTED_GATES, "exit_code": 1 if failed else 3}


def collect(path):
    if os.geteuid() == 0:
        raise Refused("Never run this component collector as root or through sudo.")
    before = reviewed_source()
    out = output_directory(path)
    (out / "logs").mkdir(mode=0o700)
    suites = []
    with tempfile.TemporaryDirectory(prefix="sc-native-pilot-evidence-") as private:
        env = {"PATH": os.defpath, "LANG": "C.UTF-8", "LC_ALL": "C.UTF-8",
               "PYTHONDONTWRITEBYTECODE": "1", "PYTHONNOUSERSITE": "1", "TMPDIR": private}
        php = shutil.which("php", path=os.defpath)
        commands = [(name, python_command(file), count, scope, "unittest") for name, file, count, scope in PYTHON_SUITES]
        if php:
            commands.extend([
                ("php-renderers", php_command(php), 12,
                 "Existing pure PHP renderer/default-unavailable cases; no PHP/FPM/Apache service or SQL server", "php"),
                ("application-lifecycle-model", php_command(php, LIFECYCLE_PHP_FILES), 17,
                 "Real Application/queue/SQLite intent handling with fake runtime/mail/Builder; not native serving or enforcement", "php"),
            ])
        for name, command, count, scope, parser in commands:
            if not unchanged_source(before):
                suites.append({"name": name, "status": "fail", "reason": "source_changed_before_launch"})
                break
            suites.append(run_suite(out, env, name, command, count, scope, parser))
            if not suites[-1]["owned_process_group_removed"]:
                break
        if php and all(s.get("owned_process_group_removed", True) for s in suites) and unchanged_source(before):
            probe = subprocess.run([php, "-r", 'echo json_encode(["version"=>PHP_VERSION,"pdo_mysql"=>extension_loaded("pdo_mysql"),"pdo_sqlite"=>extension_loaded("pdo_sqlite")]);'],
                env=env, capture_output=True, timeout=10, check=True)
            php_runtime = json.loads(probe.stdout)
        elif not php:
            suites.append({"name": "php-renderers", "status": "unavailable", "reason": "php_cli_missing"})
            suites.append({"name": "application-lifecycle-model", "status": "unavailable", "reason": "php_cli_missing"})
            php_runtime = None
        else:
            php_runtime = None  # No further process after uncertain cleanup/source drift.
    unchanged = unchanged_source(before)
    result = decision(suites, unchanged)
    manifest = {"format": FORMAT, "completed_at": datetime.datetime.now(datetime.timezone.utc).isoformat(),
        "source": before, "collector_files": sorted(OWN_FILES), "uid": os.geteuid(),
        "runtime": {"python": platform.python_version(), "python_executable": str(Path(sys.executable).resolve()),
                    "php_cli": php_runtime, "php_fpm": any(shutil.which(n, path=os.defpath) for n in ("php-fpm", "php-fpm8.3", "php-fpm8.4")),
                    "docker": bool(shutil.which("docker", path=os.defpath)), "podman": bool(shutil.which("podman", path=os.defpath))},
        "scenario": "synthetic existing custom site without Builder; reusable independent components, not one protected native journey",
        "network": "Reviewed fixtures only: socketpairs/owned local files and loopback HTTP. No off-network VM enclosure is attested.",
        "mariadb": "Not contacted: no proven dedicated disposable3307 endpoint; no fallback to the live server.",
        "temporary_fixture_workspace_removed": not Path(private).exists(), "credential_environment_inherited": False,
        "billing_and_enrollment": "Not tested by this collector; billing or enrollment state cannot establish native pilot acceptance or activation.", "suites": suites}
    (out / "manifest.json").write_bytes(encoded(manifest))
    (out / "decision.json").write_bytes(encoded(result))
    files = {p.relative_to(out).as_posix(): file_sha(p) for p in sorted(out.rglob("*")) if p.is_file()}
    (out / "receipt.json").write_bytes(encoded({"format": FORMAT, "files": files,
        "authority": "Local integrity receipt only; not an independently trusted root lease or activation permission."}))
    return out, result


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--output", required=True, help="New absolute directory under a private, owned parent outside the checkout")
    args = parser.parse_args(argv)
    os.umask(0o022)
    previous = {sig: signal.getsignal(sig) for sig in (signal.SIGINT, signal.SIGTERM)}
    try:
        for sig in previous:
            signal.signal(sig, interrupt_collection)
        out, result = collect(args.output)
    except CollectionInterrupted as error:
        print("INTERRUPTED: " + str(error), file=sys.stderr)
        return 128 + error.signum
    except (Refused, OSError, subprocess.CalledProcessError) as error:
        print("REFUSED: " + str(error), file=sys.stderr)
        return 2
    finally:
        for sig, handler in previous.items():
            signal.signal(sig, handler)
    print(json.dumps({"output": str(out), **result}, sort_keys=True))
    return result["exit_code"]


if __name__ == "__main__":
    raise SystemExit(main())
