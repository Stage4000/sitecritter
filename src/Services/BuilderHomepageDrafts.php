<?php
declare(strict_types=1);
namespace App\Services;

use App\Application;
use DomainException;
use PDO;
use RuntimeException;

final class BuilderHomepageDrafts
{
    public function __construct(private readonly Application $app) {}

    /**
     * Read the authorized directory, never the submitted checkbox. Let owners
     * repair incomplete sites that have no single saved homepage at /.
     *
     * @return array{id: int, canSwitch: bool}|null
     */
    public static function established(mixed $pages): ?array
    {
        if (!is_array($pages)) {
            return null;
        }
        $id = null;
        $canSwitch = false;
        foreach ($pages as $page) {
            if (!is_array($page)) {
                return null;
            }
            $root = ($page['slug'] ?? null) === '/';
            $home = !empty($page['is_homepage']);
            $saved = (int) ($page['current_revision_id'] ?? 0) > 0;
            if (!$root && !$home) {
                $canSwitch = $canSwitch || $saved;
                continue;
            }
            if (!$root || !$home || !$saved || $id !== null || (int) ($page['id'] ?? 0) < 1) {
                return null;
            }
            $id = (int) $page['id'];
        }
        return $id === null ? null : ['id' => $id, 'canSwitch' => $canSwitch];
    }

    /**
     * Reassign an established Builder homepage in one draft-only transaction.
     *
     * @psalm-api Called by the authenticated homepage switch form.
     */
    public function switchDraftHomepage(int $customer, int $service, int $actor, int $home, int $homeRevision,
        int $target, int $targetRevision, string $oldHomeAddress): void
    {
        if ($customer < 1 || $service < 1 || $actor < 1 || $home < 1 || $target < 1 || $home === $target
            || $homeRevision < 1 || $targetRevision < 1 || !self::isHomepageSwitchAddress($oldHomeAddress)) {
            throw new DomainException('Choose the listed pages and type an unused page address such as /our-story.');
        }
        $pdo = $this->app->db()->pdo();
        BuilderDraftTransaction::run($pdo, function () use ($pdo,$customer,$service,$actor,$home,$homeRevision,$target,$targetRevision,$oldHomeAddress): void {
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            PaidAccessActor::requireCurrent($pdo,$actor,$customer,$lock);
            $site = self::lockSite($pdo,$customer,$service,$lock);

            $roots = $pdo->prepare("SELECT id,slug,is_homepage FROM website_pages WHERE website_id = ? AND (slug = '/' OR is_homepage = 1) ORDER BY id LIMIT 2" . $lock);
            $roots->execute([$site]);
            $root = $roots->fetch(PDO::FETCH_ASSOC);
            if (!is_array($root) || $roots->fetch(PDO::FETCH_ASSOC) !== false
                || ($root['slug'] ?? null) !== '/' || !in_array($root['is_homepage'] ?? null,[1,'1'],true)) {
                throw new DomainException('This website does not have exactly one saved homepage at /. Check its page addresses in Builder.');
            }
            $roots->closeCursor();
            if ((int) ($root['id'] ?? 0) !== $home) {
                throw new DomainException('The saved homepage changed. Reopen Builder to review the latest pages.');
            }
            $previous = self::homepageSwitchSource($pdo,$site,$home,$homeRevision,$lock);
            $next = self::homepageSwitchSource($pdo,$site,$target,$targetRevision,$lock);
            if (!self::isHomepageSwitchAddress($next['slug'])) {
                throw new DomainException('The new homepage needs a saved page at its own valid address.');
            }
            $this->app->managedContentPaths()->assertServicePages($service, [['slug'=>'/'],['slug'=>$previous['slug']],['slug'=>$next['slug']],['slug'=>$oldHomeAddress]]);
            $occupied = $pdo->prepare('SELECT id FROM website_pages WHERE website_id = ? AND slug = ? LIMIT 1' . $lock);
            $occupied->execute([$site,$oldHomeAddress]);
            if ($occupied->fetchColumn() !== false) { throw new DomainException('Another saved page already uses that address.'); }

            self::moveHomepageDraft($pdo,$site,$home,$homeRevision,$previous['number'],$oldHomeAddress,false);
            self::moveHomepageDraft($pdo,$site,$target,$targetRevision,$next['number'],'/',true);

            $event = $pdo->prepare('INSERT INTO service_events (service_id,event_type,message,created_at) VALUES (?, ?, ?, NOW())');
            $event->execute([$service, 'builder_homepage_draft_switched', 'The saved Builder homepage was changed. The selected release was not changed.']);
            $this->app->audit()->log($actor,'builder.homepage_draft_switched','website_page',$target,
                ['service_id'=>$service,'previous_home_id'=>$home,'previous_home_new_address'=>$oldHomeAddress,'new_home_previous_address'=>$next['slug']]);
            PaidAccessActor::requireCurrent($pdo,$actor,$customer,$lock);
        });
    }

