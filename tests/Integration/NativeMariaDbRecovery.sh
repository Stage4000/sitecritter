#!/usr/bin/env bash
# Only the disposable network-none hosted container may run this fixture.
set -euo pipefail
test "$(id -u)" = 0
test -e /.dockerenv
test "$(ip -o link show | awk '{print $2}')" = lo:
test -z "$(ip route show default)"
test -z "$(ip -6 route show default)"
test -z "$(ss -ltnH)"
test ! -e /run/sitecritter-fpm
id scsite_1 >/dev/null
id scsite_2 >/dev/null
work=$(mktemp -d /tmp/sc-fpm-recovery.XXXXXX)
dbpid=
cleanup() {
    status=$?
    trap - EXIT
    if [[ -n "$dbpid" ]]; then
        kill "$dbpid" 2>/dev/null || true
        wait "$dbpid" 2>/dev/null || true
    fi
    if (( status != 0 )) && [[ -f "$work/db.log" ]]; then tail -n 20 "$work/db.log"; fi
    rm -rf -- "$work" /run/sitecritter-fpm
    exit "$status"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
chmod 0755 "$work"
install -d -o mysql -g mysql -m 0750 "$work/sql"
install -d -m 0755 /run/sitecritter-fpm
mariadb-install-db --no-defaults --user=mysql --datadir="$work/sql" \
    --skip-test-db --auth-root-authentication-method=socket > "$work/db.log" 2>&1
dbsocket="$work/sql/fixture.sock"
mariadbd --no-defaults --user=mysql --datadir="$work/sql" --socket="$dbsocket" \
    --pid-file="$work/sql/db.pid" --bind-address=127.0.0.1 --port=3307 \
    --skip-name-resolve >> "$work/db.log" 2>&1 &
dbpid=$!
for _ in {1..80}; do
    if mariadb-admin --no-defaults --protocol=socket --socket="$dbsocket" ping >/dev/null 2>&1; then break; fi
    kill -0 "$dbpid"
    sleep .25
done
mariadb --no-defaults --protocol=socket --socket="$dbsocket" --user=root <<'SQL'
CREATE USER 'recovery_admin'@'127.0.0.1' IDENTIFIED BY 'recovery-fixture-only';
GRANT ALL PRIVILEGES ON *.* TO 'recovery_admin'@'127.0.0.1' WITH GRANT OPTION;
SQL
test "$(ss -ltnH | awk '{print $4}')" = 127.0.0.1:3307
export RECOVERY_TEST_ALLOW_CREATE=1
export RECOVERY_TEST_DSN='mysql:host=127.0.0.1;port=3307;charset=utf8mb4'
export RECOVERY_TEST_USER=recovery_admin
export RECOVERY_TEST_PASSWORD=recovery-fixture-only
export PYTHONDONTWRITEBYTECODE=1
python3 -I /source/tests/Integration/NativeMariaDbRecoveryTest.py
SC_RESTORE_SCHEMA_FIXTURE=isolated-disposable SC_RESTORE_SCHEMA_SOCKET="$dbsocket" python3 -I /source/tests/Integration/RawRestoreSchemaTest.py -v
test "$(ss -ltnH | awk '{print $4}')" = 127.0.0.1:3307
echo 'PASS: six MariaDB recovery cases with real Apache/FPM HTTP, separate fixture UIDs, grant denials and no automatic replay; no platform activation'
