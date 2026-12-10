<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Validate installation inputs before generating authoritative managed mail records. */
final class MailDnsPublicationPolicy
{
    /** @return array{string,string,string} Exact normalized hostname, IPv4 and DKIM public-key text. */
    public static function authoritativeSettings(string $host, string $ipv4, string $dkim): array
    {
        $host = strtolower(rtrim(trim($host), '.'));
        if (!str_contains($host, '.') || filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false
            || filter_var($host, FILTER_VALIDATE_IP) !== false
            || preg_match('/\.(?:example|invalid|localhost|test)\z/D', $host) === 1) {
            throw new RuntimeException('Authoritative mail DNS requires a real MAIL_HOST hostname.');
        }

        $ipv4 = trim($ipv4);
        if (filter_var($ipv4, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false
            || preg_match('/\A(?:0\.|127\.|192\.0\.2\.|198\.51\.100\.|203\.0\.113\.)/', $ipv4) === 1
            || (int) explode('.', $ipv4, 2)[0] >= 224) {
            throw new RuntimeException('Authoritative mail DNS requires a non-example IPv4 MAIL_IP.');
        }

        $dkim = trim($dkim);
        if (strlen($dkim) > 4096 || preg_match('/\A[A-Za-z0-9+\/]+={0,2}\z/D', $dkim) !== 1) {
            throw new RuntimeException('Authoritative mail DNS requires the base64 MAIL_DKIM_PUBLIC_KEY.');
        }
        $keyBytes = base64_decode($dkim, true);
        if ($keyBytes === false || strlen($keyBytes) < 64 || rtrim(base64_encode($keyBytes), '=') !== rtrim($dkim, '=')) {
            throw new RuntimeException('Authoritative mail DNS requires the base64 MAIL_DKIM_PUBLIC_KEY.');
        }

        return [$host, $ipv4, base64_encode($keyBytes)];
    }
}
