"""Reload one validated BIND zone received on stdin; never invoke a shell."""

import os
import re
import sys

_RNDC = "/usr/sbin/rndc"
_MAX_ZONE_LENGTH = 253


def main() -> int:
    zone = sys.stdin.buffer.read(_MAX_ZONE_LENGTH + 1)
    if (
        len(sys.argv) != 1
        or len(zone) > _MAX_ZONE_LENGTH
        or b".." in zone
        or zone.endswith(b".")
        or re.fullmatch(rb"[a-z0-9][a-z0-9.-]*", zone) is None
    ):
        print("Invalid BIND reload zone request.", file=sys.stderr)
        return 64

    try:
        os.execv(_RNDC, [_RNDC, "reload", zone.decode("ascii")])
    except OSError:
        print("Failed to launch the local BIND reload command.", file=sys.stderr)
        return 69


if __name__ == "__main__":
    raise SystemExit(main())
