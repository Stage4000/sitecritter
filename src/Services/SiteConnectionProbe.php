<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/** Public DNS and one authenticated-by-file HTTPS observation, with no site/provider writes. */
final class SiteConnectionProbe implements SiteConnectionObserver
{
    public function __construct(private readonly ?SiteConnectionResolver $resolver = null, private readonly ?SiteConnectionHttps $https = null) {}

    public function observe(string $hostname, string $challengeId, string $expectedBytes): array
    {
        if (!SiteConnectionAddress::hostname($hostname) || preg_match('/\A[a-f0-9]{32}\z/D', $challengeId) !== 1
            || $expectedBytes === '' || strlen($expectedBytes) > SiteConnectionHttps::MAX_BODY) {
            throw new InvalidArgumentException('The connection target could not be verified.');
        }
        $resolved = ($this->resolver ?? new SiteConnectionResolver())->resolve($hostname);
        $result = ['dns' => ['state' => $resolved['state'], 'reason' => $resolved['reason']],
            'tls' => ['state' => 'not_checked', 'reason' => 'dns_not_passed'],
            'content' => ['state' => 'not_checked', 'reason' => 'dns_not_passed'], 'addressCount' => 0, 'httpStatus' => null];
        if ($resolved['state'] === 'passed') {
            $result['addressCount'] = count($resolved['addresses']);
            $observed = ($this->https ?? new SiteConnectionHttps())->request($hostname, $resolved['addresses'][0], $challengeId, $expectedBytes);
            $result['tls'] = $observed['tls']; $result['content'] = $observed['content']; $result['httpStatus'] = $observed['httpStatus'];
            if (isset($observed['tlsExpiresAt'])) { $result['tlsExpiresAt'] = $observed['tlsExpiresAt']; }
        }
        return SiteConnectionObservation::validate($result);
    }
}
