<?php
declare(strict_types=1);

namespace App\Hosting;

use RuntimeException;

/** Only trusted database identity and configured canonical paths enter an adapter. */
final class RuntimeTarget
{
    private function __construct(
        public readonly int $serviceId,
        public readonly int $customerId,
        public readonly string $publicPath,
        public readonly string $dataPath,
    ) {}

    /**
     * @param array<mixed> $service
     * @param array<mixed>|null $website
     */
    public static function fromService(array $service, string $sitesRoot, ?array $website = null): self
    {
        $serviceId = filter_var($service['id'] ?? null, FILTER_VALIDATE_INT);
        $customerId = filter_var($service['customer_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$serviceId || $serviceId < 1 || !$customerId || $customerId < 1 || ($service['service_type'] ?? '') !== 'website_hosting') {
            throw new RuntimeException('Hosting runtime requires a valid service and customer identity.');
        }
        $root = realpath($sitesRoot);
        $normal = static fn(string $path): string => rtrim(str_replace('\\', '/', $path), '/');
        if ($root === false || !is_dir($root) || is_link($sitesRoot) || $normal($root) !== $normal($sitesRoot)) {
            throw new RuntimeException('Hosting runtime requires a canonical, available sites root.');
        }
        $base = $normal($root) . '/service-' . $serviceId;
        $public = $base . '/public';
        if ($website !== null && (
            (int) ($website['service_id'] ?? 0) !== $serviceId
            || !is_string($website['site_path'] ?? null)
            || $normal($website['site_path']) !== $public
        )) {
            throw new RuntimeException('Website metadata does not match the hosting runtime destination.');
        }
        foreach ([$base, $public, $base . '/data', $base . '/backups'] as $path) {
            clearstatcache(true, $path);
            if (is_link($path) || (file_exists($path) && !is_dir($path))) {
                throw new RuntimeException('Hosting runtime paths must be real service directories.');
            }
        }
        return new self($serviceId, $customerId, $public, $base . '/data');
    }

    public function fingerprint(): string
    {
        return hash('sha256', json_encode([$this->serviceId, $this->customerId, $this->publicPath, $this->dataPath], JSON_THROW_ON_ERROR));
    }

    /** Recheck paths immediately before emitting native configuration. */
    public function assertConfigurationSafe(): void
    {
        $current = self::fromService(['id' => $this->serviceId, 'customer_id' => $this->customerId,
            'service_type' => 'website_hosting'], dirname(dirname($this->publicPath)),
            ['service_id' => $this->serviceId, 'site_path' => $this->publicPath]);
        if (!hash_equals($this->fingerprint(), $current->fingerprint())
            || preg_match('~\A/[A-Za-z0-9_./-]+\z~D', dirname($this->publicPath)) !== 1) {
            throw new RuntimeException('Hosting configuration requires an unchanged canonical configuration-safe target.');
        }
    }
}
