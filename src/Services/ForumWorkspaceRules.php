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

    /** Only a decorative color is projected; other saved settings stay private. */
    public static function themeAccent(mixed $source): string
    {
        $settings = (new BuilderSiteSettings())->hydrate(is_string($source) ? $source : null);
        $accent = (string) $settings['accent'];
        return preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/D', $accent)
            ? strtolower($accent) : '#0d6efd';
    }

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
