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
        self.assertIn("standard/Browser Support 3", result)
        self.assertEqual(sorted(set(result)), result)

    def test_connection_ux_keeps_its_suite_in_both_profiles_and_appearance(self):
        paths = (
            b"public/assets/site-connection.css",
            b"src/View/SiteConnectionGuidance.php",
            b"tests/Browser/SiteConnectionWorkspaceTest.mjs",
            b"tests/Unit/SiteConnectionGuidanceTest.php",
            b"views/customer/partials/site-connection-target.php",
            b"views/customer/site-connection.php",
        )
        self.assertEqual(
            ["compatibility/Browser B 2", "compatibility/Browser B 3", "compatibility/Browser C",
             "standard/Browser Appearance", "standard/Browser C"],
            mod.classify(b"".join(entry(path) for path in paths)),
        )

    def test_builder_related_paths_keep_the_relocated_compatibility_tests(self):
        for path in (
            b"src/Services/BuilderPage.php",
            b"views/customer/store-products.php",
            b"src/Services/SiteHealthChecklist.php",
            b"views/customer/blog-articles.php",
        ):
            with self.subTest(path=path):
                self.assertTrue(mod.C.issubset(mod.classify(entry(path))))

    def test_statistics_ux_keeps_its_suite_in_both_profiles_and_appearance(self):
        paths = (
            b"public/assets/statistics-filters.js",
            b"src/Services/StatisticsPeriod.php",
            b"tests/Browser/StatisticsTest.mjs",
            b"tests/Browser/statistics-day-cases.mjs",
            b"tests/Unit/StatisticsDayFocusTest.php",
            b"views/customer/partials/statistics-style.php",
            b"views/customer/statistics.php",
        )
        self.assertEqual(
            ["compatibility/Browser A", "standard/Browser A", "standard/Browser Appearance",
             "standard/Browser Support 3"],
            mod.classify(b"".join(entry(path) for path in paths)),
        )

    def test_mailbox_directory_keeps_full_customer_navigation_in_both_profiles(self):
        paths = (
            b"src/Services/EmailDirectorySearch.php",
            b"tests/Browser/CustomerServiceNavigationTest.mjs",
            b"tests/Unit/EmailDirectorySearchTest.php",
            b"tests/Unit/MailboxStorageReviewTest.php",
            b"views/customer/partials/mailbox-directory.php",
        )
        expected = ["compatibility/Browser A", "standard/Browser A", "standard/Browser Appearance",
                    "standard/Browser Support 3"]
        self.assertEqual(expected, mod.classify(b"".join(entry(path) for path in paths)))
        for owned in (paths[0], paths[1], paths[4]):
            self.assertEqual(expected, mod.classify(entry(owned)))
            self.assertEqual(mod.FULL, mod.classify(entry(owned, operation=b"D")))
            self.assertEqual(mod.FULL, mod.classify(entry(owned) + entry(b"views/customer/service-detail.php")))
        for shared in (b"src/Controllers/CustomerController.php", b"src/Services/SavedMailboxStorage.php",
                       b"tests/Browser/customer-service-navigation-fixture.php",
                       b"views/customer/partials/mailbox-actions.php"):
            self.assertEqual(mod.FULL, mod.classify(entry(shared)))

    def test_only_explicit_owned_paths_receive_reduced_browser_coverage(self):
        for path in (
            b"views/customer/partials/site-connection-provider.php",
            b"src/View/SiteConnectionShared.php",
            b"tests/Browser/statistics-fixture.php",
            b"public/assets/statistics-new-widget.js",
        ):
            with self.subTest(path=path):
                self.assertEqual(mod.FULL, mod.classify(entry(path)))
        known = b"tests/Browser/SiteConnectionWorkspaceTest.mjs"
        self.assertEqual(mod.FULL, mod.classify(entry(known, operation=b"D")))
        self.assertEqual(mod.FULL, mod.classify(entry(known, mode=b"100755")))
        self.assertEqual(mod.FULL, mod.classify(entry(known) + entry(b"src/Http/Router.php")))

    def test_support_keeps_both_browser_profiles(self):
        result = mod.classify(entry(b"src/Services/SupportDeskAuthorization.php"))
        self.assertTrue(mod.SUPPORT.issubset(result))
        self.assertNotIn("standard/Browser A", result, "Support-only scope does not enable full authoring.")

    def test_rebalanced_compatibility_support_lane_runs_in_every_relevant_scope(self):
        self.assertIn("compatibility/Browser C", mod.SUPPORT)
        for path in (
            b"src/Services/SupportDeskAuthorization.php",
            b"public/assets/support-inbox.js",
            b"views/customer/site-connection.php",
            b"src/Services/BuilderPage.php",
            b"views/customer/partials/site-health.php",
        ):
            with self.subTest(path=path):
                plan = mod.classify(entry(path))
                self.assertIn("compatibility/Browser B 2", plan)
                self.assertIn("compatibility/Browser C", plan)
                self.assertIn("compatibility/Browser B 3", plan)

    def test_compatibility_support_shard_one_follows_original_browser_b_scope(self):
        root = path.parents[1]
        lane = (root / '.github/workflows/ci-run-lane.yml').read_text()
        lint = (root / '.github/workflows/lint.yml').read_text()
        workflow = (root / '.github/workflows/ubuntu26-compatibility.yml').read_text()
        step = lane.split('      - name: Run compatibility SupportDesk shard 1\n', 1)
        self.assertEqual(2, len(step), 'Run the original shard on the new lane.')
        step_body = step[1].split('      - name:', 1)[0]
        self.assertIn("inputs.profile == 'compatibility' && inputs.lane == 'Browser B' && inputs.run_compat_support_1_suite", step_body)
        setup = lane.rsplit('      - name: Run browser suites in shard B\n', 1)[1].split('      - name:', 1)[0]
        self.assertIn("inputs.profile == 'compatibility' && (inputs.lane == 'Browser B')", setup)
        self.assertIn('npm install --ignore-scripts', setup)
        self.assertLess(lane.index(setup), lane.index(step_body))
        authoring = lane.split('      - name: Run compatibility Builder authoring and release\n', 1)[1].split('      - name:', 1)[0]
        self.assertIn("inputs.profile == 'compatibility' && inputs.lane == 'Browser B 2'", authoring)
        self.assertIn('BuilderProductAuthoringTest.mjs tests/Browser/BuilderAuthoringReleaseTest.mjs tests/Browser/PlatformIllustrationLayoutTest.mjs', authoring)
        self.assertIn("BUILDER_COMPAT_AUTHORING_SHARD: '1'", authoring)
        self.assertIn('BUILDER_COMPAT_AUTHORING_BATCH=1 node --test --test-concurrency=2 tests/Browser/BuilderProductAuthoringTest.mjs tests/Browser/BuilderAuthoringReleaseTest.mjs tests/Browser/PlatformIllustrationLayoutTest.mjs', authoring)
        self.assertIn('BUILDER_COMPAT_AUTHORING_BATCH=2 node --test tests/Browser/BuilderAuthoringReleaseTest.mjs', authoring)
        self.assertEqual(1, authoring.count('BuilderProductAuthoringTest.mjs'))
        self.assertEqual(1, authoring.count('PlatformIllustrationLayoutTest.mjs'))
        remainder = lane.split('      - name: Run remaining compatibility Builder authoring and release cases\n', 1)[1].split('      - name:', 1)[0]
        self.assertIn("inputs.profile == 'compatibility' && inputs.lane == 'Browser B 3'", remainder)
        self.assertIn("BUILDER_COMPAT_AUTHORING_SHARD: '2'", remainder)
        self.assertNotIn('BUILDER_COMPAT_AUTHORING_BATCH', remainder)
        self.assertIn('tests/Browser/BuilderAuthoringReleaseTest.mjs', remainder)
        self.assertNotIn('BuilderProductAuthoringTest.mjs', remainder)
        self.assertNotIn('PlatformIllustrationLayoutTest.mjs', remainder)
        library = lane.split('      - name: Run compatibility Builder section library\n', 1)[1].split('      - name:', 1)[0]
        self.assertIn("inputs.profile == 'compatibility' && inputs.lane == 'Backend Core' && inputs.run_compat_builder_library", library)
        self.assertIn('npm install --ignore-scripts', library)
        self.assertIn('php tests/Browser/render-editor-fixtures.php', library)
        self.assertIn('BUILDER_EDITOR_INTERACTIONS=${{ inputs.exhaustive_builder_interactions && \'full\' || \'representative\' }} node --test tests/Browser/BuilderSectionLibraryTest.mjs', library)
        self.assertIn('php tests/Browser/render-editor-fixtures.php', remainder)
        self.assertNotIn('BuilderSectionLibraryTest.mjs', remainder)
        self.assertIn("default: true", lane.split('      run_compat_builder_library:', 1)[1].split('      repeat_compat_appearance:', 1)[0])
        library_selector = next(line for line in lint.splitlines() if line.startswith('      run_compat_builder_library:'))
        self.assertIn("'*'", library_selector)
        self.assertIn("'compatibility/Browser B 3'", library_selector)
        self.assertIn("startsWith(matrix.lane, 'Backend')", lint)
        self.assertIn('Backend Core', workflow)
        self.assertIn('Browser B 3', workflow)
        self.assertIn('SUPPORT_BROWSER_SHARD=1 node --test tests/Browser/SupportDeskTest.mjs', step_body)
        self.assertEqual(1, lane.count('SUPPORT_BROWSER_SHARD=1 node --test tests/Browser/SupportDeskTest.mjs'))
        self.assertIn("default: true", lane.split('      run_compat_support_1_suite:', 1)[1].split('      repeat_compat_appearance:', 1)[0])
        self.assertIn('Browser B 2', workflow)
        selector = next(line for line in lint.splitlines() if line.startswith('      run_compat_support_1_suite:'))
        for lane_name in ("'*'", "'standard/Browser B'", "'compatibility/Browser B'"):
            self.assertIn(lane_name, selector)
        for sample in (
            b"src/Services/SupportDeskAuthorization.php",
            b"views/customer/store-products.php",
            b"src/Services/BuilderPage.php",
            b"views/customer/blog-articles.php",
            b"views/customer/partials/site-health.php",
        ):
            with self.subTest(path=sample):
                plan = mod.classify(entry(sample))
                self.assertIn("compatibility/Browser B", plan)
                self.assertIn("compatibility/Browser B 2", plan)
        self.assertNotIn("compatibility/Browser B", mod.classify(entry(b"views/customer/site-connection.php")))

    def test_standard_support_shard_three_keeps_its_selection_on_the_existing_second_lane(self):
        root = path.parents[1]
        lane = (root / '.github/workflows/ci-run-lane.yml').read_text()
        lint = (root / '.github/workflows/lint.yml').read_text()
        step = lane.split('      - name: Run standard SupportDesk shard 3\n', 1)
        self.assertEqual(2, len(step), 'Move only the existing standard SupportDesk shard.')
        step_body = step[1].split('      - name:', 1)[0]
        self.assertIn("inputs.profile == 'standard' && inputs.lane == 'Browser Support 2' && inputs.run_standard_support_3_suite", step_body)
        self.assertIn('SUPPORT_BROWSER_SHARD=3 node --test tests/Browser/SupportDeskTest.mjs', step_body)
        self.assertIn('npm install --ignore-scripts', step_body, 'A narrow plan may skip shard 2 setup.')
        old = lane.split('      - name: Run SupportDesk browser suite\n', 1)[1].split('      - name:', 1)[0]
        self.assertNotIn('"Browser Support 3"', old, 'Do not run the standard shard twice.')
        authoring = lane.split('      - name: Run standard Builder authoring and release\n', 1)[1].split('      - name:', 1)[0]
        self.assertIn("inputs.lane == 'Browser Support 3' && inputs.browser_full_a", authoring)
        self.assertIn('npm install --ignore-scripts', authoring)
        self.assertIn('BuilderProductAuthoringTest.mjs tests/Browser/BuilderAuthoringReleaseTest.mjs', authoring)
        selector = next(line for line in lint.splitlines() if line.startswith('      run_standard_support_3_suite:'))
        self.assertIn("'*'", selector)
        self.assertIn("'standard/Browser Support 3'", selector)
        run = next(line for line in lint.splitlines() if line.startswith('      run_lane:'))
        self.assertIn("matrix.profile == 'standard' && matrix.lane == 'Browser Support 2'", run)
        for sample in (b"src/Services/StatisticsAggregate.php", b"views/support/details.php"):
            self.assertIn('standard/Browser Support 3', mod.classify(entry(sample)))
        self.assertNotIn('standard/Browser Support 3', mod.classify(entry(b"views/customer/site-connection.php")))

    def test_standard_authoring_shards_keep_full_a_scope_and_unsharded_compatibility(self):
        root = path.parents[1]
        lane = (root / '.github/workflows/ci-run-lane.yml').read_text()
        lint = (root / '.github/workflows/lint.yml').read_text()
        first = lane.split('      - name: Run standard Builder authoring and release\n', 1)[1].split('      - name:', 1)[0]
        second = lane.split('      - name: Run second standard Builder authoring and release shard\n', 1)[1].split('      - name:', 1)[0]
        compat = lane.split('      - name: Run compatibility Builder authoring and release\n', 1)[1].split('      - name:', 1)[0]
        self.assertIn("inputs.profile == 'standard' && inputs.lane == 'Browser Support 3' && inputs.browser_full_a", first)
        self.assertIn("inputs.profile == 'standard' && inputs.lane == 'Browser Appearance' && inputs.browser_full_a", second)
        self.assertIn("BUILDER_STANDARD_AUTHORING_SHARD: '1'", first)
        self.assertIn('BUILDER_STANDARD_AUTHORING_BATCH=1 node --test --test-concurrency=2 tests/Browser/BuilderProductAuthoringTest.mjs tests/Browser/BuilderAuthoringReleaseTest.mjs', first)
        self.assertIn('BUILDER_STANDARD_AUTHORING_BATCH=2 node --test tests/Browser/BuilderAuthoringReleaseTest.mjs', first)
        self.assertEqual(1, first.count('BuilderProductAuthoringTest.mjs'))
        self.assertNotIn('BUILDER_STANDARD_AUTHORING_BATCH', second)
        self.assertIn("BUILDER_STANDARD_AUTHORING_SHARD: '2'", second)
        self.assertIn('tests/Browser/BuilderAuthoringReleaseTest.mjs', first)
        self.assertIn('tests/Browser/BuilderAuthoringReleaseTest.mjs', second)
        self.assertNotIn('BuilderProductAuthoringTest.mjs', second)
        self.assertNotIn('BUILDER_STANDARD_AUTHORING_SHARD', compat)
        run = next(line for line in lint.splitlines() if line.startswith('      run_lane:'))
        full_a = next(line for line in lint.splitlines() if line.startswith('      browser_full_a:'))
        self.assertIn("(matrix.lane == 'Browser Appearance' && (contains(", run)
        self.assertIn("'compatibility/Browser A') || contains", run)
        self.assertIn("'standard/Browser A')))", run)
        self.assertIn("'standard/Browser A'", full_a)
        self.assertIn("'*'", full_a)

    def test_builder_section_library_keeps_appearance_selection_on_the_standard_support_lane(self):
        root = path.parents[1]
        lane = (root / '.github/workflows/ci-run-lane.yml').read_text()
        lint = (root / '.github/workflows/lint.yml').read_text()
        step = lane.split('      - name: Run standard Builder section library\n', 1)[1].split('      - name:', 1)[0]
        self.assertIn("inputs.profile == 'standard' && inputs.lane == 'Browser Support' && inputs.run_standard_builder_library", step)
        self.assertIn("inputs.exhaustive_builder_interactions && 'full' || 'representative'", step)
        self.assertIn('php tests/Browser/render-editor-fixtures.php', step)
        self.assertIn('npm install --ignore-scripts', step, 'Builder-only scope must have its own fixture setup.')
        appearance = lane.split('      - name: Run appearance and customer workspace browser suites\n', 1)[1].split('      - name:', 1)[0]
        self.assertNotIn('tests/Browser/BuilderSectionLibraryTest.mjs', appearance)
        self.assertEqual(2, lane.count('tests/Browser/BuilderSectionLibraryTest.mjs'),
                         'Preserve one standard and one compatibility invocation.')
        def selector(name):
            return next(line for line in lint.splitlines() if line.startswith('      ' + name + ':'))

        builder = selector('run_standard_builder_library')
        run_lane = selector('run_lane')
        support = selector('run_standard_support_1_suite')
        for name in ('*', 'standard/Browser Appearance', 'compatibility/Browser A'):
            self.assertIn(repr(name), builder)
        self.assertIn("matrix.lane == 'Browser Support' && (" + builder.split("'*') || ", 1)[1].rsplit(' }}', 1)[0] + ")", run_lane)
        self.assertIn("needs.scope.outputs.docs_only != 'true'", run_lane)
        self.assertIn("'standard/Browser Support'", support)
        self.assertIn("'*'", support)
        for name in ('standard/Browser Appearance', 'compatibility/Browser A'):
            self.assertNotIn(repr(name), support)
        for name in ('Run SupportDesk browser suite', 'Run existing-ticket Support recovery browsers'):
            body = lane.split('      - name: ' + name + '\n', 1)[1].split('      - name:', 1)[0]
            self.assertIn("inputs.lane == 'Browser Support' && inputs.run_standard_support_1_suite", body)
            self.assertIn("inputs.profile == 'compatibility'", body)

    def test_standard_customer_navigation_keeps_exact_appearance_scope_on_support_two(self):
        root = path.parents[1]
        lane = (root / '.github/workflows/ci-run-lane.yml').read_text()
        lint = (root / '.github/workflows/lint.yml').read_text()
        appearance = lane.split('      - name: Run appearance and customer workspace browser suites\n', 1)[1].split('      - name:', 1)[0]
        moved = lane.split('      - name: Run standard customer service navigation\n', 1)[1].split('      - name:', 1)[0]
        compatibility = lane.rsplit('      - name: Run browser suites in shard A\n', 1)[1].split('      - name:', 1)[0]
        command = 'node --test tests/Browser/CustomerServiceNavigationTest.mjs'
        self.assertNotIn(command, appearance)
        self.assertIn(command, moved)
        self.assertIn(command, compatibility)
        self.assertEqual(2, lane.count(command), 'Exactly one navigation suite per PHP profile.')
        self.assertIn("inputs.profile == 'standard' && inputs.lane == 'Browser Support 2' && inputs.run_standard_customer_navigation", moved)
        self.assertIn('PLAYWRIGHT_MODULE:', moved)
        self.assertIn('FORMS_BOOTSTRAP_CSS:', moved)
        self.assertIn('npm install --ignore-scripts', moved, 'A narrow plan can skip both SupportDesk suites.')
        self.assertIn("default: true", lane.split('      run_standard_customer_navigation:', 1)[1].split('      run_support_2_suite:', 1)[0])
        keys = ('*', 'standard/Browser Appearance', 'compatibility/Browser A', 'standard/Browser A')
        selector = next(line for line in lint.splitlines() if line.startswith('      run_standard_customer_navigation:'))
        self.assertEqual(
            "      run_standard_customer_navigation: ${{ "
            + " || ".join("contains(fromJSON(needs.scope.outputs.browser_plan || '[\"*\"]'), " + repr(key) + ")" for key in keys)
            + " }}", selector,
        )
        run = next(line for line in lint.splitlines() if line.startswith('      run_lane:'))
        self.assertIn("needs.scope.outputs.docs_only != 'true'", run)
        self.assertIn("(matrix.profile == 'standard' && matrix.lane == 'Browser Support 2')", run)
        # Existing narrow plans selecting Appearance or either A must retain
        # navigation; low-impact unselected work still skips the browser suite.
        for changed in (
            b"src/Services/EmailDirectorySearch.php",
            b"tests/Browser/CustomerServiceNavigationTest.mjs",
            b"views/customer/partials/mailbox-directory.php",
            b"views/customer/site-connection.php",
            b"src/Services/StatisticsAggregate.php",
            b"src/Services/SupportDeskAuthorization.php",
            b"views/customer/store-products.php",
            b"src/Application.php",
        ):
            with self.subTest(changed=changed):
                self.assertTrue(set(keys).intersection(mod.classify(entry(changed))))
        for changed in (b"tests/Unit/InvoiceTest.php", b"docs/usage.md"):
            self.assertFalse(set(keys).intersection(mod.classify(entry(changed))))

    def test_paid_access_owner_and_index_suites_are_scheduled_on_both_php_profiles(self):
        lane = (path.parents[1] / '.github/workflows/ci-run-lane.yml').read_text()
        for profile in ('standard','compatibility'):
            marker = "      - name: Run browser suites in shard A\n        if: inputs.profile == '" + profile + "'"
            with self.subTest(profile=profile):
                self.assertIn(marker, lane)
                step = lane.split(marker,1)[1].split('\n      - name:',1)[0]
                self.assertIn("inputs.lane == 'Browser A'", step)
                self.assertIn('node --test tests/Browser/PaidAccessOfferTest.mjs', step)
                self.assertIn('node --test tests/Browser/PaidAccessIndexFlowTest.mjs', step)
                self.assertIn('PLAYWRIGHT_MODULE:', step)
        for changed in (
            b"views/customer/paid-access-index.php", b"views/customer/paid-access-review.php",
            b"src/Controllers/PaidAccessController.php", b"tests/Browser/PaidAccessIndexFlowTest.mjs",
        ):
            self.assertEqual(mod.FULL, mod.classify(entry(changed)))

    def test_complete_builder_shards_have_a_bounded_extra_runtime_budget(self):
        lane = (path.parents[1] / '.github/workflows/ci-run-lane.yml').read_text()
        budgets = [line.strip() for line in lane.splitlines() if line.startswith('    timeout-minutes:')]
        self.assertEqual([
            "timeout-minutes: ${{ ((inputs.profile == 'standard' && inputs.browser_full_a && contains(fromJSON('[\"Browser Support 3\",\"Browser Appearance\"]'), inputs.lane)) || (inputs.profile == 'compatibility' && inputs.lane == 'Browser B 2')) && 35 || 25 }}"
        ], budgets)
        self.assertEqual(mod.FULL, mod.classify(entry(b".github/workflows/ci-run-lane.yml")))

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
