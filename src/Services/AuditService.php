<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;
use RuntimeException;

class AuditService
{
    private const PAGE_SIZE = 50;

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
     * @psalm-api Keep the unfiltered read API for existing callers.
     * @return array<mixed>
     */
    public function recent(int $limit = 25): array
    {
        if (!$this->canRead()) {
            throw new RuntimeException('Super admin access required.');
        }

        return $this->entries([], $limit);
    }

    private function canRead(): bool
    {
        return (new PlatformSuperAdmin($this->app))->currentAccess() !== null;
    }

    /**
     * @param array<mixed> $input
     * @return array{entries:list<array<string,mixed>>,auditFilters:array<string,string>,auditErrors:array<string,string>,
     *   entityTypes:list<string>,auditNewer:?int,auditOlder:?int,auditPaged:bool}|null
     */
    public function history(array $input): ?array
    {
        if (!$this->canRead()) {
            return null;
        }

        // Use the indexed type column, never actor names or saved context, for filter choices.
        $types = $this->app->db()->query('SELECT DISTINCT entity_type FROM audit_logs ORDER BY entity_type');
        $entityTypes = [];
        /** @var mixed $type */
        foreach ($types->fetchAll(PDO::FETCH_COLUMN) as $type) {
            if (is_string($type) && preg_match('/\A[a-z][a-z0-9_]{0,99}\z/', $type) === 1) {
                $entityTypes[] = $type;
            }
        }

        [$filters, $auditErrors] = self::filters($input, $entityTypes);
        $before = isset($filters['before']);
        $after = isset($filters['after']);
        $auditPaged = $before || $after;
        $entries = $auditErrors === [] ? $this->entries($filters, self::PAGE_SIZE + 1) : [];
        $more = count($entries) > self::PAGE_SIZE;
        if ($more) {
            array_pop($entries);
        }
        // Seek towards newer IDs starting at the cursor, then display newest first.
        if ($after) {
            $entries = array_reverse($entries);
        }
        $auditNewer = $entries !== [] && ($before || ($after && $more)) ? (int) $entries[0]['id'] : null;
        $auditOlder = $entries !== [] && ($after || $more) ? (int) $entries[count($entries) - 1]['id'] : null;
        $auditFilters = array_diff_key($filters, ['before' => true, 'after' => true]);
        $entries = array_map(self::historyEntry(...), $entries);

        return compact('entries', 'auditFilters', 'auditErrors', 'entityTypes', 'auditNewer', 'auditOlder', 'auditPaged');
    }

    /**
     * The browser receives selected record references, never the stored payload.
     * Old context may include personal data, file paths or payment references.
     * This display policy does not alter stored evidence or the recent() API.
     *
     * @param array<string,mixed> $entry
     * @return array<string,mixed>
     */
    private static function historyEntry(array $entry): array
    {
        /** @var mixed $saved */
        $saved = $entry['context_json'] ?? null;
        /** @var mixed $data */
        $data = is_string($saved) && strlen($saved) <= 16384 ? json_decode($saved, true, 16) : null;
        $entry = array_intersect_key($entry, array_flip([
            'id', 'actor_user_id', 'actor_name', 'action', 'entity_type', 'entity_id', 'created_at',
        ]));
        $fields = [];
        if (is_array($data)) {
            foreach ([
                'customer_id', 'user_id', 'service_id', 'domain_id', 'website_id', 'page_id', 'asset_id',
                'job_id', 'attempt_id', 'backup_id', 'release_id', 'plan_id', 'product_id', 'order_id',
                'invoice_id', 'operator_alert_id', 'source_revision_id', 'previous_revision_id', 'revision_id',
                'source_revision', 'revision',
            ] as $key) {
                $number = PlatformSuperAdmin::id($data[$key] ?? null);
                if ($number !== null) {
                    $fields[ucfirst(str_replace(['_id', '_'], [' ID', ' '], $key))] = '#' . $number;
                }
            }
            if ($entry['entity_type'] === 'product' && is_string($entry['action'])) {
                $rate = CatalogRateHistory::fromEvent($entry['action'], $data);
                if ($rate !== null) {
                    $entry['catalogRate'] = $rate;
                }
            }
            if ($entry['entity_type'] === 'plan' && $entry['action'] === 'catalog.product_renewal_saved') {
                $fields += self::annualRateFields($data);
            }
            // entries() has already validated the exact zone for these two action codes.
            if (in_array($entry['action'], ['dns.authoritative_synced', 'dns.authoritative_unconfirmed'], true)
                && is_string($data['zone'] ?? null)) {
                $fields['DNS zone'] = $data['zone'];
            }
            if ($entry['entity_type'] === 'platform_settings' && is_string($data['setting'] ?? null)
                && in_array($data['setting'], [
                    'display_name', 'pixabay_api_key', 'namesilo_api_key', 'stripe_secret_key', 'stripe_webhook_secret',
                ], true)) {
                $fields['Setting'] = $data['setting'];
            }
        }

        $entry['contextFields'] = $fields;
        $entry['detailsWithheld'] = !is_array($data) || count($data) > count($fields);
        return $entry;
    }

