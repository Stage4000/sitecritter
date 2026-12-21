<?php
declare(strict_types=1);

namespace App\Services;

use App\Application;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use PDO;
use RuntimeException;

/** Bounded private records; does not load release payloads, create reviews or run jobs. */
final class BlogApprovalInbox
{
    public const PAGE_SIZE = 50;

    // Share the exact approval state with the dashboard. A scheduled record
    // can need review after a draft, publication plan or release head changes.
    public const INBOX_JOINS = ' FROM website_blog_scheduled_releases s INNER JOIN website_articles a ON a.id=s.article_id
            INNER JOIN website_article_revisions r ON r.article_id=a.id AND r.revision=a.revision
            INNER JOIN websites ow ON ow.id=a.website_id INNER JOIN services os ON os.id=ow.service_id
            INNER JOIN plans op ON op.id=os.plan_id
            LEFT JOIN website_blog_publication_plans p ON p.article_id=a.id
            LEFT JOIN website_blog_release_heads h ON h.website_id=a.website_id';
    public const INBOX_STATE = "CASE WHEN s.status='selected' THEN 'selected'
            WHEN p.article_id IS NULL OR p.cancelled=1 THEN 'cancelled'
            WHEN s.status='needs_review' OR a.revision<>s.article_revision OR p.article_revision<>s.article_revision
                OR p.plan_version<>s.plan_version OR p.planned_at_utc<>s.planned_at_utc
                OR COALESCE(h.generation,0)<>s.expected_generation THEN 'needs_review' ELSE 'pending' END";

    public function __construct(private readonly Application $app) {}

