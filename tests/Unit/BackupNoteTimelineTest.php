<?php
declare(strict_types=1);

use App\Services\BackupRecoveryScope;

return [
    'Saved backup and restore note timestamps label the actual UTC instant' => static function (): void {
        $now = new DateTimeImmutable('2026-12-11T06:00:00Z');
        $backup = ['id'=>41,'status'=>'completed','created_at'=>'2026-12-10T21:00:00-08:00'];
        $restore = ['id'=>7,'backup_id'=>41,'status'=>'completed','created_at'=>'2026-12-10T21:16:00-08:00',
            'started_at'=>'2026-12-10T21:17:00-08:00','completed_at'=>'2026-12-11T09:21:02+04:00'];
        $service = ['backups'=>[$backup], 'backup_restores'=>[$restore]];
        $note = (string) BackupRecoveryScope::savedRecordNote($service,41,$now);
        test_assert_true(str_contains($note,'Recorded: 2026-12-11 05:00:00 UTC'));
        $receipt = (string) BackupRecoveryScope::savedRestoreNote($service,7,$now);
        test_assert_true(str_contains($receipt,'Requested: 2026-12-11 05:16:00 UTC'));
        test_assert_true(str_contains($receipt,'Outcome recorded: 2026-12-11 05:21:02 UTC'));
        test_assert_true(str_contains($receipt,'Recorded execution time: 4 minutes, 2 seconds'));
    },
    'Each saved backup note uses its own verified completion and never borrows a different record' => static function (): void {
        $now = new DateTimeImmutable('2026-12-11T06:00:00Z');
        $entry = ['id'=>41,'status'=>'completed','created_at'=>'2026-12-10T21:00:00-08:00',
            'completed_at'=>'2026-12-11 05:16:00'];
        $other = ['id'=>42,'completed_at'=>'2026-12-11 05:40:00'] + $entry;
        $get = static fn (array $row): string => (string) BackupRecoveryScope::savedRecordNote(['backups'=>[$other,$row]],41,$now);
        $note = $get($entry);
        test_assert_true(str_contains($note,'Recorded: 2026-12-11 05:00:00 UTC'));
        test_assert_true(str_contains($note,'Completed: 2026-12-11 05:16:00 UTC'));
        test_assert_true(!str_contains($note,'05:40:00'));
        foreach ([null,'2026-02-30 05:16:00','2026-12-11 04:59:59','2026-12-11 06:00:01','private-error'] as $invalid) {
            $note = $get(['completed_at'=>$invalid]+$entry);
            test_assert_true(str_contains($note,'Completion time unavailable.'));
            test_assert_true(!str_contains($note,'Completed:') && !str_contains($note,'private-error'));
        }
        foreach (['failed','queued','running'] as $status) {
            $note = $get(['status'=>$status]+$entry);
            test_assert_true(!str_contains($note,'Completed:') && !str_contains($note,'Completion time unavailable'));
        }
    },
        'A failed clock or unanchored restore cannot produce a misleading timing estimate' => static function (): void {
        $now = new DateTimeImmutable('2026-12-11 06:00:00 UTC');
        $restore = ['id'=>7,'backup_id'=>41,'status'=>'completed','created_at'=>'2026-12-11 05:16:00',
            'started_at'=>'2026-12-11 05:17:00','completed_at'=>'2026-12-11 05:20:00'];
        $service = ['backups'=>[['id'=>41,'status'=>'completed','created_at'=>'2026-12-13T01:00:00+08:00']]];
        test_assert_true(!str_contains((string) BackupRecoveryScope::savedRecordNote($service,41,$now),'Recorded:'));
        foreach ([
            ['created_at'=>null], ['created_at'=>'2026-02-31 01:00:00'], ['completed_at'=>'2026-12-11T00:00:01-06:00'],
            ['created_at'=>'2026-12-11T00:00:01-06:00'], ['completed_at'=>'2026-12-11 05:15:59'],
            ['started_at'=>'2026-12-11 05:21:00'], ['started_at'=>'2026-02-31 01:00:00'],
        ] as $changed) {
            $row = $changed + $restore;
            test_assert_same(null, BackupRecoveryScope::savedExecutionTime($row,$now));
            $receipt = (string) BackupRecoveryScope::savedRestoreNote(['backup_restores'=>[$row]]+$service,7,$now);
            test_assert_true(str_contains($receipt,'Completed on record'));
            test_assert_true(!str_contains($receipt,'Outcome recorded:') && !str_contains($receipt,'Recorded execution time:'));
            test_assert_true(str_contains($receipt,'does not perform a restore or verify live recovery'));
        }
        test_assert_same('43 minutes',BackupRecoveryScope::savedExecutionTime(['completed_at'=>'2026-12-11 06:00:00']+$restore,$now));
    },
];
