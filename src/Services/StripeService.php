<?php

declare(strict_types=1);

namespace App\Services;

use Closure;
use RuntimeException;

class StripeService
{
    private const API_BASE = 'https://api.stripe.com/v1';
    private const API_VERSION = '2026-02-25.clover';

    public function __construct(
        private readonly string $secretKey,
        private readonly string $webhookSecret,
        private readonly ?Closure $httpClient = null
    ) {
    }

    /**
     * @param array<mixed> $config
     */
    public static function fromConfig(array $config): self
    {
        return new self(
            trim((string) ($config['secret_key'] ?? '')),
            trim((string) ($config['webhook_secret'] ?? ''))
        );
    }

    public function isCheckoutConfigured(): bool
    {
        return $this->secretKey !== '';
    }

    public function isWebhookConfigured(): bool
    {
        return $this->webhookSecret !== '';
    }

    /**
     * @return array<mixed>
     */
    public function createCheckoutSession(
        int $invoiceId,
        int $customerId,
        string $currency,
        int $amountMinorUnits,
        string $successUrl,
        string $cancelUrl
    ): array {
        if (!$this->isCheckoutConfigured()) {
            throw new RuntimeException('Stripe checkout is not configured.');
        }

        if ($invoiceId < 1 || $customerId < 1) {
            throw new RuntimeException('Stripe checkout requires valid invoice and customer identifiers.');
        }

        $currency = $this->normalizeCurrency($currency);
        if ($amountMinorUnits < 1 || $amountMinorUnits > 99_999_999) {
            throw new RuntimeException('Stripe checkout requires an amount between 1 and 99999999 USD cents.');
        }

        $payload = [
            'mode' => 'payment',
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'client_reference_id' => (string) $invoiceId,
            'line_items[0][quantity]' => '1',
            'line_items[0][price_data][currency]' => $currency,
            'line_items[0][price_data][unit_amount]' => (string) $amountMinorUnits,
            'line_items[0][price_data][product_data][name]' => 'Invoice #' . $invoiceId,
            'metadata[invoice_id]' => (string) $invoiceId,
            'metadata[customer_id]' => (string) $customerId,
        ];

        $response = $this->sendFormRequest('/checkout/sessions', $payload);

        if (!isset($response['id'], $response['url']) || !is_string($response['id']) || !is_string($response['url'])) {
            throw new RuntimeException('Stripe checkout session response is missing required fields.');
        }

        return [
            'id' => $response['id'],
            'url' => $response['url'],
        ];
    }

