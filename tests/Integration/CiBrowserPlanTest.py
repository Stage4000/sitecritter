"""Regression tests for conservative PR browser path selection."""
import importlib.util
import pathlib
import unittest

path = pathlib.Path(__file__).resolve().parents[2] / "bin/ci-browser-plan.py"
spec = importlib.util.spec_from_file_location("browser_plan", path)
mod = importlib.util.module_from_spec(spec)
spec.loader.exec_module(mod)


def entry(path, mode=b"100644", operation=b"M"):
    return b":100644 " + mode + b" abcd abcd " + operation + b"\0" + path + b"\0"


class BrowserPlanTest(unittest.TestCase):
    def test_docs_and_unit_only_keep_baseline(self):
        for diff in (b"", entry(b"tests/Unit/InvoiceTest.php"), entry(b"docs/usage.md")):
            self.assertEqual([], mod.classify(diff))

    def test_areas_union_without_unrelated_support(self):
        result = mod.classify(entry(b"src/Services/StatisticsAggregate.php")
                              + entry(b"views/customer/store-products.php"))
        self.assertIn("standard/Browser A", result)
        self.assertIn("compatibility/Browser C", result)
        self.assertNotIn("standard/Browser Support", result)
        self.assertEqual(sorted(set(result)), result)

    def test_support_keeps_both_browser_profiles(self):
        result = mod.classify(entry(b"src/Services/SupportDeskAuthorization.php"))
        self.assertTrue(mod.SUPPORT.issubset(result))

    def test_shared_and_unknown_files_fail_safe(self):
        for path in (b".github/workflows/lint.yml", b"src/Application.php", b"public/assets/app.css",
                     b"tests/bootstrap.php", b"migrations/100_new.sql", b"tests/Browser/StoreWorkflowTest.mjs",
                     b"src/Services/new.php", b"docs/executable.php", b"views/customer/service-detail.php"):
            self.assertEqual(mod.FULL, mod.classify(entry(path)), path)

    def test_malformed_or_unusual_git_metadata_runs_full(self):
        for diff in (b"truncated", entry(b"docs/guide.md", b"120000"),
                     entry(b"docs/guide.md", b"100755"), entry(b"docs/guide.md", operation=b"R100"),
                     entry(b"docs/a\n.md"), entry(b"docs/\xff.md")):
            self.assertEqual(mod.FULL, mod.classify(diff))

    def test_shared_path_cannot_be_overridden_by_known_path(self):
        self.assertEqual(mod.FULL, mod.classify(entry(b"src/Services/BackupSnapshot.php")
                                                + entry(b"src/Http/Router.php")))


if __name__ == "__main__":
    unittest.main()
