#!/usr/bin/env bash
# Disposable component fixture. Run only in the network-none hosted job.
set -euo pipefail
test "$(id -u)" = 0
test -e /.dockerenv
test "$(ip -o link show | awk '{print $2}')" = lo:
test -z "$(ip route show default)"
test -z "$(ip -6 route show default)"
test -z "$(ss -ltnH)"
test -r /source/tests/bootstrap.php
test ! -e /run/sitecritter-fpm
work=$(mktemp -d /tmp/sc-native.XXXXXX)
dbpid= fpmpid= apachepid=
cleanup() {
    status=$?
    trap - EXIT
    for pid in "$apachepid" "$fpmpid" "$dbpid"; do
        if [[ -n "$pid" ]]; then kill "$pid" 2>/dev/null || true; fi
    done
    for pid in "$apachepid" "$fpmpid" "$dbpid"; do
        if [[ -n "$pid" ]]; then wait "$pid" 2>/dev/null || true; fi
    done
    if (( status != 0 )); then
        for log in db fpm apache; do
            if [[ -f "$work/$log.log" ]]; then tail -n 20 "$work/$log.log"; fi
        done
    fi
    rm -rf -- "$work" /run/sitecritter-fpm
    exit "$status"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
chmod 0755 "$work"
sites="$work/sites"
site="$sites/service-1"
install -d -m 0755 "$sites" "$site" "$site/public" "$site/data" /run/sitecritter-fpm
# The account is fixture-only, built into the image before the read-only run.
id scsite_1 >/dev/null
install -d -o mysql -g mysql -m 0750 "$work/sql"
install -d -o mysql -g mysql -m 0755 "$site/data/db"
install -d -o scsite_1 -g scsite_1 -m 0700 "$site/data/tmp" "$site/data/sessions"
mariadb-install-db --no-defaults --user=mysql --datadir="$work/sql" --skip-test-db --auth-root-authentication-method=socket > "$work/db.log" 2>&1
dbsocket="$site/data/db/fixture.sock"
mariadbd --no-defaults --user=mysql --datadir="$work/sql" --socket="$dbsocket" \
    --pid-file="$work/sql/db.pid" --skip-networking >> "$work/db.log" 2>&1 &
dbpid=$!
wait_for() {
    for _ in {1..80}; do
        if "$@" >/dev/null 2>&1; then return; fi
        sleep .25
    done
    return 1
}
wait_for mariadb-admin --no-defaults --protocol=socket --socket="$dbsocket" ping
mariadb --no-defaults --protocol=socket --socket="$dbsocket" --user=root <<'SQL'
CREATE DATABASE native_fixture;
CREATE USER 'native_fixture'@'localhost' IDENTIFIED BY 'synthetic-fixture-only';
GRANT SELECT, INSERT ON native_fixture.* TO 'native_fixture'@'localhost';
CREATE TABLE native_fixture.visits (value VARCHAR(40) NOT NULL);
SQL
cat > "$site/public/check.php" <<'PHP'
<?php
declare(strict_types=1);
header('Content-Type: text/plain');
if (PHP_SAPI !== 'fpm-fcgi' || !is_file('/public/fixture.txt')) {
    http_response_code(500);
    exit('Unexpected fixture runtime');
}
$pdo = new PDO('mysql:unix_socket=/data/db/fixture.sock;dbname=native_fixture;charset=utf8mb4',
    'native_fixture', 'synthetic-fixture-only', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->prepare('INSERT INTO visits(value) VALUES (?)')->execute(['native-round-trip']);
echo PHP_SAPI . ':' . $pdo->query('SELECT value FROM visits')->fetchColumn();
PHP
printf 'native-static-fixture\n' > "$site/public/fixture.txt"

# Run the repository renderers; keep the tenant FPM pool byte-for-byte.
# The only vhost translation is its outer address: no Host, chroot or
# FastCGI rule is rewritten. curl supplies the normal Host header explicitly.
php /dev/stdin "$work" "$sites" <<'PHP'
<?php
require '/source/tests/bootstrap.php';
[$script, $work, $sites] = $argv;
$target = App\Hosting\RuntimeTarget::fromService(['id'=>1,'customer_id'=>2,
    'service_type'=>'website_hosting'], $sites);
$fpm = (new App\Hosting\PhpFpmPoolConfig())->render($target);
$apache = (new App\Hosting\ApacheSiteConfig())->render($target, [
    ['service_id'=>1,'customer_id'=>2,'domain_name'=>'site.customer.invalid',
     'is_primary'=>1,'status'=>'dns_ready'],
], 'panel.control.invalid', 'active');
$translated = str_replace('<VirtualHost *:80>', '<VirtualHost 127.0.0.1:18759>', $apache, $count);
if ($count !== 1 || !str_contains($fpm, 'listen = /run/sitecritter-fpm/scsite_1.sock')) {
    throw new RuntimeException('Unexpected native renderer boundary');
}
file_put_contents("$work/pool.conf", $fpm);
file_put_contents("$work/tenant.conf", $translated);
echo 'Renderer output digests (original): Apache ', hash('sha256', $apache),
    ' FPM ', hash('sha256', $fpm), PHP_EOL;
PHP
cat > "$work/fpm.conf" <<EOF
[global]
pid = $work/fpm.pid
error_log = $work/fpm.log
include = $work/pool.conf
EOF
cat > "$work/httpd.conf" <<EOF
ServerRoot "/etc/apache2"
DefaultRuntimeDir "$work"
PidFile "$work/httpd.pid"
Listen 127.0.0.1:18759
ServerName 127.0.0.1
LoadModule mpm_event_module /usr/lib/apache2/modules/mod_mpm_event.so
LoadModule authz_core_module /usr/lib/apache2/modules/mod_authz_core.so
LoadModule proxy_module /usr/lib/apache2/modules/mod_proxy.so
LoadModule proxy_fcgi_module /usr/lib/apache2/modules/mod_proxy_fcgi.so
LoadModule dir_module /usr/lib/apache2/modules/mod_dir.so
User www-data
Group www-data
ErrorLog "$work/apache.log"
Include "$work/tenant.conf"
EOF
apache2 -v
php-fpm8.3 --version
mariadbd --version
php-fpm8.3 -t -y "$work/fpm.conf"
apache2 -t -f "$work/httpd.conf"
php-fpm8.3 -F -y "$work/fpm.conf" &
fpmpid=$!
wait_for test -S /run/sitecritter-fpm/scsite_1.sock
test "$(stat -c '%a %U' /run/sitecritter-fpm/scsite_1.sock)" = '600 www-data'
apache2 -DFOREGROUND -f "$work/httpd.conf" &
apachepid=$!
base=http://127.0.0.1:18759
good=(curl --noproxy '*' --fail --silent --show-error --max-time 4 -H 'Host: site.customer.invalid')
wait_for "${good[@]}" "$base/fixture.txt"
test "$(ss -ltnH | awk '{print $4}')" = 127.0.0.1:18759
test "$("${good[@]}" "$base/fixture.txt")" = native-static-fixture
test "$("${good[@]}" "$base/check.php")" = fpm-fcgi:native-round-trip
test "$(curl --noproxy '*' --silent --show-error --max-time 4 -o /dev/null -w '%{http_code}' \
    -H 'Host: panel.control.invalid' "$base/fixture.txt")" = 403
test "$(mariadb --no-defaults --protocol=socket --socket="$dbsocket" --user=root -NB \
    -e 'SELECT COUNT(*) FROM native_fixture.visits')" = 1
echo 'PASS: one static asset, FPM route and durable fixture database row; wrong Host denied; only one loopback TCP listener'
