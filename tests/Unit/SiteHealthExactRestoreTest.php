<?php

declare(strict_types=1);

use App\Services\BackupRecoveryScope;
use App\Services\SiteHealthChecklist;

/** @return array<mixed> */
function site_health_restore_fixture(): array
{
    return [
        'id' => 31, 'service_type' => 'website_hosting', 'status' => 'active',
        'website' => ['builder_enrolled' => 1, 'publish_status' => 'published'],
        'backups' => [
            ['id' => 8, 'status' => 'completed', 'created_at' => '2026-12-09 20:55:00', 'completed_at' => '2026-12-09 21:00:00',
                'storage_path' => '/synthetic/backup', 'size_bytes'=>'123', 'content_summary' => [
                    'has_website' => true, 'coverage' => BackupRecoveryScope::coverage(true),
                    'integrity' => ['sha256' => str_repeat('a', 64), 'size_bytes' => 123],
                ]],
        ],
    ];
}

/** @param array<mixed> $service
 * @return array<string,string|null>
 */
function site_health_restore_result(array $service): array
{
    $checks = (new SiteHealthChecklist())->checks($service, new DateTimeImmutable('2026-12-09 22:00:00 UTC'));

    return $checks[array_key_last($checks)];
}

return [
    'Conflicting or missing saved backup byte counts cannot take the place of an earlier usable copy' => static function (): void {
        $service = site_health_restore_fixture();
        foreach ([null, 0, 124, '123.0', true] as $badSize) {
            $service['backups'][1] = $service['backups'][0];
            $service['backups'][0] = array_replace($service['backups'][1], ['id'=>9, 'size_bytes'=>$badSize]);
            $check = site_health_restore_result($service);
            test_assert_same('unknown', $check['state']);
            test_assert_same('/services/31?backup_reference=9#backup-record-9', $check['action_url']);
            test_assert_same('/services/31?backup_reference=8#backup-record-8', $check['earlier_copy_url']);
            test_assert_same('', $check['verified_at']);
            $service = site_health_restore_fixture();
        }
        test_assert_same('healthy', site_health_restore_result($service)['state']);
    },
    'Launch checklist uses the latest restore for the exact backup on the current website service' => static function (): void {
        $service = site_health_restore_fixture();
        $service['backup_restores'] = [
            ['id'=>8, 'service_id'=>31, 'backup_id'=>8, 'status'=>'completed'],
            ['id'=>101, 'service_id'=>31, 'backup_id'=>7, 'status'=>'completed'],
            ['id'=>102, 'service_id'=>32, 'backup_id'=>8, 'status'=>'completed'],
            ['id'=>13, 'service_id'=>31, 'backup_id'=>8, 'status'=>'failed', 'last_error'=>'PRIVATE_FIXTURE_DETAIL'],
            ['id'=>11, 'service_id'=>31, 'backup_id'=>8, 'status'=>'running'],
        ];
        $c = site_health_restore_result($service);
        test_assert_same('The latest restore request for backup #8 failed.', $c['restore_detail']);
        test_assert_same('Review restore request #13', $c['restore_label']);
        test_assert_same('/services/31?restore_reference=13#restore-request-13', $c['restore_url']);
        test_assert_true(!str_contains((string) json_encode($c), 'PRIVATE_FIXTURE_DETAIL'));
        test_assert_same('', $c['verified_at']);
    },
    'Launch checklist keeps a saved completion separate from live recovery verification' => static function (): void {
        $service = site_health_restore_fixture();
        $service['backup_restores'] = [
            ['id'=>20, 'service_id'=>'31', 'backup_id'=>'8', 'status'=>'completed'],
        ];
        $c = site_health_restore_result($service);
        test_assert_same('The latest restore request for backup #8 is recorded as completed.', $c['restore_detail']);
        test_assert_same('', $c['verified_at']);
        test_assert_same('/services/31?backup_reference=8#backup-record-8', $c['action_url']);
    },
    'Foreign, mismatched and unsupported restore rows do not imply recovery coverage' => static function (): void {
        $service = site_health_restore_fixture();
        $service['backup_restores'] = [
            ['id'=>20, 'service_id'=>31, 'backup_id'=>9, 'status'=>'completed'],
            ['id'=>22, 'service_id'=>32, 'backup_id'=>8, 'status'=>'completed'],
        ];
        $check = site_health_restore_result($service);
        test_assert_same('No restore request is recorded for backup #8.', $check['restore_detail']);
        test_assert_true(!isset($check['restore_url']));
        $service['backup_restores'][] = ['id'=>23, 'service_id'=>31, 'backup_id'=>8, 'status'=>'completed'];
        $service['website'] = ['builder_enrolled'=>0];
        $custom = site_health_restore_result($service);
        test_assert_same('not covered', $custom['state']);
        test_assert_true(!isset($custom['restore_url'], $custom['restore_detail']));
    },
    'Launch checklist can identify an earlier usable backup without confusing its restore result with a newer failed backup' => static function (): void {
        $service = site_health_restore_fixture();
        array_unshift($service['backups'], ['id'=>9, 'status'=>'failed']);
        $service['backup_restores'] = [
            ['id'=>30, 'service_id'=>31, 'backup_id'=>8, 'status'=>'cancelled'],
            ['id'=>31, 'service_id'=>31, 'backup_id'=>9, 'status'=>'completed'],
        ];
        $check = site_health_restore_result($service);
        test_assert_same('failed', $check['state']);
        test_assert_same('/services/31?backup_reference=9#backup-record-9', $check['action_url']);
        test_assert_same('/services/31?backup_reference=8#backup-record-8', $check['earlier_copy_url']);
        test_assert_same('The latest restore request for backup #8 was withdrawn.', $check['restore_detail']);
    },
];
