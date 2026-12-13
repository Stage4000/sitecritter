<?php

declare(strict_types=1);

namespace App\Services;

use Throwable;

/** One fixed-path HTTPS GET, pinned to an already approved global address. No redirects or fallback. */
final class SiteConnectionHttps
{
    public const MAX_BODY = 512;
    public const MAX_HEADERS = 8192;

    /** A CA file is a trusted constructor seam for disposable transport acceptance, never a request option. */
    public function __construct(private readonly ?string $caFile = null) {}

    /** @return array{tls:array{state:string,reason:string},content:array{state:string,reason:string},httpStatus:?int,tlsExpiresAt?:string} */
    public function request(string $hostname, string $address, string $challengeId, string $expectedBytes): array
    {
        $unavailable = static function (string $reason): array {
            $part = ['state' => 'unavailable', 'reason' => $reason];
            return ['tls' => $part, 'content' => $part, 'httpStatus' => null];
        };
        $address = SiteConnectionAddress::canonical($address);
        if (!SiteConnectionAddress::hostname($hostname) || $address === null || !SiteConnectionAddress::isPublic($address)
            || preg_match('/\A[a-f0-9]{32}\z/D', $challengeId) !== 1 || $expectedBytes === '' || strlen($expectedBytes) > self::MAX_BODY) {
            return $unavailable('https_unavailable');
        }
        if (!function_exists('curl_init')) { return $unavailable('https_unavailable'); }
        $curl = curl_init('https://' . $hostname . '/sitecritter-connection-' . $challengeId . '.txt');
        if ($curl === false) { return $unavailable('https_unavailable'); }
        $body = ''; $headerBytes = 0; $limited = false; $peerRejected = false;
        $pinned = str_contains($address, ':') ? '[' . $address . ']' : $address;
        try {
            $options = [
                CURLOPT_RESOLVE => [$hostname . ':443:' . $pinned], CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION => false, CURLOPT_MAXREDIRS => 0,
                CURLOPT_CONNECTTIMEOUT_MS => 2000, CURLOPT_TIMEOUT_MS => 6000, CURLOPT_NOSIGNAL => true,
                CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_SSLVERSION => CURL_SSLVERSION_TLSv1_2,
                CURLOPT_PROXY => '', CURLOPT_NOPROXY => '*', CURLOPT_PROXYAUTH => CURLAUTH_NONE,
                CURLOPT_NETRC => CURL_NETRC_IGNORED, CURLOPT_HTTPAUTH => CURLAUTH_NONE,
                CURLOPT_FRESH_CONNECT => true, CURLOPT_FORBID_REUSE => true,
                CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1, CURLOPT_HTTPGET => true,
                CURLOPT_ACCEPT_ENCODING => 'identity', CURLOPT_HTTP_CONTENT_DECODING => false,
                CURLOPT_USERAGENT => 'SiteCritter-Connection-Check/1',
                CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$headerBytes, &$limited): int {
                    $headerBytes += strlen($line);
                    if ($headerBytes > self::MAX_HEADERS) { $limited = true; return 0; }
                    return strlen($line);
                },
                CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body, &$limited): int {
                    if (strlen($body) + strlen($chunk) > self::MAX_BODY) { $limited = true; return 0; }
                    $body .= $chunk;
                    return strlen($chunk);
                },
            ];
            // On supported runtimes check the selected peer before sending the proof request.
            // Older runtimes retain the fixed address pin and the post-transfer peer check.
            if (defined('CURLOPT_PREREQFUNCTION') && defined('CURL_PREREQFUNC_OK') && defined('CURL_PREREQFUNC_ABORT')) {
                $permit = CURL_PREREQFUNC_OK;
                $abort = CURL_PREREQFUNC_ABORT;
                $options[CURLOPT_PREREQFUNCTION] = static function (mixed ...$endpoint) use ($address, $permit, $abort, &$peerRejected): int {
                    if (self::matchesPeer($endpoint[1] ?? null, $endpoint[3] ?? null, $address)) {
                        return $permit;
                    }
                    $peerRejected = true;
                    return $abort;
                };
            }
            if ($this->caFile !== null) { $options[CURLOPT_CAINFO] = $this->caFile; }
            if (!curl_setopt_array($curl, $options)) { return $unavailable('https_unavailable'); }
            try { curl_setopt($curl, CURLOPT_CERTINFO, true); }
            catch (Throwable) { /* Expiry is optional; certificate verification is not. */ }
            $success = curl_exec($curl);
            $error = curl_errno($curl);
            $primary = (string) curl_getinfo($curl, CURLINFO_PRIMARY_IP);
            /** @var mixed $status */
            $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            $verified = curl_getinfo($curl, CURLINFO_SSL_VERIFYRESULT);
            if ($peerRejected || ($primary !== ''
                && !self::matchesPeer($primary, curl_getinfo($curl, CURLINFO_PRIMARY_PORT), $address))) {
                return ['tls' => ['state' => 'failed', 'reason' => 'peer_mismatch'],
                    'content' => ['state' => 'not_checked', 'reason' => 'tls_not_verified'], 'httpStatus' => null];
            }
            if (in_array($error, [CURLE_SSL_CACERT, CURLE_SSL_CONNECT_ERROR, CURLE_SSL_CERTPROBLEM, CURLE_SSL_CIPHER], true)
                || $verified !== 0) {
                return ['tls' => ['state' => 'failed', 'reason' => 'tls_verification_failed'],
                    'content' => ['state' => 'not_checked', 'reason' => 'tls_not_verified'], 'httpStatus' => null];
            }
            if (($success === false && !$limited) || $primary === '') {
                return $unavailable($error === CURLE_OPERATION_TIMEDOUT ? 'https_timeout' : 'https_failed');
            }
            $status = is_int($status) && $status >= 100 && $status <= 599 ? $status : null;
            $content = $limited ? ['state' => 'failed', 'reason' => 'response_limit']
                : ($status !== 200 ? ['state' => 'failed', 'reason' => 'http_status']
                    : (hash_equals($expectedBytes, $body) ? ['state' => 'passed', 'reason' => 'matched']
                        : ['state' => 'failed', 'reason' => 'challenge_mismatch']));
            if (!$limited && $status === null) { return $unavailable('https_failed'); }
            $result = ['tls' => ['state' => 'passed', 'reason' => 'verified'], 'content' => $content, 'httpStatus' => $status];
            try {
                /** @var array<string,mixed>|false $info */
                $info = curl_getinfo($curl);
                /** @var mixed $chain */
                $chain = $info === false ? null : ($info['certinfo'] ?? null);
                /** @var mixed $leaf */
                $leaf = is_array($chain) && is_array($chain[0] ?? null) ? ($chain[0]['Cert'] ?? null) : null;
                if (is_string($leaf) && strlen($leaf) <= 16384 && str_starts_with($leaf, '-----BEGIN CERTIFICATE-----')) {
                    /** @var array<string,mixed>|false $parsed */
                    $parsed = @openssl_x509_parse($leaf, false);
                    /** @var mixed $expiry */
                    $expiry = is_array($parsed) ? ($parsed['validTo_time_t'] ?? null) : null;
                    if (is_int($expiry) && $expiry > time()) {
                        $result['tlsExpiresAt'] = gmdate('Y-m-d\TH:i:s\Z', $expiry);
                    }
                }
            } catch (Throwable) { /* Do not downgrade a verified connection if metadata is unavailable. */ }
            return $result;
        } catch (Throwable) {
            return $unavailable('https_unavailable');
        } finally {
            unset($curl);
        }
    }

    private static function matchesPeer(mixed $address, mixed $port, string $expected): bool
    {
        return is_string($address) && $port === 443 && SiteConnectionAddress::canonical($address) === $expected;
    }
}
