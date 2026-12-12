<?php

declare(strict_types=1);

namespace App\Http;

class Response
{
    /** @var array<string,string> */
    private readonly array $headers;

    /**
     * @param array<mixed> $headers
     */
    public function __construct(
        private readonly string $body,
        private readonly int $status = 200,
        array $headers = []
    ) {
        // Validate the whole block before send() can emit any part of it.
        $validated = [];
        foreach ($headers as $name => $value) {
            if (!is_string($name) || preg_match("/\A[!#$%&'*+.^_\x60|~0-9A-Za-z-]+\z/D", $name) !== 1) {
                throw new \InvalidArgumentException('Invalid HTTP response field name.');
            }
            if (!is_string($value) || preg_match('/[\x00-\x08\x0A-\x1F\x7F]/', $value) !== 0) {
                throw new \InvalidArgumentException('Invalid HTTP response field value.');
            }
            $validated[$name] = $value;
        }
        $this->headers = $validated;
    }

    /** @param array<string,string> $headers */
    public function withHeaders(array $headers): self
    {
        return new self($this->body, $this->status, $headers + $this->headers);
    }

    public function send(): void
    {
        http_response_code($this->status);

        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }

        echo $this->body;
    }
}
