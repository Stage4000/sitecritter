<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;
use RuntimeException;

class NotificationService
{
    private const MISSING_RECIPIENT = 'Notification delivery requires a customer billing email.';

    public function __construct(
        private readonly Application $app,
        private readonly ?TransactionalEmailService $emailTransport = null
    ) {
    }

    /**
     * @param array<mixed> $context
     */
    public function notifyCustomer(
        int $customerId,
        string $eventType,
        string $subject,
        string $message,
        array $context = [],
        string $channel = 'email'
    ): int {
        $policy = new NotificationDeliveryPolicy();
        $status = $policy->statusOnCreate($channel);

        $statement = $this->app->db()->pdo()->prepare(
            'INSERT INTO notifications
                (customer_id, channel, event_type, subject, message, status, context_json, created_at)
             VALUES
                (:customer_id, :channel, :event_type, :subject, :message, :status, :context_json, NOW())'
        );
        $statement->execute([
            'customer_id' => $customerId,
            'channel' => $channel,
            'event_type' => $eventType,
            'subject' => $subject,
            'message' => $message,
            'status' => $status,
            'context_json' => json_encode($context, JSON_THROW_ON_ERROR),
        ]);

        $notificationId = (int) $this->app->db()->pdo()->lastInsertId();

        if ($policy->shouldQueueDelivery($channel)) {
            $this->app->queue()->dispatch('notification.deliver', [
                'notification_id' => $notificationId,
            ], null);
        }

        return $notificationId;
    }

    /**
     * @param array<mixed> $context
     */
    public function notifyService(
        int $serviceId,
        string $eventType,
        string $subject,
        string $message,
        array $context = [],
        string $channel = 'email'
    ): int {
        // Setup can fail between automatic attempts. Only the fenced terminal
        // job transition may create this customer email; the mailbox handler
        // still records each failure for operations.
        if ($eventType === 'email.mailbox_failed') {
            return 0;
        }
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT customer_id FROM services WHERE id = :id LIMIT 1'
        );
        $statement->execute(['id' => $serviceId]);
        $customerId = (int) $statement->fetchColumn();

        if ($customerId < 1) {
            return 0;
        }

        $context['service_id'] = $serviceId;

