<?php

declare(strict_types=1);

namespace App\Services;

/** A deliberately public operator-configured address, never inferred from credentials or customer records. */
final class PublicSupportContact
{
    /** @return array{address:string,href:string}|null */
    public static function fromConfiguration(mixed $value): ?array
    {
        if (!is_string($value) || strlen($value) > 254
            || !preg_match('/\A[A-Za-z0-9._+-]+@[A-Za-z0-9.-]+\z/D', $value)
            || filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }
        $separator = strpos($value, '@');
        if ($separator === false) return null;
        $local = substr($value, 0, $separator);
        $domain = substr($value, $separator + 1);

        return ['address' => $value, 'href' => 'mailto:' . rawurlencode($local) . '@' . $domain];
    }
}
