<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use App\Support\SavedTimestamp;
use PDO;
use PDOException;

/**
 * A bounded projection of saved offsite copy records, not a transport probe.
 *
 * @psalm-api Consumed by the direct-admin service detail route.
 */
final class OffsiteBackupReview
{
    public function __construct(private readonly Application $app) {}

    /**
     * @return array{available:bool, has_more:bool, latest:?array{backup_id:int, copy_id:?int, label:string, completed_at:?string},
     *               rows:list<array{id:int, backup_id:int, label:string, attention:bool, recorded_at:?string, completed_at:?string}>}|null
     */
    public function forService(int $serviceId): ?array
    {
        if ($serviceId < 1 || (new PlatformSuperAdmin($this->app))->currentAccess() === null) {
            return null;
        }
        try {
            $pdo = $this->app->db()->pdo();
            // The bounded attention list can omit the newest completed backup and its copy.
            // Select that exact backup independently; an older backup or foreign copy never counts.
            $coverage = $pdo->prepare(
                "SELECT b.id AS backup_id, r.id AS copy_id, r.status AS copy_status, r.completed_at
                 FROM backups b
                 LEFT JOIN backup_offsite_replications r ON r.id = (
                     SELECT c.id FROM backup_offsite_replications c
                     WHERE c.backup_id = b.id AND c.service_id = b.service_id
                     ORDER BY CASE c.status WHEN 'completed' THEN 0 ELSE 1 END, c.id DESC
                     LIMIT 1
                 )
                 WHERE b.service_id = :service_id AND b.status = 'completed'
                 ORDER BY b.id DESC LIMIT 1"
            );
            $coverage->execute(['service_id' => $serviceId]);
            $latestRow = $coverage->fetch(PDO::FETCH_ASSOC);
            $query = $pdo->prepare(
                "SELECT r.id, r.backup_id, r.status, r.created_at, r.completed_at
                 FROM backup_offsite_replications r
                 JOIN backups b ON b.id = r.backup_id AND b.service_id = r.service_id
                 WHERE r.service_id = :service_id
                 ORDER BY CASE r.status WHEN 'needs_review' THEN 0 WHEN 'running' THEN 1 WHEN 'failed' THEN 2 ELSE 3 END,
                          r.id DESC
                 LIMIT 21"
            );
            $query->execute(['service_id' => $serviceId]);
            $saved = $query->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException) {
            return ['available' => false, 'has_more' => false, 'latest' => null, 'rows' => []];
        }
        $rows = [];
        foreach (array_slice($saved, 0, 20) as $row) {
            $id = PlatformSuperAdmin::id($row['id']);
            $backupId = PlatformSuperAdmin::id($row['backup_id']);
            if ($id === null || $backupId === null) {
                continue;
            }
            $rows[] = [
                'id' => $id,
                'backup_id' => $backupId,
                'label' => self::statusLabel($row['status']),
                'attention' => $row['status'] === 'needs_review',
                'recorded_at' => self::utc($row['created_at']),
                'completed_at' => $row['status'] === 'completed' ? self::utc($row['completed_at']) : null,
            ];
        }
        $latest = null;
        if (is_array($latestRow) && ($backupId = PlatformSuperAdmin::id($latestRow['backup_id'] ?? null)) !== null) {
            $copyId = PlatformSuperAdmin::id($latestRow['copy_id'] ?? null);
            $status = $latestRow['copy_status'] ?? null;
            $latest = [
                'backup_id' => $backupId,
                'copy_id' => $copyId,
                'label' => $copyId === null ? 'No offsite copy recorded' : self::statusLabel($status),
                'completed_at' => $copyId !== null && $status === 'completed' ? self::utc($latestRow['completed_at'] ?? null) : null,
            ];
        }
        return ['available' => true, 'has_more' => count($saved) > 20, 'latest' => $latest, 'rows' => $rows];
    }

    private static function statusLabel(mixed $status): string
    {
        return match ($status) {
            'needs_review' => 'Needs review',
            'running' => 'In progress',
            'failed' => 'Copy failed',
            'queued' => 'Queued',
            'completed' => 'Copy recorded',
            default => 'Status unverified',
        };
    }

    private static function utc(mixed $value): ?string
    {
        return SavedTimestamp::parse($value)?->format('Y-m-d H:i \U\T\C');
    }
}
