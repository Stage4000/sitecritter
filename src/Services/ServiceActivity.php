<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

/**
 * Activity pagination for the service-detail template; never reads across services.
 *
 * @phpstan-type ActivityPage array{categories:array<string,string>, counts:array<string,int>, category:string, invalid:bool, unavailable:bool, page:int, pages:int, offset:int, count:int, rows:list<array{category:string,type:string,message:string,at:string}>}
 * @psalm-type ActivityPage = array{categories:array<string,string>, counts:array<string,int>, category:string, invalid:bool, unavailable:bool, page:int, pages:int, offset:int, count:int, rows:list<array{category:string,type:string,message:string,at:string}>}
 * @psalm-api
 */
final class ServiceActivity
{
    private const PAGE_SIZE = 15;
    private const CATEGORIES = [
        ''=>'All activity', 'web'=>'Website & publishing', 'pages'=>'Pages & media',
        'domains'=>'Domains & HTTPS', 'backup'=>'Backups & recovery', 'forms'=>'Forms',
        'billing'=>'Billing', 'mail'=>'Email', 'other'=>'Other updates',
    ];
    private const EXACT_TYPES = [
        'builder_hosting_prepaid'=>'billing', 'builder_coverage_started'=>'billing',
        'raw_hosting_prepaid'=>'billing', 'template_applied'=>'pages', 'asset_uploaded'=>'pages',
        'form_submission_received'=>'forms',
    ];
    private const PREFIXES = [
        'backup' => ['backup_', 'website_restore_'],
        'domains' => ['dns_', 'domain_', 'delegation_', 'ssl_'],
        'web' => ['website_', 'builder_', 'provisioning_', 'site_import_'],
        'pages' => ['page_'],
        'billing' => ['subscription_', 'renewal_', 'invoice_', 'payment_'],
        'mail' => ['mailbox_', 'email_', 'forwarder_', 'mail_forwarder_'],
    ];

    /**
     * @param array<mixed> $events
     * @return ActivityPage
     */
    public static function browse(array $events, mixed $selected, mixed $page): array
    {
        $result = self::selection($selected);
        $rows = [];
        if (!$result['invalid']) {
            foreach ($events as $event) {
                if (!is_array($event) || !is_string($event['event_type'] ?? null)
                    || !is_string($event['message'] ?? null) || !is_string($event['created_at'] ?? null)) {
                    continue;
                }
                $category = self::category($event['event_type']);
                ++$result['counts'][$category];
                if ($result['category'] === '' || $result['category'] === $category) {
                    $rows[] = $event;
                }
            }
        }
        $result = self::window($result, $page);
        foreach (array_slice($rows, $result['offset'], self::PAGE_SIZE) as $event) {
            $result['rows'][] = self::row($event['event_type'], $event['message'], $event['created_at']);
        }
        return $result;
    }

