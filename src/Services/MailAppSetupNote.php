<?php

declare(strict_types=1);

namespace App\Services;

final class MailAppSetupNote
{
    /** @param array<mixed> $settings
     * @return array<string,string>
     */
    public static function connectionLines(array $settings): array
    {
        $host = (string) ($settings['hostname'] ?? '');
        $common = (string) ($settings['security'] ?? '');
        $imap = self::transport($settings['imap_security'] ?? null);
        $smtp = self::transport($settings['smtp_security'] ?? null);
        $lines = ['Incoming (IMAP)' => $host . ':' . (string) ($settings['imap_port'] ?? '')];
        if (($settings['pop_enabled'] ?? true) === true) {
            $lines['Incoming (POP)'] = $host . ':' . (string) ($settings['pop_port'] ?? '');
        }
        $lines['Outgoing (SMTP)'] = $host . ':' . (string) ($settings['smtp_port'] ?? '');
        if ($imap === null && $smtp === null) {
            $lines['Security'] = $common;
        } else {
            $lines['IMAP security'] = $imap ?? $common;
            $lines['SMTP security'] = $smtp ?? $common;
            if (isset($lines['Incoming (POP)'])) {
                $lines['POP security'] = $common;
            }
        }
        return $lines;
    }

    /** @param array<mixed> $settings */
    public static function text(array $settings, ?string $username = null): string
    {
        $lines = [];
        foreach (self::connectionLines($settings) as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        $lines[] = 'Username: ' . ($username ?? 'your full mailbox address');
        $lines[] = 'Password is not included. Use your mailbox password.';
        $lines[] = 'These are saved settings, not a sign-in or delivery check.';
        return implode("\n", $lines);
    }

    private static function transport(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $mode = strtoupper(trim($value));
        return in_array($mode, ['SSL/TLS', 'STARTTLS'], true) ? $mode : null;
    }
}
