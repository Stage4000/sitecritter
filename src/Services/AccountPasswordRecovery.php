<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

/** Email ownership proof for platform accounts. The raw token is never persisted. */
final class AccountPasswordRecovery
{
    private readonly \Closure $clock;

    public function __construct(
        private readonly PDO $db,
        private readonly TransactionalEmailService $mail,
        private readonly string $publicUrl,
        private readonly bool $mailEnabled,
        ?callable $clock = null
    ) {
        $this->clock = $clock === null ? static fn (): int => time() : \Closure::fromCallable($clock);
    }

    public function available(): bool
    {
        $parts = parse_url($this->publicUrl);
        return $this->mailEnabled && is_array($parts)
            && ($parts['scheme'] ?? '') === 'https'
            && filter_var($parts['host'] ?? '', FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false
            && (!isset($parts['path']) || $parts['path'] === '/' || $parts['path'] === '')
            && !isset($parts['user']) && !isset($parts['pass'])
            && !isset($parts['query']) && !isset($parts['fragment']);
    }

    /** Keep caller responses identical for known, unknown and inactive addresses. */
    public function request(string $email): void
    {
        if (!$this->available()) return;
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) return;

        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token);
        $s = $this->db->prepare('SELECT id FROM users WHERE email=? AND is_active=1 LIMIT 1');
        $s->execute([$email]);
        $user = (int) $s->fetchColumn();
        if ($user < 1) return;

        $now = ($this->clock)();
        $this->db->beginTransaction();
        try {
            $this->db->prepare('INSERT INTO account_password_resets (token_hash,user_id,expires_at,created_at) VALUES (?,?,?,?)')
                ->execute([$hash, $user, $now + 1800, $now]);
            $this->db->commit();
        } catch (\Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }

        $url = rtrim($this->publicUrl, '/') . '/reset-password?token=' . $token;
        try {
            $this->mail->send($email, 'Reset your SiteCritter password',
                "Use this link to choose a new SiteCritter password. It expires in 30 minutes and works once.\n\n"
                . $url . "\n\nIf you did not request this, you can ignore this email.");
        } catch (\Throwable $error) {
            // A failed delivery must not leave a valid token behind. Do not log its URL.
            $this->db->prepare('DELETE FROM account_password_resets WHERE token_hash=?')->execute([$hash]);
            throw $error;
        }
        // Keep the previous working link if delivery failed; retire it only after the new link was accepted.
        $this->db->prepare('DELETE FROM account_password_resets WHERE user_id=? AND token_hash<>?')->execute([$user, $hash]);
    }

    public function valid(string $token): bool
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/D', $token)) return false;
        $s = $this->db->prepare('SELECT 1 FROM account_password_resets r JOIN users u ON u.id=r.user_id WHERE r.token_hash=? AND r.expires_at>? AND u.is_active=1');
        $s->execute([hash('sha256', $token), ($this->clock)()]);
        return (bool) $s->fetchColumn();
    }

    public function reset(string $token, string $password): bool
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/D', $token) || strlen($password) < 12 || strlen($password) > 1024) return false;
        $hash = hash('sha256', $token);
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $this->db->beginTransaction();
        try {
            $s = $this->db->prepare('SELECT r.user_id FROM account_password_resets r JOIN users u ON u.id=r.user_id WHERE r.token_hash=? AND r.expires_at>? AND u.is_active=1');
            $s->execute([$hash, ($this->clock)()]);
            $user = (int) $s->fetchColumn();
            if ($user < 1) { $this->db->rollBack(); return false; }

            $consume = $this->db->prepare('DELETE FROM account_password_resets WHERE token_hash=? AND expires_at>?');
            $consume->execute([$hash, ($this->clock)()]);
            if ($consume->rowCount() !== 1) { $this->db->rollBack(); return false; }

            $update = $this->db->prepare('UPDATE users SET password_hash=?, auth_generation=auth_generation+1, updated_at=? WHERE id=? AND is_active=1');
            $update->execute([$newHash, gmdate('Y-m-d H:i:s', ($this->clock)()), $user]);
            if ($update->rowCount() !== 1) { $this->db->rollBack(); return false; }
            $this->db->prepare('DELETE FROM account_password_resets WHERE user_id=?')->execute([$user]);
            $this->db->commit();
            return true;
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }
}
