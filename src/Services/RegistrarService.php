<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use RuntimeException;
use SimpleXMLElement;

class RegistrarService
{
    /**
     * @var (callable(string, string, array<int, string>, string): mixed)|null
     */
    private $apiClient;

    public function __construct(
        private readonly string $provider,
        private readonly string $apiKey,
        private readonly string $apiSecret,
        ?callable $apiClient = null,
        private readonly string $namesiloEndpoint = 'https://www.namesilo.com/api'
    ) {
        $this->apiClient = $apiClient;
    }

    /**
     * @param array<mixed> $config
     */
    public static function fromConfig(array $config): self
    {
        $provider = strtolower(trim((string) ($config['provider'] ?? '')));

        if ($provider === '') {
            $provider = 'simulated';
        }

        return new self(
            $provider,
            trim((string) ($config['api_key'] ?? '')),
            trim((string) ($config['api_secret'] ?? '')),
            null,
            trim((string) ($config['namesilo_endpoint'] ?? 'https://www.namesilo.com/api'))
        );
    }

    public function provider(): string
    {
        return $this->provider;
    }

    public function isConfigured(): bool
    {
        if ($this->provider === 'simulated') {
            return true;
        }

        if ($this->provider === 'namesilo') {
            return $this->apiKey !== '';
        }

        return $this->apiKey !== '' && $this->apiSecret !== '';
    }

    /**
     * @return array<mixed>
     */
    public function search(string $domainName): array
    {
        if (!$this->isConfigured()) {
            throw new RuntimeException('Registrar integration is not configured.');
        }

        return match ($this->provider) {
            'simulated' => $this->simulatedSearch($domainName),
            'namesilo' => $this->namesiloSearch($domainName),
            default => throw new RuntimeException('Unsupported registrar provider: ' . $this->provider),
        };
    }

    /**
     * @param list<string> $nameservers
     * @return array<mixed>
     */
    public function purchase(string $domainName, int $years, array $nameservers = []): array
    {
        if (!$this->isConfigured()) {
            throw new RuntimeException('Registrar integration is not configured.');
        }

        return match ($this->provider) {
            'simulated' => $this->simulatedPurchase($domainName, $years, $nameservers),
            'namesilo' => $this->namesiloPurchase($domainName, $years, $nameservers),
            default => throw new RuntimeException('Unsupported registrar provider: ' . $this->provider),
        };
    }

    /**
     * @return array<mixed>
     */
    public function renew(string $domainName, int $years, ?string $currentExpiresAt = null): array
    {
        if (!$this->isConfigured()) {
            throw new RuntimeException('Registrar integration is not configured.');
        }

        return match ($this->provider) {
            'simulated' => $this->simulatedRenew($domainName, $years, $currentExpiresAt),
            'namesilo' => $this->namesiloRenew($domainName, $years, $currentExpiresAt),
            default => throw new RuntimeException('Unsupported registrar provider: ' . $this->provider),
        };
    }

    /**
     * @return array<mixed>
     */
    public function sync(string $domainName, ?string $currentExpiresAt = null): array
    {
        if (!$this->isConfigured()) {
            throw new RuntimeException('Registrar integration is not configured.');
        }

        return match ($this->provider) {
            'simulated' => $this->simulatedSync($domainName, $currentExpiresAt),
            'namesilo' => $this->namesiloSync($domainName, $currentExpiresAt),
            default => throw new RuntimeException('Unsupported registrar provider: ' . $this->provider),
        };
    }

    /**
     * @return array<mixed>
     */
    private function namesiloSearch(string $domainName): array
    {
        $domainName = $this->normalizeDomain($domainName);
        $reply = $this->namesiloRequest('checkRegisterAvailability', [
            'domains' => $domainName,
        ]);

        $available = false;
        $premium = false;
        $registrationPrice = 0.0;
        $renewalPrice = 0.0;

        if (isset($reply->available) && isset($reply->available->domain)) {
            $domainNode = null;

            foreach ($reply->available->domain as $candidate) {
                if ($this->normalizeDomain((string) $candidate) === $domainName) {
                    $domainNode = $candidate;
                    break;
                }
            }

            if ($domainNode === null && isset($reply->available->domain[0])) {
                $domainNode = $reply->available->domain[0];
            }

            if ($domainNode instanceof SimpleXMLElement) {
                $available = true;
                $attributes = $domainNode->attributes();

                $registrationPrice = $this->toFloat((string) ($attributes['price'] ?? '0'));
                $renewalPrice = $this->toFloat((string) ($attributes['renew'] ?? $attributes['renewal'] ?? '0'));
                $premium = $this->toBool((string) ($attributes['premium'] ?? '0'));
            }
        } elseif (isset($reply->available)) {
            $available = $this->toBool((string) $reply->available);
        }

        if (isset($reply->unavailable) && trim((string) $reply->unavailable) !== '') {
            $available = false;
        }

        if ($registrationPrice <= 0) {
            $registrationPrice = $this->toFloat((string) ($reply->price ?? $reply->registration_price ?? '0'));
        }

        if ($renewalPrice <= 0) {
            $renewalPrice = $this->toFloat((string) ($reply->renew ?? $reply->renewal_price ?? '0'));
        }

        if ($renewalPrice <= 0) {
            $renewalPrice = $registrationPrice;
        }

        return [
            'provider' => 'namesilo',
            'domain_name' => $domainName,
            'available' => $available,
            'premium' => $premium,
            'registration_price' => $registrationPrice,
            'renewal_price' => $renewalPrice,
            'currency' => 'USD',
        ];
    }

