"""Offline tests of exact-source roadmap inventory reconciliation."""
import importlib.util
import json
from pathlib import Path
import tempfile
import unittest

TOOL = Path(__file__).resolve().parents[2] / "bin/audit-builder-roadmap-inventory.py"
spec = importlib.util.spec_from_file_location("roadmap_inventory", TOOL)
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)


class RoadmapInventoryTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        self.typed = "config/builder-section-contributions/typed.json"
        self.heroes = "config/builder-hero-contributions/hero.json"
        self.originals = "config/builder-curated-contributions/legacy.json"
        self.compositions = "config/builder-contributions/composed.json"
        self.inventory = {
            "verifiedDesigns": 4, "target": 1000, "remaining": 996,
            "designs": [
                {"id":"typed-a","source":self.typed,"kind":"typed-section","type":"cards"},
                {"id":"hero-a","source":self.heroes,"kind":"hero","type":"hero"},
                {"id":"legacy-a","source":self.originals,"kind":"qualified-existing-id","type":"faq"},
                {"id":"composition-a","source":self.compositions,"kind":"authored-composition"},
            ],
            "qualityApprovedIds":["hero-a"],"qualityApprovedDesigns":1,
            "independentlyReviewedBatchIds":["typed-a"],"unapprovedPrototypeIds":["extra"],
        }
        self.section = {
            "acceptedInventory": module.INVENTORY, "acceptedFloor":4,"remainingTo1000":996,
            "verifiedPriorCompositions":1,"verifiedOriginalSectionDesigns":1,
            "verifiedExistingIds":1,"verifiedHeroes":1,
            "qualityApprovedIds":["hero-a"],"qualityApprovedDesigns":1,
        }
        self.legacy = {"qualifiedExistingIds":["legacy-a"],"excludedFromCount":["held"],"unresolvedExcludedFromCount":[]}
        self.hero = {"currentVerifiedCatalog":4,"remainingTo1000":996,"verifiedHeroDesigns":1,
                     "qualityApprovedIds":["hero-a"],"qualityApprovedDesigns":1,"designs":[{"id":"hero-a"}]}
        self.save(module.INVENTORY,self.inventory)
        self.save(module.AUDIT,self.section)
        self.save(module.LEGACY,self.legacy)
        self.save(module.HEROES,self.hero)
        self.save(self.typed,{"designs":[{"id":"typed-a","content":{"type":"cards"}},{"id":"extra","content":{"type":"cards"}}]})
        self.save(self.heroes,{"designs":[{"id":"hero-a","content":{"type":"hero"}}]})
        self.save(self.originals,{"designs":[{"id":"legacy-a","content":{"type":"faq"}}]})
        self.save(self.compositions,{"designs":[{"id":"composition-a","kit":0,"rows":[[12]]}],
                                    "kits":[["Industry","Label","Heading","features",[]]]})

    def save(self,path,data):
        dest=self.root/path
        dest.parent.mkdir(parents=True,exist_ok=True)
        dest.write_text(json.dumps(data),encoding="utf-8")

    def test_counts_do_not_count_source_extras_or_conflate_visual_approval(self):
        report=module.collect(self.root,5000)
        self.assertEqual(report["status"],"recorded-source-evidence-only")
        self.assertEqual(report["recorded_block_count"],4)
        self.assertEqual(report["remaining_to_roadmap_target"],4996)
        self.assertEqual(report["historical_checkpoint_remaining"],996)
        self.assertEqual(report["unrecorded_ids_in_referenced_sources"],["extra"])
        self.assertEqual(report["owner_visual_approval_count"],1)
        self.assertEqual(report["independently_reviewed_batch_count"],1)
        self.assertIsNone(report["installed_catalog_count"])
        self.assertIsNone(report["template_count"])
        self.assertEqual(len(report["source_sha256"]),8)
        self.assertEqual(module.collect(self.root,2)["remaining_to_roadmap_target"],0)
        self.assertEqual(module.collect(self.root,5000),report)

    def test_duplicate_recorded_id_fails(self):
        self.inventory["designs"].append(self.inventory["designs"][0])
        self.save(module.INVENTORY,self.inventory)
        with self.assertRaisesRegex(ValueError,"duplicate IDs"):
            module.collect(self.root)

    def test_duplicate_source_id_across_fragments_fails(self):
        self.save(self.originals,{"designs":[{"id":"legacy-a","content":{"type":"faq"}},{"id":"typed-a","content":{"type":"cards"}}]})
        with self.assertRaisesRegex(ValueError,"duplicate across referenced sources"):
            module.collect(self.root)

    def test_missing_declared_id_fails(self):
        self.save(self.typed,{"designs":[]})
        with self.assertRaisesRegex(ValueError,"not found in declared source"):
            module.collect(self.root)

    def test_type_mismatch_fails(self):
        self.save(self.typed,{"designs":[{"id":"typed-a","content":{"type":"gallery"}}]})
        with self.assertRaisesRegex(ValueError,"recorded type differs"):
            module.collect(self.root)

    def test_prototype_cannot_be_counted(self):
        self.inventory["unapprovedPrototypeIds"].append("typed-a")
        self.save(module.INVENTORY,self.inventory)
        with self.assertRaisesRegex(ValueError,"excluded or unapproved"):
            module.collect(self.root)

    def test_approvals_cannot_inflate_count(self):
        self.inventory["qualityApprovedIds"].append("extra")
        self.inventory["qualityApprovedDesigns"]=2
        self.save(module.INVENTORY,self.inventory)
        with self.assertRaisesRegex(ValueError,"uncounted"):
            module.collect(self.root)

    def test_inconsistent_historical_checkpoint_refuses(self):
        self.section["remainingTo1000"]=0
        self.save(module.AUDIT,self.section)
        with self.assertRaisesRegex(ValueError,"historical"):
            module.collect(self.root)

    def test_unknown_kind_and_noncanonical_source_refuse(self):
        self.inventory["designs"][0]["kind"]="synthetic"
        self.save(module.INVENTORY,self.inventory)
        with self.assertRaisesRegex(ValueError,"unapproved evidence kind"):
            module.collect(self.root)
        self.inventory["designs"][0]["kind"]="typed-section"
        self.inventory["designs"][0]["source"]="../../outside.json"
        self.save(module.INVENTORY,self.inventory)
        with self.assertRaisesRegex(ValueError,"invalid source name"):
            module.collect(self.root)

    def test_duplicate_json_keys_refuse(self):
        (self.root/self.typed).write_text('{"designs":[],"designs":[]}')
        with self.assertRaisesRegex(ValueError,"duplicate JSON property"):
            module.collect(self.root)


if __name__ == "__main__":
    unittest.main(verbosity=2)
