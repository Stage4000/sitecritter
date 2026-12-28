<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use JsonException;
use PDO;
use RuntimeException;

/**
 * Selects verified Blog generations only for a trusted reserved root and checked Builder site.
 *
 * @phpstan-type BlogBinding array{websiteId:int,serviceId:int,customerId:int,name:string,origin:string,builderReleaseId:string,builderAppearance:array{name:string,accent:string,footer_text:string}|null}
 * @psalm-type BlogBinding = array{websiteId:int,serviceId:int,customerId:int,name:string,origin:string,builderReleaseId:string,builderAppearance:array{name:string,accent:string,footer_text:string}|null}
 * @phpstan-type CheckedEnvelope array{id:string,manifestJson:string,files:array<string,string>,snapshot:array<mixed>,builderReleaseId:string}
 * @psalm-type CheckedEnvelope = array{id:string,manifestJson:string,files:array<string,string>,snapshot:array<mixed>,builderReleaseId:string}
 */
final class BlogCheckedPublication
{
    private const MAX_BYTES = 6291456;
    private const MAX_ENVELOPE = 16777216;
    private const MAX_HTML = 524288;
    private const MAX_FILES = 1 + (3 + BlogArticleBody::MAX_IMAGES) * BlogReleaseRenderer::MAX_ARTICLES;

    public function __construct(private readonly Application $app) {}

    /** Only offer the cross-workspace handoff in the customer's own session.
     * @param array<mixed> $user
     */
    public function canGuideOwner(array $user): bool
    {
        $roles = (array) ($user['roles'] ?? []);
        return in_array('customer', $roles, true)
            && array_intersect($roles, ['admin', 'support', 'support_agent']) === []
            && ($user['support_mode'] ?? null) !== 'admin_switch'
            && !array_key_exists(CustomerSupportGrants::SESSION_KEY, $_SESSION ?? [])
            && !$this->app->auth()->inCustomerSupport();
    }

    // Presence only. Never load an article snapshot on the website review route,
    // or treat a head as proof of delivery. An unavailable lookup is not "none".
    public function hasSelection(int $customer, int $service): ?bool
    {
        try {
            return $this->row('SELECT 1 FROM services s JOIN websites w ON w.service_id=s.id
                JOIN website_blog_release_heads h ON h.website_id=w.id
                WHERE s.id=:service AND s.customer_id=:customer LIMIT 1',
                ['service' => $service, 'customer' => $customer]) !== null;
        } catch (\PDOException) {
            return null;
        }
    }

    public function available(int $customer, int $service): bool
    {
        if (!BuilderService::usesCheckedReleases($this->app, $service)) {
            return false;
        }
        try {
            $this->binding($customer, $service);
            return true;
        } catch (RuntimeException|\DomainException|\JsonException) {
            return false;
        }
    }

    /** @return array{generation:int,candidate:array<string,mixed>} */
    public function reviewWebsiteChange(int $customer, int $service, int $actor): array
    {
        return $this->write($customer, $service, $actor, function (array $binding, array $head): array {
            $next = $this->withApprovedArticles($binding, $head['release']);
            return ['generation' => $head['generation'], 'candidate' => $this->ownerReviewCandidate($next)];
        });
    }

    public function confirmWebsiteChange(int $customer, int $service, int $actor, int $generation, string $expected): void
    {
        $this->write($customer, $service, $actor, function (array $binding, array $head) use ($actor, $generation, $expected): void {
            $this->requireGeneration($head['generation'], $generation);
            $next = $this->withApprovedArticles($binding, $head['release']);
            if (!hash_equals($expected, $next['id'])) {
                throw new BlogConflict('The website or Blog changed. Check the selected releases again.');
            }
            $this->selectCandidate($binding, $next, $generation, $actor, retainedFrom: $head['release']);
        });
    }

    /**
     * Always start from the locked head. Never accept a historical release ID,
     * article revision, layout or image supplied by the browser or a draft.
     * @param BlogBinding $binding
     * @return CheckedEnvelope
     */
    private function withApprovedArticles(array $binding, ?string $current): array
    {
        if ($current === null) {
            throw new BlogConflict('No Blog release is selected. Check the Blog before continuing.');
        }
        $old = $this->load($binding, $current);
        if ($binding['builderReleaseId'] === $old['builderReleaseId']) {
            throw new BlogConflict('The selected Blog already matches this website release.');
        }
        $snapshot = $old['snapshot'];
        if (!is_array($snapshot['website'] ?? null) || !is_array($snapshot['publication'] ?? null)
            || !is_array($snapshot['publication']['layout'] ?? null) || $binding['builderAppearance'] === null) {
            throw new BlogConflict('These older releases need a full review. Preview a saved article to get started.');
        }
        $snapshot['website']['name'] = $binding['name'];
        $snapshot['publication']['theme'] = self::websiteTheme($binding['builderAppearance']);
        // assemble only takes referenced, digest-verified images from the old files.
        return $this->assemble($binding, $snapshot, $old['files']);
    }

    /** @param array{name:string,accent:string,footer_text:string}|null $appearance
     * @return array{source?:string,accent:string,footer_text:string}
     */
    private static function websiteTheme(?array $appearance): array
    {
        return $appearance === null ? ['accent' => '#124a83', 'footer_text' => ''] : [
            'source' => 'builder', 'accent' => $appearance['accent'], 'footer_text' => $appearance['footer_text'],
        ];
    }

