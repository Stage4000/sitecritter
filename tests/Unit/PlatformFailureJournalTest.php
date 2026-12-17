<?php

declare(strict_types=1);

use App\Services\PlatformFailureJournal;

/** @return array{string,string,PlatformFailureJournal} */
function platform_journal_fixture(): array
{
    $root = sys_get_temp_dir() . '/sc-journal-fixture-' . bin2hex(random_bytes(8));
    mkdir($root, 0700);
    mkdir($root . '/public', 0700);
    mkdir($root . '/storage');
    mkdir($root . '/storage/platform-diagnostics', 0700);
    $file = $root . '/storage/platform-diagnostics/requests.jsonl';
    touch($file);
    chmod($file, 0600);
    return [$root, $file, new PlatformFailureJournal($root)];
}

function platform_journal_cleanup(string $root, string $file): void
{
    if (is_file($file) || is_link($file)) {
        unlink($file);
    }
    foreach (['/storage/link-target', '/public/link-target'] as $relative) {
        if (is_file($root . $relative)) {
            unlink($root . $relative);
        }
    }
    foreach (['/storage/platform-diagnostics', '/public/platform-diagnostics', '/storage', '/public'] as $relative) {
        $path = $root . $relative;
        if (is_link($path)) {
            unlink($path);
        } elseif (is_dir($path)) {
            rmdir($path);
        }
    }
    rmdir($root);
}

