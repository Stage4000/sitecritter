<?php

declare(strict_types=1);

namespace App\Services;

/** Filters only the saved email records already loaded for an authorized service. */
final class EmailDirectorySearch
{
    private const MAILBOXES_PER_PAGE = 12;

    public const MAILBOX_STATES = [
        'active' => 'Active', 'queued' => 'Queued for setup',
        'failed' => 'Setup failed', 'suspended' => 'Suspended',
        'service_hold' => 'On an email service hold',
    ];

    public static function mailboxState(mixed $input): string
    {
        return is_string($input) && isset(self::MAILBOX_STATES[$input]) ? $input : '';
    }

    /** @param array<mixed> $mailbox */
    public static function savedServiceHold(array $mailbox): bool
    {
        return in_array($mailbox['service_hold'] ?? null, [1, '1', true], true);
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
     * @param array<mixed>|null $storage Already verified and supplied only to the authorized owner.
     * @return array{storageReview:bool,storageWarnings:?int,storageWarningsInResults:?int,mailboxQuery: string, forwarderQuery: string, mailboxState: string, mailboxDomain: string, mailboxDomains: list<string>, mailboxPage:int, mailboxPages:int, mailboxMatches:int, mailboxListQuery:array<string, int|string>, exactMailbox:bool, mailboxes: list<array<mixed>>, forwarders: list<array<mixed>>}
     */
    public static function apply(array $service, mixed $mailboxInput, mixed $forwarderInput, mixed $stateInput = null, mixed $domainInput = null, mixed $pageInput = null, ?int $focusedMailbox = null, mixed $mailboxReference = null, mixed $storageInput = null, ?array $storage = null): array
    {
        if (($service['service_type'] ?? null) !== 'email_service') {
            return ['storageReview'=>false,'storageWarnings'=>null,'storageWarningsInResults'=>null,'mailboxQuery' => '', 'forwarderQuery' => '', 'mailboxState' => '', 'mailboxDomain' => '', 'mailboxDomains' => [], 'mailboxPage' => 1, 'mailboxPages' => 1, 'mailboxMatches' => 0, 'mailboxListQuery' => [], 'exactMailbox' => false, 'mailboxes' => [], 'forwarders' => []];
        }

        $mailboxQuery = DashboardServiceSearch::query($mailboxInput);
        $forwarderQuery = DashboardServiceSearch::query($forwarderInput);
        $mailboxState = self::mailboxState($stateInput);
        $savedMailboxes = self::savedRecords($service['mailboxes'] ?? null);
        $reviewIds = [];
        if ($storage !== null && ($service['status'] ?? null) === 'active' && empty($service['parent_hold_service_id'])) {
            $serviceId = CustomerSupportGrants::id($service['id'] ?? null);
            foreach ($savedMailboxes as $mailbox) {
                $id = CustomerSupportGrants::id($mailbox['id'] ?? null);
                if ($id === null || $serviceId === null || CustomerSupportGrants::id($mailbox['service_id'] ?? null) !== $serviceId
                    || ($mailbox['status'] ?? null) !== 'active' || self::savedServiceHold($mailbox)) {
                    continue;
                }
                /** @var mixed $sample */
                $sample = $storage[$id] ?? null;
                if (is_array($sample) && ($sample['stale'] ?? null) === false
                    && in_array($sample['capacityWarning'] ?? null,['near','reached'],true)) {
                    $reviewIds[$id] = true;
                }
            }
        }
        $requestedStorageReview = $storage !== null && $storageInput === 'review';
        $storageReview = $requestedStorageReview && $mailboxReference === null;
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
                static fn (array $mailbox): bool => $mailboxState === 'service_hold'
                    ? self::savedServiceHold($mailbox) : ($mailbox['status'] ?? null) === $mailboxState));
        }

        $hasStorageWarning = static fn (array $mailbox): bool => isset($reviewIds[CustomerSupportGrants::id($mailbox['id'] ?? null) ?? 0]);
        if ($requestedStorageReview) {
            $mailboxes = array_values(array_filter($mailboxes, $hasStorageWarning));
        }

        $listPage = min(self::mailboxPage($pageInput), max(1, (int)ceil(count($mailboxes) / self::MAILBOXES_PER_PAGE)));
        $mailboxListQuery = [];
        if ($mailboxQuery !== '') $mailboxListQuery['mailbox_search'] = $mailboxQuery;
        if ($mailboxState !== '') $mailboxListQuery['mailbox_state'] = $mailboxState;
        if ($mailboxDomain !== '') $mailboxListQuery['mailbox_domain'] = $mailboxDomain;
        if ($requestedStorageReview) $mailboxListQuery['mailbox_storage'] = 'review';
        if ($listPage > 1) $mailboxListQuery['mailbox_page'] = $listPage;

        $exactMailbox = $mailboxReference !== null;
        if ($exactMailbox) {
            $reference = CustomerSupportGrants::id($mailboxReference);
            $serviceId = CustomerSupportGrants::id($service['id'] ?? null);
            $mailboxes = $reference === null || $serviceId === null ? [] : array_values(array_filter($savedMailboxes,
                static fn (array $mailbox): bool => CustomerSupportGrants::id($mailbox['id'] ?? null) === $reference
                    && CustomerSupportGrants::id($mailbox['service_id'] ?? null) === $serviceId));
            if (count($mailboxes) !== 1) { $mailboxes = []; }
            $mailboxQuery = $mailboxState = $mailboxDomain = '';
        }

        $matches = count($mailboxes);
        $pages = max(1, (int)ceil($matches / self::MAILBOXES_PER_PAGE));
        $page = min(self::mailboxPage($pageInput), $pages);
        if ($focusedMailbox !== null) {
            foreach ($mailboxes as $offset => $mailbox) {
                if (CustomerSupportGrants::id($mailbox['id'] ?? null) === $focusedMailbox) {
                    $page = intdiv($offset, self::MAILBOXES_PER_PAGE) + 1;
                    break;
                }
            }
        }

        return [
            'storageReview' => $storageReview,
            'storageWarnings' => $storage === null ? null : count($reviewIds),
            'storageWarningsInResults' => $storage === null ? null : count(array_filter($mailboxes, $hasStorageWarning)),
            'mailboxQuery' => $mailboxQuery,
            'forwarderQuery' => $forwarderQuery,
            'mailboxState' => $mailboxState,
            'mailboxDomain' => $mailboxDomain,
            'mailboxDomains' => $domains,
            'mailboxPage' => $page,
            'mailboxPages' => $pages,
            'mailboxMatches' => $matches,
            'mailboxListQuery' => $mailboxListQuery,
            'exactMailbox' => $exactMailbox,
            'mailboxes' => array_slice($mailboxes, ($page - 1) * self::MAILBOXES_PER_PAGE, self::MAILBOXES_PER_PAGE),
            'forwarders' => self::filter(self::savedRecords($service['mail_forwarders'] ?? null), $forwarderQuery, ['source_address']),
        ];
    }

    public static function mailboxPage(mixed $input): int
    {
        return CustomerSupportGrants::id($input) ?? 1;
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