    /**
     * @param array<mixed> $input
     * @param list<string> $entityTypes
     * @return array{array<string,string>,array<string,string>}
     */
    private static function filters(array $input, array $entityTypes): array
    {
        $filters = [];
        $errors = [];
        /** @var mixed $search */
        $search = $input['q'] ?? '';
        if (is_string($search)) {
            $search = trim($search, ' ');
        }
        if (!is_string($search) || ($search !== '' && !self::validSearch($search))) {
            $errors['q'] = 'Enter an action of up to 150 letters, numbers, spaces, dots or underscores, or an event number like #42.';
        } elseif ($search !== '') {
            $filters['q'] = $search;
        }
        /** @var mixed $type */
        $type = $input['entity'] ?? '';
        if (!is_string($type) || ($type !== '' && !in_array($type, $entityTypes, true))) {
            $errors['entity'] = 'Choose an entity type from the list.';
        } elseif ($type !== '') {
            $filters['entity'] = $type;
        }
        foreach (['entity_id', 'actor', 'before', 'after'] as $name) {
            /** @var mixed $value */
            $value = $input[$name] ?? null;
            if ($value === null || ($value === '' && in_array($name, ['entity_id', 'actor'], true))) {
                continue;
            }
            if (!is_string($value) || !self::validId($value)) {
                $errors[$name] = match ($name) {
                    'actor' => 'Use a positive whole number for the actor ID.',
                    'entity_id' => 'Use a positive whole number for the entity ID.',
                    default => 'Invalid page link. Run the search again to return to the newest events.',
                };
            } else {
                $filters[$name] = $value;
            }
        }
        foreach (['recorded_from' => 'start', 'recorded_through' => 'end'] as $name => $label) {
            /** @var mixed $value */
            $value = $input[$name] ?? '';
            if ($value === '') { continue; }
            if (!is_string($value) || !self::validRecordedDate($value)) {
                $errors[$name] = 'Choose a valid ' . $label . ' date.';
            } else {
                $filters[$name] = $value;
            }
        }
        if (isset($filters['recorded_from'], $filters['recorded_through']) && $filters['recorded_from'] > $filters['recorded_through']) {
            $errors['recorded_through'] = 'Choose an end date on or after the start date.';
        }
        if (isset($filters['before'], $filters['after'])) {
            $errors['before'] = 'Invalid page link. Run the search again to return to the newest events.';
        }

        return [$filters, $errors];
    }

