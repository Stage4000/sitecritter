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
     * Standard account TLD costs only, never a quote for an exact or premium name.
     *
     * @return array<string,array{registration:int,renewal:int,transfer:int}>
     */
    public function namesiloPricing(): array
    {
        if ($this->provider !== 'namesilo') {
            throw new RuntimeException('NameSilo pricing needs the NameSilo provider.');
        }
        return NameSiloPricingCache::parse($this->namesiloRequest('getPrices', []));
    }

    /**
     * @return array<mixed>
     */
    private function namesiloSearch(string $domainName): array
    {
        $domainName = $this->namesiloDomain($domainName);
        $reply = $this->namesiloRequest('checkRegisterAvailability', ['domains' => $domainName]);
        $matches = [];
        foreach (['available', 'unavailable', 'invalid'] as $category) {
            $sections = $this->namedChildren($reply, $category);
            if (count($sections) > 1 || (isset($sections[0]) && trim((string) $sections[0]) !== '')) {
                throw new RuntimeException('NameSilo availability category is invalid.');
            }
            if ($sections === []) {
                continue;
            }
            foreach ($this->namedChildren($sections[0], 'domain') as $candidate) {
                if (count($candidate->children() ?? []) !== 0 || $this->namesiloDomain((string) $candidate) !== $domainName) {
                    throw new RuntimeException('NameSilo availability response does not match the requested domain.');
                }
                $matches[] = ['category' => $category, 'node' => $candidate];
            }
        }
        if (count($matches) !== 1 || $matches[0]['category'] === 'invalid') {
            throw new RuntimeException('NameSilo availability response is incomplete or ambiguous.');
        }
        $available = $matches[0]['category'] === 'available';
        $attributes = $matches[0]['node']->attributes();
        $price = $available ? $this->namesiloPrice((string) ($attributes['price'] ?? '')) : 0.0;
        $renewal = isset($attributes['renew']) ? $this->namesiloPrice((string) $attributes['renew']) : null;
        $premium = (string) ($attributes['premium'] ?? '');
        if ($available && !in_array($premium, ['0', '1'], true)) {
            throw new RuntimeException('NameSilo availability response is missing premium classification.');
        }
        return [
            'provider' => 'namesilo', 'domain_name' => $domainName,
            'available' => $available, 'premium' => $premium === '1',
            'registration_price' => $price, 'renewal_price' => $renewal,
            'currency' => 'USD', 'quote_scope' => 'availability-snapshot-not-reservation',
        ];
    }

    /**
     * @param list<string> $nameservers
     * @return array<mixed>
     */
    private function namesiloPurchase(string $domainName, int $years, array $nameservers): array
    {
        // GET is not an idempotency contract. Do not let the generic queue retry a
        // paid request until a durable dispatch/reconciliation ledger exists.
        throw new RuntimeException('NameSilo paid operations are held pending durable operation reconciliation. No request was sent.');
    }

    /** @return array<mixed> */
    private function namesiloRenew(string $domainName, int $years, ?string $currentExpiresAt): array
    {
        // renewDomain may also charge for restoration; no implied restore authority.
        throw new RuntimeException('NameSilo paid operations are held pending durable operation reconciliation. No request was sent.');
    }

    /** @return array<mixed> */
    private function namesiloSync(string $domainName, ?string $currentExpiresAt): array
    {
        $domainName = $this->namesiloDomain($domainName);
        $reply = $this->namesiloRequest('getDomainInfo', ['domain' => $domainName]);
        $domains = $this->namedChildren($reply, 'domain');
        $expirations = $this->namedChildren($reply, 'expires');
        $statuses = $this->namedChildren($reply, 'status');
        $renewals = $this->namedChildren($reply, 'auto_renew');
        $creationDates = $this->namedChildren($reply, 'created');
        if (count($domains) !== 1 || $this->namesiloDomain((string) $domains[0]) !== $domainName
            || count($expirations) !== 1 || count($statuses) !== 1 || count($renewals) !== 1) {
            throw new RuntimeException('NameSilo domain snapshot is incomplete or mismatched.');
        }
        foreach ([$domains, $expirations, $statuses, $renewals, $creationDates] as $fields) {
            if (count($fields) > 1 || (isset($fields[0]) && count($fields[0]->children() ?? []) !== 0)) {
                throw new RuntimeException('NameSilo domain snapshot field is ambiguous.');
            }
        }
        $expiresAt = $this->namesiloDate((string) $expirations[0]);
        $status = strtolower(trim((string) $statuses[0]));
        if (!in_array($status, ['active', 'ok', 'expired', 'pending', 'failed'], true)) {
            throw new RuntimeException('NameSilo domain snapshot has an unsupported status.');
        }
        $renew = strtolower(trim((string) $renewals[0]));
        if (!in_array($renew, ['yes', 'no', '1', '0'], true)) {
            throw new RuntimeException('NameSilo domain snapshot has an invalid renewal flag.');
        }
        return [
            'provider' => 'namesilo',
            // Local stable reference, explicitly not a registrar transaction/order ID.
            'provider_reference' => 'namesilo-sync-' . substr(sha1($domainName), 0, 18),
            'status' => $expiresAt < date('Y-m-d H:i:s') ? 'expired' : ($status === 'ok' ? 'active' : $status),
            'registered_at' => isset($creationDates[0]) ? $this->namesiloDate((string) $creationDates[0]) : null,
            'expires_at' => $expiresAt, 'auto_renew' => in_array($renew, ['yes', '1'], true),
        ];
    }

    /** @return list<SimpleXMLElement> */
    private function namedChildren(SimpleXMLElement $parent, string $name): array
    {
        $nodes = [];
        foreach ($parent->children() ?? [] as $child) {
            if ($child->getName() === $name) {
                $nodes[] = $child;
            }
        }
        return $nodes;
    }

    private function namesiloDomain(string $domain): string
    {
        $domain = $this->normalizeDomain($domain);
        if (preg_match('/\A(?=.{1,253}\z)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}\z/D', $domain) !== 1) {
            throw new RuntimeException('NameSilo requires a valid ASCII domain name.');
        }
        return $domain;
    }

    private function namesiloPrice(string $price): float
    {
        if (preg_match('/\A(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,2})?\z/D', $price) !== 1) {
            throw new RuntimeException('NameSilo availability response has an invalid price.');
        }
        return (float) $price;
    }

    private function namesiloDate(string $value): string
    {
        $format = strlen($value) === 10 ? 'Y-m-d' : 'Y-m-d H:i:s';
        $date = DateTimeImmutable::createFromFormat('!' . $format, $value);
        if ($date === false || $date->format($format) !== $value) {
            throw new RuntimeException('NameSilo domain snapshot has an invalid date.');
        }
        return $date->format('Y-m-d H:i:s');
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

    private function normalizeDomain(string $domainName): string
    {
        $domainName = strtolower(trim($domainName));
        // One terminal DNS root dot is canonical; more leave an empty label
        // that the domain validator must reject rather than silently repair.
        return str_ends_with($domainName, '.') ? substr($domainName, 0, -1) : $domainName;
    }

    /**
     * @param array<string, scalar|null> $query
     */
    private function namesiloRequest(string $operation, array $query): SimpleXMLElement
    {
        if ($this->apiKey === '') {
            throw new RuntimeException('Registrar integration is not configured.');
        }

        $endpoint = rtrim($this->namesiloEndpoint, '/');
        if ($endpoint !== 'https://www.namesilo.com/api'
            || !in_array($operation, ['checkRegisterAvailability', 'getDomainInfo', 'getPrices'], true)) {
            throw new RuntimeException('NameSilo endpoint or operation is unavailable.');
        }
        $url = $endpoint . '/' . $operation . '?' . http_build_query([
            'version' => '1', 'type' => 'xml', 'key' => $this->apiKey, ...$query,
        ], '', '&', PHP_QUERY_RFC3986);
        $maxBytes = $operation === 'getPrices' ? 262144 : 65536;
        try {
            $response = $this->dispatchApiRequest('GET', $url, ['Cache-Control: no-store', 'Pragma: no-cache'], '', $maxBytes);
        } catch (\Throwable) {
            // No provider detail, XML fragment, URL, key or chained exception may
            // reach jobs, audit, customer flashes, or registrar event storage.
            throw new RuntimeException('NameSilo read request failed; no registrar mutation was attempted.');
        }
        if ($response['status'] !== 200 || $response['body'] === '' || strlen($response['body']) > $maxBytes
            || preg_match('/<!DOCTYPE|<!ENTITY/i', $response['body']) === 1) {
            throw new RuntimeException('NameSilo read response is unavailable or invalid.');
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $xml = new SimpleXMLElement($response['body'], LIBXML_NONET);
        } catch (\Throwable) {
            throw new RuntimeException('NameSilo read response is invalid XML.');
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $replies = $this->namedChildren($xml, 'reply');
        $requests = $this->namedChildren($xml, 'request');
        if ($xml->getName() !== 'namesilo' || $xml->getDocNamespaces(true) !== []
            || count($replies) !== 1 || count($requests) !== 1) {
            throw new RuntimeException('NameSilo read response envelope is invalid.');
        }
        $codes = $this->namedChildren($replies[0], 'code');
        $operations = $this->namedChildren($requests[0], 'operation');
        if (count($codes) !== 1 || count($operations) !== 1
            || count($codes[0]->children() ?? []) !== 0 || count($operations[0]->children() ?? []) !== 0
            || (string) $operations[0] !== $operation) {
            throw new RuntimeException('NameSilo read response envelope is invalid.');
        }
        if ((string) $codes[0] !== '300') {
            throw new RuntimeException('NameSilo read request was not successful.');
        }
        return $replies[0];
    }

    /**
     * @param non-empty-string $method
     * @param list<string> $headers
     * @param 65536|262144 $maxBytes
     * @return array{status: int, body: string}
     */
    private function dispatchApiRequest(string $method, string $url, array $headers, string $body, int $maxBytes): array
    {
        if ($this->apiClient !== null) {
            $response = ($this->apiClient)($method, $url, $headers, $body);

            if (!is_array($response)) {
                throw new RuntimeException('Registrar API client must return an array response.');
            }

            if (!isset($response['status'], $response['body']) || !is_int($response['status'])
                || !is_string($response['body']) || strlen($response['body']) > $maxBytes) {
                throw new RuntimeException('Registrar API client returned an invalid response.');
            }
            return ['status' => $response['status'], 'body' => $response['body']];
        }

        return $this->defaultApiRequest($method, $url, $headers, $body, $maxBytes);
    }

    /**
     * @param non-empty-string $method
     * @param list<string> $headers
     * @param 65536|262144 $maxBytes
     * @return array{status: int, body: string}
     */
    private function defaultApiRequest(string $method, string $url, array $headers, string $body, int $maxBytes): array
    {
        if (function_exists('curl_init')) {
            $curl = curl_init($url);

            if ($curl === false) {
                throw new RuntimeException('Failed to initialize registrar API cURL handle.');
            }

            $responseBody = '';
            curl_setopt($curl, CURLOPT_FOLLOWLOCATION, false);
            curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, 5);
            curl_setopt($curl, CURLOPT_TIMEOUT, 20);
            curl_setopt($curl, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
            curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);
            curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($curl, CURLOPT_WRITEFUNCTION, static function ($handle, string $chunk) use (&$responseBody, $maxBytes): int {
                if (strlen($responseBody) + strlen($chunk) > $maxBytes) { return 0; }
                $responseBody .= $chunk;
                return strlen($chunk);
            });
            $success = curl_exec($curl);
            if ($success === false) {
                curl_close($curl);
                throw new RuntimeException('Registrar API request failed.');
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
                'follow_location' => 0,
                'max_redirects' => 0,
            ],
        ]);
        $responseBody = @file_get_contents($url, false, $context, 0, $maxBytes + 1);

        if ($responseBody === false) {
            throw new RuntimeException('Registrar API request failed.');
        }

        $statusLine = '';
        if (isset($http_response_header[0])) {
            $statusLine = $http_response_header[0];
        }

        preg_match('/\s(\d{3})\s/', $statusLine, $matches);
        $status = isset($matches[1]) ? (int) $matches[1] : 0;

        return [
            'status' => $status,
            'body' => (string) $responseBody,
        ];
    }
}
