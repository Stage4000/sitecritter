<?php
declare(strict_types=1);

use App\Hosting\PreparationBrokerClient;

function broker_fixture_response(): array
{
    return ['attempt_id' => 3, 'customer_id' => 9, 'job_id' => 12, 'plan_hash' => str_repeat('a', 64),
        'policy_revision' => 1, 'service_id' => 7, 'status' => 'prepared_unpublished',
        'target_fingerprint' => str_repeat('b', 64), 'version' => 1];
}

return [
    'Preparation broker client defaults disabled without calling its transport' => static function(): void {
        $calls = 0;
        $transport = static function(string $request) use(&$calls): string { $calls++; return ''; };
        test_assert_throws(static fn() => (new PreparationBrokerClient(false, $transport))->prepare(12, 3), RuntimeException::class, 'unavailable');
        foreach ([[0,3], [12,0], [-1,3]] as [$job, $attempt]) {
            test_assert_throws(static fn() => (new PreparationBrokerClient(true, $transport))->prepare($job, $attempt), RuntimeException::class, 'unavailable');
        }
        test_assert_same(0, $calls);
    },
    'Preparation broker client sends version operation and job attempt only and returns no activation receipt' => static function(): void {
        $response = broker_fixture_response(); $calls = 0;
        $client = new PreparationBrokerClient(true, static function(string $raw) use($response, &$calls): string {
            $calls++;
            test_assert_same(['version' => 1, 'operation' => 'prepare', 'job_id' => 12, 'attempt_id' => 3], json_decode($raw, true));
            test_assert_same(1, substr_count($raw, "\n"));
            return json_encode($response, JSON_THROW_ON_ERROR) . "\n";
        });
        test_assert_same($response, $client->prepare(12,3)); test_assert_same($response, $client->prepare(12,3));
        test_assert_same(2, $calls);
        test_assert_same(false, $client instanceof App\Hosting\HostingRuntimeAdapter);
    },
    'Preparation broker client rejects mismatched malformed expanded and activation receipts with redacted errors' => static function(): void {
        $response = broker_fixture_response();
        $raws = ['', '{}', "{}\n{}\n", str_repeat('x',4097) . "\n", "null\n", "[]\n", "{\"version\":1,\"version\":1}\n"];
        foreach (['job_id' => 13, 'attempt_id' => 4, 'customer_id' => 0, 'service_id' => '7', 'version' => true,
            'policy_revision' => 2, 'status' => 'active', 'plan_hash' => '../escape', 'target_fingerprint' => str_repeat('A',64),
            'credential' => 'SYNTHETIC-PRIVATE-MARKER'] as $field => $value) {
            $raws[] = json_encode(array_replace($response, [$field => $value]), JSON_THROW_ON_ERROR) . "\n";
        }
        $raws[] = substr(json_encode($response, JSON_THROW_ON_ERROR),0,-1) . ',"version":1}' . "\n";
        foreach ($raws as $raw) {
            $client = new PreparationBrokerClient(true, static fn(string $request): string => $raw);
            try { $client->prepare(12,3); throw new LogicException('Expected rejection.'); }
            catch (RuntimeException $error) {
                test_assert_same('Native preparation was not confirmed. Inspect held state before retrying.', $error->getMessage());
                test_assert_same(null, $error->getPrevious());
            }
        }
        $client = new PreparationBrokerClient(true, static function(string $request): string { throw new RuntimeException('SYNTHETIC-PRIVATE-MARKER'); });
        test_assert_throws(static fn() => $client->prepare(12,3), RuntimeException::class, 'not confirmed');
    },
];
