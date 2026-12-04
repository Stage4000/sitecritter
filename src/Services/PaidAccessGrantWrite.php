<?php

declare(strict_types=1);
namespace App\Services;

use App\Application;
use DomainException;
use PDOStatement;
use RuntimeException;

/**
     * Shared single-resource rules used by legacy and reviewed batch owner writes.
     */
final class PaidAccessGrantWrite
{
    private const CURRENT_PUBLICATION=' INNER JOIN paid_access_private_publications pub ON pub.website_id=p.website_id AND pub.page_id=p.id AND pub.generation=p.generation';
    private readonly PaidAccessWebsite $scope;
    public function __construct(private readonly Application $app){$this->scope=new PaidAccessWebsite($app);}
    public static function duration(int $days,string $notice='Choose a duration.'):void {if(!in_array($days,[0,7,30],true)){throw new DomainException($notice);}}
    private function owned():void {if(!$this->app->db()->pdo()->inTransaction()){throw new RuntimeException('Access changes require an owned transaction.');}}
    public function grantPdf(int $website,int $actor,int $member,int $asset,int $days,?int $restoreRevision,int $now):void
    {
        $this->owned();
        self::duration($days);
            $params = ['website' => $website, 'member' => $member, 'asset' => $asset];
            $available = $this->scope->query('SELECT 1 FROM paid_access_members m INNER JOIN paid_access_private_assets a ON a.website_id = m.website_id
                WHERE m.website_id = :website AND m.id = :member AND m.revoked_at IS NULL AND a.id = :asset', $params)->fetchColumn();
            if ($available === false) {
                throw new DomainException('Choose a current member and PDF from this website.');
            }
            $expires = $days === 0 ? null : $now + $days * 86_400;
            if ($restoreRevision === null) {
                // A delayed initial grant cannot restore an expired or revoked record.
                $this->requireChange($this->scope->query('INSERT INTO paid_access_asset_grants (website_id, member_id, asset_id, expires_at)
                    SELECT :website, :member, :asset, :expires WHERE NOT EXISTS (SELECT 1 FROM paid_access_asset_grants
                        WHERE website_id = :prior_website AND member_id = :prior_member AND asset_id = :prior_asset)', $params + [
                    'expires' => $expires, 'prior_website' => $website, 'prior_member' => $member, 'prior_asset' => $asset,
                ]), 'This access record already exists. Reopen the page and review the current download access.');
            } else {
                $this->requireChange($this->scope->query('UPDATE paid_access_asset_grants SET revision = revision + 1, revoked_at = NULL, expires_at = :expires
                    WHERE website_id = :website AND member_id = :member AND asset_id = :asset AND revision = :revision
                        AND (revoked_at IS NOT NULL OR (expires_at IS NOT NULL AND expires_at <= :now))',
                    $params + ['expires' => $expires, 'revision' => $restoreRevision, 'now' => $now]), 'This download access has changed.');
            }
            $this->auditPdf($actor, $website, $restoreRevision === null ? 'download_granted' : 'download_restored', $asset, ['member_id' => $member]);
    }
    public function revokePdf(int $website,int $actor,int $member,int $asset,int $revision,int $now):void
    {
        $this->owned();
            $this->requireChange($this->scope->query('UPDATE paid_access_asset_grants SET revoked_at = :now, revision = revision + 1
                WHERE website_id = :website AND member_id = :member AND asset_id = :asset AND revision = :revision AND revoked_at IS NULL', [
                'now' => $now, 'website' => $website, 'member' => $member, 'asset' => $asset, 'revision' => $revision,
            ]), 'This download access has changed.');
            $this->auditPdf($actor, $website, 'download_revoked', $asset, ['member_id' => $member]);
    }
    public function grantPage(int $website,int $actor,int $page,int $generation,int $member,int $days,?int $restore,int $now):void
    {
        $this->owned();
        self::duration($days);
            $params = $this->requirePublication($website, $page, $generation, $member);
            $params['expires'] = $days === 0 ? null : $now + 86_400 * $days;
            if ($restore === null) {
                $this->changed($this->scope->query('INSERT INTO paid_access_page_grants (website_id, page_id, generation, member_id, expires_at)
                    SELECT :website, :page, :generation, :member, :expires WHERE NOT EXISTS (SELECT 1 FROM paid_access_page_grants
                        WHERE website_id = :old_site AND page_id = :old_page AND generation = :old_generation AND member_id = :old_member)',
                    $params + ['old_site' => $website, 'old_page' => $page, 'old_generation' => $generation, 'old_member' => $member]),
                    'An access record already exists for this member. Review its status below.');
            } else {
                $this->changed($this->scope->query('UPDATE paid_access_page_grants SET expires_at = :expires, revoked_at = NULL, revision = revision + 1
                    WHERE website_id = :website AND page_id = :page AND generation = :generation AND member_id = :member
                        AND revision = :revision AND (revoked_at IS NOT NULL OR (expires_at IS NOT NULL AND expires_at <= :now))',
                    $params + ['revision' => $restore, 'now' => $now]), 'Access changed. Review this member’s current access before restoring it.');
            }
            $this->auditPage($actor, $website, $page, $restore === null ? 'granted' : 'restored', ['generation' => $generation, 'member' => $member]);
    }
    public function revokePage(int $website,int $actor,int $page,int $generation,int $member,int $revision,int $now):void
    {
        $this->owned();
            $params = $this->requirePublication($website, $page, $generation, $member);
            $this->changed($this->scope->query('UPDATE paid_access_page_grants SET revoked_at = :now, revision = revision + 1
                WHERE website_id = :website AND page_id = :page AND generation = :generation AND member_id = :member AND revision = :revision AND revoked_at IS NULL',
                $params + ['revision' => $revision, 'now' => $now]), 'Access changed. Review this member’s current access before removing it.');
            $this->auditPage($actor, $website, $page, 'revoked', ['generation' => $generation, 'member' => $member]);
    }
    /** @return array{website:int,page:int,generation:int,member:int} */
    private function requirePublication(int $website, int $page, int $generation, int $member): array
    {
        $params = ['website' => $website, 'page' => $page, 'generation' => $generation, 'member' => $member];
        $valid = $this->scope->query('SELECT 1 FROM paid_access_private_pages p' . self::CURRENT_PUBLICATION . '
            INNER JOIN paid_access_members m ON m.website_id = p.website_id AND m.id = :member AND m.revoked_at IS NULL
            WHERE p.website_id = :website AND p.id = :page AND p.generation = :generation AND p.is_published = 1', $params)->fetchColumn();
        if ($valid === false) {
            throw new DomainException('The publication or member changed. Open the current page before granting access.', 409);
        }

        return $params;
    }

    private function requireChange(PDOStatement $write,string $notice):void{if($write->rowCount()!==1){throw new DomainException($notice,409);}}
    private function changed(PDOStatement $write,string $notice):void{$this->requireChange($write,$notice);}
    /**
     * @param array<string,int> $details
     */
    private function auditPdf(int $actor,int $website,string $action,int $asset,array $details=[]):void{$this->app->audit()->log($actor,'paid_access.'.$action,'paid_access_private_asset',$asset,['website_id'=>$website]+$details);}
    /**
     * @param array<string,int> $details
     */
    private function auditPage(int $actor,int $website,int $page,string $action,array $details):void{$this->app->audit()->log($actor,'paid_access.private_page_'.$action,'paid_access_private_page',$page,['website_id'=>$website]+$details);}
}
