<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use App\Http\Request;
use DomainException;
use PDO;
use RuntimeException;

class FormService
{
    public const FIELD_LIMITS = ['name' => 255, 'email' => 255, 'phone' => 100, 'message' => 5000];
    /** @var string */
    public const REQUIRED_ERROR = 'Name, email, and message are required.';
    public const INPUT_FORMAT_ERROR = 'Enter text in the form fields.';
    public const INPUT_LENGTH_ERROR = 'One or more fields are too long. Check the character limits in the form.';
    public const UNEXPECTED_FIELD_ERROR = 'This form could not be submitted.';
    public const TARGET_CHANGED_ERROR = 'The form changed before your message was saved.';
    /** @var string */
    public const ATTEMPT_COLLISION_ERROR = 'This attempt matches a different message.';
    /** @var int */
    public const INBOX_PAGE_SIZE = 25;

    /** Uses m for the receipt and p for its same-site, left-joined live page. */
    public const RECEIPT_SCOPE = '((p.id IS NOT NULL AND ((m.source_page_id IS NULL AND m.source_page_title IS NULL)
        OR (m.source_page_id = m.page_id AND m.source_page_title IS NOT NULL)))
        OR (m.page_id IS NULL AND m.source_page_id > 0 AND m.source_page_title IS NOT NULL))';
    /** @var string */
    public const RECEIPT_PAGE_JOIN = ' LEFT JOIN website_pages p ON p.id=m.page_id AND p.website_id=m.website_id ';
    /** @var string */
    private const RECEIPT_TITLE = 'COALESCE(m.source_page_title, p.title) AS page_title';
    /** @var string */
    private const INBOX_FROM = ' FROM website_form_submissions m' . self::RECEIPT_PAGE_JOIN . '
        INNER JOIN websites w ON w.id=m.website_id
        INNER JOIN services s ON s.id=w.service_id
        LEFT JOIN form_delivery_intents d ON d.submission_id=m.id AND d.website_id=w.id
            AND d.service_id=s.id AND d.customer_id=s.customer_id ';
    /** @var string */
    private const INBOX_SCOPE = " WHERE s.id=:service AND s.customer_id=:customer AND w.id=:website
        AND s.service_type='website_hosting' AND " . self::RECEIPT_SCOPE;
    /** @var string */
    private const EXACT_UNCLAIMED_ALERT = "HEX(d.state)=HEX('queued') AND d.claim_token IS NULL
        AND j.id=d.job_id AND HEX(j.type)=HEX('forms.deliver')
        AND HEX(j.payload_json)=HEX(REPLACE('{\"intent_id\":@}', '@', d.id))";
    /** @var string */
    private const STOPPED_QUEUED_ALERT = "(EXISTS (SELECT 1 FROM jobs j WHERE " . self::EXACT_UNCLAIMED_ALERT
        . " AND HEX(j.status)=HEX('failed')))";
    /** @var string */
    private const DELAYED_QUEUED_ALERT = "(EXISTS (SELECT 1 FROM jobs j WHERE " . self::EXACT_UNCLAIMED_ALERT
        . " AND HEX(j.status)=HEX('running') AND j.attempts > 0 AND j.reserved_by <> ''
          AND j.reserved_at <= alert_window.stale_before))";
    /** @var string */
    private const WAITING_QUEUED_ALERT = "(EXISTS (SELECT 1 FROM jobs j WHERE " . self::EXACT_UNCLAIMED_ALERT
        . " AND HEX(j.status)=HEX('queued') AND j.reserved_at IS NULL AND j.reserved_by IS NULL
          AND j.attempts < j.max_attempts AND j.available_at <= alert_window.stale_before))";
    /** @var string */
    private const ATTENTION_STATE = "(d.state IN ('failed_preflight', 'unknown')
        OR (d.state = 'sending' AND d.updated_at <= alert_window.stale_before)
        OR " . self::STOPPED_QUEUED_ALERT . " OR " . self::DELAYED_QUEUED_ALERT
        . " OR " . self::WAITING_QUEUED_ALERT . ")";
    /** @var string */
    private const ATTENTION_WINDOW_JOIN = ' CROSS JOIN (SELECT :email_stale_before AS stale_before) alert_window ';

    public function __construct(private readonly Application $app)
    {
    }

    /** Verify only the existence of a receipt that the exact site can open. */
    public function hasOwnedReceipt(int $customer, int $service, int $website, int $submission): bool
    {
        if (min($customer, $service, $website, $submission) < 1) { return false; }
        $query = $this->app->db()->pdo()->prepare('SELECT m.id FROM website_form_submissions m'
            . self::RECEIPT_PAGE_JOIN . ' INNER JOIN websites w ON w.id=m.website_id
                INNER JOIN services s ON s.id=w.service_id
                WHERE s.id=? AND s.customer_id=? AND w.id=? AND m.id=?
                AND s.service_type=\'website_hosting\' AND ' . self::RECEIPT_SCOPE);
        $query->execute([$service, $customer, $website, $submission]);
        return CustomerSupportGrants::id($query->fetchColumn()) === $submission;
    }

    public function changeReviewStatus(int $customer, int $service, int $submission, int $actor, int $revision, bool $reviewed): string
    {
        return $this->saveReview($customer, $service, $submission, $actor, $revision, $reviewed, null)['status'];
    }

    /** @return array{status:string,next?:?int} */
    public function reviewAndContinue(int $customer, int $service, int $submission, int $actor, int $revision, FormReviewQueue $queue): array
    {
        return $this->saveReview($customer, $service, $submission, $actor, $revision, true, $queue);
    }

    /** @return array{status:string,next?:?int} */
    private function saveReview(int $customer, int $service, int $submission, int $actor, int $revision, bool $reviewed, ?FormReviewQueue $queue): array
    {
        $pdo = $this->app->db()->pdo();
        return FormSubmissionTransaction::run($pdo, function () use ($pdo, $customer, $service, $submission, $actor, $revision, $reviewed, $queue): array {
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            try { PaidAccessActor::requireCurrent($pdo, $actor, $customer, $lock); }
            catch (DomainException) { return ['status'=>'unavailable']; }
            $site = $pdo->prepare("SELECT w.id FROM services s JOIN websites w ON w.service_id=s.id
                WHERE s.id=:service AND s.customer_id=:customer AND s.service_type='website_hosting'" . $lock);
            $site->execute(['service'=>$service,'customer'=>$customer]);
            $websiteRow = $site->fetch(PDO::FETCH_ASSOC);
            if ($websiteRow === false || (int)($websiteRow['id'] ?? 0) < 1) { return ['status'=>'unavailable']; }
            $website = (int)$websiteRow['id'];
            $identity = ['submission'=>$submission,'website'=>$website];
            $message = $pdo->prepare('SELECT m.inbox_revision,m.inbox_reviewed_at FROM website_form_submissions m'
                . self::RECEIPT_PAGE_JOIN . ' WHERE m.id=:submission AND m.website_id=:website AND ' . self::RECEIPT_SCOPE . $lock);
            $message->execute($identity);
            $current = $message->fetch(PDO::FETCH_ASSOC);
            if ($current === false) { return ['status'=>'unavailable']; }
            if ((int)$current['inbox_revision'] !== $revision || ($current['inbox_reviewed_at'] !== null) === $reviewed) {
                return ['status'=>'stale'];
            }
            $next = null;
            if ($queue !== null) {
                // Recheck membership before the write removes this row from Needs review.
                // The same bounded read identifies the next match, even across a page boundary.
                [$filters, $bindings] = $this->inboxFilters($queue->archive, $queue->attention, 'needs',
                    $queue->before, $queue->sourcePage, $queue->dates, $queue->search);
                $from = self::INBOX_FROM;
                if ($queue->attention) {
                    $from .= self::ATTENTION_WINDOW_JOIN;
                    $bindings['email_stale_before'] = $this->alertCutoff($pdo);
                }
                $ids = $this->executeInboxQuery($pdo, 'SELECT m.id' . $from . self::INBOX_SCOPE . $filters
                    . ' AND m.id<=:submission ORDER BY m.id DESC LIMIT 2',
                    $identity + ['service'=>$service, 'customer'=>$customer] + $bindings)->fetchAll(PDO::FETCH_COLUMN);
                if (CustomerSupportGrants::id($ids[0] ?? null) !== $submission) { return ['status'=>'outside']; }
                $next = CustomerSupportGrants::id($ids[1] ?? null);
            }
            $stamp = $reviewed ? 'NOW()' : 'NULL';
            $update = $pdo->prepare('UPDATE website_form_submissions SET inbox_reviewed_at=' . $stamp . ', inbox_revision=inbox_revision+1
                WHERE id=:submission AND website_id=:website AND inbox_revision=:revision');
            $update->execute($identity + ['revision'=>$revision]);
            if ($update->rowCount() !== 1) { return ['status'=>'stale']; }
            $this->app->audit()->log($actor, $reviewed ? 'forms.message_reviewed' : 'forms.message_review_reopened',
                'website_form_submission', $submission, ['website_id'=>$website, 'service_id'=>$service, 'revision'=>$revision+1]);
            return ['status'=>'saved', 'next'=>$next];
        }, inboxChange: true);
    }

    /** Resolve the phone-field policy shared by the form renderer and Builder.
     * @param array<mixed> $section
     * @psalm-api
     */
    public static function collectsPhone(array $section): bool
    {
        return ($section['collect_phone'] ?? true) !== false;
    }

    /** Standalone workspace, including sites not enrolled in the builder.
     * @return array<mixed>
     * @psalm-return array{website:array{id:int,name:string},delivery_settings:array<mixed>,canEdit:bool,archiveView:bool,alertAttention:bool,folderCounts:array<string,int>,messageSourcePage:?int,message:array<string,mixed>|null,messages:list<array<string,mixed>>,...<string,mixed>}
     */
    public function workspace(int $customerId, int $serviceId, ?int $before = null, ?int $submissionId = null, bool $archiveView = false, bool $alertAttention = false, string $messageSearch = '', ?int $sourcePage = null, ?FormInboxDateRange $dates = null, string $review = '', bool $includeOlder = false, bool $includeSavedAlertRecipient = false): array
    {
        return $this->readWorkspace($customerId, $serviceId, $before, $submissionId, $archiveView, $alertAttention, $messageSearch, $sourcePage, $dates, $review, false, $includeOlder, includeSavedAlertRecipient: $includeSavedAlertRecipient);
    }

    /** One bounded, current snapshot of the selected folder and filters, without internal alert data.
     * @return list<array<string, mixed>>
     */
    public function exportMessages(int $customerId, int $serviceId, bool $archiveView, bool $alertAttention, string $messageSearch, ?int $sourcePage, FormInboxDateRange $dates, string $review): array
    {
        return $this->readWorkspace($customerId, $serviceId, null, null, $archiveView, $alertAttention, $messageSearch, $sourcePage, $dates, $review, true)['export'];
    }

    private function alertCutoff(PDO $pdo): string
    {
        $clock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? 'SELECT DATE_SUB(NOW(), INTERVAL 15 MINUTE)' : "SELECT DATETIME('now', '-15 minutes')";
        $statement = $pdo->query($clock);
        $cutoff = $statement === false ? false : $statement->fetchColumn();
        if (!is_string($cutoff) || $cutoff === '') {
            throw new RuntimeException('The email alert time window is unavailable.');
        }
        return $cutoff;
    }

    /** @return ($export is true ? array{export:list<array<string,mixed>>} : array<mixed>)
     * @psalm-return ($export is true ? array{export:list<array<string,mixed>>} : array{website:array{id:int,name:string},delivery_settings:array<mixed>,canEdit:bool,archiveView:bool,alertAttention:bool,folderCounts:array<string,int>,messageSourcePage:?int,message:array<string,mixed>|null,messages:list<array<string,mixed>>,...<string,mixed>})
     */
    private function readWorkspace(int $customerId, int $serviceId, ?int $before, ?int $submissionId, bool $archiveView, bool $alertAttention, string $messageSearch, ?int $sourcePage, ?FormInboxDateRange $dates, string $review, bool $export, bool $includeOlder = false, bool $includeSavedAlertRecipient = false): array
    {
        if ($customerId < 1 || $serviceId < 1 || ($before !== null && $before < 1) || ($submissionId !== null && $submissionId < 1) || ($sourcePage !== null && $sourcePage < 1)) {
            throw new RuntimeException('Website messages are unavailable.');
        }
        $messageSearch = self::messageSearch($messageSearch);
        if ($messageSearch === null) { throw new RuntimeException('Invalid message search.'); }
        if (self::reviewFilter($review) === null) { throw new RuntimeException('Invalid message review filter.'); }
        $reviewCounts = null;
        $service = $this->app->services()->forCustomer($customerId, $serviceId);
        if (!$service || ($service['service_type'] ?? null) !== 'website_hosting'
            || !is_array($service['website'] ?? null)) {
            throw new RuntimeException('Website messages are unavailable.');
        }
        $websiteId = (int) $service['website']['id'];
        $scope = ['service'=>$serviceId, 'customer'=>$customerId, 'website'=>$websiteId];
        $pdo = $this->app->db()->pdo();
        // Use the database's clock (also used for the saved handoff time) and
        // share the cutoff across the list, detail, export, and folder counts.
        $includeAttentionWindow = !$export || $alertAttention;
        $staleBefore = $includeAttentionWindow ? $this->alertCutoff($pdo) : '';
        $alertAttentionCounts = ['inbox'=>0, 'archive'=>0];
        // Folder totals are independent of paging and filters, but retain the same
        // website and valid-receipt boundary as the message list.
        // The unique intent is optional; alert counts use the filter's saved states.
        $folderCounts = ['inbox'=>0, 'archive'=>0];
        if ($submissionId === null && !$export) {
            $countQuery = $this->app->db()->pdo()->prepare('SELECT
                COALESCE(SUM(CASE WHEN m.inbox_archived_at IS NULL THEN 1 ELSE 0 END), 0) AS inbox_count,
                COALESCE(SUM(CASE WHEN m.inbox_archived_at IS NOT NULL THEN 1 ELSE 0 END), 0) AS archive_count,
                COALESCE(SUM(CASE WHEN m.inbox_archived_at IS NULL AND m.inbox_reviewed_at IS NULL
                    THEN 1 ELSE 0 END), 0) AS inbox_needs_review,
                COALESCE(SUM(CASE WHEN m.inbox_archived_at IS NOT NULL AND m.inbox_reviewed_at IS NULL
                    THEN 1 ELSE 0 END), 0) AS archive_needs_review,
                COALESCE(SUM(CASE WHEN m.inbox_archived_at IS NULL AND m.inbox_reviewed_at IS NULL AND ' . self::ATTENTION_STATE . '
                    THEN 1 ELSE 0 END), 0) AS inbox_attention_needs_review,
                COALESCE(SUM(CASE WHEN m.inbox_archived_at IS NOT NULL AND m.inbox_reviewed_at IS NULL AND ' . self::ATTENTION_STATE . '
                    THEN 1 ELSE 0 END), 0) AS archive_attention_needs_review,
                COALESCE(SUM(CASE WHEN m.inbox_archived_at IS NULL AND ' . self::ATTENTION_STATE . '
                    THEN 1 ELSE 0 END), 0) AS inbox_attention,
                COALESCE(SUM(CASE WHEN m.inbox_archived_at IS NOT NULL AND ' . self::ATTENTION_STATE . '
                    THEN 1 ELSE 0 END), 0) AS archive_attention
                ' . self::INBOX_FROM . self::ATTENTION_WINDOW_JOIN . self::INBOX_SCOPE);
            $countQuery->execute($scope + ['email_stale_before'=>$staleBefore]);
            $counts = $countQuery->fetch(PDO::FETCH_ASSOC);
            $folderCounts = ['inbox'=>(int)($counts['inbox_count'] ?? 0), 'archive'=>(int)($counts['archive_count'] ?? 0)];
            $alertAttentionCounts = ['inbox'=>(int)($counts['inbox_attention'] ?? 0), 'archive'=>(int)($counts['archive_attention'] ?? 0)];
            $folder = $archiveView ? 'archive' : 'inbox';
            $total = $alertAttention ? $alertAttentionCounts[$folder] : $folderCounts[$folder];
            $needsKey = $folder . ($alertAttention ? '_attention_needs_review' : '_needs_review');
            $needs = (int) ($counts[$needsKey] ?? 0);
            $reviewCounts = ['needs' => $needs, 'reviewed' => $total - $needs];
        }
        // Keep the full visitor message and contact fields on detail only.
        $content = $submissionId !== null
            ? 'm.submitted_email, m.submitted_phone, m.submitted_message, m.choice_question, m.choice_answer, COALESCE(m.source_page_id,m.page_id) AS recorded_page_id'
            : 'SUBSTR(m.submitted_message, 1, 121) AS message_opening';
        $projection = $export
            ? 'm.id, m.created_at, ' . self::RECEIPT_TITLE . ', m.submitted_name, m.submitted_email, m.submitted_phone, m.submitted_message, m.choice_question, m.choice_answer'
            : "m.id, m.submitted_name, " . $content . ",
                       m.created_at, m.inbox_archived_at, m.inbox_revision, m.inbox_reviewed_at,
                       m.page_id IS NULL AS page_removed, " . self::RECEIPT_TITLE . ",
                       d.id AS email_intent_id,CASE WHEN " . self::STOPPED_QUEUED_ALERT . " THEN 'queue_stopped'
                       WHEN " . self::DELAYED_QUEUED_ALERT . " THEN 'queue_delayed'
                       WHEN " . self::WAITING_QUEUED_ALERT . " THEN 'queue_waiting' ELSE d.state END AS email_state,
                       d.attempts AS email_attempts,d.updated_at AS email_updated_at,
                       d.config_revision,d.recipient, CASE WHEN " . self::ATTENTION_STATE . " THEN 1 ELSE 0 END AS email_needs_attention";
        $scopeSql = self::INBOX_FROM . ($includeAttentionWindow ? self::ATTENTION_WINDOW_JOIN : '') . self::INBOX_SCOPE;
        [$inboxSql, $inboxBindings] = $this->inboxFilters($archiveView, $alertAttention, $review, $before, $sourcePage, $dates, $messageSearch);
        $limit = $export ? FormsInboxCsv::MAX_MESSAGES + 1 : ($submissionId !== null ? 1 : self::INBOX_PAGE_SIZE + 1);
        $sql = 'SELECT ' . $projection . $scopeSql
            . ($submissionId !== null ? ' AND m.id=:submission' : $inboxSql) . ' ORDER BY m.id DESC LIMIT ' . $limit;
        $baseBindings = $includeAttentionWindow ? $scope + ['email_stale_before'=>$staleBefore] : $scope;
        $query = $this->executeInboxQuery($pdo, $sql, $baseBindings + ($submissionId !== null ? ['submission'=>$submissionId] : $inboxBindings));
        /** @phpstan-var list<array<string,scalar|resource|null>> $messages */
        $messages = $query->fetchAll(PDO::FETCH_ASSOC);
        if ($export) { return ['export'=>$messages]; }
        if ($submissionId !== null && $messages === []) { throw new RuntimeException('Website message is unavailable.'); }
        $olderMessage = $newerMessage = null;
        $messageMatchesList = $messagePagePosition = null;
        $messageReturnBefore = $before;
        if ($includeOlder && $submissionId !== null) {
            // Use the same scope, filters and alert cutoff as the list. Including the
            // current ID tests membership with the database's search semantics.
            $older = $this->executeInboxQuery($pdo, 'SELECT m.id' . $scopeSql . $inboxSql
                . ' AND m.id<:current ORDER BY m.id DESC LIMIT 1', $baseBindings + $inboxBindings + ['current'=>$submissionId]);
            $olderMessage = CustomerSupportGrants::id($older->fetchColumn());
            $newerIds = $this->executeInboxQuery($pdo, 'SELECT m.id' . $scopeSql . $inboxSql
                . ' AND m.id>=:current ORDER BY m.id ASC LIMIT ' . (self::INBOX_PAGE_SIZE + 1),
                $baseBindings + $inboxBindings + ['current'=>$submissionId])->fetchAll(PDO::FETCH_COLUMN);
            $messageMatchesList = CustomerSupportGrants::id($newerIds[0] ?? null) === $submissionId;
            $newerMessage = CustomerSupportGrants::id($newerIds[$messageMatchesList ? 1 : 0] ?? null);
            $newerCount = count($newerIds) - (int)$messageMatchesList;
            if ($newerCount >= self::INBOX_PAGE_SIZE) {
                // Reopen at this row (or its successor after a move). Keep the
                // original cursor for Newer so it can cross the page boundary.
                $messageReturnBefore = $newerMessage;
            } elseif ($messageMatchesList) {
                $messagePagePosition = $newerCount + 1;
            }
        }
        $deliverySettings=$this->app->formDelivery()->settingsForCustomer($customerId,$serviceId);
        foreach ($messages as &$entry) {
            $entry['email_state']=$entry['email_state']??'not_recorded';
            $retryBlock = $this->app->formDelivery()->retryBlockReason(['service_id'=>$serviceId,'customer_id'=>$customerId,'state'=>$entry['email_state'],'attempts'=>$entry['email_attempts'],'recipient'=>$entry['recipient'],'config_revision'=>$entry['config_revision']], $deliverySettings);
            $entry['email_can_retry'] = $retryBlock === null;
            // Only a direct owner reading the detail gets the private alert diagnostics.
            if ($submissionId !== null && $includeSavedAlertRecipient && $entry['email_state'] === 'failed_preflight') {
                $entry['email_retry_block'] = $retryBlock;
            }
            // Existing exact intent binding is reused, but only a direct owner's detail exposes the saved address.
            if ($submissionId !== null && $includeSavedAlertRecipient && is_string($entry['recipient'])
                && filter_var($entry['recipient'], FILTER_VALIDATE_EMAIL) !== false) {
                $entry['email_saved_recipient'] = $entry['recipient'];
            }
            unset($entry['recipient'],$entry['config_revision']);
            if ($submissionId === null) {
                $opening = (string) ($entry['message_opening'] ?? '');
                $entry['message_preview'] = self::previewOpening($opening);
                unset($entry['message_opening']);
            }
        }
        unset($entry);
        $hasOlder = count($messages) > self::INBOX_PAGE_SIZE;
        if ($hasOlder) { array_pop($messages); }
        return ['service'=>['id'=>$serviceId, 'name'=>(string)$service['name']],
            'website'=>['id'=>$websiteId, 'name'=>(string)$service['website']['name']],
            'canEdit'=>BuilderEnrollmentPolicy::allows($service), 'messages'=>$messages, 'delivery_settings'=>$deliverySettings,
            'message'=>$submissionId !== null ? ($messages[0] ?? null) : null, 'olderMessageId'=>$olderMessage, 'newerMessageId'=>$newerMessage,
            'messageMatchesList'=>$messageMatchesList, 'messagePagePosition'=>$messagePagePosition, 'messageReturnBefore'=>$messageReturnBefore,
            'alertAttentionCounts'=>$alertAttentionCounts,
            'before'=>$before, 'nextBefore'=>$hasOlder ? (int)$messages[count($messages)-1]['id'] : null,
            'archiveView'=>$archiveView, 'alertAttention'=>$alertAttention, 'messageSearch'=>$messageSearch, 'messageSourcePage'=>$sourcePage,
            'folderCounts'=>$folderCounts, 'messageDates'=>$dates, 'messageReview'=>$review, 'reviewCounts'=>$reviewCounts];
    }

    /** @return array{string,array<string,int|string>} */
    private function inboxFilters(bool $archive, bool $attention, string $review, ?int $before, ?int $sourcePage,
        ?FormInboxDateRange $dates, string $search): array
    {
        $sql = $archive ? ' AND m.inbox_archived_at IS NOT NULL' : ' AND m.inbox_archived_at IS NULL';
        $bindings = [];
        if ($review !== '') {
            $sql .= $review === 'reviewed' ? ' AND m.inbox_reviewed_at IS NOT NULL' : ' AND m.inbox_reviewed_at IS NULL';
        }
        if ($attention) { $sql .= ' AND ' . self::ATTENTION_STATE; }
        if ($before !== null) { $sql .= ' AND m.id<:before'; $bindings['before'] = $before; }
        if ($sourcePage !== null) { $sql .= ' AND COALESCE(m.source_page_id,m.page_id)=:source_page'; $bindings['source_page'] = $sourcePage; }
        if ($dates?->from !== null) { $sql .= ' AND m.created_at>=:date_from'; $bindings['date_from'] = $dates->from . ' 00:00:00'; }
        if (($end = $dates?->endExclusive()) !== null) { $sql .= ' AND m.created_at<:date_end'; $bindings['date_end'] = $end; }
        if ($search !== '') {
            $sql .= " AND (m.submitted_name LIKE :search_name ESCAPE '!' OR m.submitted_email LIKE :search_email ESCAPE '!' OR m.submitted_message LIKE :search_body ESCAPE '!'
                OR m.choice_answer LIKE :search_answer ESCAPE '!'";
            $pattern = '%' . strtr($search, ['!'=>'!!', '%'=>'!%', '_'=>'!_']) . '%';
            foreach (['search_name','search_email','search_body','search_answer'] as $key) { $bindings[$key] = $pattern; }
            // Ignore ordinary phone formatting only for a complete number.
            // The common folder, date and ownership clauses still apply.
            if (preg_match('/\A\+?[0-9 ().-]+\z/D', $search) === 1) {
                $phone = str_replace(['+', ' ', '(', ')', '.', '-'], '', $search);
                if (strlen($phone) >= 7 && strlen($phone) <= 15) {
                    $sql .= " OR REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(
                        m.submitted_phone, '+',''), ' ',''), '(',''), ')',''), '.',''), '-','') = :search_phone";
                    $bindings['search_phone'] = $phone;
                }
            }
            $sql .= ')';
        }
        return [$sql, $bindings];
    }

    /** @param array<string,int|string> $bindings */
    private function executeInboxQuery(PDO $pdo, string $sql, array $bindings): \PDOStatement
    {
        $query = $pdo->prepare($sql);
        if ($query === false) { throw new RuntimeException('Website messages are unavailable.'); }
        foreach ($bindings as $key => $value) {
            $query->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $query->execute();
        return $query;
    }

    public static function reviewFilter(mixed $value): ?string
    {
        return in_array($value, ['', 'needs', 'reviewed'], true) ? $value : null;
    }

    public static function messageSearch(mixed $value): ?string
    {
        if (!is_string($value) || strlen($value) > 480 || preg_match('//u', $value) !== 1
            || preg_match('/[\\x00-\\x1F\\x7F]/', $value) || mb_strlen($value, 'UTF-8') > 120) {
            return null;
        }
        return trim($value);
    }

    public static function previewOpening(string $opening): string
    {
        $truncated = mb_strlen($opening, 'UTF-8') > 120;
        $visible = mb_substr($opening, 0, 120, 'UTF-8');
        $visible = trim(preg_replace('/[\s\p{Cc}\p{Cf}]+/u', ' ', $visible) ?? '');
        return $visible === '' ? '' : $visible . ($truncated ? '…' : '');
    }

    public function changeInboxStatus(int $customer, int $service, int $submission, int $actor, int $revision, bool $archive): string
    {
        return $this->changeInboxBatch($customer, $service, [$submission => $revision], $actor, $archive);
    }

    /**
     * Validate every selected receipt before writing any of them. Audit writes
     * and the selected folder changes commit together or roll back together.
     *
     * @param array<int,int> $revisions Map of receipt ID to expected inbox revision
     * @return 'saved'|'stale'|'unavailable'
     */
    public function changeInboxBatch(int $customer, int $service, array $revisions, int $actor, bool $archive): string
    {
        return $this->changeMessageBatch($customer, $service, $revisions, $actor, $archive, false);
    }

    /** @param array<int,int> $revisions
     * @return 'saved'|'stale'|'unavailable'
     */
    public function changeReviewBatch(int $customer, int $service, array $revisions, int $actor, bool $reviewed): string
    {
        return $this->changeMessageBatch($customer, $service, $revisions, $actor, $reviewed, true);
    }

    /** @param array<int,int> $revisions
     * @return 'saved'|'stale'|'unavailable'
     */
    private function changeMessageBatch(int $customer, int $service, array $revisions, int $actor, bool $set, bool $review): string
    {
        if ($revisions === [] || count($revisions) > self::INBOX_PAGE_SIZE) {
            throw new DomainException('Select messages from one inbox page.');
        }
        foreach ($revisions as $submission => $revision) {
            if ($submission < 1 || $revision < 0 || $revision === PHP_INT_MAX) {
                throw new DomainException('Invalid message selection.');
            }
        }
        ksort($revisions, SORT_NUMERIC);
        $pdo = $this->app->db()->pdo();
        return FormSubmissionTransaction::run($pdo, function () use ($pdo, $customer, $service, $revisions, $actor, $set, $review): string {
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            try {
                PaidAccessActor::requireCurrent($pdo, $actor, $customer, $lock);
            } catch (DomainException) {
                return 'unavailable';
            }

            $website = $pdo->prepare("SELECT w.id FROM services s INNER JOIN websites w ON w.service_id=s.id
                WHERE s.id=:service AND s.customer_id=:customer AND s.service_type='website_hosting'" . $lock);
            $website->execute(['service'=>$service, 'customer'=>$customer]);
            $websiteId = $website->fetchColumn();
            if ($websiteId === false) {
                return 'unavailable';
            }
            $id = (int) $websiteId;
            $field = $review ? 'inbox_reviewed_at' : 'inbox_archived_at';
            $message = $pdo->prepare('SELECT m.inbox_revision, m.' . $field . ' AS changed_at FROM website_form_submissions m'
                . self::RECEIPT_PAGE_JOIN . ' WHERE m.id=:submission AND m.website_id=:website AND ' . self::RECEIPT_SCOPE . $lock);
            $changes = [];
            foreach ($revisions as $submission => $revision) {
                $message->execute(['submission'=>$submission, 'website'=>$id]);
                $current = $message->fetch(PDO::FETCH_ASSOC);
                $message->closeCursor();
                if ($current === false) {
                    return 'unavailable';
                }
                if ((int) $current['inbox_revision'] !== $revision) {
                    return 'stale';
                }
                if (($current['changed_at'] !== null) === $set) {
                    if (!$review) { return 'stale'; }
                    continue; // A matching review status needs no new audit or revision.
                }
                $changes[$submission] = $revision;
            }

            $stamp = $set ? 'NOW()' : 'NULL';
            $event = $review ? ($set ? 'forms.message_reviewed' : 'forms.message_review_reopened')
                : ($set ? 'forms.message_archived' : 'forms.message_restored');
            $change = $pdo->prepare('UPDATE website_form_submissions SET ' . $field . '=' . $stamp . ', inbox_revision=inbox_revision+1
                WHERE id=:submission AND website_id=:website AND inbox_revision=:revision');
            foreach ($changes as $submission => $revision) {
                $change->execute(['submission'=>$submission, 'website'=>$id, 'revision'=>$revision]);
                if ($change->rowCount() !== 1) {
                    // Returning normally here would commit earlier messages.
                    throw new RuntimeException('A selected message changed during the inbox update.');
                }
                $this->app->audit()->log($actor, $event, 'website_form_submission', $submission,
                    ['website_id'=>$id, 'service_id'=>$service, 'revision'=>$revision + 1]);
            }
            return 'saved';
        }, inboxChange: true);
    }

    public function submit(int $websiteId, int $pageId, Request $request): string
    {
        $pdo = $this->app->db()->pdo();
        $page = $this->publishedPage($pdo, $websiteId, $pageId);

        if (!$page) {
            throw new RuntimeException('Form target page was not found.');
        }

        $content = json_decode((string) $page['content_json'], true);
        BuilderPageAccess::assertPublic($content);
        if (!is_array($content) || !is_array($content['sections'] ?? null) || !array_is_list($content['sections'])) {
            throw new RuntimeException('This form is not available.');
        }
        $publishedForm = null;
        foreach ($content['sections'] as $section) {
            if (!is_array($section)) { throw new RuntimeException('This form is not available.'); }
            $type = $section['type'] ?? null;
            if ($publishedForm === null && is_string($type) && strtolower(trim($type)) === 'form') {
                $publishedForm = $section;
            }
        }
        if ($publishedForm === null || empty($publishedForm['enabled'])) {
            throw new RuntimeException('This form is not available.');
        }

        $limit = (int) $this->app->config('security.form_requests_per_site_per_minute', 0);
        if ($limit > 0) {
            FormRequestLimit::reserve($this->app->db()->pdo(), $websiteId, $limit, time());
        }

        // Contact fields belong in the POST body, never in the form URL.
        if (($request->bodyInput('contact_extra') ?? '') !== '') {
            throw new RuntimeException(self::UNEXPECTED_FIELD_ERROR);
        }

        $rawAttempt = $request->bodyInput('form_attempt');
        $attempt = null;
        if ($rawAttempt !== null && $rawAttempt !== '') {
            if (!is_string($rawAttempt) || preg_match('/\A[0-9a-f]{32}\z/D',$rawAttempt) !== 1) {
                throw new RuntimeException(self::UNEXPECTED_FIELD_ERROR);
            }
            // Never let query-only contact fields become the body of a keyed receipt.
            foreach (array_keys(self::FIELD_LIMITS) as $field) {
                if ($request->bodyInput($field) === null && $request->input($field) !== null) {
                    throw new RuntimeException(self::UNEXPECTED_FIELD_ERROR);
                }
            }
            $attempt = hash('sha256',$rawAttempt);
        }

        $fields = [];
        foreach (self::FIELD_LIMITS as $field => $limit) {
            if ($field === 'phone' && !self::collectsPhone($publishedForm)) {
                $fields[$field] = '';
                continue;
            }
            $value = $request->bodyInput($field) ?? '';
            if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
                throw new RuntimeException(self::INPUT_FORMAT_ERROR);
            }
            $value = trim($value);
            // A textarea counts one character for a line break but submits CRLF.
            // Keep the original bytes for storage and exact retry comparisons.
            $length = mb_strlen($value, 'UTF-8');
            if ($field === 'message') {
                $length -= substr_count($value, "\r\n");
            }
            if ($length > $limit) {
                throw new RuntimeException(self::INPUT_LENGTH_ERROR);
            }
            $fields[$field] = $value;
        }

        $name = $fields['name'];
        $email = strtolower($fields['email']);
        $phone = $fields['phone'];
        $message = $fields['message'];

        if ($name === '' || $email === '' || $message === '') {
            throw new RuntimeException(self::REQUIRED_ERROR);
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Enter a valid email address.');
        }

        $choice = FormChoiceQuestion::response($publishedForm, $request);
        $successMessage = $publishedForm['success_message'] ?? null;
        if (!is_string($successMessage) || trim($successMessage) === '') {
            $successMessage = 'Thanks. Your submission was received.';
        }
        $saved = FormSubmissionTransaction::run($pdo, function () use ($pdo, $websiteId, $pageId, $name, $email, $phone, $message, $page, $choice, $attempt): string {
            $serviceId = (int) $page['service_id'];
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            if (!$this->lockPublishedWebsite($pdo, $serviceId, $websiteId, $lock)) {
                return 'changed';
            }
            $current = $this->publishedPage($pdo, $websiteId, $pageId, $lock);
            if (!$current || (int) $current['published_revision_id'] !== (int) $page['published_revision_id']
                || $current['content_json'] !== $page['content_json']) {
                return 'changed';
            }
            $revision = (int)$current['published_revision_id'];
            if ($attempt !== null) {
                $previous = $pdo->prepare('SELECT attempt_revision_id,submitted_name,submitted_email,submitted_phone,submitted_message,choice_question,choice_answer
                    FROM website_form_submissions WHERE website_id=:website AND source_page_id=:page AND attempt_token_sha256=:attempt' . $lock);
                $previous->execute(['website'=>$websiteId,'page'=>$pageId,'attempt'=>$attempt]);
                $receipt = $previous->fetch(PDO::FETCH_ASSOC);
                if (is_array($receipt)) {
                    return (int)$receipt['attempt_revision_id'] === $revision
                        && $receipt['submitted_name'] === $name && $receipt['submitted_email'] === $email
                        && $receipt['submitted_phone'] === ($phone === '' ? null : $phone)
                        && $receipt['submitted_message'] === $message
                        && $receipt['choice_question'] === $choice['choice_question']
                        && $receipt['choice_answer'] === $choice['choice_answer'] ? 'saved' : 'collision';
                }
            }
            // Keep the original statement valid for legacy callers without an attempt.
            $attemptColumns = $attempt === null ? '' : ', attempt_token_sha256, attempt_revision_id';
            $attemptValues = $attempt === null ? '' : ', :attempt_token, :attempt_revision';
            $insert = $pdo->prepare(
                'INSERT INTO website_form_submissions
                    (website_id, page_id, source_page_id, source_page_title, submitted_name, submitted_email, submitted_phone, submitted_message, choice_question, choice_answer, created_at' . $attemptColumns . ')
                 VALUES
                    (:website_id, :page_id, :source_page_id, :source_page_title, :submitted_name, :submitted_email, :submitted_phone, :submitted_message, :choice_question, :choice_answer, NOW()' . $attemptValues . ')'
            );
            $insert->execute([
                'website_id' => $websiteId,
                'page_id' => $pageId,
                'source_page_id' => $pageId,
                'source_page_title' => (string) $current['title'],
                'submitted_name' => $name,
                'submitted_email' => $email,
                'submitted_phone' => $phone === '' ? null : $phone,
                'submitted_message' => $message,
            ] + $choice + ($attempt === null ? [] : ['attempt_token'=>$attempt, 'attempt_revision'=>$revision]));

            $submissionId = (int) $pdo->lastInsertId();

            $event = $pdo->prepare(
                'INSERT INTO service_events (service_id, event_type, message, created_at)
                 VALUES (:service_id, :event_type, :message, NOW())'
            );
            $event->execute([
                'service_id' => $serviceId,
                'event_type' => 'form_submission_received',
                'message' => 'New website message received.',
            ]);

            $this->app->formDelivery()->recordIntent($submissionId, $websiteId, $serviceId);

            $this->app->audit()->log(null, 'form.submitted', 'website_form_submission', $submissionId, [
                'website_id' => $websiteId,
                'page_id' => $pageId,
            ]);

            return 'saved';
        }, pinPublishedPage: true);
        if ($saved === 'collision') {
            throw new RuntimeException(self::ATTEMPT_COLLISION_ERROR);
        }
        if ($saved !== 'saved') {
            throw new RuntimeException(self::TARGET_CHANGED_ERROR);
        }

        return $successMessage;

    }

    /** @return array<mixed>|false */
    private function publishedPage(PDO $pdo, int $websiteId, int $pageId, string $lock = ''): array|false
    {
        $statement = $pdo->prepare(
            'SELECT wp.title, wp.published_revision_id, w.service_id, owner_service.customer_id, published_rev.content_json
             FROM website_pages wp
             INNER JOIN websites w ON w.id = wp.website_id
             INNER JOIN services owner_service ON owner_service.id = w.service_id
             INNER JOIN website_page_revisions published_rev ON published_rev.id = wp.published_revision_id AND published_rev.page_id = wp.id
             WHERE wp.id = :page_id AND wp.website_id = :website_id
               AND w.publish_status = \'published\' AND wp.is_published = 1
             LIMIT 1' . $lock
        );
        $statement->execute(['page_id' => $pageId, 'website_id' => $websiteId]);
        $page = $statement->fetch(PDO::FETCH_ASSOC);
        if ($page === false) {
            return false;
        }
        if (BuilderService::usesCheckedReleases($this->app, (int) $page['service_id'])) {
            try {
                $selected = (new BuilderRedirectPublication($this->app))->selected((int) $page['customer_id'], (int) $page['service_id']);
                if ($selected === null) { return false; }
                $pages = json_decode($selected['manifestJson'], true, 512, JSON_THROW_ON_ERROR)['pages'];
                foreach ($pages as $binding) {
                    if ($binding['page_id'] === $pageId && $binding['revision_id'] === (int) $page['published_revision_id']) { return $page; }
                }
            } catch (RuntimeException) { return false; }
            return false;
        }
        return BuilderService::needsReleaseReview($this->app, (int) $page['service_id']) ? false : $page;
    }

    private function lockPublishedWebsite(PDO $pdo, int $serviceId, int $websiteId, string $lock): bool
    {
        // Keep the service and website bound before locking the page that the restore can replace.
        $service = $pdo->prepare('SELECT id FROM services WHERE id=:service' . $lock);
        $service->execute(['service' => $serviceId]);
        if ($service->fetchColumn() === false) {
            return false;
        }
        $website = $pdo->prepare("SELECT id FROM websites WHERE id=:website AND service_id=:service AND publish_status='published'" . $lock);
        $website->execute(['website' => $websiteId, 'service' => $serviceId]);
        return $website->fetchColumn() !== false;
    }

    /**
     * @return array<mixed>
     */
    public function recentForWebsite(int $websiteId, int $limit = 25, bool $inboxSummary = false): array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT m.*, ' . self::RECEIPT_TITLE . ' FROM website_form_submissions m'
            . self::RECEIPT_PAGE_JOIN . ' WHERE m.website_id = :website_id AND ' . self::RECEIPT_SCOPE
            . ($inboxSummary ? ' AND m.inbox_archived_at IS NULL' : '')
            . ' ORDER BY m.id DESC
             LIMIT :limit'
        );
        $statement->bindValue('website_id', $websiteId, PDO::PARAM_INT);
        $statement->bindValue('limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        $messages = $statement->fetchAll(PDO::FETCH_ASSOC);
        if ($inboxSummary) {
            $fields = ['id' => true, 'submitted_name' => true, 'created_at' => true, 'page_title' => true];
            return array_map(static fn (array $message): array => array_intersect_key($message, $fields), $messages);
        }

        return $messages;
    }

}
