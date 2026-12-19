<?php

declare(strict_types=1);

namespace App\Services;

/**
 * An attached domain replaces the first-homepage recommendation with a launch task.
 * Offer design alongside that task only for the same, still empty, enrolled website.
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
                || ($service['status'] ?? null) !== 'active' || !empty($service['parent_hold_service_id'])
                || !in_array($service['billing_status'] ?? null, ['current', 'paid', 'not_required', 'trialing'], true)
                || !BuilderEnrollmentPolicy::allows($service) || !is_array($site)
                || PlatformSuperAdmin::id($site['service_id'] ?? null) !== $id
                || PlatformSuperAdmin::id($site['id'] ?? null) === null
                || ($site['publish_status'] ?? null) !== 'draft' || !array_key_exists('published_at', $site)
                || $site['published_at'] !== null
                || ($site['pages'] ?? null) !== [] || ($site['import_jobs'] ?? null) !== []) {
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
}
