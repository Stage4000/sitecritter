"""Cancel only allow-listed CI on the exact current in-repo pull request head."""
import json
import os
import re
import sys
import time
from datetime import datetime
from urllib.error import HTTPError
from urllib.parse import urlencode
from urllib.request import Request, urlopen

CI = ".github/workflows/lint.yml"
PSALM = ".github/workflows/psalm.yml"
CODEQL = "dynamic/github-code-scanning/codeql"
NATIVE = ".github/workflows/native-tenant-http-smoke.yml"
RECOVERY = ".github/workflows/mariadb-recovery.yml"
PATH_EVENTS = {
    CI: {"push"}, PSALM: {"pull_request"}, CODEQL: {"dynamic", "pull_request"},
    NATIVE: {"pull_request"}, RECOVERY: {"pull_request"},
}
REPORTED_BY = {PSALM: "Psalm", CODEQL: "CodeQL"}
FAILURES = {"failure", "timed_out", "startup_failure"}
ACTIVE = {"queued", "in_progress", "requested", "waiting", "pending"}
SCANNER = "github-advanced-security"


def same_repository(value, repo_id):
    return type(repo_id) is int and isinstance(value, dict) and value.get("id") == repo_id


def good_sha(sha):
    return isinstance(sha, str) and re.fullmatch(r"[0-9a-f]{40}", sha) is not None


def positive_id(value):
    return type(value) is int and value > 0


def is_candidate_run(run, repo_id):
    return (run.get("event") in PATH_EVENTS.get(run.get("path"), ())
            and run.get("run_attempt") == 1 and positive_id(run.get("id"))
            and same_repository(run.get("head_repository"), repo_id))


def report_failed(check, sha, names, suite_id=None, since=None):
    if (check.get("head_sha") != sha or check.get("status") != "completed"
            or check.get("conclusion") not in FAILURES or check.get("name") not in names
            or (check.get("app") or {}).get("slug") != SCANNER):
        return False
    if suite_id is not None and (check.get("check_suite") or {}).get("id") != suite_id:
        return False
    if since is not None:
        try:
            parse = lambda value: datetime.fromisoformat(value.replace("Z", "+00:00"))
            return parse(check["completed_at"]) >= parse(since)
        except (AttributeError, KeyError, TypeError, ValueError):
            return False
    return True


def ref_number(ref):
    match = re.fullmatch(r"refs/pull/([1-9][0-9]*)/(?:head|merge)", ref) if isinstance(ref, str) else None
    return int(match.group(1)) if match else None


def safe_pr(pr, repo_id, sha):
    base, head = pr.get("base") or {}, pr.get("head") or {}
    return (pr.get("state") == "open" and positive_id(pr.get("number"))
            and base.get("ref") == "main" and same_repository(base.get("repo"), repo_id)
            and head.get("ref") not in (None, "", "main") and head.get("sha") == sha
            and same_repository(head.get("repo"), repo_id))


def branch_matches(run, pr):
    ref = run.get("head_branch")
    return ref == pr["head"]["ref"] or (run.get("path") == CODEQL and ref_number(ref) == pr["number"])


def sibling_ids(runs, source_id, pr, repo_id, sha):
    return sorted({
        run["id"] for run in runs
        if is_candidate_run(run, repo_id) and run["id"] != source_id and run.get("head_sha") == sha
        and run.get("status") in ACTIVE and branch_matches(run, pr)
    })


class Api:
    def __init__(self, root, repo, token):
        if re.fullmatch(r"[a-zA-Z0-9_.-]+/[a-zA-Z0-9_.-]+", repo) is None:
            raise ValueError("Invalid repository")
        self.root = root.rstrip("/") + "/repos/" + repo
        self.headers = {"Authorization": "Bearer " + token, "Accept": "application/vnd.github+json",
                        "X-GitHub-Api-Version": "2022-11-28"}

    def call(self, path, params=None, method="GET"):
        url = self.root + path + ("?" + urlencode(params) if params else "")
        with urlopen(Request(url, headers=self.headers, method=method), timeout=15) as response:
            return json.load(response) if method == "GET" else response.status


