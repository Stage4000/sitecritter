<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use PDO;

final class PaidAccessDownloads
{
    public const MAX_PDF_BYTES = 1_048_576;
    public const CODE_SECONDS = 1_800;

    private const WRITE_TABLES = ['paid_access_private_assets', 'paid_access_asset_grants'];
    private const ENTITLED_JOINS = PaidAccessWebsite::MEMBER_JOINS . ' INNER JOIN paid_access_asset_grants g ON g.website_id = w.id AND g.member_id = m.id
        INNER JOIN paid_access_private_assets a ON a.website_id = w.id AND a.id = g.asset_id';
    private const ENTITLED = PaidAccessWebsite::CURRENT_MEMBER . ' AND g.revoked_at IS NULL AND (g.expires_at IS NULL OR g.expires_at > :now)';

    private readonly PaidAccessWebsite $scope;

    public function __construct(private readonly Application $app)
    {
        $this->scope = new PaidAccessWebsite($app);
    }

    /** @return array<mixed> */
    public function workspace(int $customer, int $service): array
    {
        $site = $this->scope->ownedSite($customer, $service);
        $website = (int) $site['id'];
        $params = ['website' => $website];
        $portal = $this->scope->ownedPortal($website, $customer, $service);

        return [
            'website' => $site,
            'members' => $this->scope->query('SELECT id, name, revoked_at FROM paid_access_members WHERE website_id = :website ORDER BY id DESC', $params)->fetchAll(PDO::FETCH_ASSOC),
            'assets' => $this->scope->query('SELECT id, label FROM paid_access_private_assets WHERE website_id = :website ORDER BY id DESC', $params)->fetchAll(PDO::FETCH_ASSOC),
            'grants' => $this->scope->query('SELECT g.member_id, g.asset_id, g.revision, g.expires_at, g.revoked_at, m.name, a.label
                FROM paid_access_asset_grants g INNER JOIN paid_access_members m ON m.website_id = g.website_id AND m.id = g.member_id
                INNER JOIN paid_access_private_assets a ON a.website_id = g.website_id AND a.id = g.asset_id
                WHERE g.website_id = :website AND m.revoked_at IS NULL ORDER BY g.member_id DESC, g.asset_id DESC', $params)->fetchAll(PDO::FETCH_ASSOC),
            'portalKey' => $portal === null ? null : (string) $portal['portal_key'],
        ];
    }

    public function createMember(int $customer, int $service, int $actor, mixed $name): int
    {
        $name=PaidAccessMemberWrite::name($name);
        return $this->scope->ownerWrite($customer,$service,$actor,self::WRITE_TABLES,fn(int $website,bool $portal):int=>
            (new PaidAccessMemberWrite($this->app))->create($website,$portal,$customer,$service,$actor,$name));
    }

    public function issueCode(int $customer,int $service,int $actor,int $member):string
    {
        return $this->scope->ownerWrite($customer,$service,$actor,self::WRITE_TABLES,fn(int $website):string=>
            (new PaidAccessMemberWrite($this->app))->code($website,$actor,$member,time()));
    }

    public function revokeMember(int $customer,int $service,int $actor,int $member):void
    {
        $this->scope->ownerWrite($customer,$service,$actor,self::WRITE_TABLES,function(int $website)use($actor,$member):void{
            (new PaidAccessMemberWrite($this->app))->revoke($website,$actor,$member,time());
        });
    }

    public function addPdf(int $customer, int $service, int $actor, mixed $label, string $pdf): void
    {
        $label = $this->label($label, 'Enter a download title up to 120 characters.');
        if (strlen($pdf) > self::MAX_PDF_BYTES || !str_starts_with($pdf, '%PDF-')
            || (new \finfo(FILEINFO_MIME_TYPE))->buffer($pdf) !== 'application/pdf') {
            throw new DomainException('Choose a PDF file up to 1 MB.');
        }

        $this->scope->ownerWrite($customer, $service, $actor, self::WRITE_TABLES, function (int $website, bool $portal) use ($actor, $label, $pdf): void {
            if (!$portal) {
                throw new DomainException('Add a member before uploading a private PDF.');
            }
            $this->scope->query('INSERT INTO paid_access_private_assets (website_id, label, content) VALUES (:website, :label, :content)', [
                'website' => $website, 'label' => $label, 'content' => $pdf,
            ]);
            $this->audit($actor, $website, 'private_pdf_added', (int) $this->app->db()->pdo()->lastInsertId());
        });
    }

    public function grant(int $customer,int $service,int $actor,int $member,int $asset,int $days,?int $restoreRevision=null):void
    {
        PaidAccessGrantWrite::duration($days,'Choose a download access duration.');
        $this->scope->ownerWrite($customer,$service,$actor,self::WRITE_TABLES,function(int $website)use($actor,$member,$asset,$days,$restoreRevision):void{
            (new PaidAccessGrantWrite($this->app))->grantPdf($website,$actor,$member,$asset,$days,$restoreRevision,time());
        });
    }

    public function revokeGrant(int $customer,int $service,int $actor,int $member,int $asset,int $revision):void
    {
        $this->scope->ownerWrite($customer,$service,$actor,self::WRITE_TABLES,function(int $website)use($actor,$member,$asset,$revision):void{
            (new PaidAccessGrantWrite($this->app))->revokePdf($website,$actor,$member,$asset,$revision,time());
        });
    }

    /** @return array<mixed>|null */
    public function portal(string $key): ?array
    {
        return $this->portalSite($key);
    }

    public function redeem(string $key, #[\SensitiveParameter] mixed $code): ?int
    {
        if (!is_string($code) || preg_match('/\A[a-f0-9]{64}\z/D', $code) !== 1) {
            return null;
        }

        return $this->scope->transaction(self::WRITE_TABLES, function (string $lock) use ($key, $code): ?int {
            $site = $this->portalSite($key, $lock);
            if ($site === null) {
                return null;
            }
            $params = ['website' => (int) $site['id'], 'hash' => hash('sha256', $code), 'now' => time()];
            $where = ' WHERE website_id = :website AND code_hash = :hash AND code_expires > :now AND revoked_at IS NULL';
            $member = $this->scope->query('SELECT id FROM paid_access_members' . $where . $lock, $params)->fetchColumn();
            if ($member === false) {
                return null;
            }
            $count = $this->scope->query('UPDATE paid_access_members SET code_hash = NULL, code_expires = NULL' . $where, $params)->rowCount();

            return $count === 1 ? (int) $member : null;
        });
    }

    public function currentMember(string $key, int $member): bool
    {
        return $this->scope->query('SELECT 1' . PaidAccessWebsite::MEMBER_JOINS . ' WHERE ' . PaidAccessWebsite::CURRENT_MEMBER,
            ['portal' => $key, 'member' => $member])->fetchColumn() !== false;
    }

    /** @return list<array<mixed>> */
    public function downloads(string $key, int $member): array
    {
        return array_values($this->scope->query('SELECT a.id, a.label, g.expires_at' . self::ENTITLED_JOINS . ' WHERE ' . self::ENTITLED . ' ORDER BY a.id DESC',
            ['portal' => $key, 'member' => $member, 'now' => time()])->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @return array<mixed>|null */
    public function pdf(string $key, int $member, int $asset, bool $head): ?array
    {
        $columns = $head ? 'LENGTH(a.content) AS length' : 'LENGTH(a.content) AS length, a.content';
        $row = $this->scope->query('SELECT ' . $columns . self::ENTITLED_JOINS . ' WHERE ' . self::ENTITLED . ' AND a.id = :asset',
            ['portal' => $key, 'member' => $member, 'asset' => $asset, 'now' => time()])->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /** @return array<mixed>|null */
    private function portalSite(string $key, string $lock = ''): ?array
    {
        if (preg_match('/\A[a-f0-9]{32}\z/D', $key) !== 1) {
            return null;
        }
        $row = $this->scope->query('SELECT w.id, w.name' . PaidAccessWebsite::PORTAL_JOINS . ' WHERE ' . PaidAccessWebsite::ELIGIBLE . ' AND portal.portal_key = :key' . $lock,
            ['key' => $key])->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    private function label(mixed $value, string $notice): string
    {
        if (!is_string($value) || strlen($value) > 480 || trim($value) === ''
            || preg_match('/\A[^\x00-\x1f\x7f]{1,120}\z/u', $value) !== 1) {
            throw new DomainException($notice);
        }

        return trim($value);
    }

    /** @param array<string, int> $details */
    private function audit(int $actor, int $website, string $action, int $entity, array $details = []): void
    {
        $type = str_starts_with($action, 'member_') ? 'paid_access_member' : 'paid_access_private_asset';
        $this->app->audit()->log($actor, 'paid_access.' . $action, $type, $entity, ['website_id' => $website] + $details);
    }
}
