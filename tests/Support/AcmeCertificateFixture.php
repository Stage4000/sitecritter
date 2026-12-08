<?php

declare(strict_types=1);

/** Local self-signed test material; no Certbot, network, or stored private key. */
final class AcmeCertificateFixture
{
    public readonly string $directory;
    public readonly string $fullchain;
    private readonly string $lineage;

    public function __construct(string $hostname = 'example.invalid')
    {
        $directory = sys_get_temp_dir() . '/sc-acme-fixture-' . bin2hex(random_bytes(12));
        if (!mkdir($directory, 0700)) { throw new RuntimeException('Could not make certificate test directory.'); }
        $this->directory = $directory;
        $this->lineage = $directory . '/' . $hostname;
        if (!mkdir($this->lineage, 0700)) { throw new RuntimeException('Could not make certificate test lineage.'); }
        $this->fullchain = $this->lineage . '/fullchain.pem';
    }

    public function __destruct()
    {
        if (is_file($this->fullchain)) { unlink($this->fullchain); }
        rmdir($this->lineage);
        rmdir($this->directory);
    }

    public function write(string $pem): void
    {
        if (file_put_contents($this->fullchain, $pem) !== strlen($pem)) {
            throw new RuntimeException('Could not write certificate test fixture.');
        }
    }

    /** @return array{exit_code: int, stdout: string, stderr: string} */
    public function certbotResult(): array
    {
        return ['exit_code' => 0, 'stdout' => 'Certificate is saved at: ' . $this->fullchain
            . "\nKey is saved at: " . $this->lineage . '/privkey.pem', 'stderr' => ''];
    }

    public static function pem(int $days, string $hostname = 'example.invalid'): string
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        if ($key === false) { throw new RuntimeException('Could not make certificate test key.'); }
        $csr = openssl_csr_new(['commonName' => $hostname], $key, ['digest_alg' => 'sha256']);
        if ($csr === false) { throw new RuntimeException('Could not make certificate test request.'); }
        $certificate = openssl_csr_sign($csr, null, $key, $days, ['digest_alg' => 'sha256']);
        if ($certificate === false || !openssl_x509_export($certificate, $pem)) {
            throw new RuntimeException('Could not make synthetic certificate.');
        }
        return $pem;
    }
}
