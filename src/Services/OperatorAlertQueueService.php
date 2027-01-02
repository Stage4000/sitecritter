<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use InvalidArgumentException;
use PDO;
use PDOStatement;

/** Recorded-alert review only: it never starts collection, dispatches mail, retries jobs or claims repair. */
final class OperatorAlertQueueService
{
    private const PAGE_SIZE = 25;
    private const MAX_REVISION = 4294967295;
    private const FROM = ' FROM operator_alerts oa LEFT JOIN operator_alert_triage_heads h ON h.alert_id=oa.id';
    private const ROWS = 'SELECT oa.id,oa.status AS legacy_status,oa.source,oa.severity,oa.job_id,oa.created_at,
        oa.acknowledged_at,oa.acknowledged_by_user_id,
        SHA2(COALESCE(oa.title,\'\'),256) AS title_digest,
        SHA2(COALESCE(oa.message,\'\'),256) AS message_digest,
        SHA2(COALESCE(oa.context_json,\'\'),256) AS context_digest,
        EXISTS(SELECT 1 FROM jobs j WHERE j.id=oa.job_id) AS job_available,
        h.revision AS head_revision,h.state AS head_state,h.first_acknowledged_at,h.first_acknowledged_by_user_id,
        h.resolution_code,h.last_action,h.last_reason,h.last_actor_user_id,h.last_expected_revision,
        h.last_request_fingerprint,h.last_source_fingerprint,h.last_receipt_fingerprint' . self::FROM;

    public function __construct(private readonly Application $app)
    {
    }

    /**
     * Keep the dashboard on the same triage state and redaction rules as the queue.
     * No receipt data, free text or actor identifiers belong in a dashboard row.
     *
     * @return array{open:int,unresolved:array{critical:int,error:int,warning:int},alerts:list<array<string,mixed>>}
     */
    public function overview(int $actor): array
    {
        $this->authority($actor);
        $mysql = $this->app->db()->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        // Count across the queue in the same read as the open metric. An
        // acknowledged failure can outlive every row in the recent preview.
        $state = self::stateSql($mysql);
        $severity = self::severitySql($mysql);
        $legacyStatus = $mysql ? 'BINARY oa.status' : 'oa.status COLLATE BINARY';
        $resolution = $mysql ? 'BINARY h.resolution_code' : 'h.resolution_code COLLATE BINARY';
        $unresolved = "$state IN ('open','acknowledged')";
        // Check the same saved decision fields as OperatorAlertProjection before
        // filtering counts. A malformed head must not silently remove an older alert.
        $valid = "$legacyStatus IN ('open','acknowledged') AND (
            h.alert_id IS NULL OR (h.revision BETWEEN 1 AND " . self::MAX_REVISION . " AND h.state IS NOT NULL AND (
                ($unresolved AND h.resolution_code IS NULL)
                OR ($state='resolved' AND $resolution IN ('fixed','no_action','superseded'))
            )))";
        $counts = $this->query("SELECT
                COUNT(CASE WHEN $state='open' THEN 1 END) AS open_count,
                COUNT(CASE WHEN $valid THEN NULL ELSE 1 END) AS invalid_count,
                COUNT(CASE WHEN $unresolved AND $severity='critical' THEN 1 END) AS critical_count,
                COUNT(CASE WHEN $unresolved AND $severity='error' THEN 1 END) AS error_count,
                COUNT(CASE WHEN $unresolved AND $severity='warning' THEN 1 END) AS warning_count"
            . self::FROM, [])->fetch(PDO::FETCH_ASSOC);
        if (!is_array($counts) || !is_numeric($counts['open_count'] ?? null)
            || !is_numeric($counts['critical_count'] ?? null) || !is_numeric($counts['error_count'] ?? null)
            || !is_numeric($counts['warning_count'] ?? null)
            || !is_numeric($counts['invalid_count'] ?? null) || (int) $counts['invalid_count'] !== 0) {
            throw new OperatorAlertConflict('Alert counts are unavailable.');
        }

        /** @var list<array<mixed>> $rows */
        $rows = $this->query(self::ROWS . ' ORDER BY oa.id DESC LIMIT 8', [])->fetchAll(PDO::FETCH_ASSOC);
        $alerts = array_map(OperatorAlertProjection::alert(...), $rows);
        $types = $this->jobTypes($alerts);
        $fields = array_flip(['id', 'status', 'sourceLabel', 'severity', 'summary', 'createdAt',
            'acknowledgedAt', 'jobId', 'jobAvailable']);
        $recent = [];
        foreach ($alerts as $alert) {
            $recent[] = array_intersect_key($alert, $fields) + ['jobLabel' => self::jobLabel($alert, $types)];
        }
        return [
            'open' => (int) $counts['open_count'],
            'unresolved' => [
                'critical' => (int) $counts['critical_count'],
                'error' => (int) $counts['error_count'],
                'warning' => (int) $counts['warning_count'],
            ],
            'alerts' => $recent,
        ];
    }

    private static function severitySql(bool $mysql): string
    {
        return $mysql ? 'BINARY oa.severity' : 'oa.severity COLLATE BINARY';
    }

    private static function stateSql(bool $mysql): string
    {
        // Historical and new tables can have different collations. State codes compare byte-exactly.
        return $mysql ? 'CAST(COALESCE(h.state,oa.status) AS BINARY)' : 'COALESCE(h.state,oa.status) COLLATE BINARY';
    }

    /** @param array<mixed> $filters
     * @return array<string,mixed>
     */
    public function listing(int $actor, array $filters = [], ?int $before = null): array
    {
        $this->authority($actor);
        $filters = OperatorAlertFilters::normalize($filters);
        $now = time();
        [$selection, $params] = $this->pageSql($filters, $before, $now);
        /** @var list<array<mixed>> $rows PDO::FETCH_ASSOC returns a row list. */
        $rows = $this->query(self::ROWS . $selection, $params)->fetchAll(PDO::FETCH_ASSOC);
        $hasOlder = count($rows) > self::PAGE_SIZE;
        $alerts = array_map(OperatorAlertProjection::alert(...), array_slice($rows, 0, self::PAGE_SIZE));
        $types = $this->jobTypes($alerts);
        foreach ($alerts as $key => $alert) {
            $alerts[$key]['jobLabel'] = self::jobLabel($alert, $types);
        }
        $previous = $before !== null ? $this->previousPage($filters, $before, $now) : null;
        return ['filters' => $filters, 'alerts' => $alerts, 'before' => $before,
            'previousBefore' => $previous['before'] ?? null,
            'patterns' => OperatorAlertPatterns::group($alerts, $types),
            'nextBefore' => $hasOlder ? $alerts[self::PAGE_SIZE - 1]['id'] : null];
    }

    /**
     * Both the queue and the detail reader use the same normalized filters and page boundary.
     * @param array<string,string> $filters
     * @return array{string,array<string,int|string>}
     */
    private function pageSql(array $filters, ?int $before, int $now, bool $newerPage = false): array
    {
        if ($before !== null && $before < 1) { throw new InvalidArgumentException('Choose a valid recorded alert page.'); }
        $where = [];
        $params = [];
        $mysql = $this->app->db()->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $state = self::stateSql($mysql);
        if ($filters['state'] === 'unresolved') { $where[] = $state . " IN ('open','acknowledged')"; }
        elseif ($filters['state'] !== 'all') { $where[] = $state . '=:state'; $params['state'] = $filters['state']; }
        if ($filters['severity'] !== 'all') {
            $where[] = self::severitySql($mysql) . '=:severity';
            $params['severity'] = $filters['severity'];
        }
        if ($filters['source'] !== 'all') {
            $source = ($mysql ? 'BINARY oa.source' : 'oa.source COLLATE BINARY') . '=:source';
            $where[] = $filters['source'] === 'other' ? '(oa.source IS NULL OR NOT (' . $source . '))' : $source;
            $params['source'] = 'job_queue';
            $jobType = OperatorAlertPatterns::jobType($filters['source']);
            if ($jobType !== null) {
                // A known type refines the job queue only. Unrelated sources can also carry a job ID.
                $type = $mysql ? 'BINARY j.type' : 'j.type COLLATE BINARY';
                $where[] = 'EXISTS (SELECT 1 FROM jobs j WHERE j.id=oa.job_id AND ' . $type . '=:job_type)';
                $params['job_type'] = $jobType;
            }
        }
        if ($filters['number'] !== '') {
            $where[] = '(oa.id=:alert_number OR oa.job_id=:job_number)';
            $params['alert_number'] = (int) $filters['number'];
            $params['job_number'] = (int) $filters['number'];
        }
        if ($filters['since'] !== 'all') {
            $where[] = 'oa.created_at >= :since AND oa.created_at <= :now';
            $params['since'] = gmdate('Y-m-d H:i:s', $now - ($filters['since'] === '7d' ? 7 : 30) * 86400);
            $params['now'] = gmdate('Y-m-d H:i:s', $now);
        }
        if ($before !== null) {
            $where[] = $newerPage ? 'oa.id >= :before' : 'oa.id < :before';
            $params['before'] = $before;
        }
        $order = $newerPage ? ' ASC' : ' DESC';
        return [($where === [] ? '' : ' WHERE ' . implode(' AND ', $where))
            . ' ORDER BY oa.id' . $order . ' LIMIT ' . (self::PAGE_SIZE + 1), $params];
    }

    /**
     * @param array<mixed> $alert
     * @param array<int,string> $types
     */
    private static function jobLabel(array $alert, array $types): ?string
    {
        if ($alert['source'] !== 'job_queue' || $alert['jobAvailable'] !== true) {
            return null;
        }
        return OperatorAlertPatterns::label($types[(int) $alert['jobId']] ?? '');
    }

    /**
     * @param list<array<mixed>> $alerts
     * @return array<int,string>
     */
    private function jobTypes(array $alerts): array
    {
        $ids = [];
        foreach ($alerts as $alert) {
            if ($alert['source'] === 'job_queue' && $alert['jobAvailable'] === true && $alert['jobId'] !== null) {
                $ids[(int)$alert['jobId']] = (int)$alert['jobId'];
            }
        }
        if ($ids === []) {
            return [];
        }
        // The IDs come only from the already capped, authorized page. Never
        // select job payloads or error messages for this summary.
        $params = [];
        foreach (array_values($ids) as $index => $id) {
            $params[':job' . $index] = $id;
        }
        $jobs = $this->query('SELECT id,type FROM jobs WHERE id IN (' . implode(',',array_keys($params)) . ')',
            $params)->fetchAll(PDO::FETCH_ASSOC);
        $types = [];
        foreach ($jobs as $row) {
            if (is_string($row['type'])) {
                $types[(int)$row['id']] = $row['type'];
            }
        }
        return $types;
    }

    /**
     * @param array<string,string> $filters
     * @return list<int>
     */
    private function pageIds(array $filters, ?int $before, int $now, bool $newerPage = false): array
    {
        [$selection, $params] = $this->pageSql($filters, $before, $now, $newerPage);
        /** @var list<int|string> $rows PDO::FETCH_COLUMN returns a list of numeric IDs. */
        $rows = $this->query('SELECT oa.id' . self::FROM . $selection, $params)->fetchAll(PDO::FETCH_COLUMN);
        return array_map('intval', $rows);
    }

    /**
     * Read at most one page of matching IDs and its exclusive upper bound.
     * The old boundary can disappear after a decision. Use the same cutoff
     * as the current page so a recent-window filter cannot shift mid-read.
     *
     * @param array<string,string> $filters
     * @return array{id:int,before:?int}|null
     */
    private function previousPage(array $filters, int $before, int $now): ?array
    {
        $ids = $this->pageIds($filters, $before, $now, newerPage: true);
        return $ids === [] ? null : ['id' => $ids[0], 'before' => $ids[self::PAGE_SIZE] ?? null];
    }

    /**
     * A decision can remove an alert from the current filter. Locate the surrounding
     * records by ID even when the alert itself no longer has a position on the page.
     * @param array<mixed> $filters
     * @return array{count:int,position:?int,newer:?array{id:int,before:?int},older:?array{id:int,before:?int}}
     */
    private function navigation(int $id, array $filters, ?int $before): array
    {
        $filters = OperatorAlertFilters::normalize($filters);
        $now = time();
        $ids = $this->pageIds($filters, $before, $now);
        $count = min(count($ids), self::PAGE_SIZE);
        $newer = $older = $position = null;
        foreach ($ids as $index => $candidate) {
            if ($candidate < $id) {
                // The lookahead record is the first match on the older page.
                $older = ['id' => $candidate, 'before' => $index === self::PAGE_SIZE ? $ids[$index - 1] : $before];
                break;
            }
            if ($index < $count) {
                if ($candidate > $id) {
                    $newer = ['id' => $candidate, 'before' => $before];
                } else {
                    $position = $index + 1;
                }
            }
        }
        if ($newer === null && $before !== null && $id < $before) {
            $newer = $this->previousPage($filters, $before, $now);
        }
        return ['count' => $count, 'position' => $position, 'newer' => $newer, 'older' => $older];
    }

    /**
     * @param array<mixed>|null $filters
     * @return array<mixed>
     */
    public function detail(int $actor, int $alertId, ?array $filters = null, ?int $before = null): array
    {
        $this->authority($actor);
        $alert = OperatorAlertProjection::alert($this->row($alertId));
        $rows = $this->query('SELECT id,action,from_state,to_state,reason,actor_user_id,created_at
            FROM operator_alert_triage_events WHERE alert_id=:alert ORDER BY id DESC LIMIT ' . (self::PAGE_SIZE + 1),
            ['alert' => $alertId])->fetchAll(PDO::FETCH_ASSOC);
        $detail = ['alert' => $alert, 'history' => array_map(OperatorAlertProjection::history(...), array_slice($rows, 0, self::PAGE_SIZE)),
            'historyHasMore' => count($rows) > self::PAGE_SIZE];
        if ($filters !== null) {
            $detail['alert']['jobLabel'] = self::jobLabel($alert, $this->jobTypes([$alert]));
            $detail['navigation'] = $this->navigation($alertId, $filters, $before);
        }
        return $detail;
    }

    /** @return array<mixed> */
    public function act(int $actor, int $alertId, string $action, int $expectedRevision, string $fingerprint, ?string $reason, bool $confirmed): array
    {
        if (!in_array($action, ['acknowledge', 'resolve', 'reopen'], true)
            || $expectedRevision < 0 || $expectedRevision >= self::MAX_REVISION
            || preg_match('/^[a-f0-9]{64}$/D', $fingerprint) !== 1) { throw new InvalidArgumentException('Open a fresh recorded alert detail before choosing an action.'); }
        if (($action === 'acknowledge' && $reason !== null)
            || ($action === 'resolve' && !in_array($reason, ['fixed', 'no_action', 'superseded'], true))
            || ($action === 'reopen' && $reason !== 'needs_review')
            || ($action !== 'acknowledge' && !$confirmed)) { throw new InvalidArgumentException('Choose the listed decision and explicitly confirm it.'); }
        return OperatorAlertTransaction::run($this->app->db()->pdo(), function (string $lock) use ($actor, $alertId, $action, $expectedRevision, $fingerprint, $reason): array {
            $this->authority($actor, $lock);
            $row = $this->row($alertId, $lock);
            $current = OperatorAlertProjection::alert($row);
            $currentFingerprint = $current['fingerprint'] ?? null;
            if (!is_string($currentFingerprint)) {
                throw new OperatorAlertConflict('This recorded alert changed. Open a fresh detail and review it before acting.');
            }
            $source = OperatorAlertProjection::sourceFingerprint($row);
            $target = match ($action) { 'acknowledge' => 'acknowledged', 'resolve' => 'resolved', 'reopen' => 'open' };
            if ($current['revision'] === $expectedRevision + 1 && $current['status'] === $target
                && $row['last_action'] === $action && $row['last_reason'] === $reason
                && (int) $row['last_actor_user_id'] === $actor && (int) $row['last_expected_revision'] === $expectedRevision
                && is_string($row['last_request_fingerprint']) && hash_equals($row['last_request_fingerprint'], $fingerprint)
                && is_string($row['last_source_fingerprint']) && hash_equals($row['last_source_fingerprint'], $source)
                && is_string($row['last_receipt_fingerprint']) && hash_equals($row['last_receipt_fingerprint'], $currentFingerprint)) { return $current; }
            if ($current['revision'] !== $expectedRevision || !hash_equals($currentFingerprint, $fingerprint)) {
                throw new OperatorAlertConflict('This recorded alert changed. Open a fresh detail and review it before acting.');
            }
            $allowed = match ($action) {
                'acknowledge' => $current['status'] === 'open',
                'resolve' => in_array($current['status'], ['open', 'acknowledged'], true),
                'reopen' => $current['status'] === 'resolved',
            };
            if (!$allowed) { throw new InvalidArgumentException('Choose a decision available for the current recorded alert state.'); }
            $now = gmdate('Y-m-d H:i:s');
            $ack = $current['acknowledgedAt'];
            $ackActor = OperatorAlertProjection::utc($row['first_acknowledged_at']) !== null
                ? OperatorAlertProjection::positive($row['first_acknowledged_by_user_id']) : OperatorAlertProjection::positive($row['acknowledged_by_user_id']);
            if (in_array($action, ['acknowledge', 'resolve'], true) && $ack === null) { $ack = $now; $ackActor = $actor; }
            $this->query('UPDATE operator_alerts SET status=:status,acknowledged_at=:at,acknowledged_by_user_id=:actor WHERE id=:id',
                ['status' => $target === 'open' ? 'open' : 'acknowledged', 'at' => $ack, 'actor' => $ackActor, 'id' => $alertId]);
            $updatedSource = OperatorAlertProjection::sourceFingerprint($this->row($alertId, $lock));
            $revision = $expectedRevision + 1;
            $params = ['alert' => $alertId, 'revision' => $revision, 'state' => $target, 'ack_at' => $ack, 'ack_actor' => $ackActor,
                'resolution' => $action === 'resolve' ? $reason : null, 'action' => $action, 'reason' => $reason, 'actor' => $actor,
                'expected' => $expectedRevision, 'request' => $fingerprint, 'source' => $updatedSource, 'updated' => $now];
            if ($row['head_revision'] === null) {
                $this->query('INSERT INTO operator_alert_triage_heads (alert_id,revision,state,first_acknowledged_at,
                    first_acknowledged_by_user_id,resolution_code,last_action,last_reason,last_actor_user_id,last_expected_revision,
                    last_request_fingerprint,last_source_fingerprint,created_at,updated_at)
                    VALUES (:alert,:revision,:state,:ack_at,:ack_actor,:resolution,:action,:reason,:actor,:expected,:request,:source,:created,:updated)',
                    $params + ['created' => $now]);
            } else {
                $this->changed($this->query('UPDATE operator_alert_triage_heads SET revision=:revision,state=:state,
                    first_acknowledged_at=:ack_at,first_acknowledged_by_user_id=:ack_actor,resolution_code=:resolution,
                    last_action=:action,last_reason=:reason,last_actor_user_id=:actor,last_expected_revision=:expected,
                    last_request_fingerprint=:request,last_source_fingerprint=:source,last_receipt_fingerprint=NULL,updated_at=:updated
                    WHERE alert_id=:alert AND revision=:previous', $params + ['previous' => $expectedRevision]));
            }
            $this->query('INSERT INTO operator_alert_triage_events
                (alert_id,revision,action,from_state,to_state,reason,actor_user_id,request_fingerprint,created_at)
                VALUES (:alert,:revision,:action,:from,:to,:reason,:actor,:fingerprint,:created)',
                ['alert' => $alertId, 'revision' => $revision, 'action' => $action, 'from' => $current['status'], 'to' => $target,
                    'reason' => $reason, 'actor' => $actor, 'fingerprint' => $fingerprint, 'created' => $now]);
            $this->app->audit()->log($actor, 'operator_alert.triaged', 'operator_alert', $alertId,
                ['revision' => $revision, 'action' => $action, 'from_state' => $current['status'], 'to_state' => $target, 'reason' => $reason]);
            $receipt = OperatorAlertProjection::alert($this->row($alertId, $lock));
            $this->changed($this->query('UPDATE operator_alert_triage_heads SET last_receipt_fingerprint=:fingerprint
                WHERE alert_id=:alert AND revision=:revision', ['fingerprint' => $receipt['fingerprint'], 'alert' => $alertId, 'revision' => $revision]));
            return $receipt;
        });
    }

    private function authority(int $actor, string $lock = ''): void
    {
        if ($actor < 1 || !PlatformSuperAdmin::isDirectSession()) { throw new DomainException('Direct full-panel administrator access is required.', 403); }
        $pdo = $this->app->db()->pdo();
        $owner = PlatformSuperAdmin::ownerId($pdo, $lock !== '');
        $user = $this->query('SELECT id FROM users WHERE id=:actor AND is_active=1' . $lock, ['actor' => $actor])->fetchColumn();
        $role = $this->query('SELECT r.name FROM user_roles ur INNER JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=:actor'
            . ($lock === '' ? '' : ' LOCK IN SHARE MODE'), ['actor' => $actor])->fetchAll(PDO::FETCH_COLUMN);
        if ($owner === null || $user === false || !in_array('admin', $role, true)) { throw new DomainException('Current full-panel administrator access is required.', 403); }
        if ($owner !== $actor && $this->query('SELECT user_id FROM platform_super_admin_grants WHERE user_id=:actor' . $lock,
            ['actor' => $actor])->fetchColumn() === false) { throw new DomainException('Current full-panel administrator access is required.', 403); }
    }

    /** @return array<mixed> */
    private function row(int $alertId, string $lock = ''): array
    {
        if ($alertId < 1) { throw new DomainException('Recorded alert not found.', 404); }
        $row = $this->query(self::ROWS . ' WHERE oa.id=:id' . $lock, ['id' => $alertId])->fetch(PDO::FETCH_ASSOC);
        if ($row === false) { throw new DomainException('Recorded alert not found.', 404); }
        return $row;
    }

    private function changed(PDOStatement $statement): void
    {
        if ($statement->rowCount() !== 1) { throw new OperatorAlertConflict('The recorded alert decision could not be confirmed.'); }
    }

    /** @param array<string,int|string|null> $params */
    private function query(string $sql, array $params): PDOStatement
    {
        $query = $this->app->db()->prepare($sql);
        foreach ($params as $name => $value) { $query->bindValue($name, $value, $value === null ? PDO::PARAM_NULL : (is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR)); }
        $query->execute();
        return $query;
    }
}
