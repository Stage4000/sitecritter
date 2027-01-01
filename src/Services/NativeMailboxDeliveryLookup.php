<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

/**
 * Read-only recipient and authentication authority for the private native-mail pilot.
 * The manually enabled preview CLIs have no daemon or transport.
 *
 * @psalm-api Consumed by bin/mailbox-recipient-plan.php outside the application scan.
 */
final class NativeMailboxDeliveryLookup
{
    public const DIRECTORY_LIMIT = 50;

    private const IDENTITY = 'm.id AS mailbox_id, m.email_address, m.local_part, m.quota_mb,
        e.id AS email_service_id, e.customer_id, d.id AS domain_id, d.domain_name';

    private const ELIGIBLE = <<<'SQL'
        FROM mailboxes m
        JOIN services e ON e.id = m.service_id
        JOIN services h ON h.id = e.parent_service_id AND h.customer_id = e.customer_id
        JOIN customers account ON account.id=e.customer_id AND account.status='active'
        JOIN domains d ON d.id = m.domain_id AND d.service_id = h.id AND d.customer_id = h.customer_id
        WHERE m.status = 'active' AND m.service_hold = 0
          AND m.provisioned_at IS NOT NULL AND m.mailbox_path IS NOT NULL AND m.mailbox_path <> ''
          AND e.service_type = 'email_service' AND e.status = 'active' AND e.parent_hold_service_id IS NULL
          AND (e.suspension_reason IS NULL OR e.suspension_reason = '')
          AND h.service_type = 'website_hosting' AND h.status = 'active' AND h.parent_hold_service_id IS NULL
          AND (h.suspension_reason IS NULL OR h.suspension_reason = '')
          AND d.status IN ('dns_ready', 'ssl_active', 'active')
        SQL;

    public function __construct(private readonly PDO $primary)
    {
    }

    /**
     * Resolve the currently eligible local mailbox using one primary statement.
     * A missing/ineligible recipient is null. Storage failure throws and must
     * be treated as temporary by any future caller, not as an invalid address.
     *
     * @return array{mailboxId:int,customerId:int,serviceId:int,domainId:int,recipient:string,relativeMaildir:string,quotaMb:int}|null
     */
    public function recipient(string $address): ?array
    {
        $row = $this->eligibleRow($address, false);
        if ($row === null) {
            return null;
        }
        unset($row['passwordHash']);
        return $row;
    }

    /** Return only the authorization decision; never expose the hash to a mail transport. */
    public function authenticate(string $address, string $password, int $customerId, int $serviceId): bool
    {
        return $this->authenticatedSession($address, $password, $customerId, $serviceId) !== null;
    }

    /**
     * Derive the canonical session identity and quota from the same fresh row
     * that authorized the password. Never return stored paths or credentials.
     *
     * @return array{recipient:string,relativeMaildir:string,quotaMb:int,sessionGenerationTag?:string}|null
     */
    public function authenticatedSession(string $address, string $password, int $customerId, int $serviceId, bool $includeGeneration = false): ?array
    {
        if ($password === '' || strlen($password) > 4096 || $customerId < 1 || $serviceId < 1) {
            return null;
        }
        $row = $this->eligibleRow($address, true, $includeGeneration);
        if ($row === null || $row['customerId'] !== $customerId || $row['serviceId'] !== $serviceId
            || !password_verify($password, $row['passwordHash'])) {
            return null;
        }

        $session = ['recipient'=>$row['recipient'], 'relativeMaildir'=>$row['relativeMaildir'], 'quotaMb'=>$row['quotaMb']];
        if ($includeGeneration) {
            $generation = $row['sessionGeneration'] ?? null;
            if ($generation === null) {
                throw new RuntimeException('Native mailbox session generation is unavailable.');
            }
            $session['sessionGenerationTag'] = 'scmail-' . $row['mailboxId'] . '-' . $generation;
        }
        return $session;
    }

