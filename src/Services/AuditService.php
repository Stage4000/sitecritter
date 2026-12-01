<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;
use RuntimeException;

class AuditService
{
    public function __construct(private readonly Application $app)
    {
    }

    /**
     * @param array<mixed> $context
     */
    public function log(?int $actorUserId, string $action, string $entityType, ?int $entityId = null, array $context = []): void
    {
        $statement = $this->app->db()->pdo()->prepare(
            'INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, context_json, created_at)
             VALUES (:actor_user_id, :action, :entity_type, :entity_id, :context_json, NOW())'
        );
        $statement->execute([
            'actor_user_id' => $actorUserId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'context_json' => json_encode($context, JSON_THROW_ON_ERROR),
        ]);
    }

    /**
     * @return array<mixed>
     */
    public function recent(int $limit = 25): array
    {
        if ((new PlatformSuperAdmin($this->app))->currentAccess() === null) {
            throw new RuntimeException('Super admin access required.');
        }
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT al.*, u.name AS actor_name
             FROM audit_logs al
             LEFT JOIN users u ON u.id = al.actor_user_id
             ORDER BY al.id DESC
             LIMIT :limit'
        );
        $statement->bindValue('limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