def exact_pr(api, sha, ref, associations, repo):
    number = ref_number(ref)
    if number is None and not ref:
        numbers = {p.get("number") for p in associations if positive_id(p.get("number"))}
        number = numbers.pop() if len(numbers) == 1 else None
    if number is not None:
        try:
            pr = api.call(f"/pulls/{number}")
        except HTTPError as error:
            if error.code != 404:
                raise
            return None
        return pr if safe_pr(pr, repo["id"], sha) else None
    if not isinstance(ref, str) or not ref or ref == "main":
        return None
    owner = repo["full_name"].split("/", 1)[0]
    prs = api.call("/pulls", {"state": "open", "base": "main", "head": f"{owner}:{ref}", "per_page": 100})
    matches = [pr for pr in prs if safe_pr(pr, repo["id"], sha) and pr["head"]["ref"] == ref]
    return matches[0] if len(matches) == 1 else None


def matching_report(api, sha, workflow, sleeper):
    name = REPORTED_BY[workflow["path"]]
    since = workflow.get("created_at")
    if not isinstance(since, str):
        return False
    for delay in (0, 4, 8):
        if delay:
            sleeper(delay)
        checks = api.call(f"/commits/{sha}/check-runs", {"check_name": name, "filter": "latest", "per_page": 100})
        exact = [c for c in checks["check_runs"] if c.get("head_sha") == sha and c.get("name") == name
                 and (c.get("app") or {}).get("slug") == SCANNER]
        if any(report_failed(c, sha, {name}, since=since) for c in exact):
            return True
        if any(c.get("conclusion") == "success" and isinstance(c.get("completed_at"), str)
               and c["completed_at"] >= since for c in exact):
            return False
    return False


def run(event, kind, api, sleeper=time.sleep):
    repo = event["repository"]
    workflow = event.get("workflow_run", {})
    suite = event.get("check_suite", {})
    source_id = None
    if kind == "workflow_run":
        if not is_candidate_run(workflow, repo["id"]) or workflow.get("status") != "completed":
            return []
        if workflow.get("conclusion") not in FAILURES and not (
                workflow.get("conclusion") == "success" and workflow.get("path") in REPORTED_BY):
            return []
        source_id = workflow["id"]
        source = workflow
    elif kind == "check_suite":
        if ((suite.get("app") or {}).get("slug") != SCANNER or suite.get("status") != "completed"
                or suite.get("conclusion") not in FAILURES or not positive_id(suite.get("id"))):
            return []
        source = suite
    else:
        return []

    sha, ref = source.get("head_sha"), source.get("head_branch")
    if not good_sha(sha):
        return []
    pr = exact_pr(api, sha, ref, source.get("pull_requests") or [], repo)
    if not pr:
        return []
    if kind == "workflow_run" and not branch_matches(workflow, pr):
        return []
    if kind == "check_suite":
        suite_id = suite["id"]
        checks = api.call(f"/check-suites/{suite_id}/check-runs", {"filter": "latest", "per_page": 100})
        if not any(report_failed(c, sha, set(REPORTED_BY.values()), suite_id=suite_id) for c in checks["check_runs"]):
            return []
    elif workflow["conclusion"] == "success" and not matching_report(api, sha, workflow, sleeper):
        return []

    # A pull request updated or closed during security report publication must leave newer CI alone.
    current = api.call(f"/pulls/{pr['number']}")
    if not safe_pr(current, repo["id"], sha) or current["head"]["ref"] != pr["head"]["ref"]:
        return []
    runs = api.call("/actions/runs", {"head_sha": sha, "per_page": 100})["workflow_runs"]
    cancelled = []
    for run_id in sibling_ids(runs, source_id, current, repo["id"], sha):
        try:
            latest = api.call(f"/actions/runs/{run_id}")
            if sibling_ids([latest], source_id, current, repo["id"], sha) != [run_id]:
                continue
            api.call(f"/actions/runs/{run_id}/cancel", method="POST")
        except HTTPError as error:
            if error.code == 409:  # It finished after the read.
                continue
            raise
        cancelled.append(run_id)
    return cancelled


def main():
    with open(os.environ["GITHUB_EVENT_PATH"], encoding="utf-8") as f:
        event = json.load(f)
    if event["repository"]["full_name"] != os.environ["GITHUB_REPOSITORY"]:
        raise ValueError("Event repository does not match execution repository")
    api = Api(os.environ["GITHUB_API_URL"], os.environ["GITHUB_REPOSITORY"], os.environ["GH_TOKEN"])
    cancelled = run(event, os.environ["GITHUB_EVENT_NAME"], api)
    print("Cancelled same-head CI sibling run IDs:" if cancelled else "No eligible CI siblings were cancelled.", *cancelled)


if __name__ == "__main__":
    sys.exit(main())
