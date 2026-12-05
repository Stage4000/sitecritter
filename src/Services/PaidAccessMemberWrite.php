<?php

declare(strict_types=1);
namespace App\Services;

use App\Application;
use DomainException;
use PDOStatement;
use RuntimeException;

/**
     * Shared existing member mutations. The caller owns the checked owner transaction.
     */
final class PaidAccessMemberWrite
{
    private readonly PaidAccessWebsite $scope;
    public function __construct(private readonly Application $app) { $this->scope=new PaidAccessWebsite($app); }
    public static function name(mixed $value):string
    {
        if(!is_string($value)||strlen($value)>480||trim($value)===''||preg_match('/\A[^\x00-\x1f\x7f]{1,120}\z/u',$value)!==1){throw new DomainException('Enter a member name up to 120 characters.');}
        return trim($value);
    }
    private function owned():void {if(!$this->app->db()->pdo()->inTransaction()){throw new RuntimeException('Member changes require an owned transaction.');}}
    public function create(int $website,bool $portal,int $customer,int $service,int $actor,string $name):int
    {
        $this->owned();
            if (!$portal) {
                $this->scope->query('INSERT INTO paid_access_member_portals (website_id, service_id, customer_id, portal_key)
                    VALUES (:website, :service, :customer, :key)', [
                    'website' => $website, 'service' => $service, 'customer' => $customer, 'key' => bin2hex(random_bytes(16)),
                ]);
            }
            $this->scope->query('INSERT INTO paid_access_members (website_id, name) VALUES (:website, :name)', ['website' => $website, 'name' => $name]);
            $id = (int) $this->app->db()->pdo()->lastInsertId();
            $this->audit($actor, $website, 'member_added', $id);
            return $id;
    }
    public function code(int $website,int $actor,int $member,int $now):string
    {
        $this->owned();
            $code = bin2hex(random_bytes(32));
            $this->requireChange($this->scope->query('UPDATE paid_access_members SET code_hash = :hash, code_expires = :expires
                WHERE website_id = :website AND id = :member AND revoked_at IS NULL', [
                'hash' => hash('sha256', $code), 'expires' => $now + PaidAccessDownloads::CODE_SECONDS, 'website' => $website, 'member' => $member,
            ]), 'This member is unavailable.');
            $this->audit($actor, $website, 'member_code_issued', $member);

            return $code;
    }
    public function revoke(int $website,int $actor,int $member,int $now):void
    {
        $this->owned();
            $this->requireChange($this->scope->query('UPDATE paid_access_members SET revoked_at = :now, code_hash = NULL, code_expires = NULL
                WHERE website_id = :website AND id = :member AND revoked_at IS NULL', [
                'now' => $now, 'website' => $website, 'member' => $member,
            ]), 'This member has already changed.');
            $this->audit($actor, $website, 'member_revoked', $member);
    }
    private function requireChange(PDOStatement $write,string $notice):void {if($write->rowCount()!==1){throw new DomainException($notice,409);}}
    private function audit(int $actor,int $website,string $action,int $member):void {$this->app->audit()->log($actor,'paid_access.'.$action,'paid_access_member',$member,['website_id'=>$website]);}
}
