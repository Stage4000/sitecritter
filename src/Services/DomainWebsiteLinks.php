<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * The registration owns its name and renewal. A saved website association
 * never gives the host DNS, mail, billing or publication authority.
 *
 * @phpstan-type Site array{id:int,service:int,name:string,active:bool}
 * @phpstan-type Link array{revision:int,linked:bool,expired:bool,site:?Site}
 */
final class DomainWebsiteLinks
{
    private const CHANGED = 'This registration or website has changed. Review the saved link before trying again.';
    private const REGISTRATION = "
        FROM domain_registration_terms t
        JOIN services reg ON reg.id=t.service_id AND reg.customer_id=t.customer_id
        JOIN domains d ON d.id=t.domain_id AND d.service_id=reg.id AND d.customer_id=t.customer_id
            AND BINARY d.domain_name=BINARY t.domain_name
        JOIN orders o ON o.id=t.order_id AND o.customer_id=t.customer_id
        LEFT JOIN standalone_domain_links l ON l.domain_service_id=t.service_id
        LEFT JOIN services h ON h.id=l.hosting_service_id AND h.customer_id=l.customer_id
            AND h.service_type='website_hosting' AND h.parent_service_id IS NULL
        LEFT JOIN websites w ON w.id=l.website_id AND w.service_id=h.id
        WHERE t.customer_id=? AND t.registrar_provider='simulated'
          AND reg.service_type='domain_service' AND reg.status='simulated' AND reg.parent_service_id IS NULL
          AND o.status='simulated' AND d.is_primary=0 AND d.registrar_status='simulated'
          AND (l.customer_id IS NULL OR l.customer_id=t.customer_id)";

    private const SITE_FIELDS = 'w.id, w.name, h.id AS host, h.service_type, h.status,
        h.suspension_reason, h.parent_hold_service_id';
    private const SITES = 'SELECT ' . self::SITE_FIELDS . "
        FROM services h JOIN websites w ON w.service_id=h.id
        WHERE h.customer_id=? AND h.service_type='website_hosting' AND h.parent_service_id IS NULL";

    public function __construct(private readonly Application $app) {}

    /**
     * @return array{revision:int,linked:bool,expired:bool,site:?Site,choices:list<Site>}
     */
    public function review(int $domain): array
    {
        $owner = (new StandaloneDomainOrder($this->app))->owner();
        $customer = $owner['customer'];
        $link = $this->current($customer, $domain, false);
        $choices = [];
        if (!$link['linked'] && !$link['expired']) {
            $stmt = $this->app->db()->pdo()->prepare(self::SITES . " AND h.status='active' ORDER BY w.name, w.id");
            $stmt->execute([$customer]);
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $site = self::site($row);
                if ($site['active']) {
                    $choices[] = $site;
                }
            }
        }
        return $link + ['choices' => $choices];
    }

    /** @return Link */
    private function current(int $customer, int $domain, bool $lock): array
    {
        $stmt = $this->app->db()->pdo()->prepare(
            'SELECT l.revision, l.hosting_service_id, l.website_id, (t.expires_at <= UTC_TIMESTAMP()) AS expired, '
            . self::SITE_FIELDS . self::REGISTRATION . ' AND t.service_id=?' . ($lock ? ' FOR UPDATE' : '')
        );
        $stmt->execute([$customer, $domain]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new DomainException(self::CHANGED);
        }
        // Retain a way to detach if a site disappears. Never resolve the old
        // ID to a replacement site or disclose a different owner's details.
        $linked = $row['hosting_service_id'] !== null || $row['website_id'] !== null;
        $site = $row['id'] !== null ? self::site($row) : null;
        return ['revision'=>(int) $row['revision'], 'linked'=>$linked, 'expired'=>(bool) $row['expired'], 'site'=>$site];
    }

    private function activeTarget(int $customer, int $host, int $website): bool
    {
        $stmt = $this->app->db()->pdo()->prepare(self::SITES . ' AND h.id=? AND w.id=? LOCK IN SHARE MODE');
        $stmt->execute([$customer, $host, $website]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row !== false && SiteConnectionService::mayOfferCheck($row);
    }

    /**
     * @param array<mixed> $row
     * @return Site
     */
    private static function site(array $row): array
    {
        return ['id'=>(int) $row['id'], 'service'=>(int) $row['host'], 'name'=>(string) $row['name'],
            'active'=>SiteConnectionService::mayOfferCheck($row)];
    }

    /**
     * Saved associations for the exact website. Never add these names to the
     * connected-address list or offer TLS, mailbox or primary-domain actions.
     *
     * @return list<array{service:int,domain:string}>
     */
    public function forWebsite(int $host): array
    {
        $customer = (new StandaloneDomainOrder($this->app))->owner()['customer'];
        $stmt = $this->app->db()->pdo()->prepare('SELECT l.domain_service_id, t.domain_name'
            . self::REGISTRATION . ' AND h.id=? AND w.id IS NOT NULL ORDER BY t.domain_name');
        $stmt->execute([$customer, $host]);
        $names = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $names[] = ['service'=>(int) $row['domain_service_id'], 'domain'=>(string) $row['domain_name']];
        }
        return $names;
    }

    public function link(int $domain, int $revision, int $host, int $website): void
    {
        $this->change($domain, $revision, [$host, $website]);
    }

    public function unlink(int $domain, int $revision): void
    {
        $this->change($domain, $revision, null);
    }

    /** @param array{int,int}|null $target */
    private function change(int $domain, int $revision, ?array $target): void
    {
        $orders = new StandaloneDomainOrder($this->app);
        $this->app->auth()->refreshUser();
        $pdo = $this->app->db()->pdo();
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql' || !$pdo->beginTransaction()) {
            throw new RuntimeException('Website links need transactional storage.');
        }
        try {
            $owner = $orders->owner(true);
            $customer = $owner['customer'];
            $current = $this->current($customer, $domain, true);
            if ($current['revision'] !== $revision || $current['linked'] !== ($target === null)) {
                throw new DomainException(self::CHANGED);
            }
            if ($target !== null && ($current['expired'] || !$this->activeTarget($customer, $target[0], $target[1]))) {
                throw new DomainException(self::CHANGED);
            }
            if ($revision === 0) {
                $write = $pdo->prepare('INSERT INTO standalone_domain_links
                    (hosting_service_id, website_id, domain_service_id, customer_id, revision, updated_at)
                    VALUES (?, ?, ?, ?, 1, UTC_TIMESTAMP())');
                $write->execute([$target[0] ?? null, $target[1] ?? null, $domain, $customer]);
            } else {
                $write = $pdo->prepare('UPDATE standalone_domain_links SET hosting_service_id=?, website_id=?,
                    revision=revision+1, updated_at=UTC_TIMESTAMP()
                    WHERE domain_service_id=? AND customer_id=? AND revision=?');
                $write->execute([$target[0] ?? null, $target[1] ?? null, $domain, $customer, $revision]);
            }
            if ($write->rowCount() !== 1) {
                throw new DomainException(self::CHANGED);
            }
            $action = $target === null ? 'domain.website_unlinked' : 'domain.website_linked';
            $this->app->audit()->log($owner['actor'], $action, 'service', $domain,
                ['revision'=>$revision+1, 'website_id'=>$target[1] ?? null, 'service_id'=>$target[0] ?? null]);
            if (!$pdo->commit()) {
                throw new RuntimeException('Website link could not be confirmed.');
            }
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }
}
