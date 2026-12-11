<?php

declare(strict_types=1);

namespace App\Http;

class Request
{
    /**
     * @param array<mixed> $body
     * @param array<mixed> $files
     * @param array<mixed> $query
     * @param array<mixed> $routeParams
     * @param array<mixed> $server
     */
    public function __construct(
        private readonly string $method,
        private readonly string $path,
        private readonly array $query,
        private readonly array $body,
        private readonly string $rawBody,
        private readonly array $server,
        private readonly array $files = [],
        private array $routeParams = []
    ) {
    }

    public static function capture(): self
    {
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $rawBody = file_get_contents('php://input');

        if (!is_string($rawBody)) {
            $rawBody = '';
        }

        $body = $_POST;
        $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));

        if ($body === [] && $rawBody !== '' && str_contains($contentType, 'application/json')) {
            $decoded = json_decode($rawBody, true);

            if (is_array($decoded)) {
                $body = $decoded;
            }
        }

        return new self(
            strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            rtrim($uri, '/') === '' ? '/' : rtrim($uri, '/'),
            $_GET,
            $body,
            $rawBody,
            $_SERVER,
            $_FILES
        );
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $this->query[$key] ?? $default;
    }

    public function bodyInput(string $key): mixed
    {
        return $this->body[$key] ?? null;
    }

    /**
     * @param list<string> $keys
     * @return array<mixed>
     */
    public function only(array $keys): array
    {
        $values = [];

        foreach ($keys as $key) {
            $values[$key] = $this->input($key);
        }

        return $values;
    }

    /**
     * @return array<mixed>
     */
    public function all(): array
    {
        return array_merge($this->query, $this->body);
    }

    public function rawBody(): string
    {
        return $this->rawBody;
    }

    public function header(string $name, mixed $default = null): mixed
    {
        $normalized = strtoupper(str_replace('-', '_', trim($name)));
        $serverKey = 'HTTP_' . $normalized;

        if (array_key_exists($serverKey, $this->server)) {
            return $this->server[$serverKey];
        }

        if (array_key_exists($normalized, $this->server)) {
            return $this->server[$normalized];
        }

        return $default;
    }

    /**
     * @return array<mixed>
     */
    public function file(string $key): ?array
    {
        $file = $this->files[$key] ?? null;

        return is_array($file) ? $file : null;
    }

    /**
     * @param array<mixed> $params
     */
    public function setRouteParams(array $params): void
    {
        $this->routeParams = $params;
    }

    public function route(string $key, mixed $default = null): mixed
    {
        return $this->routeParams[$key] ?? $default;
    }

    /**
     * @return array<mixed>
     */
    public function routeParams(): array
    {
        return $this->routeParams;
    }

    public function ip(): string
    {
        $forwarded = trim((string) ($this->server['HTTP_X_FORWARDED_FOR'] ?? ''));

        if ($forwarded !== '') {
            $parts = explode(',', $forwarded);
            $candidate = trim($parts[0]);

            if ($candidate !== '') {
                return $candidate;
            }
        }

        $realIp = trim((string) ($this->server['HTTP_X_REAL_IP'] ?? ''));
        if ($realIp !== '') {
            return $realIp;
        }

        $remoteAddress = trim((string) ($this->server['REMOTE_ADDR'] ?? ''));

        return $remoteAddress !== '' ? $remoteAddress : 'unknown';
    }

    /** Connection peer for security limits; forwarded headers need a separate trusted-proxy policy. */
    public function peerIp(): string
    {
        $peer = trim((string) ($this->server['REMOTE_ADDR'] ?? ''));
        return filter_var($peer, FILTER_VALIDATE_IP) !== false ? $peer : 'unknown';
    }
}
