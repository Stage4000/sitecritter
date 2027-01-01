#!/usr/bin/env python3
"""Read-only roadmap progress from recorded Builder source evidence, not a live catalog."""
import argparse
from collections import Counter
import hashlib
import json
from pathlib import Path
import re
import sys

INVENTORY = "docs/builder-section-contributions/verified-catalog.json"
AUDIT = "docs/builder-section-contributions/catalog-audit.json"
LEGACY = "docs/builder-section-contributions/legacy-originality-audit.json"
HEROES = "docs/builder-hero-contributions/catalog-audit.json"
SOURCE = re.compile(r"config/builder-(?:contributions|hero-contributions|section-contributions|media-contributions|curated-contributions)/[a-z0-9-]+\.json\Z")
ID = re.compile(r"[a-z0-9][a-z0-9_-]*\Z")
KINDS = {"authored-composition", "hero", "qualified-existing-id", "typed-section"}


def require(ok, message):
    if not ok:
        raise ValueError(message)


def distinct_ids(values, label):
    require(isinstance(values, list) and all(isinstance(v, str) and ID.fullmatch(v) for v in values),
            f"{label}: invalid IDs")
    require(len(values) == len(set(values)), f"{label}: duplicate IDs")
    return set(values)


def integer(value, label):
    require(type(value) is int and value >= 0, f"{label}: nonnegative integer required")
    return value


def json_object(pairs):
    result = {}
    for key, value in pairs:
        require(key not in result, f"duplicate JSON property: {key}")
        result[key] = value
    return result


