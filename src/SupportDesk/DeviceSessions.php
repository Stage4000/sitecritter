<?php
declare(strict_types=1);
namespace App\SupportDesk;

use PDO;

/** Support-only persistent devices; never creates a platform-wide login. */
final class DeviceSessions
{
    private readonly \Closure $clock;
    public function __construct(private readonly PDO $db, ?callable $clock=null)
    { $this->clock=$clock === null ? static fn(): int=>time() : \Closure::fromCallable($clock); }

    /** Requires an already authenticated platform user and explicit remember-device action. */
    public function issue(int $user, int $workspace): string
    {
        $fingerprint=$this->member($user,$workspace);
        $now=($this->clock)(); $selector=bin2hex(random_bytes(16)); $secret=bin2hex(random_bytes(32));
        $s=$this->db->prepare('INSERT INTO support_devices
            (selector,secret_hash,user_id,workspace_id,password_fingerprint,expires_at,idle_until,revoked,created_at)
            VALUES (?,?,?,?,?,?,?,0,?)');
        $s->execute([$selector,hash('sha256',$secret),$user,$workspace,$fingerprint,$now+2592000,$now+604800,$now]);
        return $selector.'.'.$secret;
    }

    /** Revalidates active user AND explicit workspace membership every time. */
    public function authenticate(string $token, int $workspace): int
    {
        if (!preg_match('/^([a-f0-9]{32})\.([a-f0-9]{64})$/D',$token,$parts)) {
            throw new SupportError('Sign in required.',401);
        }
        $s=$this->db->prepare('SELECT * FROM support_devices WHERE selector=? AND workspace_id=?');
        $s->execute([$parts[1],$workspace]); $d=$s->fetch(PDO::FETCH_ASSOC); $now=($this->clock)();
        if (!$d || (int)$d['revoked'] || (int)$d['expires_at']<=$now || (int)$d['idle_until']<=$now ||
            !hash_equals($d['secret_hash'],hash('sha256',$parts[2]))) {
            throw new SupportError('Sign in required.',401);
        }
        $fingerprint=$this->member((int)$d['user_id'],$workspace);
        if (!hash_equals($d['password_fingerprint'],$fingerprint)) { $this->revoke($token); throw new SupportError('Sign in again after security change.',401); }
        $u=$this->db->prepare('UPDATE support_devices SET idle_until=? WHERE selector=? AND revoked=0');
        $u->execute([min((int)$d['expires_at'],$now+604800),$parts[1]]);
        return (int)$d['user_id'];
    }

    public function revoke(string $token): void
    {
        if (!preg_match('/^([a-f0-9]{32})\.([a-f0-9]{64})$/D',$token,$p)) { return; }
        $s=$this->db->prepare('UPDATE support_devices SET revoked=1 WHERE selector=? AND secret_hash=?');
        $s->execute([$p[1],hash('sha256',$p[2])]);
    }

    /** Called after an authenticated account change or manager revocation. */
    public function revokeAll(int $user, int $workspace): void
    {
        $s=$this->db->prepare('UPDATE support_devices SET revoked=1 WHERE user_id=? AND workspace_id=?');
        $s->execute([$user,$workspace]);
    }

    private function member(int $user, int $workspace): string
    {
        $s=$this->db->prepare('SELECT m.role,u.password_hash FROM support_members m
            JOIN users u ON u.id=m.user_id JOIN support_workspaces w ON w.id=m.workspace_id
            WHERE m.user_id=? AND m.workspace_id=? AND m.active=1 AND u.is_active=1 AND w.enabled=1');
        $s->execute([$user,$workspace]); $row=$s->fetch(PDO::FETCH_ASSOC);
        if (!$row || !in_array($row['role'],['agent','manager'],true)) { throw new SupportError('Support access denied.',403); }
        return hash('sha256',(string)$row['password_hash']);
    }
}
