<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

final class ForumWorkspaceRules
{
    public const SITE_JOINS = ' FROM websites w
        INNER JOIN services s ON s.id = w.service_id
        INNER JOIN plans p ON p.id = s.plan_id';
    public const SITE_SCOPE = "s.id = :service AND s.customer_id = :customer
        AND s.service_type = 'website_hosting' AND p.builder_enabled <> 0 AND w.builder_enrolled = 1";

    public static function text(mixed $value, int $limit, string $error, bool $multiline = false, bool $required = true): string
    {
        $controls = $multiline ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/';
        if (!is_string($value) || strlen($value) > $limit * 4 || !mb_check_encoding($value, 'UTF-8') || preg_match($controls, $value)) {
            throw new InvalidArgumentException($error);
        }

        $value = str_replace(["\r\n", "\r"], "\n", $value);
        $value = preg_replace('/^[\p{Z}\s]+|[\p{Z}\s]+$/uD', '', $value) ?? $value;
        if (($required && $value === '') || mb_strlen($value, 'UTF-8') > $limit) {
            throw new InvalidArgumentException($error);
        }

        return $value;
    }
}
