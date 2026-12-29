<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use PDOException;

/**
 * Counts only. Visitor details, report reasons and unpublished articles stay in
 * their own workspaces. Each read rechecks the session owner and live service.
 *
 * @phpstan-type Site array{service:int,name:string,address:?string,counts:array<string,int>}
 */
final class DashboardWorkQueues
{
    private const ACTIVE_SERVICES = "(
        SELECT svc.id
        FROM services svc
        JOIN customers owner ON owner.id = svc.customer_id AND owner.status = 'active'
        JOIN users u ON u.customer_id = svc.customer_id AND u.id = :actor AND u.is_active = 1
        JOIN user_roles ur ON ur.user_id = u.id
        JOIN roles role ON role.id = ur.role_id AND role.name = 'customer'
        WHERE svc.customer_id = :customer AND u.auth_generation = :generation
          AND svc.service_type = 'website_hosting' AND svc.status = 'active'
          AND svc.parent_hold_service_id IS NULL AND svc.parent_service_id IS NULL
          AND TRIM(COALESCE(svc.suspension_reason, '')) = ''
          AND NOT EXISTS (SELECT 1 FROM user_roles ar JOIN roles r ON r.id = ar.role_id
                          WHERE ar.user_id = u.id AND r.name = 'admin')
    )";

    private const MESSAGES = 'SELECT w.id, w.service_id, COUNT(*) AS amount
        FROM websites w JOIN website_form_submissions m ON m.website_id = w.id'
        . FormService::RECEIPT_PAGE_JOIN . ' WHERE w.service_id IN ' . self::ACTIVE_SERVICES
        . ' AND m.inbox_archived_at IS NULL AND m.inbox_reviewed_at IS NULL AND ' . FormService::RECEIPT_SCOPE
        . ' GROUP BY w.id, w.service_id';

    private const REPORTS = 'SELECT w.id, w.service_id, COUNT(*) AS amount'
        . ForumReportService::QUEUE_JOINS . ' WHERE w.service_id IN ' . self::ACTIVE_SERVICES
        . ' AND p.builder_enabled <> 0 AND w.builder_enrolled = 1 AND COALESCE(d.is_resolved, 0) = 0
            GROUP BY w.id, w.service_id';

    private const APPROVALS = 'SELECT ow.id, ow.service_id, COUNT(*) AS amount'
        . BlogApprovalInbox::INBOX_JOINS . ' WHERE ow.service_id IN ' . self::ACTIVE_SERVICES
        . ' AND s.website_id = ow.id AND s.service_id = os.id AND s.customer_id = os.customer_id
            AND op.builder_enabled <> 0 AND ow.builder_enrolled = 1 AND ('
        . BlogApprovalInbox::INBOX_STATE . ") = 'needs_review' GROUP BY ow.id, ow.service_id";

    /**
     * One grouped read per applicable workspace, regardless of the number of sites.
     * Intersect with the dashboard's filtered service/website pairs before display.
     *
     * @param array<mixed> $user
     * @param array<array<mixed>> $services
     * @return array{sites:list<Site>,partial:bool,unavailable?:list<string>}
     */
    public static function forCustomer(PDO $pdo, array $user, array $services, string $search, string $status): array
    {
        $empty = ['sites' => [], 'partial' => false];
        $customer = PlatformSuperAdmin::id($user['customer_id'] ?? null);
        $actor = PlatformSuperAdmin::id($user['id'] ?? null);
        $roles = $user['roles'] ?? null;
        if ($customer === null || $actor === null || !PlatformSuperAdmin::isDirectSession()
            || !is_array($roles) || !in_array('customer', $roles, true) || in_array('admin', $roles, true)
            || ($status !== '' && $status !== DashboardWebsiteFilter::bucket('active'))) {
            return $empty;
        }

        $health = new SiteHealthChecklist();
        $sites = [];
        $builderSites = [];
        foreach ($services as $service) {
            $id = PlatformSuperAdmin::id($service['id'] ?? null);
            $site = $service['website'] ?? null;
            if ($id === null || !is_array($site) || ($service['status'] ?? null) !== 'active'
                || ($service['service_type'] ?? null) !== 'website_hosting'
                || $health->deliveryHeld($service) || isset($service['parent_service_id'])
                || PlatformSuperAdmin::id($service['customer_id'] ?? null) !== $customer
                || PlatformSuperAdmin::id($site['service_id'] ?? null) !== $id
                || ($website = PlatformSuperAdmin::id($site['id'] ?? null)) === null
                || !DashboardServiceSearch::matches($service, $search)) {
                continue;
            }
            $name = trim((string) ($site['name'] ?? ''));
            if ($name === '') {
                $name = trim((string) ($service['name'] ?? ''));
            }
            $sites[$website] = [
                'service' => $id,
                'name' => $name !== '' ? $name : 'Website #' . $id,
                'address' => DashboardServiceSearch::matchingDomain($service, $search)
                    ?? DashboardServiceSearch::matchingDomain($service, ''),
                'counts' => [],
            ];
            if (BuilderEnrollmentPolicy::allows($service)) {
                $builderSites[$website] = true;
            }
        }
        if ($sites === []) {
            return $empty;
        }

        $queries = ['messages' => self::MESSAGES];
        if ($builderSites !== []) {
            $queries += ['reports' => self::REPORTS, 'approvals' => self::APPROVALS];
        }
        $unavailable = [];
        foreach ($queries as $key => $sql) {
            try {
                $query = $pdo->prepare($sql);
                $query->execute(['customer' => $customer, 'actor' => $actor, 'generation' => (int) ($user['auth_generation'] ?? 0)]);
                /** @var list<array{id:int|string,service_id:int|string,amount:int|string}> $counts */
                $counts = $query->fetchAll(PDO::FETCH_ASSOC);
            } catch (PDOException) {
                // A workspace migration in progress must not disable billing or site access.
                $unavailable[] = $key;
                continue;
            }
            foreach ($counts as $row) {
                $website = (int) $row['id'];
                if (isset($sites[$website]) && $sites[$website]['service'] === (int) $row['service_id']
                    && ($key === 'messages' || isset($builderSites[$website]))) {
                    $sites[$website]['counts'][$key] = (int) $row['amount'];
                }
            }
        }
        $waiting = array_filter($sites, static fn (array $site): bool => $site['counts'] !== []);
        usort($waiting, static fn (array $a, array $b): int =>
            array_sum($b['counts']) <=> array_sum($a['counts']) ?: $a['service'] <=> $b['service']);

        $result = ['sites' => $waiting, 'partial' => $unavailable !== []];
        if ($unavailable !== []) {
            $result['unavailable'] = $unavailable;
        }
        return $result;
    }
}