    private static function validSearch(string $value): bool
    {
        return str_starts_with($value, '#')
            ? self::validId(substr($value, 1))
            : preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9._ ]{0,149}\z/', $value) === 1;
    }

    private static function validRecordedDate(string $value): bool
    {
        return preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}\z/D', $value) === 1
            && $value <= '9998-12-31'
            && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4));
    }

    private static function validId(string $value): bool
    {
        return (int) $value > 0 && (string) (int) $value === $value;
    }

    /**
     * @param array<string,string> $filters
     * @return list<array<string,mixed>>
     */
    private function entries(array $filters, int $limit): array
    {
        $conditions = [];
        $params = [];
        if (isset($filters['q'])) {
            $search = $filters['q'];
            if (str_starts_with($search, '#')) {
                $conditions[] = 'al.id = :event';
                $params['event'] = (int) substr($search, 1);
            } else {
                // Accept both the action code and its readable label. No SQL wildcard expansion.
                $conditions[] = "INSTR(REPLACE(REPLACE(LOWER(al.action), '.', ' '), '_', ' '), :action) > 0";
                $params['action'] = str_replace(['.', '_'], ' ', strtolower($search));
            }
        }
        if (isset($filters['entity'])) {
            $conditions[] = 'al.entity_type = :entity';
            $params['entity'] = $filters['entity'];
        }
        foreach (['entity_id' => 'al.entity_id =', 'actor' => 'al.actor_user_id =', 'before' => 'al.id <', 'after' => 'al.id >'] as $name => $comparison) {
            if (isset($filters[$name])) {
                $conditions[] = $comparison . ' :' . $name;
                $params[$name] = (int) $filters[$name];
            }
        }
        if (isset($filters['recorded_from'])) {
            $conditions[] = 'al.created_at >= :recorded_from';
            $params['recorded_from'] = $filters['recorded_from'] . ' 00:00:00';
        }
        if (isset($filters['recorded_through'])) {
            // A half-open range includes the entire final saved date, including fractional seconds.
            $conditions[] = 'al.created_at < :recorded_end';
            $params['recorded_end'] = (new \DateTimeImmutable($filters['recorded_through'], new \DateTimeZone('UTC')))
                ->modify('+1 day')->format('Y-m-d 00:00:00');
        }
        $where = $conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions);
        $order = isset($filters['after']) ? 'ASC' : 'DESC';
        $statement = $this->app->db()->prepare(
            "SELECT al.*, u.name AS actor_name
             FROM audit_logs al
             LEFT JOIN users u ON u.id = al.actor_user_id
             $where ORDER BY al.id $order LIMIT :limit"
        );
        foreach ($params as $name => $value) {
            $statement->bindValue($name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $statement->bindValue('limit', $limit, PDO::PARAM_INT);
        if (!$statement->execute()) {
            throw new RuntimeException('Audit history is unavailable.');
        }

        /** @var list<array<string,mixed>> $entries */
        $entries = $statement->fetchAll(PDO::FETCH_ASSOC);
        foreach ($entries as &$entry) {
            if (!in_array($entry['action'] ?? null, ['dns.authoritative_synced','dns.authoritative_unconfirmed'], true)) {
                continue;
            }
            /** @var mixed $saved */
            $saved = $entry['context_json'] ?? null;
            /** @var mixed $data */
            $data = is_string($saved) ? json_decode($saved, true, 16) : null;
            $safe = [];
            if (is_array($data)) {
                $serviceId = PlatformSuperAdmin::id($data['service_id'] ?? null);
                if ($serviceId !== null) {
                    $safe['service_id'] = $serviceId;
                }
                /** @var mixed $zone */
                $zone = $data['zone'] ?? null;
                if (is_string($zone)) {
                    try {
                        if ((new RegistrarDomainPolicy())->assertValidDomain($zone) === $zone) {
                            $safe['zone'] = $zone;
                        }
                    } catch (RuntimeException) {
                        // An invalid or free-form historical value is not a displayed zone identifier.
                    }
                }
            }
            $entry['context_json'] = json_encode((object) $safe, JSON_THROW_ON_ERROR);
        }
        unset($entry);

        return $entries;
    }

    /**
     * Only show the canonical USD values and extension recorded by the editor.
     * @param array<mixed> $data
     * @return array<string,string>
     */
    private static function annualRateFields(array $data): array
    {
        if (!is_string($data['suffix'] ?? null) || !preg_match('/\A[a-z]{2,63}\z/', $data['suffix'])
            || !array_key_exists('previous_renewal_usd', $data)) {
            return [];
        }
        $fields = ['Extension' => '.' . $data['suffix']];
        foreach (['registration_usd' => 'First year', 'previous_renewal_usd' => 'Previous renewal',
                  'renewal_usd' => 'New annual renewal'] as $key => $label) {
            if ($key === 'previous_renewal_usd' && $data[$key] === null) {
                $fields[$label] = 'Not set';
            } elseif (is_string($data[$key] ?? null) && $data[$key] !== '0.00'
                && preg_match('/\A(?:0|[1-9][0-9]{0,5})\.[0-9]{2}\z/', $data[$key])) {
                $fields[$label] = '$' . $data[$key] . ' USD';
            } else {
                return [];
            }
        }
        return $fields;
    }
}
