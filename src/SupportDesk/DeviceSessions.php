<?php
declare(strict_types=1);
namespace App\SupportDesk;

use PDO;

/** Opaque, support-only sessions. Never creates a platform-wide login. */
final class DeviceSessions
{
    public const CLEAR_COOKIE = '__Secure-sc-support=; Max-Age=0; Path=/support-api.php; Secure; HttpOnly; SameSite=Strict';
    private const TABLES = ['users', 'support_workspaces', 'support_members', 'support_devices'];
    private readonly \Closure $clock;

    public function __construct(private readonly PDO $db, ?callable $clock = null)
    { $this->clock = $clock === null ? static fn (): int => time() : \Closure::fromCallable($clock); }

    /** Trusted internal caller must already have authenticated the user. Web enrollment uses enroll(). */
    public function issue(int $user, int $workspace): string
    {
        return Transaction::run($this->db, function () use ($user, $workspace): string {
            $this->lockUser($user);
            return $this->create($user, $workspace);
        }, self::TABLES);
    }

    public function enroll(int $user, int $workspace, string $password): string
    {
        return Transaction::run($this->db, function () use ($user, $workspace, $password): string {
            $this->confirmPassword($user, $password);
            return $this->create($user, $workspace);
        }, self::TABLES);
    }

    private function create(int $user, int $workspace): string
    {
        $fingerprint = $this->member($user, $workspace);
        $now = ($this->clock)(); $selector = bin2hex(random_bytes(16)); $secret = bin2hex(random_bytes(32));
        $s = $this->db->prepare('INSERT INTO support_devices
            (selector,secret_hash,user_id,workspace_id,password_fingerprint,expires_at,idle_until,revoked,created_at)
            VALUES (?,?,?,?,?,?,?,0,?)');
        $s->execute([$selector, hash('sha256', $secret), $user, $workspace, $fingerprint, $now + 2592000, $now + 604800, $now]);
        return $selector . '.' . $secret;
    }

    /** Rechecks user, membership, workspace and security fingerprint under the revocation lock. */
    public function authenticate(string $token, int $workspace): int
    {
        $parts = $this->parts($token);
        $row = $this->device($parts[0], $workspace);
        if ($row === null) { throw new SupportError('Sign in required.', 401); }
        $result = Transaction::run($this->db, function () use ($parts, $row, $workspace): int|SupportError {
            $this->lockUser((int) $row['user_id']);
            $d = $this->device($parts[0], $workspace);
            if ($d === null || !hash_equals((string) $d['secret_hash'], hash('sha256', $parts[1]))) {
                return new SupportError('Sign in required.', 401);
            }
            $now = ($this->clock)();
            if ((int) $d['revoked'] || (int) $d['expires_at'] <= $now || (int) $d['idle_until'] <= $now) {
                return new SupportError('Sign in required.', 401);
            }
            try { $fingerprint = $this->member((int) $d['user_id'], $workspace); }
            catch (SupportError $error) {
                $this->setRevoked($parts[0]);
                return $error; // Commit revocation even when membership is later restored.
            }
            if (!hash_equals((string) $d['password_fingerprint'], $fingerprint)) {
                $this->setRevoked($parts[0]);
                return new SupportError('Sign in again after a security change.', 401);
            }
            $s = $this->db->prepare('UPDATE support_devices SET idle_until=? WHERE selector=? AND revoked=0');
            $s->execute([min((int) $d['expires_at'], $now + 604800), $parts[0]]);
            return (int) $d['user_id'];
        }, self::TABLES);
        if ($result instanceof SupportError) { throw $result; }
        return $result;
    }

    /** Discover only the workspace already bound to a fully revalidated device.
     * @return array{user_id:int,workspace_id:int}
     */
    public function discover(string $token): array
    {
        $parts = $this->parts($token);
        $row = $this->device($parts[0]);
        if ($row === null) { throw new SupportError('Sign in required.', 401); }
        $workspace = (int) $row['workspace_id'];
        return ['user_id' => $this->authenticate($token, $workspace), 'workspace_id' => $workspace];
    }

    /** Public handles and timestamps only; no secrets, hashes, user IDs or foreign workspace names.
     * @return array{devices:list<array<string,mixed>>,has_more:bool,cursor:string}
     */
    public function listing(int $user, string $currentToken = '', string $before = '', string $expiry = 'all'): array
    {
        if ($before !== '' && !preg_match('/\A[a-f0-9]{32}\z/D', $before)) { throw new SupportError('Invalid device cursor.'); }
        $whereExpiry = match ($expiry) {
            'all' => '',
            'unexpired' => ' AND d.expires_at>? AND d.idle_until>?',
            'expired' => ' AND (d.expires_at<=? OR d.idle_until<=?)',
            default => throw new SupportError('Invalid device expiry filter.', 400),
        };
        return Transaction::run($this->db, function () use ($user, $currentToken, $before, $whereExpiry): array {
            $this->lockUser($user);
            $current = $this->currentSelector($user, $currentToken);
            /** @var int $now */
            $now = ($this->clock)();
            $s = $this->db->prepare("SELECT d.selector,d.created_at,d.expires_at,d.idle_until,
                CASE WHEN m.active=1 AND m.role IN ('agent','manager') AND w.enabled=1 THEN w.name
                     ELSE 'Unavailable workspace' END AS workspace_name
                FROM support_devices d LEFT JOIN support_members m ON m.workspace_id=d.workspace_id AND m.user_id=d.user_id
                LEFT JOIN support_workspaces w ON w.id=d.workspace_id
                WHERE d.user_id=? AND d.revoked=0 AND (?='' OR d.selector<?)" . $whereExpiry . " ORDER BY d.selector DESC LIMIT 101");
            $s->bindValue(1, $user, PDO::PARAM_INT);
            $s->bindValue(2, $before, PDO::PARAM_STR);
            $s->bindValue(3, $before, PDO::PARAM_STR);
            if ($whereExpiry !== '') {
                $s->bindValue(4, $now, PDO::PARAM_INT);
                $s->bindValue(5, $now, PDO::PARAM_INT);
            }
            $s->execute(); $rows = $s->fetchAll(PDO::FETCH_ASSOC);
            $more = count($rows) > 100; $rows = array_slice($rows, 0, 100);
            $devices = [];
            $cursor = '';
            foreach ($rows as $d) {
                $cursor = (string) $d['selector'];
                $devices[] = ['id'=>$cursor, 'workspace'=>(string) $d['workspace_name'],
                    'created_at'=>(int) $d['created_at'], 'expires_at'=>(int) $d['expires_at'],
                    'idle_until'=>(int) $d['idle_until'],
                    'expired'=>(int) $d['expires_at'] <= $now || (int) $d['idle_until'] <= $now,
                    'current'=>$current !== '' && hash_equals($current, $cursor)];
            }
            return ['devices'=>$devices, 'has_more'=>$more, 'cursor'=>$cursor];
        }, self::TABLES);
    }

    public function revokeOwned(int $user, string $selector, string $password): void
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/D', $selector)) { throw new SupportError('Device not found.', 404); }
        Transaction::run($this->db, function () use ($user, $selector, $password): void {
            $this->confirmPassword($user, $password);
            $s = $this->db->prepare('SELECT selector FROM support_devices WHERE selector=? AND user_id=?' . $this->lock());
            $s->execute([$selector, $user]);
            if (!$s->fetchColumn()) { throw new SupportError('Device not found.', 404); }
            $this->setRevoked($selector);
        }, ['users', 'support_devices']);
    }

    public function revokeOthers(int $user, string $currentToken, string $password): int
    {
        return Transaction::run($this->db, function () use ($user, $currentToken, $password): int {
            $this->confirmPassword($user, $password);
            $keep = $this->currentSelector($user, $currentToken);
            $s = $this->db->prepare('UPDATE support_devices SET revoked=1 WHERE user_id=? AND revoked=0 AND selector<>?');
            $s->execute([$user, $keep]);
            return $s->rowCount();
        }, self::TABLES);
    }

    public function revoke(string $token): void
    {
        try { $parts = $this->parts($token); } catch (SupportError) { return; }
        $d = $this->device($parts[0]);
        if ($d === null) { return; }
        Transaction::run($this->db, function () use ($d, $parts): void {
            $this->lockUser((int) $d['user_id']);
            $s = $this->db->prepare('UPDATE support_devices SET revoked=1 WHERE selector=? AND secret_hash=?');
            $s->execute([$parts[0], hash('sha256', $parts[1])]);
        }, ['users', 'support_devices']);
    }

    /** Trusted membership/security hook, not a caller-supplied account ID. */
    public function revokeAll(int $user, int $workspace): void
    {
        $this->revokeUser($user, $workspace);
    }

    /** The platform remains installable without optional support tables. Failures after installation propagate. */
    public function revokeForPlatformLogout(int $user): void
    {
        $sql = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='support_devices'"
            : "SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='support_devices'";
        $probe = $this->db->query($sql);
        if (!$probe instanceof \PDOStatement) { throw new \RuntimeException('Support installation could not be verified.'); }
        if ((int) $probe->fetchColumn() === 0) { return; }
        $this->revokeUser($user);
    }

    private function revokeUser(int $user, ?int $workspace = null): void
    {
        Transaction::run($this->db, function () use ($user, $workspace): void {
            $this->lockUser($user);
            $s = $this->db->prepare('UPDATE support_devices SET revoked=1 WHERE user_id=?' . ($workspace === null ? '' : ' AND workspace_id=?'));
            $s->execute($workspace === null ? [$user] : [$user, $workspace]);
        }, ['users', 'support_devices']);
    }

    /** @return array<string,mixed> */
    private function lockUser(int $user): array
    {
        $s = $this->db->prepare('SELECT id,is_active,password_hash FROM users WHERE id=?' . $this->lock());
        $s->execute([$user]);
        return $s->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    private function confirmPassword(int $user, string $password): void
    {
        $row = $this->lockUser($user);
        if ($password === '' || strlen($password) > 1024 || !(bool) ($row['is_active'] ?? false)
            || !password_verify($password, (string) ($row['password_hash'] ?? ''))) {
            throw new SupportError('Current password was not accepted. Try again or sign in again.', 422);
        }
    }

    private function member(int $user, int $workspace): string
    {
        $s = $this->db->prepare("SELECT m.role,u.password_hash,w.customer_id FROM support_members m
            JOIN users u ON u.id=m.user_id JOIN support_workspaces w ON w.id=m.workspace_id
            WHERE m.user_id=? AND m.workspace_id=? AND m.active=1 AND u.is_active=1 AND w.enabled=1 AND (u.customer_id=w.customer_id OR (u.customer_id IS NULL AND w.customer_id IS NULL))" . $this->lock());
        $s->execute([$user, $workspace]); $row = $s->fetch(PDO::FETCH_ASSOC);
        if (!$row || !in_array($row['role'], ['agent', 'manager'], true)) { throw new SupportError('Support access denied.', 403); }
        return hash('sha256', $row['password_hash'] . "\0" . $row['role'] . "\0" . ($row['customer_id'] ?? 'in-house'));
    }

    private function currentSelector(int $user, string $token): string
    {
        try { $parts = $this->parts($token); } catch (SupportError) { return ''; }
        $d = $this->device($parts[0]); $now = ($this->clock)();
        if ($d === null || (int) $d['user_id'] !== $user || (int) $d['revoked'] || (int) $d['expires_at'] <= $now
            || (int) $d['idle_until'] <= $now || !hash_equals((string) $d['secret_hash'], hash('sha256', $parts[1]))) { return ''; }
        try { $fingerprint = $this->member($user, (int) $d['workspace_id']); }
        catch (SupportError) { return ''; }
        return hash_equals((string) $d['password_fingerprint'], $fingerprint) ? $parts[0] : '';
    }

    /** @return array<string,mixed>|null */
    private function device(string $selector, ?int $workspace = null): ?array
    {
        $s = $this->db->prepare('SELECT * FROM support_devices WHERE selector=?' . ($workspace === null ? '' : ' AND workspace_id=?') . $this->lock());
        $s->execute($workspace === null ? [$selector] : [$selector, $workspace]);
        return $s->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** @return array{string,string} */
    private function parts(string $token): array
    {
        if (!preg_match('/\A([a-f0-9]{32})\.([a-f0-9]{64})\z/D', $token, $parts)) { throw new SupportError('Sign in required.', 401); }
        return [$parts[1], $parts[2]];
    }
    private function setRevoked(string $selector): void
    { $s = $this->db->prepare('UPDATE support_devices SET revoked=1 WHERE selector=?'); $s->execute([$selector]); }
    private function lock(): string
    { return $this->db->inTransaction() && $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : ''; }
}
