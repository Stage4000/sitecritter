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

    /** @return array{available:bool, has_more:bool, rows:list<array{id:int, backup_id:int, label:string, attention:bool, recorded_at:?string, completed_at:?string}>}|null */
    public function forService(int $serviceId): ?array
    {
        if ($serviceId < 1 || (new PlatformSuperAdmin($this->app))->currentAccess() === null) {
            return null;
        }
        try {
            $query = $this->app->db()->pdo()->prepare(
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
            return ['available' => false, 'has_more' => false, 'rows' => []];
        }
        $rows = [];
        foreach (array_slice($saved, 0, 20) as $row) {
            $id = PlatformSuperAdmin::id($row['id']);
            $backupId = PlatformSuperAdmin::id($row['backup_id']);
            if ($id === null || $backupId === null) {
                continue;
            }
            $label = match ($row['status']) {
                'needs_review' => 'Needs review',
                'running' => 'In progress',
                'failed' => 'Copy failed',
                'queued' => 'Queued',
                'completed' => 'Copy recorded',
                default => 'Status unverified',
            };
            $rows[] = [
                'id' => $id,
                'backup_id' => $backupId,
                'label' => $label,
                'attention' => $row['status'] === 'needs_review',
                'recorded_at' => self::utc($row['created_at']),
                'completed_at' => $row['status'] === 'completed' ? self::utc($row['completed_at']) : null,
            ];
        }
        return ['available' => true, 'has_more' => count($saved) > 20, 'rows' => $rows];
    }

    private static function utc(mixed $value): ?string
    {
        return SavedTimestamp::parse($value)?->format('Y-m-d H:i \U\T\C');
    }
}
