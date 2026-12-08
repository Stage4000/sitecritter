"""Exercise exact-head cancellation with fake GitHub status and API evidence."""
import copy
import importlib.util
import pathlib
import unittest
from urllib.error import HTTPError

path = pathlib.Path(__file__).resolve().parents[2] / "bin/ci-fail-fast.py"
spec = importlib.util.spec_from_file_location("fail_fast", path)
mod = importlib.util.module_from_spec(spec)
spec.loader.exec_module(mod)
SHA = "a" * 40
OTHER = "b" * 40
REPO = {"id": 23, "full_name": "owner/repo"}
PR = {"number": 19, "state": "open", "base": {"ref": "main", "repo": REPO},
      "head": {"ref": "stage4000/example", "sha": SHA, "repo": REPO}}
BRANCH = PR["head"]["ref"]


def action(run_id, path=mod.CI, event="push", **overrides):
    return dict(id=run_id, path=path, event=event, run_attempt=1, head_repository=REPO,
                head_sha=SHA, head_branch=BRANCH, status="in_progress", conclusion=None,
                created_at="2026-12-08T17:00:00Z") | overrides


def check(name="Psalm", **overrides):
    return dict(name=name, head_sha=SHA, app={"slug": mod.SCANNER}, status="completed",
                conclusion="failure", check_suite={"id": 801}, completed_at="2026-12-08T17:01:00Z") | overrides


class FakeApi:
    def __init__(self, runs=(), checks=(), current=PR, latest=None, cancel_error=None):
        self.runs, self.checks, self.current = list(runs), list(checks), current
        self.latest, self.cancel_error = latest or {}, cancel_error
        self.calls = []
        self.posts = []

    def call(self, path, params=None, method="GET"):
        self.calls.append((path, params, method))
        if method == "POST":
            if self.cancel_error:
                raise self.cancel_error
            self.posts.append(path)
            return 202
        if path == "/pulls":
            return [PR]
        if path == "/pulls/19":
            return self.current
        if path == "/actions/runs":
            return {"workflow_runs": self.runs}
        if path.startswith("/actions/runs/"):
            n = int(path.rsplit("/", 1)[-1])
            return self.latest.get(n, next(r for r in self.runs if r["id"] == n))
        if path.endswith("/check-runs"):
            return {"check_runs": self.checks}
        raise AssertionError(path)


class FailFastTests(unittest.TestCase):
    def workflow(self, source, api):
        return mod.run({"repository": REPO, "workflow_run": source}, "workflow_run", api, lambda _: None)

    def test_failure_cancels_only_running_and_queued_allowlisted_siblings(self):
        source = action(1, status="completed", conclusion="failure")
        api = FakeApi([
            source, action(2, mod.PSALM, "pull_request"), action(3, mod.CODEQL, "dynamic",
                head_branch="refs/pull/19/head", status="queued"),
            action(4, mod.RECOVERY, "pull_request", status="completed"), action(5, head_sha=OTHER),
            action(6, head_branch="stage4000/not-this-pr"), action(7, event="workflow_dispatch"),
            action(8, ".github/workflows/release.yml"), action(9, run_attempt=2),
            action(10, head_repository={"id": 24}), action(11, mod.CODEQL, "dynamic", head_branch="refs/pull/90/head"),
            action(12, event="schedule"), action(13, mod.NATIVE, "pull_request"),
        ])
        self.assertEqual([2, 3, 13], self.workflow(source, api))
        self.assertEqual([f"/actions/runs/{n}/cancel" for n in (2, 3, 13)], api.posts)
        self.assertIn(("/actions/runs", {"head_sha": SHA, "per_page": 100}, "GET"), api.calls)

    def test_psalm_sarif_failure_counts_even_when_upload_workflow_passed(self):
        source = action(1, mod.PSALM, "pull_request", status="completed", conclusion="success")
        api = FakeApi([action(2)], [check()])
        self.assertEqual([2], self.workflow(source, api))

    def test_codeql_ref_and_security_verdict_bind_the_exact_pr(self):
        source = action(1, mod.CODEQL, "dynamic", status="completed", conclusion="success",
                        head_branch="refs/pull/19/head")
        api = FakeApi([action(2)], [check("CodeQL")])
        self.assertEqual([2], self.workflow(source, api))

    def test_security_suite_only_acts_on_real_exact_app_owned_reports(self):
        suite = {"app": {"slug": mod.SCANNER}, "id": 801, "status": "completed",
                 "head_sha": SHA, "head_branch": BRANCH, "conclusion": "failure"}
        bad = [check("Unrelated"), check(app={"slug": "github-actions"}), check(head_sha=OTHER),
               check(check_suite={"id": 802}), check(conclusion="success")]
        api = FakeApi([action(2)], bad)
        self.assertEqual([], mod.run({"repository": REPO, "check_suite": suite}, "check_suite", api))
        api = FakeApi([action(2)], bad + [check("CodeQL")])
        self.assertEqual([2], mod.run({"repository": REPO, "check_suite": suite}, "check_suite", api))

    def test_success_report_or_preexisting_failure_never_cancels(self):
        source = action(1, mod.PSALM, "pull_request", status="completed", conclusion="success")
        old = check(completed_at="2026-12-08T16:00:00Z")
        api = FakeApi([action(2)], [old, check(conclusion="success")])
        self.assertEqual([], self.workflow(source, api))
        self.assertEqual([], api.posts)

    def test_new_head_or_closed_or_non_main_pr_is_not_cancelled(self):
        source = action(1, status="completed", conclusion="failure")
        for update in ({"state": "closed"}, {"base": PR["base"] | {"ref": "test"}},
                       {"head": PR["head"] | {"sha": OTHER}}, {"head": PR["head"] | {"repo": {"id": 42}}}):
            api = FakeApi([action(2)], current=copy.deepcopy(PR) | update)
            self.assertEqual([], self.workflow(source, api))
            self.assertEqual([], api.posts)

    def test_cancelled_skipped_manual_fork_rerun_and_main_are_not_sources(self):
        cases = [
            action(1, status="completed", conclusion="cancelled"),
            action(1, status="completed", conclusion="skipped"),
            action(1, status="completed", conclusion="failure", event="workflow_dispatch"),
            action(1, status="completed", conclusion="failure", head_repository={"id": 44}),
            action(1, status="completed", conclusion="failure", run_attempt=2),
            action(1, status="completed", conclusion="failure", head_branch="main"),
        ]
        for source in cases:
            api = FakeApi([action(2)])
            self.assertEqual([], self.workflow(source, api))
            self.assertEqual([], api.posts)

    def test_no_cancel_when_sibling_finished_or_deliberately_reran(self):
        source = action(1, status="completed", conclusion="failure")
        api = FakeApi([action(2), action(3)], latest={2: action(2, status="completed"),
                     3: action(3, run_attempt=2)})
        self.assertEqual([], self.workflow(source, api))
        self.assertEqual([], api.posts)

    def test_normal_cancel_conflict_is_benign_but_auth_errors_fail(self):
        source = action(1, status="completed", conclusion="failure")
        for status in (409, 403):
            error = HTTPError("https://example.invalid", status, "fixture", {}, None)
            api = FakeApi([action(2)], cancel_error=error)
            if status == 409:
                self.assertEqual([], self.workflow(source, api))
            else:
                with self.assertRaises(HTTPError):
                    self.workflow(source, api)


if __name__ == "__main__":
    unittest.main()
