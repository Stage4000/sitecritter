<?php
declare(strict_types=1);
require $argv[1] . '/tests/bootstrap.php';
$root = getcwd();
$service = new App\Services\AcmeDnsCertificateService([
    'certbot_bin' => "$root/fixture-certbot",
    'acme_email' => 'operator@pilot.example',
    'dns_credentials_file' => "$root/credentials.ini",
    'acme_server' => 'https://127.0.0.1:15443/dir',
    'dns_propagation_seconds' => 1,
], null, "$root/config/live");
$mode = $argv[2];
if ($mode === 'denied') {
    $failed = false;
    try {
        $service->issue('other.pilot.example', false);
    } catch (RuntimeException $error) {
        $failed = preg_match('/(?:REFUSED|update.*failed|could not.*txt)/i', $error->getMessage()) === 1;
    }
    test_assert_true($failed, 'The scoped DNS key did not produce the intended update refusal.');
    test_assert_true(!is_dir("$root/config/live/other.pilot.example"));
    echo "SITECRITTER_DNS01_UNAUTHORIZED_LABEL_DENIED\n";
    exit(0);
}
test_assert_true(in_array($mode, ['issue','renew'], true));
$names = ['pilot.example','*.pilot.example'];
$result = $mode === 'issue' ? $service->issue('pilot.example', true) : $service->renew('pilot.example', $names);
test_assert_same('acme-dns01-certbot', $result['provider']);
test_assert_same($names, $result['domains']);
test_assert_true(is_string($result['issued_at']) && is_string($result['expires_at']));
test_assert_true(strtotime($result['issued_at']) <= time() && strtotime($result['expires_at']) > time());
$leaf = openssl_x509_parse((string)file_get_contents($result['certificate_path']));
test_assert_true(is_array($leaf));
$phase = $mode === 'issue' ? 'save' : 'check';
passthru('/bin/bash ' . escapeshellarg(__DIR__ . '/serve-generation.sh') . ' ' . escapeshellarg($phase), $serving);
test_assert_same(0, $serving, 'The isolated serving-generation rehearsal did not confirm its evidence.');
$actual = explode(', ', $leaf['extensions']['subjectAltName']);
sort($actual);
test_assert_same(['DNS:*.pilot.example','DNS:pilot.example'], $actual);
test_assert_true(openssl_x509_check_private_key((string)file_get_contents($result['certificate_path']),
    (string)file_get_contents($result['private_key_path'])));
$facts = App\Services\AcmeCandidateMaterial::inspect(
    (string) file_get_contents($result['certificate_path']),
    (string) file_get_contents($result['fullchain_path']),
    (string) file_get_contents($result['private_key_path']),
    $names,
    new DateTimeImmutable(),
);
test_assert_same(openssl_x509_fingerprint((string) file_get_contents($result['certificate_path']), 'sha256'), $facts['leaf_sha256']);
test_assert_same(['*.pilot.example','pilot.example'], $facts['names']);
echo "ACME_EXACT_LEAF_CHAIN_DNS_AND_KEY_VERIFIED\n";
echo 'SITECRITTER_DNS01_',strtoupper($mode),"_WILDCARD_KEY_AND_DATES_VERIFIED\n";
echo 'CERTIFICATE_SERIAL=', $leaf['serialNumberHex'], "\n";

if ($mode === 'renew') {
    $bin = getenv('SC_CERTBOT_BIN');
    test_assert_true(is_string($bin) && $bin !== '');
    $workspace = "$root/detached";
    test_assert_true(mkdir($workspace, 0700));
    $stable = (string) file_get_contents($result['certificate_path']);
    $target = readlink($result['certificate_path']);
    test_assert_true(is_string($target));
    $detached = new App\Services\AcmeDnsCertificateService([
        'certbot_bin' => $bin, 'acme_email' => 'operator@pilot.example',
        'dns_credentials_file' => "$root/credentials.ini", 'acme_server' => 'https://127.0.0.1:15443/dir',
        'dns_propagation_seconds' => 1,
    ], null, "$root/config/live");
    putenv("REQUESTS_CA_BUNDLE=$root/directory.crt");
    $candidate = $detached->issueDetachedCandidate('pilot.example', true, $workspace);
    test_assert_same('not_published', $candidate['publication']);
    test_assert_same("$workspace/config/live/pilot.example/fullchain.pem", $candidate['fullchain_path']);
    $leaf = (string) file_get_contents($candidate['certificate_path']);
    $fingerprint = openssl_x509_fingerprint($leaf);
    test_assert_true(is_string($fingerprint) && $fingerprint !== openssl_x509_fingerprint($stable));
    test_assert_true(openssl_x509_check_private_key($leaf, (string) file_get_contents($candidate['private_key_path'])));
    clearstatcache(true);
    test_assert_same($target, readlink($result['certificate_path']));
    test_assert_same($stable, file_get_contents($result['certificate_path']));
    echo "DETACHED_CERTBOT_CANDIDATE_LEFT_ACTIVE_LINEAGE_UNCHANGED\n";
}
