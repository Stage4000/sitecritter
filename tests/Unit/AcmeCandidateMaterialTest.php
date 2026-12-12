<?php
declare(strict_types=1);

use App\Services\AcmeCandidateMaterial;

/** @return array{string,string} */
function acme_candidate_material_fixture(string $san): array
{
    $config = tempnam(sys_get_temp_dir(), 'sc-acme-material-');
    try {
        file_put_contents($config, "[req]\ndistinguished_name=dn\n[dn]\n[v3]\nsubjectAltName=$san\n");
        $key = openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
        $csr = openssl_csr_new(['commonName'=>'example.invalid'], $key, ['config'=>$config, 'digest_alg'=>'sha256']);
        $leaf = openssl_csr_sign($csr, null, $key, 5, ['config'=>$config, 'x509_extensions'=>'v3']);
        test_assert_true(openssl_x509_export($leaf, $cert) && openssl_pkey_export($key, $pem));
        return [$cert,$pem];
    } finally {
        unlink($config);
    }
}

return [
    'Candidate facts bind exact leaf first in chain exact DNS and matching private key' => static function (): void {
        [$leaf,$key] = acme_candidate_material_fixture('DNS:example.invalid,DNS:*.example.invalid');
        [$other,$otherKey] = acme_candidate_material_fixture('DNS:example.invalid');
        $now = new DateTimeImmutable();
        $names = ['example.invalid','*.example.invalid'];
        $valid = AcmeCandidateMaterial::inspect($leaf,$leaf.$other,$key,$names,$now);
        test_assert_same(openssl_x509_fingerprint($leaf, 'sha256'),$valid['leaf_sha256']);
        test_assert_same(hash('sha256',$leaf.$other),$valid['fullchain_sha256']);
        test_assert_same(['*.example.invalid','example.invalid'],$valid['names']);
        test_assert_true($valid['valid_from'] <= $now->getTimestamp() && $valid['valid_until'] > $now->getTimestamp());
        test_assert_same(['leaf_sha256','fullchain_sha256','names','valid_from','valid_until'],array_keys($valid));
        foreach ([
            [$leaf,$other.$leaf,$key,$names,$now],
            [$leaf,$leaf,$otherKey,$names,$now],
            [$leaf,$leaf,'file:///unused-fixture',$names,$now],
            [$leaf,$leaf,$key,['example.invalid'],$now],
            [$leaf,$leaf,$key,['example.invalid','example.invalid'],$now],
            [$leaf,$leaf,$key,$names,$now->modify('+7 days')],
            [$leaf,$leaf,$key,$names,$now->modify('-7 days')],
            [$leaf,$leaf.'non-certificate trailer',$key,$names,$now],
            [$leaf,$leaf.str_repeat('A',131073),$key,$names,$now],
        ] as $arguments) {
            test_assert_throws(static fn () => AcmeCandidateMaterial::inspect(...$arguments),RuntimeException::class);
        }
    },
    'Candidate DNS name list disallows IP names and a duplicated SAN' => static function (): void {
        foreach (['DNS:example.invalid,IP:127.0.0.1','DNS:example.invalid,DNS:example.invalid'] as $san) {
            [$leaf,$key] = acme_candidate_material_fixture($san);
            test_assert_throws(static fn () => AcmeCandidateMaterial::inspect(
                $leaf,$leaf,$key,['example.invalid'],new DateTimeImmutable()),RuntimeException::class);
        }
    },
];