    /**
     * Only one page of activity text is read. Count and page reads each recheck current service ownership.
     * @return ActivityPage
     */
    public static function storedPage(PDO $pdo, int $customerId, int $serviceId, mixed $selected, mixed $page): array
    {
        $result = self::selection($selected);
        if ($result['invalid'] || $customerId < 1 || $serviceId < 1) {
            return $result;
        }
        $from = "FROM service_events e INNER JOIN services s ON s.id = e.service_id
            WHERE s.id = :service AND s.customer_id = :customer";
        // Classify each distinct type just once, even with years of repeated
        // saves. HEX keeps type boundaries exact under case-insensitive collations.
        $category = self::categoryExpression();
        $count = $pdo->prepare("SELECT $category AS activity_group, SUM(e.frequency)
            FROM (SELECT MIN(e.event_type) AS event_type, COUNT(*) AS frequency $from GROUP BY HEX(e.event_type)) e
            GROUP BY activity_group");
        $count->execute(['service'=>$serviceId, 'customer'=>$customerId]);
        /** @var array<string,int|string> $totals */
        $totals = $count->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($totals as $group => $total) {
            $result['counts'][$group] = (int) $total;
        }
        $result = self::window($result, $page);
        if ($result['count'] === 0) {
            return $result;
        }

        if ($result['category'] !== '') {
            $from .= " AND $category = :category";
        }
        $query = $pdo->prepare("SELECT e.event_type, e.message, e.created_at $from ORDER BY e.id DESC LIMIT :limit OFFSET :offset");
        $query->bindValue('service', $serviceId, PDO::PARAM_INT);
        $query->bindValue('customer', $customerId, PDO::PARAM_INT);
        $query->bindValue('limit', self::PAGE_SIZE, PDO::PARAM_INT);
        $query->bindValue('offset', $result['offset'], PDO::PARAM_INT);
        if ($result['category'] !== '') {
            $query->bindValue('category', $result['category']);
        }
        $query->execute();
        /** @var list<array{event_type:string,message:string,created_at:string}> $events */
        $events = $query->fetchAll(PDO::FETCH_ASSOC);
        if ($events === []) {
            // The service or selected page changed between reads; do not show an empty page with a positive count.
            return self::unavailable();
        }
        foreach ($events as $event) {
            $result['rows'][] = self::row($event['event_type'], $event['message'], $event['created_at']);
        }
        return $result;
    }

    /** @return ActivityPage */
    public static function unavailable(): array
    {
        return ['unavailable'=>true] + self::selection(null);
    }

    /** @param array<mixed> $service */
    public static function hasRawPrepayment(array $service): bool
    {
        if (array_key_exists('raw_prepaid_marker_count', $service)) {
            return in_array($service['raw_prepaid_marker_count'], [1, '1'], true);
        }
        $events = is_array($service['events'] ?? null) ? $service['events'] : [];
        return count(array_filter($events, static fn (mixed $event): bool =>
            is_array($event) && ($event['event_type'] ?? null) === 'raw_hosting_prepaid')) === 1;
    }

    /** @return ActivityPage */
    private static function selection(mixed $selected): array
    {
        $invalid = $selected !== null && (!is_string($selected) || !isset(self::CATEGORIES[$selected]));
        return ['categories'=>self::CATEGORIES, 'counts'=>array_fill_keys(array_keys(self::CATEGORIES), 0),
            'category'=>$invalid || !is_string($selected) ? '' : $selected, 'invalid'=>$invalid,
            'unavailable'=>false, 'page'=>1, 'pages'=>1, 'offset'=>0, 'count'=>0, 'rows'=>[]];
    }

    /**
     * @param ActivityPage $result
     * @return ActivityPage
     */
    private static function window(array $result, mixed $page): array
    {
        $result['counts'][''] = array_sum($result['counts']);
        $result['count'] = $result['counts'][$result['category']];
        $result['pages'] = 1 + intdiv(max(0, $result['count'] - 1), self::PAGE_SIZE);
        $result['page'] = min($result['pages'], CustomerSupportGrants::id($page) ?? 1);
        $result['offset'] = ($result['page'] - 1) * self::PAGE_SIZE;
        return $result;
    }

    /** @return array{category:string,type:string,message:string,at:string} */
    private static function row(string $type, string $message, string $at): array
    {
        $message = match (strtolower(trim($type))) {
            'mailbox_failed' => MailboxFailureCopy::SETUP,
            'mailbox_reconciled_failed' => MailboxFailureCopy::STORAGE,
            default => BackupActivityCopy::display($type, $message),
        };
        $title = match (true) {
            str_starts_with($type, 'dns_') => 'DNS ' . str_replace('_', ' ', substr($type, 4)),
            str_starts_with($type, 'ssl_') => 'HTTPS certificate ' . str_replace('_', ' ', substr($type, 4)),
            $type === 'page_saved' => 'Page draft saved',
            $type === 'asset_uploaded' => 'Image uploaded',
            default => ucfirst(str_replace('_', ' ', $type)),
        };
        return ['category'=>self::category($type), 'type'=>$title, 'message'=>$message, 'at'=>$at];
    }

    private static function category(string $type): string
    {
        if (isset(self::EXACT_TYPES[$type])) {
            return self::EXACT_TYPES[$type];
        }
        foreach (self::PREFIXES as $category => $prefixes) {
            foreach ($prefixes as $prefix) {
                if (str_starts_with($type, $prefix)) {
                    return $category;
                }
            }
        }
        return 'other';
    }

    private static function categoryExpression(): string
    {
        $arms = [];
        foreach (self::EXACT_TYPES as $type => $group) {
            $hex = strtoupper(bin2hex($type));
            $arms[] = "WHEN HEX(e.event_type) = '$hex' THEN '$group'";
        }
        foreach (self::PREFIXES as $group => $prefixes) {
            foreach ($prefixes as $prefix) {
                // Compare exact bytes across SQLite and case-insensitive MariaDB collations.
                $length = strlen($prefix);
                $hex = strtoupper(bin2hex($prefix));
                $arms[] = "WHEN HEX(SUBSTR(e.event_type, 1, $length)) = '$hex' THEN '$group'";
            }
        }
        return '(CASE ' . implode(' ', $arms) . " ELSE 'other' END)";
    }
}
