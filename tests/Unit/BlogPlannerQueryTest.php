<?php
declare(strict_types=1);

use App\Services\BlogPlannerQuery;

return [
    'planner months use the explicit display zone and exact exclusive UTC boundaries' => static function (): void {
        $now=new DateTimeImmutable('2030-04-01T00:15:00Z');
        $utc=BlogPlannerQuery::fromInput([], $now);
        test_assert_same('2030-04',$utc->month);
        test_assert_same(['start'=>'2030-04-01 00:00:00','end'=>'2030-05-01 00:00:00'],$utc->utcRange());
        $west=BlogPlannerQuery::fromInput(['timezone'=>'America/New_York'],$now);
        test_assert_same('2030-03',$west->month);
        test_assert_same(['start'=>'2030-03-01 05:00:00','end'=>'2030-04-01 04:00:00'],$west->utcRange());
        $fraction=BlogPlannerQuery::fromInput(['month'=>'2030-04','timezone'=>'Asia/Kathmandu'],$now);
        test_assert_same(['start'=>'2030-03-31 18:15:00','end'=>'2030-04-30 18:15:00'],$fraction->utcRange());
    },
    'go to today keeps the displayed timezone and resets both planner cursors' => static function (): void {
        $now = new DateTimeImmutable('2030-04-01T00:15:00Z');
        $west = BlogPlannerQuery::fromInput(['month'=>'2030-02', 'day'=>'2030-02-09',
            'timezone'=>'America/Los_Angeles', 'view'=>'calendar', 'q'=>'Café', 'topic'=>'Tools & Tips',
            'cancelled'=>'1', 'after'=>BlogPlannerQuery::cursor('2030-02-02 12:00:00',8), 'draft_before'=>'24'], $now);
        test_assert_same('2030-03-31', $west->today);
        $url = $west->todayUrl(10);
        test_assert_true(is_string($url));
        test_assert_same('#planner-day-2030-03-31', substr($url, strpos($url, '#')));
        parse_str((string)parse_url($url, PHP_URL_QUERY), $params);
        test_assert_same(['month'=>'2030-03','timezone'=>'America/Los_Angeles','view'=>'calendar',
            'q'=>'Café','topic'=>'Tools & Tips','cancelled'=>'1','day'=>'2030-03-31'],$params);
        test_assert_same(null, BlogPlannerQuery::fromInput(['month'=>'9998-12'], new DateTimeImmutable('9999-01-01T12:00:00Z'))->todayUrl(10));
    },
    'month ends are constructed independently after a normalized midnight and skipped day' => static function (): void {
        $now=new DateTimeImmutable('2030-01-01Z');
        $midnight=BlogPlannerQuery::fromInput(['month'=>'2017-10','timezone'=>'America/Asuncion'],$now);
        $range=$midnight->utcRange();
        $end=new DateTimeImmutable($range['end'],new DateTimeZone('UTC'));
        test_assert_same('2017-11-01T00:00',$end->setTimezone(new DateTimeZone('America/Asuncion'))->format('Y-m-d\TH:i'));
        $skip=BlogPlannerQuery::fromInput(['month'=>'2011-12','timezone'=>'Pacific/Apia'],$now)->utcRange();
        test_assert_same(30*86400,(new DateTimeImmutable($skip['end']))->getTimestamp()-(new DateTimeImmutable($skip['start']))->getTimestamp());
    },
    'planner dates enforce real month-local days without relying on ambient timezone' => static function (): void {
        $before=date_default_timezone_get();
        try {
            date_default_timezone_set('Pacific/Apia');
            $query=BlogPlannerQuery::fromInput(['month'=>'2028-02','day'=>'2028-02-29'],new DateTimeImmutable('2030-01-01Z'));
            test_assert_count(29,$query->days());
            test_assert_same(['date'=>'2028-02-01','day'=>1,'weekday'=>2],$query->days()[0]);
            test_assert_same('2028-01',$query->adjacentMonth(-1));
            test_assert_same('2028-03',$query->adjacentMonth(1));
        } finally {date_default_timezone_set($before);}
    },
    'bounded planner controls reject malformed nested and unsupported values' => static function (): void {
        $now=new DateTimeImmutable('2030-01-01Z');
        foreach ([['month'=>'1999-12'],['month'=>'9999-01'],['month'=>'2030-13'],['month'=>[]],['timezone'=>'EST'],
            ['timezone'=>'+05:45'],['timezone'=>[]],['view'=>'<calendar>'],['q'=>[]],['q'=>str_repeat('x',81)],
            ['topic'=>' Leading'],['topic'=>str_repeat('é',41)],['topic'=>[]],['cancelled'=>true],['cancelled'=>'2'],
            ['month'=>'2030-04','day'=>'2030-05-01'],['month'=>'2030-02','day'=>'2030-02-30'],['draft_before'=>'0'],
            ['draft_before'=>['1']],['after'=>[]]] as $input) {
            test_assert_throws(fn()=>BlogPlannerQuery::fromInput($input,$now),DomainException::class);
        }
        test_assert_same('2100-01',BlogPlannerQuery::fromInput(['month'=>'2100-01'],$now)->month);
        test_assert_same(null,BlogPlannerQuery::fromInput(['month'=>'2000-01'],$now)->adjacentMonth(-1));
        test_assert_same(null,BlogPlannerQuery::fromInput(['month'=>'9998-12'],$now)->adjacentMonth(1));
    },
    'planner cursors bind a strict instant and identity to the displayed UTC month interval' => static function (): void {
        $cursor=BlogPlannerQuery::cursor('2030-04-10 09:00:00',42);
        test_assert_same(['2030-04-10 09:00:00',42],BlogPlannerQuery::decodeCursor($cursor));
        $query=BlogPlannerQuery::fromInput(['month'=>'2030-04','after'=>$cursor],new DateTimeImmutable('2030-01-01Z'));
        test_assert_same($cursor,$query->after);
        foreach(['bad',str_repeat('a',100),$cursor.'=',BlogPlannerQuery::cursor('2030-02-30 00:00:00',42),
            BlogPlannerQuery::cursor('2030-04-10 09:00:00',0)]as$bad) {
            test_assert_throws(fn()=>BlogPlannerQuery::decodeCursor($bad),DomainException::class);
        }
        test_assert_throws(fn()=>BlogPlannerQuery::fromInput(['month'=>'2030-03','after'=>$cursor],new DateTimeImmutable('2030-01-01Z')),DomainException::class);
    },
    'planner links preserve exact filters without accepting a redirect target' => static function (): void {
        $now=new DateTimeImmutable('2030-01-01Z');
        $query=BlogPlannerQuery::fromInput(['month'=>'2030-04','timezone'=>'Asia/Kathmandu','view'=>'calendar','q'=>'0','topic'=>'Coast & Tools',
            'cancelled'=>'1','day'=>'2030-04-15','draft_before'=>'50'],$now);
        $url=$query->url(10,['draft_before'=>null]);
        test_assert_true(str_starts_with($url,'/services/10/articles/planner?'));
        test_assert_true(str_contains($url,'topic=Coast%20%26%20Tools')&&str_contains($url,'q=0'));
        $return=BlogPlannerQuery::returnPath(10,$query->handoff()+['next'=>'https://other.invalid'],$now);
        test_assert_true(str_contains($return,'month=2030-04')&&str_contains($return,'timezone=Asia%2FKathmandu'));
        test_assert_true(str_contains($return,'day=2030-04-15')&&!str_contains($return,'other.invalid'));
        test_assert_same(null,BlogPlannerQuery::returnPath(10,['planner_month'=>'bad','planner_timezone'=>'UTC'],$now));
        test_assert_same(null,BlogPlannerQuery::returnPath(10,[],$now));
    },
];
