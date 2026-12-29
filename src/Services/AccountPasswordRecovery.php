<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;
use RuntimeException;

/** Email ownership proof for platform accounts. The raw token is never persisted. */
final class AccountPasswordRecovery
{
    private readonly \Closure $clock;
    private readonly ?\Closure $dispatch;

    public function __construct(
        private readonly PDO $db,
        private readonly TransactionalEmailService $mail,
        private readonly string $publicUrl,
        private readonly bool $mailEnabled,
        ?callable $clock = null,
        ?callable $dispatch = null,
        private readonly string $recoveryKey = ''
    ) {
        $this->clock = $clock === null ? static fn (): int => time() : \Closure::fromCallable($clock);
        $this->dispatch = $dispatch === null ? null : \Closure::fromCallable($dispatch);
    }

    public static function fromApplication(Application $app): self
    {
        return new self(
            $app->db()->pdo(),
            TransactionalEmailService::fromConfig((array) $app->config('notifications', []), (array) $app->config('paths', [])),
            (string) $app->config('url', ''),
            $app->config('notifications.email_transport', 'log') === 'mail',
            null,
            static fn (int $id): int => $app->queue()->dispatch('account.recovery.deliver', ['reset_id' => $id]),
            (string) $app->config('notifications.recovery_key', '')
        );
    }

