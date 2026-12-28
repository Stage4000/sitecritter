<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use PDOException;

/**
 * Other valid receipts for the address on one already-authorized detail.
 * The address is never a search parameter or an assertion of visitor identity.
 *
 * @psalm-api Read by the message history partial.
 * @phpstan-type MatchRow array{id:int,name:string,page:string,received:string,archived:bool,reviewed:bool,preview:string}
 */
final class FormInboxHistory
{
    private const PAGE_SIZE = 5;

    /** @param list<MatchRow> $messages */
    private function __construct(
        public readonly array $messages,
        public readonly ?int $nextBefore,
    ) {}

    public static function read(
        PDO $pdo, int $customer, int $service, int $website, int $submission, string $address, ?int $before,
    ): ?self {
        if (!PlatformSuperAdmin::isDirectSession() || min($customer, $service, $website, $submission, $before ?? 1) < 1
            || filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }
        // Recheck both the open receipt and each candidate in the same statement.
        // HEX keeps case, trailing spaces and punctuation exact across DB collations.
        $page = FormService::RECEIPT_PAGE_JOIN;
        $valid = FormService::RECEIPT_SCOPE;
        $limit = self::PAGE_SIZE + 1;
        $receipt = "SELECT m.id, m.website_id, m.created_at, m.submitted_email
                    FROM website_form_submissions m $page WHERE $valid";
        // The URL carries only the last ID. Resolve its saved time inside this
        // history, so a foreign, changed or removed cursor cannot steer paging.
        $cursor = $before === null ? '' : "
            JOIN ($receipt AND m.id = :before) edge
              ON edge.website_id = anchor.website_id AND edge.id <> anchor.id
              AND HEX(edge.submitted_email) = HEX(anchor.submitted_email)
              AND (m.created_at, m.id) < (edge.created_at, edge.id)";
        $bindings = compact('customer', 'service', 'website', 'submission', 'address');
        if ($before !== null) {
            $bindings['before'] = $before;
        }
        try {
            $query = $pdo->prepare(
                "SELECT m.id, m.submitted_name, m.created_at,
                        COALESCE(m.source_page_title, p.title) AS page_title,
                        m.inbox_archived_at IS NOT NULL AS archived,
                        m.inbox_reviewed_at IS NOT NULL AS reviewed,
                        SUBSTR(m.submitted_message, 1, 121) AS opening
                 FROM services s
                 JOIN websites w ON w.service_id = s.id
                 JOIN website_form_submissions m ON m.website_id = w.id
                 $page
                 JOIN ($receipt AND m.id = :submission) anchor
                   ON anchor.website_id = w.id AND m.id <> anchor.id
                 $cursor
                 WHERE s.customer_id = :customer AND s.id = :service AND w.id = :website
                     AND s.service_type = 'website_hosting' AND $valid
                     AND HEX(anchor.submitted_email) = HEX(:address)
                     AND HEX(m.submitted_email) = HEX(anchor.submitted_email)
                 ORDER BY m.created_at DESC, m.id DESC LIMIT $limit"
            );
            $query->execute($bindings);
            /** @var list<array<string,mixed>> $rows */
            $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException) {
            // A failed optional lookup must not make the original message unavailable.
            return null;
        }

        $messages = [];
        foreach ($rows as $row) {
            if (count($messages) === self::PAGE_SIZE) {
                return new self($messages, $messages[self::PAGE_SIZE - 1]['id']);
            }
            $messages[] = [
                'id' => (int)$row['id'],
                'name' => (string)$row['submitted_name'],
                'page' => (string)$row['page_title'],
                'received' => (string)$row['created_at'],
                'archived' => (bool)$row['archived'],
                'reviewed' => (bool)$row['reviewed'],
                'preview' => FormService::previewOpening((string)$row['opening']),
            ];
        }
        return new self($messages, null);
    }
}
