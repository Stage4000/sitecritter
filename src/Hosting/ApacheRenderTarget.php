<?php
declare(strict_types=1);
namespace App\Hosting;

/** Pure candidate identity. Valid syntax is not filesystem ownership or authority. */
final class ApacheRenderTarget
{
    public readonly int $serviceId;
    public readonly int $customerId;
    public readonly string $publicPath;
    public readonly string $dataPath;

    public function __construct(mixed $serviceId, mixed $customerId, mixed $publicPath, mixed $dataPath)
    {
        if (!is_int($serviceId) || $serviceId < 1 || !is_int($customerId) || $customerId < 1
            || !is_string($publicPath) || !is_string($dataPath)) { throw new \RuntimeException('Invalid candidate identity.'); }
        $this->serviceId=$serviceId; $this->customerId=$customerId;
        $this->publicPath=$publicPath; $this->dataPath=$dataPath;
        foreach ([$publicPath, $dataPath] as $path) { self::assertPath($path); }
        $base=dirname($publicPath);
        if (basename($base)!=='service-'.$serviceId || $publicPath!==$base.'/public' || $dataPath!==$base.'/data') {
            throw new \RuntimeException('Candidate paths do not bind the service.');
        }
    }

    public function fingerprint(): string
    {
        return hash('sha256',json_encode([$this->serviceId,$this->customerId,$this->publicPath,$this->dataPath],JSON_THROW_ON_ERROR));
    }

    public static function assertPath(string $path): void
    {
        if (strlen($path)>4096 || preg_match('~\A/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*\z~D',$path)!==1) {
            throw new \RuntimeException('Candidate requires a canonical configuration-safe absolute path.');
        }
    }
}