    public function available(): bool
    {
        $parts = parse_url($this->publicUrl);
        return $this->mailEnabled && $this->dispatch !== null
            && preg_match('/\A[a-f0-9]{64}\z/D', $this->recoveryKey) === 1 && is_array($parts)
            && ($parts['scheme'] ?? '') === 'https'
            && filter_var($parts['host'] ?? '', FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false
            && (!isset($parts['path']) || $parts['path'] === '/' || $parts['path'] === '')
            && !isset($parts['user']) && !isset($parts['pass'])
            && !isset($parts['query']) && !isset($parts['fragment']);
    }

    /** Missing sender configuration blocks new requests without invalidating a link already issued. */
    public function canRequest(): bool
    {
        return $this->available() && $this->mail->hasNativeSender();
    }

    /** Keep caller responses identical for known, unknown and inactive addresses. */
    public function request(string $email): void
    {
        if (!$this->canRequest()) return;
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) return;

        $s = $this->db->prepare('SELECT id FROM users WHERE email=? AND is_active=1 LIMIT 1');
        $s->execute([$email]);
        $user = (int) $s->fetchColumn();
        if ($user < 1) return;

        $nonce = bin2hex(random_bytes(32));
        $hash = hash('sha256', $this->token($nonce, $user));
        $now = ($this->clock)();
        $this->db->beginTransaction();
        try {
            $this->db->prepare("INSERT INTO account_password_resets (token_hash,request_nonce,requested_email_hash,delivery_state,user_id,expires_at,created_at) VALUES (?,?,?,'queued',?,?,?)")
                ->execute([$hash, $nonce, hash('sha256', $email), $user, $now + 1800, $now]);
            ($this->dispatch)((int) $this->db->lastInsertId());
            $this->db->commit();
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    /** @param array<mixed> $job */
    public function deliver(array $job): void
    {
        if (!$this->available()) throw new RuntimeException('Account recovery delivery is unavailable.');
        $payload = $job['payload'] ?? null;
        if (!is_array($payload) || array_keys($payload) !== ['reset_id'] || !is_int($payload['reset_id']) || $payload['reset_id'] < 1) {
            throw new RuntimeException('Account recovery job binding is invalid.');
        }
        $id = $payload['reset_id'];
        $now = ($this->clock)();
        $this->db->beginTransaction();
        try {
            $lock = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $s = $this->db->prepare('SELECT r.*,u.email,u.is_active FROM account_password_resets r JOIN users u ON u.id=r.user_id WHERE r.id=?' . $lock);
            $s->execute([$id]);
            $row = $s->fetch(PDO::FETCH_ASSOC);
            if (!$row) { $this->db->commit(); return; }
            if ((int) $row['expires_at'] <= $now || (int) $row['is_active'] !== 1) {
                $this->db->prepare('DELETE FROM account_password_resets WHERE id=?')->execute([$id]);
                $this->db->commit(); return;
            }
            if ($row['delivery_state'] === 'sent') { $this->db->commit(); return; }
            if ($row['delivery_state'] === 'failed') {
                throw new NotificationTransportRefused(NotificationRefusalReason::RecoveryRefused);
            }
            if ($row['delivery_state'] !== 'queued') {
                throw new RuntimeException('Account recovery mail outcome is unconfirmed.');
            }
            if (!hash_equals((string) $row['requested_email_hash'], hash('sha256', strtolower(trim((string) $row['email']))))) {
                $this->db->prepare("UPDATE account_password_resets SET delivery_state='failed',request_nonce=NULL WHERE id=?")->execute([$id]);
                $this->db->commit();
                throw new RuntimeException('Account recovery recipient changed before delivery.');
            }
            $nonce = (string) $row['request_nonce'];
            if (!preg_match('/\A[a-f0-9]{64}\z/D', $nonce)) throw new RuntimeException('Account recovery nonce is invalid.');
            $token = $this->token($nonce, (int) $row['user_id']);
            if (!hash_equals((string) $row['token_hash'], hash('sha256', $token))) {
                throw new RuntimeException('Account recovery token binding changed.');
            }
            $this->db->prepare("UPDATE account_password_resets SET delivery_state='submitting' WHERE id=? AND delivery_state='queued'")->execute([$id]);
            $this->db->commit();
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }

        $url = rtrim($this->publicUrl, '/') . '/reset-password?token=' . $token;
        try {
            $this->mail->send((string) $row['email'], 'Reset your SiteCritter password',
                "Use this link to choose a new SiteCritter password. It expires in 30 minutes and works once.\n\n"
                . $url . "\n\nIf you did not request this, you can ignore this email.");
        } catch (\Throwable $error) {
            // A refused send leaves the previous working link intact and the job visibly failed.
            // The failed row holds no derivation nonce and cannot pass valid().
            $this->db->prepare("UPDATE account_password_resets SET delivery_state='failed',request_nonce=NULL WHERE id=? AND delivery_state='submitting'")->execute([$id]);
            throw $error;
        }

        // If persistence fails after transport, leave 'submitting' and its token valid.
        // A replayed job cannot send twice; the recipient may already have this link.
        $this->db->beginTransaction();
        try {
            $update = $this->db->prepare("UPDATE account_password_resets SET delivery_state='sent',request_nonce=NULL,delivered_at=? WHERE id=? AND delivery_state='submitting'");
            $update->execute([($this->clock)(), $id]);
            if ($update->rowCount() !== 1) {
                // A newer accepted link may have retired this in-flight send.
                // Its older email can arrive, but the link must not become valid again.
                $newer = $this->db->prepare("SELECT 1 FROM account_password_resets WHERE user_id=? AND id>? AND delivery_state='sent' LIMIT 1");
                $newer->execute([(int) $row['user_id'], $id]);
                if ($newer->fetchColumn()) { $this->db->commit(); return; }
                throw new RuntimeException('Account recovery delivery state changed.');
            }
            $this->db->prepare("DELETE FROM account_password_resets WHERE user_id=? AND id<? AND delivery_state IN ('sent','submitting')")
                ->execute([(int) $row['user_id'], $id]);
            $this->db->commit();
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    private function token(string $nonce, int $user): string
    {
        $key = hex2bin($this->recoveryKey);
        if ($key === false) throw new RuntimeException('Account recovery key is invalid.');
        return hash_hmac('sha256', $nonce . ':' . $user, $key);
    }

    /** Remove a bounded batch after the link's seven-day diagnostic retention window. */
    public function pruneExpired(): int
    {
        $cutoff = max(0, ($this->clock)() - 7 * 86400);
        $delete = $this->db->prepare('DELETE FROM account_password_resets WHERE expires_at < ? ORDER BY expires_at,id LIMIT 500');
        $delete->execute([$cutoff]);
        return $delete->rowCount();
    }

    public function valid(string $token): bool
    {
        if (!$this->available() || !preg_match('/\A[a-f0-9]{64}\z/D', $token)) return false;
        $s = $this->db->prepare("SELECT r.requested_email_hash,u.email FROM account_password_resets r JOIN users u ON u.id=r.user_id WHERE r.token_hash=? AND r.expires_at>? AND r.delivery_state IN ('submitting','sent') AND u.is_active=1");
        $s->execute([hash('sha256', $token), ($this->clock)()]);
        $row = $s->fetch(PDO::FETCH_ASSOC);
        return is_array($row) && hash_equals((string) $row['requested_email_hash'], hash('sha256', strtolower(trim((string) $row['email']))));
    }

    public function reset(string $token, string $password): bool
    {
        if (!$this->available() || !preg_match('/\A[a-f0-9]{64}\z/D', $token) || strlen($password) < 12 || strlen($password) > 1024) return false;
        $hash = hash('sha256', $token);
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $this->db->beginTransaction();
        try {
            $lock = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $s = $this->db->prepare("SELECT r.user_id,r.requested_email_hash,u.email FROM account_password_resets r JOIN users u ON u.id=r.user_id WHERE r.token_hash=? AND r.expires_at>? AND r.delivery_state IN ('submitting','sent') AND u.is_active=1" . $lock);
            $s->execute([$hash, ($this->clock)()]);
            $row = $s->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row) || !hash_equals((string) $row['requested_email_hash'], hash('sha256', strtolower(trim((string) $row['email']))))) {
                $this->db->rollBack(); return false;
            }
            $user = (int) $row['user_id'];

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
