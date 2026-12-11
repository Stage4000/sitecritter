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

        if (!self::rsaPublicKey($keyBytes)) {
            throw new RuntimeException('Authoritative mail DNS requires a valid RSA MAIL_DKIM_PUBLIC_KEY of at least 1024 bits.');
        }

        return [$host, $ipv4, base64_encode($keyBytes)];
    }

    private static function rsaPublicKey(string $bytes): bool
    {
        if (!function_exists('openssl_pkey_get_public')) {
            return false;
        }
        foreach (['PUBLIC KEY','RSA PUBLIC KEY'] as $label) {
            $pem = "-----BEGIN $label-----\n" . chunk_split(base64_encode($bytes), 64, "\n") . "-----END $label-----\n";
            $key = @openssl_pkey_get_public($pem);
            if ($key === false) {
                continue;
            }
            $info = openssl_pkey_get_details($key);
            if ($info === false || $info['type'] !== OPENSSL_KEYTYPE_RSA || $info['bits'] < 1024) {
                return false;
            }
            $publicPem = $info['key'] ?? null;
            /** @var mixed $parts */
            $parts = $info['rsa'] ?? null;
            $modulus = is_array($parts) ? ($parts['n'] ?? null) : null;
            $exponent = is_array($parts) ? ($parts['e'] ?? null) : null;
            if (!is_string($publicPem) || !is_string($modulus) || !is_string($exponent)) {
                return false;
            }
            // Compare a complete public encoding, not merely the bytes OpenSSL
            // could parse. Never accept trailing data or private-key material.
            $spki = preg_replace('/-----[A-Z ]+-----|\s+/', '', $publicPem);
            $pkcs1 = self::der(0x30, self::derInteger($modulus) . self::derInteger($exponent));
            return $spki === base64_encode($bytes) || $pkcs1 === $bytes;
        }
        return false;
    }

    private static function derInteger(string $unsigned): string
    {
        $positive = ltrim($unsigned, "\x00");
        if ($positive === '' || (ord($positive[0]) & 0x80) !== 0) {
            $positive = "\x00" . $positive;
        }
        return self::der(0x02, $positive);
    }

    private static function der(int $tag, string $value): string
    {
        $size = strlen($value);
        if ($size < 128) {
            return pack('CC', $tag, $size) . $value;
        }
        $sizeBytes = ltrim(pack('N', $size), "\x00");
        return pack('CC', $tag, 0x80 | strlen($sizeBytes)) . $sizeBytes . $value;
    }
}
