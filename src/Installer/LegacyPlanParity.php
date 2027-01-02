<?php

declare(strict_types=1);

namespace App\Installer;

use App\Support\UniqueJsonObjectKeys;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * An offline parity check on operator-supplied, redacted migration observations.
 *
 * @psalm-api The standalone parity CLI is outside the application scan path.
 */
final class LegacyPlanParity
{
    public const MAX_BYTES = 262144;
    private const MAX_RECORDS = 1000;

    /**
     * @return array{decision:'matched'|'blocked',source_sha256:string,changes:list<string>,source:array{allowance:int,mailboxes:int,aliases:int},target:array{allowance:int,mailboxes:int,aliases:int}}
     */
    public static function review(string $input, ?string $expectedSource): array
    {
        if (strlen($input) > self::MAX_BYTES
            || ($expectedSource !== null && preg_match('/\A[a-f0-9]{64}\z/D', $expectedSource) !== 1)) {
            throw self::invalid();
        }
        // Keep objects distinct from lists, including empty and numerically keyed objects.
        $document = self::shape(json_decode($input, false, 12, JSON_THROW_ON_ERROR), ['version','before','after']);
        try {
            UniqueJsonObjectKeys::requireUnique($input);
        } catch (\DomainException) {
            throw self::invalid();
        }
        if ($document['version'] !== 1) { throw self::invalid(); }
        $before = self::snapshot($document['before']);
        $after = self::snapshot($document['after']);
        $sourceSha = hash('sha256', json_encode($before, JSON_THROW_ON_ERROR));
        $changes = [];
        if ($expectedSource !== null && !hash_equals($expectedSource, $sourceSha)) { $changes[] = 'source_checkpoint_changed'; }
        foreach (['tenant_key','allowance','currency','invoice_total_minor','next_renewal_utc'] as $field) {
            if ($before[$field] !== $after[$field]) { $changes[] = $field; }
        }
        if (array_keys($before['mailboxes']) !== array_keys($after['mailboxes'])) { $changes[] = 'mailbox_references'; }
        if (array_intersect_key($before['mailboxes'],$after['mailboxes']) !== array_intersect_key($after['mailboxes'],$before['mailboxes'])) {
            $changes[] = 'mailbox_quotas';
        }
        if (array_keys($before['aliases']) !== array_keys($after['aliases'])) { $changes[] = 'alias_references'; }
        if (array_intersect_key($before['aliases'],$after['aliases']) !== array_intersect_key($after['aliases'],$before['aliases'])) {
            $changes[] = 'alias_targets';
        }
        return ['decision'=>$changes === [] ? 'matched' : 'blocked','source_sha256'=>$sourceSha,'changes'=>$changes,
            'source'=>['allowance'=>$before['allowance'],'mailboxes'=>count($before['mailboxes']),'aliases'=>count($before['aliases'])],
            'target'=>['allowance'=>$after['allowance'],'mailboxes'=>count($after['mailboxes']),'aliases'=>count($after['aliases'])]];
    }

    /** @return array{tenant_key:string,allowance:int,currency:string,invoice_total_minor:int,next_renewal_utc:string,mailboxes:array<int,int>,aliases:array<int,int>} */
    private static function snapshot(mixed $raw): array
    {
        $value = self::shape($raw, ['tenant_key','allowance','currency','invoice_total_minor','next_renewal_utc','mailboxes','aliases']);
        $tenant = $value['tenant_key'];
        $currency = $value['currency'];
        $renewal = $value['next_renewal_utc'];
        if (!is_string($tenant) || preg_match('/\A[a-f0-9]{16}\z/D', $tenant) !== 1
            || !is_string($currency) || preg_match('/\A[A-Z]{3}\z/D', $currency) !== 1
            || !is_string($renewal) || preg_match('/\A[2-9][0-9]{3}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z\z/D', $renewal) !== 1) {
            throw self::invalid();
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $renewal, new DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d\TH:i:s\Z') !== $renewal) { throw self::invalid(); }

        $allowance = self::integer($value['allowance'], 0, self::MAX_RECORDS);
        $mailboxes = [];
        $mailboxRecords = self::records($value['mailboxes']);
        foreach (array_keys($mailboxRecords) as $index) {
            $row = self::shape($mailboxRecords[$index], ['reference','quota_mib']);
            $ref = self::integer($row['reference'], 1, 2147483647);
            if (isset($mailboxes[$ref])) { throw self::invalid(); }
            $mailboxes[$ref] = self::integer($row['quota_mib'], 1, 1073741824);
        }

        $aliases = [];
        $aliasRecords = self::records($value['aliases']);
        foreach (array_keys($aliasRecords) as $index) {
            $row = self::shape($aliasRecords[$index], ['reference','mailbox_reference']);
            $ref = self::integer($row['reference'], 1, 2147483647);
            $target = self::integer($row['mailbox_reference'], 1, 2147483647);
            if (isset($aliases[$ref]) || !isset($mailboxes[$target])) { throw self::invalid(); }
            $aliases[$ref] = $target;
        }
        ksort($mailboxes, SORT_NUMERIC);
        ksort($aliases, SORT_NUMERIC);

        return ['tenant_key'=>$tenant,'allowance'=>$allowance,'currency'=>$currency,
            'invoice_total_minor'=>self::integer($value['invoice_total_minor'],0,2147483647),'next_renewal_utc'=>$renewal,
            'mailboxes'=>$mailboxes,'aliases'=>$aliases];
    }

    /** @param list<string> $fields
     * @return array<string,mixed>
     */
    private static function shape(mixed $value, array $fields): array
    {
        if (!$value instanceof \stdClass) { throw self::invalid(); }
        $value = get_object_vars($value);
        $keys = array_keys($value);
        sort($keys, SORT_STRING);
        sort($fields, SORT_STRING);
        if ($keys !== $fields) { throw self::invalid(); }
        /** @var array<string,mixed> $value */
        return $value;
    }

    /** @return list<mixed> */
    private static function records(mixed $value): array
    {
        if (!is_array($value) || !array_is_list($value) || count($value) > self::MAX_RECORDS) { throw self::invalid(); }
        return $value;
    }

    private static function integer(mixed $value, int $min, int $max): int
    {
        if (!is_int($value) || $value < $min || $value > $max) { throw self::invalid(); }
        return $value;
    }

    private static function invalid(): InvalidArgumentException
    {
        return new InvalidArgumentException('The redacted migration observations could not be verified.');
    }
}
