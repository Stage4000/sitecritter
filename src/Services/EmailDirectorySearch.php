<?php

declare(strict_types=1);

namespace App\Services;

/** Filters only the saved email records already loaded for an authorized service. */
final class EmailDirectorySearch
{
    /**
     * @param array<string, mixed> $service
     * @return array{mailboxQuery: string, forwarderQuery: string, mailboxes: list<array<string, mixed>>, forwarders: list<array<string, mixed>>}
     */
    public static function apply(array $service, mixed $mailboxInput, mixed $forwarderInput): array
    {
        if (($service['service_type'] ?? null) !== 'email_service') {
            return ['mailboxQuery' => '', 'forwarderQuery' => '', 'mailboxes' => [], 'forwarders' => []];
        }

        $mailboxQuery = DashboardServiceSearch::query($mailboxInput);
        $forwarderQuery = DashboardServiceSearch::query($forwarderInput);

        return [
            'mailboxQuery' => $mailboxQuery,
            'forwarderQuery' => $forwarderQuery,
            'mailboxes' => self::filter($service['mailboxes'] ?? [], $mailboxQuery, ['email_address', 'display_name']),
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
