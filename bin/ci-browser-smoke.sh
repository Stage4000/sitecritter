#!/usr/bin/env bash
set -euo pipefail
# A renamed or removed smoke case must not silently turn into a passing skip.
run_case() {
    local test_file="$1" case_prefix="$2"
    grep -Fq "$case_prefix" "$test_file"
    local log
    log="$(mktemp)"
    if ! node --test --test-name-pattern="$case_prefix" "$test_file" > "$log" 2>&1; then
        cat "$log"
        rm -f "$log"
        return 1
    fi
    cat "$log"
    grep -Eq '^# pass [1-9][0-9]*$' "$log" || { rm -f "$log"; return 1; }
    rm -f "$log"
}
run_case tests/Browser/BuilderPublicationTest.mjs 'Builder homepage needs explicit confirmation'
run_case tests/Browser/CustomerServiceNavigationTest.mjs 'a Stripe return finds an older saved invoice'
run_case tests/Browser/SiteHealthTest.mjs 'Health overview preserves context and keyboard links'
