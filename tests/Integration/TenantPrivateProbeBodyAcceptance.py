#!/usr/bin/env python3
"""Exercise the nonce-bound FPM marker on a networkless disposable guest."""

from functools import partial
from pathlib import Path
import os
import sys

sys.dont_write_bytecode = True
import TenantPhpDatabaseAcceptance as native

if __name__ == "__main__":
    native.sql.require(os.geteuid() == 0 and os.environ.get(native.sql.OPT_IN) == "1",
                       "Explicit disposable root guest opt-in required")
    native.sql.require([p.name for p in Path("/sys/class/net").iterdir()] == ["lo"],
                       "Private probe marker fixture requires loopback only")
    os.umask(0o022)
    native.sql.main(rehearse_php=partial(native.rehearse, private_probe=True))
