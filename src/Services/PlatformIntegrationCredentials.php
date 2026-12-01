<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

/** Fixed-allowlist integration credential boundary. Never return a secret to a view or audit payload. */
final class PlatformIntegrationCredentials
{
    private const PIXABAY = 'pixabay_api_key';
    private const NAMESILO = 'namesilo_api_key';
    private const STRIPE_SECRET = 'stripe_secret_key';
    private const STRIPE_WEBHOOK = 'stripe_webhook_secret';
    private const NAMESILO_ENDPOINT = 'https://www.namesilo.com/api';
    public const PIXABAY_ENDPOINT = 'https://pixabay.com/api/';

    public function __construct(private readonly Application $app)
    {
    }

    /** @return array{api_key:string,base_url:string} */
    public function pixabayConfig(): array
    {
        // Source errors disable the client rather than falling back to a possible stale key.
        try {
            $row = $this->record($this->app->db()->pdo(), self::PIXABAY);
            if ($row === null) {
                return [
                    'api_key' => (string) $this->app->config('pixabay.api_key', ''),
                    'base_url' => (string) $this->app->config('pixabay.base_url', self::PIXABAY_ENDPOINT),
                ];
            }
            return ['api_key' => $this->decrypt(self::PIXABAY, $row), 'base_url' => self::PIXABAY_ENDPOINT];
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
            $row = $this->record($this->app->db()->pdo(), self::PIXABAY);
            if ($row === null) {
                $label = trim((string) $this->app->config('pixabay.api_key', '')) !== ''
                    ? 'Configured by deployment · hidden' : 'Not configured';
            } else {
                $test = $this->decrypt(self::PIXABAY, $row);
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

    /** @return array<mixed> */
    public function registrarConfig(): array
    {
        $config = (array) $this->app->config('registrar', []);
        if (!self::isNameSilo($config)) {
            return $config;
        }
        try {
            $row = $this->record($this->app->db()->pdo(), self::NAMESILO);
            if ($row !== null) {
                if (!self::matchesNameSiloEndpoint($config)) {
                    throw new RuntimeException('NameSilo credential override cannot use this endpoint.');
                }
                $config['api_key'] = $this->decrypt(self::NAMESILO, $row);
            }
        } catch (Throwable) {
            // Preserve mode and endpoint, but deny authenticated reads rather than reuse a stale key.
            $config['api_key'] = '';
        }
        return $config;
    }

    /** @return array{label:string,canReplace:bool} */
    public function namesiloStatus(): array
    {
        $config = (array) $this->app->config('registrar', []);
        if (!self::matchesNameSiloEndpoint($config)) {
            return ['label' => 'The supported NameSilo HTTPS endpoint is not configured', 'canReplace' => false];
        }
        $usableMaster = false;
        try {
            $master = $this->master($this->activeVersion());
            sodium_memzero($master);
            $usableMaster = true;
        } catch (Throwable) {
            // Only deployment operators can provision a master key.
        }
        try {
            $row = $this->record($this->app->db()->pdo(), self::NAMESILO);
            if ($row === null) {
                $label = trim((string) ($config['api_key'] ?? '')) !== ''
                    ? 'Configured by deployment · hidden' : 'Not configured';
            } else {
                $test = $this->decrypt(self::NAMESILO, $row);
                sodium_memzero($test);
                $label = 'Encrypted override configured · hidden';
            }
        } catch (Throwable) {
            $label = 'Unavailable · operator attention required';
        }
        return [
            'label' => $label . (self::isNameSilo($config) ? '' : ' · NameSilo inactive'),
            'canReplace' => $usableMaster && $label !== 'Unavailable · operator attention required',
        ];
    }

    public function replaceNameSiloKey(string $secret, string $password): void
    {
        $config = (array) $this->app->config('registrar', []);
        if (!self::matchesNameSiloEndpoint($config)) {
            throw new RuntimeException('NameSilo credential replacement is disabled.');
        }
        $this->replace(self::NAMESILO, $secret, $password);
    }

    /** @param array<mixed> $config */
    private static function isNameSilo(array $config): bool
    {
        return strtolower(trim((string) ($config['provider'] ?? ''))) === 'namesilo';
    }

    /** @param array<mixed> $config */
    private static function matchesNameSiloEndpoint(array $config): bool
    {
        return rtrim(trim((string) ($config['namesilo_endpoint'] ?? self::NAMESILO_ENDPOINT)), '/') === self::NAMESILO_ENDPOINT;
    }

    /** @return array{secret_key:string,webhook_secret:string} */
    public function stripeConfig(): array
    {
        return [
            'secret_key' => $this->stripeValue(self::STRIPE_SECRET, 'stripe.secret_key'),
            'webhook_secret' => $this->stripeValue(self::STRIPE_WEBHOOK, 'stripe.webhook_secret'),
        ];
    }

    private function stripeValue(string $setting, string $deploymentKey): string
    {
        try {
            $row = $this->record($this->app->db()->pdo(), $setting);
            return $row === null ? (string) $this->app->config($deploymentKey, '') : $this->decrypt($setting, $row);
        } catch (Throwable) {
            return '';
        }
    }

    /** @return array{label:string,canReplace:bool} */
    public function stripePaymentsStatus(): array
    {
        return $this->stripeStatus(self::STRIPE_SECRET, 'stripe.secret_key');
    }

    /** @return array{label:string,canReplace:bool} */
    public function stripeWebhookStatus(): array
    {
        return $this->stripeStatus(self::STRIPE_WEBHOOK, 'stripe.webhook_secret');
    }

    /** @return array{label:string,canReplace:bool} */
    private function stripeStatus(string $setting, string $deploymentKey): array
    {
        $usableMaster = false;
        try {
            $master = $this->master($this->activeVersion());
            sodium_memzero($master);
            $usableMaster = true;
        } catch (Throwable) {
            // Operator enrollment is required before web replacements.
        }
        try {
            $row = $this->record($this->app->db()->pdo(), $setting);
            if ($row === null) {
                $label = trim((string) $this->app->config($deploymentKey, '')) !== ''
                    ? 'Configured by deployment · hidden' : 'Not configured';
            } else {
                $text = $this->decrypt($setting, $row);
                sodium_memzero($text);
                $label = 'Encrypted override configured · hidden';
            }
        } catch (Throwable) {
            $label = 'Unavailable · operator attention required';
        }
        return ['label' => $label, 'canReplace' => $usableMaster && $label !== 'Unavailable · operator attention required'];
    }

    public function replaceStripeSecretKey(string $secret, string $password): void
    {
        $this->replace(self::STRIPE_SECRET, $secret, $password);
    }

    public function replaceStripeWebhookSecret(string $secret, string $password): void
    {
        $this->replace(self::STRIPE_WEBHOOK, $secret, $password);
    }

    private function validSettingKey(string $setting, string $value): bool
    {
        if (!self::validProviderKey($value)) {
            return false;
        }
        return match ($setting) {
            self::PIXABAY, self::NAMESILO => true,
            self::STRIPE_SECRET => preg_match(
                strtolower((string) parse_url((string) $this->app->config('url', ''), PHP_URL_HOST)) === 'test.sitecritter.com'
                    ? '/\A(?:sk|rk)_test_[A-Za-z0-9]{10,240}\z/D'
                    : '/\A(?:sk|rk)_(?:test|live)_[A-Za-z0-9]{10,240}\z/D',
                $value
            ) === 1,
            self::STRIPE_WEBHOOK => preg_match('/\Awhsec_[A-Za-z0-9_-]{10,240}\z/D', $value) === 1,
            default => false,
        };
    }

    public function replacePixabayKey(string $secret, string $password): void
    {
        $this->replace(self::PIXABAY, $secret, $password);
    }

    private function replace(string $setting, string $secret, string $password): void
    {
        $policy = new PlatformSuperAdmin($this->app);
        if (!$this->validSettingKey($setting, $secret) || $password === '' || strlen($password) > 1024
            || !PlatformSuperAdmin::isDirectSession() || $policy->currentAccess() === null) {
            throw new RuntimeException('Credential replacement not authorized or input invalid.');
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
                if (!$engines instanceof PDOStatement || (int) $engines->fetchColumn() !== 7) {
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
            $this->writeEncrypted($pdo, $setting, $secret, $this->record($pdo, $setting) !== null);
            $this->app->audit()->log($actorId, 'platform.integration_credential_replaced', 'platform_settings', 1,
                ['setting' => $setting]);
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

    /**
     * @param array<string,mixed> $input Only the six explicitly supported form fields.
     * @return int Number of values changed.
     */
    public function savePlatformSettings(array $input, string $password): int
    {
        if ($password === '' || strlen($password) > 1024 || !PlatformSuperAdmin::isDirectSession()) {
            throw new RuntimeException('Current Super admin credentials are required.');
        }
        $actorId = PlatformSuperAdmin::id($this->app->auth()->refreshUser()['id'] ?? null);
        if ($actorId === null) {
            throw new RuntimeException('Super admin access required.');
        }
        $pdo = $this->app->db()->pdo();
        if ($pdo->inTransaction() || !$pdo->beginTransaction()) {
            throw new RuntimeException('Platform settings transaction could not start.');
        }

        try {
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            if ($lock !== '') {
                $engines = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES
                    WHERE TABLE_SCHEMA = DATABASE() AND ENGINE = 'InnoDB'
                    AND TABLE_NAME IN ('platform_owner','platform_super_admin_grants','platform_public_settings',
                        'platform_integration_credentials','users','roles','user_roles','audit_logs')");
                if (!$engines instanceof PDOStatement || (int) $engines->fetchColumn() !== 8) {
                    throw new RuntimeException('Platform settings require transactional storage.');
                }
            }
            // Serialize with owner-delegation changes and older single-field writers.
            $owner = PlatformSuperAdmin::ownerId($pdo, true);
            $account = $pdo->prepare('SELECT is_active, password_hash FROM users WHERE id = ?' . $lock);
            $account->execute([$actorId]);
            $actor = $account->fetch(PDO::FETCH_ASSOC);
            if ($owner === null || !is_array($actor) || !(bool) $actor['is_active']) {
                throw new RuntimeException('Super admin access required.');
            }
            if ($owner !== $actorId) {
                $grant = $pdo->prepare('SELECT 1 FROM platform_super_admin_grants g
                    JOIN user_roles ur ON ur.user_id = g.user_id JOIN roles r ON r.id = ur.role_id
                    WHERE g.user_id = ? AND r.name = ?' . $lock);
                $grant->execute([$actorId, 'admin']);
                if (!$grant->fetchColumn()) {
                    throw new RuntimeException('Super admin access required.');
                }
            }
            if (!password_verify($password, (string) $actor['password_hash'])) {
                throw new RuntimeException('Current Super admin password was not accepted.');
            }
            unset($actor, $account, $password);

            $edits = [];
            if (array_key_exists('display_name', $input)) {
                $name = $input['display_name'];
                if (!is_string($name) || strlen($name) > 320 || !PlatformSuperAdmin::validDisplayName(trim($name))) {
                    throw new RuntimeException('Use a display name of 1 to 80 characters.');
                }
                $edits['display_name'] = trim($name);
            }
            if (array_key_exists('namesilo_markup', $input)) {
                $markup = $input['namesilo_markup'];
                if (!is_string($markup) || strlen($markup) > 32) {
                    throw new RuntimeException('Use a NameSilo markup from 0 to 100 percent.');
                }
                if (trim($markup) !== '') {
                    $edits['namesilo_markup_bps'] = NameSiloPricingCache::markupBasisPoints(trim($markup));
                }
            }
            $keys = [];
            foreach ([
                'pixabay_key' => self::PIXABAY, 'namesilo_key' => self::NAMESILO,
                'stripe_payment_key' => self::STRIPE_SECRET, 'stripe_webhook_secret' => self::STRIPE_WEBHOOK,
            ] as $field => $setting) {
                if (!array_key_exists($field, $input)) {
                    continue;
                }
                $secret = $input[$field];
                if ($secret === '') {
                    continue;
                }
                if (!is_string($secret) || !$this->validSettingKey($setting, $secret)
                    || ($setting === self::NAMESILO
                        && !self::matchesNameSiloEndpoint((array) $this->app->config('registrar', [])))) {
                    throw new RuntimeException('An integration credential is not valid or cannot be replaced.');
                }
                $keys[$setting] = $secret;
            }
            unset($input, $secret);

            $count = 0;
            $settings = $pdo->query('SELECT display_name, namesilo_markup_bps FROM platform_public_settings
                WHERE singleton = 1' . $lock);
            if (!$settings instanceof PDOStatement) {
                throw new RuntimeException('Platform settings query could not be confirmed.');
            }
            $row = $settings->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                throw new RuntimeException('Platform settings need their migration first.');
            }
            foreach ($edits as $field => $value) {
                $current = $row[$field];
                if ($field === 'display_name' && $current === null) {
                    $current = (string) $this->app->config('name', 'SiteCritter');
                }
                if ($current !== null && (string) $current === (string) $value) {
                    continue;
                }
                $event = match ($field) {
                    'display_name' => 'platform.display_name_changed',
                    'namesilo_markup_bps' => 'platform.namesilo_markup_changed',
                };
                $update = $pdo->prepare("UPDATE platform_public_settings SET {$field} = ?, updated_at = CURRENT_TIMESTAMP WHERE singleton = 1");
                if (!$update->execute([$value]) || $update->rowCount() !== 1) {
                    throw new RuntimeException('Platform setting update could not be confirmed.');
                }
                $this->app->audit()->log($actorId, $event, 'platform_settings', 1, ['setting' => $field]);
                $count++;
            }
            foreach ($keys as $setting => $secret) {
                $existing = $this->record($pdo, $setting);
                if ($existing !== null) {
                    // Fail closed on unreadable records, consistent with the masked status.
                    $current = $this->decrypt($setting, $existing);
                    try {
                        if (hash_equals($current, $secret)) {
                            continue;
                        }
                    } finally {
                        sodium_memzero($current);
                    }
                }
                $this->writeEncrypted($pdo, $setting, $secret, $existing !== null);
                $this->app->audit()->log($actorId, 'platform.integration_credential_replaced', 'platform_settings', 1,
                    ['setting' => $setting]);
                $count++;
            }
            if (!$pdo->commit()) {
                throw new RuntimeException('Platform settings commit could not be confirmed.');
            }
            return $count;
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    private function writeEncrypted(PDO $pdo, string $setting, string $secret, bool $exists): void
    {
        $version = $this->activeVersion();
        $master = $this->master($version);
        try {
            $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
            $ciphertext = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($secret, $this->associatedData($setting, $version), $nonce, $master);
        } finally {
            sodium_memzero($master);
        }
        if ($exists) {
            $statement = $pdo->prepare('UPDATE platform_integration_credentials SET key_version = ?, nonce_base64 = ?,
                ciphertext_base64 = ?, updated_at = CURRENT_TIMESTAMP WHERE setting_name = ?');
            $values = [$version, base64_encode($nonce), base64_encode($ciphertext), $setting];
        } else {
            $statement = $pdo->prepare('INSERT INTO platform_integration_credentials
                (setting_name, key_version, nonce_base64, ciphertext_base64, updated_at) VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP)');
            $values = [$setting, $version, base64_encode($nonce), base64_encode($ciphertext)];
        }
        if (!$statement->execute($values) || $statement->rowCount() !== 1) {
            throw new RuntimeException('Credential update could not be confirmed.');
        }
    }

    /** @return array<mixed>|null */
    private function record(PDO $pdo, string $setting): ?array
    {
        $query = $pdo->prepare('SELECT key_version, nonce_base64, ciphertext_base64 FROM platform_integration_credentials WHERE setting_name = ?');
        if (!$query instanceof PDOStatement || !$query->execute([$setting])) {
            throw new RuntimeException('Credential storage could not be read.');
        }
        $row = $query->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private static function validProviderKey(string $raw): bool
    {
        return preg_match('/\A[A-Za-z0-9_-]{12,256}\z/D', $raw) === 1;
    }

    /** @param array<mixed> $row */
    private function decrypt(string $setting, array $row): string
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
            $text = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($ciphertext, $this->associatedData($setting, $version), $nonce, $master);
            if (!is_string($text) || !$this->validSettingKey($setting, $text)) {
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
        $this->scope();
        return $key;
    }

    private function scope(): string
    {
        $scope = getenv('SC_SETTINGS_CRYPTO_SCOPE');
        if (!is_string($scope) || preg_match('/\A[A-Za-z0-9_-]{12,80}\z/D', $scope) !== 1) {
            throw new RuntimeException('Operator credential scope is not configured.');
        }
        return $scope;
    }

    private function associatedData(string $setting, string $version): string
    {
        return "sitecritter-platform-credential-v1\0" . $this->scope() . "\0" . $setting . "\0" . $version;
    }
}
