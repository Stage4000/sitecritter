<?php

declare(strict_types=1);

namespace App\Services;

/**
 * A saved order or launch task can replace the first-homepage recommendation.
 * Never offer a fresh starter on top of an existing website.
 * @psalm-api Used by the customer dashboard view.
 */
final class DashboardDesignTarget
{
    /**
     * @param array<array<mixed>> $websites
     * @return array{id:int, name:string}|null
     */
    public static function connected(array $websites, string $action): ?array
    {
        foreach ($websites as $service) {
            $id = PlatformSuperAdmin::id($service['id'] ?? null);
            $site = $service['website'] ?? null;
            if ($id === null || !is_array($service['onboarding'] ?? null)
                || !is_array($service['onboarding']['next_step'] ?? null)
                || ($service['onboarding']['next_step']['action_url'] ?? null) !== $action
                || !preg_match('~^/services/' . $id . '(?:#(?:ssl|domains|connected-domain-[1-9][0-9]*)|/builder)$~D', $action)
                || !is_array($service['dashboard_domains'] ?? null) || $service['dashboard_domains'] === []
                || ($service['status'] ?? null) !== 'active' || (new SiteHealthChecklist())->deliveryHeld($service)
                || !in_array($service['billing_status'] ?? null, ['current', 'paid', 'not_required', 'trialing'], true)
                || !is_array($site) || !self::emptyDraft($service, $site, $id)) {
                continue;
            }

            $name = is_string($site['name'] ?? null) ? trim($site['name']) : '';
            if ($name === '' && is_string($service['name'] ?? null)) {
                $name = trim($service['name']);
            }
            return ['id' => $id, 'name' => $name !== '' ? $name : 'Website #' . $id];
        }
        return null;
    }

    /**
     * Only a public catalog sample, never a grant of Builder access. Use the
     * exact service matched by DashboardOrderProgress for this initial invoice.
     * @param array<mixed>|null $service
     */
    public static function canReviewOrderSample(?array $service, string $stage): bool
    {
        $id = PlatformSuperAdmin::id($service['id'] ?? null);
        if ($id === null || ($service['service_type'] ?? null) !== 'website_hosting'
            || empty($service['builder_enabled']) || (new SiteHealthChecklist())->deliveryHeld($service)
            || !is_string($service['status'] ?? null) || !array_key_exists('website', $service)) {
            return false;
        }
        $site = $service['website'];
        if ($stage === 'builder') {
            return $service['status'] === 'active' && is_array($site) && self::emptyDraft($service, $site, $id);
        }
        if ($site !== null) {
            return false;
        }
        return match ($stage) {
            'payment', 'pending', 'unavailable' => $service['status'] === 'awaiting_payment',
            'preparing' => in_array($service['status'], ['queued', 'provisioning'], true),
            default => false,
        };
    }

    /**
     * @param array<mixed> $service
     * @param array<mixed> $site
     */
    private static function emptyDraft(array $service, array $site, int $id): bool
    {
        return BuilderEnrollmentPolicy::allows($service)
            && PlatformSuperAdmin::id($site['service_id'] ?? null) === $id
            && PlatformSuperAdmin::id($site['id'] ?? null) !== null
            && ($site['publish_status'] ?? null) === 'draft' && array_key_exists('published_at', $site)
            && $site['published_at'] === null && ($site['pages'] ?? null) === [] && ($site['import_jobs'] ?? null) === [];
    }
}
