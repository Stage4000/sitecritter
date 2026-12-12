<?php

declare(strict_types=1);

namespace App\Services;

use Closure;
use RuntimeException;

class PixabayService
{
    private const API_ENDPOINT = 'https://pixabay.com/api/';

    private readonly bool $canonicalEndpointConfigured;

    /**
     * @param null|Closure(string, string, array<string>, string): array{status: int, body: string} $httpClient
     */
    public function __construct(
        private readonly string $apiKey,
        string $endpoint = self::API_ENDPOINT,
        private readonly ?Closure $httpClient = null
    ) {
        $this->canonicalEndpointConfigured = $endpoint === self::API_ENDPOINT || $endpoint === 'https://pixabay.com/api';
    }

    /**
     * @param array<mixed> $config
     */
    public static function fromConfig(array $config): self
    {
        return new self(
            trim((string) ($config['api_key'] ?? '')),
            trim((string) ($config['base_url'] ?? self::API_ENDPOINT)) ?: self::API_ENDPOINT
        );
    }

    public function enabled(): bool
    {
        // The search request carries the API key. A deployment override must
        // never redirect that credential to an arbitrary destination.
        return $this->apiKey !== '' && $this->canonicalEndpointConfigured;
    }

    /**
     * @return array{
     *     query: string,
     *     error: ?string,
     *     results: list<array{
     *         id: int,
     *         page_url: string,
     *         preview_url: string,
     *         web_url: string,
     *         url: string,
     *         user: string,
     *         tags: string,
     *         width: int,
     *         height: int
     *     }>
     * }
     */
    public function search(string $query, int $perPage = 12): array
    {
        $query = trim($query);
        $perPage = max(3, min(40, $perPage));

        if ($query === '') {
            return [
                'query' => '',
                'error' => null,
                'results' => [],
            ];
        }

        if (!$this->enabled()) {
            return [
                'query' => $query,
                'error' => 'Pixabay image search is unavailable.',
                'results' => [],
            ];
        }

        $params = [
            'key' => $this->apiKey,
            'q' => $query,
            'image_type' => 'photo',
            'orientation' => 'horizontal',
            'safesearch' => 'true',
            'per_page' => (string) $perPage,
        ];
        $url = self::API_ENDPOINT . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);

        try {
            $response = $this->request('GET', $url, [], '');
        } catch (\Throwable) {
            return [
                'query' => $query,
                'error' => 'Pixabay request could not be completed.',
                'results' => [],
            ];
        }

        if ($response['status'] < 200 || $response['status'] >= 300) {
            return [
                'query' => $query,
                'error' => 'Pixabay returned status ' . $response['status'] . '.',
                'results' => [],
            ];
        }

        $decoded = json_decode($response['body'], true);
        if (!is_array($decoded)) {
            return [
                'query' => $query,
                'error' => 'Pixabay returned an invalid response payload.',
                'results' => [],
            ];
        }

        $results = [];

        foreach ((array) ($decoded['hits'] ?? []) as $hit) {
            if (!is_array($hit)) {
                continue;
            }

            $webUrl = (string) ($hit['webformatURL'] ?? '');
            $largeUrl = (string) ($hit['largeImageURL'] ?? '');
            $previewUrl = (string) ($hit['previewURL'] ?? '');
            $bestUrl = $largeUrl !== '' ? $largeUrl : ($webUrl !== '' ? $webUrl : $previewUrl);

            if ($bestUrl === '') {
                continue;
            }

            $results[] = [
                'id' => (int) ($hit['id'] ?? 0),
                'page_url' => (string) ($hit['pageURL'] ?? ''),
                'preview_url' => $previewUrl,
                'web_url' => $webUrl,
                'url' => $bestUrl,
                'user' => trim((string) ($hit['user'] ?? '')),
                'tags' => trim((string) ($hit['tags'] ?? '')),
                'width' => (int) ($hit['imageWidth'] ?? 0),
                'height' => (int) ($hit['imageHeight'] ?? 0),
            ];
        }

        return [
            'query' => $query,
            'error' => null,
            'results' => $results,
        ];
    }

    /**
     * @param non-empty-string $method
     * @param array<string> $headers
     * @return array{status: int, body: string}
     */
    private function request(string $method, string $url, array $headers, string $body): array
    {
        if (is_callable($this->httpClient)) {
            $result = ($this->httpClient)($method, $url, $headers, $body);

            return [
                'status' => (int) $result['status'],
                'body' => (string) $result['body'],
            ];
        }

        if (function_exists('curl_init')) {
            $curl = curl_init($url);

            if ($curl === false) {
                throw new RuntimeException('Failed to initialize cURL.');
            }

            curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($curl, CURLOPT_FOLLOWLOCATION, false);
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
                curl_close($curl);

                throw new RuntimeException('Pixabay transport failed.');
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
            ],
        ]);

        $responseBody = @file_get_contents($url, false, $context);

        if ($responseBody === false) {
            throw new RuntimeException('HTTP request failed.');
        }

        return [
            'status' => $this->statusFromHeaders($http_response_header),
            'body' => (string) $responseBody,
        ];
    }

    /**
     * @param array<mixed> $headers
     */
    private function statusFromHeaders(array $headers): int
    {
        foreach ($headers as $header) {
            if (!is_string($header)) {
                continue;
            }

            if (!preg_match('#^HTTP/\d+(?:\.\d+)?\s+(\d{3})#', $header, $matches)) {
                continue;
            }

            return (int) $matches[1];
        }

        return 0;
    }
}
