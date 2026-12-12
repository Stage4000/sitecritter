<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use RuntimeException;

/**
 * Bounded, offline validation of candidate bytes. This is not trust-chain
 * verification, tenant admission, installation, or a served certificate check.
 *
 * @psalm-api Used by the private ACME rehearsal.
 */
final class AcmeCandidateMaterial
{
    private const PEM = '~\G\s*-----BEGIN CERTIFICATE-----\R([A-Za-z0-9+/=\r\n]+)-----END CERTIFICATE-----\s*~D';

    /**
     * @param array<mixed> $expectedNames Canonical names on the approved request.
     * @return array{leaf_sha256:string,fullchain_sha256:string,names:list<string>,valid_from:int,valid_until:int}
     */
    public static function inspect(
        string $certificate,
        string $fullchain,
        #[\SensitiveParameter] string $privateKey,
        array $expectedNames,
        DateTimeImmutable $now,
    ): array {
        if ($certificate === '' || strlen($certificate) > 32768
            || $fullchain === '' || strlen($fullchain) > 131072
            || $privateKey === '' || strlen($privateKey) > 32768) {
            throw new RuntimeException('Candidate certificate material exceeded its allowed bounds.');
        }
        $expected = self::names($expectedNames);
        $standalone = self::certificates($certificate, 1);
        $chain = self::certificates($fullchain, 16);
        $leaf = $standalone[0];
        if (!hash_equals($leaf['fingerprint'], $chain[0]['fingerprint'])) {
            throw new RuntimeException('The candidate chain does not start with its exact leaf.');
        }
        $parsed = @openssl_x509_parse($leaf['handle']);
        $start = is_array($parsed) ? ($parsed['validFrom_time_t'] ?? null) : null;
        $end = is_array($parsed) ? ($parsed['validTo_time_t'] ?? null) : null;
        if (!is_int($start) || !is_int($end) || $start <= 0 || $start > $now->getTimestamp()
            || $end <= $now->getTimestamp() || $end <= $start) {
            throw new RuntimeException('The candidate leaf validity is not usable now.');
        }
        /** @var mixed $san */
        $san = $parsed['extensions']['subjectAltName'] ?? null;
        if (!is_string($san) || strlen($san) > 8192) {
            throw new RuntimeException('The candidate leaf has no usable DNS names.');
        }
        $observed = [];
        foreach (explode(', ', $san) as $entry) {
            if (!str_starts_with($entry, 'DNS:')) {
                throw new RuntimeException('The candidate leaf contains a non-DNS name.');
            }
            $observed[] = substr($entry, 4);
        }
        if (self::names($observed) !== $expected) {
            throw new RuntimeException('The candidate leaf does not match the approved DNS names.');
        }
        // Require a bounded unencrypted key; do not prompt or print key material.
        if (preg_match('~\A-----BEGIN (PRIVATE KEY|RSA PRIVATE KEY|EC PRIVATE KEY)-----\R'
            . '[A-Za-z0-9+/=\r\n]+-----END \1-----\s*\z~D', $privateKey) !== 1) {
            throw new RuntimeException('The candidate key is not an unencrypted PEM key.');
        }
        $key = @openssl_pkey_get_private($privateKey, '');
        if ($key === false || !@openssl_x509_check_private_key($leaf['handle'], $key)) {
            throw new RuntimeException('The candidate leaf and key do not match.');
        }
        return ['leaf_sha256'=>$leaf['fingerprint'], 'fullchain_sha256'=>hash('sha256', $fullchain),
            'names'=>$expected, 'valid_from'=>$start, 'valid_until'=>$end];
    }

    /**
     * @param array<mixed> $entries
     * @return list<string>
     */
    private static function names(array $entries): array
    {
        if ($entries === [] || !array_is_list($entries) || count($entries) > 32) {
            throw new RuntimeException('Candidate DNS names are missing or unbounded.');
        }
        $label = '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?';
        $result = [];
        foreach ($entries as $name) {
            if (!is_string($name) || strlen($name) > 253
                || preg_match('~\A(?:\*\.)?' . $label . '(?:\.' . $label . ')+\z~D', $name) !== 1) {
                throw new RuntimeException('Candidate DNS names must be canonical.');
            }
            if (in_array($name, $result, true)) {
                throw new RuntimeException('A candidate DNS name is repeated.');
            }
            $result[] = $name;
        }
        sort($result, SORT_STRING);
        return $result;
    }

    /** @return non-empty-list<array{fingerprint:string,handle:\OpenSSLCertificate}> */
    private static function certificates(string $pem, int $limit): array
    {
        $offset = 0;
        $size = strlen($pem);
        $certificates = [];
        while ($offset < $size) {
            if (count($certificates) >= $limit || preg_match(self::PEM, $pem, $match, 0, $offset) !== 1) {
                throw new RuntimeException('The candidate certificate chain contains unexpected data.');
            }
            $offset += strlen($match[0]);
            $certificate = @openssl_x509_read(trim($match[0]));
            $fingerprint = $certificate === false ? false : openssl_x509_fingerprint($certificate, 'sha256');
            if ($certificate === false || $fingerprint === false || preg_match('/\A[a-f0-9]{64}\z/D', $fingerprint) !== 1) {
                throw new RuntimeException('A candidate certificate could not be parsed.');
            }
            $certificates[] = ['fingerprint'=>$fingerprint, 'handle'=>$certificate];
        }
        if ($certificates === []) {
            throw new RuntimeException('The candidate certificate chain is empty.');
        }
        return $certificates;
    }
}
