<?php

declare(strict_types=1);

function env(string $key, ?string $default = null): ?string
{
    static $loaded = false;

    if (!$loaded) {
        $envPath = dirname(__DIR__, 2) . '/.env';

        if (is_file($envPath)) {
            $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];

            foreach ($lines as $line) {
                $line = trim($line);

                if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                    continue;
                }

                [$name, $value] = explode('=', $line, 2);
                $name = trim($name);
                $value = trim($value, " \t\n\r\0\x0B\"'");

                if (getenv($name) === false) {
                    putenv($name . '=' . $value);
                    $_ENV[$name] = $value;
                }
            }
        }

        $loaded = true;
    }

    $value = getenv($key);

    return $value === false ? $default : $value;
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['_csrf_token'];
}

function csrf_input(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(?string $token): bool
{
    return \App\Support\CsrfToken::verify($token);
}

function flash(string $type, string $message): void
{
    \App\Support\FlashMessages::add($type, $message);
}

/**
 * @return list<array{type: string, message: string}>
 */
function consume_flashes(): array
{
    $flashes = $_SESSION['_flashes'] ?? [];
    unset($_SESSION['_flashes']);

    return $flashes;
}

/**
 * @param array<string, mixed> $input
 */
function remember_input(array $input): void
{
    // Auth forms are the only callers. Retain identity fields, never a request
    // payload, credential, CSRF token, nested value or arbitrary unknown key.
    $retained = [];
    foreach (['company_name' => 1024, 'full_name' => 1024, 'email' => 254] as $key => $limit) {
        $value = $input[$key] ?? null;
        if (is_string($value) && strlen($value) <= $limit && !str_contains($value, "\0") && preg_match('//u', $value) === 1) {
            $retained[$key] = $value;
        }
    }
    if ($retained === []) { clear_old_input(); }
    else { $_SESSION['_old_input'] = $retained; }
}

function sanitize_old_input(): void
{
    if (isset($_SESSION) && array_key_exists('_old_input', $_SESSION)) {
        $previous = $_SESSION['_old_input'];
        remember_input(is_array($previous) ? $previous : []);
    }
}

function old(string $key, string $default = ''): string
{
    sanitize_old_input();
    $value = $_SESSION['_old_input'][$key] ?? $default;
    return is_string($value) ? $value : $default;
}

function clear_old_input(): void
{
    unset($_SESSION['_old_input']);
}

function format_money(int|float|string $amount): string
{
    return '$' . number_format((float) $amount, 2);
}

/** Display a recorded invoice total without converting currencies or substituting a dollar sign. */
function format_invoice_total(mixed $amount, mixed $currency): string
{
    if ((!is_string($amount) && !is_int($amount) && !is_float($amount))
        || preg_match('/\A(-?)([0-9]{1,10})(?:\.([0-9]{1,2}))?\z/D', (string) $amount, $parts) !== 1) {
        return 'Saved amount unavailable';
    }

    $whole = ltrim($parts[2], '0');
    $whole = $whole === '' ? '0' : $whole;
    $grouped = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $whole) ?? $whole;
    $fraction = str_pad($parts[3] ?? '', 2, '0');
    $sign = $parts[1] === '-' && ($whole !== '0' || $fraction !== '00') ? '-' : '';
    $recordedCurrency = is_string($currency) && preg_match('/\A[A-Za-z]{3}\z/D', $currency) === 1 ? strtoupper($currency) : null;

    return $sign . $grouped . '.' . $fraction . ($recordedCurrency !== null ? ' ' . $recordedCurrency : ' (currency not recorded)');
}

function status_class(string $status): string
{
    $normalized = strtolower(str_replace(' ', '_', $status));

    return 'status-pill status-' . $normalized;
}
