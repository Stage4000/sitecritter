<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

/** Fixed, single-integration credential boundary. Never return a secret to a view or audit payload. */
final class PlatformIntegrationCredentials
{
    private const PIXABAY = 'pixabay_api_key';
    public const PIXABAY_ENDPOINT = 'https://pixabay.com/api/';

    public function __construct(private readonly Application $app)
    {
    }

    /** @return array{api_key:string,base_url:string} */
    public function pixabayConfig(): array
    {
        // Source errors disable the client rather than falling back to a possible stale key.
        try {
            $row = $this->record($this->app->db()->pdo());
            if ($row === null) {
                return [
                    'api_key' => (string) $this->app->config('pixabay.api_key', ''),
                    'base_url' => (string) $this->app->config('pixabay.base_url', self::PIXABAY_ENDPOINT),
                ];
            }
            return ['api_key' => $this->decrypt($row), 'base_url' => self::PIXABAY_ENDPOINT];
        } catch (Throwable) {
            return ['api_key' => '', 'base_url' => self::PIXABAY_ENDPOINT];
        }
    }

    /** @return array{label:string,canReplace:bool} */
    public function pixabayStatus(): array
    {
        $usableMaster = false;
        try {
            $master = $this->master($this->activeVersion());
            sodium_memzero($master);
            $usableMaster = true;
        } catch (Throwable) {
            // No operator key installed; the web replacement form stays unavailable.
        }
        try {
            $row = $this->record($this->app->db()->pdo());
            if ($row === null) {
                $label = trim((string) $this->app->config('pixabay.api_key', '')) !== ''
                    ? 'Configured by deployment · hidden' : 'Not configured';
            } else {
                $test = $this->decrypt($row);
                sodium_memzero($test);
                $label = 'Encrypted override configured · hidden';
            }
        } catch (Throwable) {
            $label = 'Unavailable · operator attention required';
        }
        return [
            'label' => $label,
            'canReplace' => $usableMaster && $label !== 'Unavailable · operator attention required',
        ];
    }