    private static function lockSite(PDO $pdo, int $customer, int $service, string $lock): int
    {
        // Match ordinary draft saves: the website lock comes before the page/revision locks.
        $query = $pdo->prepare("SELECT w.id FROM websites w INNER JOIN services s ON s.id=w.service_id
            INNER JOIN customers c ON c.id=s.customer_id INNER JOIN plans p ON p.id=s.plan_id
            WHERE s.id = ? AND s.customer_id = ? AND c.status = 'active' AND s.service_type = 'website_hosting'
            AND p.builder_enabled <> 0 AND w.builder_enrolled=1 ORDER BY w.id LIMIT 2" . $lock);
        $query->execute([$service,$customer]);
        $site = filter_var($query->fetchColumn(),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if ($site === false || $query->fetchColumn() !== false) {
            throw new DomainException('The website editor is unavailable.');
        }
        $query->closeCursor();
        return $site;
    }

    private static function isHomepageSwitchAddress(string $slug): bool
    {
        return strlen($slug) <= 190 && preg_match('~\A/(?:[a-z0-9]+(?:-[a-z0-9]+)*/)*[a-z0-9]+(?:-[a-z0-9]+)*\z~D',$slug) === 1;
    }

    /** @return array{slug:string,number:int} */
    private static function homepageSwitchSource(PDO $pdo, int $site, int $pageId, int $expected, string $lock): array
    {
        $query = $pdo->prepare('SELECT p.slug,p.current_revision_id,r.content_json AS current_content_json,
                (SELECT MAX(rr.revision_number) FROM website_page_revisions rr WHERE rr.page_id=p.id) AS latest_revision_number
            FROM website_pages p INNER JOIN website_page_revisions r ON r.id=p.current_revision_id AND r.page_id=p.id
            WHERE p.website_id=? AND p.id=?' . $lock);
        $query->execute([$site,$pageId]);
        $page = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($page) || (int) ($page['current_revision_id'] ?? 0) !== $expected) {
            throw new DomainException('A saved page changed. Reopen Builder to review the latest drafts.');
        }
        $raw = $page['current_content_json'] ?? null;
        /** @var mixed $schema */
        $schema = is_string($raw) ? json_decode($raw,true) : null;
        $slug = $page['slug'] ?? null;
        if (!is_array($schema) || !is_array($schema['sections'] ?? null) || !is_string($slug)) {
            throw new DomainException('A saved page could not be verified. Open and review it in Builder first.');
        }
        if (BuilderPageAccess::policy($schema) !== null) {
            throw new DomainException('Both pages must be set to Everyone before switching the homepage.');
        }
        return ['slug'=>$slug,'number'=>(int) ($page['latest_revision_number'] ?? 0) + 1];
    }

    private static function moveHomepageDraft(PDO $pdo, int $site, int $page, int $oldRevision, int $version, string $slug, bool $homepage): void
    {
        $copy = $pdo->prepare('INSERT INTO website_page_revisions (page_id,revision_number,content_json,created_at)
            SELECT page_id,:version,content_json,NOW() FROM website_page_revisions WHERE page_id = :page AND id = :revision');
        $copy->execute(['version'=>$version,'page'=>$page,'revision'=>$oldRevision]);
        if ($copy->rowCount() !== 1) { throw new RuntimeException('A saved page revision could not be preserved. No homepage change was saved.'); }
        $newRevision = (int) $pdo->lastInsertId();
        $update = $pdo->prepare('UPDATE website_pages SET slug = ?, is_homepage = ?, current_revision_id = ?, updated_at = NOW()
            WHERE id = ? AND website_id = ? AND current_revision_id = ?');
        $update->execute([$slug,(int) $homepage,$newRevision,$page,$site,$oldRevision]);
        if ($newRevision < 1 || $update->rowCount() !== 1) {
            throw new RuntimeException('A saved page changed during the switch. No homepage change was saved.');
        }
    }
}
