<?php
declare(strict_types=1);
namespace App\Services;
use App\Application;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use PDO;
use RuntimeException;

/**
 * @phpstan-type TopicChange array{id:int,revision:int,title:string,oldTopic:string,sourceJson:string,activePlan:bool,planVersion:?int,plannedArticleRevision:?int,localTime:?string,timezone:?string,plannedUtc:?string,pendingApproval:bool,approvalId:?string}
 * @psalm-type TopicChange = array{id:int,revision:int,title:string,oldTopic:string,sourceJson:string,activePlan:bool,planVersion:?int,plannedArticleRevision:?int,localTime:?string,timezone:?string,plannedUtc:?string,pendingApproval:bool,approvalId:?string}
 */
final class BlogService
{
    public function __construct(private readonly Application $app) {}
    /** @return array<mixed> */
    public function workspace(int $customerId,int $serviceId,?int $articleId=null,?int $before=null,bool $includeLayout=false,?string $topic=null,bool $includeTopics=false,bool $includePlan=false,string $titleSearch='',?BlogDraftFilter $releaseFilter=null):array
    {
        $site=$this->owned($customerId,$serviceId);
        $titleSearch=self::titleSearch($titleSearch);
        if($titleSearch===null){throw new DomainException('Invalid article search.');}
        if(($articleId!==null && $articleId<1)||($before!==null && $before<1)){throw new DomainException('Invalid article.');}
        $params = ['website' => (int) $site['id']];
        $where = ' FROM website_articles a INNER JOIN website_article_revisions r
            ON r.article_id=a.id AND r.revision=a.revision WHERE a.website_id=:website';
        if ($topic !== null) {
            if ($topic === '' || $topic !== trim($topic) || strlen($topic) > 80 || preg_match('//u', $topic) !== 1
                || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $topic)
            ) {
                throw new DomainException('Invalid topic.');
            }
            $category = "JSON_EXTRACT(r.content_json, '$.category')";
            if ($this->app->db()->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
                $category = "JSON_UNQUOTE($category)";
            }
            // Match the exact saved bytes regardless of the database collation.
            $where .= " AND HEX($category) = :topic";
            $params['topic'] = strtoupper(bin2hex($topic));
        }
        if (preg_match('/\A#[1-9][0-9]*\z/D', $titleSearch) === 1) {
            $reference = filter_var(substr($titleSearch, 1), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            if ($reference === false) {
                $where .= ' AND 1=0';
            } else {
                $where .= ' AND a.id=:article_reference';
                $params['article_reference'] = $reference;
            }
        } elseif ($titleSearch !== '') {
            $mysql = $this->app->db()->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
            $title = "JSON_EXTRACT(r.content_json, '$.title')";
            $summaryJson = "JSON_EXTRACT(r.content_json, '$.summary')";
            $summary = $mysql ? "JSON_UNQUOTE($summaryJson)" : $summaryJson;
            $hasSummary = $mysql ? "JSON_TYPE($summaryJson) = 'STRING'" : "JSON_TYPE(r.content_json, '$.summary') = 'text'";
            if ($mysql) { $title = "JSON_UNQUOTE($title)"; }
            // Only the current saved revision in this website participates.
            $where .= " AND ($title LIKE :title_search ESCAPE '!' OR ($hasSummary AND $summary LIKE :summary_search ESCAPE '!'))";
            $pattern = '%' . strtr($titleSearch, ['!'=>'!!', '%'=>'!%', '_'=>'!_']) . '%';
            $params['title_search'] = $pattern;
            $params['summary_search'] = $pattern;
        }
        $comparison = [];
        if ($releaseFilter !== null) {
            [$comparison, $where, $params] = $this->compareDrafts($customerId, $serviceId, $releaseFilter, $where, $params);
        }
        if ($before !== null) {
            $where .= ' AND a.id < :before';
            $params['before'] = $before;
        }
        $rows = $this->rows('SELECT a.id,a.revision,a.updated_at,r.content_json' . $where . ' ORDER BY a.id DESC LIMIT 26', $params);
        $more=count($rows)>25;$rows=array_slice($rows,0,25);$articles=[];$articlePhotos=[];
        foreach ($rows as $row) {
            $content = $this->decode((string) $row['content_json']);
            $articleSummary = ['id' => (int) $row['id'], 'title' => $content['title'], 'updated_at' => $row['updated_at']];
            if ($includeLayout) {
                $articleSummary += ['summary' => $content['summary'], 'author_name' => $content['author_name'], 'category' => $content['category']];
            } elseif ($includeTopics) {
                $articleSummary['revision'] = (int) $row['revision'];
                $articleSummary['category'] = $content['category'];
                $articleSummary['summary'] = $content['summary'];
            }
            if ($includeLayout || $includeTopics) {
                $articlePhotos[(int)$row['id']] = ['asset' => $content['asset_id'], 'alt' => $content['alt_text']];
            }
            $articles[] = $articleSummary;
        }
        $article=null;$history=['revisions'=>[],'nextVersionBefore'=>null,'versionsBefore'=>null];$selected=null;$assets=$this->assets((int)$site['id'],$serviceId);
        if($articleId!==null){
            $row=$this->rows('SELECT a.id,a.revision,r.content_json FROM website_articles a INNER JOIN website_article_revisions r ON r.article_id=a.id AND r.revision=a.revision WHERE a.website_id=:website AND a.id=:article',['website'=>(int)$site['id'],'article'=>$articleId])[0]??null;
            if($row===null){throw new DomainException('Article unavailable.');}
            $content=$this->decode((string)$row['content_json']);$article=['id'=>$articleId,'revision'=>(int)$row['revision'],'content'=>$content];
            $history=$this->revisionPage((int)$site['id'], $articleId, null);
            foreach($assets as $asset){if($asset['id']===$content['asset_id']){$selected=['public_path'=>$asset['public_path'],'alt_text'=>$content['alt_text']];}}
        }
        $inlinePhotos=[];foreach($assets as $asset)$inlinePhotos[$asset['id']]=$asset['public_path'];
        if ($articlePhotos !== []) {
            foreach ($articles as &$entry) {
                $photo = $articlePhotos[$entry['id']];
                $entry['photo'] = is_int($photo['asset']) && isset($inlinePhotos[$photo['asset']])
                    ? ['path' => $inlinePhotos[$photo['asset']], 'alt' => $photo['alt']] : null;
            }
            unset($entry);
        }
        if($includeLayout && $article!==null)$inlinePhotos=$this->availableInlinePhotos($article['content']['body'],(int)$site['id'],$serviceId,$inlinePhotos);
        $workspace = ['inlinePhotos'=>$inlinePhotos,'service'=>['id'=>$serviceId,'name'=>$site['service_name']],'website'=>['id'=>(int)$site['id'],'name'=>$site['name'],'theme_json'=>$site['theme_json']], 'canEdit'=>true,'articles'=>$articles,'article'=>$article,'assets'=>array_map(static fn(array $a):array=>['id'=>$a['id'],'original_name'=>$a['original_name']],$assets),'revisions'=>$history['revisions'],'nextVersionBefore'=>$history['nextVersionBefore'],'versionsBefore'=>null,'nextBefore'=>$more?(int)$articles[count($articles)-1]['id']:null,'selectedAsset'=>$selected];
        $workspace += $comparison;
        if ($includeTopics) {
            $categoryJson = "JSON_EXTRACT(r.content_json, '$.category')";
            $mysql = $this->app->db()->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
            $category = $mysql ? "JSON_UNQUOTE($categoryJson)" : $categoryJson;
            $isText = $mysql ? "JSON_TYPE($categoryJson) = 'STRING'" : "JSON_TYPE(r.content_json, '$.category') = 'text'";
            // Exact bytes keep case/accent variants distinct even under a database collation.
            $topicRows = $this->rows("SELECT DISTINCT HEX($category) AS topic_hex
                FROM website_articles a INNER JOIN website_article_revisions r ON r.article_id=a.id AND r.revision=a.revision
                WHERE a.website_id=:website AND $isText AND $category <> '' ORDER BY topic_hex LIMIT 51",
                ['website'=>(int)$site['id']]);
            $workspace['savedTopicsLimited'] = count($topicRows) > 50;
            $workspace['savedTopics'] = [];
            foreach (array_slice($topicRows, 0, 50) as $row) {
                $label = hex2bin((string)$row['topic_hex']);
                if ($label === false || $label === '' || $label !== trim($label) || strlen($label) > 80
                    || preg_match('//u', $label) !== 1 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $label)) {
                    throw new RuntimeException('Invalid saved article topic.');
                }
                $workspace['savedTopics'][] = $label;
            }
        }
        if ($includePlan && $articleId !== null) {
            $workspace['publicationPlan'] = $this->publicationPlan((int) $site['id'], $articleId);
        }
        if ($includeLayout) {
            $workspace['blogLayout'] = $this->currentLayout((int) $site['id']);
            $theme = (new BuilderSiteSettings())->hydrateStored($site['theme_json']);
            $accent = (string) $theme['accent'];
            $workspace['blogAccent'] = preg_match('/^#[0-9a-fA-F]{6}$/D', $accent) ? $accent : '#124a83';
            if ($article !== null) {
                $websiteId = (int) $site['id'];
                try {
                    $pagePaths = $this->app->managedContentPaths()->reviewProposedSubtree($websiteId, $serviceId, $customerId, '/blog');
                } catch (RuntimeException) {
                    $pagePaths = null;
                }
                if (!isset($article['content']['slug']) || !is_string($article['content']['slug'])) {
                    throw new RuntimeException('Invalid saved article address.');
                }
                $workspace['releaseCheck'] = [
                    'missingBody' => !BlogReleaseRenderer::hasArticleBody($article['content']['body']),
                    'reservedSlug' => BlogReleaseRenderer::isReservedArticleSlug($article['content']['slug'], checked: true),
                    'pagePaths' => $pagePaths,
                ];
            }
        }
        return $workspace;
    }

    /**
     * Use the same verified release for the counts, filtered page and labels.
     * The title and topic scope the counts, the paging cursor never does.
     * @param array<string,int|string> $params
     * @return array{array<string,mixed>,string,array<string,int|string>}
     */
    private function compareDrafts(int $customer, int $service, BlogDraftFilter $filter, string $where, array $params): array
    {
        try {
            $versions = (new BlogCheckedPublication($this->app))->selectedArticleVersions($customer, $service);
            if ($versions === null) {
                return [['selectedBlogState' => 'none', 'requestedReleaseFilter' => $filter], $where, $params];
            }
            [$expression, $bindings] = BlogDraftFilter::classification($versions);
        } catch (\Throwable $error) {
            // A held or unverifiable release must never turn into "not included".
            $state = $error instanceof BlogConflict && $error->builderChanged ? 'builder-changed' : 'unavailable';
            return [['selectedBlogState' => $state, 'requestedReleaseFilter' => $filter], $where, $params];
        }
        $counts = array_fill_keys(array_column(BlogDraftFilter::cases(), 'value'), 0);
        $totals = $this->rows("SELECT $expression AS draft_state, COUNT(*) AS total" . $where . ' GROUP BY draft_state',
            $params + $bindings);
        foreach ($totals as $row) {
            $counts[(string) $row['draft_state']] = (int) $row['total'];
            $counts['all'] += (int) $row['total'];
        }
        if ($filter !== BlogDraftFilter::All) {
            $where .= " AND ($expression) = :release_filter";
            $params += $bindings + ['release_filter' => $filter->value];
        }
        return [[
            'selectedBlogState' => 'verified',
            'selectedBlogVersions' => $versions,
            'releaseCounts' => $counts,
            'releaseFilter' => $filter,
        ], $where, $params];
    }

    /** @param array{localTime: string, timezone: string, checkedUtc: string} $time */
    public function savePublicationPlan(int $customer, int $service, int $article, int $articleRevision, int $expectedPlanVersion, array $time, int $actor, ?DateTimeImmutable $clock = null): void
    {
        $this->writePublicationPlan($customer, $service, $article, $expectedPlanVersion, $actor,
            function (int $currentRevision, ?array $previous) use ($article, $articleRevision, $expectedPlanVersion, $time, $actor, $clock): void {
                if ($currentRevision !== $articleRevision) {
                    throw BlogConflict::forPublicationPlan(BlogPlanConflictReason::ArticleChanged);
                }
                $now = $clock ?? new DateTimeImmutable('now', new DateTimeZone('UTC'));
                $check = (new BlogPublicationTimePreview())->check($time['localTime'], $time['timezone'], $now);
                $utc = $check['instants'][0]['utc'] ?? null;
                if ($check['status'] !== 'unique' || $check['relativeToNow'] !== 'future' || $utc !== $time['checkedUtc']) {
                    throw new DomainException('Check a future time with one UTC result before saving your plan.');
                }
                $version = $expectedPlanVersion + 1;
                $values = ['article' => $article, 'revision' => $articleRevision, 'version' => $version,
                    'local' => $time['localTime'], 'zone' => $time['timezone'], 'utc' => str_replace('T', ' ', substr($time['checkedUtc'], 0, -1))];
                if ($previous === null) {
                    $this->execute('INSERT INTO website_blog_publication_plans
                        (article_id, article_revision, plan_version, local_time, timezone, planned_at_utc)
                        VALUES (:article, :revision, :version, :local, :zone, :utc)', $values);
                } else {
                    $this->execute('UPDATE website_blog_publication_plans SET article_revision=:revision, plan_version=:version,
                        local_time=:local, timezone=:zone, planned_at_utc=:utc, cancelled=0 WHERE article_id=:article', $values);
                }
                $this->app->audit()->log($actor, 'blog.publication_plan_saved', 'website_article', $article,
                    ['article_revision' => $articleRevision, 'plan_version' => $version, 'local_time' => $time['localTime'],
                        'timezone' => $time['timezone'], 'planned_at_utc' => $time['checkedUtc']]);
            }
        );
    }

    public function cancelPublicationPlan(int $customer, int $service, int $article, int $expectedPlanVersion, int $actor): void
    {
        $this->writePublicationPlan($customer, $service, $article, $expectedPlanVersion, $actor,
            function (int $currentRevision, ?array $previous) use ($article, $expectedPlanVersion, $actor): void {
                if ($previous === null || $previous['cancelled']) {
                    throw BlogConflict::forPublicationPlan(BlogPlanConflictReason::NoActivePlan);
                }
                $version = $expectedPlanVersion + 1;
                $this->execute('UPDATE website_blog_publication_plans SET cancelled=1, plan_version=:version WHERE article_id=:article',
                    ['version' => $version, 'article' => $article]);
                $this->app->audit()->log($actor, 'blog.publication_plan_cancelled', 'website_article', $article,
                    ['article_revision' => $previous['articleRevision'], 'plan_version' => $version]);
            }
        );
    }

    /** @param callable(int, ?array{articleRevision: int, version: int, localTime: string, timezone: string, utc: string, cancelled: bool}): void $write */
    private function writePublicationPlan(int $customer, int $service, int $article, int $expectedVersion, int $actor, callable $write): void
    {
        if ($article < 1 || $expectedVersion < 0 || $expectedVersion >= PHP_INT_MAX - 1) {
            throw new DomainException('Review the publication plan again.');
        }
        BlogTransaction::run($this->app->db()->pdo(), $actor, $customer, function () use ($customer, $service, $article, $expectedVersion, $write): void {
            $site = (int) $this->owned($customer, $service, true)['id'];
            $saved = $this->rows('SELECT a.revision FROM website_articles a INNER JOIN website_article_revisions r
                ON r.article_id=a.id AND r.revision=a.revision WHERE a.website_id=:site AND a.id=:article' . $this->lock(),
                ['site' => $site, 'article' => $article])[0] ?? null;
            if ($saved === null) {
                throw new DomainException('Article unavailable.');
            }
            $previous = $this->publicationPlan($site, $article, true);
            if (($previous['version'] ?? 0) !== $expectedVersion) {
                throw BlogConflict::forPublicationPlan(BlogPlanConflictReason::PlanChanged);
            }
            $write((int) $saved['revision'], $previous);
        }, withPlan: true);
    }

    /** @param array<mixed> $articleIds Values are validated before constructing the bounded query.
     * @return array<int,array{articleRevision:int,currentRevision:int,localTime:string,timezone:string,utc:string,cancelled:bool}>
     */
    public function publicationPlansForDrafts(int $customer, int $service, array $articleIds): array
    {
        if (count($articleIds) > 25) { throw new DomainException('Too many article drafts.'); }
        foreach ($articleIds as $id) { if (!is_int($id) || $id < 1) { throw new DomainException('Invalid article draft.'); } }
        $site = (int)$this->owned($customer, $service)['id'];
        if ($articleIds === []) { return []; }
        $parameters = ['site'=>$site];$placeholders = [];
        foreach (array_values(array_unique($articleIds)) as $key=>$id) {
            $name = 'article' . $key;$placeholders[] = ':' . $name;$parameters[$name] = $id;
        }
        $rows = $this->rows('SELECT a.id,a.revision AS current_revision,p.article_revision,p.local_time,p.timezone,p.planned_at_utc,p.cancelled
            FROM website_blog_publication_plans p INNER JOIN website_articles a ON a.id=p.article_id
            WHERE a.website_id=:site AND a.id IN (' . implode(',', $placeholders) . ') ORDER BY a.id', $parameters);
        $plans = [];
        foreach ($rows as $row) {
            $plans[(int)$row['id']] = ['articleRevision'=>(int)$row['article_revision'], 'currentRevision'=>(int)$row['current_revision'],
                'localTime'=>(string)$row['local_time'], 'timezone'=>(string)$row['timezone'],
                'utc'=>str_replace(' ', 'T', (string)$row['planned_at_utc']) . 'Z', 'cancelled'=>(bool)$row['cancelled']];
        }
        return $plans;
    }

    /**
     * The caller supplies an already-authorized website and article.
     * @return array{articleRevision: int, version: int, localTime: string, timezone: string, utc: string, cancelled: bool}|null
     */
    public function publicationPlan(int $site, int $article, bool $lock = false): ?array
    {
        $row = $this->rows('SELECT p.article_revision, p.plan_version, p.local_time, p.timezone, p.planned_at_utc, p.cancelled
            FROM website_blog_publication_plans p INNER JOIN website_articles a ON a.id=p.article_id
            WHERE a.website_id=:site AND a.id=:article' . ($lock ? $this->lock() : ''), ['site' => $site, 'article' => $article])[0] ?? null;
        return $row === null ? null : [
            'articleRevision' => (int) $row['article_revision'], 'version' => (int) $row['plan_version'],
            'localTime' => (string) $row['local_time'], 'timezone' => (string) $row['timezone'],
            'utc' => str_replace(' ', 'T', (string) $row['planned_at_utc']) . 'Z', 'cancelled' => (bool) $row['cancelled'],
        ];
    }

    /** @return array{layout: string, showDetails: bool, revision: int} */
    private function currentLayout(int $websiteId, bool $lock = false): array
    {
        $row = $this->rows(
            'SELECT revision, layout, show_details FROM website_blog_layouts WHERE website_id = :website ORDER BY revision DESC LIMIT 1'
                . ($lock ? $this->lock() : ''),
            ['website' => $websiteId]
        )[0] ?? null;
        if ($row === null) {
            return ['layout' => 'reading', 'showDetails' => true, 'revision' => 0];
        }
        if (!BlogLayoutSnapshot::supported($row['layout'])
            || !in_array((string) $row['show_details'], ['0', '1'], true)
            || (int) $row['revision'] < 1
        ) {
            throw new RuntimeException('Stored Blog layout is invalid.');
        }
        return ['layout' => $row['layout'], 'showDetails' => (int) $row['show_details'] === 1, 'revision' => (int) $row['revision']];
    }

    /** @return array{layout: string, showDetails: bool, revision: int} */
    public function savedLayoutForRelease(int $customerId, int $serviceId): array
    {
        $site = $this->owned($customerId, $serviceId, true);
        return $this->currentLayout((int) $site['id'], true);
    }

    /** @param (callable():void)|null $authorize
     * @return array{revision:string,values:array{layout:string,show_details:bool}}
     */
    public function saveLayout(int $customerId, int $serviceId, int $expectedRevision, string $layout, bool $showDetails, int $actor,
        ?int $websiteIdentity = null, ?callable $authorize = null): array
    {
        if (!BlogLayoutSnapshot::supported($layout) || $expectedRevision < 0 || $expectedRevision >= PHP_INT_MAX - 1) {
            throw new DomainException('Invalid Blog layout.');
        }
        $this->owned($customerId, $serviceId);

        return BlogTransaction::run($this->app->db()->pdo(), $actor, $customerId, function () use ($customerId, $serviceId, $expectedRevision, $layout, $showDetails, $actor, $websiteIdentity, $authorize): array {
            if ($authorize !== null) $authorize();
            $site = $this->owned($customerId, $serviceId, true);
            $websiteId = (int) $site['id'];
            if ($websiteIdentity !== null && $websiteIdentity !== $websiteId) {
                throw new DomainException('This form belongs to a different website.');
            }
            $current = $this->currentLayout($websiteId, true);
            $same = $current['layout'] === $layout && $current['showDetails'] === $showDetails;
            // An HTTP repeat can confirm existing values without appending a new
            // immutable version or audit. Internal callers keep strict revisions.
            if ($websiteIdentity !== null && $same && $expectedRevision <= $current['revision']) {
                return BlogLayoutSnapshot::receipt($current);
            }
            if ($current['revision'] !== $expectedRevision) {
                if ($websiteIdentity !== null) throw new BlogLayoutConflict(BlogLayoutSnapshot::receipt($current));
                throw new BlogConflict('The saved Blog layout changed.');
            }
            if ($same) return BlogLayoutSnapshot::receipt($current);

            $revision = $expectedRevision + 1;
            $this->execute(
                'INSERT INTO website_blog_layouts (website_id, revision, layout, show_details, created_at)
                 VALUES (:website, :revision, :layout, :details, NOW())',
                ['website' => $websiteId, 'revision' => $revision, 'layout' => $layout, 'details' => (int) $showDetails]
            );
            $this->app->audit()->log($actor, 'blog.layout_saved', 'website', $websiteId, ['revision' => $revision]);
            return BlogLayoutSnapshot::receipt(['layout'=>$layout, 'showDetails'=>$showDetails, 'revision'=>$revision]);
        }, withLayout: true);
    }
    public static function titleSearch(mixed $value): ?string
    {
        if (!is_string($value) || strlen($value) > 320 || preg_match('//u', $value) !== 1
            || preg_match('/[\\x00-\\x1F\\x7F]/', $value) || mb_strlen($value, 'UTF-8') > 80) { return null; }
        return trim($value);
    }

    /** @return array<mixed> */
    public function version(int $customerId,int $serviceId,int $articleId,int $sourceRevision):array
    {
        if($sourceRevision<1){throw new DomainException('Saved version unavailable.');}
        $context=$this->workspace($customerId,$serviceId,$articleId);
        if(!is_array($context['website']??null) || !is_int($context['website']['id']??null) || $context['website']['id']<1
            || !is_array($context['article']??null) || ($context['article']['id']??null)!==$articleId
            || !is_int($context['article']['revision']??null) || $context['article']['revision']<1
            || !is_array($context['article']['content']??null) || !array_key_exists('body',$context['article']['content'])
            || !is_array($context['inlinePhotos']??null)) {
            throw new DomainException('Saved version unavailable.');
        }
        $websiteId=$context['website']['id'];
        $currentContent=$context['article']['content'];
        $inlinePhotos=[];
        foreach(array_keys($context['inlinePhotos']) as $photoId){
            if(!is_int($photoId) || $photoId<1 || !is_string($context['inlinePhotos'][$photoId]))throw new DomainException('Saved version unavailable.');
            $inlinePhotos[$photoId]=$context['inlinePhotos'][$photoId];
        }
        $row=$this->rows('SELECT content_json FROM website_article_revisions WHERE article_id=:article AND revision=:revision',['article'=>$articleId,'revision'=>$sourceRevision])[0]??null;
        if($row===null){throw new DomainException('Saved version unavailable.');}
        $content=$this->decode((string)$row['content_json']);$selected=null;
        foreach($this->assets($websiteId,$serviceId) as $asset){if($asset['id']===$content['asset_id']){$selected=['public_path'=>$asset['public_path'],'alt_text'=>$content['alt_text']];}}
        $context['currentArticleContent']=$currentContent;
        $context['currentRevision']=$context['article']['revision'];$context['sourceRevision']=$sourceRevision;
        $context['article']=['id'=>$articleId,'revision'=>$sourceRevision,'content'=>$content];
        $context['selectedAsset']=$selected;$context['sourcePhotoUnavailable']=$content['asset_id']!==null && $selected===null;
        $context['inlinePhotos']=$this->availableInlinePhotos($content['body'],$websiteId,$serviceId,$inlinePhotos);
        $context['inlinePhotos']=$this->availableInlinePhotos($currentContent['body'],$websiteId,$serviceId,$context['inlinePhotos']);
        $context['sourceCoverUnavailable']=$context['sourcePhotoUnavailable'];$context['sourceInlinePhotosUnavailable']=false;
        foreach(BlogArticleBody::imageIds($content['body']) as $id)if(!isset($context['inlinePhotos'][$id]))$context['sourceInlinePhotosUnavailable']=true;
        $context['sourcePhotoUnavailable']=$context['sourceCoverUnavailable']||$context['sourceInlinePhotosUnavailable'];
        return $context;
    }
    public function restoreDraft(int $customerId,int $serviceId,int $articleId,int $sourceRevision,int $expectedCurrentRevision,int $actor):int
    {
        if($articleId<1 || $sourceRevision<1 || $expectedCurrentRevision<1 || $expectedCurrentRevision>=PHP_INT_MAX-1){throw new DomainException('Invalid saved version.');}
        $this->owned($customerId,$serviceId);
        return BlogTransaction::run($this->app->db()->pdo(),$actor,$customerId,function()use($customerId,$serviceId,$articleId,$sourceRevision,$expectedCurrentRevision,$actor):int {
            $site=$this->owned($customerId,$serviceId,true);
            $article=$this->rows('SELECT revision FROM website_articles WHERE id=:id AND website_id=:website'.$this->lock(),['id'=>$articleId,'website'=>(int)$site['id']])[0]??null;
            if($article===null){throw new DomainException('Article unavailable.');}
            if((int)$article['revision']!==$expectedCurrentRevision){throw new BlogConflict('The current draft changed.');}
            $source=$this->rows('SELECT content_json FROM website_article_revisions WHERE article_id=:article AND revision=:revision'.$this->lock(),['article'=>$articleId,'revision'=>$sourceRevision])[0]??null;
            if($source===null){throw new DomainException('Saved version unavailable.');}
            $content=$this->decode((string)$source['content_json']);
            $this->requireArticlePhotos($content,(int)$site['id'],$serviceId);
            $revision=$expectedCurrentRevision+1;
            $this->execute('INSERT INTO website_article_revisions(article_id,revision,content_json,created_at) VALUES(:article,:revision,:json,NOW())',['article'=>$articleId,'revision'=>$revision,'json'=>(string)$source['content_json']]);
            $query=$this->app->db()->pdo()->prepare('UPDATE website_articles SET revision=:new,updated_at=NOW() WHERE id=:id AND website_id=:website AND revision=:old');
            $query->execute(['new'=>$revision,'id'=>$articleId,'website'=>(int)$site['id'],'old'=>$expectedCurrentRevision]);if($query->rowCount()!==1){throw new BlogConflict('The current draft changed.');}
            $this->app->audit()->log($actor,'blog.draft_restored','website_article',$articleId,['source_revision'=>$sourceRevision,'revision'=>$revision]);return $revision;
        });
    }
    /** @param array<mixed> $input */
    public function saveDraft(int $customerId,int $serviceId,?int $articleId,array $input,int $expectedRevision,int $actor):int
    {
        return (int)$this->saveDraftWithReceipt($customerId,$serviceId,$articleId,$input,$expectedRevision,$actor)['article_id'];
    }

    /** @param array<mixed> $input
     * @param (callable():void)|null $authorize
     * @return array{service_id:string,article_id:string,previous_revision:string,revision:string,values:array<string,string>}
     */
    public function saveDraftWithReceipt(int $customerId,int $serviceId,?int $articleId,array $input,int $expectedRevision,int $actor,
        ?int $websiteIdentity=null, ?callable $authorize=null):array
    {
        if($expectedRevision<0 || $expectedRevision>=PHP_INT_MAX-1 || ($articleId!==null && $articleId<1)){throw new DomainException('Invalid article revision.');}
        try { $content=$this->normalize($input); }
        catch (DomainException $error) { throw new BlogDraftValidation($error->getMessage(),0,$error); }
        $this->owned($customerId,$serviceId);
        return BlogTransaction::run($this->app->db()->pdo(),$actor,$customerId,function()use($customerId,$serviceId,$articleId,$expectedRevision,$actor,$content,$websiteIdentity,$authorize):array {
            if ($authorize !== null) $authorize();
            $site=$this->owned($customerId,$serviceId,true);
            if ($websiteIdentity !== null && $websiteIdentity !== (int)$site['id']) throw new DomainException('Article website changed.');
            $this->requireArticlePhotos($content,(int)$site['id'],$serviceId);
            $id=$articleId;
            if($id===null){if($expectedRevision!==0){throw new BlogConflict('Draft changed.');}$this->execute('INSERT INTO website_articles(website_id,revision,created_at,updated_at) VALUES(:website,0,NOW(),NOW())',['website'=>(int)$site['id']]);$id=(int)$this->app->db()->pdo()->lastInsertId();}
            else{$row=$this->rows('SELECT revision FROM website_articles WHERE id=:id AND website_id=:website'.$this->lock(),['id'=>$id,'website'=>(int)$site['id']])[0]??null;if($row===null){throw new DomainException('Article unavailable.');}if((int)$row['revision']!==$expectedRevision){throw new BlogConflict('Draft changed.');}}
            if($articleId!==null && is_string($content['body'])) {
                $previous=$this->rows('SELECT content_json FROM website_article_revisions WHERE article_id=:id AND revision=:revision'.$this->lock(),['id'=>$id,'revision'=>$expectedRevision])[0]??null;
                if($previous!==null && is_array($this->decode((string)$previous['content_json'])['body']))throw new BlogDraftValidation('Keep every section by reopening this article in its structured editor. An older plain-text form cannot replace it.');
            }
            $revision=$expectedRevision+1;
            $this->execute('INSERT INTO website_article_revisions(article_id,revision,content_json,created_at) VALUES(:id,:revision,:json,NOW())',['id'=>$id,'revision'=>$revision,'json'=>json_encode($content,JSON_THROW_ON_ERROR)]);
            $query=$this->app->db()->pdo()->prepare('UPDATE website_articles SET revision=:new,updated_at=NOW() WHERE id=:id AND website_id=:website AND revision=:old');$query->execute(['new'=>$revision,'id'=>$id,'website'=>(int)$site['id'],'old'=>$expectedRevision]);if($query->rowCount()!==1){throw new BlogConflict('Draft changed.');}
            $this->app->audit()->log($actor,'blog.draft_saved','website_article',$id,['revision'=>$revision]);
            $values=[];
            foreach ($content as $field=>$value) $values[(string)$field]=$field==='body'&&is_array($value)?BlogArticleBody::json($value):($value===null?'':(string)$value);
            if(is_array($content['body']))$values['body_mode']='structured';
            return ['service_id'=>(string)$serviceId,'article_id'=>(string)$id,'previous_revision'=>(string)$expectedRevision,
                'revision'=>(string)$revision,'values'=>$values];
        });
    }
    /** @param list<int> $articles
     * @return array<mixed> */
    public function reviewTopicChanges(int $customer, int $service, array $articles, string $topic): array
    {
        $articles = BlogTopicQuery::selection($articles);
        if ($topic !== '') BlogTopicQuery::label($topic);
        $site = $this->owned($customer, $service);
        $rows = $this->topicChangeRows((int)$site['id'], $articles, false);
        return $this->topicChangeProposal($site, $service, $rows, $topic, false);
    }

    /** @param list<int> $articles
     * @param (callable():void)|null $authorize
     * @return array{changed:int,plansCancelled:int,approvalsHeld:int} */
    public function confirmTopicChanges(int $customer, int $service, int $actor, int $website, array $articles,
        string $topic, string $reviewHash, ?callable $authorize = null): array
    {
        $articles = BlogTopicQuery::selection($articles);
        if ($topic !== '') BlogTopicQuery::label($topic);
        if (preg_match('/\A[a-f0-9]{64}\z/D', $reviewHash) !== 1) {
            throw new BlogTopicRejected(BlogTopicRejection::ReviewHash);
        }
        return BlogTransaction::run($this->app->db()->pdo(), $actor, $customer, function () use (
            $customer, $service, $actor, $website, $articles, $topic, $reviewHash, $authorize
        ): array {
            if ($authorize !== null) $authorize();
            $site = $this->owned($customer, $service, true);
            if ((int)$site['id'] !== $website) throw new BlogTopicRejected(BlogTopicRejection::ReviewWebsite);
            try {
                $proposal = $this->topicChangeProposal($site, $service,
                    $this->topicChangeRows($website, $articles, true), $topic, true);
            } catch (DomainException) {
                throw BlogConflict::forTopicOrganization(BlogTopicsConflictReason::DraftPhotoOrPlanChanged);
            }
            if (!hash_equals($proposal['hash'], $reviewHash)) {
                throw BlogConflict::forTopicOrganization(BlogTopicsConflictReason::DraftPlanOrApprovalChanged);
            }
            $cancelled = 0;
            $held = 0;
            $resolvedAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
            foreach ($proposal['changes'] as $change) {
                // Copy the stored object and change only category, retaining all other saved fields.
                $content = json_decode($change['sourceJson'], true, 512, JSON_THROW_ON_ERROR);
                if (!is_array($content)) throw BlogConflict::forTopicOrganization(BlogTopicsConflictReason::DraftChanged);
                $content['category'] = $topic;
                $revision = $change['revision'] + 1;
                $this->execute('INSERT INTO website_article_revisions(article_id,revision,content_json,created_at)
                    VALUES(:article,:revision,:json,NOW())', ['article'=>$change['id'], 'revision'=>$revision,
                        'json'=>json_encode($content, JSON_THROW_ON_ERROR)]);
                $updated = $this->app->db()->pdo()->prepare('UPDATE website_articles SET revision=:new,updated_at=NOW()
                    WHERE id=:article AND website_id=:site AND revision=:old');
                $updated->execute(['new'=>$revision, 'article'=>$change['id'], 'site'=>$website, 'old'=>$change['revision']]);
                if ($updated->rowCount() !== 1) throw BlogConflict::forTopicOrganization(BlogTopicsConflictReason::DraftChanged);
                if ($change['activePlan']) {
                    $planVersion = $change['planVersion'] ?? throw BlogConflict::forTopicOrganization(BlogTopicsConflictReason::PlanChanged);
                    $plan = $this->app->db()->pdo()->prepare('UPDATE website_blog_publication_plans SET cancelled=1,
                        plan_version=:new WHERE article_id=:article AND plan_version=:old AND cancelled=0');
                    $plan->execute(['new'=>$planVersion+1, 'article'=>$change['id'], 'old'=>$planVersion]);
                    if ($plan->rowCount() !== 1) throw BlogConflict::forTopicOrganization(BlogTopicsConflictReason::PlanChanged);
                    $cancelled++;
                    $this->app->audit()->log($actor, 'blog.publication_plan_cancelled', 'website_article', $change['id'],
                        ['article_revision'=>$change['plannedArticleRevision'], 'plan_version'=>$planVersion+1,
                            'reason'=>'topic_change', 'review'=>$reviewHash]);
                }
                if ($change['pendingApproval']) {
                    $approval = $this->app->db()->pdo()->prepare("UPDATE website_blog_scheduled_releases
                        SET status='needs_review',resolved_at_utc=:now
                        WHERE website_id=:site AND article_id=:article AND approval_id=:approval AND status='scheduled'");
                    $approval->execute(['now'=>$resolvedAt, 'site'=>$website, 'article'=>$change['id'], 'approval'=>$change['approvalId']]);
                    if ($approval->rowCount() !== 1) throw BlogConflict::forTopicOrganization(BlogTopicsConflictReason::ApprovalChanged);
                    $held++;
                }
                $this->app->audit()->log($actor, 'blog.draft_topic_changed', 'website_article', $change['id'],
                    ['previous_revision'=>$change['revision'], 'revision'=>$revision, 'previous_topic'=>$change['oldTopic'],
                        'topic'=>$topic, 'review'=>$reviewHash, 'plan_cancelled'=>$change['activePlan'],
                        'approval_held'=>$change['pendingApproval']]);
            }
            $this->app->audit()->log($actor, 'blog.draft_topics_organized', 'website', $website,
                ['article_ids'=>$articles, 'topic'=>$topic, 'review'=>$reviewHash,
                    'plans_cancelled'=>$cancelled, 'approvals_held'=>$held]);
            return ['changed'=>count($proposal['changes']), 'plansCancelled'=>$cancelled, 'approvalsHeld'=>$held];
        }, withPlan: true, withSchedule: true);
    }

    /** @param list<int> $articles
     * @return list<array<mixed>> */
    private function topicChangeRows(int $website, array $articles, bool $lock): array
    {
        $parameters = ['site'=>$website];
        $placeholders = [];
        foreach ($articles as $n=>$article) {
            $placeholders[] = ':article' . $n;
            $parameters['article' . $n] = $article;
        }
        $rows = $this->rows('SELECT a.id,a.revision,r.content_json,
            p.plan_version,p.article_revision AS planned_article_revision,p.local_time,p.timezone,p.planned_at_utc,p.cancelled,
            s.approval_id,s.status AS approval_status,s.plan_version AS approved_plan_version,
            s.planned_at_utc AS approved_utc,s.article_revision AS approved_article_revision
            FROM website_articles a INNER JOIN website_article_revisions r ON r.article_id=a.id AND r.revision=a.revision
            LEFT JOIN website_blog_publication_plans p ON p.article_id=a.id
            LEFT JOIN website_blog_scheduled_releases s ON s.article_id=a.id AND s.website_id=a.website_id
            WHERE a.website_id=:site AND a.id IN (' . implode(',', $placeholders) . ') ORDER BY a.id'
            . ($lock ? $this->lock() : ''), $parameters);
        if (count($rows) !== count($articles)) throw new BlogTopicRejected(BlogTopicRejection::UnavailableDraft);
        return $rows;
    }

    /** @param array<mixed> $site
     * @param list<array<mixed>> $rows
     * @return array{website:int,topic:string,changes:list<TopicChange>,hash:string} */
    private function topicChangeProposal(array $site, int $service, array $rows, string $topic, bool $lock): array
    {
        $assets = $this->assets((int)$site['id'], $service, $lock);
        $available = array_column($assets, 'id');
        $changes = [];
        $fingerprints = [];
        foreach ($rows as $row) {
            $revision = (int)$row['revision'];
            $sourceJson = $row['content_json'] ?? null;
            if (!is_string($sourceJson)) throw new BlogTopicRejected(BlogTopicRejection::UnavailableDraft);
            $content = $this->decode($sourceJson);
            $title = $content['title'] ?? null;
            $oldTopic = $content['category'] ?? null;
            if (!is_string($title) || !is_string($oldTopic)) throw new BlogTopicRejected(BlogTopicRejection::UnavailableDraft);
            if ($revision < 1 || $revision >= PHP_INT_MAX - 1) throw new BlogTopicRejected(BlogTopicRejection::DraftVersion);
            if ($oldTopic === $topic) {
                throw new BlogTopicRejected(BlogTopicRejection::AlreadyAssigned);
            }
            if ($content['asset_id'] !== null && !in_array($content['asset_id'], $available, true)) {
                throw new BlogTopicRejected(BlogTopicRejection::UnavailablePhoto);
            }
            $active = $row['plan_version'] !== null && !(bool)$row['cancelled'];
            if ($active && ((int)$row['plan_version'] < 1 || (int)$row['plan_version'] >= PHP_INT_MAX - 1)) {
                throw new BlogTopicRejected(BlogTopicRejection::PlanVersion);
            }
            $changes[] = ['id'=>(int)$row['id'], 'revision'=>$revision, 'title'=>$title,
                'oldTopic'=>$oldTopic, 'sourceJson'=>$sourceJson, 'activePlan'=>$active,
                'planVersion'=>$row['plan_version'] === null ? null : (int)$row['plan_version'],
                'plannedArticleRevision'=>$row['planned_article_revision'] === null ? null : (int)$row['planned_article_revision'],
                'localTime'=>self::topicStoredText($row['local_time']), 'timezone'=>self::topicStoredText($row['timezone']),
                'plannedUtc'=>self::topicStoredText($row['planned_at_utc']),
                'pendingApproval'=>$row['approval_status'] === 'scheduled', 'approvalId'=>self::topicStoredText($row['approval_id'])];
            // Bind every source byte plus current plan/approval state, not only labels visible in the review.
            $fingerprint = $row;
            $fingerprint['content_json'] = hash('sha256', $sourceJson);
            $fingerprints[] = $fingerprint;
        }
        $hash = hash('sha256', json_encode(['website'=>(int)$site['id'], 'topic'=>$topic, 'sources'=>$fingerprints], JSON_THROW_ON_ERROR));
        return ['website'=>(int)$site['id'], 'topic'=>$topic, 'changes'=>$changes, 'hash'=>$hash];
    }

    private static function topicStoredText(mixed $value): ?string
    {
        if ($value !== null && !is_string($value)) throw new BlogTopicRejected(BlogTopicRejection::UnavailableDraft);
        return $value;
    }

    /** @return array{revisions:list<array<mixed>>,nextVersionBefore:?int,versionsBefore:?int} */
    public function savedVersions(int $customer, int $service, int $article, ?int $before = null): array
    {
        $site = $this->owned($customer, $service);
        if ($article < 1 || ($before !== null && $before < 1)) throw new DomainException('Invalid saved version page.');
        $owned = $this->rows('SELECT id FROM website_articles WHERE website_id=:site AND id=:article',
            ['site'=>(int)$site['id'], 'article'=>$article]);
        if ($owned === []) throw new DomainException('Article unavailable.');
        return $this->revisionPage((int)$site['id'], $article, $before);
    }

    /** Only called after the current website and article have been authorized.
     * @return array{revisions:list<array<mixed>>,nextVersionBefore:?int,versionsBefore:?int}
     */
    private function revisionPage(int $website, int $article, ?int $before): array
    {
        $where = $before === null ? '' : ' AND r.revision<:before';
        $parameters = ['article'=>$article, 'website'=>$website];
        if ($before !== null) $parameters['before'] = $before;
        $rows = $this->rows('SELECT r.revision,r.created_at FROM website_article_revisions r
            INNER JOIN website_articles a ON a.id=r.article_id
            WHERE a.website_id=:website AND a.id=:article' . $where . ' ORDER BY r.revision DESC LIMIT 51', $parameters);
        $more = count($rows) > 50;
        $rows = array_slice($rows, 0, 50);
        return ['revisions'=>$rows, 'nextVersionBefore'=>$more ? (int)$rows[count($rows)-1]['revision'] : null,
            'versionsBefore'=>$before];
    }

    /** @return array<mixed> */
    private function owned(int $customer,int $service,bool $lock=false):array
    {
        $row=$this->rows('SELECT w.id,w.name,w.theme_json,w.builder_enrolled,s.service_type,s.name AS service_name,p.builder_enabled FROM services s INNER JOIN websites w ON w.service_id=s.id INNER JOIN plans p ON p.id=s.plan_id WHERE s.id=:service AND s.customer_id=:customer'.($lock?$this->lock():''),['service'=>$service,'customer'=>$customer])[0]??null;
        if($row===null || !BuilderEnrollmentPolicy::allows(['service_type'=>$row['service_type'],'builder_enabled'=>$row['builder_enabled'],'website'=>['builder_enrolled'=>$row['builder_enrolled']]])){throw new DomainException('Website articles unavailable.');}return $row;
    }
    /** @return list<array<mixed>> */
    private function assets(int $website,int $service,bool $lock=false):array
    {
        $rows=$this->rows('SELECT id,original_name,public_path FROM website_assets WHERE website_id=:website ORDER BY id DESC'.($lock?$this->lock():''),['website'=>$website]);$safe=[];
        foreach($rows as $row){$path=(string)$row['public_path'];if(preg_match('~^/uploads/service-'. $service .'/[A-Za-z0-9_-]+\.(?:png|jpe?g|gif|webp)$~Di',$path)){ $row['id']=(int)$row['id'];$safe[]=$row; }}return $safe;
    }
    /** @param array<mixed> $input
     * @return array<mixed>
     */
    private function normalize(array $input):array
    {
        $out = [];
        foreach (BlogDraftValidation::BYTE_LIMITS as $key => $limit) {
            $value = array_key_exists($key, $input) ? $input[$key] : '';
            if (!is_string($value) || strlen($value) > $limit || preg_match('//u', $value) !== 1
                || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
                throw new DomainException(BlogDraftValidation::INVALID_TEXT);
            }
            $out[$key] = trim($value);
        }
        if($out['title']===''){throw new DomainException('Enter an article title.');}
        if($out['slug']===''){$out['slug']=substr(trim((string)preg_replace('/[^a-z0-9]+/','-',strtolower($out['title'])),'-'),0,150);$out['slug']=rtrim($out['slug'],'-');}
        if(!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$out['slug'])){throw new DomainException(BlogDraftValidation::ADDRESS);}
        $body=BlogArticleBody::normalize($input['body']??'');
        if(is_string($body))$body=trim($body);
        $out=array_slice($out,0,3,true)+['body'=>$body]+array_slice($out,3,null,true);
        $asset=$input['asset_id']??'';if($asset===''){$out['asset_id']=null;}else{if((!is_int($asset)&&!is_string($asset))||filter_var($asset,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false){throw new DomainException('Choose a valid photo.');}$out['asset_id']=(int)$asset;}return $out;
    }
    /** @return array<mixed> */
    private function decode(string $json):array{$value=json_decode($json,true,512,JSON_THROW_ON_ERROR);if(!is_array($value)){throw new RuntimeException('Invalid stored article.');}return $this->normalize($value);}
    /** @param array<mixed> $content */
    private function requireArticlePhotos(array $content,int $website,int $service):void
    {
        $ids=BlogArticleBody::imageIds($content['body']);
        if($content['asset_id']!==null)$ids[]=$content['asset_id'];
        if($ids===[])return;
        $owned=array_column($this->assets($website,$service,true),'id');
        foreach(array_unique($ids) as $id)if(!in_array($id,$owned,true))throw new BlogDraftValidation('Choose a photo from this website. A saved article photo may no longer be available.');
        $photoReader = new BlogReleaseMedia($this->app);
        foreach(BlogArticleBody::imageIds($content['body']) as $id) {
            try {$photoReader->snapshot($id,$website,$service,$this->lock());}
            catch(RuntimeException $error) {throw new BlogDraftValidation('An inline photo is unavailable or invalid. Keep its description and choose another photo from this website.',0,$error);}
        }
    }
    /** Private preview keeps unavailable photo descriptions instead of broken or foreign references.
     * @param array<int,string> $photos
     * @return array<int,string> */
    private function availableInlinePhotos(mixed $body,int $website,int $service,array $photos):array
    {
        $photoReader = new BlogReleaseMedia($this->app);
        foreach(BlogArticleBody::imageIds($body) as $id) {
            if(!isset($photos[$id]))continue;
            try {$photoReader->snapshot($id,$website,$service,'');}
            catch(RuntimeException) {unset($photos[$id]);}
        }
        return $photos;
    }
    private function lock():string{return $this->app->db()->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';}
    /** @param array<mixed> $params
     * @return list<array<mixed>>
     */
    private function rows(string $sql,array $params):array{$q=$this->app->db()->pdo()->prepare($sql);$q->execute($params);return array_values($q->fetchAll(PDO::FETCH_ASSOC));}
    /** @param array<mixed> $params */
    private function execute(string $sql,array $params):void{$q=$this->app->db()->pdo()->prepare($sql);$q->execute($params);}
}
