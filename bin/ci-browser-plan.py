"""Choose browser lanes for narrowly owned changes; unknown/shared changes run everything."""

import json
import re
import subprocess
import sys

FULL = ["*"]
A = {"standard/Browser A", "compatibility/Browser A"}
B = {"standard/Browser B", "compatibility/Browser B"}
# Compatibility C's original Builder groups run on two existing lanes now.
C = {
    "standard/Browser C", "compatibility/Browser C",
    "compatibility/Browser B 2", "compatibility/Browser B 3",
}
APPEARANCE = {"standard/Browser Appearance"}
SUPPORT = {
    "standard/Browser Support", "standard/Browser Support 2", "standard/Browser Support 3",
    "compatibility/Browser B 2", "compatibility/Browser B 3", "compatibility/Browser C",
}
# These files have a named feature suite in both profiles. Keep the standard
# appearance lane too: its shared label and viewport suites render these views.
# Explicit paths prevent a new shared helper, route, or fixture inheriting scope.
OWNED_PATHS = {
    **dict.fromkeys((
        "public/assets/site-connection.css",
        "src/View/SiteConnectionGuidance.php",
        "tests/Browser/SiteConnectionWorkspaceTest.mjs",
        "views/customer/partials/site-connection-target.php",
        "views/customer/site-connection.php",
    ), C | APPEARANCE),
    **dict.fromkeys((
        "public/assets/statistics-filters.js",
        "tests/Browser/StatisticsTest.mjs",
        "tests/Browser/statistics-day-cases.mjs",
        "views/customer/partials/statistics-style.php",
    ), A | APPEARANCE),
    # CustomerServiceNavigation runs on Standard Support 2 using Appearance scope, and Compatibility A.
    # Keep surrounding shared controllers, views, and fixtures on the full plan.
    **dict.fromkeys((
        "src/Services/EmailDirectorySearch.php",
        "tests/Browser/CustomerServiceNavigationTest.mjs",
        "views/customer/partials/mailbox-directory.php",
    ), A | APPEARANCE),
}
# Cross-module Builder/Store content and site appearance deliberately fan out.
MODULES = [
    (r"(?:src/Services/(?:Statistics|Backup|Restore)|src/Controllers/StatisticsController\.php$|"
     r"views/customer/statistics[-.])", A | APPEARANCE),
    (r"(?:src/Services/(?:Builder|WebsiteBuilder)|views/customer/(?:builder|partials/block-studio)|"
     r"public/assets/(?:builder-|block-studio\.js$))", A | B | C | APPEARANCE),
    (r"(?:src/(?:Services|Controllers)/(?:Blog|Article)|views/customer/(?:blog|article)|"
     r"public/assets/(?:blog-|article-))", A | B | C | APPEARANCE),
    (r"(?:src/(?:Services|Controllers)/(?:Store|Forum)|views/customer/(?:store|forum)|"
     r"public/assets/(?:store-|forum-))", A | B | C | APPEARANCE),
    (r"(?:src/(?:Services|Controllers)/(?:SupportDesk|StaffSupport)|views/(?:support|staff/support)/|"
     r"public/assets/support-)", B | C | APPEARANCE | SUPPORT),
    (r"(?:src/Services/(?:SiteHealth|Certificate)|src/Controllers/AdminCertificateExpiryController\.php$|"
     r"views/(?:admin/certificate-expiry\.php$|customer/partials/site-health\.php$))", A | B | C | APPEARANCE),
]
LOW_IMPACT = re.compile(r"(?:docs/[a-zA-Z0-9][a-zA-Z0-9_.-]*\.md|tests/Unit/[a-zA-Z0-9]+Test\.php)\Z")


def classify(diff):
    """Accept raw, NUL-delimited git diff; return FULL on any ambiguity."""
    if diff == b"":
        return []
    if not diff.endswith(b"\0"):
        return FULL
    records = diff[:-1].split(b"\0")
    if len(records) % 2:
        return FULL
    result = set()
    for metadata, raw_path in zip(records[::2], records[1::2]):
        fields = metadata.split()
        if (len(fields) != 5 or fields[0] not in {b":000000", b":100644", b":100755"}
                or fields[1] not in {b"000000", b"100644", b"100755"}
                or fields[4] not in {b"A", b"M", b"D"}):
            return FULL
        try:
            path = raw_path.decode("utf-8", errors="strict")
        except UnicodeError:
            return FULL
        if any(ord(char) < 32 or ord(char) == 127 for char in path):
            return FULL
        if LOW_IMPACT.fullmatch(path) and b"100755" not in (fields[0].lstrip(b":"), fields[1]):
            continue
        if path in OWNED_PATHS:
            if fields[4] == b"D" or b"100755" in (fields[0].lstrip(b":"), fields[1]):
                return FULL
            result.update(OWNED_PATHS[path])
            continue
        for pattern, lanes in MODULES:
            if re.match(pattern, path):
                result.update(lanes)
                break
        else:
            return FULL
    # Standard A's full authoring and release group runs in an existing shard.
    if "standard/Browser A" in result:
        result.add("standard/Browser Support 3")
    # Both compatibility authoring partitions must be enabled together.
    # These existing lanes are already paired by the C and Support scopes.
    compatibility_authoring = {"compatibility/Browser B 2", "compatibility/Browser B 3"}
    if result & (B | compatibility_authoring):
        result.update(compatibility_authoring)
    return sorted(result)


def plan(base, head):
    try:
        diff = subprocess.run(
            ["git", "diff", "--raw", "-z", "--no-renames", "--no-ext-diff", "--no-textconv", base, head, "--"],
            check=True, stdout=subprocess.PIPE,
        ).stdout
        return classify(diff)
    except (OSError, subprocess.CalledProcessError):
        return FULL


if __name__ == "__main__":
    print(json.dumps(plan(*sys.argv[1:]) if len(sys.argv) == 3 else FULL, separators=(",", ":")))
