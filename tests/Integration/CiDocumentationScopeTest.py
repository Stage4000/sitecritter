"""Exercise the CI documentation gate using real commit trees."""

from pathlib import Path
import subprocess
import sys
import tempfile
import unittest

CLASSIFIER = Path(__file__).resolve().parents[2] / "bin" / "ci-docs-only.py"


class DocumentationScopeTest(unittest.TestCase):
    def git(self, *args):
        return subprocess.check_output(["git", "-C", str(self.root), *args], text=True).strip()

    def put(self, path, body="updated\n"):
        file = self.root / path
        file.parent.mkdir(parents=True, exist_ok=True)
        file.write_text(body, encoding="utf-8")
        return file

    def commit(self):
        self.git("add", "-A")
        self.git("commit", "-qm", "fixture")
        return self.git("rev-parse", "HEAD")

    def setUp(self):
        directory = tempfile.TemporaryDirectory()
        self.addCleanup(directory.cleanup)
        self.root = Path(directory.name)
        self.git("init", "-q")
        self.git("config", "user.name", "CI fixture")
        self.git("config", "user.email", "ci@example.test")
        self.git("config", "core.filemode", "true")
        self.git("config", "commit.gpgsign", "false")
        self.put("docs/guide.md", "original\n")
        self.put("src/Example.php", "<?php\n")
        self.base = self.commit()

    def classify(self, expected, base=None, head="HEAD"):
        result = subprocess.run(
            [sys.executable, str(CLASSIFIER), base or self.base, head],
            cwd=self.root, capture_output=True, check=False,
        )
        self.assertEqual(result.returncode, 0 if expected else 1, result.stderr.decode())

    def test_markdown_add(self):
        self.put("docs/another-guide.md")
        self.classify(True, head=self.commit())

    def test_markdown_modify(self):
        self.put("docs/guide.md")
        self.classify(True, head=self.commit())

    def test_markdown_delete(self):
        (self.root / "docs/guide.md").unlink()
        self.classify(True, head=self.commit())

    def test_mixed_diff(self):
        self.put("docs/guide.md")
        self.put("src/Example.php")
        self.classify(False, head=self.commit())

    def test_does_not_ignore_earlier_branch_code(self):
        self.put("src/Example.php")
        code = self.commit()
        self.put("docs/guide.md")
        head = self.commit()
        self.classify(True, base=code, head=head)
        self.classify(False, head=head)

    def test_contract_fixture_and_non_markdown(self):
        self.put("docs/contracts/example.md")
        self.put("docs/contract.json", "{}\n")
        self.classify(False, head=self.commit())

    def test_code_renamed_into_docs_is_not_documentation_only(self):
        self.git("mv", "src/Example.php", "docs/example.md")
        self.classify(False, head=self.commit())

    def test_unusual_name_is_not_documentation_only(self):
        self.put("docs/looks-safe\n.php.md")
        self.classify(False, head=self.commit())

    def test_executable_is_not_documentation_only(self):
        self.put("docs/guide.md").chmod(0o755)
        self.classify(False, head=self.commit())

    def test_symlink_is_not_documentation_only(self):
        (self.root / "docs/link.md").symlink_to("../src/Example.php")
        self.classify(False, head=self.commit())

    def test_workflow_changes_run_everything(self):
        self.put(".github/workflows/example.yml")
        self.classify(False, head=self.commit())

    def test_empty_diff_is_not_documentation_only(self):
        self.classify(False)

    def test_missing_base_runs_everything(self):
        self.classify(False, base="missing-base")


if __name__ == "__main__":
    unittest.main()
