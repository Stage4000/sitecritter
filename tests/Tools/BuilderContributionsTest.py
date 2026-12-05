"""CLI acceptance checks for additive Builder catalog composition.

Run with: python3 -m unittest discover -s tests/Tools -p '*Test.py' -v
The composer itself uses only the Python standard library; generator agreement
also requires the repository's existing Node runtime.
"""

import copy
import hashlib
import json
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile
import unittest


ROOT = Path(__file__).resolve().parents[2]
COMPOSER = ROOT / "bin/compose-builder-contributions.py"
GENERATOR = ROOT / "bin/build-builder-compositions.mjs"
FRAGMENTS = [ROOT / "config/builder-contributions" / name for name in (
    "centered-decision-sections.json",
    "faq-extended-reading.json",
    "feature-editorial-sequences.json",
)]
BASELINE_SHA256 = "bc5b448faed844934123d4743fc5859e27bc1ac2c13e12dcc1cfd381dea832fe"


class BuilderContributionsTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.node = shutil.which("node")
        if not cls.node:
            raise unittest.SkipTest("Node is needed to generate the pinned baseline")
        with tempfile.TemporaryDirectory(prefix="builder-baseline-test-") as directory:
            generated = Path(directory) / "baseline.json"
            with generated.open("wb") as stream:
                subprocess.run(
                    [cls.node, str(GENERATOR), "--baseline-only"],
                    cwd=ROOT, stdout=stream, check=True,
                )
            cls.baseline_bytes = generated.read_bytes()
        if hashlib.sha256(cls.baseline_bytes).hexdigest() != BASELINE_SHA256:
            raise AssertionError("The generated baseline differs from the pinned Critter 85")
        cls.baseline = json.loads(cls.baseline_bytes)
        if len(cls.baseline["designs"]) != 85:
            raise AssertionError("The supplied baseline must retain 85 designs")
        cls.fragments = [json.loads(path.read_text()) for path in FRAGMENTS]

    def setUp(self):
        self.directory = tempfile.TemporaryDirectory(prefix="builder-contributions-test-")
        self.addCleanup(self.directory.cleanup)
        self.work = Path(self.directory.name)
        self.baseline_path = self.work / "baseline.json"
        self.baseline_path.write_bytes(self.baseline_bytes)
        self.output = self.work / "combined.json"
        self.report = self.work / "report.json"

    def run_composer(self, fragments, *, output=None, report=None):
        command = [sys.executable, str(COMPOSER), "--baseline", str(self.baseline_path)]
        for fragment in fragments:
            command.extend(["--fragment", str(fragment)])
        command.extend([
            "--output", str(output if output is not None else self.output),
            "--report", str(report if report is not None else self.report),
        ])
        return subprocess.run(command, cwd=ROOT, text=True, capture_output=True)

    def fragment(self):
        """One genuinely new ten-entry layout, isolated from the real family."""
        source = self.fragments[2]
        design = copy.deepcopy(source["designs"][0])
        kit = copy.deepcopy(source["kits"][design["kit"]])
        design["kit"] = 0
        return {
            "version": 1,
            "kits": [kit],
            "designs": [design],
            "notes": {design["id"]: copy.deepcopy(source["notes"][design["id"]])},
        }

    def write_fragment(self, data, name="fragment.json"):
        path = self.work / name
        path.write_text(json.dumps(data))
        return path

    @staticmethod
    def change_rows(data, rows):
        design = data["designs"][0]
        note = data["notes"].pop(design["id"])
        design["rows"] = rows
        design["id"] = "composition-" + "_".join(
            "-".join(map(str, row)) for row in rows
        )
        data["notes"][design["id"]] = note

    def assert_rejected(self, data, message):
        self.output.unlink(missing_ok=True)
        self.report.unlink(missing_ok=True)
        result = self.run_composer([self.write_fragment(data)])
        self.assertNotEqual(result.returncode, 0, result.stdout)
        self.assertIn(message, result.stderr)
        self.assertFalse(self.output.exists(), "Rejected data must not be published")
        self.assertFalse(self.report.exists(), "Rejected data must not get a success report")
        self.assertEqual(self.baseline_path.read_bytes(), self.baseline_bytes)

    def test_real_fragments_preserve_baseline_and_remap_every_kit(self):
        result = self.run_composer(FRAGMENTS)
        self.assertEqual(result.returncode, 0, result.stderr)
        combined = json.loads(self.output.read_text())
        report = json.loads(self.report.read_text())
        self.assertEqual(combined["designs"][:85], self.baseline["designs"])
        self.assertEqual(combined["kits"][:len(self.baseline["kits"])], self.baseline["kits"])
        self.assertEqual(self.baseline_path.read_bytes(), self.baseline_bytes)
        expected_kits = copy.deepcopy(self.baseline["kits"])
        expected_designs = copy.deepcopy(self.baseline["designs"])
        for fragment in self.fragments:
            offset = len(expected_kits)
            expected_kits.extend(fragment["kits"])
            for design in fragment["designs"]:
                remapped = {**design, "kit": offset + design["kit"]}
                expected_designs.append(remapped)
                self.assertEqual(combined["kits"][remapped["kit"]], fragment["kits"][design["kit"]])
        self.assertEqual(combined["kits"], expected_kits)
        self.assertEqual(combined["designs"], expected_designs)
        proposed = sum(len(fragment["designs"]) for fragment in self.fragments)
        self.assertEqual(report["baselineDesigns"], 85)
        self.assertEqual(report["proposedNew"], proposed)
        self.assertEqual(report["combinedCompositions"], 85 + proposed)
        self.assertEqual(len(report["newDesigns"]), proposed)
        self.assertIn("not yet counted", report["status"])
        self.assertEqual(report["baselineSha256"], hashlib.sha256(self.baseline_bytes).hexdigest())
        self.assertEqual(report["combinedSha256"], hashlib.sha256(self.output.read_bytes()).hexdigest())
        for record, path in zip(report["fragments"], FRAGMENTS):
            self.assertEqual(record["sha256"], hashlib.sha256(path.read_bytes()).hexdigest())
        self.assertEqual(json.loads(result.stdout)["combinedCompositions"], 85 + proposed)

    def test_repeated_run_produces_identical_catalog_bytes(self):
        first = self.run_composer(FRAGMENTS)
        self.assertEqual(first.returncode, 0, first.stderr)
        encoded = self.output.read_bytes()
        second = self.run_composer(FRAGMENTS)
        self.assertEqual(second.returncode, 0, second.stderr)
        self.assertEqual(self.output.read_bytes(), encoded)

    @unittest.skipUnless(shutil.which("node"), "Node is needed for generator agreement")
    def test_baseline_only_and_normal_generator_agree_with_composer(self):
        baseline = subprocess.check_output([self.node, str(GENERATOR), "--baseline-only"], cwd=ROOT)
        self.assertEqual(json.loads(baseline), self.baseline)
        result = self.run_composer(FRAGMENTS)
        self.assertEqual(result.returncode, 0, result.stderr)
        generated = subprocess.check_output([self.node, str(GENERATOR)], cwd=ROOT)
        self.assertEqual(json.loads(generated), json.loads(self.output.read_text()))

    def test_duplicate_design_in_a_fragment_is_rejected(self):
        data = self.fragment()
        data["designs"].append(copy.deepcopy(data["designs"][0]))
        self.assert_rejected(data, "duplicate ID")

    def test_duplicate_across_fragments_is_rejected(self):
        path = self.write_fragment(self.fragment())
        result = self.run_composer([path, path])
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("duplicate ID", result.stderr)
        self.assertFalse(self.output.exists())
        self.assertEqual(self.baseline_path.read_bytes(), self.baseline_bytes)

    def test_existing_baseline_id_is_rejected(self):
        data = self.fragment()
        self.change_rows(data, self.baseline["designs"][0]["rows"])
        self.assert_rejected(data, "duplicate ID")

    def test_reversed_and_mirrored_layouts_are_rejected(self):
        original = self.fragment()
        rows = original["designs"][0]["rows"]
        transforms = {
            "horizontal": [list(reversed(row)) for row in rows],
            "vertical": list(reversed(rows)),
            "both": [list(reversed(row)) for row in reversed(rows)],
        }
        for name, transformed in transforms.items():
            with self.subTest(reflection=name):
                data = self.fragment()
                self.change_rows(data, transformed)
                data["designs"].insert(0, copy.deepcopy(original["designs"][0]))
                data["notes"].update(original["notes"])
                self.assert_rejected(data, "reflected/reversed")

    def test_repeated_grid_extension_of_baseline_is_rejected(self):
        data = self.fragment()
        self.change_rows(data, [[12], [4, 4, 4], [4, 4, 4]])
        self.assert_rejected(data, "repeated-grid extension")

    def test_insufficient_sample_entries_are_rejected(self):
        data = self.fragment()
        cells = sum(map(len, data["designs"][0]["rows"]))
        data["kits"][0][4] = data["kits"][0][4][:cells - 1]
        self.assert_rejected(data, "not enough editable sample content")

    def test_empty_sample_label_or_body_is_rejected(self):
        for index in (0, 1):
            with self.subTest(pair_field=index):
                data = self.fragment()
                data["kits"][0][4][0][index] = " "
                self.assert_rejected(data, "complete text pairs")

    def test_missing_or_blank_editorial_rationale_is_rejected(self):
        for field in (None, "task", "hierarchy", "originality"):
            with self.subTest(field=field):
                data = self.fragment()
                identity = data["designs"][0]["id"]
                if field is None:
                    data.pop("notes")
                else:
                    data["notes"][identity][field] = " "
                self.assert_rejected(data, "editorial rationale")

    def test_unbound_local_kit_index_is_rejected(self):
        data = self.fragment()
        data["designs"][0]["kit"] = 1
        self.assert_rejected(data, "invalid local kit index")

    def test_unstable_geometry_id_is_rejected(self):
        data = self.fragment()
        data["designs"][0]["id"] = "composition-friendly-copy-name"
        self.assert_rejected(data, "unstable or duplicate ID")

    def test_output_cannot_overwrite_baseline(self):
        result = self.run_composer([self.write_fragment(self.fragment())], output=self.baseline_path)
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("baseline", result.stderr.lower())
        self.assertEqual(self.baseline_path.read_bytes(), self.baseline_bytes)
        self.assertFalse(self.report.exists())

    def test_report_cannot_overwrite_baseline(self):
        result = self.run_composer([self.write_fragment(self.fragment())], report=self.baseline_path)
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("baseline", result.stderr.lower())
        self.assertEqual(self.baseline_path.read_bytes(), self.baseline_bytes)
        self.assertFalse(self.output.exists())


if __name__ == "__main__":
    unittest.main()
