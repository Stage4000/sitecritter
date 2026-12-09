<?php

declare(strict_types=1);

use App\Application;
use App\Services\BindAuthoritativeDnsService;
use App\Services\DnsService;
use App\Services\MailDnsPublicationPolicy;

/** @param array{host:string,ip:string,dkim_public_key:string} $mail
 * @return array{PDO,DnsService}
 */
function mail_dns_settings_fixture(string $mode, array $mail): array
{
    $app = new Application([
        'dns'=>['runtime_mode'=>$mode],
        'mail'=>$mail,
        'db'=>['dsn'=>'sqlite::memory:','user'=>'','pass'=>'','options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]],
    ]);
    $db = $app->db()->pdo();
    $clock = static fn (): string => '2026-12-09 22:30:00';
    if ($db instanceof \Pdo\Sqlite) {
        $db->createFunction('NOW', $clock);
    } else {
        $db->sqliteCreateFunction('NOW', $clock);
    }
    $db->exec("CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INT,service_type TEXT,parent_service_id INT);
        CREATE TABLE domains(id INTEGER PRIMARY KEY,customer_id INT,service_id INT,domain_name TEXT,status TEXT,dns_target TEXT);
        INSERT INTO services VALUES(5,1,'website_hosting',NULL);
        INSERT INTO domains VALUES(8,1,5,'tenant.fixture.invalid','pending_dns','10.1.2.3');
        CREATE TABLE dns_zones(id INTEGER PRIMARY KEY,customer_id INT,service_id INT,domain_id INT,
        zone_name TEXT,status TEXT,created_at TEXT,updated_at TEXT);
        CREATE TABLE dns_records(id INTEGER PRIMARY KEY,zone_id INT,type TEXT,host TEXT,value TEXT,ttl INT,priority INT,
        is_system_managed INT,created_at TEXT,updated_at TEXT)");
    // Inspect staged records without opening sockets or running named on the test host.
    return [$db,new DnsService($app, new BindAuthoritativeDnsService(['runtime_mode'=>'simulated']))];
}

return [
    'Authoritative mail DNS refuses sample and malformed settings without inventing a hostname or address' => static function (): void {
        $key = base64_encode(str_repeat('x', 128));
        foreach (['', 'mail.example.test', 'mail.fixture.invalid', 'https://smtp.office.internal', '1.2.3.4', 'bad_name.office.internal'] as $host) {
            test_assert_throws(static fn () => MailDnsPublicationPolicy::authoritativeSettings($host, '10.1.2.3', $key),
                RuntimeException::class, 'MAIL_HOST');
        }
        foreach (['203.0.113.25', '198.51.100.7', '192.0.2.6', '127.1.2.3', '0.0.0.0', '239.1.2.3', 'fd00::5'] as $ip) {
            test_assert_throws(static fn () => MailDnsPublicationPolicy::authoritativeSettings('smtp.office.internal', $ip, $key),
                RuntimeException::class, 'MAIL_IP');
        }
        foreach (['', 'replace-with-public-key', 'c21hbGxfaW5wdXQ=', 'v=DKIM1; p=' . $key, str_repeat('A',5000)] as $badKey) {
            test_assert_throws(static fn () => MailDnsPublicationPolicy::authoritativeSettings('smtp.office.internal', '10.1.2.3', $badKey),
                RuntimeException::class, 'MAIL_DKIM_PUBLIC_KEY');
        }
        test_assert_same(['smtp.office.internal','10.1.2.3',$key],
            MailDnsPublicationPolicy::authoritativeSettings(' SMTP.office.internal. ', ' 10.1.2.3 ', rtrim($key, '=')));
    },
    'Invalid authoritative mail configuration leaves the zone and records absent' => static function (): void {
        [$db,$dns] = mail_dns_settings_fixture(' BIND ',[
            'host'=>'smtp.office.internal', 'ip'=>'203.0.113.25','dkim_public_key'=>base64_encode(str_repeat('x',128)),
        ]);
        test_assert_throws(static fn () => $dns->provisionMailRecordsForDomain(1, 5, 8, 'tenant.fixture.invalid'),
            RuntimeException::class, 'MAIL_IP');
        test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM dns_zones')->fetchColumn());
        test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM dns_records')->fetchColumn());
    },
    'Valid authoritative mail stages exact address, host, and public text while simulation keeps its fixture defaults' => static function (): void {
        $key = base64_encode(str_repeat('x',128));
        [$db,$dns] = mail_dns_settings_fixture('bind', ['host'=>'smtp.office.internal','ip'=>'10.1.2.3','dkim_public_key'=>$key]);
        test_assert_same(1, $dns->provisionMailRecordsForDomain(1,5,8,'tenant.fixture.invalid'));
        test_assert_same('10.1.2.3', $db->query("SELECT value FROM dns_records WHERE type='A'")->fetchColumn());
        test_assert_same('smtp.office.internal', $db->query("SELECT value FROM dns_records WHERE type='MX'")->fetchColumn());
        test_assert_same('v=DKIM1; k=rsa; p=' . $key, $db->query("SELECT value FROM dns_records WHERE host='default._domainkey'")->fetchColumn());
        [$sim,$simDns] = mail_dns_settings_fixture('simulated',[
            'host'=>'mail.example.test','ip'=>'203.0.113.25','dkim_public_key'=>'replace-with-public-key',
        ]);
        test_assert_same(1,$simDns->provisionMailRecordsForDomain(1,5,8,'tenant.fixture.invalid'));
        test_assert_same('203.0.113.25',$sim->query("SELECT value FROM dns_records WHERE type='A'")->fetchColumn());
    },
];