    /**
     * Read just the visible page for a direct customer's webmail shortcuts.
     * The inbox still checks its own authority on every request. This query
     * selects neither credentials nor stored filesystem paths.
     *
     * @param list<int> $mailboxes
     * @return array<int,string> Eligible mailbox IDs and their canonical addresses
     */
    public function directoryRecipients(int $customer, int $service, array $mailboxes): array
    {
        if ($customer < 1 || $service < 1 || !$mailboxes || count($mailboxes) > self::DIRECTORY_LIMIT) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($mailboxes), '?'));
        $rows = $this->checkedDirectory(
            'SELECT ' . self::IDENTITY . ', m.native_session_generation ' . self::ELIGIBLE
                . " AND e.customer_id = ? AND e.id = ? AND m.id IN ($marks)",
            $customer,
            [$service, ...$mailboxes]
        );
        $addresses = [];
        foreach ($rows[$service] ?? [] as $id => $address) {
            if (in_array($id, $mailboxes, true)) {
                $addresses[$id] = $address;
            }
        }
        return $addresses;
    }

    /**
     * Bound the result independently for each service so that a busy inbox
     * directory cannot displace every shortcut for a different purchase.
     *
     * @param list<int> $services
     * @return array<int,array<int,string>>
     */
    public function dashboardRecipients(int $customer, array $services): array
    {
        if ($customer < 1 || !$services || count($services) > self::DIRECTORY_LIMIT) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($services), '?'));
        $rows = $this->checkedDirectory(
            'SELECT * FROM (SELECT ' . self::IDENTITY . ', m.native_session_generation,
                ROW_NUMBER() OVER (PARTITION BY e.id ORDER BY m.id DESC) AS recent_position '
                . self::ELIGIBLE . " AND e.customer_id = ? AND e.id IN ($marks)
             ) inboxes WHERE recent_position <= 12 ORDER BY email_service_id, recent_position",
            $customer,
            $services
        );
        return array_intersect_key($rows, array_flip($services));
    }

    /**
     * Only canonical, currently provisioned identities can be displayed.
     * @param list<int> $ids
     * @return array<int,array<int,string>>
     */
    private function checkedDirectory(string $sql, int $customer, array $ids): array
    {
        if ($this->primary->inTransaction()) {
            throw new RuntimeException('Mailbox directory requires a fresh primary statement.');
        }
        $statement = $this->primary->prepare($sql);
        if ($statement === false || !$statement->execute([$customer, ...$ids])) {
            throw new RuntimeException('Mailbox directory unavailable.');
        }
        $addresses = [];
        while (($row = $statement->fetch(PDO::FETCH_ASSOC)) !== false) {
            if (!is_string($row['email_address'] ?? null)) {
                continue;
            }
            $parts = self::addressParts($row['email_address']);
            $identity = $parts === null ? null : self::identity($row, $parts, true);
            if (isset($identity['sessionGeneration']) && $identity['customerId'] === $customer) {
                $addresses[$identity['serviceId']][$identity['mailboxId']] = $identity['recipient'];
            }
        }
        $state = $statement->errorCode();
        if ($state !== null && $state !== '00000') {
            throw new RuntimeException('Mailbox directory unavailable.');
        }
        return $addresses;
    }

    /** @return array{mailboxId:int,customerId:int,serviceId:int,domainId:int,recipient:string,relativeMaildir:string,quotaMb:int,passwordHash:string,sessionGeneration?:int}|null */
    private function eligibleRow(string $address, bool $readCredential, bool $includeGeneration = false): ?array
    {
        $parts = self::addressParts($address);
        if ($parts === null) {
            return null;
        }

        if ($this->primary->inTransaction()) {
            throw new RuntimeException('Mailbox recipient authority requires a fresh primary statement.');
        }

        [$local, $host] = $parts;
        $recipient = $local . '@' . $host;
        $credentialColumn = $readCredential ? ', m.password_hash' : '';
        $generationColumn = $includeGeneration ? ', m.native_session_generation' : '';
        $lookup = $this->primary->prepare(
            'SELECT ' . self::IDENTITY . $credentialColumn . $generationColumn . ' ' . self::ELIGIBLE
            . ' AND m.email_address = :recipient LIMIT 2'
        );
        if ($lookup === false || !$lookup->execute(['recipient' => $recipient])) {
            throw new RuntimeException('Mailbox recipient authority is unavailable.');
        }

        $row = $lookup->fetch(PDO::FETCH_ASSOC);
        $extra = $row !== false ? $lookup->fetch(PDO::FETCH_ASSOC) : false;
        $state = $lookup->errorCode();
        if ($state !== null && $state !== '00000') {
            throw new RuntimeException('Mailbox recipient authority is unavailable.');
        }
        return is_array($row) && $extra === false ? self::identity($row, $parts, $includeGeneration) : null;
    }

    /** @return array{string,string}|null */
    private static function addressParts(string $address): ?array
    {
        if (strlen($address) > 254 || preg_match('/\A([a-z0-9](?:[a-z0-9._-]{0,62}[a-z0-9])?)@([a-z0-9.-]+)\z/iD', $address, $parts) !== 1
            || !str_contains($parts[2], '.') || filter_var($address, FILTER_VALIDATE_EMAIL) === false
            || filter_var($parts[2], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) {
            return null;
        }
        return [strtolower($parts[1]), strtolower($parts[2])];
    }

    /**
     * @param array<array-key,mixed> $row
     * @param array{string,string} $parts
     * @return array{mailboxId:int,customerId:int,serviceId:int,domainId:int,recipient:string,relativeMaildir:string,quotaMb:int,passwordHash:string,sessionGeneration?:int}|null
     */
    private static function identity(array $row, array $parts, bool $includeGeneration): ?array
    {
        [$local, $host] = $parts;
        $recipient = $local . '@' . $host;
        if ($row['email_address'] !== $recipient || $row['local_part'] !== $local || $row['domain_name'] !== $host) {
            return null;
        }

        $mailbox = self::positive($row['mailbox_id']);
        $customer = self::positive($row['customer_id']);
        $service = self::positive($row['email_service_id']);
        $domain = self::positive($row['domain_id']);
        $quota = self::positive($row['quota_mb']);
        if ($mailbox === null || $customer === null || $service === null || $domain === null || $quota === null) {
            return null;
        }

        $identity = [
            'mailboxId' => $mailbox,
            'customerId' => $customer,
            'serviceId' => $service,
            'domainId' => $domain,
            'recipient' => $recipient,
            'relativeMaildir' => 'service-' . $service . '/domains/' . $host . '/mailboxes/' . $local . '/Maildir',
            'quotaMb' => $quota,
            'passwordHash' => is_string($row['password_hash'] ?? null) ? $row['password_hash'] : '',
        ];
        if ($includeGeneration) {
            $generation = self::positive($row['native_session_generation'] ?? null);
            if ($generation !== null) {
                $identity['sessionGeneration'] = $generation;
            }
        }
        return $identity;
    }

    private static function positive(mixed $value): ?int
    {
        if ((!is_int($value) && !is_string($value)) || preg_match('/\A[1-9][0-9]*\z/D', (string) $value) !== 1) {
            return null;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : $id;
    }
}
