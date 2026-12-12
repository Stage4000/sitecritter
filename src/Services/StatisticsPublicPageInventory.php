<?php
declare(strict_types=1);

namespace App\Services;

use DomainException;
use PDO;
use PDOStatement;

/** Current published public page IDs for the explicitly selected statistics pilot. */
final class StatisticsPublicPageInventory
{
    /** @var int */
    public const MAX_PAGES = 100;
    private const MAX_REVISION_BYTES = 4 * 1024 * 1024;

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

        // One snapshot for all current pins. MySQL normally buffers its
        // entire result, so use a forward-only stream for this private read.
        $mysql=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql';
        $bufferAttribute=$mysql ? self::bufferedQueryAttribute() : null;
        $buffered=$bufferAttribute!==null && (bool)$pdo->getAttribute($bufferAttribute);
        $length=$mysql ? 'OCTET_LENGTH(r.content_json)' : 'LENGTH(CAST(r.content_json AS BLOB))';
        $ids=implode(',',array_fill(0,count($pins),'?'));
        $query=null;
        $out=[];
        if ($bufferAttribute!==null && $buffered && !$pdo->setAttribute($bufferAttribute,false)) {
            throw new DomainException('The public statistics pages could not be read safely.');
        }
        try {
            $query=$pdo->prepare("SELECT p.id,p.published_revision_id,
                CASE WHEN $length <= " . self::MAX_REVISION_BYTES . " THEN r.content_json ELSE NULL END AS content_json
                FROM services s
                JOIN websites w ON w.service_id=s.id
                JOIN website_pages p ON p.website_id=w.id AND p.is_published=1
                JOIN website_page_revisions r ON r.id=p.published_revision_id AND r.page_id=p.id
                WHERE s.id=? AND s.customer_id=? AND s.service_type='website_hosting' AND s.status='active'
                AND w.id=? AND w.builder_enrolled=1 AND w.publish_status='published'
                AND (SELECT COUNT(*) FROM websites current_site WHERE current_site.service_id=s.id)=1
                AND p.id IN ($ids)" . ($locked ? ' FOR UPDATE' : ''));
            if (!$query instanceof PDOStatement || !$query->execute([$service,$customer,$website,...array_keys($pins)])) {
                throw new DomainException('The public statistics page scope could not be verified.');
            }
            while (($row=$query->fetch(PDO::FETCH_ASSOC))!==false) {
                $id=CustomerSupportGrants::id($row['id'] ?? null);
                $revision=CustomerSupportGrants::id($row['published_revision_id'] ?? null);
                if ($id===null || $revision===null || !isset($pins[$id]) || $pins[$id]!==$revision || isset($out[$id])
                    || !is_string($row['content_json'] ?? null) || strlen($row['content_json'])>self::MAX_REVISION_BYTES) { continue; }
                unset($schema);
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
        } finally {
            try {
                if ($query instanceof PDOStatement) { $query->closeCursor(); }
            } finally {
                if ($bufferAttribute!==null && $buffered && !$pdo->setAttribute($bufferAttribute,true)) {
                    throw new DomainException('The application database read mode could not be restored.');
                }
            }
        }
        ksort($out,SORT_NUMERIC);
        return $out;
    }

    private static function bufferedQueryAttribute(): int
    {
        // PHP 8.4+ exposes the driver attribute on Pdo\Mysql. The legacy
        // alias remains useful on supported older PDO MySQL installations.
        $modern='Pdo\Mysql::ATTR_USE_BUFFERED_QUERY';
        $legacy='PDO::MYSQL_ATTR_USE_BUFFERED_QUERY';
        $name=defined($modern) ? $modern : $legacy;
        $attribute=defined($name) ? constant($name) : null;
        if (!is_int($attribute)) {
            throw new DomainException('The public statistics pages could not be read safely.');
        }
        return $attribute;
    }
}
