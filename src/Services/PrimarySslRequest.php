<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Selects a certificate target for the customer POST route and HTTPS panel.
 *
 * @psalm-api Entry point for the framework route and the rendered PHP view.
 */
final class PrimarySslRequest
{
    /**
     * @param array<array-key, array<mixed>> $domains Already scoped to one website service.
     * @return array{domain:array<mixed>|null,ambiguous:bool}
     */
    public static function primaryRequestTarget(array $domains): array
    {
        $primary = null;
        foreach ($domains as $domain) {
            if (!in_array($domain['is_primary'] ?? null, [1, '1', true], true)) {
                continue;
            }
            if ($primary !== null) {
                return ['domain'=>null, 'ambiguous'=>true];
            }
            $primary = $domain;
        }
        return ['domain'=>$primary, 'ambiguous'=>false];
    }

    /** @param array<array-key, array<mixed>> $domains Already scoped to the authorized service. */
    public static function requestedDomainId(array $domains, mixed $requested, bool $primaryOnly): int
    {
        $missing = $requested === null || $requested === '';
        $id = $missing ? null : CustomerSupportGrants::id($requested);
        if (!$missing && $id === null) {
            throw new RuntimeException('Choose a valid connected domain before requesting SSL.');
        }
        if ($primaryOnly || $missing) {
            $target = self::primaryRequestTarget($domains);
            if ($target['ambiguous']) {
                throw new RuntimeException('Resolve the conflicting primary domains before requesting a certificate here.');
            }
            $primaryId = CustomerSupportGrants::id($target['domain']['id'] ?? null);
            if ($primaryId === null) {
                throw new RuntimeException('Attach a primary domain before requesting SSL.');
            }
            if ($id !== null && $primaryId !== $id) {
                throw new RuntimeException('The primary domain changed. Reload HTTPS settings before retrying.');
            }
            return $primaryId;
        }
        foreach ($domains as $domain) {
            if (CustomerSupportGrants::id($domain['id'] ?? null) === $id) {
                return $id;
            }
        }
        throw new RuntimeException('Domain not found.');
    }
}
