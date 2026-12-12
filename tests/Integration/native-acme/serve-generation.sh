#!/bin/bash
set -euo pipefail
umask 077
# Isolated evidence only. No reload of a system service and no external listener.
if [[ $# != 1 || $PWD != /tmp/sc-native-acme.* ]] ||
    [[ $(ip -o link show | wc -l) != 1 || -n $(ip route show) ]]; then
    printf 'Requires the loopback-only native ACME rehearsal workspace.\n' >&2
    exit 64
fi
root=serving-fixture
lineage=config/live/pilot.example
port=15556
server=''

stop() {
    if [[ -n $server ]]; then
        kill "$server" 2>/dev/null || :
        wait "$server" 2>/dev/null || :
        server=''
    fi
}
trap stop EXIT
fingerprint() { openssl x509 -in "$1" -sha256 -fingerprint -noout; }
observe() {
    timeout 2 openssl s_client -connect "127.0.0.1:$port" -servername pilot.example </dev/null 2>/dev/null |
        openssl x509 -sha256 -fingerprint -noout 2>/dev/null
}
start() {
    openssl s_server -quiet -www -accept "127.0.0.1:$port" \
        -cert "$root/active/fullchain.pem" -key "$root/active/privkey.pem" >"$root/listener.log" 2>&1 &
    server=$!
    for _ in $(seq 1 25); do
        if observe >/dev/null; then return 0; fi
        sleep .1
    done
    return 1
}
pin() {
    mkdir -m 0700 "$root/$1"
    install -m 0600 "$lineage/fullchain.pem" "$lineage/privkey.pem" "$root/$1/"
}
select_generation() {
    case "$1" in first|second) ;; *) return 1;; esac
    ln -s "$1" "$root/new" || return 1
    mv -Tf -- "$root/new" "$root/active"
}
publish() {
    local expected=$1 observe_after=$2
    # Stage and compare the exact saved candidate before changing the selector.
    if [[ $(fingerprint "$root/second/fullchain.pem") != "$expected" ]]; then
        return 2
    fi
    select_generation second || return 1
    stop
    if start && [[ $(observe) == "$observe_after" ]]; then
        return 0
    fi
    # A reload or observed-proof failure is not success. Restore the earlier
    # selector and independently check its served leaf before reporting rollback.
    stop
    select_generation first || return 1
    start && [[ $(observe) == "$first" ]] || return 1
    return 3
}
case "$1" in
    save)
        mkdir -m 0700 "$root"
        pin first
        select_generation first
        exit 0
        ;;
    check) ;;
    *) exit 64 ;;
esac

pin second
first=$(fingerprint "$root/first/fullchain.pem")
second=$(fingerprint "$root/second/fullchain.pem")
[[ -n $first && -n $second && $first != "$second" && $(readlink "$root/active") == first ]]
start
[[ $(observe) == "$first" ]]

rc=0; publish "$first" "$first" || rc=$?
[[ $rc == 2 && $(readlink "$root/active") == first && $(observe) == "$first" ]]
printf 'SERVING_GENERATION_REFUSED_WRONG_CANDIDATE_BEFORE_SWITCH\n'

rc=0; publish "$second" "$first" || rc=$?
[[ $rc == 3 && $(readlink "$root/active") == first && $(observe) == "$first" ]]
printf 'SERVING_GENERATION_RESTORED_PREVIOUS_LEAF_AFTER_PROOF_MISMATCH\n'

publish "$second" "$second"
[[ $(readlink "$root/active") == second && $(observe) == "$second" ]]
stop
start
[[ $(observe) == "$second" && $(fingerprint "$root/first/fullchain.pem") == "$first" ]]
printf 'SERVING_GENERATION_RESTART_SERVED_EXACT_PINNED_LEAF\n'
