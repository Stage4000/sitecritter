<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Activity pagination for the service-detail template; never reads across services.
 *
 * @psalm-api
 */
final class ServiceActivity
{
    /**
     * @param array<mixed> $events
     * @return array{categories:array<string,string>, category:string, invalid:bool, page:int, pages:int, count:int, rows:list<array{type:string,message:string,at:string}>}
     */
    public static function browse(array $events, mixed $selected, mixed $page): array
    {
        $categories = [
            ''=>'All activity', 'web'=>'Website and publishing', 'domains'=>'Domains and HTTPS',
            'backup'=>'Backups and recovery', 'billing'=>'Billing', 'mail'=>'Email', 'other'=>'Other updates',
        ];
        $invalid = $selected !== null && (!is_string($selected) || !isset($categories[$selected]));
        $category = $invalid || !is_string($selected) ? '' : $selected;
        $rows = [];
        if (!$invalid) {
            foreach ($events as $event) {
                if (!is_array($event) || !is_string($event['event_type'] ?? null)
                    || !is_string($event['message'] ?? null) || !is_string($event['created_at'] ?? null)) {
                    continue;
                }
                $type = $event['event_type'];
                if ($category === '' || $category === self::category($type)) {
                    $rows[] = ['type'=>ucfirst(str_replace('_',' ', $type)), 'message'=>BackupActivityCopy::display($type,$event['message']), 'at'=>$event['created_at']];
                }
            }
        }
        $pageSize = 15;
        $count = count($rows);
        $pages = max(1, (int) ceil($count / $pageSize));
        $boundedPage = min($pages, CustomerSupportGrants::id($page) ?? 1);
        return [
            'categories'=>$categories, 'category'=>$category, 'invalid'=>$invalid, 'page'=>$boundedPage, 'pages'=>$pages,
            'count'=>$count, 'rows'=>array_slice($rows, ($boundedPage - 1) * $pageSize, $pageSize),
        ];
    }

    private static function category(string $type): string
    {
        return match (true) {
            str_starts_with($type,'backup_'), str_starts_with($type,'website_restore_') => 'backup',
            str_starts_with($type,'dns_'), str_starts_with($type,'domain_'),
                str_starts_with($type,'delegation_'), str_starts_with($type,'ssl_') => 'domains',
            str_starts_with($type,'website_'), str_starts_with($type,'builder_'), str_starts_with($type,'provisioning_') => 'web',
            str_starts_with($type,'subscription_'), str_starts_with($type,'renewal_'),
                str_starts_with($type,'invoice_'), str_starts_with($type,'payment_') => 'billing',
            str_starts_with($type,'mailbox_'), str_starts_with($type,'email_'), str_starts_with($type,'forwarder_') => 'mail',
            default => 'other',
        };
    }
}