    /** @return array<mixed> */
    public function overview(int $customer, int $service, BlogApprovalQuery $query, DateTimeImmutable $now): array
    {
        $site = $this->owned($customer, $service);
        $mysql = $this->app->db()->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $title = "JSON_EXTRACT(r.content_json, '$.title')";
        $topic = "JSON_EXTRACT(r.content_json, '$.category')";
        $titleType = $mysql ? 'JSON_TYPE(' . $title . ')' : "JSON_TYPE(r.content_json, '$.title')";
        $topicType = $mysql ? 'JSON_TYPE(' . $topic . ')' : "JSON_TYPE(r.content_json, '$.category')";
        if ($mysql) { $title = 'JSON_UNQUOTE(' . $title . ')'; $topic = 'JSON_UNQUOTE(' . $topic . ')'; }
        $join = self::INBOX_JOINS;
        $where = "a.website_id=:site AND s.website_id=:recordSite AND s.service_id=:service AND s.customer_id=:customer
            AND os.id=:ownerService AND os.customer_id=:ownerCustomer AND os.service_type='website_hosting'
            AND ow.builder_enrolled=1 AND op.builder_enabled<>0";
        $parameters = ['site'=>(int)$site['id'],'recordSite'=>(int)$site['id'],'service'=>$service,'customer'=>$customer,'ownerService'=>$service,'ownerCustomer'=>$customer];
        if ($query->title !== '') {
            $where .= " AND $title LIKE :title ESCAPE '!'";
            $parameters['title'] = '%' . strtr($query->title, ['!'=>'!!','%'=>'!%','_'=>'!_']) . '%';
        }
        if ($query->topic !== null) {
            $where .= " AND HEX($topic)=:topic";
            $parameters['topic'] = strtoupper(bin2hex($query->topic));
        }
        $state = self::INBOX_STATE;
        $counts = ['pending'=>0,'needs_review'=>0,'cancelled'=>0,'selected'=>0];
        $dueCount = 0;
        $cutoff = $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        foreach ($this->rows('SELECT ' . $state . " AS inbox_state,COUNT(*) AS total,
            SUM(CASE WHEN s.status IN ('scheduled','needs_review','selected') THEN 0 ELSE 1 END) AS invalid,
            SUM(CASE WHEN s.planned_at_utc<=:countCutoff THEN 1 ELSE 0 END) AS reached"
            . $join . ' WHERE ' . $where . ' GROUP BY inbox_state', $parameters + ['countCutoff'=>$cutoff]) as $row) {
            if ((int)$row['invalid'] !== 0) throw new RuntimeException('Stored approval status is invalid.');
            $counts[$row['inbox_state']] = (int)$row['total'];
            if ($row['inbox_state'] === 'pending') { $dueCount = (int)$row['reached']; }
        }
        $total = match ($query->state) {
            'all' => array_sum($counts),
            'due' => $dueCount,
            default => $counts[$query->state],
        };
        if ($query->state === 'due') {
            $where .= " AND ($state)='pending' AND s.planned_at_utc<=:dueCutoff";
            $parameters['dueCutoff'] = $cutoff;
        } elseif ($query->state !== 'all') {
            $where .= ' AND (' . $state . ')=:state';
            $parameters['state'] = $query->state;
        }
        if ($query->after !== null) {
            [$afterUtc,$afterArticle] = BlogApprovalQuery::decodeCursor($query->after);
            $where .= ' AND (s.planned_at_utc>:afterUtc OR (s.planned_at_utc=:equalUtc AND a.id>:afterArticle))';
            $parameters += ['afterUtc'=>$afterUtc,'equalUtc'=>$afterUtc,'afterArticle'=>$afterArticle];
        }
        $records = $this->rows('SELECT a.id,a.revision AS current_revision,' . $title . ' AS title,' . $topic . ' AS topic,'
            . $titleType . ' AS title_type,' . $topicType . ' AS topic_type,' . $state . ' AS inbox_state,
            s.article_revision,s.plan_version,s.expected_generation,s.planned_at_utc,s.status,s.resolved_at_utc,
            p.article_revision AS planned_revision,p.plan_version AS current_plan_version,p.planned_at_utc AS current_plan_utc,
            p.cancelled,p.local_time,p.timezone,COALESCE(h.generation,0) AS current_generation'
            . $join . ' WHERE ' . $where . ' ORDER BY s.planned_at_utc,a.id LIMIT 51', $parameters);
        $more = count($records) > self::PAGE_SIZE;
        $records = array_slice($records,0,self::PAGE_SIZE);
        $entries = [];
        foreach ($records as $row) {
            $expectedType = $mysql ? 'STRING' : 'text';
            foreach (['title'=>200,'topic'=>80] as $field=>$limit) {
                if ($row[$field . '_type'] !== $expectedType || !is_string($row[$field]) || strlen($row[$field])>$limit
                    || preg_match('//u',$row[$field])!==1) throw new RuntimeException('Stored approval labels are invalid.');
            }
            if (trim($row['title']) === '') throw new RuntimeException('Stored approval title is empty.');
            $utc = $this->instant((string)$row['planned_at_utc']);
            $resolved = $row['resolved_at_utc'] === null ? null : $this->instant((string)$row['resolved_at_utc'])->format('Y-m-d\TH:i:s\Z');
            $matchingPlan = $row['current_plan_version'] !== null && (int)$row['current_plan_version']===(int)$row['plan_version']
                && $row['current_plan_utc']===$row['planned_at_utc'];
            $reasons = [];
            if ($row['inbox_state']==='cancelled') $reasons[]='The private time plan is cancelled or unavailable.';
            if ($row['inbox_state']==='needs_review') {
                if ($row['status']==='needs_review') $reasons[]='This approval was held for a fresh review.';
                if ((int)$row['current_revision']!==(int)$row['article_revision']) $reasons[]='A newer draft version is saved.';
                if (!$matchingPlan || (int)$row['planned_revision']!==(int)$row['article_revision']) $reasons[]='The saved time plan no longer matches this approval.';
                if ((int)$row['current_generation']!==(int)$row['expected_generation']) $reasons[]='Another Blog release was selected after this approval.';
            }
            $entries[] = ['id'=>(int)$row['id'],'title'=>$row['title'],'topic'=>$row['topic'],'state'=>$row['inbox_state'],
                'articleRevision'=>(int)$row['article_revision'],'currentRevision'=>(int)$row['current_revision'],
                'planVersion'=>(int)$row['plan_version'],'utc'=>$utc->format('Y-m-d\TH:i:s\Z'),
                'localTime'=>$matchingPlan ? $row['local_time'] : null,'timezone'=>$matchingPlan ? $row['timezone'] : null,
                'resolved'=>$resolved,'due'=>$row['inbox_state']==='pending' && $utc <= $now,'reasons'=>$reasons];
        }
        $last = $records === [] ? null : $records[count($records)-1];
        if ((int)$this->owned($customer,$service)['id'] !== (int)$site['id']) throw new DomainException('Website changed.');
        return ['canEdit'=>true,'service'=>['id'=>$service,'name'=>$site['service_name']],
            'website'=>['id'=>(int)$site['id'],'name'=>$site['name']],'counts'=>$counts,'dueCount'=>$dueCount,'total'=>$total,'entries'=>$entries,
            'nextAfter'=>$more && $last!==null ? BlogApprovalQuery::cursor((string)$last['planned_at_utc'],(int)$last['id']) : null];
    }

    /** @return array<mixed> */
    private function owned(int $customer, int $service): array
    {
        $site = $this->rows('SELECT w.id,w.name,w.builder_enrolled,s.name AS service_name,s.service_type,p.builder_enabled
            FROM services s INNER JOIN websites w ON w.service_id=s.id INNER JOIN plans p ON p.id=s.plan_id
            WHERE s.id=:service AND s.customer_id=:customer', ['service'=>$service,'customer'=>$customer])[0] ?? null;
        if ($site === null || !BuilderEnrollmentPolicy::allows(['service_type'=>$site['service_type'],
            'builder_enabled'=>$site['builder_enabled'],'website'=>['builder_enrolled'=>$site['builder_enrolled']]])) {
            throw new DomainException('Recorded approvals unavailable.');
        }
        return $site;
    }

    private function instant(string $value): DateTimeImmutable
    {
        $instant = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$value,new DateTimeZone('UTC'));
        if ($instant===false || $instant->format('Y-m-d H:i:s')!==$value) throw new RuntimeException('Stored approval instant is invalid.');
        return $instant;
    }

    /** @param array<mixed> $parameters
     * @return list<array<mixed>> */
    private function rows(string $sql, array $parameters): array
    {
        $statement = $this->app->db()->pdo()->prepare($sql);
        $statement->execute($parameters);
        return array_values($statement->fetchAll(PDO::FETCH_ASSOC));
    }
}
