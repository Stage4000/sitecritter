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

    public function isCheckoutConfigured(?bool $liveMode = null): bool
    {
        if ($liveMode === null) {
            return $this->secretKey !== '';
        }

        $prefix = $liveMode ? '/\A(?:sk|rk)_live_/' : '/\A(?:sk|rk)_test_/';
        return preg_match($prefix, $this->secretKey) === 1;
    }

    public function isWebhookConfigured(): bool
    {
        return $this->webhookSecret !== '';
    }

    /**
     * @psalm-api Creates a Checkout session for the billing application.
     * @return array{id:string,url:string}
     */
    public function createCheckoutSession(
        int $invoiceId,
        int $customerId,
        string $currency,
        int $amountMinorUnits,
        string $successUrl,
        string $cancelUrl,
        ?string $idempotencyKey = null,
        ?string $sandboxConfiguration = null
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

        $this->requireSandboxCheckoutKey($sandboxConfiguration);
        if ($sandboxConfiguration !== null) {
            $payload['payment_method_configuration'] = $sandboxConfiguration;
        }
        $response = $this->sendFormRequest('/checkout/sessions', $payload, 'POST', $idempotencyKey);
        self::confirmSandboxConfiguration($response, $sandboxConfiguration);

        if (!isset($response['id'], $response['url']) || !is_string($response['id']) || !is_string($response['url'])) {
            throw new RuntimeException('Stripe checkout session response is missing required fields.');
        }

        if (preg_match('/\Acs_[A-Za-z0-9_]{1,252}\z/D', $response['id']) !== 1
            || ($response['object'] ?? null) !== 'checkout.session' || ($response['mode'] ?? null) !== 'payment'
            || ($response['status'] ?? null) !== 'open' || ($response['payment_status'] ?? null) !== 'unpaid'
            || !self::matchesCheckoutInvoice($response, $invoiceId, $customerId, $currency, $amountMinorUnits)) {
            throw new RuntimeException('The provider checkout does not match the saved invoice.');
        }
        if (!self::isCheckoutUrl($response['url'])) {
            throw new RuntimeException('Stripe checkout did not return a usable HTTPS link.');
        }
        return [
            'id' => $response['id'],
            'url' => $response['url'],
        ];
    }

    /**
     * @psalm-api Retrieves a stored Checkout session for the billing application.
     * @return array{status:string,payment:string,url:?string}
     */
    public function retrieveCheckoutSession(string $session, int $invoice, int $customer, string $currency, int $cents,
        ?string $sandboxConfiguration = null): array
    {
        if (preg_match('/\Acs_[A-Za-z0-9_]{1,252}\z/D', $session) !== 1) {
            throw new RuntimeException('The saved checkout session is invalid.');
        }
        $this->requireSandboxCheckoutKey($sandboxConfiguration);
        $row = $this->sendFormRequest('/checkout/sessions/' . $session, [], 'GET');
        if (($row['id'] ?? null) !== $session
            || !self::matchesCheckoutInvoice($row, $invoice, $customer, $this->normalizeCurrency($currency), $cents)
            || !is_string($row['status'] ?? null) || !is_string($row['payment_status'] ?? null)) {
            throw new RuntimeException('The provider checkout does not match the saved invoice.');
        }
        $url = is_string($row['url'] ?? null) && self::isCheckoutUrl($row['url']) ? $row['url'] : null;
        self::confirmSandboxConfiguration($row, $sandboxConfiguration);
        return ['status'=>$row['status'],'payment'=>$row['payment_status'],'url'=>$url];
    }

    /** @param array<mixed> $row */
    private static function matchesCheckoutInvoice(array $row, int $invoice, int $customer, string $currency, int $cents): bool
    {
        if (!is_array($row['metadata'] ?? null)) {
            return false;
        }
        $metadata = $row['metadata'];
        return ($metadata['invoice_id'] ?? null) === (string) $invoice
            && ($metadata['customer_id'] ?? null) === (string) $customer
            && ($row['amount_total'] ?? null) === $cents && ($row['currency'] ?? null) === $currency;
    }

    private static function isCheckoutUrl(string $url): bool
    {
        $parts = parse_url($url);
        return is_array($parts) && ($parts['scheme'] ?? null) === 'https' && ($parts['host'] ?? '') !== ''
            && !isset($parts['user']) && !isset($parts['pass']) && filter_var($url, FILTER_VALIDATE_URL) !== false;
    }

    /** @psalm-api Shared validator for the optional development-only setting. */
    public static function sandboxCheckoutConfiguration(mixed $value): ?string
    {
        if ($value === '') { return null; }
        if (!is_string($value) || preg_match('/\Apmc_[A-Za-z0-9]{1,128}\z/D', $value) !== 1) {
            throw new RuntimeException('The Stripe sandbox payment settings could not be verified.');
        }
        return $value;
    }

    private function requireSandboxCheckoutKey(?string $configuration): void
    {
        if ($configuration !== null && (self::sandboxCheckoutConfiguration($configuration) === null
            || preg_match('/\A(?:sk|rk)_test_/', $this->secretKey) !== 1)) {
            throw new RuntimeException('The invoice payment configuration can only be used with Stripe test credentials.');
        }
    }

    /** @param array<mixed> $response */
    private static function confirmSandboxConfiguration(array $response, ?string $configuration): void
    {
        if ($configuration === null) { return; }
        $details = $response['payment_method_configuration_details'] ?? null;
        if (($response['livemode'] ?? null) !== false || !is_array($details) || ($details['id'] ?? null) !== $configuration) {
            throw new RuntimeException('Stripe did not confirm the sandbox payment configuration for this invoice.');
        }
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
        return UsdAmount::currency($currency);
    }

    /** Exact positive cents; never round, truncate, coerce malformed input or convert currencies. */
    public function toMinorUnits(int|float|string $amount, string $currency = 'USD'): int
    {
        return UsdAmount::minorUnits($amount, $currency);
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
    private function sendFormRequest(string $path, array $formData, string $method = 'POST', ?string $idempotencyKey = null): array
    {
        $body = http_build_query($formData);
        $url = self::API_BASE . $path;
        $headers = [
            'Authorization: Bearer ' . $this->secretKey,
            'Stripe-Version: ' . self::API_VERSION,
            'Content-Type: application/x-www-form-urlencoded',
        ];

        if ($idempotencyKey !== null) {
            if (preg_match('/\A[a-zA-Z0-9_-]{1,255}\z/D', $idempotencyKey) !== 1) {
                throw new RuntimeException('Stripe checkout attempt key is invalid.');
            }
            $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
        }
        if ($this->httpClient !== null) {
            try {
                $response = ($this->httpClient)($method, $url, $headers, $body);
            } catch (\Throwable) {
                throw new RuntimeException('Stripe request could not be completed.');
            }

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

            $options = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_TIMEOUT => 30,
            ];
            if ($method === 'POST') {
                $options[CURLOPT_POST] = true;
                $options[CURLOPT_POSTFIELDS] = $body;
            }
            curl_setopt_array($curl, $options);

            $rawBody = curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
            curl_close($curl);

            if ($rawBody === false) {
                throw new RuntimeException('Stripe request could not be completed.');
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
            throw new RuntimeException('Stripe rejected the request.');
        }

        return $decoded;
    }
}
