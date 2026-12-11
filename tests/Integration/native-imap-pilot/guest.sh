#!/bin/bash
set -euo pipefail
exec >/dev/ttyS0 2>&1
. /etc/os-release
test "$VERSION_ID" = 26.04
test "$(systemd-detect-virt --vm)" = qemu
test "$(ls -1 /sys/class/net)" = lo
test -z "$(ip -4 route show default)$(ip -6 route show default)"
test -z "$(findmnt -rn -t 9p,virtiofs,nfs,nfs4,cifs)"
test "$(hostname)" = sc-resolute-imap-fixture
test ! -e /etc/mysql/mariadb.conf.d/99-sc-imap-fixture.cnf
test ! -e /var/lib/sc-mail-pilot
test -b /dev/disk/by-label/SC_IMAP_FIXTURE
cleanup(){ rc=$?; if [ "$rc" != 0 ]; then tail -n 35 /run/sc-mail-pilot/dovecot.log /run/sc-lmtp-pilot/dovecot.log 2>/dev/null || true; journalctl --no-pager -u mariadb --lines=12 || true; journalctl --no-pager -b -g postfix --lines=20 || true; fi; echo "SC_IMAP_GUEST_EXIT=$rc"; systemctl poweroff --no-block || true; }
trap cleanup EXIT
install -d -m 0755 /mnt/sc-imap-media /var/tmp/sc-mail-apt
mount -o ro,nodev,nosuid,noexec /dev/disk/by-label/SC_IMAP_FIXTURE /mnt/sc-imap-media
cd /mnt/sc-imap-media
(cd packages; sha256sum -c --status SHA256SUMS)
systemctl stop apache2.service mariadb.service php8.5-fpm.service systemd-resolved.service ssh.socket ssh.service || true
test -z "$(ss -H -ltn)"
# This isolated guest installs only from its read-only local package medium.
systemctl stop apt-daily.timer apt-daily-upgrade.timer || true
if test "$(df -Pm /var/lib | awk 'NR==2{print $4}')" -lt 768; then
  test "$(findmnt -no SOURCE /)" = /dev/vda1
  growpart /dev/vda 1
  resize2fs /dev/vda1