    public function verifySignature(string $payload, string $signatureHeader, int $toleranceSeconds = 300): bool
    {
        if (!$this->isWebhookConfigured()) {
            return false;
        }

        $parts = $this->parseSignatureHeader($signatureHeader);
        $timestamp = (int) ($parts['t'] ?? 0);
        $signatures = $parts['v1'] ?? [];

        if ($timestamp < 1 || $signatures === []) {
            return false;
        }

        if (abs(time() - $timestamp) > $toleranceSeconds) {
            return false;
        }

        $signedPayload = $timestamp . '.' . $payload;
        $expected = hash_hmac('sha256', $signedPayload, $this->webhookSecret);

        foreach ($signatures as $candidate) {
            if (hash_equals($expected, $candidate)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<mixed>
     */
    public function verifyAndParseWebhook(string $payload, string $signatureHeader): array
    {
        if (!$this->verifySignature($payload, $signatureHeader)) {
            throw new RuntimeException('Invalid Stripe webhook signature.');
        }

        $event = json_decode($payload, true);

        if (!is_array($event)) {
            throw new RuntimeException('Unable to decode Stripe webhook payload.');
        }

        return $event;
    }

    /**
     * @param array<mixed> $event
     */
    public function extractInvoiceIdFromEvent(array $event): int
    {
        $object = $event['data']['object'] ?? null;

        if (!is_array($object)) {
            return 0;
        }

        $metadata = $object['metadata'] ?? null;

        if (is_array($metadata) && isset($metadata['invoice_id'])) {
            return max(0, (int) $metadata['invoice_id']);
        }

        if (isset($object['client_reference_id'])) {
            return max(0, (int) $object['client_reference_id']);
        }

        return 0;
    }

    /**
     * @param array<mixed> $event
     */
    public function extractSessionReferenceFromEvent(array $event): string
    {
        $object = $event['data']['object'] ?? null;

        if (!is_array($object)) {
            return '';
        }

        return trim((string) ($object['id'] ?? ''));
    }

    /** The current catalog and dollar-only views support USD, not arbitrary exponents. */
    public function normalizeCurrency(string $currency): string
    {
        if (strtolower($currency) !== 'usd') {
            throw new RuntimeException('Stripe billing currently supports USD invoices only.');
        }
        return 'usd';
    }

    /** Exact positive cents; never round, truncate, coerce malformed input or convert currencies. */
    public function toMinorUnits(int|float|string $amount, string $currency = 'USD'): int
    {
        $this->normalizeCurrency($currency);
        // Preserve the existing numeric call interface, but reject a lossy float
        // stringification. Database DECIMAL values must reach here as strings.
        if (is_float($amount) && (!is_finite($amount) || (float) (string) $amount !== $amount)) {
            throw new RuntimeException('Invoice amount must be an exact USD decimal.');
        }
        $decimal = (string) $amount;
        if (preg_match('/\A(0|[1-9][0-9]{0,5})(?:\.([0-9]{1,2}))?\z/D', $decimal, $parts) !== 1) {
            throw new RuntimeException('Invoice amount must be an exact USD decimal within the supported payment range.');
        }
        $cents = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
        if ($cents < 1 || $cents > 99_999_999) {
            throw new RuntimeException('Invoice amount must be between 1 and 99999999 USD cents.');
        }
        return $cents;
    }

    /**
     * @return array<mixed>
     */
    private function parseSignatureHeader(string $signatureHeader): array
    {
        $result = ['v1' => []];
        $pairs = array_filter(array_map('trim', explode(',', $signatureHeader)));

        foreach ($pairs as $pair) {
            if (!str_contains($pair, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $pair, 2);
            $key = trim($key);
            $value = trim($value);

            if ($key === 'v1') {
                $result['v1'][] = $value;
                continue;
            }

            if ($key === 't') {
                $result['t'] = $value;
            }
        }

        return $result;
    }

    /**
     * @param array<mixed> $formData
     * @return array<mixed>
     */
    private function sendFormRequest(string $path, array $formData): array
    {
        $body = http_build_query($formData);
        $url = self::API_BASE . $path;
        $headers = [
            'Authorization: Bearer ' . $this->secretKey,
            'Stripe-Version: ' . self::API_VERSION,
            'Content-Type: application/x-www-form-urlencoded',
        ];

        if ($this->httpClient !== null) {
            $response = ($this->httpClient)('POST', $url, $headers, $body);

            if (!is_array($response)) {
                throw new RuntimeException('Stripe HTTP client did not return an array response.');
            }

            $status = (int) ($response['status'] ?? 0);
            $rawBody = (string) ($response['body'] ?? '');
        } else {
            $curl = curl_init($url);

            if ($curl === false) {
                throw new RuntimeException('Unable to initialize Stripe request.');
            }

            curl_setopt_array($curl, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_TIMEOUT => 30,
            ]);

            $rawBody = curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $error = curl_error($curl);
            curl_close($curl);

            if ($rawBody === false) {
                throw new RuntimeException('Stripe request failed: ' . $error);
            }

            if (!is_string($rawBody)) {
                throw new RuntimeException('Stripe request returned a non-string payload.');
            }
        }

        $decoded = json_decode($rawBody, true);

        if (!is_array($decoded)) {
            throw new RuntimeException('Stripe returned an invalid JSON response.');
        }

        if ($status < 200 || $status > 299) {
            $message = (string) ($decoded['error']['message'] ?? 'Stripe request failed.');
            throw new RuntimeException($message);
        }

        return $decoded;
    }
}