        return $this->notifyCustomer($customerId, $eventType, $subject, $message, $context, $channel);
    }

    /**
     * Entry point registered by the notification delivery worker.
     *
     * @param array<mixed> $job
     * @psalm-api
     */
    public function handleDelivery(array $job): void
    {
        $payload = (array) ($job['payload'] ?? []);
        $notificationId = (int) ($payload['notification_id'] ?? 0);

        if ($notificationId < 1) {
            throw new \RuntimeException('Notification delivery job is missing a notification_id.');
        }

        $policy = new NotificationDeliveryPolicy();
        $notification = $this->claimDelivery($notificationId, isset($job['attempts']) && (int) $job['attempts'] === 1);
        if ($notification === null) { return; }
        $attempts = (int) ($job['attempts'] ?? 1);
        $maxAttempts = (int) ($job['max_attempts'] ?? 5);

        try {
            $customer = $this->findCustomer((int) $notification['customer_id']);
            if (!$customer || trim((string) ($customer['billing_email'] ?? '')) === '') {
                throw new NotificationTransportRefused(self::MISSING_RECIPIENT);
            }
            $email = $this->emailTransport ?? TransactionalEmailService::fromConfig(
                (array) $this->app->config('notifications', []),
                (array) $this->app->config('paths', [])
            );
            $result = $email->send(
                (string) $customer['billing_email'],
                (string) $notification['subject'],
                (string) $notification['message']
            );
            $status = $policy->statusOnTransportSuccess((string) ($result['provider'] ?? ''));
        } catch (NotificationTransportRefused $refusal) {
            $status = $policy->statusOnDeliveryFailure($attempts, $maxAttempts);
            $this->finishDelivery($notificationId, $notification['channel'], $status, 'failed', null, null, $refusal->getMessage());
            throw $refusal;
        } catch (\Throwable) {
            $this->finishDelivery($notificationId, $notification['channel'], 'unknown', 'unknown', null, null,
                'The notification transport outcome could not be confirmed.');
            return;
        }

        // Persistence failures must leave the pre-transport claim intact so worker retries cannot send again.
        $this->finishDelivery($notificationId, $notification['channel'], $status, $status,
            (string) $result['provider'], (string) ($result['reference'] ?? ''), null);
    }

    /** @return array{customer_id:int,channel:string,subject:string,message:string}|null */
    private function claimDelivery(int $id, bool $recipientRetry): ?array
    {
        return NotificationDeliveryTransaction::run($this->app->db()->pdo(), function () use ($id, $recipientRetry): ?array {
            $row = $this->findNotification($id, true);
            if ($row === null) {
                throw new RuntimeException('Notification not found.');
            }
            $previous = (string) $row['status'];
            if ($previous !== 'queued' && !($previous === 'failed' && $recipientRetry && $this->hasUnsentRecipientHistory($row))) {
                return null;
            }
            $obsoleteReason = match ($row['event_type'] ?? null) {
                'billing.invoice_overdue' => $this->overdueNoticeStillApplies($row) ? null
                    : 'The saved invoice no longer supports sending this overdue notice.',
                'email.mailbox_failed' => $this->mailboxFailureStillApplies($row) ? null
                    : 'The saved mailbox no longer supports sending this setup failure notice.',
                default => null,
            };
            if ($obsoleteReason !== null) {
                $supersede = $this->app->db()->prepare("UPDATE notifications SET status='superseded', delivered_at=NULL
                    WHERE id=:id AND status=:previous AND LOWER(TRIM(channel))='email'");
                $supersede->execute(['id'=>$id,'previous'=>$previous]);
                if ($supersede->rowCount() === 1) {
                    $this->insertDeliveryAttempt($id, 'email', 'superseded', null, null,
                        $obsoleteReason);
                }
                return null;
            }
            $claim = $this->app->db()->prepare("UPDATE notifications SET status = 'submitting'
                WHERE id = :id AND status = :previous AND LOWER(TRIM(channel)) = 'email'");
            $claim->execute(['id' => $id, 'previous' => $previous]);
            if ($claim->rowCount() !== 1) {
                return null;
            }
            return ['customer_id' => (int) $row['customer_id'], 'channel' => (string) $row['channel'],
                'subject' => (string) $row['subject'], 'message' => (string) $row['message']];
        });
    }

    /** A bundled reminder must still refer to all and only the exact owned order items. */
    private function overdueBundleStillApplies(int $invoice, int $owner, mixed $references): bool
    {
        if (!is_array($references) || !array_is_list($references) || count($references) < 2) {
            return false;
        }
        $expected = [];
        $previous = 0;
        foreach ($references as $reference) {
            if (!is_int($reference) || $reference <= $previous) {
                return false;
            }
            $expected[] = $reference;
            $previous = $reference;
        }
        $lookup = $this->app->db()->prepare("SELECT s.id FROM invoices i
            JOIN orders o ON o.id=i.order_id AND o.customer_id=i.customer_id
            JOIN order_items oi ON oi.order_id=o.id
            LEFT JOIN services s ON s.id=oi.service_id AND s.customer_id=i.customer_id
            WHERE i.id=:invoice AND i.customer_id=:owner AND i.status='overdue' AND i.due_at<NOW()
            ORDER BY oi.service_id ASC, oi.id ASC LIMIT " . (count($expected) + 1));
        $lookup->execute(['invoice'=>$invoice,'owner'=>$owner]);
        $current = array_map(CustomerSupportGrants::id(...), $lookup->fetchAll(PDO::FETCH_COLUMN));
        return $current === $expected;
    }

    /** @param array<mixed> $row */
    private function overdueNoticeStillApplies(array $row): bool
    {
        $context = is_string($row['context_json'] ?? null) ? json_decode($row['context_json'], true, 16) : null;
        if (!is_array($context)) { return false; }
        $invoice = CustomerSupportGrants::id($context['invoice_id'] ?? null);
        $owner = CustomerSupportGrants::id($row['customer_id'] ?? null);
        if ($invoice === null || $owner === null) { return false; }
        if (array_key_exists('service_ids', $context)) {
            return !array_key_exists('service_id', $context)
                && $this->overdueBundleStillApplies($invoice, $owner, $context['service_ids']);
        }
        // Existing queued notices were written with one service reference.
        $service = CustomerSupportGrants::id($context['service_id'] ?? null);
        if ($service === null) { return false; }

        // Read the current business fact before claiming transport. The
        // checkout lock is never held across sending an external email.
        $lookup = $this->app->db()->prepare("SELECT 1 FROM invoices i
            JOIN orders o ON o.id=i.order_id AND o.customer_id=i.customer_id
            JOIN order_items oi ON oi.order_id=o.id
            JOIN services s ON s.id=oi.service_id AND s.customer_id=i.customer_id
            WHERE i.id=:invoice AND i.customer_id=:owner AND s.id=:service
              AND i.status='overdue' AND i.due_at<NOW()
            LIMIT 1");
        $lookup->execute(['invoice'=>$invoice,'owner'=>$owner,'service'=>$service]);
        return $lookup->fetchColumn() !== false;
    }

    /** Recheck the current owner and failure before claiming mail transport.
     * @param array<mixed> $row
     */
    private function mailboxFailureStillApplies(array $row): bool
    {
        /** @var mixed $context */
        $context = is_string($row['context_json'] ?? null) ? json_decode($row['context_json'], true, 16) : null;
        if (!is_array($context) || !is_string($context['email_address'] ?? null)
            || strlen($context['email_address']) > 254 || filter_var($context['email_address'], FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }
        $owner = CustomerSupportGrants::id($row['customer_id'] ?? null);
        $service = CustomerSupportGrants::id($context['service_id'] ?? null);
        $recorded = \App\Support\SavedTimestamp::parse($row['created_at'] ?? null);
        $mailbox = CustomerSupportGrants::id($context['mailbox_id'] ?? null);
        if ($owner === null || $service === null || $recorded === null
            || (array_key_exists('mailbox_id', $context) && $mailbox === null)) {
            return false;
        }

        // Earlier notices did not carry a mailbox ID. The exact stored address,
        // service, owner, domain and original creation boundary must still agree.
        $address = $context['email_address'];
        $at = strrpos($address,'@');
        if ($at === false) { return false; }
        $host = substr($address,$at+1);
        $lookup = $this->app->db()->prepare("SELECT 1 FROM mailboxes m JOIN services s ON s.id=m.service_id
            JOIN domains d ON d.id=m.domain_id AND d.customer_id=s.customer_id AND d.service_id=COALESCE(s.parent_service_id,s.id)
            WHERE s.id=:service AND s.customer_id=:owner AND s.service_type='email_service'
              AND s.status='active' AND s.parent_hold_service_id IS NULL
              AND HEX(m.email_address)=HEX(:address) AND HEX(d.domain_name)=HEX(:host) AND m.created_at<=:recorded
              AND m.status='failed' AND m.provisioned_at IS NULL AND m.service_hold=0"
            . ($mailbox === null ? '' : ' AND m.id=:mailbox') . ' LIMIT 1');
        $params = ['owner'=>$owner,'service'=>$service,'address'=>$address,'host'=>$host,'recorded'=>$recorded->format('Y-m-d H:i:s')];
        if ($mailbox !== null) { $params['mailbox']=$mailbox; }
        $lookup->execute($params);
        return $lookup->fetchColumn() !== false;
    }

    /** Only a fresh explicit retry may reopen a proven recipient-preflight failure.
     * Historical failed rows can include uncertain sends, so status alone is insufficient.
     * @param array<mixed> $notification
     */
    private function hasUnsentRecipientHistory(array $notification): bool
    {
        $customer = $this->findCustomer((int) $notification['customer_id']);
        if (!$customer || !filter_var(trim((string) ($customer['billing_email'] ?? '')), FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $diagnostic = $this->app->db()->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? 'BINARY error_message = BINARY :missing' : 'error_message = :missing';
        $history = $this->app->db()->prepare('SELECT COUNT(*) AS total,
            SUM(CASE WHEN status = :failed AND LOWER(TRIM(channel)) = :email
                AND provider IS NULL AND provider_reference IS NULL AND ' . $diagnostic . ' THEN 0 ELSE 1 END) AS uncertain
            FROM notification_deliveries WHERE notification_id = :id');
        $history->execute(['failed' => 'failed', 'email' => 'email', 'missing' => self::MISSING_RECIPIENT, 'id' => $notification['id']]);
        $counts = $history->fetch(PDO::FETCH_ASSOC);
        return $counts !== false && (int) $counts['total'] > 0 && (int) $counts['uncertain'] === 0;
    }

    private function finishDelivery(int $id, string $channel, string $status, string $outcome, ?string $provider, ?string $reference, ?string $error): void
    {
        NotificationDeliveryTransaction::run($this->app->db()->pdo(), function () use ($id, $channel, $status, $outcome, $provider, $reference, $error): void {
            $update = $this->app->db()->prepare("UPDATE notifications SET status = :status, delivered_at = NULL
                WHERE id = :id AND status = 'submitting'");
            $update->execute(['status' => $status, 'id' => $id]);
            if ($update->rowCount() !== 1) { throw new RuntimeException('Notification delivery claim changed.'); }
            $this->insertDeliveryAttempt($id, $channel, $outcome, $provider, $reference, $error);
        });
    }

    /**
     * @return array<mixed>
     */
    public function recentForCustomer(int $customerId, int $limit = 10): array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT *
             FROM notifications
             WHERE customer_id = :customer_id AND status <> \'superseded\'
             ORDER BY id DESC
             LIMIT :limit'
        );
        $statement->bindValue('customer_id', $customerId, PDO::PARAM_INT);
        $statement->bindValue('limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<mixed>
     */
    private function findNotification(int $notificationId, bool $locked = false): ?array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT * FROM notifications WHERE id = :id LIMIT 1'
            . ($locked && $this->app->db()->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '')
        );
        $statement->execute(['id' => $notificationId]);
        $notification = $statement->fetch(PDO::FETCH_ASSOC);

        return $notification ?: null;
    }

    /**
     * @return array<mixed>
     */
    private function findCustomer(int $customerId): ?array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT id, billing_email FROM customers WHERE id = :id LIMIT 1'
        );
        $statement->execute(['id' => $customerId]);
        $customer = $statement->fetch(PDO::FETCH_ASSOC);

        return $customer ?: null;
    }

    private function insertDeliveryAttempt(
        int $notificationId,
        string $channel,
        string $status,
        ?string $provider,
        ?string $providerReference,
        ?string $error
    ): void {
        $statement = $this->app->db()->pdo()->prepare(
            'INSERT INTO notification_deliveries
                (notification_id, channel, status, provider, provider_reference, error_message, attempted_at)
             VALUES
                (:notification_id, :channel, :status, :provider, :provider_reference, :error_message, NOW())'
        );
        $statement->execute([
            'notification_id' => $notificationId,
            'channel' => $channel,
            'status' => $status,
            'provider' => $provider,
            'provider_reference' => $providerReference,
            'error_message' => $error,
        ]);
    }
}