fi
printf '%s\n' 'deb [trusted=yes] file:/mnt/sc-imap-media/packages ./' > /var/tmp/sc-mail-apt.list
printf '#!/bin/sh\nexit 101\n' > /usr/sbin/policy-rc.d
chmod 0755 /usr/sbin/policy-rc.d
opts=(-o Dir::Etc::sourcelist=/var/tmp/sc-mail-apt.list -o Dir::Etc::sourceparts=- -o Dir::State::lists=/var/tmp/sc-mail-apt -o Acquire::Languages=none -o DPkg::Lock::Timeout=90)
export DEBIAN_FRONTEND=noninteractive
apt-get "${opts[@]}" update
printf 'postfix postfix/main_mailer_type select No configuration\npostfix postfix/mailname string smtp.fixture.example\n' | debconf-set-selections
apt-get "${opts[@]}" -y --no-install-recommends install dovecot-core dovecot-imapd dovecot-mysql dovecot-lmtpd postfix postfix-mysql
if test ! -d /var/spool/postfix/private; then install -d -m 0700 -o postfix -g root /var/spool/postfix/private; fi
dovecot --version
test -z "$(ss -H -ltn)"
printf '[mysqld]\nskip-networking\n' >/etc/mysql/mariadb.conf.d/99-sc-imap-fixture.cnf
systemctl start mariadb.service
test -z "$(ss -H -ltn)"
for name in SC_FIRST SC_SECOND SC_ROTATED SC_DB SC_LMTP_DB SC_SMTP_RECIPIENT_DB SC_APPLICATION_DB SC_RESTORE SC_PROVISION; do printf -v "$name" '%s' "$(openssl rand -hex 24)"; export "$name"; done
hash1="$(php -r 'echo password_hash(getenv("SC_FIRST"), PASSWORD_DEFAULT);')"
hash2="$(php -r 'echo password_hash(getenv("SC_SECOND"), PASSWORD_DEFAULT);')"
mysql=(mariadb --protocol=socket)
"${mysql[@]}" -e 'CREATE DATABASE sc_imap_fixture CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
for f in mail/migrations/*.sql; do "${mysql[@]}" sc_imap_fixture < "$f"; done
"${mysql[@]}" sc_imap_fixture <<SQL
INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES (1,'Alpha','billing@alpha.example',NOW(),NOW()),(2,'Beta','billing@beta.example',NOW(),NOW());
INSERT INTO users(id,customer_id,name,email,password_hash,created_at,updated_at) VALUES (102,1,'Alpha owner','owner@alpha.example','not-used',NOW(),NOW()),(202,2,'Beta owner','owner@beta.example','not-used',NOW(),NOW());
INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES(3,'Gamma','billing@gamma.example',NOW(),NOW());
INSERT INTO users(id,customer_id,name,email,password_hash,created_at,updated_at) VALUES(302,3,'Gamma owner','owner@gamma.example','not-used',NOW(),NOW());
INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES (1,'Fixture','website_hosting',NOW(),NOW());
INSERT INTO plans(id,product_id,name,price_monthly,created_at,updated_at) VALUES (1,1,'Fixture',0,NOW(),NOW());
INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,parent_service_id,created_at,updated_at) VALUES (11,1,1,'A site','website_hosting','active','active',NULL,NOW(),NOW()),(21,2,1,'B site','website_hosting','active','active',NULL,NOW(),NOW());
INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,parent_service_id,created_at,updated_at) VALUES (12,1,1,'A mail','email_service','active','active',11,NOW(),NOW()),(22,2,1,'B mail','email_service','active','active',21,NOW(),NOW());
INSERT INTO domains(id,customer_id,service_id,domain_name,status,created_at,updated_at) VALUES (1001,1,11,'alpha.example','active',NOW(),NOW()),(2001,2,21,'beta.example','active',NOW(),NOW());
INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,parent_service_id,purchased_mailbox_slots,created_at,updated_at)
VALUES (31,3,1,'Gamma website','website_hosting','active','active',NULL,NULL,NOW(),NOW()),(32,3,1,'Gamma mail','email_service','active','active',31,1,NOW(),NOW());
INSERT INTO domains(id,customer_id,service_id,domain_name,is_primary,status,created_at,updated_at) VALUES(3001,3,31,'gamma.example',1,'active',NOW(),NOW());
INSERT INTO mailboxes(id,service_id,domain_id,local_part,email_address,password_hash,status,mailbox_path,provisioned_at,created_at,updated_at) VALUES (101,12,1001,'test','test@alpha.example','$hash1','active','/run/sc-mail-app/alpha',NOW(),NOW(),NOW()),(201,22,2001,'test','test@beta.example','$hash2','active','/run/sc-mail-app/beta',NOW(),NOW(),NOW());
INSERT INTO mailboxes(id,service_id,domain_id,local_part,email_address,password_hash,status,service_hold,mailbox_path,provisioned_at,created_at,updated_at) VALUES (102,12,1001,'paused','paused@alpha.example','$hash1','suspended',0,'/run/sc-mail-app/paused',NOW(),NOW(),NOW()),(103,12,1001,'legacy','legacy@alpha.example','$hash1','suspended',1,'/run/sc-mail-app/legacy',NOW(),NOW(),NOW());
INSERT INTO mail_forwarders(service_id,domain_id,source_address,destination_address,status,created_at,updated_at) VALUES (12,1001,'alias@alpha.example','test@alpha.example','paused',NOW(),NOW());
SQL
"${mysql[@]}" sc_imap_fixture < mail/authority.sql
"${mysql[@]}" sc_imap_fixture <<SQL
CREATE USER 'sc_mail_app_fixture'@'localhost' IDENTIFIED BY '$SC_APPLICATION_DB';
GRANT SELECT ON sc_imap_fixture.* TO 'sc_mail_app_fixture'@'localhost';
GRANT INSERT, UPDATE ON sc_imap_fixture.mailboxes TO 'sc_mail_app_fixture'@'localhost';
GRANT INSERT ON sc_imap_fixture.mail_forwarders TO 'sc_mail_app_fixture'@'localhost';
GRANT INSERT, UPDATE ON sc_imap_fixture.jobs TO 'sc_mail_app_fixture'@'localhost';
GRANT INSERT, UPDATE ON sc_imap_fixture.job_attempts TO 'sc_mail_app_fixture'@'localhost';
GRANT INSERT ON sc_imap_fixture.notifications TO 'sc_mail_app_fixture'@'localhost';
GRANT INSERT ON sc_imap_fixture.dns_zones TO 'sc_mail_app_fixture'@'localhost';
GRANT INSERT, UPDATE ON sc_imap_fixture.dns_records TO 'sc_mail_app_fixture'@'localhost';
GRANT INSERT ON sc_imap_fixture.service_events TO 'sc_mail_app_fixture'@'localhost';
GRANT INSERT ON sc_imap_fixture.audit_logs TO 'sc_mail_app_fixture'@'localhost';
CREATE USER 'sc_imap_fixture'@'localhost' IDENTIFIED BY '$SC_DB';
GRANT SELECT (email_address, password_hash, mailbox_home, quota_mb, session_label) ON sc_imap_fixture.sc_native_imap_eligible TO 'sc_imap_fixture'@'localhost';
CREATE USER 'sc_lmtp_fixture'@'localhost' IDENTIFIED BY '$SC_LMTP_DB';
GRANT SELECT (recipient, canonical_inbox, mailbox_home, quota_mb) ON sc_imap_fixture.sc_native_mailbox_delivery TO 'sc_lmtp_fixture'@'localhost';
CREATE USER 'sc_smtp_recipient_fixture'@'localhost' IDENTIFIED BY '$SC_SMTP_RECIPIENT_DB';
GRANT SELECT (recipient) ON sc_imap_fixture.sc_native_mailbox_delivery TO 'sc_smtp_recipient_fixture'@'localhost';
SQL
install -d -m 0700 /run/sc-mail-app/alpha /run/sc-mail-app/beta /run/sc-mail-app/paused /run/sc-mail-app/legacy
install -d -m 0700 /run/sc-mail-guest /run/sc-mail-apt-private
printf '[client]\nuser=sc_imap_fixture\npassword=%s\n' "$SC_DB" >/run/sc-mail-apt-private/db.cnf
reader=(mariadb --defaults-extra-file=/run/sc-mail-apt-private/db.cnf --protocol=socket -N sc_imap_fixture)
test "$("${reader[@]}" -e 'SELECT COUNT(email_address) FROM sc_native_imap_eligible')" = 2
if "${reader[@]}" -e 'SELECT COUNT(*) FROM mailboxes' >/dev/null 2>&1; then exit 1; fi
if "${reader[@]}" -e 'UPDATE sc_native_imap_eligible SET email_address=email_address' >/dev/null 2>&1; then exit 1; fi
install -d -m 0750 -o 41999 -g 41999 /var/lib/sc-mail-pilot/mail
printf '[client]\nuser=sc_lmtp_fixture\npassword=%s\n' "$SC_LMTP_DB" >/run/sc-mail-apt-private/lmtp.cnf
delivery_reader=(mariadb --defaults-extra-file=/run/sc-mail-apt-private/lmtp.cnf --protocol=socket -N sc_imap_fixture)
test "$("${delivery_reader[@]}" -e 'SELECT COUNT(recipient) FROM sc_native_mailbox_delivery')" = 2
if "${delivery_reader[@]}" -e 'SELECT password_hash FROM sc_native_imap_eligible' >/dev/null 2>&1; then exit 1; fi
if "${delivery_reader[@]}" -e 'SELECT password_hash FROM mailboxes' >/dev/null 2>&1; then exit 1; fi
if "${delivery_reader[@]}" -e 'UPDATE sc_native_mailbox_delivery SET recipient=recipient' >/dev/null 2>&1; then exit 1; fi
printf '[client]\nuser=sc_smtp_recipient_fixture\npassword=%s\n' "$SC_SMTP_RECIPIENT_DB" >/run/sc-mail-apt-private/smtp-recipient.cnf
smtp_reader=(mariadb --defaults-extra-file=/run/sc-mail-apt-private/smtp-recipient.cnf --protocol=socket -N sc_imap_fixture)
test "$("${smtp_reader[@]}" -e 'SELECT COUNT(recipient) FROM sc_native_mailbox_delivery')" = 2
for denied in 'SELECT mailbox_home FROM sc_native_mailbox_delivery' 'SELECT canonical_inbox FROM sc_native_mailbox_delivery' 'SELECT password_hash FROM mailboxes' 'UPDATE sc_native_mailbox_delivery SET recipient=recipient'; do
 if "${smtp_reader[@]}" -e "$denied" >/dev/null 2>&1; then exit 1; fi
done
install -d -m 0755 /run/sc-mail-pilot /run/sc-lmtp-pilot
install -d -m 0710 -o 41999 -g 41999 /var/lib/sc-mail-pilot/mail/service-32
for entry in '12 alpha Alpha' '22 beta Beta'; do
  read -r service zone subject <<<"$entry"
  outer="/var/lib/sc-mail-pilot/mail/service-$service/domains/$zone.example/mailboxes/test/Maildir"
  mkdir -p "$outer"/{new,cur,tmp}
  printf 'Subject: %s fixture\r\nFrom: no-reply@fixture.example\r\n\r\nSynthetic private message\r\n' "$subject" >"$outer/new/1.fixture"
  chown -R 41999:41999 "/var/lib/sc-mail-pilot/mail/service-$service"
done
umask 077
openssl req -x509 -newkey rsa:2048 -sha256 -nodes -days 1 \
  -subj /CN=sitecritter-imap-fixture -addext subjectAltName=IP:127.0.0.1 \
  -keyout /run/sc-mail-guest/key.pem -out /run/sc-mail-guest/cert.pem \
  >/dev/null 2>&1
sed "s/__DB_PASSWORD__/$SC_DB/" mail/pilot.conf > /run/sc-mail-guest/dovecot.conf
doveconf -c /run/sc-mail-guest/dovecot.conf -n >/run/sc-mail-guest/doveconf.out
dovecot -c /run/sc-mail-guest/dovecot.conf
for _ in $(seq 1 40); do
  if ss -H -ltn | grep -qF '127.0.0.1:11430'; then break; fi
  sleep .25
done
test "$(ss -H -ltn | awk '{print $4}')" = 127.0.0.1:11430
install -m 0444 /dev/null /run/sc-lmtp-pilot/deny-passdb
test ! -s /run/sc-lmtp-pilot/deny-passdb
sed "s/__LMTP_PASSWORD__/$SC_LMTP_DB/" mail/lmtp.conf > /run/sc-mail-guest/lmtp.conf
doveconf -c /run/sc-mail-guest/lmtp.conf -n >/run/sc-mail-guest/lmtp-doveconf.out
dovecot -c /run/sc-mail-guest/lmtp.conf
for _ in $(seq 1 40); do
  if test -S /run/sc-lmtp-pilot/lmtp; then break; fi
  sleep .25
done
test "$(stat -c '%a %u' /run/sc-lmtp-pilot/lmtp)" = '600 0'
test "$(ss -H -ltn | awk '{print $4}')" = 127.0.0.1:11430
timeout 45s python3 mail/check.py --before-outage
test -S /run/sc-lmtp-pilot/auth-userdb
doveadm -c /run/sc-mail-guest/lmtp.conf user -a /run/sc-lmtp-pilot/auth-userdb -f home test@alpha.example
timeout 90s python3 mail/deliver.py
bash mail/smtp-fixture.sh
timeout 100s python3 mail/quota.py
timeout 100s python3 mail/alias.py
# The read-only fixture ISO root is private. Stage only committed application
# source for the non-root synthetic worker, never the root-only guest credentials.
worker_code=/run/sc-mail-app-code
test ! -e "$worker_code"
test -z "$(find mail/app/src -type l -print -quit)"
install -d -m 0750 -o root -g 41999 "$worker_code/app"
install -m 0640 -o root -g 41999 mail/application-fixture.php "$worker_code/application-fixture.php"
cp -a mail/app/src "$worker_code/app/src"
chown -R 0:41999 "$worker_code"
find "$worker_code" -type d -exec chmod 0750 {} +
find "$worker_code" -type f -exec chmod 0640 {} +
test -r "$worker_code/app/src/Application.php"
# The earlier SMTP suite cleans up its own daemon. Reopen only the
# same isolated loopback listener for the application-created forwarder.
postfix start
timeout 120s python3 mail/provision.py
timeout 120s python3 mail/owned-inbox-submission.py
postfix stop
timeout 120s python3 mail/recovery.py
timeout 110s python3 mail/check.py --outage-only
