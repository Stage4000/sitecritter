#!/usr/bin/env bash
# Disposable proof only. Takes no domains, endpoints, or production credentials.
set -euo pipefail
export LC_ALL=C
if [[ $# -ne 0 ]]; then
    echo "Usage: $0 (no arguments)" >&2
    exit 2
fi
for tool in unshare ip named named-checkconf dig; do command -v "$tool" >/dev/null; done
scratch=$(mktemp -d)
trap 'rm -rf -- "$scratch"' EXIT
unshare --user --map-root-user --net -- bash -s -- "$scratch" <<'LAB'
set -euo pipefail
cd "$1"
ip link set lo up
[[ $(ip -o link show | wc -l) -eq 1 ]]
[[ -z $(ip -4 route show) && -z $(ip -6 route show) ]]
for addr in 10 11 12 13 14; do ip addr add "127.0.0.$addr/32" dev lo; done
pids=()
stop() {
    local pid
    for pid in "${pids[@]}"; do kill "$pid" 2>/dev/null || :; done
    for pid in "${pids[@]}"; do wait "$pid" 2>/dev/null || :; done
    pids=()
}
cleanup() {
    local result=$?
    stop
    if (( result != 0 )); then
        for log in *.log; do [[ ! -f "$log" ]] || tail -n 12 "$log" >&2; done
    fi
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
start() {
    local name=$1 address=$2 recursive=$3 zone=$4
    cat > "$name.conf" <<EOF
options { directory "$PWD"; listen-on port 53 { $address; }; listen-on-v6 { none; };
 pid-file "$PWD/$name.pid"; session-keyfile "$PWD/$name.key";
 recursion $recursive; dnssec-validation no; empty-zones-enable no;
 allow-query { 127.0.0.0/8; }; allow-transfer { none; }; notify no; };
controls {};
$zone
EOF
    named-checkconf -z "$name.conf" >/dev/null
    named -4 -g -n 1 -U 1 -c "$PWD/$name.conf" > "$name.log" 2>&1 &
    pids+=("$!")
}
dns() { dig "@127.0.0.$1" -p 53 +time=1 +tries=1 "${@:2}"; }
parent() {
    dns 10 +norecurse +noall +authority app.lab.invalid. NS |
        awk '$1=="app.lab.invalid." && $3=="IN" && $4=="NS" { print $5 }' | sort
}
authority() {
    local result
    result=$(dns "$1" +norecurse +noall +comments +answer app.lab.invalid. NS) || return 1
    grep -Eq 'status: NOERROR,' <<< "$result" || return 1
    grep -Eq '^;; flags: ([^;]* )?aa[ ;]' <<< "$result" || return 1
    awk '$1=="app.lab.invalid." && $3=="IN" && $4=="NS" { print $5 }' <<< "$result" | sort
}
recursive() {
    dns 14 +noall +answer app.lab.invalid. NS |
        awk '$1=="app.lab.invalid." && $3=="IN" && $4=="NS" { print $5 }' | sort
}
retry_expected() {
    local want=$1 actual='' attempt
    shift
    for ((attempt=0; attempt<15; attempt++)); do
        if actual=$("$@") && [[ "$actual" == "$want" ]]; then return 0; fi
        sleep .2
    done
    printf 'Unexpected result for %s: [%s], expected [%s]\n' "$*" "$actual" "$want" >&2
    return 1
}
cat > child.zone <<'EOF'
$TTL 30
@ IN SOA ns1.app.lab.invalid. hostmaster.app.lab.invalid. (1 30 30 300 30)
@ IN NS ns1.app.lab.invalid.
@ IN NS ns2.app.lab.invalid.
@ IN A 192.0.2.42
ns1 IN A 127.0.0.11
old IN A 127.0.0.12
ns2 IN A 127.0.0.13
EOF
cat > wrong.zone <<'EOF'
$TTL 30
@ IN SOA ns2.app.lab.invalid. hostmaster.app.lab.invalid. (2 30 30 300 30)
@ IN NS ns1.app.lab.invalid.
@ IN NS old.app.lab.invalid.
ns1 IN A 127.0.0.11
old IN A 127.0.0.12
EOF
phase() {
    local delegated=$1 second_zone=$2
    cat > parent.zone <<EOF
\$TTL 30
@ IN SOA ns.lab.invalid. hostmaster.lab.invalid. (1 30 30 300 30)
@ IN NS ns.lab.invalid.
ns IN A 127.0.0.10
app IN NS ns1.app.lab.invalid.
app IN NS $delegated.app.lab.invalid.
ns1.app IN A 127.0.0.11
old.app IN A 127.0.0.12
ns2.app IN A 127.0.0.13
EOF
    start parent 127.0.0.10 no "zone \"lab.invalid\" { type primary; file \"parent.zone\"; };"
    start ns1 127.0.0.11 no "zone \"app.lab.invalid\" { type primary; file \"child.zone\"; };"
    if [[ "$delegated" == old ]]; then
        start old 127.0.0.12 no "zone \"app.lab.invalid\" { type primary; file \"child.zone\"; };"
    fi
    start ns2 127.0.0.13 no "zone \"app.lab.invalid\" { type primary; file \"$second_zone.zone\"; };"
    start resolver 127.0.0.14 yes 'zone "lab.invalid" { type static-stub; server-addresses { 127.0.0.10; }; };'
}
expected=$'ns1.app.lab.invalid.\nns2.app.lab.invalid.'
stale=$'ns1.app.lab.invalid.\nold.app.lab.invalid.'
phase old child
retry_expected "$stale" parent
retry_expected "$expected" authority 11
retry_expected "$expected" authority 13
retry_expected "$expected" recursive
echo 'PASS: recursive and intended child answers match while the actual parent referral is stale.'
stop
phase ns2 wrong
retry_expected "$expected" parent
retry_expected "$expected" authority 11
retry_expected "$stale" authority 13
echo 'PASS: parent referral matches while an intended authoritative server still serves stale NS.'
stop
phase ns2 child
retry_expected "$expected" parent
retry_expected "$expected" authority 11
retry_expected "$expected" authority 13
retry_expected "$expected" recursive
echo 'PASS: the corrected parent and both intended authorities agree in this disposable lab.'
LAB
