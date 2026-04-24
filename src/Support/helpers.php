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
    return is_string($token) && hash_equals((string) ($_SESSION['_csrf_token'] ?? ''), $token);
}

function flash(string $type, string $message): void
{
    $_SESSION['_flashes'][] = [
        'type' => $type,
        'message' => $message,
    ];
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
    unset($input['_csrf']);
    $_SESSION['_old_input'] = $input;
}

function old(string $key, string $default = ''): string
{
    return (string) ($_SESSION['_old_input'][$key] ?? $default);
}

function clear_old_input(): void
{
    unset($_SESSION['_old_input']);
}

function format_money(int|float|string $amount): string
{
    return '$' . number_format((float) $amount, 2);
}

function status_class(string $status): string
{
    $normalized = strtolower(str_replace(' ', '_', $status));

    return 'status-pill status-' . $normalized;
}
