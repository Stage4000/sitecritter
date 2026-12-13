<?php

declare(strict_types=1);

$runDomainObservation = static function (string $scenario): void {
    $child = proc_open([PHP_BINARY, dirname(__DIR__) . '/Fixtures/DomainDelegationObservation.php', $scenario],
        [['pipe','r'],['pipe','w'],['pipe','w']], $pipes);
    test_assert_true(is_resource($child));
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    test_assert_same(0, proc_close($child), (string) $stderr);
    test_assert_same('', $stderr);
    test_assert_same("Delegation check fixture passed.\n", $stdout);
};

return [
    'unavailable DNS lookup leaves the prior result untouched; a no-record answer is distinct'
        => static fn () => $runDomainObservation('observation'),
    'a late resolver answer cannot overwrite a fresh committed delegation result'
        => static fn () => $runDomainObservation('late-observation'),
    'a missing domain stops before resolution and an owner-bound job becomes a no-op'
        => static fn () => $runDomainObservation('missing-domain'),
    'missing configured nameservers does not run the resolver or create a false observation'
        => static fn () => $runDomainObservation('missing-config'),
];
