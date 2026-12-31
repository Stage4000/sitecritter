<?php
declare(strict_types=1);
namespace App\Services;

final class FormsSettingsSnapshot
{
    public static function identity(int $actor, int $customer, int $service, int $website): string
    {
        return $actor . ':' . $customer . ':' . $service . ':' . $website;
    }

    /** @param array<mixed> $settings
     * @return array{identity:string,revision:string,values:array{recipient:string,enabled:bool},sending_active:bool}
     */
    public static function forSettings(array $settings, int $actor): array
    {
        return self::forReceipt([
            'revision' => (string) $settings['revision'],
            'values' => ['recipient' => (string) $settings['recipient'], 'enabled' => (bool) $settings['enabled']],
            'sending_active' => (bool) $settings['platform_enabled'] && empty($settings['hosting_hold']),
        ], self::identity($actor, (int) $settings['customer_id'], (int) $settings['service_id'], (int) $settings['website_id']));
    }

    /** @param array{revision:string,values:array{recipient:string,enabled:bool},sending_active:bool} $receipt
     * @return array{identity:string,revision:string,values:array{recipient:string,enabled:bool},sending_active:bool}
     */
    public static function forReceipt(array $receipt, string $identity): array
    {
        return ['identity' => $identity, 'revision' => $receipt['revision'],
            'values' => ['recipient' => $receipt['values']['recipient'], 'enabled' => $receipt['values']['enabled']],
            'sending_active' => $receipt['sending_active']];
    }
}
