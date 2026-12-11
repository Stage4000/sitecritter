<?php

declare(strict_types=1);

namespace App\Services;

class AutomationSchedulePolicy
{
    /**
     * @return list<array{type:string,payload:array{trigger:string}}>
     */
    public function definitions(): array
    {
        return [
            ['type' => 'billing.renewal_sweep', 'payload' => ['trigger' => 'system-scheduler']],
            ['type' => 'billing.collections_sweep', 'payload' => ['trigger' => 'system-scheduler']],
            ['type' => 'domain.delegation_sweep', 'payload' => ['trigger' => 'system-scheduler']],
            ['type' => 'domain.registrar_sync_sweep', 'payload' => ['trigger' => 'system-scheduler']],
            ['type' => 'dns.reconcile_sweep', 'payload' => ['trigger' => 'system-scheduler']],
            ['type' => 'ssl.renewal_sweep', 'payload' => ['trigger' => 'system-scheduler']],
            ['type' => 'email.mailbox_reconcile_sweep', 'payload' => ['trigger' => 'system-scheduler']],
            ['type' => 'backup.daily_sweep', 'payload' => ['trigger' => 'system-scheduler']],
        ];
    }

    /**
     * @return list<string>
     */
    public function jobTypes(): array
    {
        return array_map(
            static fn (array $definition): string => $definition['type'],
            $this->definitions()
        );
    }

    /**
     * @param list<string> $pendingTypes
     * @return list<array{type:string,payload:array{trigger:string}}>
     */
    public function definitionsToQueue(array $pendingTypes): array
    {
        $pending = array_fill_keys(array_map(
            static fn (string $type): string => trim($type),
            $pendingTypes
        ), true);

        return array_values(array_filter(
            $this->definitions(),
            static fn (array $definition): bool => !isset($pending[$definition['type']])
        ));
    }
}
