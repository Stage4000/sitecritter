#!/bin/bash
set -euo pipefail
. /etc/os-release
test "$VERSION_ID" = 26.04
test "$(systemd-detect-virt --vm)" = qemu
test "$(hostname)" = sc-resolute-imap-fixture
test "$(ls -1 /sys/class/net)" = lo
test -b /dev/disk/by-label/SC_IMAP_FIXTURE
test "$(ss -H -ltn | awk '{print $4}')" = 127.0.0.1:11430
test -S /var/spool/postfix/private/sc-fixture-auth
test -S /var/spool/postfix/private/sc-fixture-lmtp
test "$(stat -c '%a %G' /var/spool/postfix/private/sc-fixture-auth)" = '660 postfix'
test "$(stat -c '%a %G' /var/spool/postfix/private/sc-fixture-lmtp)" = '660 postfix'
test -s /etc/postfix/master.cf.proto
test -s /usr/share/postfix/main.cf.debian
test ! -e /run/sc-mail-guest/fixture-postfix-used
touch /run/sc-mail-guest/fixture-postfix-used
install -d -m 0750 -o root -g postfix /run/sc-postfix-tls
install -m 0644 -o root -g postfix /run/sc-mail-guest/cert.pem /run/sc-postfix-tls/cert.pem
install -m 0640 -o root -g postfix /run/sc-mail-guest/key.pem /run/sc-postfix-tls/key.pem
install -m 0644 /usr/share/postfix/main.cf.debian /etc/postfix/main.cf
# Keep the distribution's Unix workers. Replace every TCP listener with our
# single loopback-only submission service before starting the daemon.
awk '
  /^[^#[:space:]]/ { drop = ($2 == "inet") }
  !drop { print }
' /etc/postfix/master.cf.proto > /etc/postfix/master.cf
printf '\n127.0.0.1:11587 inet n - n - - smtpd\n' >> /etc/postfix/master.cf
chmod 0644 /etc/postfix/master.cf
install -m 0640 -o root -g postfix /dev/null /etc/postfix/sc-fixture-recipient-mysql.cf
cat > /etc/postfix/sc-fixture-recipient-mysql.cf <<SQL
hosts = unix:/run/mysqld/mysqld.sock
user = sc_smtp_recipient_fixture
password = $SC_SMTP_RECIPIENT_DB
dbname = sc_imap_fixture
retry_interval = 3
query = SELECT 1 FROM sc_native_mailbox_delivery WHERE recipient = '%s' AND BINARY recipient = BINARY '%s'
SQL
# Allow the synthetic purchased inbox to claim only its own envelope sender.
# SASL remains bound to the current native mailbox and authorizes no alias login.
printf '%s\n' 'test@alpha.example test@alpha.example' 'test@beta.example test@beta.example' \
 'owned.inbox@gamma.example owned.inbox@gamma.example' > /etc/postfix/sc-fixture-sender-owner
postmap /etc/postfix/sc-fixture-sender-owner
while IFS= read -r setting; do
  case "$setting" in ''|\#*) continue;; esac
  postconf -e "$setting"
done < mail/postfix-fixture.conf
chmod 0644 /etc/postfix/main.cf
chgrp postfix /etc/postfix/sc-fixture-sender-owner /etc/postfix/sc-fixture-sender-owner.db
chmod 0640 /etc/postfix/sc-fixture-sender-owner /etc/postfix/sc-fixture-sender-owner.db
test "$(runuser -u postfix -- postmap -q test@alpha.example mysql:/etc/postfix/sc-fixture-recipient-mysql.cf)" = 1
postfix check
postfix start
for _ in $(seq 1 40); do
  if ss -H -ltn | grep -qF '127.0.0.1:11587'; then break; fi
  sleep .25
done
test "$(ss -H -ltn | awk '{print $4}' | sort)" = "$(printf '127.0.0.1:11430\n127.0.0.1:11587')"
timeout 120s python3 mail/submission.py
timeout 120s python3 mail/smtp-recipient.py
timeout 150s python3 mail/smtp-outage.py
postfix stop
test "$(ss -H -ltn | awk '{print $4}')" = 127.0.0.1:11430
