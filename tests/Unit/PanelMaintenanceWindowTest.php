<?php
declare(strict_types=1);

use App\Application;
use App\Services\PanelMaintenanceWindow;

return [
    'scheduled panel maintenance is bounded to exact upcoming and active UTC windows' => static function (): void {
        $window = ['starts_at'=>'2026-12-08T14:00:00Z','ends_at'=>'2026-12-08T18:00:00Z'];
        foreach ([
            ['2026-12-01T13:59:59Z',null], ['2026-12-01T14:00:00Z','upcoming'],
            ['2026-12-08T13:59:59Z','upcoming'], ['2026-12-08T14:00:00Z','in_window'],
            ['2026-12-08T10:59:59-07:00','in_window'], ['2026-12-08T18:00:00Z',null],
        ] as [$time,$expected]) {
            $result = PanelMaintenanceWindow::visible($window,new DateTimeImmutable($time));
            test_assert_same($expected,$result['phase'] ?? null);
            if ($result !== null) {
                test_assert_same('UTC',$result['start']->getTimezone()->getName());
            }
        }
    },
    'malformed or oversized windows never display and guests see no configured notice' => static function (): void {
        $now = new DateTimeImmutable('2026-12-08T12:00:00Z');
        foreach ([null, "", [], ['starts_at'=>'2026-12-08T14:00:00Z'],
            ['starts_at'=>'2026-12-08T14:00:00+00:00','ends_at'=>'2026-12-08T18:00:00Z'],
            ['starts_at'=>'2026-12-08T25:00:00Z','ends_at'=>'2026-12-09T18:00:00Z'],
            ['starts_at'=>'2026-12-08T18:00:00Z','ends_at'=>'2026-12-08T14:00:00Z'],
            ['starts_at'=>'2026-12-08T14:00:00Z','ends_at'=>'2026-12-10T14:00:01Z'],
            ['starts_at'=>['2026-12-08T14:00:00Z'],'ends_at'=>'2026-12-08T18:00:00Z'],
        ] as $bad) {
            test_assert_same(null,PanelMaintenanceWindow::visible($bad,$now));
        }
        $starts = gmdate('Y-m-d\TH:i:s\Z',time()+3600);
        $ends = gmdate('Y-m-d\TH:i:s\Z',time()+7200);
        $app = new Application(['name'=>'SiteCritter','paths'=>['views'=>dirname(__DIR__,2).'/views'],
            'panel_maintenance'=>['starts_at'=>$starts,'ends_at'=>$ends]]);
        $html = $app->view()->renderStandalone('layouts/app',[
            'app'=>$app,'authUser'=>null,'flashes'=>[],'content'=>'<h1>Public fixture</h1>',
        ]);
        test_assert_true(str_contains($html,'Public fixture'));
        test_assert_true(!str_contains($html,'panel-maintenance-heading'));
        test_assert_true(!str_contains($html,$starts));
    },
];
