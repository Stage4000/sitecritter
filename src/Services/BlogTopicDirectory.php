<?php
declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use PDO;
use RuntimeException;

/** Current private draft labels, scoped to an owned enrolled website. */
final class BlogTopicDirectory
{
    public function __construct(private readonly Application $app) {}

    /** @return array<mixed> */
    public function overview(int $customer, int $service, BlogTopicQuery $query): array
    {
        $site = $this->owned($customer, $service);
        $website = (int)$site['id'];
        $category = $this->text('category');
        $join = ' FROM website_articles a INNER JOIN website_article_revisions r
            ON r.article_id=a.id AND r.revision=a.revision';
        $topicWhere = 'a.website_id=:site AND ' . $this->isText('category') . " AND $category<>''";
        $topicParameters = ['site'=>$website];
        if ($query->topicAfter !== null) {
            $topicWhere .= " AND HEX($category)>:after";
            $topicParameters['after'] = $query->topicAfter;
        }
        $topics = $this->rows("SELECT HEX($category) AS topic_hex,COUNT(*) AS draft_count" . $join
            . ' WHERE ' . $topicWhere . " GROUP BY HEX($category) ORDER BY topic_hex LIMIT 51", $topicParameters);
        $moreTopics = count($topics) > BlogTopicQuery::TOPIC_PAGE;
        $topics = array_slice($topics, 0, BlogTopicQuery::TOPIC_PAGE);
        $labels = [];
        foreach ($topics as $row) {
            try { $label = BlogTopicQuery::decodeTopicCursor($row['topic_hex']); }
            catch (DomainException $error) { throw new RuntimeException('Stored topic label is invalid.', 0, $error); }
            $labels[] = ['label'=>$label, 'count'=>(int)$row['draft_count'], 'cursor'=>(string)$row['topic_hex']];
        }
        $totals = $this->rows("SELECT COUNT(*) AS articles,
            SUM(CASE WHEN $category='' AND " . $this->isText('category') . ' THEN 1 ELSE 0 END) AS unclassified,
            COUNT(DISTINCT CASE WHEN ' . $this->isText('category') . " AND $category<>'' THEN HEX($category) END) AS topics"
            . $join . ' WHERE a.website_id=:site', ['site'=>$website])[0];
        $where = 'a.website_id=:site';
        $parameters = ['site'=>$website];
        if ($query->topic !== null || $query->unclassified) {
            $where .= " AND HEX($category)=:topic";
            $parameters['topic'] = strtoupper(bin2hex($query->topic ?? ''));
        }
        if ($query->title !== '') {
            $where .= ' AND ' . $this->text('title') . " LIKE :title ESCAPE '!'";
            $parameters['title'] = '%' . strtr($query->title, ['!'=>'!!', '%'=>'!%', '_'=>'!_']) . '%';
        }
        $matching = (int)$this->rows('SELECT COUNT(*) AS total' . $join . ' WHERE ' . $where, $parameters)[0]['total'];
        if ($query->before !== null) {
            $where .= ' AND a.id<:before';
            $parameters['before'] = $query->before;
        }
        $fields = [];
        foreach (['title','category','summary'] as $field) {
            $fields[] = $this->text($field) . ' AS ' . $field;
            $fields[] = $this->type($field) . ' AS ' . $field . '_type';
        }
        $articles = $this->rows('SELECT a.id,a.revision,a.updated_at,' . implode(',', $fields) . ',
            p.plan_version,p.article_revision AS planned_article_revision,p.cancelled,
            s.approval_id,s.status AS approval_status' . $join . '
            LEFT JOIN website_blog_publication_plans p ON p.article_id=a.id
            LEFT JOIN website_blog_scheduled_releases s ON s.article_id=a.id AND s.website_id=a.website_id
            WHERE ' . $where . ' ORDER BY a.id DESC LIMIT 26', $parameters);
        $moreArticles = count($articles) > BlogTopicQuery::ARTICLE_PAGE;
        $articles = array_slice($articles, 0, BlogTopicQuery::ARTICLE_PAGE);
        $choices = [];
        foreach ($articles as $row) {
            $expectedType = $this->mysql() ? 'STRING' : 'text';
            foreach (['title'=>200, 'category'=>80, 'summary'=>500] as $field=>$limit) {
                if ($row[$field . '_type'] !== $expectedType || !is_string($row[$field])
                    || strlen($row[$field]) > $limit || preg_match('//u', $row[$field]) !== 1) {
                    throw new RuntimeException('Stored draft labels are invalid.');
                }
            }
            if ($row['title'] === '') throw new RuntimeException('Stored draft title is empty.');
            $choices[] = ['id'=>(int)$row['id'], 'revision'=>(int)$row['revision'], 'title'=>$row['title'],
                'topic'=>$row['category'], 'summary'=>$row['summary'], 'updatedAt'=>$row['updated_at'],
                'activePlan'=>$row['plan_version'] !== null && !(bool)$row['cancelled'],
                'stalePlan'=>$row['plan_version'] !== null && (int)$row['planned_article_revision'] !== (int)$row['revision'],
                'pendingApproval'=>$row['approval_status'] === 'scheduled',
                'selectable'=>(int)$row['revision'] > 0 && (int)$row['revision'] < PHP_INT_MAX - 1];
        }
        $lastTopic = $labels === [] ? null : $labels[count($labels)-1];
        $lastArticle = $choices === [] ? null : $choices[count($choices)-1];
        return ['canEdit'=>true, 'service'=>['id'=>$service, 'name'=>$site['service_name']],
            'website'=>['id'=>$website, 'name'=>$site['name']], 'topics'=>$labels,
            'topicCount'=>(int)$totals['topics'], 'articleCount'=>(int)$totals['articles'],
            'unclassifiedCount'=>(int)$totals['unclassified'], 'matchingCount'=>$matching,
            'articles'=>$choices, 'nextBefore'=>$moreArticles && $lastArticle !== null ? $lastArticle['id'] : null,
            'nextTopicAfter'=>$moreTopics && $lastTopic !== null ? $lastTopic['cursor'] : null];
    }

    /** @return array<mixed> */
    private function owned(int $customer, int $service): array
    {
        $site = $this->rows('SELECT w.id,w.name,w.builder_enrolled,s.name AS service_name,s.service_type,p.builder_enabled
            FROM services s INNER JOIN websites w ON w.service_id=s.id INNER JOIN plans p ON p.id=s.plan_id
            WHERE s.id=:service AND s.customer_id=:customer', ['service'=>$service, 'customer'=>$customer])[0] ?? null;
        if ($site === null || !BuilderEnrollmentPolicy::allows(['service_type'=>$site['service_type'],
            'builder_enabled'=>$site['builder_enabled'], 'website'=>['builder_enrolled'=>$site['builder_enrolled']]])) {
            throw new DomainException('Article topics unavailable.');
        }
        return $site;
    }

    private function mysql(): bool
    {
        return $this->app->db()->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    }

    private function text(string $field): string
    {
        $sql = "JSON_EXTRACT(r.content_json, '$." . $field . "')";
        return $this->mysql() ? 'JSON_UNQUOTE(' . $sql . ')' : $sql;
    }

    private function type(string $field): string
    {
        return $this->mysql() ? 'JSON_TYPE(' . "JSON_EXTRACT(r.content_json, '$." . $field . "'))"
            : "JSON_TYPE(r.content_json, '$." . $field . "')";
    }

    private function isText(string $field): string
    {
        return $this->type($field) . ($this->mysql() ? "='STRING'" : "='text'");
    }

    /** @param array<mixed> $parameters
     * @return list<array<mixed>> */
    private function rows(string $sql, array $parameters): array
    {
        $query = $this->app->db()->pdo()->prepare($sql);
        $query->execute($parameters);
        return array_values($query->fetchAll(PDO::FETCH_ASSOC));
    }
}