    /**
     * @param list<string> $nameservers
     * @return array<mixed>
     */
    private function namesiloPurchase(string $domainName, int $years, array $nameservers): array
    {
        $domainName = $this->normalizeDomain($domainName);
        $years = max(1, min(10, $years));
        $query = [
            'domain' => $domainName,
            'years' => (string) $years,
        ];

        foreach ($nameservers as $index => $nameserver) {
            $value = trim($nameserver);

            if ($value === '') {
                continue;
            }

            $query['ns' . ($index + 1)] = $value;
        }

        $reply = $this->namesiloRequest('registerDomain', $query);
        $registeredAt = $this->normalizeDateTime((string) ($reply->created ?? $reply->created_date ?? $reply->registered_at ?? ''))
            ?? date('Y-m-d H:i:s');
        $expiresAt = $this->normalizeDateTime((string) ($reply->expires ?? $reply->expiration ?? $reply->expiration_date ?? ''))
            ?? (new DateTimeImmutable($registeredAt))->modify('+' . $years . ' years')->format('Y-m-d H:i:s');
        $providerReference = trim((string) ($reply->order_id ?? $reply->transaction_id ?? $reply->domain_id ?? ''));

        if ($providerReference === '') {
            $providerReference = 'namesilo-reg-' . substr(sha1($domainName . '|' . $registeredAt), 0, 18);
        }

        return [
            'provider' => 'namesilo',
            'provider_reference' => $providerReference,
            'status' => $this->normalizeRegistrarStatus((string) ($reply->status ?? 'active')),
            'registered_at' => $registeredAt,
            'expires_at' => $expiresAt,
            'auto_renew' => $this->toBool((string) ($reply->auto_renew ?? $reply->autorenew ?? '1')),
            'nameservers' => $this->extractNameservers($reply, $nameservers),
        ];
    }

    /**
     * @return array<mixed>
     */
    private function namesiloRenew(string $domainName, int $years, ?string $currentExpiresAt): array
    {
        $domainName = $this->normalizeDomain($domainName);
        $years = max(1, min(10, $years));
        $reply = $this->namesiloRequest('renewDomain', [
            'domain' => $domainName,
            'years' => (string) $years,
        ]);

        $baseTime = $this->parseDateTime($currentExpiresAt) ?? new DateTimeImmutable('now');
        if ($baseTime < new DateTimeImmutable('now')) {
            $baseTime = new DateTimeImmutable('now');
        }

        $expiresAt = $this->normalizeDateTime((string) ($reply->expires ?? $reply->expiration ?? $reply->expiration_date ?? ''))
            ?? $baseTime->modify('+' . $years . ' years')->format('Y-m-d H:i:s');
        $providerReference = trim((string) ($reply->order_id ?? $reply->transaction_id ?? ''));

        if ($providerReference === '') {
            $providerReference = 'namesilo-rnw-' . substr(sha1($domainName . '|' . $expiresAt), 0, 18);
        }

        return [
            'provider' => 'namesilo',
            'provider_reference' => $providerReference,
            'status' => $this->normalizeRegistrarStatus((string) ($reply->status ?? 'active')),
            'expires_at' => $expiresAt,
            'auto_renew' => $this->toBool((string) ($reply->auto_renew ?? $reply->autorenew ?? '1')),
        ];
    }

    /**
     * @return array<mixed>
     */
    private function namesiloSync(string $domainName, ?string $currentExpiresAt): array
    {
        $domainName = $this->normalizeDomain($domainName);
        $reply = $this->namesiloRequest('getDomainInfo', [
            'domain' => $domainName,
        ]);

        $expiresAt = $this->normalizeDateTime((string) ($reply->expires ?? $reply->expiration ?? $reply->expiration_date ?? ''))
            ?? (($this->parseDateTime($currentExpiresAt) ?? new DateTimeImmutable('+1 year'))->format('Y-m-d H:i:s'));
        $status = $this->normalizeRegistrarStatus((string) ($reply->status ?? $reply->domain_status ?? 'active'));
        $expiresAtDate = $this->parseDateTime($expiresAt);

        if ($expiresAtDate !== null && $expiresAtDate < new DateTimeImmutable('now')) {
            $status = 'expired';
        }

        $providerReference = trim((string) ($reply->domain_id ?? $reply->order_id ?? ''));

        if ($providerReference === '') {
            $providerReference = 'namesilo-sync-' . substr(sha1($domainName), 0, 18);
        }

        return [
            'provider' => 'namesilo',
            'provider_reference' => $providerReference,
            'status' => $status,
            'registered_at' => $this->normalizeDateTime((string) ($reply->created ?? $reply->created_date ?? '')),
            'expires_at' => $expiresAt,
            'auto_renew' => $this->toBool((string) ($reply->auto_renew ?? $reply->autorenew ?? '1')),
        ];
    }

