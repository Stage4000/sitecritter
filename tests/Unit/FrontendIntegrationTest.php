<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/Support/FrontendIntegrationFixture.php';

return [
    'Actual source dispatcher provider renderer and FastCGI decision integrate without enabling public rendering' => static function(): void {
        $result=frontend_cross_language('normal');test_assert_same(true,$result['rendering_denied']);test_assert_same(true,$result['fastcgi_positive']);test_assert_same(4,$result['negative_checks']);
    },
    'Completed held provision flows through readonly render refresh without a new claimed start' => static function(): void { test_assert_same(true,frontend_cross_language('completed')['rendering_denied']); },
    'Dedicated global inventory crosses ordinary SQL16KiB while preserving limits' => static function(): void { test_assert_same(true,frontend_cross_language('large')['large_inventory']); },
    'Coincident identifiers on a different primary config cannot borrow the verified channel' => static function(): void { test_assert_same(true,frontend_cross_language('mixed-source')['rejected']); },
    'Foreign-domain ABA rejects the actual combined PDO source snapshot' => static function(): void { test_assert_same(true,frontend_cross_language('stale-epoch')['rejected']); },
    'Profile and bundle replacement during the source call reject the entire render' => static function(): void {
        foreach (['profile-drift','bundle-drift'] as $case) { test_assert_same(true,frontend_cross_language($case)['rejected']); }
    },
    'Actual renderer coordinator retains last tenant tombstone through guarded reload and retirement without serving proof' => static function(): void {
        $result=frontend_cross_language('generation');test_assert_same(true,$result['generation_held']);test_assert_same(true,$result['tombstone']);test_assert_same(true,$result['retired']);test_assert_same(true,$result['no_serving_proof']);
    },
    'Retained old host ownership cannot be rebound by current SQL during stop generation rendering' => static function(): void {
        test_assert_same(true,frontend_cross_language('generation-rebind')['rebinding_refused']);
    },
    'Direct PHP frontend source entry refuses without an accepted production factory' => static function(): void {
        $process=proc_open([PHP_BINARY,'-n',dirname(__DIR__,2).'/native/frontend-bridge.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        test_assert_true(is_resource($process));fclose($pipes[0]);$out=stream_get_contents($pipes[1]);stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);test_assert_same(78,proc_close($process));test_assert_same('',$out);
    },
];
