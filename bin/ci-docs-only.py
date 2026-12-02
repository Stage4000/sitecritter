"""Return success only for a nonempty diff of ordinary top-level docs Markdown files."""

import re
import subprocess
import sys


def is_documentation_only(base, head):
    try:
        diff = subprocess.run(
            [
                "git", "diff", "--raw", "-z", "--no-renames", "--no-ext-diff",
                "--no-textconv", base, head, "--",
            ],
            check=True,
            stdout=subprocess.PIPE,
        ).stdout
    except (OSError, subprocess.CalledProcessError):
        return False

    if not diff.endswith(b"\0"):
        return False
    records = diff[:-1].split(b"\0")
    if len(records) % 2:
        return False

    for metadata, path in zip(records[::2], records[1::2]):
        fields = metadata.split()
        if (
            len(fields) != 5
            or fields[0] not in (b":000000", b":100644")
            or fields[1] not in (b"000000", b"100644")
            or fields[4] not in (b"A", b"M", b"D")
            or re.fullmatch(rb"docs/[a-zA-Z0-9][a-zA-Z0-9_.-]*\.md", path) is None
        ):
            return False
    return True


if __name__ == "__main__":
    sys.exit(0 if len(sys.argv) == 3 and is_documentation_only(*sys.argv[1:]) else 1)