    /**
     * @return array<mixed>
     */
    private function simulatedSearch(string $domainName): array
    {
        $domainName = strtolower(trim($domainName));
        $blocked = str_contains($domainName, 'taken')
            || str_ends_with($domainName, '.gov')
            || str_ends_with($domainName, '.mil');
        $premium = str_ends_with($domainName, '.io') || str_ends_with($domainName, '.ai');
        $basePrice = $premium ? 59.00 : 14.00;

        return [
            'provider' => 'simulated',
            'domain_name' => $domainName,
            'available' => !$blocked,
            'premium' => $premium,
            'registration_price' => $basePrice,
            'renewal_price' => $premium ? 62.00 : 16.00,
            'currency' => 'USD',
        ];
    }

    /**
     * @param list<string> $nameservers
     * @return array<mixed>
     */
    private function simulatedPurchase(string $domainName, int $years, array $nameservers): array
    {
        $search = $this->simulatedSearch($domainName);

        if (!$search['available']) {
            throw new RuntimeException('That domain is not available for registration.');
        }

        $now = new \DateTimeImmutable('now');
        $expiresAt = $now->modify('+' . $years . ' years');

        return [
            'provider' => 'simulated',
            'provider_reference' => 'sim-reg-' . substr(sha1($domainName), 0, 18),
            'status' => 'active',
            'registered_at' => $now->format('Y-m-d H:i:s'),
            'expires_at' => $expiresAt->format('Y-m-d H:i:s'),
            'auto_renew' => true,
            'nameservers' => $nameservers,
        ];
    }

    /**
     * @return array<mixed>
     */
    private function simulatedRenew(string $domainName, int $years, ?string $currentExpiresAt): array
    {
        $baseTime = new DateTimeImmutable('now');
        $current = $this->parseDateTime($currentExpiresAt);

        if ($current && $current > $baseTime) {
            $baseTime = $current;
        }

        $expiresAt = $baseTime->modify('+' . $years . ' years');

        return [
            'provider' => 'simulated',
            'provider_reference' => 'sim-rnw-' . substr(sha1('renew|' . $domainName . '|' . $years), 0, 18),
            'status' => 'active',
            'expires_at' => $expiresAt->format('Y-m-d H:i:s'),
            'auto_renew' => true,
        ];
    }

    /**
     * @return array<mixed>
     */
    private function simulatedSync(string $domainName, ?string $currentExpiresAt): array
    {
        $expiresAt = $this->parseDateTime($currentExpiresAt) ?? (new DateTimeImmutable('+1 year'));
        $status = $expiresAt < new DateTimeImmutable('now') ? 'expired' : 'active';

        return [
            'provider' => 'simulated',
            'provider_reference' => 'sim-sync-' . substr(sha1('sync|' . $domainName), 0, 18),
            'status' => $status,
            'expires_at' => $expiresAt->format('Y-m-d H:i:s'),
            'auto_renew' => true,
        ];
    }

