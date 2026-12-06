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

    public static function mailboxDomain(mixed $input): string
    {
        if (!is_string($input) || strlen($input) > 253) return '';
        $domain = strtolower(trim($input));
        return filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false ? '' : $domain;
    }

    private static function domainFromAddress(mixed $address): string
    {
        if (!is_string($address)) return '';
        $separator = strrpos($address, '@');
        return $separator === false ? '' : self::mailboxDomain(substr($address, $separator + 1));
    }

    /**
     * @param array<mixed> $service
     * @return array{mailboxQuery: string, forwarderQuery: string, mailboxState: string, mailboxDomain: string, mailboxDomains: list<string>, mailboxes: list<array<mixed>>, forwarders: list<array<mixed>>}
     */
    public static function apply(array $service, mixed $mailboxInput, mixed $forwarderInput, mixed $stateInput = null, mixed $domainInput = null): array
    {
        if (($service['service_type'] ?? null) !== 'email_service') {
            return ['mailboxQuery' => '', 'forwarderQuery' => '', 'mailboxState' => '', 'mailboxDomain' => '', 'mailboxDomains' => [], 'mailboxes' => [], 'forwarders' => []];
        }

        $mailboxQuery = DashboardServiceSearch::query($mailboxInput);
        $forwarderQuery = DashboardServiceSearch::query($forwarderInput);
        $mailboxState = self::mailboxState($stateInput);
        $savedMailboxes = self::savedRecords($service['mailboxes'] ?? null);
        $domains = [];
        foreach ($savedMailboxes as $record) {
            $domain = self::domainFromAddress($record['email_address'] ?? null);
            if ($domain !== '') $domains[] = $domain;
        }
        $domains = array_values(array_unique($domains));
        sort($domains, SORT_STRING);
        $mailboxDomain = self::mailboxDomain($domainInput);
        $mailboxes = self::filter($savedMailboxes, $mailboxQuery, ['email_address', 'display_name']);
        if ($mailboxDomain !== '') {
            $mailboxes = array_values(array_filter($mailboxes,
                static fn (array $mailbox): bool => self::domainFromAddress($mailbox['email_address'] ?? null) === $mailboxDomain));
        }
        if ($mailboxState !== '') {
            $mailboxes = array_values(array_filter($mailboxes,
                static fn (array $mailbox): bool => ($mailbox['status'] ?? null) === $mailboxState));
        }

        return [
            'mailboxQuery' => $mailboxQuery,
            'forwarderQuery' => $forwarderQuery,
            'mailboxState' => $mailboxState,
            'mailboxDomain' => $mailboxDomain,
            'mailboxDomains' => $domains,
            'mailboxes' => $mailboxes,
            'forwarders' => self::filter(self::savedRecords($service['mail_forwarders'] ?? null), $forwarderQuery, ['source_address']),
        ];
    }

    /** @return list<array<mixed>> */
    private static function savedRecords(mixed $rows): array
    {
        return is_array($rows) ? array_values(array_filter($rows, 'is_array')) : [];
    }

    /**
     * @param list<array<mixed>> $records
     * @param list<string> $fields
     * @return list<array<mixed>>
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
