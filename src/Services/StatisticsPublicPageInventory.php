<?php
declare(strict_types=1);

namespace App\Services;

use DomainException;
use PDO;

/** Current published public page IDs for the explicitly selected statistics pilot. */
final class StatisticsPublicPageInventory
{
    /** @var int */
    public const MAX_PAGES = 100;

    /** @param array<int,int> $pins Page ID to exact published revision ID.
     * @return array<int,int> The subset still tied to the same public revision.
     */
    public static function eligible(PDO $pdo,int $service,int $customer,int $website,array $pins,bool $locked=false): array
    {
        if (min($service,$customer,$website)<1 || count($pins)>self::MAX_PAGES) {
            throw new DomainException('The public statistics page scope could not be verified.');
        }
        if ($pins===[]) { return []; }
        foreach ($pins as $page=>$revision) {
            if ($page<1 || $revision<1) {
                throw new DomainException('Statistics requires an exact published page and revision.');
            }
        }

        // The aggregate file supplies only IDs. Database joins verify the current
        // owner and exact Builder record before even fetching a revision.
        $ids=implode(',',array_fill(0,count($pins),'?'));
        $query=$pdo->prepare("SELECT p.id,p.published_revision_id,r.content_json
            FROM services s
            JOIN websites w ON w.service_id=s.id
            JOIN website_pages p ON p.website_id=w.id AND p.is_published=1
            JOIN website_page_revisions r ON r.id=p.published_revision_id AND r.page_id=p.id
            WHERE s.id=? AND s.customer_id=? AND s.service_type='website_hosting' AND s.status='active'
              AND w.id=? AND w.builder_enrolled=1 AND w.publish_status='published'
              AND (SELECT COUNT(*) FROM websites current_site WHERE current_site.service_id=s.id)=1
              AND p.id IN ($ids)" . ($locked ? ' FOR UPDATE' : ''));
        $query->execute([$service,$customer,$website,...array_keys($pins)]);
        /** @var list<array{ id:mixed,published_revision_id:mixed,content_json:mixed }> $matches */
        $matches=$query->fetchAll(PDO::FETCH_ASSOC);
        $out=[];
        foreach ($matches as $row) {
            $id=CustomerSupportGrants::id($row['id']);
            $revision=CustomerSupportGrants::id($row['published_revision_id']);
            if ($id===null || $revision===null || !isset($pins[$id]) || $pins[$id]!==$revision || isset($out[$id])
                || !is_string($row['content_json']) || strlen($row['content_json'])>4*1024*1024) { continue; }
            /** @var mixed $schema */
            $schema=json_decode($row['content_json'],true,20);
            if (!is_array($schema) || array_is_list($schema) || !is_array($schema['sections']??null)) { continue; }
            try {
                BuilderPageAccess::assertPublic($schema);
            } catch (\RuntimeException) {
                continue;
            }
            $out[$id]=$revision;
        }
        ksort($out,SORT_NUMERIC);
        return $out;
    }
}
