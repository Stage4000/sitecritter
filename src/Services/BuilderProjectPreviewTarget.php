<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/** Read-only, current owner/empty-target fence for native project preview. */
final class BuilderProjectPreviewTarget
{
    public function __construct(private readonly Application $app) {}

    /** @return array{name:string,fingerprint:string,available:bool,website:int,checked:bool,storageGb:mixed,storageNotice:?string} */
    public function current(int $customer, int $service, int $actor, ?int $imageBytes = null): array
    {
        $pdo = $this->app->db()->pdo();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver,['mysql','sqlite'],true) || $pdo->inTransaction()
            || $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION || !$pdo->beginTransaction()) {
            throw new RuntimeException('Builder project preview could not verify the target.');
        }
        try {
            $snapshot = $this->inTransaction($pdo,$customer,$service,$actor);
            if ($imageBytes !== null && $snapshot['checked'] && $snapshot['available']) {
                try {
                    WebsiteImageStorageAllowance::assertRoom($pdo,$snapshot['website'],$snapshot['storageGb'],$imageBytes,true);
                } catch (DomainException $error) {
                    $snapshot['storageNotice'] = $error->getMessage();
                } catch (RuntimeException) {
                    $snapshot['storageNotice'] = 'The plan’s image storage allowance could not be verified. Nothing was saved.';
                }
            }
            if (!$pdo->commit()) { throw new RuntimeException('Builder project preview could not confirm the target.'); }
            return $snapshot;
        } catch (Throwable $error) {
            self::rollbackOpen($pdo);
            throw $error;
        }
    }

    /** @return array{name:string,fingerprint:string,available:bool,website:int,checked:bool,storageGb:mixed,storageNotice:?string} */
    public function inTransaction(PDO $pdo, int $customer, int $service, int $actor): array
    {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($pdo !== $this->app->db()->pdo() || !$pdo->inTransaction() || !in_array($driver,['mysql','sqlite'],true)) {
            throw new RuntimeException('A project target requires its own locked owner transaction.');
        }
        $lock = $driver === 'mysql' ? ' FOR UPDATE' : '';
        PaidAccessActor::requireCurrent($pdo,$actor,$customer,$lock);
        $query = $pdo->prepare("SELECT w.id,w.name,w.theme_json,w.publish_status,w.updated_at,s.status,s.service_type,
            w.builder_enrolled,p.builder_enabled,p.storage_gb,
            EXISTS(SELECT 1 FROM website_pages wp WHERE wp.website_id=w.id) AS has_pages,
            EXISTS(SELECT 1 FROM website_assets wa WHERE wa.website_id=w.id) AS has_media,
            EXISTS(SELECT 1 FROM website_articles ba WHERE ba.website_id=w.id) AS has_articles,
            EXISTS(SELECT 1 FROM website_store_products sp WHERE sp.website_id=w.id) AS has_products,
            EXISTS(SELECT 1 FROM import_jobs ij WHERE ij.website_id=w.id) AS has_imports,
            EXISTS(SELECT 1 FROM website_builder_releases wr WHERE wr.website_id=w.id) AS has_releases,
            EXISTS(SELECT 1 FROM website_form_submissions fs WHERE fs.website_id=w.id) AS has_receipts,
            EXISTS(SELECT 1 FROM website_store_estimates se WHERE se.website_id=w.id) AS has_estimates,
            EXISTS(SELECT 1 FROM forum_categories fc WHERE fc.website_id=w.id) AS has_forum,
            EXISTS(SELECT 1 FROM paid_access_member_portals ap WHERE ap.website_id=w.id) AS has_member_portal,
            EXISTS(SELECT 1 FROM website_redirect_drafts d WHERE d.website_id=w.id
                AND (d.revision<>0 OR d.selected_release_id IS NOT NULL)) AS has_redirects
            FROM services s JOIN customers c ON c.id=s.customer_id JOIN plans p ON p.id=s.plan_id
            JOIN websites w ON w.service_id=s.id WHERE s.id=:service AND s.customer_id=:customer AND c.status='active'
            ORDER BY w.id LIMIT 2" . $lock);
        $query->execute(['service'=>$service,'customer'=>$customer]);
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        $row = count($rows) === 1 ? $rows[0] : null;
        if (!is_array($row) || !is_string($row['name'] ?? null) || !BuilderEnrollmentPolicy::allows([
            'service_type'=>$row['service_type'] ?? null,'builder_enabled'=>$row['builder_enabled'] ?? null,
            'website'=>['builder_enrolled'=>$row['builder_enrolled'] ?? null],
        ])) { throw new DomainException('Website unavailable.'); }
        $fresh = ($row['publish_status'] ?? null) === 'draft' && ($row['status'] ?? null) === 'active';
        foreach (['has_pages','has_media','has_articles','has_products','has_imports','has_releases','has_redirects',
            'has_receipts','has_estimates','has_forum','has_member_portal'] as $flag) {
            if (!in_array($row[$flag] ?? null,[0,'0',false],true)) { $fresh = false; }
        }
        /** @var mixed $binding */
        $binding = ((array) $this->app->config('builder.release_bindings', []))[$service] ?? null;
        $website = filter_var($row['id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if ($website === false) { throw new DomainException('Website unavailable.'); }
        $checked = is_array($binding) && (int) ($binding['website_id'] ?? 0) === $website
            && (int) ($binding['customer_id'] ?? 0) === $customer
            && is_string($binding['origin'] ?? null) && str_starts_with($binding['origin'],'https://')
            && filter_var($binding['origin'],FILTER_VALIDATE_URL) !== false;
        $fingerprint = hash('sha256',json_encode([$customer,$service,$actor,$binding,$row],JSON_THROW_ON_ERROR));

        return ['name'=>$row['name'],'fingerprint'=>$fingerprint,'available'=>$fresh,'website'=>$website,'checked'=>$checked,'storageGb'=>$row['storage_gb'] ?? null,'storageNotice'=>null];
    }
    private static function rollbackOpen(PDO $pdo): void
    {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
    }
}
