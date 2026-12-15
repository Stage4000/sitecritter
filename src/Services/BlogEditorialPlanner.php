<?php
declare(strict_types=1);

namespace App\Services;

use App\Application;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use PDO;
use RuntimeException;

/** Private editorial data only. No candidate creation, release selection or provider action. */
final class BlogEditorialPlanner
{
    public const PAGE_SIZE = 100;
    public const BATCH_LIMIT = 20;
    public const CALENDAR_LIMIT = 1000;

    public function __construct(private readonly Application $app) {}

    /**
     * @return array<mixed> */
    public function overview(int $customer, int $service, BlogPlannerQuery $query, DateTimeImmutable $now): array
    {
        return $this->overviewData($customer, $service, $query, $now, self::PAGE_SIZE);
    }

    /** The complete filtered month, never just the current navigation page.
     * @return array<mixed> */
    public function calendar(int $customer, int $service, BlogPlannerQuery $query, DateTimeImmutable $now): array
    {
        $month = BlogPlannerQuery::fromInput(['month'=>$query->month, 'timezone'=>$query->timezone,
            'view'=>$query->view, 'q'=>$query->title, 'topic'=>$query->topic,
            'cancelled'=>$query->includeCancelled ? '1' : null, 'day'=>$query->day, 'timing'=>$query->timing], $now);
        $data = $this->overviewData($customer, $service, $month, $now, self::CALENDAR_LIMIT);
        $fresh = $this->owned($customer, $service);
        if ((int)$fresh['id'] !== (int)$data['website']['id']) throw new DomainException('Planner unavailable.');
        $range = $month->utcRange();
        [$timingWhere, $timingParameters] = self::timingCondition($month, $now);
        // An inner-joined display can omit damaged revisions. A complete file
        // must refuse such a month rather than silently present a partial export.
        $missing = $this->rows('SELECT COUNT(*) AS missing FROM website_blog_publication_plans p
            INNER JOIN website_articles a ON a.id=p.article_id
            WHERE a.website_id=:site AND p.planned_at_utc>=:start AND p.planned_at_utc<:end'
            . ($month->includeCancelled ? '' : ' AND p.cancelled=0') . $timingWhere
            . ' AND (NOT EXISTS (SELECT 1 FROM website_article_revisions r WHERE r.article_id=a.id AND r.revision=a.revision)
                OR NOT EXISTS (SELECT 1 FROM website_article_revisions v WHERE v.article_id=a.id AND v.revision=p.article_revision))',
            ['site'=>(int)$fresh['id'], 'start'=>$range['start'], 'end'=>$range['end']] + $timingParameters)[0]['missing'];
        if ((int)$missing > 0) throw new RuntimeException('Calendar unavailable.');
        $data['calendarComplete'] = $data['nextAfter'] === null && count($data['plans']) === $data['total'];
        return $data;
    }

    /** @return array{string,array<string,string>} */
    private static function timingCondition(BlogPlannerQuery $query, DateTimeImmutable $now): array
    {
        if ($query->timing === '') {
            return ['', []];
        }
        $operator = $query->timing === 'past' ? '<=' : '>';
        return [' AND p.planned_at_utc ' . $operator . ' :timing_cutoff',
            ['timing_cutoff'=>$now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s')]];
    }

    /** @return array<mixed> */
    private function overviewData(int $customer, int $service, BlogPlannerQuery $query, DateTimeImmutable $now, int $limit): array
    {
        $site = $this->owned($customer, $service);
        [$filters, $parameters] = $this->filters($query);
        $parameters['site'] = (int)$site['id'];
        $range = $query->utcRange();
        $parameters['start'] = $range['start'];
        $parameters['end'] = $range['end'];
        [$timingWhere, $timingParameters] = self::timingCondition($query, $now);
        $parameters += $timingParameters;
        $where = 'a.website_id=:site AND p.planned_at_utc>=:start AND p.planned_at_utc<:end'
            . ($query->includeCancelled ? '' : ' AND p.cancelled=0') . $filters . $timingWhere;
        $join = ' FROM website_blog_publication_plans p INNER JOIN website_articles a ON a.id=p.article_id
            INNER JOIN website_article_revisions r ON r.article_id=a.id AND r.revision=a.revision';
        $count = $this->rows('SELECT COUNT(*) AS total' . $join . ' WHERE ' . $where, $parameters)[0]['total'];
        if ($query->after !== null) {
            [$cursorUtc, $cursorId] = BlogPlannerQuery::decodeCursor($query->after);
            $where .= ' AND (p.planned_at_utc>:afterUtc OR (p.planned_at_utc=:equalUtc AND a.id>:afterId))';
            $parameters += ['afterUtc'=>$cursorUtc, 'equalUtc'=>$cursorUtc, 'afterId'=>$cursorId];
        }
        $rows = $this->rows('SELECT a.id,a.revision AS current_revision,' . $this->metadataSql() . ',
            p.article_revision,p.plan_version,p.local_time,p.timezone,p.planned_at_utc,p.cancelled,
            s.approval_id,s.status AS approval_status,s.plan_version AS approved_plan_version,s.planned_at_utc AS approved_utc'
            . $join . ' LEFT JOIN website_blog_scheduled_releases s ON s.article_id=a.id AND s.website_id=a.website_id
            WHERE ' . $where . ' ORDER BY p.planned_at_utc,a.id LIMIT ' . ($limit + 1), $parameters);
        $more = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);
        $plans = [];
        $zone = new DateTimeZone($query->timezone);
        foreach ($rows as $row) {
            $metadata = $this->metadata($row);
            $instant = $this->instant((string)$row['planned_at_utc']);
            $current = (int)$row['current_revision'] === (int)$row['article_revision'];
            $cancelled = (bool)$row['cancelled'];
            $sameApproval = (int)$row['approved_plan_version'] === (int)$row['plan_version'] && $row['approved_utc'] === $row['planned_at_utc'];
            $selected = $row['approval_status'] === 'selected' && $sameApproval;
            $plans[] = $metadata + ['id'=>(int)$row['id'], 'currentRevision'=>(int)$row['current_revision'],
                'articleRevision'=>(int)$row['article_revision'], 'planVersion'=>(int)$row['plan_version'],
                'localTime'=>(string)$row['local_time'], 'timezone'=>(string)$row['timezone'],
                'utc'=>$instant->format('Y-m-d\TH:i:s\Z'), 'displayDate'=>$instant->setTimezone($zone)->format('Y-m-d'),
                'displayTime'=>$instant->setTimezone($zone)->format('H:i'), 'cancelled'=>$cancelled, 'stale'=>!$current,
                'past'=>$instant <= $now, 'movable'=>!$cancelled && $current && $instant > $now && !$selected, 'selectedApproval'=>$selected,
                'approvalNeedsReview'=>$row['approval_status'] === 'needs_review' || ($row['approval_status'] === 'scheduled' && !$sameApproval),
                'recordedApproval'=>$row['approval_status'] === 'scheduled',
                'approvalMatches'=>$row['approval_status'] === 'scheduled'
                    && (int)$row['approved_plan_version'] === (int)$row['plan_version'] && $row['approved_utc'] === $row['planned_at_utc']];
        }
        [$draftFilters, $draftParameters] = $this->filters($query);
        $draftParameters['site'] = (int)$site['id'];
        if ($query->draftBefore !== null) {
            $draftFilters .= ' AND a.id<:draftBefore';
            $draftParameters['draftBefore'] = $query->draftBefore;
        }
        $drafts = $this->rows('SELECT a.id,a.revision AS current_revision,' . $this->metadataSql() . '
            FROM website_articles a INNER JOIN website_article_revisions r ON r.article_id=a.id AND r.revision=a.revision
            LEFT JOIN website_blog_publication_plans p ON p.article_id=a.id
            WHERE a.website_id=:site AND (p.article_id IS NULL OR p.cancelled=1)' . $draftFilters . ' ORDER BY a.id DESC LIMIT 26', $draftParameters);
        $draftMore = count($drafts) > 25;
        $drafts = array_slice($drafts, 0, 25);
        $choices = [];
        foreach ($drafts as $draft) $choices[] = $this->metadata($draft) + ['id'=>(int)$draft['id'], 'revision'=>(int)$draft['current_revision']];
        $last = $rows === [] ? null : $rows[count($rows)-1];
        return ['canEdit'=>true, 'service'=>['id'=>$service, 'name'=>$site['service_name']], 'website'=>['id'=>(int)$site['id'], 'name'=>$site['name']],
            'plans'=>$plans, 'total'=>(int)$count, 'nextAfter'=>$more && $last !== null
                ? BlogPlannerQuery::cursor((string)$last['planned_at_utc'], (int)$last['id']) : null,
            'drafts'=>$choices, 'nextDraftBefore'=>$draftMore ? $choices[count($choices)-1]['id'] : null];
    }

    /** @param array<mixed> $raw
     * @return list<int> */
    public static function selection(array $raw): array
    {
        if ($raw === [] || count($raw) > self::BATCH_LIMIT) throw new DomainException('Choose between 1 and 20 saved plans to move.');
        $ids = [];
        foreach ($raw as $value) {
            $id = PlatformSuperAdmin::id($value);
            if ($id === null || in_array($id, $ids, true)) throw new DomainException('Choose each saved plan once.');
            $ids[] = $id;
        }
        sort($ids, SORT_NUMERIC);
        return $ids;
    }

    public static function shiftDays(mixed $value): int
    {
        if ((!is_string($value) && !is_int($value)) || preg_match('/\A-?[1-9][0-9]{0,2}\z/D', (string)$value) !== 1
            || abs((int)$value) > 365) throw new DomainException('Choose a nonzero move of at most 365 calendar days.');
        return (int)$value;
    }

    /** @param list<int> $ids
     * @return array<mixed> */
    public function reviewShift(int $customer, int $service, array $ids, int $days, DateTimeImmutable $now): array
    {
        $ids = self::selection($ids);
        $days = self::shiftDays($days);
        $site = $this->owned($customer, $service);
        return $this->proposal($site, $this->selectedPlans((int)$site['id'], $ids, false), $days, $now);
    }

    /** @param list<int> $ids
     * @param (callable():void)|null $authorize
     * @return array{moved:int,held:int} */
    public function confirmShift(int $customer, int $service, int $actor, int $website, array $ids, int $days,
        string $expectedHash, ?DateTimeImmutable $clock = null, ?callable $authorize = null): array
    {
        $ids = self::selection($ids);
        $days = self::shiftDays($days);
        if (preg_match('/\A[a-f0-9]{64}\z/D', $expectedHash) !== 1) throw new DomainException('Review the selected plans again before moving them.');
        return BlogTransaction::run($this->app->db()->pdo(), $actor, $customer, function () use ($customer, $service, $actor,
            $website, $ids, $days, $expectedHash, $clock, $authorize): array {
            if ($authorize !== null) $authorize();
            $site = $this->owned($customer, $service, true);
            if ((int)$site['id'] !== $website) throw new DomainException('This review belongs to another website.');
            $rows = $this->selectedPlans($website, $ids, true);
            $now = $clock ?? new DateTimeImmutable('now', new DateTimeZone('UTC'));
            try {
                $review = $this->proposal($site, $rows, $days, $now);
            } catch (DomainException) {
                throw BlogConflict::forPlannerMove(BlogPlannerMoveConflictReason::DraftOrTimeChanged);
            }
            // The proposal has already validated its stored fields; compare its exact digest.
            if (!hash_equals($review['hash'], $expectedHash)) {
                throw BlogConflict::forPlannerMove(BlogPlannerMoveConflictReason::SelectionChanged);
            }
            $held = 0;
            foreach ($review['changes'] as $change) {
                $parameters = ['local'=>$change['newLocal'], 'utc'=>str_replace('T', ' ', substr($change['newUtc'], 0, -1)),
                    'newVersion'=>$change['planVersion'] + 1, 'article'=>$change['id'], 'oldVersion'=>$change['planVersion']];
                $updated = $this->execute('UPDATE website_blog_publication_plans SET local_time=:local,planned_at_utc=:utc,
                    plan_version=:newVersion WHERE article_id=:article AND plan_version=:oldVersion AND cancelled=0', $parameters);
                if ($updated !== 1) throw BlogConflict::forPlannerMove(BlogPlannerMoveConflictReason::PlanChanged);
                if ($change['approvalId'] !== null) {
                    $held += $this->execute("UPDATE website_blog_scheduled_releases SET status='needs_review',resolved_at_utc=:now
                        WHERE website_id=:site AND article_id=:article AND approval_id=:approval AND status='scheduled'",
                        ['now'=>$now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'), 'site'=>$website,
                            'article'=>$change['id'], 'approval'=>$change['approvalId']]);
                }
                $this->app->audit()->log($actor, 'blog.publication_plan_saved', 'website_article', $change['id'],
                    ['article_revision'=>$change['articleRevision'], 'plan_version'=>$change['planVersion']+1,
                        'local_time'=>$change['newLocal'], 'timezone'=>$change['timezone'], 'planned_at_utc'=>$change['newUtc'],
                        'previous_local_time'=>$change['oldLocal'], 'previous_utc'=>$change['oldUtc'], 'batch_review'=>$expectedHash]);
            }
            $this->app->audit()->log($actor, 'blog.publication_plans_shifted', 'website', $website,
                ['article_ids'=>$ids, 'calendar_days'=>$days, 'review'=>$expectedHash, 'approvals_held'=>$held]);
            return ['moved'=>count($review['changes']), 'held'=>$held];
        }, withPlan: true, withSchedule: true);
    }

    /** @param array<mixed> $site
     * @param list<array<mixed>> $rows
     * @return array{
     *     website:int, days:int, hash:string,
     *     changes:list<array{
     *         id:int,title:string,articleRevision:int,planVersion:int,timezone:string,
     *         oldLocal:string,oldUtc:string,newLocal:string,newUtc:string,approvalId:?string,
     *         approvalStatus:mixed,approvedPlanVersion:mixed,approvedUtc:mixed
     *     }>
     * }
     */
    private function proposal(array $site, array $rows, int $days, DateTimeImmutable $now): array
    {
        $changes = [];
        foreach ($rows as $row) {
            $title = $this->metadata($row)['title'];
            if ((bool)$row['cancelled'] || (int)$row['article_revision'] !== (int)$row['current_revision']
                || (int)$row['plan_version'] < 1 || (int)$row['plan_version'] >= PHP_INT_MAX - 1
                || $this->instant((string)$row['planned_at_utc']) <= $now
                || ($row['approval_status'] === 'selected' && (int)$row['approved_plan_version'] === (int)$row['plan_version']
                    && $row['approved_utc'] === $row['planned_at_utc'])) {
                throw new DomainException('A selected plan was cancelled, changed, or has already passed. Review the selected plans individually before moving them.');
            }
            $wall = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', (string)$row['local_time'], new DateTimeZone('UTC'));
            if ($wall === false || $wall->format('Y-m-d\TH:i') !== $row['local_time']) throw new RuntimeException('Stored planned time is invalid.');
            $newLocal = $wall->modify(($days > 0 ? '+' : '') . $days . ' days')->format('Y-m-d\TH:i');
            $check = (new BlogPublicationTimePreview())->check($newLocal, (string)$row['timezone'], $now);
            $utc = $check['instants'][0]['utc'] ?? null;
            if ($check['status'] !== 'unique' || $check['relativeToNow'] !== 'future' || $utc === null) {
                throw new DomainException('A selected plan would move into a repeated, missing or past local time. Nothing can move until you choose another day offset or review each plan individually.');
            }
            $approvalId = self::scheduledApprovalId($row['approval_status'] ?? null, $row['approval_id'] ?? null);
            $changes[] = ['id'=>(int)$row['id'], 'title'=>$title, 'articleRevision'=>(int)$row['article_revision'],
                'planVersion'=>(int)$row['plan_version'], 'timezone'=>(string)$row['timezone'], 'oldLocal'=>(string)$row['local_time'],
                'oldUtc'=>$this->instant((string)$row['planned_at_utc'])->format('Y-m-d\TH:i:s\Z'),
                'newLocal'=>$newLocal, 'newUtc'=>$utc,
                'approvalId'=>$approvalId,
                'approvalStatus'=>$row['approval_status'], 'approvedPlanVersion'=>$row['approved_plan_version'],
                'approvedUtc'=>$row['approved_utc']];
        }
        $hash = hash('sha256', json_encode(['website'=>(int)$site['id'], 'days'=>$days, 'changes'=>$changes], JSON_THROW_ON_ERROR));
        return ['website'=>(int)$site['id'], 'days'=>$days, 'changes'=>$changes, 'hash'=>$hash];
    }

    private static function scheduledApprovalId(mixed $status, mixed $id): ?string
    {
        if ($status !== 'scheduled') {
            return null;
        }
        if (!is_string($id) || $id === '') {
            throw new RuntimeException('The saved approval could not be identified. No plans were moved.');
        }
        return $id;
    }

    /** @param list<int> $ids
     * @return list<array<mixed>> */
    private function selectedPlans(int $website, array $ids, bool $lock): array
    {
        $parameters = ['site'=>$website];
        $placeholders = [];
        foreach ($ids as $n=>$id) { $placeholders[] = ':id' . $n; $parameters['id' . $n] = $id; }
        $rows = $this->rows('SELECT a.id,a.revision AS current_revision,' . $this->metadataSql() . ',
            p.article_revision,p.plan_version,p.local_time,p.timezone,p.planned_at_utc,p.cancelled,
            s.approval_id,s.status AS approval_status,s.plan_version AS approved_plan_version,s.planned_at_utc AS approved_utc
            FROM website_articles a INNER JOIN website_article_revisions r ON r.article_id=a.id AND r.revision=a.revision
            INNER JOIN website_blog_publication_plans p ON p.article_id=a.id
            LEFT JOIN website_blog_scheduled_releases s ON s.article_id=a.id AND s.website_id=a.website_id
            WHERE a.website_id=:site AND a.id IN (' . implode(',', $placeholders) . ') ORDER BY a.id' . ($lock ? $this->lock() : ''), $parameters);
        if (count($rows) !== count($ids)) throw new DomainException('One or more selected plans are unavailable on this website.');
        return $rows;
    }

    /**
     * @return array<mixed> */
    private function owned(int $customer, int $service, bool $lock = false): array
    {
        $site = $this->rows('SELECT w.id,w.name,w.builder_enrolled,s.service_type,s.name AS service_name,p.builder_enabled
            FROM services s INNER JOIN websites w ON w.service_id=s.id INNER JOIN plans p ON p.id=s.plan_id
            WHERE s.id=:service AND s.customer_id=:customer' . ($lock ? $this->lock() : ''), ['service'=>$service, 'customer'=>$customer])[0] ?? null;
        if ($site === null || !BuilderEnrollmentPolicy::allows(['service_type'=>$site['service_type'],
            'builder_enabled'=>$site['builder_enabled'], 'website'=>['builder_enrolled'=>$site['builder_enrolled']]])) throw new DomainException('Article planner unavailable.');
        return $site;
    }

    /**
     * @return array{string,array<string,int|string>} */
    private function filters(BlogPlannerQuery $query): array
    {
        $where = '';
        $parameters = [];
        if ($query->title !== '') {
            $where .= ' AND ' . $this->jsonText('title') . " LIKE :title ESCAPE '!'";
            $parameters['title'] = '%' . strtr($query->title, ['!'=>'!!', '%'=>'!%', '_'=>'!_']) . '%';
        }
        if ($query->topic !== null) {
            $where .= ' AND HEX(' . $this->jsonText('category') . ')=:topic';
            $parameters['topic'] = strtoupper(bin2hex($query->topic));
        }
        return [$where, $parameters];
    }

    private function metadataSql(): string
    {
        $mysql = $this->app->db()->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $titleType = $mysql ? "JSON_TYPE(JSON_EXTRACT(r.content_json, '$.title'))" : "JSON_TYPE(r.content_json, '$.title')";
        $topicType = $mysql ? "JSON_TYPE(JSON_EXTRACT(r.content_json, '$.category'))" : "JSON_TYPE(r.content_json, '$.category')";
        return $this->jsonText('title') . ' AS title,' . $this->jsonText('category') . ' AS topic,'
            . $titleType . ' AS title_type,' . $topicType . ' AS topic_type';
    }

    private function jsonText(string $field): string
    {
        $expression = "JSON_EXTRACT(r.content_json, '$." . $field . "')";
        return $this->app->db()->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? 'JSON_UNQUOTE(' . $expression . ')' : $expression;
    }

    /** @param array<mixed> $row
     * @return array{title:string,topic:string} */
    private function metadata(array $row): array
    {
        $expected = $this->app->db()->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? 'STRING' : 'text';
        if ($row['title_type'] !== $expected || $row['topic_type'] !== $expected || !is_string($row['title']) || trim($row['title']) === '' || strlen($row['title']) > 200 || preg_match('//u', $row['title']) !== 1
            || !is_string($row['topic']) || strlen($row['topic']) > 80 || preg_match('//u', $row['topic']) !== 1) throw new RuntimeException('Stored article labels are invalid.');
        return ['title'=>$row['title'], 'topic'=>$row['topic']];
    }

    private function instant(string $value): DateTimeImmutable
    {
        $instant = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new DateTimeZone('UTC'));
        if ($instant === false || $instant->format('Y-m-d H:i:s') !== $value) throw new RuntimeException('Stored planned instant is invalid.');
        return $instant;
    }

    private function lock(): string
    {
        return $this->app->db()->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    }

    /** @param array<mixed> $parameters
     * @return list<array<mixed>> */
    private function rows(string $sql, array $parameters): array
    {
        $query = $this->app->db()->pdo()->prepare($sql);
        $query->execute($parameters);
        return array_values($query->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @param array<mixed> $parameters */
    private function execute(string $sql, array $parameters): int
    {
        $query = $this->app->db()->pdo()->prepare($sql);
        $query->execute($parameters);
        return $query->rowCount();
    }
}