def collect(root, target=5000):
    require(type(target) is int and target > 0, "roadmap target must be positive")
    root = root.resolve(strict=True)
    digests = {}
    def read(relative):
        path = (root / relative).resolve(strict=True)
        require(path.is_relative_to(root) and path.is_file(), f"{relative}: not a file within source checkout")
        raw = path.read_bytes()
        digests[relative] = hashlib.sha256(raw).hexdigest()
        value = json.loads(raw, object_pairs_hook=json_object)
        require(isinstance(value, dict), f"{relative}: expected an object")
        return value

    inventory, section, legacy, hero = (read(path) for path in (INVENTORY, AUDIT, LEGACY, HEROES))
    designs = inventory.get("designs")
    require(isinstance(designs, list) and all(isinstance(d, dict) for d in designs), "invalid recorded designs")
    accepted = distinct_ids([d.get("id") for d in designs], "recorded designs")
    count = len(accepted)
    require(integer(inventory.get("verifiedDesigns"), "verifiedDesigns") == count, "recorded count differs")
    historic_target = integer(inventory.get("target"), "historical target")
    require(historic_target > 0 and inventory.get("remaining") == max(0, historic_target - count),
            "historical target/gap differs")
    require(section.get("acceptedInventory") == INVENTORY, "section audit names a different inventory")
    require(section.get("acceptedFloor") == hero.get("currentVerifiedCatalog") == count,
            "recorded section/hero totals disagree")
    # These old report keys are historical; do not replace their baseline with
    # the new roadmap target. Future audit migrations must be explicit.
    historic_remaining = max(0, 1000 - count)
    require(section.get("remainingTo1000") == hero.get("remainingTo1000") == historic_remaining,
            "historical 1,000-block checkpoint disagrees")
    approved = distinct_ids(inventory.get("qualityApprovedIds", []), "owner visual approvals")
    reviewed = distinct_ids(inventory.get("independentlyReviewedBatchIds", []), "independent review batch")
    excluded = distinct_ids(legacy.get("excludedFromCount", []), "excluded legacy IDs")
    unresolved = distinct_ids(legacy.get("unresolvedExcludedFromCount", []), "unresolved legacy IDs")
    prototypes = distinct_ids(inventory.get("unapprovedPrototypeIds", []), "unapproved prototypes")
    require(approved <= accepted and reviewed <= accepted, "visual/review evidence contains uncounted IDs")
    require(not (accepted & (excluded | unresolved | prototypes)), "excluded or unapproved ID counted")
    for audit in (inventory, section, hero):
        require(integer(audit.get("qualityApprovedDesigns", 0), "visual approvals") == len(approved)
                and set(audit.get("qualityApprovedIds", [])) == approved
                and len(audit.get("qualityApprovedIds", [])) == len(approved), "visual approval audits disagree")
    kinds = Counter()
    types = Counter()
    declared = {}
    references = {}
    for entry in designs:
        identity, source, kind = entry["id"], entry.get("source"), entry.get("kind")
        require(isinstance(source, str) and SOURCE.fullmatch(source), f"{identity}: invalid source name")
        require(kind in KINDS, f"{identity}: unapproved evidence kind")
        references.setdefault(source, []).append(entry)
        declared[identity] = source
        kinds[kind] += 1
    require(section.get("verifiedPriorCompositions") == kinds["authored-composition"]
            and section.get("verifiedOriginalSectionDesigns") == kinds["typed-section"]
            and section.get("verifiedExistingIds") == kinds["qualified-existing-id"]
            and section.get("verifiedHeroes") == hero.get("verifiedHeroDesigns") == kinds["hero"],
            "source-kind audit counts disagree")
    existing = {d["id"] for d in designs if d["kind"] == "qualified-existing-id"}
    require(existing == distinct_ids(legacy.get("qualifiedExistingIds", []), "qualified legacy IDs"),
            "qualified legacy evidence disagrees")
    hero_ids = distinct_ids([d.get("id") for d in hero.get("designs", [])], "hero audit IDs")
    require(hero_ids == {d["id"] for d in designs if d["kind"] == "hero"}, "hero audit IDs disagree")

    observed = {}
    for source, entries in sorted(references.items()):
        book = read(source)
        source_designs = book.get("designs")
        require(isinstance(source_designs, list) and all(isinstance(d, dict) for d in source_designs),
                f"{source}: invalid definitions")
        ids = distinct_ids([d.get("id") for d in source_designs], source)
        for identity in ids:
            require(identity not in observed, f"{identity}: duplicate across referenced sources")
            observed[identity] = source
        by_id = {d["id"]: d for d in source_designs}
        for entry in entries:
            identity = entry["id"]
            require(identity in by_id, f"{identity}: not found in declared source")
            design = by_id[identity]
            if entry["kind"] == "authored-composition":
                kit, kits, rows = design.get("kit"), book.get("kits"), design.get("rows")
                require(type(kit) is int and isinstance(kits, list) and 0 <= kit < len(kits)
                        and isinstance(kits[kit], list) and len(kits[kit]) >= 4
                        and isinstance(rows, list) and bool(rows), f"{identity}: incomplete composition")
                category = kits[kit][3]
            else:
                content = design.get("content")
                require(isinstance(content, dict), f"{identity}: missing editable source")
                category = content.get("type")
                require(category == entry.get("type"), f"{identity}: recorded type differs")
                require((entry["kind"] == "hero") == (category == "hero"), f"{identity}: hero kind differs")
            require(isinstance(category, str) and ID.fullmatch(category), f"{identity}: invalid type")
            types[category] += 1
    require(all(observed.get(identity) == source for identity, source in declared.items()),
            "recorded identity does not match source")
    return {
        "status": "recorded-source-evidence-only",
        "recorded_block_count": count,
        "roadmap_block_target": target,
        "remaining_to_roadmap_target": max(0, target - count),
        "historical_checkpoint_target": historic_target,
        "historical_checkpoint_remaining": inventory["remaining"],
        "referenced_sources": len(references),
        "unrecorded_ids_in_referenced_sources": sorted(set(observed) - accepted),
        "counts_by_kind": dict(sorted(kinds.items())),
        "counts_by_type": dict(sorted(types.items())),
        "owner_visual_approval_count": len(approved),
        "independently_reviewed_batch_count": len(reviewed),
        "installed_catalog_count": None,
        "template_count": None,
        "requires_separate_verification": [
            "installed catalog and template inventory", "active picker and editable runtime seed",
            "actual rendered and published behavior", "asset distribution rights",
            "design originality and visual sign-off", "upgrade, retirement and rollback"
        ],
        "source_sha256": dict(sorted(digests.items())),
    }


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--source", type=Path, default=Path(__file__).resolve().parents[1])
    parser.add_argument("--target", type=int, default=5000,
                        help="planning target, separate from historical accepted evidence")
    args = parser.parse_args()
    try:
        report = collect(args.source, args.target)
    except (OSError, ValueError, TypeError, KeyError) as error:
        print(f"Inventory cannot be reconciled: {error}", file=sys.stderr)
        return 1
    print(json.dumps(report, indent=2, ensure_ascii=False))
    return 0


if __name__ == "__main__":
    sys.exit(main())