    /** @return array<mixed> */
    public function ownerReview(int $customer, int $service, int $actor, int $article, int $revision, ?string $target,
        ?DateTimeImmutable $clock = null): array
    {
        $now = self::utcTime($clock);
        return $this->write($customer, $service, $actor, function (array $binding, array $head) use ($article, $revision, $target, $now): array {
            $history = $this->query('SELECT id,created_at FROM website_blog_checked_releases
                WHERE website_id=:site ORDER BY created_at DESC,id DESC LIMIT 12', ['site' => $binding['websiteId']])->fetchAll(PDO::FETCH_ASSOC);
            $review = ['generation' => $head['generation'], 'current' => $head['release'], 'currentState' => null, 'currentLayout' => null,
                'history' => $history, 'candidate' => null, 'blocked' => null];
            if ($head['release'] !== null) {
                try {
                    $current = $this->load($binding, $head['release']);
                    $this->requireBuilderGeneration($binding, $current);
                    $review['currentLayout'] = $current['snapshot']['publication']['layout'] ?? null;
                    $review['currentState'] = 'verified';
                } catch (BlogConflict) {
                    $review['currentState'] = 'builder-changed';
                } catch (RuntimeException|\DomainException|\JsonException) {
                    $review['currentState'] = 'unverified';
                }
            }
            try {
                if ($target === null) {
                    $release = $this->candidate($binding, $head['release'], $article, $revision);
                } else {
                    if ($target === $head['release']) {
                        throw new BlogConflict('This release is already selected.');
                    }
                    $release = $this->load($binding, $target);
                    $this->requireBuilderGeneration($binding, $release);
                }
                $review['candidate'] = $this->ownerReviewCandidate($release);
            } catch (BlogConflict|\DomainException $error) {
                $review['blocked'] = $error->getMessage();
            } catch (RuntimeException|\JsonException) {
                $review['blocked'] = 'This release could not be verified. Check the saved draft and its photo, or choose a different previous release.';
            }
            $site = $binding['websiteId'];
            $plan = $this->app->blog()->publicationPlan($site, $article, true);
            $schedule = $this->scheduleRecord($site, $article);
            $candidateId = is_string($review['candidate']['id'] ?? null) ? $review['candidate']['id'] : '';
            $review['schedule'] = $schedule === null ? null : $this->describeSchedule($schedule, $plan, $revision, $head,
                $target === null ? $candidateId : null, $now);
            $review['schedulePlan'] = $target === null && $plan !== null && !$plan['cancelled']
                && $plan['articleRevision'] === $revision && $plan['utc'] > $now
                && ($review['schedule']['status'] ?? null) !== 'scheduled' ? $plan : null;
            return $review;
        }, withSchedule: true);
    }

    /** @param CheckedEnvelope $release
     * @return array<string,mixed>
     */
    private function ownerReviewCandidate(array $release): array
    {
        /** @var mixed $manifest */
        $manifest = json_decode($release['manifestJson'], true, 512, JSON_THROW_ON_ERROR);
        $snapshot = $release['snapshot'];
        $selected = $snapshot['selected'] ?? null;
        $published = $snapshot['published'] ?? null;
        if (!is_array($manifest) || !is_string($manifest['origin'] ?? null)
            || !is_array($selected) || !is_array($published) || !array_is_list($published)) {
            throw new RuntimeException('The checked Blog review metadata is invalid.');
        }

        $selectedRow = $this->ownerReviewRow($selected);
        $content = $selected['content'] ?? null;
        if (!is_array($content) || !is_string($content['summary'] ?? null) ||
            (!is_string($content['body'] ?? null) && !is_array($content['body'] ?? null))) {
            throw new RuntimeException('The checked Blog article text could not be verified.');
        }
        $inlineMedia = $selected['inline_media'] ?? [];
        if (!is_array($inlineMedia)) {
            throw new RuntimeException('The checked Blog article media could not be verified.');
        }

        $appearance = is_array($manifest['appearance'] ?? null) ? $manifest['appearance'] : [];
        $theme = is_array($appearance['theme'] ?? null) ? $appearance['theme'] : [];
        $websiteAppearance = null;
        if (($theme['source'] ?? null) === 'builder') {
            $website = $snapshot['website'] ?? null;
            if (!is_array($website) || !is_string($website['name'] ?? null)
                || !is_string($theme['accent'] ?? null) || !is_string($theme['footer_text'] ?? null)) {
                throw new RuntimeException('The checked Blog appearance could not be verified.');
            }
            $websiteAppearance = ['name' => $website['name'], 'accent' => $theme['accent'], 'footer_text' => $theme['footer_text']];
        }

        return ['id' => $release['id'], 'origin' => $manifest['origin'], 'layout' => $appearance['layout'] ?? null,
            'topics' => $manifest['topics'] ?? [], 'websiteAppearance' => $websiteAppearance,
            'article' => ['title' => $selectedRow['title'], 'revision' => $selectedRow['revision'],
                'summary' => $content['summary'], 'body' => $content['body'],
                'inlinePhotos' => array_column($inlineMedia, 'path', 'asset_id')],
            'articles' => [$selectedRow, ...array_map($this->ownerReviewRow(...), $published)]];
    }

    /** @return array{title:string,revision:int,path:string,photo:?string} */
    private function ownerReviewRow(mixed $entry): array
    {
        $content = is_array($entry) ? ($entry['content'] ?? null) : null;
        if (!is_array($entry) || !is_int($entry['revision'] ?? null) || !is_array($content)
            || !is_string($content['title'] ?? null) || !is_string($content['slug'] ?? null)) {
            throw new RuntimeException('A checked Blog review article has invalid metadata.');
        }
        $media = is_array($entry['media'] ?? null) ? $entry['media'] : [];
        return ['title' => $content['title'], 'revision' => $entry['revision'],
            'path' => '/blog/' . $content['slug'] . '/',
            'photo' => is_string($media['path'] ?? null) ? $media['path'] : null];
    }

    /** @return array{id:string,generation:int} */
    public function prepare(int $customer, int $service, int $actor, int $article, int $revision): array
    {
        return $this->write($customer, $service, $actor, function (array $binding, array $head) use ($article, $revision): array {
            $release = $this->candidate($binding, $head['release'], $article, $revision);
            return ['id' => $release['id'], 'generation' => $head['generation']];
        });
    }

    public function select(int $customer, int $service, int $actor, int $article, int $revision, int $generation, string $expected): string
    {
        return $this->write($customer, $service, $actor, function (array $binding, array $head) use ($actor, $article, $revision, $generation, $expected): string {
            $release = $this->approvedCandidate($binding, $head, $article, $revision, $generation, $expected);
            return $this->selectCandidate($binding, $release, $generation, $actor);
        });
    }

    /** @param array{version:int,utc:string} $reviewedPlan */
    public function schedule(int $customer, int $service, int $actor, int $article, int $revision, int $generation, string $expected,
        array $reviewedPlan, ?DateTimeImmutable $clock = null): void
    {
        $this->write($customer, $service, $actor, function (array $binding, array $head) use ($actor, $article, $revision, $generation, $expected, $reviewedPlan, $clock): void {
            $site = $binding['websiteId'];
            $plan = $this->app->blog()->publicationPlan($site, $article, true);
            if ($plan === null || $plan['cancelled'] || $plan['articleRevision'] !== $revision || $plan['utc'] <= self::utcTime($clock)
                || $plan['version'] !== $reviewedPlan['version'] || $plan['utc'] !== $reviewedPlan['utc']) {
                throw new BlogConflict('The planned time changed or passed. Save a future time and review the release again.');
            }
            $release = $this->approvedCandidate($binding, $head, $article, $revision, $generation, $expected);
            $this->encodeRelease($release);
            if ($head['release'] === $expected) {
                throw new BlogConflict('This release is already selected.');
            }
            $values = ['article' => $article, 'approval' => bin2hex(random_bytes(16)), 'site' => $site,
                'service' => $binding['serviceId'], 'customer' => $binding['customerId'], 'actor' => $actor,
                'revision' => $revision, 'plan' => $plan['version'], 'generation' => $generation, 'release' => $expected,
                'due' => self::sqlTime($plan['utc'])];
            if ($this->scheduleRecord($site, $article, true) === null) {
                $this->execute("INSERT INTO website_blog_scheduled_releases
                    (article_id, approval_id, website_id, service_id, customer_id, actor_user_id, article_revision,
                     plan_version, expected_generation, release_id, planned_at_utc, status)
                    VALUES (:article, :approval, :site, :service, :customer, :actor, :revision, :plan, :generation, :release, :due, 'scheduled')", $values);
            } else {
                $this->execute("UPDATE website_blog_scheduled_releases SET approval_id=:approval, service_id=:service,
                    customer_id=:customer, actor_user_id=:actor, article_revision=:revision, plan_version=:plan,
                    expected_generation=:generation, release_id=:release, planned_at_utc=:due, status='scheduled', resolved_at_utc=NULL
                    WHERE website_id=:site AND article_id=:article", $values);
            }
            $this->app->audit()->log($actor, 'blog.checked_release_scheduled', 'website_article', $article,
                ['release_id' => $expected, 'article_revision' => $revision, 'plan_version' => $plan['version'], 'planned_at_utc' => $plan['utc']]);
        }, withSchedule: true);
    }

    /** @return array{selected:int,review:int} */
    public function publishDueSchedules(?DateTimeImmutable $clock = null): array
    {
        $counts = ['selected' => 0, 'review' => 0];
        $bindings = $this->app->config('builder.release_bindings', []);
        if (!is_array($bindings) || $bindings === []) {
            return $counts;
        }
        $now = self::sqlTime(self::utcTime($clock));
        $due = $this->query("SELECT article_id,approval_id,website_id,service_id,customer_id,actor_user_id
            FROM website_blog_scheduled_releases WHERE status='scheduled' AND planned_at_utc<=:now
            ORDER BY planned_at_utc,article_id LIMIT 25", ['now' => $now])->fetchAll(PDO::FETCH_ASSOC);
        foreach ($due as $record) {
            try {
                if ($this->publishScheduled($record, $now)) {
                    $counts['selected']++;
                }
            } catch (RuntimeException | DomainException | JsonException) {
                // A successful selection and its schedule status commit together. Only a still-pending original approval can be held here.
                $held = $this->query("UPDATE website_blog_scheduled_releases SET status='needs_review', resolved_at_utc=:now
                    WHERE article_id=:article AND approval_id=:approval AND status='scheduled'",
                    ['now' => $now, 'article' => (int) $record['article_id'], 'approval' => (string) $record['approval_id']]);
                $counts['review'] += $held->rowCount();
            }
        }
        return $counts;
    }

    /** @param array<mixed> $record */
    private function publishScheduled(array $record, string $now): bool
    {
        $actor = (int) $record['actor_user_id'];
        $article = (int) $record['article_id'];
        return $this->write((int) $record['customer_id'], (int) $record['service_id'], $actor,
            function (array $binding, array $head) use ($record, $actor, $article, $now): bool {
                $site = $binding['websiteId'];
                if ($site !== (int) $record['website_id']) {
                    throw new BlogConflict('The website for this schedule changed.');
                }
                $schedule = $this->scheduleRecord($site, $article, true);
                if ($schedule === null || $schedule['approval_id'] !== $record['approval_id']
                    || $schedule['status'] !== 'scheduled' || $schedule['planned_at_utc'] > $now) {
                    return false;
                }
                $plan = $this->app->blog()->publicationPlan($site, $article, true);
                $revision = (int) $schedule['article_revision'];
                if ($plan === null || $plan['cancelled'] || $plan['articleRevision'] !== $revision
                    || $plan['version'] !== (int) $schedule['plan_version'] || self::sqlTime($plan['utc']) !== $schedule['planned_at_utc']) {
                    throw new BlogConflict('The saved publication plan changed.');
                }
                $generation = (int) $schedule['expected_generation'];
                $release = $this->approvedCandidate($binding, $head, $article, $revision, $generation, (string) $schedule['release_id']);
                $this->selectCandidate($binding, $release, $generation, $actor, $plan['utc']);
                $updated = $this->query("UPDATE website_blog_scheduled_releases SET status='selected', resolved_at_utc=:now
                    WHERE article_id=:article AND approval_id=:approval AND status='scheduled'",
                    ['now' => $now, 'article' => $article, 'approval' => (string) $record['approval_id']]);
                if ($updated->rowCount() !== 1) {
                    throw new BlogConflict('The publication approval changed.');
                }
                return true;
            }, withSchedule: true);
    }

    /** @return array<mixed>|null */
    private function scheduleRecord(int $site, int $article, bool $lock = false): ?array
    {
        return $this->row('SELECT * FROM website_blog_scheduled_releases WHERE website_id=:site AND article_id=:article'
            . ($lock ? $this->lock() : ''), ['site' => $site, 'article' => $article]);
    }

    /**
     * @param array<mixed> $schedule
     * @param array{version:int,utc:string,cancelled:bool,localTime:string,timezone:string,articleRevision?:int}|null $plan
     * @param array{release:?string,generation:int} $head
     * @return array{status:string,utc:string,localTime:?string,timezone:?string,resolved:?string,dueWaiting:bool,reviewReason:?string}
     */
    private function describeSchedule(array $schedule, ?array $plan, int $revision, array $head, ?string $candidateId, string $now): array
    {
        $status = (string) $schedule['status'];
        $utc = str_replace(' ', 'T', (string) $schedule['planned_at_utc']) . 'Z';
        $samePlan = $plan !== null && $plan['version'] === (int) $schedule['plan_version'] && $plan['utc'] === $utc;
        $reviewReason = null;
        if ($status !== 'selected' && ($plan === null || $plan['cancelled'])) {
            $status = 'cancelled';
        } elseif ($status === 'scheduled') {
            $reviewReason = match (true) {
                !$samePlan => 'plan_changed',
                $revision !== (int) $schedule['article_revision'] => 'draft_changed',
                $head['generation'] !== (int) $schedule['expected_generation'] => 'selection_changed',
                $candidateId === '' && $candidateId !== $schedule['release_id'] => 'candidate_unverified',
                $candidateId !== null && $candidateId !== $schedule['release_id'] => 'candidate_changed',
                default => null,
            };
            if ($reviewReason !== null) {
                $status = 'needs_review';
            }
        }
        return ['status' => $status, 'utc' => $utc, 'dueWaiting' => $status === 'scheduled' && $utc <= $now,
            'reviewReason' => $reviewReason,
            'localTime' => $plan !== null && $samePlan ? $plan['localTime'] : null,
            'timezone' => $plan !== null && $samePlan ? $plan['timezone'] : null,
            'resolved' => $schedule['resolved_at_utc'] === null ? null : str_replace(' ', 'T', (string) $schedule['resolved_at_utc']) . 'Z'];
    }

    private static function utcTime(?DateTimeImmutable $clock): string
    {
        $zone = new DateTimeZone('UTC');
        return ($clock ?? new DateTimeImmutable('now', $zone))->setTimezone($zone)->format('Y-m-d\TH:i:s\Z');
    }

    private static function sqlTime(string $utc): string
    {
        return str_replace('T', ' ', substr($utc, 0, -1));
    }

    /**
     * @param BlogBinding $binding
     * @param array{release:?string,generation:int} $head
     * @return CheckedEnvelope
     */
    private function approvedCandidate(array $binding, array $head, int $article, int $revision, int $generation, string $expected): array
    {
        $this->requireGeneration($head['generation'], $generation);
        $release = $this->candidate($binding, $head['release'], $article, $revision);
        if (!hash_equals($release['id'], $expected)) {
            throw new BlogConflict('The prepared Blog release changed. Check its current contents before selecting it.');
        }
        return $release;
    }

    /** @param BlogBinding $binding
     * @param CheckedEnvelope $release
     */
    private function selectCandidate(array $binding, array $release, int $generation, int $actor,
        ?string $plannedAt = null, ?string $retainedFrom = null): string
    {
        $article = $release['snapshot']['selected'] ?? null;
        if (!is_array($article) || !is_int($article['id'] ?? null) || !is_int($article['revision'] ?? null)) {
            throw new RuntimeException('The checked Blog release has no selected article identity.');
        }
        $site = $binding['websiteId'];
        $known = $this->row('SELECT id FROM website_blog_checked_releases WHERE website_id=:site AND id=:id',
            ['site' => $site, 'id' => $release['id']]);
        if ($known === null) {
            $this->execute('INSERT INTO website_blog_checked_releases (website_id,id,payload_json,actor_user_id,created_at)
                VALUES (:site,:id,:payload,:actor,NOW())', ['site' => $site, 'id' => $release['id'],
                    'payload' => $this->encodeRelease($release), 'actor' => $actor]);
        } else {
            $this->load($binding, $release['id']);
        }
        $this->setHead($site, $release['id'], $generation);
        $audit = ['release_id' => $release['id'], 'article_id' => $article['id'], 'article_revision' => $article['revision']];
        if ($plannedAt !== null) {
            $audit['scheduled_for_utc'] = $plannedAt;
        }
        if ($retainedFrom !== null) {
            $audit['retained_articles_from'] = $retainedFrom;
        }
        $this->app->audit()->log($actor, 'blog.checked_release_selected', 'website', $site, $audit);
        return $release['id'];
    }

    /** @param CheckedEnvelope $release */
    private function encodeRelease(array $release): string
    {
        $payload = json_encode(['manifest' => $release['manifestJson'], 'snapshot' => $release['snapshot'],
            'files' => array_map('base64_encode', $release['files'])], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (strlen($payload) > self::MAX_ENVELOPE) {
            throw new BlogConflict('This Blog release is too large. Reduce its content and review it again.');
        }
        return $payload;
    }

    /** Read only the bytes of the exact reviewed candidate or a verified previous release.
     * @return array{bytes:string,mime:string} */
    public function previewMedia(int $customer,int $service,int $actor,int $article,int $revision,string $expected,string $filename,?string $previous=null):array
    {
        if(!preg_match('/\A[a-f0-9]{64}\z/D',$expected)||!preg_match('/\A[a-f0-9]{64}\.(png|jpg|gif|webp)\z/D',$filename,$match)
            ||($previous!==null&&!preg_match('/\A[a-f0-9]{64}\z/D',$previous)))throw new DomainException('Reviewed photo unavailable.');
        return $this->write($customer,$service,$actor,function(array $binding,array $head)use($article,$revision,$expected,$filename,$previous,$match):array {
            $release=$previous===null?$this->candidate($binding,$head['release'],$article,$revision):$this->load($binding,$previous);
            $this->requireBuilderGeneration($binding,$release);
            if(!hash_equals($expected,$release['id']))throw new BlogConflict('The reviewed photo or article changed.');
            $bytes=$release['files']['blog/media/'.$filename]??null;
            if(!is_string($bytes)||!BlogReleaseMedia::validImage($bytes,$match[1]))throw new DomainException('Reviewed photo unavailable.');
            return ['bytes'=>$bytes,'mime'=>['png'=>'image/png','jpg'=>'image/jpeg','gif'=>'image/gif','webp'=>'image/webp'][$match[1]]];
        });
    }

    public function rollback(int $customer, int $service, int $actor, int $generation, string $target): void
    {
        $this->write($customer, $service, $actor, function (array $binding, array $head) use ($actor, $generation, $target): void {
            $this->requireGeneration($head['generation'], $generation);
            $release = $this->load($binding, $target);
            $this->requireBuilderGeneration($binding, $release);
            $this->setHead($binding['websiteId'], $target, $generation);
            $this->app->audit()->log($actor, 'blog.checked_release_rolled_back', 'website', $binding['websiteId'], ['release_id' => $target]);
        });
    }

    /** Consume with trusted service/customer identity from admission. This method does not admit a request.
     * @return array{id:string,manifestJson:string,files:array<string,string>}|null
     */
    public function selectedDelivery(int $customer, int $service): ?array
    {
        $pdo = $this->app->db()->pdo();
        if ($pdo->inTransaction() || !$pdo->beginTransaction()) {
            throw new RuntimeException('A verified Blog delivery read could not begin.');
        }
        try {
            $binding = $this->binding($customer, $service);
            $head = $this->head($binding['websiteId']);
            $delivery = null;
            if ($head['release'] !== null) {
                $release = $this->load($binding, $head['release']);
                $this->requireBuilderGeneration($binding, $release);
                $delivery = ['id' => $release['id'], 'manifestJson' => $release['manifestJson'], 'files' => $release['files']];
            }
            if (!$pdo->commit()) {
                throw new RuntimeException('A verified Blog delivery read could not finish.');
            }
            return $delivery;
        } finally {
            $this->rollBackReadIfActive($pdo);
        }
    }

    /** Verified selected versions only, not a live-site availability probe.
     * @return array<int,int>|null
     */
    public function selectedArticleVersions(int $customer, int $service): ?array
    {
        $delivery = $this->selectedDelivery($customer, $service);
        if ($delivery === null) {
            return null;
        }
        /** @var mixed $manifest */
        $manifest = json_decode($delivery['manifestJson'], true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($manifest) || !is_array($manifest['articles'] ?? null)) {
            throw new RuntimeException('The selected article inventory could not be verified.');
        }
        $versions = [];
        foreach ($manifest['articles'] as $entry) {
            if (!is_array($entry) || !is_int($entry['article_id'] ?? null) || !is_int($entry['revision'] ?? null)
                || $entry['article_id'] < 1 || $entry['revision'] < 1 || isset($versions[$entry['article_id']])) {
                throw new RuntimeException('The selected article inventory could not be verified.');
            }
            $versions[$entry['article_id']] = $entry['revision'];
        }
        return $versions;
    }

    private function rollBackReadIfActive(PDO $pdo): void
    {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }

    /** @template T
     * @param callable(array{websiteId:int,serviceId:int,customerId:int,name:string,origin:string,builderReleaseId:string,builderAppearance:array{name:string,accent:string,footer_text:string}|null},array{release:?string,generation:int}): T $operation
     * @return T
     */
    private function write(int $customer, int $service, int $actor, callable $operation, bool $withSchedule = false): mixed
    {
        return BlogTransaction::run($this->app->db()->pdo(), $actor, $customer, function () use ($customer, $service, $operation): mixed {
            $binding = $this->binding($customer, $service, true);
            return $operation($binding, $this->head($binding['websiteId'], true));
        }, withLayout: true, withRelease: true, withSchedule: $withSchedule);
    }

    /** @return array{websiteId:int,serviceId:int,customerId:int,name:string,origin:string,builderReleaseId:string,builderAppearance:array{name:string,accent:string,footer_text:string}|null} */
    private function binding(int $customer, int $service, bool $write = false): array
    {
        $site = $this->row('SELECT w.id,w.name FROM websites w JOIN services s ON s.id=w.service_id
            WHERE s.id=:service AND s.customer_id=:customer' . ($write ? $this->lock() : ''), ['service' => $service, 'customer' => $customer]);
        if ($site === null) {
            throw new \DomainException('This Blog website is unavailable.');
        }
        $website = (int) $site['id'];
        if ($write) {
            // Checked Builder also locks website then page rows before deciding a release.
            $this->query('SELECT id FROM website_pages WHERE website_id=:site ORDER BY id' . $this->lock(), ['site' => $website])->closeCursor();
            $this->query('SELECT id FROM domains WHERE service_id=:service AND is_primary=1' . $this->lock(), ['service' => $service])->closeCursor();
        }
        $paths = $this->app->managedContentPaths();
        $paths->requireReservedRoot($service, '/blog');
        $review = $paths->reviewProposedSubtree($website, $service, $customer, '/blog');
        if ($review === null || $review['collision'] !== null || $review['uncheckablePageId'] !== null) {
            throw new \DomainException('Stored Builder addresses conflict with the Blog reservation.');
        }
        $delivery = (new BuilderRedirectPublication($this->app))->selectedDelivery($customer, $service);
        if ($delivery === null) {
            throw new \DomainException('This Blog requires a verified selected Builder release.');
        }
        $builder = $delivery['artifact'];
        /** @var mixed $manifest */
        $manifest = json_decode($builder['manifestJson'], true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($manifest) || !is_array($manifest['site'] ?? null)
            || !is_string($manifest['site']['origin'] ?? null) || !isset($builder['files']['index.html'])
            || !is_array($manifest['pages'] ?? null) || !in_array('/', array_column($manifest['pages'], 'path'), true)) {
            throw new RuntimeException('The checked Builder home and origin could not be verified.');
        }
        foreach (array_keys($builder['files']) as $file) {
            if ($file === 'blog' || str_starts_with($file, 'blog/')) {
                throw new RuntimeException('A Builder artifact occupies the reserved Blog path.');
            }
        }
        $appearance = BuilderReleaseAssets::approvedAppearance($manifest);
        return ['websiteId' => $website, 'serviceId' => $service, 'customerId' => $customer,
            'name' => $appearance['name'] ?? (string) $site['name'], 'origin' => $manifest['site']['origin'],
            'builderReleaseId' => $builder['id'], 'builderAppearance' => $appearance];
    }

    /**
     * @param array{websiteId?:mixed,serviceId?:mixed,customerId:int,name:string,origin:string,builderReleaseId:string,builderAppearance:array{name:string,accent:string,footer_text:string}|null} $binding
     * @return CheckedEnvelope
     */
    private function candidate(array $binding, ?string $previous, int $article, int $revision): array
    {
        if (!is_int($binding['websiteId'] ?? null) || $binding['websiteId'] < 1
            || !is_int($binding['serviceId'] ?? null) || $binding['serviceId'] < 1) {
            throw new RuntimeException('The saved Blog article has an invalid website or service binding.');
        }
        $source = $this->row('SELECT r.content_json FROM website_articles a JOIN website_article_revisions r
            ON r.article_id=a.id AND r.revision=a.revision WHERE a.website_id=:site AND a.id=:id AND r.revision=:revision' . $this->lock(),
            ['site' => $binding['websiteId'], 'id' => $article, 'revision' => $revision]);
        if ($source === null) {
            throw new BlogConflict('Choose the current saved article revision on this website.');
        }
        $content = json_decode((string) $source['content_json'], true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($content)) {
            throw new RuntimeException('The saved Blog article could not be read.');
        }
        $selected = ['id' => $article, 'revision' => $revision, 'website_id' => $binding['websiteId'], 'content' => $content, 'media' => null];
        $media = [];
        $photoReader = new BlogReleaseMedia($this->app);
        if (($content['asset_id'] ?? null) !== null) {
            if (!is_int($content['asset_id'])) {
                throw new RuntimeException('The article photo identity is invalid.');
            }
            $image = $photoReader->snapshot($content['asset_id'], $binding['websiteId'], $binding['serviceId'], $this->lock());
            $selected['media'] = $image['binding'];
            $media[ltrim($image['binding']['path'], '/')] = $image['bytes'];
        }
        if(is_array($content['body']??null)) {
            $selected['inline_media']=[];
            $inlineIds=BlogArticleBody::imageIds($content['body']);sort($inlineIds,SORT_NUMERIC);
            foreach($inlineIds as $assetId) {
                $image=$photoReader->snapshot($assetId,$binding['websiteId'],$binding['serviceId'],$this->lock());
                $selected['inline_media'][]=$image['binding'];$media[ltrim($image['binding']['path'],'/')]=$image['bytes'];
            }
        }
        $published = [];
        if ($previous !== null) {
            $old = $this->load($binding, $previous);
            foreach (self::snapshotArticles($old['snapshot']) as $record) {
                if ($record['id'] !== $article) {
                    $published[$record['id']] = $record;
                    foreach (self::articleImageReferences($record) as $image) {
                        $file = ltrim($image['path'], '/');
                        if (!isset($old['files'][$file])) {
                            throw new RuntimeException('A previously verified Blog image is missing.');
                        }
                        $media[$file] = $old['files'][$file];
                    }
                }
            }
        }
        ksort($published, SORT_NUMERIC);
        $theme = self::websiteTheme($binding['builderAppearance']);
        return $this->assemble($binding, ['website' => ['id' => $binding['websiteId'], 'service_id' => $binding['serviceId'], 'name' => $binding['name']],
            'publication' => [
                'layout' => $this->app->blog()->savedLayoutForRelease($binding['customerId'], $binding['serviceId']),
                'theme' => $theme,
                'navigation' => [['path' => '/', 'label' => 'Home']],
            ],
            'selected' => $selected, 'published' => array_values($published)], $media);
    }

    /**
     * Return the original immutable article rows, without re-encoding or normalizing them.
     * @param array<mixed> $snapshot
     * @return list<array{id:int,media:mixed,inline_media?:mixed,...}>
     */
    private static function snapshotArticles(array $snapshot): array
    {
        $selected = $snapshot['selected'] ?? null;
        $published = $snapshot['published'] ?? null;
        if (!is_array($selected) || !is_array($published) || !array_is_list($published)) {
            throw new RuntimeException('The Blog article snapshot could not be read.');
        }
        $rows = [];
        foreach ([$selected, ...$published] as $row) {
            if (!is_array($row) || !is_int($row['id'] ?? null) || $row['id'] < 1 || !array_key_exists('media', $row)) {
                throw new RuntimeException('A Blog article snapshot has invalid metadata.');
            }
            $rows[] = $row;
        }
        return $rows;
    }

    /**
     * @param array{media:mixed,inline_media?:mixed,...} $article
     * @return list<array{path:string,sha256:string}>
     */
    private static function articleImageReferences(array $article): array
    {
        $inline = $article['inline_media'] ?? [];
        if (!is_array($inline) || !array_is_list($inline)) {
            throw new RuntimeException('The Blog inline image inventory could not be read.');
        }
        $images = $article['media'] === null ? $inline : [$article['media'], ...$inline];
        $references = [];
        foreach ($images as $image) {
            if (!is_array($image) || !is_string($image['path'] ?? null) || !is_string($image['sha256'] ?? null)) {
                throw new RuntimeException('A Blog image reference could not be read.');
            }
            $references[] = ['path' => $image['path'], 'sha256' => $image['sha256']];
        }
        return $references;
    }

    /**
     * @param array{customerId:int,origin:string,builderReleaseId:string,...} $binding
     * @param array<mixed> $snapshot
     * @param array<string,string> $media
     * @return CheckedEnvelope
     */
    private function assemble(array $binding, array $snapshot, array $media): array
    {
        $artifact = (new BlogReleaseRenderer())->render($snapshot, [
            'customerId' => $binding['customerId'], 'origin' => $binding['origin'], 'builderReleaseId' => $binding['builderReleaseId'],
        ]);
        $requiredMedia = [];
        foreach (self::snapshotArticles($snapshot) as $article) {
            foreach (self::articleImageReferences($article) as $image) {
                $path = ltrim($image['path'], '/');
                $bytes = $media[$path] ?? null;
                if ($bytes === null || !hash_equals($image['sha256'], hash('sha256', $bytes))
                    || !BlogReleaseMedia::validImage($bytes, pathinfo($path, PATHINFO_EXTENSION))) {
                    throw new RuntimeException('The immutable Blog image bytes could not be verified.');
                }
                $requiredMedia[$path] = $bytes;
            }
        }
        $files = $artifact['files'] + $requiredMedia;
        ksort($files, SORT_STRING);
        if (array_sum(array_map('strlen', $files)) > self::MAX_BYTES) {
            throw new RuntimeException('The checked Blog release exceeds the six-megabyte limit.');
        }
        /** @var mixed $manifest */
        $manifest = json_decode($artifact['manifestJson'], true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($manifest)) {
            throw new RuntimeException('The rendered Blog release manifest could not be read.');
        }
        $manifest['snapshot_sha256'] = self::snapshotHash($snapshot);
        $manifest['files'] = array_map(static fn (string $bytes): array => ['sha256' => hash('sha256', $bytes), 'size' => strlen($bytes)], $files);
        $json = json_encode($manifest, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        return ['id' => hash('sha256', $json), 'manifestJson' => $json, 'files' => $files, 'snapshot' => $snapshot,
            'builderReleaseId' => $binding['builderReleaseId']];
    }

    /**
     * @param BlogBinding $binding
     * @return CheckedEnvelope
     */
    private function load(array $binding, string $id): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $id)) {
            throw new RuntimeException('The Blog release identity is invalid.');
        }
        $row = $this->row('SELECT payload_json FROM website_blog_checked_releases WHERE website_id=:site AND id=:id
            AND LENGTH(payload_json)<=:limit', ['site' => $binding['websiteId'], 'id' => $id, 'limit' => self::MAX_ENVELOPE]);
        if ($row === null) {
            throw new RuntimeException('The checked Blog release is unavailable.');
        }
        $data = json_decode((string) $row['payload_json'], true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data) || !is_string($data['manifest'] ?? null) || !hash_equals($id, hash('sha256', $data['manifest']))
            || !is_array($data['snapshot'] ?? null) || !is_array($data['files'] ?? null) || count($data['files']) > self::MAX_FILES) {
            throw new RuntimeException('The checked Blog release envelope is invalid.');
        }
        $manifest = json_decode($data['manifest'], true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($manifest)
            || !in_array($manifest['format'] ?? null, [BlogReleaseRenderer::CHECKED_FORMAT, BlogReleaseRenderer::TOPIC_ARCHIVE_FORMAT, BlogReleaseRenderer::STRUCTURED_FORMAT], true)
            || ($manifest['website_id'] ?? null) !== $binding['websiteId'] || ($manifest['service_id'] ?? null) !== $binding['serviceId']
            || ($manifest['customer_id'] ?? null) !== $binding['customerId'] || ($manifest['origin'] ?? null) !== $binding['origin']
            || !is_string($manifest['builder_release_id'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $manifest['builder_release_id'])
            || !is_string($manifest['snapshot_sha256'] ?? null)
            || !hash_equals($manifest['snapshot_sha256'], self::snapshotHash($data['snapshot']))) {
            throw new RuntimeException('The checked Blog release no longer belongs to this site and origin.');
        }
        $paths = $this->approvedPaths($manifest, $data['snapshot']);
        $files = $this->approvedFiles($paths, $manifest['files'] ?? null, $data['files']);
        // The approved manifest authorizes these exact bytes. Current templates are used only to build a new candidate.
        return ['id' => $id, 'manifestJson' => $data['manifest'], 'files' => $files, 'snapshot' => $data['snapshot'],
            'builderReleaseId' => $manifest['builder_release_id']];
    }

    /**
     * @param array<mixed> $manifest
     * @param array<mixed> $snapshot
     * @return array<string,?string> File path to the bound media digest, or null for HTML.
     */
    private function approvedPaths(array $manifest, array $snapshot): array
    {
        $selected = $snapshot['selected'] ?? null;
        $published = $snapshot['published'] ?? null;
        $website = $snapshot['website'] ?? null;
        $appearance = $snapshot['publication'] ?? null;
        if (!is_array($website) || ($website['id'] ?? null) !== $manifest['website_id']
            || ($website['service_id'] ?? null) !== $manifest['service_id'] || !is_string($website['name'] ?? null)
            || !is_array($selected) || !is_array($published) || !array_is_list($published)
            || count($published) >= BlogReleaseRenderer::MAX_ARTICLES
            || !is_array($appearance) || $appearance !== ($manifest['appearance'] ?? null)
            || ($selected['id'] ?? null) !== ($manifest['selected_article_id'] ?? null)
            || ($selected['revision'] ?? null) !== ($manifest['selected_revision'] ?? null)) {
            throw new RuntimeException('The approved Blog snapshot metadata does not match its manifest.');
        }
        $layout = BlogReleaseRenderer::approvedLayout($appearance);
        $paths = ['blog/index.html' => null];
        $articles = [];
        $snapshots = [$selected, ...$published];
        foreach ($snapshots as $article) {
            if (!is_array($article) || !is_int($article['id'] ?? null) || $article['id'] < 1
                || isset($articles[$article['id']]) || !is_int($article['revision'] ?? null) || $article['revision'] < 1
                || ($article['website_id'] ?? null) !== $manifest['website_id'] || !is_array($article['content'] ?? null)
                || !array_key_exists('media', $article)) {
                throw new RuntimeException('An approved Blog article binding is invalid.');
            }
            $slug = $article['content']['slug'] ?? null;
            if (!is_string($slug) || strlen($slug) > 150 || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)
                || in_array($slug, ['index', 'manifest', 'media'], true) || array_key_exists('blog/' . $slug . '/index.html', $paths)) {
                throw new RuntimeException('An approved Blog article path is invalid.');
            }
            $paths['blog/' . $slug . '/index.html'] = null;
            $asset = $article['content']['asset_id'] ?? null;
            $media = $article['media'];
            $digest = null;
            if ($asset !== null || $media !== null) {
                if (!is_int($asset) || $asset < 1 || !is_array($media) || ($media['asset_id'] ?? null) !== $asset
                    || ($media['website_id'] ?? null) !== $manifest['website_id'] || ($media['service_id'] ?? null) !== $manifest['service_id']
                    || !is_string($media['path'] ?? null) || !preg_match('~^/blog/media/([a-f0-9]{64})\.(?:png|jpg|gif|webp)$~D', $media['path'], $match)
                    || !is_string($media['sha256'] ?? null) || $media['sha256'] !== $match[1]) {
                    throw new RuntimeException('An approved Blog media binding is invalid.');
                }
                $digest = $media['sha256'];
                $paths[substr($media['path'], 1)] = $digest;
            }
            $body=BlogArticleBody::normalize($article['content']['body']??'');
            if(is_array($body)&&$manifest['format']!==BlogReleaseRenderer::STRUCTURED_FORMAT)throw new RuntimeException('Structured content needs its approved release format.');
            $ids=BlogArticleBody::imageIds($body);sort($ids,SORT_NUMERIC);$inline=$article['inline_media']??[];
            if(!is_array($inline)||!array_is_list($inline)||count($inline)!==count($ids))throw new RuntimeException('The approved inline photo inventory is invalid.');
            $inlineDigests=[];
            foreach($inline as $index=>$image) {
                if(!is_array($image)||($image['asset_id']??null)!==$ids[$index]||($image['website_id']??null)!==$manifest['website_id']
                    ||($image['service_id']??null)!==$manifest['service_id']||!is_string($image['path']??null)
                    ||!preg_match('~^/blog/media/([a-f0-9]{64})\.(?:png|jpg|gif|webp)$~D',$image['path'],$inlineMatch)||!is_string($image['sha256']??null)||$image['sha256']!==$inlineMatch[1]) {
                    throw new RuntimeException('The approved inline photo binding is invalid.');
                }
                $paths[substr($image['path'],1)]=$image['sha256'];$inlineDigests[]=['asset_id'=>$image['asset_id'],'sha256'=>$image['sha256']];
            }
            $entry=['article_id'=>$article['id'],'revision'=>$article['revision'],'media_sha256'=>$digest];
            if($manifest['format']===BlogReleaseRenderer::STRUCTURED_FORMAT)$entry['inline_media']=$inlineDigests;
            $articles[$article['id']]=$entry;
        }
        ksort($articles, SORT_NUMERIC);
        if (array_values($articles) !== ($manifest['articles'] ?? null)) {
            throw new RuntimeException('The approved Blog article inventory does not match its manifest.');
        }
        if (in_array($manifest['format'],[BlogReleaseRenderer::TOPIC_ARCHIVE_FORMAT,BlogReleaseRenderer::STRUCTURED_FORMAT],true)) {
            if ($layout === null) {
                throw new RuntimeException('The approved Blog layout is missing.');
            }
            $topics = $layout['showDetails'] ? (new BlogReleaseRenderer())->topicInventory($snapshots) : [];
            if ($topics !== ($manifest['topics'] ?? null)) {
                throw new RuntimeException('The approved Blog topic inventory does not match its manifest.');
            }
            foreach (array_keys($topics) as $path) {
                $paths[ltrim($path, '/') . 'index.html'] = null;
            }
        } elseif (array_key_exists('topics', $manifest)) {
            throw new RuntimeException('The earlier Blog release format does not include topic archives.');
        }
        return $paths;
    }

    /**
     * @param array<string,?string> $paths
     * @param array<mixed> $encoded
     * @return array<string,string>
     */
    private function approvedFiles(array $paths, mixed $inventory, array $encoded): array
    {
        if (!is_array($inventory) || count($paths) !== count($inventory) || count($paths) !== count($encoded)) {
            throw new RuntimeException('The approved Blog file inventory is invalid.');
        }
        $files = [];
        $total = 0;
        foreach ($inventory as $path => $metadata) {
            if (!is_string($path) || !array_key_exists($path, $paths) || !is_array($metadata)
                || count($metadata) !== 2 || !is_int($metadata['size'] ?? null) || !is_string($metadata['sha256'] ?? null)
                || !is_string($encoded[$path] ?? null)) {
                throw new RuntimeException('An approved Blog file path or metadata entry is invalid.');
            }
            $bytes = base64_decode($encoded[$path], true);
            if ($bytes === false || $bytes === '' || strlen($bytes) !== $metadata['size'] || !hash_equals(hash('sha256', $bytes), $metadata['sha256'])) {
                throw new RuntimeException('An approved Blog file does not match its pinned digest.');
            }
            $digest = $paths[$path];
            if ($digest === null ? (strlen($bytes) > self::MAX_HTML || preg_match('//u', $bytes) !== 1)
                : (!hash_equals($digest, $metadata['sha256']) || !BlogReleaseMedia::validImage($bytes, pathinfo($path, PATHINFO_EXTENSION)))) {
                throw new RuntimeException('An approved Blog file is outside its format or size limits.');
            }
            $total += strlen($bytes);
            if ($total > self::MAX_BYTES) {
                throw new RuntimeException('The approved Blog release exceeds the six-megabyte limit.');
            }
            $files[$path] = $bytes;
        }
        return $files;
    }

    /** @param array<mixed> $snapshot */
    private static function snapshotHash(array $snapshot): string
    {
        return hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * @param BlogBinding $binding
     * @param CheckedEnvelope $release
     */
    private function requireBuilderGeneration(array $binding, array $release): void
    {
        if ($binding['builderReleaseId'] !== $release['builderReleaseId']) {
            throw new BlogConflict('The selected Builder release changed. Prepare and confirm the Blog release again.',
                builderChanged: true);
        }
    }

    /** @return array{release:?string,generation:int} */
    private function head(int $site, bool $lock = false): array
    {
        $row = $this->row('SELECT release_id,generation FROM website_blog_release_heads WHERE website_id=:site' . ($lock ? $this->lock() : ''), ['site' => $site]);
        return ['release' => $row === null ? null : (string) $row['release_id'], 'generation' => (int) ($row['generation'] ?? 0)];
    }

    private function requireGeneration(int $current, int $expected): void
    {
        if ($expected !== $current || $expected >= PHP_INT_MAX - 1) {
            throw new BlogConflict('The selected Blog release changed. Review the current generation before continuing.');
        }
    }

    private function setHead(int $site, string $id, int $expected): void
    {
        $values = ['site' => $site, 'id' => $id, 'generation' => $expected + 1];
        if ($expected === 0) {
            $this->execute('INSERT INTO website_blog_release_heads (website_id,release_id,generation) VALUES (:site,:id,:generation)', $values);
        } else {
            $this->execute('UPDATE website_blog_release_heads SET release_id=:id,generation=:generation WHERE website_id=:site', $values);
        }
    }

    private function lock(): string
    {
        return $this->app->db()->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    }

    /**
     * @param array<string, int|string> $params
     * @return array<mixed>|null
     */
    private function row(string $sql, array $params): ?array
    {
        $row = $this->query($sql, $params)->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    /** @param array<string, int|string> $params */
    private function query(string $sql, array $params): \PDOStatement
    {
        $statement = $this->app->db()->pdo()->prepare($sql);
        foreach ($params as $name => $value) {
            $statement->bindValue($name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $statement->execute();
        return $statement;
    }

    /** @param array<string, int|string> $params */
    private function execute(string $sql, array $params): void
    {
        $this->query($sql, $params)->closeCursor();
    }
}
