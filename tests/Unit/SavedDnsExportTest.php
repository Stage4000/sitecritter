<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/Support/SiteConnectionFixture.php';

use Tests\Support\SiteConnectionFixture;

function saved_dns_export_fixture(callable $verify): void
{
    $fixture=new SiteConnectionFixture();
    try {
        $pdo=$fixture->pdo;
        $pdo->exec('CREATE TABLE dns_zones(id INTEGER PRIMARY KEY,customer_id INTEGER,service_id INTEGER,domain_id INTEGER,zone_name TEXT);
            CREATE TABLE dns_records(id INTEGER PRIMARY KEY,zone_id INTEGER,type TEXT,host TEXT,value TEXT,ttl INTEGER,priority INTEGER);
            INSERT INTO dns_zones SELECT 30,1,10,id,domain_name FROM domains WHERE service_id=10 AND customer_id=1 ORDER BY id LIMIT 1;
            INSERT INTO dns_zones SELECT 31,2,12,id,domain_name FROM domains WHERE service_id=12 AND customer_id=2 ORDER BY id LIMIT 1;
            INSERT INTO dns_zones VALUES(32,2,10,1234567,\'stale.other.invalid\');
            INSERT INTO dns_zones SELECT 33,1,11,id,domain_name FROM domains WHERE service_id=11 AND customer_id=1 ORDER BY id LIMIT 1;
            INSERT INTO dns_records VALUES(1,30,\'A\',\'@\',\'192.0.2.20\',3600,NULL),
                (2,30,\'MX\',\'mail0\',\'mx.example.invalid\',900,10),
                (3,30,\'TXT\',\'selector0._domainkey\',\'NORMAL TXT\',1800,NULL),
                (4,30,\'TXT\',\'formula\' ,\'=1+2\',300,NULL),
                (5,31,\'TXT\',\'foreign\',\'PRIVATE-FOREIGN-TXT\',120,NULL),
                (6,32,\'TXT\',\'stale\',\'PRIVATE-STALE-TXT\',120,NULL),
                (7,33,\'TXT\',\'other\',\'PRIVATE-OTHER-WEBSITE\',120,NULL);');
        $send=static function(array $query=[], string $path='/services/10')use($fixture):array {
            return $fixture->dispatch('GET',$path,query:['download_dns'=>'1']+$query);
        };
        $verify($fixture,$send);
    } finally {$fixture->close();}
}

return [
    'Saved DNS export preserves scope, matches both filters and neutralizes spreadsheet formulas' => static function (): void {
        saved_dns_export_fixture(static function ($f,$send):void {
            $before=$f->pdo->query('SELECT total_changes()')->fetchColumn();
            $f->pdo->exec('PRAGMA query_only=ON');
            [$status,$headers,$body]=$send();
            test_assert_same(200,$status);
            test_assert_same('text/csv; charset=utf-8',$headers['Content-Type']);
            test_assert_same('private, no-store',$headers['Cache-Control']);
            test_assert_same('attachment; filename="sitecritter-saved-dns-records.csv"',$headers['Content-Disposition']);
            $rows=array_map(static fn(string $line):array=>str_getcsv($line,',','"',''),explode("\r\n",trim($body)));
            test_assert_same(['Zone','Type','Host','Value','TTL seconds','Priority'],$rows[0]);
            test_assert_same(["'@",'192.0.2.20','3600',''],array_slice($rows[1],2));
            test_assert_same(['mail0','mx.example.invalid','900','10'],array_slice($rows[2],2));
            test_assert_true(str_contains($body,"'=1+2"));
            test_assert_true(!str_contains($body,'PRIVATE-FOREIGN-TXT')&&!str_contains($body,'PRIVATE-STALE-TXT')&&!str_contains($body,'PRIVATE-OTHER-WEBSITE'));
            [$status,,$filtered]=$send(['dns_type'=>'TXT','dns_host'=>'0','customer'=>2,'service'=>11]);
            test_assert_same(200,$status);
            test_assert_true(str_contains($filtered,'selector0._domainkey,NORMAL') || str_contains($filtered,'"NORMAL TXT"'));
            test_assert_true(!str_contains($filtered,'=1+2')&&!str_contains($filtered,'mx.example.invalid'));
            test_assert_same(2,substr_count($filtered,"\r\n"));
            test_assert_same(422,$send(['dns_type'=>['TXT']])[0]);
            test_assert_same(422,$send(['dns_host'=>str_repeat('x',121)])[0]);
            test_assert_same($before,$f->pdo->query('SELECT total_changes()')->fetchColumn());
            test_assert_same(0,$f->observer->calls);
        });
    },
    'saved DNS JSON uses the same current authority as CSV and retains exact unmodified values' => static function (): void {
        saved_dns_export_fixture(static function ($f,$send):void {
            $exact = 'TXT with  two spaces and "quoted text"' . chr(13) . chr(10) . 'second line';
            $f->pdo->prepare('UPDATE dns_records SET value=? WHERE id=3')->execute([$exact]);
            $before=$f->pdo->query('SELECT total_changes()')->fetchColumn();
            $f->pdo->exec('PRAGMA query_only=ON');
            [$status,$headers,$body]=$send(['dns_format'=>'json','dns_type'=>'TXT']);
            test_assert_same(200,$status);
            test_assert_same('application/json; charset=utf-8',$headers['Content-Type']);
            test_assert_same('attachment; filename="sitecritter-saved-dns-records.json"',$headers['Content-Disposition']);
            test_assert_same('private, no-store',$headers['Cache-Control']);
            $data=json_decode($body,true,512,JSON_THROW_ON_ERROR);
            test_assert_same(['type'=>'TXT','host'=>''],$data['filter']);
            test_assert_same(false,$data['verified_live']);
            test_assert_same(['=1+2',$exact],array_column($data['records'],'value'));
            test_assert_true(!str_contains($body,'PRIVATE-FOREIGN')&&!str_contains($body,'PRIVATE-STALE')&&!str_contains($body,'PRIVATE-OTHER'));
            test_assert_same(422,$send(['dns_format'=>['json']])[0]);
            test_assert_same(422,$send(['dns_format'=>'json','dns_type'=>['TXT']])[0]);
            test_assert_same(404,$send(['dns_format'=>'json'], '/services/12')[0]);
            $f->actor=2;
            test_assert_same(404,$send(['dns_format'=>'json'])[0]);
            test_assert_same($before,$f->pdo->query('SELECT total_changes()')->fetchColumn());
            test_assert_same(0,$f->observer->calls);
            $f->actor=1;
            $f->pdo->exec('PRAGMA query_only=OFF');
            $add=$f->pdo->prepare("INSERT INTO dns_records VALUES(?,30,'A','additional','192.0.2.60',600,NULL)");
            for($id=100;$id<347;$id++) { $add->execute([$id]); }
            [$tooMany,$refusalHeaders,]=$send(['dns_format'=>'json']);
            test_assert_same(422,$tooMany);
            test_assert_true(!isset($refusalHeaders['Content-Disposition']));
            test_assert_same(200,$send()[0],'CSV remains available within its existing limit.');
        });
    },
    'saved DNS JSON carries zero priorities and rejects invalid text without a partial attachment' => static function (): void {
        saved_dns_export_fixture(static function ($f, $send): void {
            $f->pdo->exec('UPDATE dns_records SET priority=0 WHERE id=2');
            [$validStatus, , $validBody] = $send(['dns_format'=>'json', 'dns_type'=>'MX']);
            test_assert_same(200, $validStatus);
            $decoded = json_decode($validBody, true, 512, JSON_THROW_ON_ERROR);
            test_assert_same(0, $decoded['records'][0]['priority']);
            test_assert_same(900, $decoded['records'][0]['ttl']);

            $f->pdo->prepare('UPDATE dns_records SET value=? WHERE id=3')->execute(["Invalid UTF-8: " . chr(255)]);
            [$status, $headers, $body] = $send(['dns_format'=>'json', 'dns_type'=>'TXT']);
            test_assert_same(422, $status);
            test_assert_true(!isset($headers['Content-Disposition']));
            test_assert_true(!str_contains($body, 'Invalid UTF-8') && !str_contains($body, '=1+2'));
        });
    },
    'saved DNS JSON refusals retain the known message and never attach a partial file' => static function (): void {
        saved_dns_export_fixture(static function ($f, $send): void {
            $expected = static function (array $response, string $message): void {
                [$status, $headers, $body] = $response;
                test_assert_same(422, $status);
                test_assert_same('text/plain; charset=utf-8', $headers['Content-Type']);
                test_assert_same('nosniff', $headers['X-Content-Type-Options']);
                test_assert_true(!isset($headers['Content-Disposition']));
                test_assert_same($message, $body);
            };
            [$status, $headers, $body] = $send(['dns_format'=>'json','dns_type'=>'A']);
            test_assert_same(200, $status);
            test_assert_same('application/json; charset=utf-8', $headers['Content-Type']);
            test_assert_same('192.0.2.20', json_decode($body, true, 512, JSON_THROW_ON_ERROR)['records'][0]['value']);

            $expected($send(['dns_format'=>'json','dns_host'=>'unlisted']), 'Choose valid filters with at least one saved DNS record.');
            $f->pdo->exec('UPDATE dns_records SET ttl=-1 WHERE id=1');
            $expected($send(['dns_format'=>'json','dns_type'=>'A']), 'A saved record is not available for download.');
            $f->pdo->exec('UPDATE dns_records SET ttl=3600 WHERE id=1');

            $insert = $f->pdo->prepare("INSERT INTO dns_records VALUES(?,30,'TXT','large',?,3600,NULL)");
            for ($id=100; $id<140; ++$id) { $insert->execute([$id, str_repeat('x', 8192)]); }
            $expected($send(['dns_format'=>'json','dns_host'=>'large']), 'The download is too large. Narrow the type or host filter, then try again.');
            $f->pdo->exec('DELETE FROM dns_records WHERE id>=100');
            $insert = $f->pdo->prepare("INSERT INTO dns_records VALUES(?,30,'A','additional','192.0.2.60',600,NULL)");
            for ($id=100; $id<350; ++$id) { $insert->execute([$id]); }
            $expected($send(['dns_format'=>'json','dns_type'=>'A']),
                'Too many saved records for one download. Narrow the type or host filter, then try again.');
            test_assert_same(0, $f->observer->calls);
        });
    },
    'Saved DNS download requires current direct customer authority and refuses a partial large export' => static function (): void {
        saved_dns_export_fixture(static function ($f,$send):void {
            $f->actor=null;
            test_assert_same(302,$send()[0]);
            $f->actor=2;
            test_assert_same(404,$send()[0]);
            $f->actor=3;
            test_assert_same(302,$send()[0]);
            $f->actor=4;
            [$status,$headers,$body]=$send();
            test_assert_true(in_array($status,[302,404],true));
            test_assert_true(!isset($headers['Content-Disposition']) && !str_contains($body,'192.0.2.20'));
            $f->actor=1;
            test_assert_same(404,$send([], '/services/12')[0]);
            [$sameStatus,,$other]=$send([], '/services/11');
            test_assert_same(200,$sameStatus);
            test_assert_true(str_contains($other,'PRIVATE-OTHER-WEBSITE')&&!str_contains($other,'192.0.2.20'));
            $f->pdo->exec("UPDATE services SET service_type='email_service' WHERE id=10");
            test_assert_same(404,$send()[0]);
            $f->pdo->exec("UPDATE services SET service_type='website_hosting' WHERE id=10");
            $f->pdo->exec("UPDATE dns_zones SET customer_id=2 WHERE id=30");
            test_assert_true(!str_contains($send()[2],'192.0.2.20'));
            $f->pdo->exec("UPDATE dns_zones SET customer_id=1 WHERE id=30");
            $add=$f->pdo->prepare("INSERT INTO dns_records VALUES(?,30,'A','record0','192.0.2.50',600,NULL)");
            for($id=100;$id<1097;$id++) { $add->execute([$id]); }
            [$status,$headers,$body]=$send(['dns_type'=>'MX']);
            test_assert_same(413,$status);
            test_assert_true(!isset($headers['Content-Disposition']));
            test_assert_true(str_contains($body,'No partial file'));
        });
    },
    'DNS downloads pin both formats to one saved zone and refuse a foreign or removed zone' => static function (): void {
        saved_dns_export_fixture(static function ($f,$send):void {
            $f->pdo->exec("INSERT INTO domains VALUES(39,1,10,'additional.example.test',0,'active',NULL);
                INSERT INTO dns_zones VALUES(39,1,10,39,'additional.example.test');
                INSERT INTO dns_records VALUES(40,39,'TXT','selector0._domainkey','OTHER-ZONE-SAME-HOST',300,NULL)");
            $zone=(string)$f->pdo->query('SELECT zone_name FROM dns_zones WHERE id=30')->fetchColumn();
            $other=(string)$f->pdo->query('SELECT zone_name FROM dns_zones WHERE id=33')->fetchColumn();
            foreach (['csv','json'] as $format) {
                [$status,,$body]=$send(['dns_format'=>$format,'dns_zone'=>strtoupper($zone),'dns_type'=>'TXT','dns_host'=>'selector']);
                test_assert_same(200,$status);
                test_assert_true(str_contains($body,'NORMAL TXT')&&!str_contains($body,'=1+2')&&!str_contains($body,'PRIVATE-OTHER')&&!str_contains($body,'OTHER-ZONE-SAME-HOST'));
                if ($format === 'json') {
                    test_assert_same(strtolower($zone),json_decode($body,true,512,JSON_THROW_ON_ERROR)['filter']['zone']);
                }
                foreach ([$other,'stale.other.invalid',[$zone]] as $invalid) {
                    [$status,$headers,$body]=$send(['dns_format'=>$format,'dns_zone'=>$invalid]);
                    test_assert_same(422,$status);
                    test_assert_true(!isset($headers['Content-Disposition'])&&!str_contains($body,'NORMAL TXT'));
                }
            }
            test_assert_same(0,$f->observer->calls);
        });
    },
];
