<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;
use RuntimeException;

/** The customer, queued upload and worker must all agree on the drafts being replaced. */
final class BuilderImportTarget
{
    public const PUBLISHED = 'Imports cannot replace previously published pages. Use an empty, unpublished Builder site. Your pages are unchanged.';
    public const REVIEW = 'Review the current drafts and confirm replacement before uploading. No import was queued.';
    public const CHANGED = 'The saved pages or site settings changed. Review them before uploading again. No pages were replaced.';

    /** @param array<mixed> $website */
    public static function published(array $website): bool
    {
        if (($website['publish_status'] ?? null) !== 'draft' || isset($website['published_at'])) {
            return true;
        }
        if (!is_array($website['pages'] ?? null)) {
            return true;
        }
        foreach (array_keys($website['pages']) as $key) {
            if (!is_array($website['pages'][$key]) || !empty($website['pages'][$key]['is_published'])
                || isset($website['pages'][$key]['published_revision_id'])) {
                return true;
            }
        }
        return false;
    }

    /**
     * The import summary holds only this comparison value until the parser's
     * completed summary takes its place. Keep the queue payload exact for cancellation.
     */
    public static function review(Application $app, int $customer, int $service, int $site, string $approval): string
    {
        $target = self::locked($app, $service, $site);
        if ($customer !== $target['customer']) {
            throw new RuntimeException(self::REVIEW);
        }
        if ($approval === '' && !$target['empty']) {
            throw new RuntimeException(self::REVIEW);
        }
        if ($approval !== '' && !hash_equals($target['version'], $approval)) {
            throw new RuntimeException(self::CHANGED);
        }
        return self::receipt($target);
    }

    public static function verify(Application $app, int $service, int $site, mixed $record): void
    {
        $target = self::locked($app, $service, $site);
        // Even an empty site can have changed customers since an unversioned upload.
        if (!is_string($record) || !hash_equals(self::receipt($target), $record)) {
            throw new RuntimeException(self::CHANGED);
        }
    }

    /** @param array{customer:int,version:string,empty:bool} $target */
    private static function receipt(array $target): string
    {
        return json_encode(['reviewed_target' => hash('sha256', $target['customer'] . ':' . $target['version'])], JSON_THROW_ON_ERROR);
    }

    /** @return array{customer:int,version:string,empty:bool} */
    private static function locked(Application $app, int $service, int $site): array
    {
        $pdo = $app->db()->pdo();
        if (!$pdo->inTransaction()) {
            throw new RuntimeException(self::CHANGED);
        }
        $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        if ($lock === '') {
            $pdo->prepare('UPDATE websites SET id=id WHERE id=? AND service_id=?')->execute([$site, $service]);
        }
        $query = $pdo->prepare("SELECT w.id, w.service_id, w.name, w.theme_json, w.publish_status, w.published_at, s.customer_id
            FROM websites w JOIN services s ON w.service_id=s.id JOIN plans p ON p.id=s.plan_id
            WHERE w.id=? AND s.id=? AND s.service_type='website_hosting' AND w.builder_enrolled=1 AND p.builder_enabled=1" . $lock);
        $query->execute([$site, $service]);
        $website = $query->fetch(PDO::FETCH_ASSOC);
        $query->closeCursor();
        if (!is_array($website) || (int) $website['customer_id'] < 1) {
            throw new RuntimeException(self::CHANGED);
        }
        $rows = $pdo->prepare('SELECT id, title, slug, is_homepage, is_published, current_revision_id, published_revision_id, updated_at
            FROM website_pages WHERE website_id=? ORDER BY id' . $lock);
        $rows->execute([$site]);
        $website['pages'] = $rows->fetchAll(PDO::FETCH_ASSOC);
        BuilderService::assertLegacyOutputAllowed($app, $service);
        if (self::published($website)) {
            throw new RuntimeException(self::PUBLISHED);
        }
        return [
            'customer' => (int) $website['customer_id'],
            'version' => BuilderReplacementReview::version($website),
            'empty' => $website['pages'] === [],
        ];
    }
}
