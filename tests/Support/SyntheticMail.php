<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\FormsDeliveryTransport;
use App\Services\NativeMailAdmission;
use App\Services\TransactionalEmailService;
use Closure;

/** Exercise admission with synthetic TXT answers and an explicit non-network sender. */
final class SyntheticMail
{
    public static function notices(
        string $transport, string $from, string $name, string $path, Closure $sender
    ): TransactionalEmailService {
        return new TransactionalEmailService($transport, $from, $name, $path, $sender, self::policy($from));
    }

    /** @param array<mixed> $config */
    public static function forms(array $config, Closure $sender): FormsDeliveryTransport
    {
        return new FormsDeliveryTransport($config, $sender, self::policy((string) ($config['from_address'] ?? '')));
    }

    private static function policy(string $from): NativeMailAdmission
    {
        $domain = substr(strrchr($from, '@') ?: '', 1);
        return new NativeMailAdmission(['domain' => $domain, 'ipv4' => '192.0.2.36'],
            static fn(string $owner, int $type): array => [[
                'host' => $owner,
                'type' => 'TXT',
                'txt' => str_starts_with($owner, '_dmarc.') ? 'v=DMARC1; p=reject' : 'v=spf1 ip4:192.0.2.36 -all',
            ]]);
    }
}