return [
    'day filtering excludes future timestamps and paginates before returning references' => static function (): void {
        [$root,$file,$journal]=platform_journal_fixture();
        try {
            $day='2026-12-07'; $now=(new DateTimeImmutable($day.'T12:00:00Z'))->getTimestamp();
            $lines='';
            for ($i=1; $i<=30; ++$i) {
                $time=match ($i) {28=>'2026-12-06T11:00:00Z',29=>'2026-12-07T13:00:00Z',default=>'2026-12-07T11:00:00Z'};
                $lines.=json_encode(['version'=>1,'reference'=>sprintf('%024x',$i),'time'=>$time,'source'=>'platform_request','category'=>$i===30?'type':'database'],JSON_THROW_ON_ERROR)."\n";
            }
            file_put_contents($file,$lines);
            $first=$journal->page(null,'database',$day,$now);
            test_assert_same(sprintf('%024x',27),$first['records'][0]['reference']);
            test_assert_same(sprintf('%024x',3),$first['nextBefore']);
            test_assert_same([sprintf('%024x',2),sprintf('%024x',1)],array_column($journal->page($first['nextBefore'],'database',$day,$now)['records'],'reference'));
            test_assert_same('stale',$journal->page(sprintf('%024x',28),null,$day,$now)['status']);
            test_assert_same('stale',$journal->page(sprintf('%024x',29),null,$day,$now)['status']);
            test_assert_same('invalid',$journal->page(null,null,'2026-02-30',$now)['status']);
            test_assert_same('invalid',$journal->page(null,null,'2026-12-08',$now)['status']);
            test_assert_same($lines,file_get_contents($file));
        } finally {platform_journal_cleanup($root,$file);}
    },
    'saved reference pages follow journal order and reject stale or unreadable cursors' => static function (): void {
        [$root,$file,$journal]=platform_journal_fixture();
        try {
            $snapshot='';
            for ($id=1; $id<=52; ++$id) {
                $snapshot.=json_encode(['version'=>1,'reference'=>sprintf('%024x',$id),
                    'time'=>'2026-12-07T08:00:00Z','source'=>'platform_request',
                    'category'=>$id%2===0?'database':'application'],JSON_THROW_ON_ERROR)."\n";
            }
            file_put_contents($file,$snapshot);
            $first=$journal->page();
            test_assert_same('available',$first['status']);
            test_assert_count(25,$first['records']);
            test_assert_same(sprintf('%024x',52),$first['records'][0]['reference']);
            test_assert_same(sprintf('%024x',28),$first['nextBefore']);
            $second=$journal->page($first['nextBefore']);
            test_assert_count(25,$second['records']);
            test_assert_same(sprintf('%024x',27),$second['records'][0]['reference']);
            test_assert_same(sprintf('%024x',3),$second['nextBefore']);
            $last=$journal->page($second['nextBefore']);
            test_assert_same([sprintf('%024x',2),sprintf('%024x',1)],array_column($last['records'],'reference'));
            test_assert_same(null,$last['nextBefore']);
            $database=$journal->page(null,'database');
            test_assert_same('available',$database['status']);
            test_assert_same(array_fill(0,25,'database'),array_column($database['records'],'category'));
            test_assert_same(sprintf('%024x',4),$database['nextBefore']);
            $lastDatabase=$journal->page($database['nextBefore'],'database');
            test_assert_same([sprintf('%024x',2)],array_column($lastDatabase['records'],'reference'));
            test_assert_same(null,$lastDatabase['nextBefore']);
            test_assert_same('stale',$journal->page(sprintf('%024x',3),'database')['status']);
            test_assert_same('invalid',$journal->page(null,'unknown')['status']);
            test_assert_same(['status'=>'available','records'=>[],'nextBefore'=>null],$journal->page(null,'type'));
            test_assert_same('invalid',$journal->page('../bad')['status']);
            test_assert_same('stale',$journal->page(str_repeat('f',24))['status']);
            test_assert_same([],$journal->page(str_repeat('f',24))['records']);
            $locked=fopen($file,'r+b');
            test_assert_true(flock($locked,LOCK_EX|LOCK_NB));
            test_assert_same('unavailable',$journal->page()['status']);
            fclose($locked);
            file_put_contents($file,$snapshot.'{"private":"never show"}' . "\n");
            test_assert_same('unavailable',$journal->page()['status']);
            test_assert_same([], $journal->page()['records']);
            test_assert_same($snapshot.'{"private":"never show"}' . "\n",file_get_contents($file));
        } finally {platform_journal_cleanup($root,$file);}
    },
    'summary groups only retained events, warns near capacity and fails closed without changing the file' => static function (): void {
        [$root,$file,$journal]=platform_journal_fixture();
        try {
            $empty=['application'=>0,'database'=>0,'type'=>0];
            test_assert_same(['status'=>'available','counts'=>$empty,'recentCounts'=>$empty,'dailyCounts'=>[],'latest'=>null,'nearCapacity'=>false,'capacityState'=>'room','futureCount'=>0],$journal->summary());
            $ids=[];
            foreach ([new PDOException('PRIVATE_DATABASE'),new TypeError('PRIVATE_TYPE'),new RuntimeException('PRIVATE_APP')] as $error) {
                $ids[]=$journal->record($error);
            }
            $projection=$journal->summary();
            test_assert_same(['application'=>1,'database'=>1,'type'=>1],$projection['counts']);
            foreach ($ids as $id) {
                test_assert_true(is_string($id) && !str_contains(json_encode($projection,JSON_THROW_ON_ERROR),$id));
            }
            test_assert_same(false,$projection['nearCapacity']);
            $snapshot='';
            for ($i=0;strlen($snapshot)<59000;++$i) {
                $snapshot.=json_encode([
                    'version'=>1, 'reference'=>str_pad(dechex($i),24,'0',STR_PAD_LEFT),
                    'time'=>$i===0?'2026-12-07T08:00:00Z':'2026-12-06T18:00:00Z',
                    'source'=>'platform_request','category'=>'application',
                ],JSON_THROW_ON_ERROR)."\n";
            }
            file_put_contents($file,$snapshot);
            $saved=$journal->summary((int) strtotime('2026-12-08T00:00:00Z'));
            $daily=$saved['dailyCounts'];
            unset($saved['dailyCounts']);
            test_assert_same([
                'status'=>'available','counts'=>['application'=>$i,'database'=>0,'type'=>0],
                'recentCounts'=>['application'=>1,'database'=>0,'type'=>0],
                'latest'=>'2026-12-07T08:00:00Z','nearCapacity'=>true,'capacityState'=>'near','futureCount'=>0,
            ],$saved);
            test_assert_count(7,$daily);
            test_assert_same(['date'=>'2026-12-08','application'=>0,'database'=>0,'type'=>0],$daily[0]);
            test_assert_same(['date'=>'2026-12-07','application'=>1,'database'=>0,'type'=>0],$daily[1]);
            test_assert_same(['date'=>'2026-12-06','application'=>$i-1,'database'=>0,'type'=>0],$daily[2]);
            test_assert_same($snapshot,file_get_contents($file));
            $blocked=fopen($file,'r+b');
            test_assert_true(flock($blocked,LOCK_EX|LOCK_NB));
            $unavailable=['status'=>'unavailable','counts'=>$empty,'recentCounts'=>$empty,'dailyCounts'=>[],'latest'=>null,'nearCapacity'=>false,'capacityState'=>'unknown','futureCount'=>0];
            test_assert_same($unavailable,$journal->summary());
            fclose($blocked);
            foreach ([rtrim($snapshot), $snapshot.strtok($snapshot,"\n")."\n",
                str_replace('2026-12-07','2026-02-31',$snapshot)] as $bad) {
                file_put_contents($file,$bad);
                test_assert_same($unavailable,$journal->summary());
                test_assert_same($bad,file_get_contents($file));
            }
        } finally {platform_journal_cleanup($root,$file);}
    },
    'recent counts use one exact inclusive UTC window without exposing any references' => static function (): void {
        [$root,$file,$journal]=platform_journal_fixture();
        try {
            $snapshot='';
            foreach ([
                ['2026-12-07T11:59:59Z','database'],
                ['2026-12-07T12:00:00Z','application'],
                ['2026-12-08T02:00:00Z','database'],
                ['2026-12-08T12:00:00Z','type'],
                ['2026-12-08T12:00:01Z','type'],
            ] as $i => [$time,$category]) {
                $snapshot.=json_encode(['version'=>1,'reference'=>str_repeat((string) ($i+1),24),
                    'time'=>$time,'source'=>'platform_request','category'=>$category],JSON_THROW_ON_ERROR)."\n";
            }
            file_put_contents($file,$snapshot);
            $result=$journal->summary((int) strtotime('2026-12-08T12:00:00Z'));
            test_assert_same(['application'=>1,'database'=>2,'type'=>2],$result['counts']);
            test_assert_same('2026-12-08T12:00:00Z',$result['latest']);
            test_assert_same(1,$result['futureCount']);
            test_assert_same(['application'=>1,'database'=>1,'type'=>1],$result['recentCounts']);
            test_assert_same(['date'=>'2026-12-08','application'=>0,'database'=>1,'type'=>1],$result['dailyCounts'][0]);
            test_assert_same(['date'=>'2026-12-07','application'=>1,'database'=>1,'type'=>0],$result['dailyCounts'][1]);
            test_assert_same('2026-12-02',$result['dailyCounts'][6]['date']);
            test_assert_true(!str_contains(json_encode($result,JSON_THROW_ON_ERROR),str_repeat('2',24)));
            test_assert_same($snapshot,file_get_contents($file));
        } finally {platform_journal_cleanup($root,$file);}
    },
    'Future-only retained records do not become latest valid feedback or disappear from storage reporting' => static function (): void {
        [$root,$file,$journal]=platform_journal_fixture();
        try {
            $future = json_encode(['version'=>1,'reference'=>str_repeat('d',24),'time'=>'2098-01-01T00:00:00Z',
                'source'=>'platform_request','category'=>'application'], JSON_THROW_ON_ERROR)."\n";
            file_put_contents($file,$future);
            $state=$journal->summary((int) strtotime('2026-12-08T12:00:00Z'));
            test_assert_same('available',$state['status']);
            test_assert_same(null,$state['latest']);
            test_assert_same(1,$state['futureCount']);
            test_assert_same(['application'=>1,'database'=>0,'type'=>0],$state['counts']);
            test_assert_same(['application'=>0,'database'=>0,'type'=>0],$state['recentCounts']);
            test_assert_same([],$state['dailyCounts']);
            test_assert_same($future,file_get_contents($file));
        } finally {platform_journal_cleanup($root,$file);}
    },
    'lookup returns one safe saved record without touching bytes or revealing other references' => static function (): void {
        [$root,$file,$journal]=platform_journal_fixture();
        try {
            test_assert_same(['status'=>'missing','record'=>null],$journal->lookup(str_repeat('a',24)));
            $one=$journal->record(new PDOException('PRIVATE_REQUEST_ARGUMENT'));
            $two=$journal->record(new RuntimeException('PRIVATE_OTHER_REQUEST'));
            test_assert_true(is_string($one) && is_string($two));
            $before=file_get_contents($file);
            $selected=$journal->lookup($one);
            test_assert_same('found',$selected['status']);
            test_assert_same(['reference','time','category'],array_keys($selected['record']));
            test_assert_same($one,$selected['record']['reference']);
            test_assert_same('database',$selected['record']['category']);
            test_assert_true(!str_contains(json_encode($selected,JSON_THROW_ON_ERROR),$two));
            test_assert_same($before,file_get_contents($file));
            test_assert_same(['status'=>'invalid','record'=>null],$journal->lookup('../not-a-reference'));
        } finally {platform_journal_cleanup($root,$file);}
    },
    'lookup rejects a changed schema, torn writes, duplicate matches and oversized data without a partial result' => static function (): void {
        [$root,$file,$journal]=platform_journal_fixture();
        try {
            $id=$journal->record(new TypeError('PRIVATE_ERROR'));
            test_assert_true(is_string($id));
            $line=file_get_contents($file);
            $unexpected=json_decode($line,true,4,JSON_THROW_ON_ERROR)+['private'=>'NEVER_SHOW'];
            foreach ([$line.$line,rtrim($line),$line . str_repeat('x',65536),$line . json_encode($unexpected)."\n"] as $bad) {
                file_put_contents($file,$bad);
                test_assert_same(['status'=>'unavailable','record'=>null],$journal->lookup($id));
                test_assert_same($bad,file_get_contents($file));
            }
        } finally {platform_journal_cleanup($root,$file);}
    },
    'lookup refuses busy, public-readable, hardlinked and symlink files' => static function (): void {
        [$root,$file,$journal]=platform_journal_fixture();
        try {
            $id=$journal->record(new RuntimeException('PRIVATE_ERROR'));
            test_assert_true(is_string($id));
            $unavailable=['status'=>'unavailable','record'=>null];
            $handle=fopen($file,'r+b');
            test_assert_true(flock($handle,LOCK_EX|LOCK_NB));
            test_assert_same($unavailable,$journal->lookup($id));
            fclose($handle);
            chmod($file,0644);
            test_assert_same($unavailable,$journal->lookup($id));
            chmod($file,0600);
            $linked=$root.'/storage/link-target';
            link($file,$linked);
            test_assert_same($unavailable,$journal->lookup($id));
            unlink($file);
            symlink($linked,$file);
            test_assert_same($unavailable,$journal->lookup($id));
        } finally {platform_journal_cleanup($root,$file);}
    },
    'Platform failures store only fixed safe fields and an opaque reference' => static function (): void {
        [$root, $file, $journal] = platform_journal_fixture();
        try {
            $one = $journal->record(new PDOException('fixture password=secret token=x raw URL and query'));
            $two = $journal->record(new TypeError('second fixture secret'));
            test_assert_true(is_string($one) && preg_match('/\A[a-f0-9]{24}\z/D', $one) === 1);
            test_assert_true(is_string($two) && $one !== $two);
            $lines = file($file, FILE_IGNORE_NEW_LINES);
            test_assert_count(2, $lines);
            $first = json_decode($lines[0], true, 8, JSON_THROW_ON_ERROR);
            test_assert_same(['version','reference','time','source','category'], array_keys($first));
            test_assert_same($one, $first['reference']);
            test_assert_same('database', $first['category']);
            test_assert_same('platform_request', $first['source']);
            test_assert_true(preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z\z/D', $first['time']) === 1);
            test_assert_same('type', json_decode($lines[1], true, 8, JSON_THROW_ON_ERROR)['category']);
            test_assert_true(!str_contains(implode('', $lines), 'secret'));
        } finally {
            platform_journal_cleanup($root, $file);
        }
    },
    'Platform journal refuses broad permissions, hardlinks and symlink destinations' => static function (): void {
        [$root, $file, $journal] = platform_journal_fixture();
        $failure = new RuntimeException('not stored');
        try {
            chmod($file, 0644);
            test_assert_same(null, $journal->record($failure));
            chmod($file, 0600);
            chmod(dirname($file), 0755);
            clearstatcache();
            test_assert_same(null, $journal->record($failure));
            chmod(dirname($file), 0700);
            clearstatcache();
            $target = $root . '/storage/link-target';
            test_assert_true(link($file, $target));
            test_assert_same(null, $journal->record($failure));
            unlink($file);
            test_assert_true(symlink($target, $file));
            test_assert_same(null, $journal->record($failure));
            test_assert_same('', file_get_contents($target));
            unlink($file);
            test_assert_same(null, $journal->record($failure));
            test_assert_true(!file_exists($file));
        } finally {
            platform_journal_cleanup($root, $file);
        }
    },
    'Platform journal does not write into a public document root' => static function (): void {
        [$root, $file, $journal] = platform_journal_fixture();
        try {
            unlink($file);
            rmdir(dirname($file));
            rmdir($root . '/storage');
            symlink($root . '/public', $root . '/storage');
            mkdir($root . '/public/platform-diagnostics', 0700);
            touch($file);
            chmod($file, 0600);
            test_assert_same(null, $journal->record(new RuntimeException('not stored')));
            test_assert_same('', file_get_contents($file));
        } finally {
            platform_journal_cleanup($root, $file);
        }
    },
    'A contended or full platform journal does not block, rotate or disturb the existing file' => static function (): void {
        [$root, $file, $journal] = platform_journal_fixture();
        try {
            $lock = fopen($file, 'r+b');
            test_assert_true(is_resource($lock) && flock($lock, LOCK_EX));
            try {
                test_assert_same(null, $journal->record(new RuntimeException('not stored')));
            } finally {
                fclose($lock);
            }
            foreach ([str_repeat('a', 65534) . "\n", 'interrupted line'] as $prior) {
                file_put_contents($file, $prior);
                test_assert_same(null, $journal->record(new RuntimeException('not stored')));
                test_assert_same($prior, file_get_contents($file));
            }
        } finally {
            platform_journal_cleanup($root, $file);
        }
    },
];
