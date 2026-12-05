<?php

declare(strict_types=1);

namespace App\Services;

/** Filters only the saved email records already loaded for an authorized service. */
final class EmailDirectorySearch
{
    public const MAILBOX_STATES = [
        'active' => 'Active', 'queued' => 'Queued for setup',
        'failed' => 'Setup failed', 'suspended' => 'Suspended',
    ];

    public static function mailboxState(mixed $input): string
    {
        return is_string($input) && isset(self::MAILBOX_STATES[$input]) ? $input : '';
    }

    /**
     * @param array<string, mixed> $service
     * @return array{mailboxQuery: string, forwarderQuery: string, mailboxState: string, mailboxes: list<array<string, mixed>>, forwarders: list<array<string, mixed>>}
     */
    public static function apply(array $service, mixed $mailboxInput, mixed $forwarderInput, mixed $stateInput = null): array
    {
        if (($service['service_type'] ?? null) !== 'email_service') {
            return ['mailboxQuery' => '', 'forwarderQuery' => '', 'mailboxState' => '', 'mailboxes' => [], 'forwarders' => []];
        }

        $mailboxQuery = DashboardServiceSearch::query($mailboxInput);
        $forwarderQuery = DashboardServiceSearch::query($forwarderInput);
        $mailboxState = self::mailboxState($stateInput);
        $mailboxes = self::filter($service['mailboxes'] ?? [], $mailboxQuery, ['email_address', 'display_name']);
        if ($mailboxState !== '') {
            $mailboxes = array_values(array_filter($mailboxes,
                static fn (array $mailbox): bool => ($mailbox['status'] ?? null) === $mailboxState));
        }

        return [
            'mailboxQuery' => $mailboxQuery,
            'forwarderQuery' => $forwarderQuery,
            'mailboxState' => $mailboxState,
            'mailboxes' => $mailboxes,
            'forwarders' => self::filter($service['mail_forwarders'] ?? [], $forwarderQuery, ['source_address']),
        ];
    }

    /**
     * @param list<array<string, mixed>> $records
     * @param list<string> $fields
     * @return list<array<string, mixed>>
     */
    private static function filter(array $records, string $query, array $fields): array
    {
        if ($query === '') {
            return $records;
        }

        $pattern = '~' . preg_quote($query, '~') . '~iu';

        return array_values(array_filter($records, static function (array $record) use ($fields, $pattern): bool {
            foreach ($fields as $field) {
                $value = $record[$field] ?? null;
                if (is_string($value) && preg_match($pattern, $value) === 1) {
                    return true;
                }
            }

            return false;
        }));
    }
}