    private function parseDateTime(?string $value): ?DateTimeImmutable
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (\Throwable) {
            return null;
        }
    }

    private function normalizeDateTime(?string $value): ?string
    {
        $dateTime = $this->parseDateTime($value);

        return $dateTime?->format('Y-m-d H:i:s');
    }

    private function normalizeDomain(string $domainName): string
    {
        return rtrim(strtolower(trim($domainName)), '.');
    }

    private function normalizeRegistrarStatus(string $status): string
    {
        return match (strtolower(trim($status))) {
            'active' => 'active',
            'ok' => 'active',
            'expired' => 'expired',
            'pending' => 'pending',
            'failed' => 'failed',
            default => 'pending',
        };
    }

    private function toBool(string $value): bool
    {
        return in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'y', 'active', 'available'], true);
    }

    private function toFloat(string $value): float
    {
        if (!is_numeric($value)) {
            return 0.0;
        }

        return round((float) $value, 2);
    }

    /**
     * @param list<string> $fallback
     * @return list<string>
     */
    private function extractNameservers(SimpleXMLElement $reply, array $fallback): array
    {
        $nameservers = [];

        if (isset($reply->nameservers) && isset($reply->nameservers->nameserver)) {
            foreach ($reply->nameservers->nameserver as $nameserver) {
                $nameservers[] = (string) $nameserver;
            }
        }

        for ($index = 1; $index <= 13; $index++) {
            $key = 'ns' . $index;

            if (!isset($reply->{$key})) {
                continue;
            }

            $nameservers[] = (string) $reply->{$key};
        }

        $normalized = [];
        foreach (array_merge($nameservers, $fallback) as $nameserver) {
            $value = strtolower(trim((string) $nameserver));
            $value = rtrim($value, '.');

            if ($value === '' || in_array($value, $normalized, true)) {
                continue;
            }

            $normalized[] = $value;
        }

        return $normalized;
    }

    /**
     * @param array<string, scalar|null> $query
     */
    private function namesiloRequest(string $operation, array $query): SimpleXMLElement
    {
        if ($this->apiKey === '') {
            throw new RuntimeException('Registrar integration is not configured.');
        }

        $endpoint = rtrim(trim($this->namesiloEndpoint), '/');
        if ($endpoint === '') {
            throw new RuntimeException('Namesilo endpoint is not configured.');
        }

        $url = $endpoint . '/' . ltrim($operation, '/');
        $query = array_merge([
            'version' => '1',
            'type' => 'xml',
            'key' => $this->apiKey,
        ], $query);
        $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);

        $response = $this->dispatchApiRequest('GET', $url, [], '');
        $status = $response['status'];
        $body = $response['body'];

        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('Registrar API request failed with HTTP status ' . $status . '.');
        }

        if (trim($body) === '') {
            throw new RuntimeException('Registrar API returned an empty response.');
        }

        try {
            $xml = new SimpleXMLElement($body);
        } catch (\Throwable $throwable) {
            throw new RuntimeException('Registrar API returned invalid XML: ' . $throwable->getMessage(), 0, $throwable);
        }

        if (!isset($xml->reply)) {
            throw new RuntimeException('Registrar API response is missing a reply payload.');
        }

        $reply = $xml->reply;
        $code = trim((string) ($reply->code ?? ''));
        $detail = trim((string) ($reply->detail ?? ''));

        if ($code !== '' && $code !== '300') {
            throw new RuntimeException('Namesilo API error ' . $code . ($detail !== '' ? ': ' . $detail : '.'));
        }

        return $reply;
    }

    /**
     * @param non-empty-string $method
     * @param list<string> $headers
     * @return array{status: int, body: string}
     */
    private function dispatchApiRequest(string $method, string $url, array $headers, string $body): array
    {
        if ($this->apiClient !== null) {
            $response = ($this->apiClient)($method, $url, $headers, $body);

            if (!is_array($response)) {
                throw new RuntimeException('Registrar API client must return an array response.');
            }

            $status = (int) ($response['status'] ?? 0);
            $responseBody = (string) ($response['body'] ?? '');

            return [
                'status' => $status,
                'body' => $responseBody,
            ];
        }

        return $this->defaultApiRequest($method, $url, $headers, $body);
    }

    /**
     * @param non-empty-string $method
     * @param list<string> $headers
     * @return array{status: int, body: string}
     */
    private function defaultApiRequest(string $method, string $url, array $headers, string $body): array
    {
        if (function_exists('curl_init')) {
            $curl = curl_init($url);

            if ($curl === false) {
                throw new RuntimeException('Failed to initialize registrar API cURL handle.');
            }

            curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($curl, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($curl, CURLOPT_TIMEOUT, 20);
            curl_setopt($curl, CURLOPT_CUSTOMREQUEST, strtoupper($method));

            if ($headers !== []) {
                curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
            }

            if ($body !== '') {
                curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
            }

            $responseBody = curl_exec($curl);

            if ($responseBody === false) {
                $error = curl_error($curl);
                curl_close($curl);

                throw new RuntimeException('Registrar API request failed: ' . $error);
            }

            $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            curl_close($curl);

            return [
                'status' => $status,
                'body' => (string) $responseBody,
            ];
        }

        $context = stream_context_create([
            'http' => [
                'method' => strtoupper($method),
                'header' => implode("\r\n", $headers),
                'content' => $body,
                'timeout' => 20,
                'ignore_errors' => true,
            ],
        ]);
        $responseBody = @file_get_contents($url, false, $context);

        if ($responseBody === false) {
            throw new RuntimeException('Registrar API request failed.');
        }

        $statusLine = '';
        if (isset($http_response_header[0])) {
            $statusLine = $http_response_header[0];
        }

        preg_match('/\s(\d{3})\s/', $statusLine, $matches);
        $status = isset($matches[1]) ? (int) $matches[1] : 200;

        return [
            'status' => $status,
            'body' => (string) $responseBody,
        ];
    }
}
