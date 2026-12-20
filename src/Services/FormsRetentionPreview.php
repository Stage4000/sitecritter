<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use PDO;

/** Count only owned saved records; never load or delete message content. */
final class FormsRetentionPreview
{
    public static function cutoff(mixed $value, DateTimeImmutable $now): ?string
    {
        if ($value === null || $value === '') { return null; }
        $date = FormInboxDateRange::fromInput($value, null)?->from;
        if ($date === null || $date > $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d')) {
            throw new DomainException('Choose a valid cutoff date no later than today.');
        }
        return $date;
    }

    /** @return list<array{days:int,before:string}> */
    public static function dateShortcuts(DateTimeImmutable $now): array
    {
        $today = $now->setTimezone(new DateTimeZone('UTC'))->setTime(0, 0);
        $shortcuts = [];
        foreach ([30, 90, 365] as $days) {
            $shortcuts[] = ['days'=>$days, 'before'=>$today->sub(new \DateInterval('P'.$days.'D'))->format('Y-m-d')];
        }
        return $shortcuts;
    }

    /** Return the equivalent inclusive filter without widening an unrepresentable range. */
    public static function historyThrough(?string $cutoff): ?string
    {
        if ($cutoff === null || FormInboxDateRange::fromInput($cutoff,null) === null) { return null; }
        $through = (new DateTimeImmutable($cutoff, new DateTimeZone('UTC')))->modify('-1 day')->format('Y-m-d');
        return FormInboxDateRange::fromInput(null,$through)?->through;
    }

    /**
     * Return to an equivalent cutoff only from an inclusive upper-only date range.
     *
     * @psalm-api Called by the website messages template.
     */
    public static function cutoffForHistory(?FormInboxDateRange $history, DateTimeImmutable $now): ?string
    {
        if ($history === null || $history->from !== null || $history->through === null) { return null; }
        $exclusive = (new DateTimeImmutable($history->through, new DateTimeZone('UTC')))->modify('+1 day')->format('Y-m-d');
        try { return self::cutoff($exclusive, $now); }
        catch (DomainException) { return null; }
    }

    /** @return array{older:int,clear:int,needsReview:int,inbox:int,archive:int,inboxNeedsReview:int,archiveNeedsReview:int} */
    public static function inspect(PDO $pdo, int $service, int $customer, int $actor, ?string $cutoff): array
    {
        $receipt = FormService::RECEIPT_SCOPE;
        // Only terminal, exact delivery evidence is clear. Missing/misbound or
        // unfamiliar evidence remains in review, just like queued or uncertain sends.
        $settled = "d.state IN ('accepted','recorded','disabled','failed_preflight','held','cancelled')";
        $q = $pdo->prepare("SELECT w.id,
            COUNT(CASE WHEN $receipt THEN m.id END) AS older,
            COUNT(CASE WHEN $receipt AND m.inbox_archived_at IS NOT NULL THEN m.id END) AS archive_count,
            COUNT(CASE WHEN $receipt AND $settled THEN m.id END) AS settled_count,
            COUNT(CASE WHEN $receipt AND $settled AND m.inbox_archived_at IS NOT NULL
                THEN m.id END) AS archive_settled_count
            FROM websites w JOIN services s ON s.id=w.service_id
            JOIN users u ON u.customer_id=s.customer_id AND u.id=? AND u.is_active=1
            LEFT JOIN website_form_submissions m ON m.website_id=w.id AND m.created_at<?
            LEFT JOIN website_pages p ON p.id=m.page_id AND p.website_id=w.id
            LEFT JOIN form_delivery_intents d ON d.submission_id=m.id AND d.website_id=w.id
                AND d.service_id=s.id AND d.customer_id=s.customer_id
            WHERE s.id=? AND s.customer_id=? AND s.service_type='website_hosting'
            AND EXISTS(SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=u.id AND r.name='customer')
            AND NOT EXISTS(SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=u.id AND r.name='admin')
            GROUP BY w.id ORDER BY w.id LIMIT 2");
        $q->execute([$actor,$cutoff === null ? null : $cutoff . ' 00:00:00',$service,$customer]);
        $sites = $q->fetchAll(PDO::FETCH_ASSOC);
        if (count($sites) !== 1) { throw new DomainException('Website unavailable.'); }
        $older = (int) $sites[0]['older'];
        $clear = (int) $sites[0]['settled_count'];
        $archive = (int) $sites[0]['archive_count'];
        $archiveNeedsReview = $archive - (int) $sites[0]['archive_settled_count'];
        return ['older'=>$older,'clear'=>$clear,'needsReview'=>$older-$clear,'inbox'=>$older-$archive,'archive'=>$archive,
            'inboxNeedsReview'=>$older-$clear-$archiveNeedsReview,'archiveNeedsReview'=>$archiveNeedsReview];
    }
}
