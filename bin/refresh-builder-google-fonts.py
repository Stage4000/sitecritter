#!/usr/bin/env python3
"""Refresh with a local snapshot of https://fonts.google.com/metadata/fonts."""
import hashlib
import json
import re
import sys
from pathlib import Path

raw = Path(sys.argv[1]).read_bytes()
payload = json.loads(raw.removeprefix(b")]}'\n"))
categories = {"sans serif": "sans-serif", "serif": "serif", "display": "display",
              "handwriting": "handwriting", "monospace": "monospace"}
rows = {}
for source in payload["familyMetadataList"]:
    family = source["family"]
    if not re.fullmatch(r"[A-Za-z0-9]+(?: [A-Za-z0-9]+)*", family):
        raise ValueError(f"Unexpected Google Fonts family: {family!r}")
    slug = family.lower().replace(" ", "-")
    if slug in rows:
        raise ValueError(f"Duplicate Google Fonts slug: {slug}")
    category = categories[source["category"].lower()]
    if not source["isOpenSource"]:
        raise ValueError(f"Unexpected non-open-source listing: {family}")
    rows[slug] = [family, category]

if len(rows) < 1500:
    raise ValueError("Incomplete catalog; refusing to replace the snapshot")

print(json.dumps({"source_sha256": hashlib.sha256(raw).hexdigest(),
                  "families": dict(sorted(rows.items()))},
                 indent=None, separators=(",", ":")))
