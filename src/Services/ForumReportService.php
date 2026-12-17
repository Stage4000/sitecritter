<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;

final class ForumReportService
{
    private const THREAD_SCOPE = ' INNER JOIN forum_categories c ON c.website_id = w.id
        INNER JOIN forum_threads t ON t.category_id = c.id';
    private const REPORT_SCOPE = self::THREAD_SCOPE . ' INNER JOIN forum_thread_reports r ON r.thread_id = t.id';
    private const CURRENT_DECISION = ' LEFT JOIN forum_report_decisions d ON d.report_id = r.id AND d.revision = (
        SELECT MAX(prior_decision.revision) FROM forum_report_decisions prior_decision WHERE prior_decision.report_id = r.id
    )';
    private const ACTOR_SCOPE = " AND EXISTS (
        SELECT 1 FROM users u INNER JOIN user_roles ur ON ur.user_id = u.id
        INNER JOIN roles actor_role ON actor_role.id = ur.role_id
        WHERE u.id = :operator AND u.customer_id = s.customer_id AND u.is_active = 1 AND actor_role.name = 'customer'
          AND NOT EXISTS (SELECT 1 FROM user_roles ar INNER JOIN roles admin_role ON admin_role.id = ar.role_id
                          WHERE ar.user_id = u.id AND admin_role.name = 'admin')
    )";
    private const PAGE_SIZE = 25;

    public function __construct(private readonly Application $app)
    {
    }

    /** @return array<string, mixed> */
    public function queue(int $customerId, int $serviceId, bool $resolved, ?int $before, ?ForumReportSearch $search = null, ?int $categoryId = null, bool $oldestFirst = false): array
    {
        $context = $this->app->forumCategories()->workspace($customerId, $serviceId, $categoryId);
        $search ??= ForumReportSearch::fromInput();
        $params = ['service' => $serviceId, 'customer' => $customerId, 'resolved' => (int) $resolved];
        if ($search->reportId !== null) {
            $before = null;
        }
        $cursor = '';
        if ($before !== null) {
            $cursor = $oldestFirst ? ' AND r.id > :before' : ' AND r.id < :before';
            $params['before'] = $before;
        }
        $matching = '';
        if ($search->reportId !== null) {
            $matching = ' AND r.id = :exact_report';
            $params['exact_report'] = $search->reportId;
        } elseif ($search->term !== '') {
            $matching = " AND (t.title LIKE :title_search ESCAPE '!' OR r.reason LIKE :reason_search ESCAPE '!')";
            $params['title_search'] = $search->pattern();
            $params['reason_search'] = $search->pattern();
        }
        $categoryScope = '';
        if ($categoryId !== null) {
            $categoryScope = ' AND c.id = :category';
            $params['category'] = $categoryId;
        }
        $reports = $search->error !== '' ? [] : $this->query(
            'SELECT r.id, r.reason, r.created_at, d.created_at AS current_decision_at, t.title AS thread_title'
            . ForumWorkspaceRules::SITE_JOINS . self::REPORT_SCOPE . self::CURRENT_DECISION
            . ' WHERE ' . ForumWorkspaceRules::SITE_SCOPE . ' AND COALESCE(d.is_resolved, 0) = :resolved'
            . $categoryScope . $matching . $cursor . ($oldestFirst ? ' ORDER BY r.id ASC' : ' ORDER BY r.id DESC')
            . ' LIMIT ' . (self::PAGE_SIZE + 1),
            $params
        )->fetchAll(PDO::FETCH_ASSOC);
        $next = count($reports) > self::PAGE_SIZE ? (int) $reports[self::PAGE_SIZE - 1]['id'] : null;

        return [
            'service' => $context['service'], 'website' => $context['website'], 'canEdit' => true,
            'reports' => array_slice($reports, 0, self::PAGE_SIZE), 'resolved' => $resolved, 'before' => $before, 'nextBefore' => $next,
            'reportSearch' => $search, 'reportCategory' => $context['category'], 'oldestFirst' => $oldestFirst,
        ];
    }

    /** @return array<string, mixed> */
    public function report(int $customerId, int $serviceId, int $reportId, ?int $before = null): array
    {
        $params = ['service' => $serviceId, 'customer' => $customerId, 'report' => $reportId];
        $scope = ForumWorkspaceRules::SITE_JOINS . self::REPORT_SCOPE . self::CURRENT_DECISION;
        $where = ' WHERE ' . ForumWorkspaceRules::SITE_SCOPE . ' AND r.id = :report';
        $report = $this->query(
            'SELECT r.id, r.reason, r.created_at, r.thread_revision AS reported_revision, w.name AS website_name, w.id AS website_id,
                 t.id AS thread_id, t.title AS thread_title, t.revision AS thread_revision, c.revision AS category_revision,
                 COALESCE(d.is_resolved, 0) AS is_resolved, COALESCE(d.revision, 0) AS revision'
            . $scope . $where,
            $params
        )->fetch(PDO::FETCH_ASSOC);
        if (!$report) {
            throw new DomainException('Forum report unavailable.');
        }

        $reportedOpeningVersion = null;
        $reportedRevision = CustomerSupportGrants::id($report['reported_revision'] ?? null);
        $threadRevision = CustomerSupportGrants::id($report['thread_revision'] ?? null);
        if ($reportedRevision !== null && $threadRevision !== null && $reportedRevision < $threadRevision) {
            try {
                $version = (new ForumThreadHistory($this->app))->find([
                    'website_id'=>$report['website_id'], 'customer_id'=>$customerId,
                    'service_id'=>$serviceId, 'thread_id'=>$report['thread_id'],
                ], $reportedRevision);
                if ($version !== null) { $reportedOpeningVersion = $reportedRevision; }
            } catch (RuntimeException) {
                // The report remains readable even when its historical evidence cannot be verified.
            }
        }

        if ($before !== null) {
            $where .= ' AND history.revision < :before';
            $params['before'] = $before;
        }
        $decisions = $this->query(
            'SELECT history.revision, history.is_resolved, history.reason, history.created_at'
            . ForumWorkspaceRules::SITE_JOINS . self::REPORT_SCOPE
            . ' INNER JOIN forum_report_decisions history ON history.report_id = r.id' . $where
            . ' ORDER BY history.revision DESC LIMIT ' . (self::PAGE_SIZE + 1),
            $params
        )->fetchAll(PDO::FETCH_ASSOC);
        $next = count($decisions) > self::PAGE_SIZE ? (int) $decisions[self::PAGE_SIZE - 1]['revision'] : null;

        return [
            'service' => ['id' => $serviceId], 'website' => ['name' => $report['website_name']], 'canEdit' => true,
            'report' => $report, 'decisions' => array_slice($decisions, 0, self::PAGE_SIZE), 'before' => $before, 'nextBefore' => $next,
            'reportedOpeningVersion' => $reportedOpeningVersion,
        ];
    }

    public function flag(int $customerId, int $serviceId, int $operator, int $threadId, int $threadRevision, int $categoryRevision, mixed $reason, mixed $key): int
    {
        if (!is_string($key) || preg_match('/^[a-f0-9]{32}$/D', $key) !== 1) {
            throw new ForumReportConflict(ForumReportConflictReason::StaleCreateForm);
        }
        $description = ForumWorkspaceRules::text($reason, 500, 'Describe the issue in 500 characters or fewer.', true);
        $params = [
            'service' => $serviceId, 'customer' => $customerId, 'operator' => $operator, 'actor' => $operator,
            'thread' => $threadId, 'thread_revision' => $threadRevision, 'category_revision' => $categoryRevision,
            'reason' => $description, 'create_key' => $key,
        ];
        $this->write(
            'INSERT INTO forum_thread_reports (thread_id, thread_revision, create_key, reason, actor_user_id)
             SELECT t.id, t.revision, :create_key, :reason, :actor'
            . ForumWorkspaceRules::SITE_JOINS . self::THREAD_SCOPE . ' WHERE ' . ForumWorkspaceRules::SITE_SCOPE
            . ' AND t.id = :thread AND t.revision = :thread_revision AND c.revision = :category_revision' . self::ACTOR_SCOPE,
            $params
        );

        return (int) $this->app->db()->pdo()->lastInsertId();
    }

    public function decide(int $customerId, int $serviceId, int $operator, int $reportId, int $revision, int $threadRevision, int $categoryRevision, bool $resolved, mixed $reason): void
    {
        if ($revision < 0 || $revision >= 4294967295) {
            throw new ForumReportConflict(ForumReportConflictReason::StaleReportForm);
        }
        $description = ForumWorkspaceRules::text($reason, 500, 'Enter a decision reason of 500 characters or fewer.', true);
        $params = [
            'service' => $serviceId, 'customer' => $customerId, 'operator' => $operator, 'actor' => $operator,
            'report' => $reportId, 'revision' => $revision, 'thread_revision' => $threadRevision, 'category_revision' => $categoryRevision,
            'reason' => $description, 'next_state' => (int) $resolved, 'prior_state' => (int) !$resolved,
        ];
        // Each revision is appended once. The unique key prevents two concurrent decisions from winning the same revision.
        $this->write(
            'INSERT INTO forum_report_decisions (report_id, revision, is_resolved, reason, actor_user_id)
             SELECT r.id, COALESCE(d.revision, 0) + 1, :next_state, :reason, :actor'
            . ForumWorkspaceRules::SITE_JOINS . self::REPORT_SCOPE . self::CURRENT_DECISION
            . ' WHERE ' . ForumWorkspaceRules::SITE_SCOPE . ' AND r.id = :report AND COALESCE(d.revision, 0) = :revision
                AND COALESCE(d.is_resolved, 0) = :prior_state AND t.revision = :thread_revision AND c.revision = :category_revision'
            . self::ACTOR_SCOPE,
            $params
        );
    }

    /** @param array<string, int|string> $params */
    private function write(string $sql, array $params): void
    {
        try {
            if ($this->query($sql, $params)->rowCount() !== 1) {
                throw new ForumReportConflict(ForumReportConflictReason::ConcurrentChange);
            }
        } catch (PDOException $error) {
            $code = (int) ($error->errorInfo[1] ?? 0);
            if ($code === 1062 || ($code === 19 && str_contains($error->getMessage(), 'UNIQUE constraint failed'))) {
                throw new ForumReportConflict(ForumReportConflictReason::ConcurrentChange);
            }
            throw $error;
        }
    }

    /** @param array<string, int|string> $params */
    private function query(string $sql, array $params): PDOStatement
    {
        $statement = $this->app->db()->prepare($sql);
        foreach ($params as $key => $value) {
            $statement->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $statement->execute();

        return $statement;
    }
}
