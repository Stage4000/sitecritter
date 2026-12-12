<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use PDO;

/** Bounded public-page aggregates, never raw routes, requests or visitor identifiers. */
final class StatisticsSavedPages
{
    /** @var int */
    public const MAX_BYTES=131072;

    /** @psalm-api Private operator preview and pinned application entry point.
     * @return array{new:int,unchanged:int,batch_sha256:string}
     */
    public static function import(PDO $pdo,string $json,int $pilotService,mixed $pilotZone,?string $reviewed=null,
        ?DateTimeImmutable $now=null):array
    {
        $digest=hash('sha256',$json);
        if (strlen($json)>self::MAX_BYTES || $pilotService<1 || !StatisticsPeriod::allowsTimezone($pilotZone)
            || ($reviewed!==null && !hash_equals($digest,$reviewed))) {
            throw new DomainException('Preview this exact configured statistics page batch before applying it.');
        }
        /** @var mixed $input */
        $input=json_decode($json,false,8,JSON_THROW_ON_ERROR);
        // Array-only input deliberately has no ambiguous object member names.
        if (!is_array($input) || !array_is_list($input) || count($input)!==6 || $input[0]!==1
            || $input[1]!==$pilotService || !is_int($input[2]) || $input[2]<1
            || !is_int($input[3]) || $input[3]<1 || $input[4]!==$pilotZone
            || !is_array($input[5]) || !array_is_list($input[5]) || count($input[5])<1 || count($input[5])>31) {
            throw new DomainException('The breakdown does not match the selected statistics pilot.');
        }
        [$customer,$website,$zone,$days]=[$input[2],$input[3],$pilotZone,$input[5]];
        $sourceTimezone=new DateTimeZone($zone);
        $utc=new DateTimeZone('UTC');
        $now ??= new DateTimeImmutable('now',$utc);
        $rows=[];
        foreach ($days as $rawDay) {
            if (!is_array($rawDay) || !array_is_list($rawDay) || count($rawDay)!==3
                || !is_string($rawDay[0]) || preg_match('/\\A[0-9]{4}-[0-9]{2}-[0-9]{2}\\z/D',$rawDay[0])!==1
                || isset($rows[$rawDay[0]])) { throw new DomainException('Each breakdown must name one existing daily total.'); }
            $rows[$rawDay[0]]=self::counts([$rawDay[1],$rawDay[2]]);
        }
        $driver=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($pdo->inTransaction() || !in_array($driver,['mysql','sqlite'],true)
            || $pdo->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION || !$pdo->beginTransaction()) {
            throw new DomainException('A fresh transactional statistics connection is required.');
        }
        try {
            $lock=$reviewed!==null && $driver==='mysql'?' FOR UPDATE':'';
            if ($lock!=='') { self::verifyEngines($pdo); }
            if ($reviewed!==null && $driver==='sqlite') {
                $pdo->prepare('UPDATE services SET id=id WHERE id=? AND customer_id=?')->execute([$pilotService,$customer]);
            }
            $service=$pdo->prepare("SELECT s.id FROM services s JOIN websites w ON w.service_id=s.id
                WHERE s.id=? AND s.customer_id=? AND s.service_type='website_hosting' AND s.status='active'
                  AND w.id=? AND w.builder_enrolled=1 AND w.publish_status='published'
                  AND (SELECT COUNT(*) FROM websites exact_website WHERE exact_website.service_id=s.id)=1".$lock);
            $service->execute([$pilotService,$customer,$website]);
            if ($service->fetchColumn()===false) { throw new DomainException('The active published pilot website changed.'); }
            $scope=[$pilotService,$customer,$website,$zone];
            $where='service_id=? AND customer_id=? AND website_binding=? AND reporting_zone=? AND local_date=?';
            $day=$pdo->prepare('SELECT local_date,views,visitor_days,finalized_at_utc FROM website_statistics_pilot_days WHERE '.$where.$lock);
            $saved=$pdo->prepare('SELECT page_counts_json FROM website_statistics_pilot_page_days WHERE '.$where.$lock);
            // Native MariaDB checks INSERT grants at prepare time, even if the statement never runs.
            $insert=$reviewed===null ? null : $pdo->prepare('INSERT INTO website_statistics_pilot_page_days
                (service_id,customer_id,website_binding,reporting_zone,local_date,page_counts_json) VALUES (?,?,?,?,?,?)');
            if ($insert===false) { throw new DomainException('Statistics page storage could not be prepared.'); }
            $new=0;$unchanged=0;
            ksort($rows,SORT_STRING);
            foreach ($rows as $date=>$counts) {
                $key=[...$scope,$date];
                $day->execute($key);
                $aggregate=$day->fetch(PDO::FETCH_ASSOC);
                if (!is_array($aggregate)) {
                    throw new DomainException('The breakdown does not reconcile to that finalized day.');
                }
                $verified=StatisticsSavedDays::verifiedDay($aggregate,$sourceTimezone,$utc,$now);
                if ($verified['date']!==$date || (int)substr($date,0,4)<2000 || $verified['views']!==self::total($counts)) {
                    throw new DomainException('The breakdown does not reconcile to that finalized day.');
                }
                $pins=self::pins($counts[1]);
                if (StatisticsPublicPageInventory::eligible($pdo,$pilotService,$customer,$website,$pins,$lock!=='')!==$pins) {
                    throw new DomainException('A breakdown includes a page that is no longer an approved public revision.');
                }
                $payload=json_encode($counts,JSON_THROW_ON_ERROR);
                $saved->execute($key);
                $previous=$saved->fetchColumn();
                if ($previous!==false) {
                    if ($previous!==$payload) { throw new DomainException('That day already has a different breakdown.'); }
                    $unchanged++;
                } else {
                    if ($insert!==null) { $insert->execute([...$key,$payload]); }
                    $new++;
                }
            }
            if (!$pdo->commit()) { throw new DomainException('Statistics page import was not confirmed.'); }
            return ['new'=>$new,'unchanged'=>$unchanged,'batch_sha256'=>$digest];
        } catch (\Throwable $error) {
            self::rollback($pdo);
            throw $error;
        }
    }

    /** @param array<mixed> $daily Exact current selected rows already verified by the totals path.
     * @return array{pages:list<array{page:int,views:int}>,listedViews:int,otherPublicViews:int,unassignedViews:int}|null
     * Null means unavailable or incomplete, not zero.
     */
    public static function breakdown(PDO $pdo,int $service,int $customer,int $website,StatisticsPeriod $period,array $daily):?array
    {
        if (min($service,$customer,$website)<1 || !array_is_list($daily) || count($daily)!==$period->days) { return null; }
        // A period with no ranked page pins still needs a current exact owner
        // and published site. The pin lookup alone is a no-op in that case.
        $query=$pdo->prepare("SELECT a.local_date,a.page_counts_json FROM website_statistics_pilot_page_days a
            JOIN services s ON s.id=a.service_id AND s.customer_id=a.customer_id
            JOIN websites w ON w.id=a.website_binding AND w.service_id=s.id
            WHERE a.service_id=? AND a.customer_id=? AND a.website_binding=? AND a.reporting_zone=?
              AND s.service_type='website_hosting' AND s.status='active' AND w.builder_enrolled=1 AND w.publish_status='published'
              AND (SELECT COUNT(*) FROM websites exact_site WHERE exact_site.service_id=s.id)=1
              AND a.local_date BETWEEN ? AND ? ORDER BY a.local_date LIMIT 32");
        $query->execute([$service,$customer,$website,$period->timezone,$period->start->format('Y-m-d'),$period->end->format('Y-m-d')]);
        $rows=$query->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==$period->days) { return null; }
        $views=[];$pins=[];$unassigned=0;
        foreach ($rows as $i=>$row) {
            if (!is_array($daily[$i]) || ($row['local_date']??null)!==($daily[$i]['date']??null) || !is_int($daily[$i]['views']??null)
                || !is_string($row['page_counts_json']??null) || strlen($row['page_counts_json'])>8192) { return null; }
            try { $counts=self::counts(json_decode($row['page_counts_json'],false,8,JSON_THROW_ON_ERROR)); }
            catch (\JsonException|DomainException) { return null; }
            if (self::total($counts)!==$daily[$i]['views']) { return null; }
            $unassigned += $counts[0];
            foreach ($counts[1] as [$page,$revision,$total]) {
                if (isset($pins[$page]) && $pins[$page]!==$revision) { return null; }
                $pins[$page]=$revision;
                $views[$page]=($views[$page]??0)+$total;
            }
        }
        ksort($pins,SORT_NUMERIC);
        if (count($pins)>StatisticsPublicPageInventory::MAX_PAGES
            || StatisticsPublicPageInventory::eligible($pdo,$service,$customer,$website,$pins)!==$pins) { return null; }
        $rank=[];
        foreach ($views as $page=>$count) { $rank[]=['page'=>$page,'views'=>$count]; }
        usort($rank,static fn(array $a,array $b):int=>($b['views']<=>$a['views'])?:($a['page']<=>$b['page']));
        $pages=array_slice($rank,0,10);
        $listedViews=array_sum(array_column($pages,'views'));
        return ['pages'=>$pages,'listedViews'=>$listedViews,
            'otherPublicViews'=>array_sum($views)-$listedViews,'unassignedViews'=>$unassigned];
    }

    /** @return array{int,list<array{int,int,int}>} */
    private static function counts(mixed $value):array
    {
        if (!is_array($value)||!array_is_list($value)||count($value)!==2||!is_int($value[0])
            ||$value[0]<0||$value[0]>100000000||!is_array($value[1])||!array_is_list($value[1])
            ||count($value[1])>StatisticsPublicPageInventory::MAX_PAGES) { throw new DomainException('Invalid page counts.'); }
        $rows=[];
        foreach ($value[1] as $item) {
            if (!is_array($item)||!array_is_list($item)||count($item)!==3||!is_int($item[0])||$item[0]<1
                ||!is_int($item[1])||$item[1]<1||!is_int($item[2])||$item[2]<1||$item[2]>100000000||isset($rows[$item[0]])) {
                throw new DomainException('Invalid page counts.');
            }
            $rows[$item[0]]=[$item[0],$item[1],$item[2]];
        }
        ksort($rows,SORT_NUMERIC);
        return [$value[0],array_values($rows)];
    }

    /** @param array{int,list<array{int,int,int}>} $counts */
    private static function total(array $counts):int { return $counts[0]+array_sum(array_column($counts[1],2)); }

    /** @param list<array{int,int,int}> $counts
     * @return array<int,int>
     */
    private static function pins(array $counts):array
    {
        $out=[];
        foreach ($counts as [$id,$revision]) { $out[$id]=$revision; }
        return $out;
    }

    private static function verifyEngines(PDO $pdo):void
    {
        $tables=['services','websites','website_pages','website_page_revisions',
            'website_statistics_pilot_days','website_statistics_pilot_page_days'];
        foreach ($tables as $table) {
            $read=$pdo->query('SELECT * FROM '.$table.' LIMIT 0');
            if ($read===false) { throw new DomainException('Statistics page storage could not be verified.'); }
            $read->closeCursor();
        }
        $quoted="'".implode("','",$tables)."'";
        $engines=$pdo->query('SELECT ENGINE FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('.$quoted.')');
        $result=$engines===false?[]:$engines->fetchAll(PDO::FETCH_COLUMN);
        if (count($result)!==count($tables)||array_diff($result,['InnoDB'])!==[]) {
            throw new DomainException('Statistics page storage must be transactional.');
        }
    }

    private static function rollback(PDO $pdo):void { if ($pdo->inTransaction()) { $pdo->rollBack(); } }
}
