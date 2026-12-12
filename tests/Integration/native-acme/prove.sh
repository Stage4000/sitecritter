#!/bin/bash
set -euo pipefail
umask 077
# Isolate before any daemon starts and reject arguments.
if (($#)); then printf 'Use a private network namespace; this fixture takes no arguments.\n' >&2; exit 64; fi
if test "$(ip -o link show | wc -l)" -ne 1 || test -n "$(ip route show)"; then
    printf 'Use unshare -Urn; this fixture requires a loopback-only namespace.\n' >&2; exit 64
fi
source_dir=$(cd -- "$(dirname -- "$0")" && pwd -P)
app_root=$(cd -- "$source_dir/../../.." && pwd -P)
SC_BIND_BIN=$(command -v "${SC_BIND_BIN:-named}")
SC_PEBBLE_BIN=$(command -v "${SC_PEBBLE_BIN:-pebble}")
export SC_CERTBOT_BIN
SC_CERTBOT_BIN=$(command -v "${SC_CERTBOT_BIN:-certbot}")
workdir=$(mktemp -d /tmp/sc-native-acme.XXXXXX)
cd "$workdir"
n=''
p=''
tls=''
cleanup() {
    stop_tls
    test -z "$n" || kill "$n" 2>/dev/null || :
    test -z "$p" || kill "$p" 2>/dev/null || :
    if test -n "$n"; then wait "$n" 2>/dev/null || :; fi
    if test -n "$p"; then wait "$p" 2>/dev/null || :; fi
    cd /tmp
    if [[ $workdir == /tmp/sc-native-acme.* ]]; then rm -rf -- "$workdir"; fi
}
stop_tls() {
    if [[ -n $tls ]]; then kill "$tls" 2>/dev/null || :; wait "$tls" 2>/dev/null || :; tls=''; fi
}
leaf_fingerprint() { openssl x509 -noout -fingerprint -sha256 -in config/live/pilot.example/cert.pem; }
served_fingerprint() {
    timeout 2 openssl s_client -connect 127.0.0.1:15555 -servername pilot.example </dev/null 2>/dev/null \
      | openssl x509 -noout -fingerprint -sha256 2>/dev/null
}
start_tls() {
    openssl s_server -quiet -www -accept 127.0.0.1:15555 \
      -cert config/live/pilot.example/fullchain.pem -key config/live/pilot.example/privkey.pem >tls.log 2>&1 &
    tls=$!
    for _ in $(seq 1 30); do
        if served_fingerprint >/dev/null; then return; fi
        sleep .1
    done
    printf 'Isolated HTTPS listener did not start.\n' >&2; return 1
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
ip link set lo up
test "$(ip -o link show | wc -l)" -eq 1
test -z "$(ip route show)"
root=$(pwd -P)
mkdir -p named config work logs
openssl req -new -x509 -nodes -newkey ec -pkeyopt ec_paramgen_curve:P-256 \
  -subj /CN=SiteCritter-Isolated-ACME-Directory -addext basicConstraints=critical,CA:TRUE \
  -addext subjectAltName=IP:127.0.0.1 -keyout directory.key -out directory.crt -days 1 >/dev/null 2>&1
secret=$(openssl rand -base64 32)
cat >named/config <<EOF
options { directory "$root/named"; listen-on port 15355 { 127.0.0.1; }; listen-on-v6 { none; };
  pid-file "$root/named/pid"; session-keyfile "$root/named/session.key"; recursion no;
  dnssec-validation no; allow-query { 127.0.0.1; }; };
controls {};
key "sc-fixture" { algorithm hmac-sha256; secret "$secret"; };
zone "pilot.example" { type primary; file "pilot.zone"; notify no;
  update-policy { grant sc-fixture name _acme-challenge.pilot.example. TXT; }; };
EOF
cat >named/pilot.zone <<'EOF'
$TTL 60
@ IN SOA ns.pilot.example. webmaster.pilot.example. ( 1 60 60 60 60 )
@ IN NS ns.pilot.example.
ns IN A 127.0.0.1
@ IN A 127.0.0.1
sentinel IN TXT "untouched"
EOF
cat >credentials.ini <<EOF
dns_rfc2136_server = 127.0.0.1
dns_rfc2136_port = 15355
dns_rfc2136_name = sc-fixture.
dns_rfc2136_secret = $secret
dns_rfc2136_algorithm = HMAC-SHA256
EOF
cat >pebble.json <<EOF
{"pebble":{"listenAddress":"127.0.0.1:15443","managementListenAddress":"127.0.0.1:15444","certificate":"$root/directory.crt","privateKey":"$root/directory.key","httpPort":15002,"tlsPort":15001}}
EOF
touch cli.ini
cat >fixture-certbot <<'EOF'
#!/bin/bash
set -euo pipefail
w=$(cd -- "$(dirname -- "$0")" && pwd -P)
export REQUESTS_CA_BUNDLE="$w/directory.crt"
exec "$SC_CERTBOT_BIN" --config "$w/cli.ini" --config-dir "$w/config" \
  --work-dir "$w/work" --logs-dir "$w/logs" "$@"
EOF
chmod 0700 fixture-certbot
"$SC_BIND_BIN" -4 -g -n 1 -U 1 -c "$root/named/config" >named.log 2>&1 &
n=$!
env -u PEBBLE_VA_ALWAYS_VALID PEBBLE_VA_NOSLEEP=1 PEBBLE_WFE_NONCEREJECT=0 PEBBLE_AUTHZREUSE=0 \
  "$SC_PEBBLE_BIN" -config "$root/pebble.json" -dnsserver 127.0.0.1:15355 -strict >pebble.log 2>&1 &
p=$!
for i in $(seq 1 42); do
   if curl -fsS --max-time 1 --cacert directory.crt https://127.0.0.1:15443/dir >/dev/null 2>&1 \
      && test "$(dig @127.0.0.1 -p 15355 +time=1 +tries=1 +short pilot.example A)" = 127.0.0.1; then break; fi
   sleep .2
done
curl -fsS --max-time 2 --cacert directory.crt https://127.0.0.1:15443/dir >/dev/null
test "$(dig @127.0.0.1 -p 15355 +time=1 +tries=1 +short pilot.example A)" = 127.0.0.1
./fixture-certbot plugins >plugins.txt 2>&1; grep -F 'dns-rfc2136' plugins.txt
php "$source_dir/exercise.php" "$app_root" issue | tee issue.log
test -z "$(dig @127.0.0.1 -p 15355 +time=1 +tries=1 +short _acme-challenge.pilot.example TXT)"
issue_leaf=$(leaf_fingerprint)
start_tls
test "$(served_fingerprint)" = "$issue_leaf"
php "$source_dir/exercise.php" "$app_root" renew | tee renew.log
test -z "$(dig @127.0.0.1 -p 15355 +time=1 +tries=1 +short _acme-challenge.pilot.example TXT)"
test "$(grep '^CERTIFICATE_SERIAL=' issue.log)" != "$(grep '^CERTIFICATE_SERIAL=' renew.log)"
renewed_leaf=$(leaf_fingerprint)
test "$renewed_leaf" != "$issue_leaf"
test "$(served_fingerprint)" = "$issue_leaf"
stop_tls
start_tls
test "$(served_fingerprint)" = "$renewed_leaf"
lineage_before=$(readlink config/live/pilot.example/cert.pem)
php "$source_dir/reject-renewal.php" "$app_root"
lineage_after=$(readlink config/live/pilot.example/cert.pem)
rejected_leaf=$(leaf_fingerprint)
test -z "$(dig @127.0.0.1 -p 15355 +time=1 +tries=1 +short _acme-challenge.pilot.example TXT)"
test "$(served_fingerprint)" = "$renewed_leaf"
stop_tls
start_tls
if [[ $lineage_before != "$lineage_after" && $rejected_leaf != "$renewed_leaf" ]]; then
    test "$(served_fingerprint)" = "$rejected_leaf"
    printf 'REJECTED_RENEWAL_LINEAGE_ADVANCED_AND_RESTART_SERVED_UNCOMMITTED_LEAF\n'
else
    test "$lineage_before" = "$lineage_after"
    test "$rejected_leaf" = "$renewed_leaf"
    test "$(served_fingerprint)" = "$renewed_leaf"
    printf 'REJECTED_RENEWAL_LINEAGE_AND_RESTART_PRESERVED_APPROVED_LEAF\n'
fi
php "$source_dir/exercise.php" "$app_root" denied
test -z "$(dig @127.0.0.1 -p 15355 +time=1 +tries=1 +short _acme-challenge.other.pilot.example TXT)"
test "$(dig @127.0.0.1 -p 15355 +time=1 +tries=1 +short sentinel.pilot.example TXT)" = '"untouched"'
test "$(grep -c "adding an RR at '_acme-challenge.pilot.example' TXT" named.log)" -ge 4
printf 'PRIVATE_RFC2136_DNS01_ISSUANCE_RENEWAL_SCOPE_AND_CLEANUP_VERIFIED\n'