    public function replacePixabayKey(string $secret, string $password): void
    {
        $policy = new PlatformSuperAdmin($this->app);
        if (!self::validPixabayKey($secret) || $password === '' || strlen($password) > 1024
            || !PlatformSuperAdmin::isDirectSession() || $policy->currentAccess() === null) {
            throw new RuntimeException('Credential replacement not authorized or input invalid.');
        }
        $version = $this->activeVersion();
        $master = $this->master($version);
        try {
            $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
            $ciphertext = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($secret, $this->associatedData($version), $nonce, $master);
        } finally {
            sodium_memzero($master);
        }

        $pdo = $this->app->db()->pdo();
        if ($pdo->inTransaction() || !$pdo->beginTransaction()) {
            throw new RuntimeException('Credential transaction could not start.');
        }
        try {
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            if ($lock !== '') {
                $engines = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES
                    WHERE TABLE_SCHEMA = DATABASE() AND ENGINE = 'InnoDB'
                    AND TABLE_NAME IN ('platform_owner','platform_super_admin_grants','platform_integration_credentials',
                        'users','roles','user_roles','audit_logs')");
                if ((int) $engines->fetchColumn() !== 7) {
                    throw new RuntimeException('Credential changes require transactional storage.');
                }
            }
            if (PlatformSuperAdmin::ownerId($pdo, true) === null || $policy->currentAccess() === null) {
                throw new RuntimeException('Super admin access required.');
            }
            $actorId = PlatformSuperAdmin::id($this->app->auth()->refreshUser()['id'] ?? null);
            if ($actorId === null) {
                throw new RuntimeException('Super admin access required.');
            }
            $actor = $pdo->prepare('SELECT is_active, password_hash FROM users WHERE id = ?' . $lock);
            $actor->execute([$actorId]);
            $account = $actor->fetch(PDO::FETCH_ASSOC);
            if (!is_array($account) || !(bool) $account['is_active'] || !password_verify($password, (string) $account['password_hash'])) {
                throw new RuntimeException('Current Super admin password was not accepted.');
            }
            if ($this->record($pdo) === null) {
                $statement = $pdo->prepare('INSERT INTO platform_integration_credentials
                    (setting_name, key_version, nonce_base64, ciphertext_base64, updated_at) VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP)');
                $values = [self::PIXABAY, $version, base64_encode($nonce), base64_encode($ciphertext)];
            } else {
                $statement = $pdo->prepare('UPDATE platform_integration_credentials SET key_version = ?, nonce_base64 = ?,
                    ciphertext_base64 = ?, updated_at = CURRENT_TIMESTAMP WHERE setting_name = ?');
                $values = [$version, base64_encode($nonce), base64_encode($ciphertext), self::PIXABAY];
            }
            $statement->execute($values);
            if ($statement->rowCount() !== 1) {
                throw new RuntimeException('Credential update could not be confirmed.');
            }
            $this->app->audit()->log($actorId, 'platform.integration_credential_replaced', 'platform_settings', 1,
                ['setting' => self::PIXABAY]);
            if (!$pdo->commit()) {
                throw new RuntimeException('Credential update commit could not be confirmed.');
            }
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    /** @return array<mixed>|null */
    private function record(PDO $pdo): ?array
    {
        $query = $pdo->prepare('SELECT key_version, nonce_base64, ciphertext_base64 FROM platform_integration_credentials WHERE setting_name = ?');
        if (!$query instanceof PDOStatement || !$query->execute([self::PIXABAY])) {
            throw new RuntimeException('Credential storage could not be read.');
        }
        $row = $query->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private static function validPixabayKey(string $raw): bool
    {
        return preg_match('/\A[A-Za-z0-9_-]{12,256}\z/D', $raw) === 1;
    }

    /** @param array<mixed> $row */
    private function decrypt(array $row): string
    {
        $version = (string) ($row['key_version'] ?? '');
        $master = $this->master($version);
        try {
            $nonce = base64_decode((string) $row['nonce_base64'], true);
            $ciphertext = base64_decode((string) $row['ciphertext_base64'], true);
            if (!is_string($nonce) || strlen($nonce) !== SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES
                || !is_string($ciphertext) || strlen($ciphertext) > 272) {
                throw new RuntimeException('Credential override is unreadable.');
            }
            $text = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($ciphertext, $this->associatedData($version), $nonce, $master);
            if (!is_string($text) || !self::validPixabayKey($text)) {
                throw new RuntimeException('Credential override is unreadable.');
            }
            return $text;
        } finally {
            sodium_memzero($master);
        }
    }

    private function activeVersion(): string
    {
        return (string) (getenv('SC_SETTINGS_MASTER_VERSION') ?: '');
    }

    private function master(string $version): string
    {
        if (!function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt')
            || preg_match('/\AV[1-9][0-9]{0,5}\z/D', $version) !== 1) {
            throw new RuntimeException('Operator key is not configured.');
        }
        $encoded = getenv('SC_SETTINGS_MASTER_KEY_' . $version);
        $key = is_string($encoded) && strlen($encoded) === 44 ? base64_decode($encoded, true) : false;
        if (!is_string($key) || strlen($key) !== SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES) {
            throw new RuntimeException('Operator key is not configured.');
        }
        $this->associatedData($version);
        return $key;
    }

    private function associatedData(string $version): string
    {
        $scope = getenv('SC_SETTINGS_CRYPTO_SCOPE');
        if (!is_string($scope) || preg_match('/\A[A-Za-z0-9_-]{12,80}\z/D', $scope) !== 1) {
            throw new RuntimeException('Operator credential scope is not configured.');
        }
        return "sitecritter-platform-credential-v1\0" . $scope . "\0" . self::PIXABAY . "\0" . $version;
    }
}
