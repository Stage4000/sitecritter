<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;
use RuntimeException;

class EmailService
{
    /** @var string */
    private const RECONCILABLE_MAILBOXES =
        "SELECT m.*, d.domain_name
         FROM mailboxes m
         JOIN services s ON s.id=m.service_id AND s.service_type='email_service'
         JOIN domains d ON d.id=m.domain_id AND d.customer_id=s.customer_id
            AND d.service_id=COALESCE(s.parent_service_id, s.id)
         LEFT JOIN services h ON h.id=s.parent_service_id AND h.customer_id=s.customer_id
            AND h.service_type='website_hosting'";


    public function __construct(private readonly Application $app)
    {
    }

    /**
     * @param array<mixed> $input
     */
    public function createMailbox(int $customerId, int $serviceId, array $input, ?int $actorUserId): int
    {
        $password = self::requireMailboxPassword($input['password'] ?? null);
        $service = $this->serviceContext($customerId, $serviceId);
        $domain = $this->selectedDomain($service, $input['domain_id'] ?? null);
        $localPart = $this->requireEmailName($input['local_part'] ?? '', 'Mailbox name is required.');

        if ((int) $service['email_accounts'] < 1) {
            throw new RuntimeException('This plan does not include business email accounts.');
        }

        if ($service['status'] !== 'active') {
            throw new RuntimeException('Wait until the service is active before creating mailboxes.');
        }

        $pdo = $this->app->db()->pdo();
        $emailAddress = $this->requireEmailAddress($localPart, $domain['domain_name']);
        $passwordHash = password_hash($password, PASSWORD_BCRYPT);
        $pdo->beginTransaction();

        try {
            $this->requireMailboxCreationAuthority($pdo, $customerId, $serviceId, $service['parent_service_id'] ?? null);
            $usesPurchasedTerms = MailboxSeatReservation::requireAvailable($pdo, $customerId, $serviceId);
            $exists = $pdo->prepare('SELECT id FROM mailboxes WHERE email_address = :email_address LIMIT 1');
            $exists->execute(['email_address'=>$emailAddress]);
            if ($exists->fetchColumn() !== false) {
                throw new RuntimeException('That mailbox already exists.');
            }

            $insert = $pdo->prepare(
                'INSERT INTO mailboxes
                    (service_id, domain_id, local_part, email_address, display_name, password_hash, quota_mb, status,
                     responder_enabled, responder_subject, responder_message, created_at, updated_at)
                 VALUES
                    (:service_id, :domain_id, :local_part, :email_address, :display_name, :password_hash, :quota_mb, :status,
                     :responder_enabled, :responder_subject, :responder_message, NOW(), NOW())'
            );
            $insert->execute([
                'service_id' => $serviceId,
                'domain_id' => $domain['id'],
                'local_part' => $localPart,
                'email_address' => $emailAddress,
                'display_name' => trim((string) ($input['display_name'] ?? '')) ?: null,
                'password_hash' => $passwordHash,
                'quota_mb' => $usesPurchasedTerms ? MailboxSeatReservation::PURCHASED_QUOTA_MB : max(256, (int) ($input['quota_mb'] ?? 1024)),
                'status' => 'queued',
                'responder_enabled' => !empty($input['responder_enabled']) ? 1 : 0,
                'responder_subject' => trim((string) ($input['responder_subject'] ?? '')) ?: null,
                'responder_message' => trim((string) ($input['responder_message'] ?? '')) ?: null,
            ]);

            $mailboxId = (int) $pdo->lastInsertId();

            $this->app->dns()->provisionMailRecordsForDomain(
                $customerId,
                $this->domainAuthorityServiceId($service),
                (int) $domain['id'],
                (string) $domain['domain_name']
            );

            $jobId = $this->app->queue()->dispatch('email.mailbox_provision', [
                'mailbox_id' => $mailboxId,
            ], $actorUserId);

            $event = $pdo->prepare(
                'INSERT INTO service_events (service_id, event_type, message, created_at)
                 VALUES (:service_id, :event_type, :message, NOW())'
            );
            $event->execute([
                'service_id' => $serviceId,
                'event_type' => 'mailbox_created',
                'message' => 'Mailbox queued: ' . $emailAddress,
            ]);

            $this->app->notifications()->notifyService(
                $serviceId,
                'email.mailbox_queued',
                'Mailbox setup queued',
                'Mailbox setup has been queued for ' . $emailAddress . '.',
                ['email_address' => $emailAddress]
            );

            $this->app->audit()->log($actorUserId, 'email.mailbox_created', 'mailbox', $mailboxId, [
                'service_id' => $serviceId,
                'job_id' => $jobId,
                'email_address' => $emailAddress,
            ]);

            $pdo->commit();
        } catch (\Throwable $throwable) {
            $pdo->rollBack();
            throw $throwable;
        }

        return $mailboxId;
    }

    private function requireMailboxCreationAuthority(PDO $pdo, int $customerId, int $serviceId, mixed $savedParent): void
    {
        $parentId = CustomerSupportGrants::id($savedParent);
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            // Reserve the write lock before reading authority, as in mailbox status transitions.
            $pdo->prepare('UPDATE services SET id=id WHERE id=? AND customer_id=?')->execute([$serviceId,$customerId]);
        }
        $lock = $driver === 'mysql' ? ' FOR UPDATE' : '';
        $eligible = " AND status='active' AND parent_hold_service_id IS NULL
            AND LENGTH(TRIM(COALESCE(suspension_reason,'')))=0";
        $message = 'Mailbox setup is paused while its email or hosting service is unavailable.';
        if ($savedParent !== null) {
            if ($parentId === null) { throw new RuntimeException($message); }
            // Hosting lifecycle transitions lock the parent first, then email.
            $parent = $pdo->prepare("SELECT id FROM services
                WHERE id=? AND customer_id=? AND service_type='website_hosting'" . $eligible . $lock);
            $parent->execute([$parentId,$customerId]);
            if ($parent->fetchColumn() === false) { throw new RuntimeException($message); }
        }
        $linked = $parentId === null ? ' AND parent_service_id IS NULL' : ' AND parent_service_id=?';
        $current = $pdo->prepare("SELECT id FROM services
            WHERE id=? AND customer_id=? AND service_type='email_service'" . $linked . $eligible . $lock);
        $current->execute($parentId === null ? [$serviceId,$customerId] : [$serviceId,$customerId,$parentId]);
        if ($current->fetchColumn() === false) { throw new RuntimeException($message); }
    }

    private static function requireMailboxPassword(mixed $input): string
    {
        if (!is_string($input) || strlen($input) < 10 || strlen($input) > 72 || str_contains($input, "\0")) {
            throw new RuntimeException('Use a mailbox password between 10 and 72 bytes without invalid characters.');
        }
        return $input;
    }

    /** @psalm-api Customer mailbox password POST entry point. */
    public function updateMailboxPassword(int $customerId, int $serviceId, int $mailboxId, string $password, ?int $actorUserId): void
    {
        // Password hashing is deliberately outside the lock. The native
        // authentication authority reads the primary database, not mailbox.json.
        $hash = password_hash(self::requireMailboxPassword($password), PASSWORD_BCRYPT);
        $pdo = $this->app->db()->pdo();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql', 'sqlite'], true) || $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new RuntimeException('Mailbox password changes require transactional storage.');
        }
        if ($driver === 'mysql') {
            $engines = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
                AND ENGINE = 'InnoDB' AND TABLE_NAME IN ('services','domains','mailboxes','service_events','audit_logs')");
            if ($engines === false || (int) $engines->fetchColumn() !== 5) {
                throw new RuntimeException('Mailbox password changes require transactional storage.');
            }
        }
        if ($pdo->inTransaction() || !$pdo->beginTransaction()) {
            throw new RuntimeException('Could not start a mailbox password change.');
        }
        try {
            $lock = $driver === 'mysql' ? ' FOR UPDATE' : '';
            $owner = $pdo->prepare("SELECT id FROM services
                WHERE id=:service AND customer_id=:customer AND service_type='email_service'" . $lock);
            $owner->execute(['service'=>$serviceId, 'customer'=>$customerId]);
            if ($owner->fetchColumn() === false) {
                throw new RuntimeException('Service not found.');
            }
            $lookup = $pdo->prepare("SELECT m.email_address, m.local_part, d.domain_name
                FROM mailboxes m JOIN services s ON s.id=m.service_id
                JOIN domains d ON d.id=m.domain_id AND d.customer_id=s.customer_id
                    AND d.service_id=COALESCE(s.parent_service_id, s.id)
                LEFT JOIN services p ON p.id=s.parent_service_id
                WHERE m.id=:mailbox AND s.id=:service AND s.customer_id=:customer AND s.service_type='email_service'
                  AND (s.parent_service_id IS NULL OR (p.customer_id=s.customer_id AND p.service_type='website_hosting'))
                LIMIT 1" . $lock);
            $lookup->execute(['mailbox'=>$mailboxId, 'service'=>$serviceId, 'customer'=>$customerId]);
            $mailbox = $lookup->fetch(PDO::FETCH_ASSOC);
            if (!is_array($mailbox) || !is_string($mailbox['email_address'] ?? null)
                || !is_string($mailbox['local_part'] ?? null) || !is_string($mailbox['domain_name'] ?? null)
                || $mailbox['email_address'] !== $mailbox['local_part'] . '@' . $mailbox['domain_name']) {
                throw new RuntimeException('Mailbox not found for this service.');
            }

            $save = $pdo->prepare('UPDATE mailboxes SET password_hash=:hash, updated_at=NOW() WHERE id=:mailbox AND service_id=:service');
            $save->execute(['hash'=>$hash, 'mailbox'=>$mailboxId, 'service'=>$serviceId]);
            if ($save->rowCount() !== 1) {
                throw new RuntimeException('Mailbox not found for this service.');
            }
            if ($serviceId > 0 && $this->app->config('mail.native_session_rotation_service',0) === $serviceId) {
                NativeMailboxRotationIntent::record($pdo,$customerId,$serviceId,$mailboxId);
            }
            $event = $pdo->prepare(
                'INSERT INTO service_events (service_id, event_type, message, created_at)
                 VALUES (:service_id, :event_type, :message, NOW())'
            );
            $event->execute([
                'service_id' => $serviceId,
                'event_type' => 'mailbox_password_updated',
                'message' => 'Mailbox password updated for ' . $mailbox['email_address'],
            ]);
            $this->app->audit()->log($actorUserId, 'email.mailbox_password_updated', 'mailbox', $mailboxId, [
                'service_id' => $serviceId,
                'customer_id' => $customerId,
            ]);
            if (!$pdo->commit()) {
                throw new RuntimeException('Mailbox password change could not be confirmed.');
            }
        } catch (\Throwable $error) {
            self::rollbackEmailMutation($pdo);
            throw $error;
        }
    }

    public function updateMailboxStatus(int $customerId, int $serviceId, int $mailboxId, string $status, ?int $actorUserId): void
    {
        $pdo = $this->app->db()->pdo();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql', 'sqlite'], true) || $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new RuntimeException('Mailbox status changes require transactional storage.');
        }
        if ($driver === 'mysql') {
            $engines = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
                AND ENGINE = 'InnoDB' AND TABLE_NAME IN ('services','mailboxes','domains','service_events','audit_logs')");
            if ($engines === false || (int) $engines->fetchColumn() !== 5) {
                throw new RuntimeException('Mailbox status changes require transactional storage.');
            }
        }
        if ($pdo->inTransaction()) {
            throw new RuntimeException('Could not start a mailbox status change.');
        }
        // This non-authoritative hint must be read outside the transaction.
        // Otherwise it creates a snapshot before waiting on the current parent
        // row (a stale snapshot can reject the lock on native MariaDB).
        $ownerSql = "FROM services WHERE id=? AND customer_id=? AND service_type='email_service' LIMIT 1";
        $query = $pdo->prepare('SELECT parent_service_id ' . $ownerSql);
        $query->execute([$serviceId,$customerId]);
        $discovery = $query->fetch(PDO::FETCH_ASSOC);
        $query->closeCursor();
        if (!is_array($discovery)) {
            throw new RuntimeException('Service not found.');
        }
        if (!$pdo->beginTransaction()) {
            throw new RuntimeException('Could not start a mailbox status change.');
        }
        try {
            // SQLite needs a reserved write lock before reading the authority.
            if ($driver === 'sqlite') {
                $pdo->prepare('UPDATE services SET id=id WHERE id=? AND customer_id=?')->execute([$serviceId,$customerId]);
            }
            $lock = $driver === 'mysql' ? ' FOR UPDATE' : '';
            // Use the lifecycle's lock order, hosting before its email child.
            // Recheck the exact relationship against the locked email row.
            $parentId = CustomerSupportGrants::id($discovery['parent_service_id'] ?? null);
            $parent = null;
            if (($discovery['parent_service_id'] ?? null) !== null) {
                if ($parentId === null) {
                    throw new RuntimeException('Mailbox not found for this service.');
                }
                $query = $pdo->prepare("SELECT status,parent_hold_service_id,suspension_reason FROM services
                    WHERE id=? AND customer_id=? AND service_type='website_hosting' LIMIT 1" . $lock);
                $query->execute([$parentId,$customerId]);
                $parent = $query->fetch(PDO::FETCH_ASSOC);
                if (!is_array($parent)) {
                    throw new RuntimeException('Mailbox not found for this service.');
                }
            }
            $query = $pdo->prepare('SELECT status,parent_hold_service_id,parent_service_id,suspension_reason ' . $ownerSql . $lock);
            $query->execute([$serviceId,$customerId]);
            $service = $query->fetch(PDO::FETCH_ASSOC);
            if (!is_array($service) || ($service['parent_service_id'] ?? null) !== ($discovery['parent_service_id'] ?? null)) {
                throw new RuntimeException('The mailbox hosting relationship changed. Refresh and try again.');
            }
            $query = $pdo->prepare("SELECT m.status,m.service_hold,m.restore_after_service_hold,m.provisioned_at,m.mailbox_path,
                    m.local_part,m.email_address,m.last_error,d.domain_name
                FROM mailboxes m JOIN services e ON e.id=m.service_id
                JOIN domains d ON d.id=m.domain_id AND d.customer_id=e.customer_id
                    AND d.service_id=COALESCE(e.parent_service_id,e.id)
                WHERE m.id=? AND e.id=? AND e.customer_id=? LIMIT 1" . $lock);
            $query->execute([$mailboxId,$serviceId,$customerId]);
            $mailbox = $query->fetch(PDO::FETCH_ASSOC);
            if (!is_array($mailbox) || !is_string($mailbox['email_address'] ?? null)
                || !is_string($mailbox['local_part'] ?? null) || !is_string($mailbox['domain_name'] ?? null)
                || $mailbox['email_address'] !== $mailbox['local_part'] . '@' . $mailbox['domain_name']) {
                throw new RuntimeException('Mailbox not found for this service.');
            }
            if ($parent !== null && MailboxStatusPolicy::serviceBlocksActivation($parent)) {
                $service['status'] = 'suspended';
            }
            $mailboxPath = $mailbox['mailbox_path'] ?? '';
            (new MailboxStatusPolicy())->assertCustomerTransition(
                $service, $mailbox, $status, is_string($mailboxPath) && $mailboxPath !== '' && is_dir($mailboxPath)
            );
            $changed = $mailbox['status'] !== $status || (int)($mailbox['restore_after_service_hold'] ?? 0) !== 0
                || ($mailbox['last_error'] ?? null) !== null;
            if ($changed) {
                $save = $pdo->prepare("UPDATE mailboxes SET status=?, restore_after_service_hold=0, updated_at=NOW(),last_error=NULL
                    WHERE id=? AND service_id=?");
                $save->execute([$status,$mailboxId,$serviceId]);
                if ($save->rowCount() !== 1) {
                    throw new RuntimeException('Mailbox status was not confirmed.');
                }
                $pdo->prepare('INSERT INTO service_events (service_id,event_type,message,created_at) VALUES (?,?,?,NOW())')
                    ->execute([$serviceId,'mailbox_' . $status,'Mailbox ' . $status . ': ' . $mailbox['email_address']]);
                $this->app->audit()->log($actorUserId, 'email.mailbox_status_updated', 'mailbox', $mailboxId, [
                    'service_id' => $serviceId,
                    'status' => $status,
                ]);
            }
            if (!$pdo->commit()) {
                throw new RuntimeException('Mailbox status was not confirmed.');
            }
        } catch (\Throwable $error) {
            self::rollbackEmailMutation($pdo);
            throw $error;
        }
        // The primary database is the authority. Do not write metadata in a
        // transaction that could still roll back or expose a rejected status.
        if ($changed) {
            $this->persistMailboxState($mailboxId);
        }
    }

    /**
     * @param array<mixed> $input
     */
    public function updateAutoresponder(int $customerId, int $serviceId, int $mailboxId, array $input, ?int $actorUserId): void
    {
        $enabled = ($input['responder_enabled'] ?? null) === '1' ? 1 : 0;
        $subject = $input['responder_subject'] ?? null;
        $message = $input['responder_message'] ?? null;
        if (!is_string($subject) || !is_string($message)
            || !in_array($input['responder_enabled'] ?? null, [null, '1'], true)
            || preg_match('/\A[^\r\n]{0,255}\z/uD', $subject) !== 1
            || strlen($message) > 65535 || preg_match('//u', $message) !== 1) {
            throw new RuntimeException('Enter a valid reply subject and message.');
        }
        $subject = trim($subject) === '' ? null : trim($subject);
        $message = trim($message) === '' ? null : trim($message);
        if ($enabled === 1 && ($subject === null || $message === null)) {
            throw new RuntimeException('Autoresponder subject and message are required when autoresponder is enabled.');
        }

        $pdo = $this->app->db()->pdo();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql', 'sqlite'], true) || $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION
            || $pdo->inTransaction()) {
            throw new RuntimeException('Autoresponder settings require transactional storage.');
        }
        if ($driver === 'mysql') {
            $engines = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
                AND ENGINE='InnoDB' AND TABLE_NAME IN ('services','mailboxes','domains','service_events','audit_logs')");
            if ($engines === false || (int) $engines->fetchColumn() !== 5) {
                throw new RuntimeException('Autoresponder settings require transactional storage.');
            }
        }

        // Match the hosting-before-email lock order used for mailbox status.
        $scope = "SELECT parent_service_id FROM services WHERE id=? AND customer_id=? AND service_type='email_service'";
        $query = $pdo->prepare($scope);
        $query->execute([$serviceId,$customerId]);
        $before = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($before)) { throw new RuntimeException('Service not found.'); }
        if (!$pdo->beginTransaction()) { throw new RuntimeException('Autoresponder settings were not confirmed.'); }

        try {
            if ($driver === 'sqlite') {
                $pdo->prepare('UPDATE services SET id=id WHERE id=? AND customer_id=?')->execute([$serviceId,$customerId]);
            }
            $lock = $driver === 'mysql' ? ' FOR UPDATE' : '';
            $parentId = $before['parent_service_id'] ?? null;
            if ($parentId !== null) {
                $parent = $pdo->prepare("SELECT id FROM services WHERE id=? AND customer_id=? AND service_type='website_hosting'" . $lock);
                $parent->execute([$parentId,$customerId]);
                if ($parent->fetchColumn() === false) { throw new RuntimeException('Mailbox not found for this service.'); }
            }
            $query = $pdo->prepare($scope . $lock);
            $query->execute([$serviceId,$customerId]);
            $service = $query->fetch(PDO::FETCH_ASSOC);
            if (!is_array($service) || ($service['parent_service_id'] ?? null) !== $parentId) {
                throw new RuntimeException('Mailbox not found for this service.');
            }
            $query = $pdo->prepare("SELECT m.email_address,m.local_part,d.domain_name,m.responder_enabled,m.responder_subject,m.responder_message
                FROM mailboxes m JOIN services e ON e.id=m.service_id
                JOIN domains d ON d.id=m.domain_id AND d.customer_id=e.customer_id
                    AND d.service_id=COALESCE(e.parent_service_id,e.id)
                WHERE m.id=? AND e.id=? AND e.customer_id=?" . $lock);
            $query->execute([$mailboxId,$serviceId,$customerId]);
            $mailbox = $query->fetch(PDO::FETCH_ASSOC);
            $address = $mailbox['email_address'] ?? null;
            if (!is_array($mailbox) || !is_string($address) || !is_string($mailbox['local_part'] ?? null)
                || !is_string($mailbox['domain_name'] ?? null)
                || $address !== $mailbox['local_part'] . '@' . $mailbox['domain_name']) {
                throw new RuntimeException('Mailbox not found for this service.');
            }
            if ((int)$mailbox['responder_enabled'] !== $enabled || $mailbox['responder_subject'] !== $subject
                || $mailbox['responder_message'] !== $message) {
                $statement = $pdo->prepare('UPDATE mailboxes SET responder_enabled=?,responder_subject=?,responder_message=?,updated_at=NOW()
                    WHERE id=? AND service_id=?');
                $statement->execute([$enabled,$subject,$message,$mailboxId,$serviceId]);
                if ($statement->rowCount() !== 1) { throw new RuntimeException('Autoresponder settings were not confirmed.'); }
                $pdo->prepare('INSERT INTO service_events (service_id,event_type,message,created_at) VALUES (?,?,?,NOW())')
                    ->execute([$serviceId,'mailbox_responder_updated','Autoresponder updated for ' . $address]);
                $this->app->audit()->log($actorUserId, 'email.mailbox_responder_updated', 'mailbox', $mailboxId, [
                    'service_id' => $serviceId,
                    'enabled' => $enabled === 1,
                ]);
            }
            if (!$pdo->commit()) { throw new RuntimeException('Autoresponder settings were not confirmed. Review the saved settings before saving again.'); }
        } catch (\Throwable $error) {
            self::rollbackEmailMutation($pdo);
            throw $error;
        }

        // Publish the saved DB state only after commit. A repeated identical
        // save can refresh metadata without recording a duplicate decision.
        try {
            $this->persistMailboxState($mailboxId);
        } catch (\Throwable) {
            throw new RuntimeException('Settings are saved, but mailbox syncing could not be confirmed. Review the saved settings before saving again.');
        }
    }

    /**
     * @param array<mixed> $input
     */
    public function createForwarder(int $customerId, int $serviceId, array $input, ?int $actorUserId): int
    {
        $service = $this->serviceContext($customerId, $serviceId);
        $domain = $this->selectedDomain($service, $input['domain_id'] ?? null);
        $sourceLocalPart = $this->requireEmailName($input['source_local_part'] ?? '', 'Forwarder mailbox name is required.');
        $destination = is_string($input['destination_address'] ?? null) ? strtolower(trim($input['destination_address'])) : '';

        if ($service['status'] !== 'active') {
            throw new RuntimeException('Wait until the service is active before creating forwarders.');
        }

        if (!filter_var($destination, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Enter a valid destination email address.');
        }

        $sourceAddress = $this->requireEmailAddress($sourceLocalPart, $domain['domain_name']);

        $exists = $this->app->db()->pdo()->prepare(
            'SELECT id FROM mail_forwarders WHERE source_address = :source_address LIMIT 1'
        );
        $exists->execute(['source_address' => $sourceAddress]);

        if ($exists->fetchColumn()) {
            throw new RuntimeException('That forwarder already exists.');
        }

        $pdo = $this->app->db()->pdo();
        if ((int) ($service['parent_service_id'] ?? 0) > 0) {
            try {
                $forwarderId = WebsiteForwarderDestination::insert($pdo, $customerId, $serviceId, (int) $domain['id'],
                    $sourceAddress, $destination);
            } catch (\PDOException $error) {
                throw new RuntimeException('The forwarder was not confirmed. Review saved forwarders before trying again.', 0, $error);
            }
        } else {
            $insert = $this->app->db()->pdo()->prepare(
                'INSERT INTO mail_forwarders
                    (service_id, domain_id, source_address, destination_address, status, created_at, updated_at)
                 VALUES
                    (:service_id, :domain_id, :source_address, :destination_address, :status, NOW(), NOW())'
            );
            $insert->execute([
                'service_id' => $serviceId,
                'domain_id' => $domain['id'],
                'source_address' => $sourceAddress,
                'destination_address' => $destination,
                'status' => 'active',
            ]);

            $forwarderId = (int) $this->app->db()->pdo()->lastInsertId();
        }

        $this->app->dns()->provisionMailRecordsForDomain(
            $customerId,
            $this->domainAuthorityServiceId($service),
            (int) $domain['id'],
            (string) $domain['domain_name']
        );

        $event = $this->app->db()->pdo()->prepare(
            'INSERT INTO service_events (service_id, event_type, message, created_at)
             VALUES (:service_id, :event_type, :message, NOW())'
        );
            $event->execute([
                'service_id' => $serviceId,
                'event_type' => 'mail_forwarder_created',
                'message' => 'Forwarder created: ' . $sourceAddress . ' -> ' . $destination,
            ]);

        $this->app->notifications()->notifyService(
            $serviceId,
            'email.forwarder_created',
            'Forwarder created',
            'Forwarder created from ' . $sourceAddress . ' to ' . $destination . '.',
            [
                'source_address' => $sourceAddress,
                'destination_address' => $destination,
            ]
        );

        $this->app->audit()->log($actorUserId, 'email.forwarder_created', 'mail_forwarder', $forwarderId, [
            'service_id' => $serviceId,
            'source_address' => $sourceAddress,
            'destination_address' => $destination,
        ]);

        return $forwarderId;
    }

    public function setForwarderPaused(int $customerId, int $serviceId, int $forwarderId, bool $paused, int $actorUserId): void
    {
        if (min($customerId, $serviceId, $forwarderId, $actorUserId) < 1) {
            throw new \DomainException('Forwarder unavailable.');
        }
        $pdo = $this->app->db()->pdo();
        $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        if ($mysql) {
            $engines = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
                AND ENGINE = 'InnoDB' AND TABLE_NAME IN ('services','domains','mail_forwarders','audit_logs')");
            if ($engines === false || (int) $engines->fetchColumn() !== 4) {
                throw new RuntimeException('Forwarder changes require transactional storage.');
            }
        }
        if ($pdo->inTransaction() || !$pdo->beginTransaction()) {
            throw new RuntimeException('Could not start a forwarder status change.');
        }
        try {
            $identity = ['customer'=>$customerId, 'service'=>$serviceId, 'forwarder'=>$forwarderId];
            $current = $pdo->prepare("SELECT f.status, f.source_address, d.domain_name, d.service_id AS domain_service, d.customer_id AS domain_customer,
                d.status AS domain_status, s.id AS service_id, s.status AS service_status, s.parent_service_id,
                s.parent_hold_service_id AS service_hold, s.suspension_reason AS service_suspension_reason,
                p.customer_id AS parent_customer, p.service_type AS parent_type, p.status AS parent_status,
                p.parent_hold_service_id AS parent_hold, p.suspension_reason AS parent_suspension_reason
                FROM mail_forwarders f INNER JOIN services s ON s.id=f.service_id
                INNER JOIN domains d ON d.id=f.domain_id
                LEFT JOIN services p ON p.id=s.parent_service_id
                WHERE f.id=:forwarder AND s.id=:service AND s.customer_id=:customer AND s.service_type='email_service'"
                . ($mysql ? ' FOR UPDATE' : ''));
            $current->execute($identity);
            $row = $current->fetch(PDO::FETCH_ASSOC);
            if ($row === false) {
                throw new \DomainException('Forwarder unavailable.');
            }
            $previous = $paused ? 'active' : 'paused';
            if ($row['status'] !== $previous) {
                throw new \DomainException('The forwarder status changed. Review it before trying again.');
            }
            if (!$paused) {
                $parent = (int)($row['parent_service_id'] ?? 0);
                $expectedDomainService = $parent > 0 ? $parent : $serviceId;
                if ($row['service_status'] !== 'active' || $row['service_hold'] !== null || trim((string) ($row['service_suspension_reason'] ?? '')) !== ''
                    || !in_array($row['domain_status'], ['dns_ready', 'ssl_active', 'active'], true)
                    || (int)$row['domain_service'] !== $expectedDomainService || (int)$row['domain_customer'] !== $customerId
                    || ($parent > 0 && ((int)$row['parent_customer'] !== $customerId || $row['parent_type'] !== 'website_hosting'
                        || $row['parent_status'] !== 'active' || $row['parent_hold'] !== null
                        || trim((string) ($row['parent_suspension_reason'] ?? '')) !== ''))
                    || !str_ends_with((string)$row['source_address'], '@' . (string)$row['domain_name'])) {
                    throw new \DomainException('Clear any service hold and confirm the domain is ready before resuming this forwarder.');
                }
            }
            $next = $paused ? 'paused' : 'active';
            $save = $pdo->prepare('UPDATE mail_forwarders SET status=:next, updated_at=NOW()
                WHERE id=:forwarder AND service_id=:service AND status=:previous');
            $save->execute(['forwarder'=>$forwarderId, 'service'=>$serviceId, 'previous'=>$previous, 'next'=>$next]);
            if ($save->rowCount() !== 1) {
                throw new \DomainException('The forwarder status changed. Review it before trying again.');
            }
            $this->app->audit()->log($actorUserId, $paused ? 'email.forwarder_paused' : 'email.forwarder_resumed',
                'mail_forwarder', $forwarderId, ['service_id'=>$serviceId]);
            $pdo->commit();
        } catch (\Throwable $error) {
            self::rollbackEmailMutation($pdo);
            throw $error;
        }
    }

    public function changeForwarderDestination(int $customerId, int $serviceId, int $forwarderId, string $previous, string $destination, int $actorUserId): void
    {
        $destination = strtolower(trim($destination));
        if (min($customerId, $serviceId, $forwarderId, $actorUserId) < 1 || strlen($previous) > 254
            || strlen($destination) > 254 || filter_var($destination, FILTER_VALIDATE_EMAIL) === false) {
            throw new \DomainException('Choose a valid destination inbox on this email service.');
        }
        $pdo = $this->app->db()->pdo();
        $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        if ($mysql) {
            $engines = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
                AND ENGINE = 'InnoDB' AND TABLE_NAME IN ('services','domains','mail_forwarders','mailboxes','audit_logs')");
            if ($engines === false || (int) $engines->fetchColumn() !== 5) {
                throw new RuntimeException('Forwarder changes require transactional storage.');
            }
        }
        if ($pdo->inTransaction() || !$pdo->beginTransaction()) {
            throw new RuntimeException('Could not start a forwarder destination change.');
        }
        try {
            $lock = $mysql ? ' FOR UPDATE' : '';
            $forwarder = $pdo->prepare("SELECT f.source_address, f.destination_address, sd.domain_name, h.id AS website_service
                FROM mail_forwarders f
                JOIN services e ON e.id=f.service_id
                JOIN services h ON h.id=e.parent_service_id AND h.customer_id=e.customer_id
                JOIN domains sd ON sd.id=f.domain_id AND sd.service_id=h.id AND sd.customer_id=h.customer_id
                WHERE f.id=:forwarder AND e.id=:service AND e.customer_id=:customer
                AND f.status IN ('active','paused')
                AND e.service_type='email_service' AND e.status='active' AND e.parent_hold_service_id IS NULL
                AND h.service_type='website_hosting' AND h.status='active' AND h.parent_hold_service_id IS NULL
                AND TRIM(COALESCE(e.suspension_reason,''))='' AND TRIM(COALESCE(h.suspension_reason,''))=''
                AND sd.status IN ('dns_ready','ssl_active','active')" . $lock);
            $forwarder->execute(['forwarder'=>$forwarderId, 'service'=>$serviceId, 'customer'=>$customerId]);
            $row = $forwarder->fetch(PDO::FETCH_ASSOC);
            if ($row === false || !str_ends_with((string)$row['source_address'], '@' . (string)$row['domain_name'])) {
                throw new \DomainException('Forwarder unavailable. Check that its service and domain are active and that no delivery hold is in place.');
            }
            if ($row['destination_address'] !== $previous) {
                throw new \DomainException('The saved destination changed. Review it before trying again.');
            }
            if ($destination === strtolower((string)$row['source_address'])) {
                throw new \DomainException('Choose a different destination from the forwarding address.');
            }
            $mailbox = $pdo->prepare("SELECT m.id, m.email_address, m.local_part, d.domain_name FROM mailboxes m
                JOIN domains d ON d.id=m.domain_id AND d.service_id=:website AND d.customer_id=:customer
                WHERE m.service_id=:service AND m.email_address=:destination
                AND m.status='active' AND m.service_hold=0 AND m.provisioned_at IS NOT NULL
                AND m.mailbox_path IS NOT NULL AND m.mailbox_path<>'' AND m.quota_mb>0
                AND d.status IN ('dns_ready','ssl_active','active') LIMIT 2" . $lock);
            $mailbox->execute(['website'=>(int)$row['website_service'], 'customer'=>$customerId,
                'service'=>$serviceId, 'destination'=>$destination]);
            $target = $mailbox->fetch(PDO::FETCH_ASSOC);
            if ($target === false || $mailbox->fetch(PDO::FETCH_ASSOC) !== false || ($target['email_address'] ?? null) !== $destination
                || !is_string($target['local_part'] ?? null) || !is_string($target['domain_name'] ?? null)
                || $target['local_part'] . '@' . $target['domain_name'] !== $destination) {
                throw new \DomainException('Choose an active inbox on this email service.');
            }
            if ($destination !== $previous) {
                $save = $pdo->prepare("UPDATE mail_forwarders SET destination_address=:destination, updated_at=NOW()
                    WHERE id=:forwarder AND service_id=:service AND destination_address=:previous AND status IN ('active','paused')");
                $save->execute(['destination'=>$destination, 'forwarder'=>$forwarderId, 'service'=>$serviceId, 'previous'=>$previous]);
                if ($save->rowCount() !== 1) {
                    throw new \DomainException('The saved destination changed. Review it before trying again.');
                }
                $this->app->audit()->log($actorUserId, 'email.forwarder_destination_changed', 'mail_forwarder',
                    $forwarderId, ['service_id'=>$serviceId, 'mailbox_id'=>(int)$target['id']]);
            }
            $pdo->commit();
        } catch (\Throwable $error) {
            self::rollbackEmailMutation($pdo);
            throw $error;
        }
    }

    private static function rollbackEmailMutation(PDO $pdo): void
    {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }

    /**
     * @param array<mixed> $job
     * @psalm-api Called by the queue worker entry point outside the application scan.
     */
    public function handleMailboxProvision(array $job): void
    {
        $mailboxId = (int) (($job['payload']['mailbox_id'] ?? 0));

        if ($mailboxId < 1) {
            throw new RuntimeException('Mailbox provisioning job is missing a valid mailbox_id.');
        }

        $mailbox = $this->mailboxDetail($mailboxId);

        if (!$mailbox) {
            throw new RuntimeException('Mailbox not found for provisioning.');
        }

        // Only initial setup may activate an inbox. A delivered retry cannot
        // undo a later manual pause, service hold, or storage reconciliation.
        if ($mailbox['provisioned_at'] !== null || !in_array($mailbox['status'], ['queued', 'failed'], true)) {
            return;
        }

        $pdo = $this->app->db()->pdo();
        if ($pdo->inTransaction()) {
            throw new RuntimeException('Mailbox provisioning requires its own transaction.');
        }
        $serviceId = (int) $mailbox['service_id'];
        $eligible = "id = :id AND service_id = :service_id AND provisioned_at IS NULL AND status IN ('queued', 'failed')";
        if (!$pdo->beginTransaction()) {
            throw new RuntimeException('Mailbox provisioning transaction could not begin.');
        }
        try {
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $service = $pdo->prepare('SELECT id FROM services WHERE id = :id' . $lock);
            $service->execute(['id' => $serviceId]);
            if ($service->fetchColumn() === false) {
                throw new RuntimeException('Email service is no longer available for provisioning.');
            }

            $mailboxPath = $this->provisioningPath($serviceId, $mailbox);
            $maildir = $mailboxPath . '/Maildir';
            $update = $pdo->prepare(
                'UPDATE mailboxes
                 SET mailbox_path = :mailbox_path,
                     status = CASE WHEN service_hold = 1 THEN \'suspended\' ELSE \'active\' END,
                     restore_after_service_hold = CASE WHEN service_hold = 1 THEN 1 ELSE 0 END,
                     provisioned_at = NOW(),
                     last_error = NULL,
                     updated_at = NOW()
                 WHERE ' . $eligible
            );
            $update->execute([
                'mailbox_path' => $mailboxPath,
                'id' => $mailboxId,
                'service_id' => $serviceId,
            ]);

            if ($update->rowCount() !== 1) {
                self::commitMailboxProvisioning($pdo);
                return;
            }

            foreach ([$maildir . '/cur', $maildir . '/new', $maildir . '/tmp'] as $path) {
                if (!is_dir($path) && !mkdir($path, 0775, true) && !is_dir($path)) {
                    throw new RuntimeException('Failed to create mailbox directory structure.');
                }
            }

            $event = $this->app->db()->pdo()->prepare(
                'INSERT INTO service_events (service_id, event_type, message, created_at)
                 VALUES (:service_id, :event_type, :message, NOW())'
            );
            $event->execute([
                'service_id' => $mailbox['service_id'],
                'event_type' => 'mailbox_provisioned',
                'message' => 'Mailbox provisioned: ' . $mailbox['email_address'],
            ]);

            $this->app->notifications()->notifyService(
                (int) $mailbox['service_id'],
                'email.mailbox_provisioned',
                'Mailbox ready',
                'Mailbox provisioning completed for ' . $mailbox['email_address'] . '.',
                ['email_address' => $mailbox['email_address']]
            );

            $this->app->audit()->log(null, 'email.mailbox_provisioned', 'mailbox', $mailboxId, [
                'service_id' => $mailbox['service_id'],
            ]);
            $this->persistMailboxState($mailboxId);
            self::commitMailboxProvisioning($pdo);
        } catch (\Throwable $throwable) {
            self::rollbackMailboxProvisioning($pdo, $throwable);
            $failed = $pdo->prepare(
                'UPDATE mailboxes
                 SET status = :status, last_error = :last_error, updated_at = NOW()
                 WHERE ' . $eligible
            );
            $failed->execute([
                'status' => 'failed',
                'last_error' => MailboxFailureCopy::SETUP,
                'id' => $mailboxId,
                'service_id' => $serviceId,
            ]);
            if ($failed->rowCount() !== 1) {
                throw $throwable;
            }

            $event = $this->app->db()->pdo()->prepare(
                'INSERT INTO service_events (service_id, event_type, message, created_at)
                 VALUES (:service_id, :event_type, :message, NOW())'
            );
            $event->execute([
                'service_id' => $mailbox['service_id'],
                'event_type' => 'mailbox_failed',
                'message' => MailboxFailureCopy::SETUP,
            ]);

            $this->app->notifications()->notifyService(
                (int) $mailbox['service_id'],
                'email.mailbox_failed',
                'Mailbox setup failed',
                'Mailbox provisioning failed for ' . $mailbox['email_address'] . '.',
                [
                    'email_address' => $mailbox['email_address'],
                    'mailbox_id' => $mailboxId,
                ]
            );

            throw $throwable;
        }
    }

    /**
     * Combine the installation's absolute local root with an exact, validated mailbox identity.
     *
     * @param array<mixed> $mailbox
     * @psalm-taint-escape file
     */
    private function provisioningPath(int $serviceId, array $mailbox): string
    {
        $root = rtrim((string) $this->app->config('paths.mail'), '/');
        $local = $mailbox['local_part'] ?? null;
        $domain = $mailbox['domain_name'] ?? null;
        $address = is_string($local) ? BusinessEmailAddress::localAddress($local, $domain) : null;
        if ($serviceId < 1 || $address === null || $address !== ($mailbox['email_address'] ?? null)
            || !is_string($domain) || !is_string($local) || !str_starts_with($root, '/')
            || preg_match('~(?:^|/)\.\.?(/|$)|[\x00-\x1F\x7F\\\\]~', $root) !== 0) {
            throw new RuntimeException('Mailbox storage requires a valid saved address and local directory.');
        }

        return $root . '/service-' . $serviceId . '/domains/' . $domain . '/mailboxes/' . $local;
    }

    private static function commitMailboxProvisioning(PDO $pdo): void
    {
        if (!$pdo->commit()) {
            throw new RuntimeException('Mailbox provisioning commit could not be confirmed.');
        }
    }

    private static function rollbackMailboxProvisioning(PDO $pdo, \Throwable $error): void
    {
        if ($pdo->inTransaction() && !$pdo->rollBack()) {
            throw new RuntimeException('Mailbox provisioning rollback could not be confirmed.', 0, $error);
        }
    }

    public function applyServiceHold(int $serviceId, bool $held): void
    {
        // Set provenance before changing status. On release, consume it before
        // clearing the flags: MariaDB evaluates single-table assignments in order.
        $statement = $this->app->db()->pdo()->prepare(
            $held
                ? 'UPDATE mailboxes
                   SET restore_after_service_hold = CASE
                           WHEN service_hold = 1 THEN restore_after_service_hold
                           WHEN status = \'active\' THEN 1 ELSE 0 END,
                       status = CASE WHEN status = \'active\' THEN \'suspended\' ELSE status END,
                       service_hold = 1,
                       updated_at = NOW()
                   WHERE service_id = :service_id AND status != \'failed\''
                : 'UPDATE mailboxes
                   SET status = CASE WHEN service_hold = 1 AND restore_after_service_hold = 1
                                        AND status = \'suspended\' THEN \'active\' ELSE status END,
                       restore_after_service_hold = 0,
                       service_hold = 0,
                       updated_at = NOW()
                   WHERE service_id = :service_id AND service_hold = 1'
        );
        $statement->execute(['service_id' => $serviceId]);

        $mailboxIds = $this->app->db()->pdo()->prepare(
            'SELECT id FROM mailboxes WHERE service_id = :service_id'
        );
        $mailboxIds->execute(['service_id' => $serviceId]);

        foreach ($mailboxIds->fetchAll(PDO::FETCH_COLUMN) as $mailboxId) {
            $this->persistMailboxState((int) $mailboxId);
        }
    }

    /**
     * @return array<mixed>
     */
    public function connectionSettings(): array
    {
        $settings = [
            'hostname' => (string) $this->app->config('mail.host'),
            'imap_port' => (int) $this->app->config('mail.imap_port', 993),
            'pop_port' => (int) $this->app->config('mail.pop_port', 995),
            'smtp_port' => (int) $this->app->config('mail.smtp_port', 465),
            'security' => (string) $this->app->config('mail.security', 'SSL/TLS'),
            'imap_security' => $this->app->config('mail.imap_security'),
            'smtp_security' => $this->app->config('mail.smtp_security'),
            'pop_enabled' => $this->app->config('mail.pop_enabled', true) === true,
        ];
        $settings['connection_lines'] = MailAppSetupNote::connectionLines($settings);
        $settings['setup_note'] = MailAppSetupNote::text($settings);
        return $settings;
    }

    public function queueMailboxReconciliationSweep(?int $actorUserId): int
    {
        return $this->app->queue()->dispatch('email.mailbox_reconcile_sweep', [], $actorUserId);
    }

    /**
     * @param array<mixed> $job
     */
    public function handleMailboxReconciliationSweep(array $job): void
    {
        $statement = $this->app->db()->query(self::RECONCILABLE_MAILBOXES
            . ' WHERE (s.parent_service_id IS NULL OR h.id IS NOT NULL) ORDER BY m.id ASC');
        $mailboxes = $statement->fetchAll(PDO::FETCH_ASSOC);
        $policy = new MailboxReconciliationPolicy();

        foreach ($mailboxes as $mailbox) {
            $saved = $mailbox['mailbox_path'] ?? null;
            if ($saved !== null && (!is_string($saved) || !$this->reconcilableMailboxPath($mailbox, $saved))) {
                // A legacy or mismatched location is not evidence of missing storage.
                // Do not clear an existing warning or write metadata into it.
                continue;
            }
            $pathExists = is_string($saved) && is_dir($saved);
            $metadataExists = false;
            if ($pathExists) {
                $entry = @lstat($saved . '/mailbox.json');
                if ($entry !== false && (($entry['mode'] & 0170000) !== 0100000 || $entry['nlink'] !== 1)) {
                    continue; // Leave unknown metadata alone; this sweep is not a repair override.
                }
                $metadataExists = $entry !== false;
            }
            $decision = $policy->classify($mailbox, $pathExists, $metadataExists);

            if ($decision['should_fail']) {
                $this->markMailboxDrifted((int) $mailbox['id'], (int) $mailbox['service_id'], (string) $mailbox['email_address'], (string) $decision['message']);
                continue;
            }

            if ($pathExists) {
                $this->clearMailboxDrift((int) $mailbox['id']);
            }

            if ($decision['should_rewrite_metadata'] || $pathExists) {
                $this->persistMailboxState((int) $mailbox['id'], $saved);
            }
        }
    }

    /** @param array<mixed> $mailbox */
    private function reconcilableMailboxPath(array $mailbox, string $saved): bool
    {
        if ($saved === '') {
            return true; // The existing missing-storage policy handles empty paths.
        }
        try {
            $expected = $this->provisioningPath((int) $mailbox['service_id'], $mailbox);
        } catch (RuntimeException) {
            return false;
        }
        if ($saved !== $expected) {
            return false;
        }
        clearstatcache(true, $expected);
        $real = realpath($expected);
        return $real === $expected || ($real === false && @lstat($expected) === false);
    }

    /**
     * @return array<mixed>
     */
    private function serviceContext(int $customerId, int $serviceId): array
    {
        $service = $this->app->services()->forCustomer($customerId, $serviceId);

        if (!$service) {
            throw new RuntimeException('Service not found.');
        }

        if (($service['service_type'] ?? null) !== 'email_service') {
            throw new RuntimeException('Business email is managed through email add-on services.');
        }

        return $service;
    }

    /**
     * @param array<mixed> $service
     * @return array<mixed>
     */
    private function selectedDomain(array $service, mixed $requested): array
    {
        $domainId = CustomerSupportGrants::id($requested);
        if ($domainId === null && $requested !== null && $requested !== '' && $requested !== 0 && $requested !== '0') {
            throw new RuntimeException('Choose a valid website domain for this email address.');
        }
        $selected = null;
        $domains = $this->effectiveDomains($service);

        foreach ($domains as $domain) {
            if (!is_array($domain)) { continue; }
            if ($domainId !== null && CustomerSupportGrants::id($domain['id'] ?? null) === $domainId) {
                return $domain;
            }
            if ($domainId === null && in_array($domain['is_primary'] ?? null, [1, '1', true], true)) {
                if ($selected !== null) {
                    throw new RuntimeException('More than one domain is marked primary. Choose the exact domain for this email address.');
                }
                $selected = $domain;
            }
        }
        if (!$selected) {
            throw new RuntimeException('Attach a primary domain before setting up business email.');
        }

        return $selected;
    }

    /**
     * @param array<mixed> $service
     * @return array<mixed>
     */
    private function effectiveDomains(array $service): array
    {
        $authorityServiceId = $this->domainAuthorityServiceId($service);

        if ($authorityServiceId === (int) $service['id']) {
            return $service['domains'];
        }

        $parentService = $this->app->services()->forCustomer((int) $service['customer_id'], $authorityServiceId);

        if (!$parentService) {
            throw new RuntimeException('The parent hosting service could not be found for this email add-on.');
        }

        return $parentService['domains'];
    }

    /**
     * @param array<mixed> $service
     */
    private function domainAuthorityServiceId(array $service): int
    {
        return (new ServiceHierarchyPolicy())->domainAuthorityServiceId($service);
    }

    private function requireEmailName(mixed $input, string $required): string
    {
        if (is_string($input) && trim($input, ' ') === '') {
            throw new RuntimeException($required);
        }

        return BusinessEmailAddress::localPart($input) ?? throw new RuntimeException(BusinessEmailAddress::INVALID_NAME);
    }

    private function requireEmailAddress(string $localPart, mixed $domain): string
    {
        return BusinessEmailAddress::localAddress($localPart, $domain)
            ?? throw new RuntimeException('Choose a valid website domain for this email address.');
    }

    /**
     * @return array<mixed>
     */
    private function mailboxDetail(int $mailboxId): ?array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT m.*, d.domain_name
             FROM mailboxes m
             INNER JOIN domains d ON d.id = m.domain_id
             WHERE m.id = :id
             LIMIT 1'
        );
        $statement->execute(['id' => $mailboxId]);

        $mailbox = $statement->fetch(PDO::FETCH_ASSOC);

        return $mailbox ?: null;
    }

    private function persistMailboxState(int $mailboxId, ?string $recheckedPath = null): void
    {
        if ($recheckedPath === null) {
            $mailbox = $this->mailboxDetail($mailboxId);
        } else {
            $query = $this->app->db()->pdo()->prepare(self::RECONCILABLE_MAILBOXES
                . ' WHERE (s.parent_service_id IS NULL OR h.id IS NOT NULL) AND m.id=?');
            $query->execute([$mailboxId]);
            $row = $query->fetch(PDO::FETCH_ASSOC);
            $mailbox = $row === false ? null : $row;
        }

        if ($mailbox === null || empty($mailbox['mailbox_path'])
            || ($recheckedPath !== null && ($mailbox['mailbox_path'] !== $recheckedPath
                || !$this->reconcilableMailboxPath($mailbox, $recheckedPath)))) {
            return;
        }

        $mailboxPath = rtrim((string) $mailbox['mailbox_path'], '/\\');

        if (!is_dir($mailboxPath)) {
            return;
        }

        $metadata = [
            'email_address' => $mailbox['email_address'],
            'display_name' => $mailbox['display_name'],
            'quota_mb' => (int) $mailbox['quota_mb'],
            'status' => $mailbox['status'],
            'responder_enabled' => (int) $mailbox['responder_enabled'] === 1,
            'responder_subject' => $mailbox['responder_subject'],
            'responder_message' => $mailbox['responder_message'],
            'provisioned_at' => $mailbox['provisioned_at'],
        ];

        SavedMailboxMetadata::publish((string) $this->app->config('paths.mail'), $mailboxPath, $metadata);
    }

    private function markMailboxDrifted(int $mailboxId, int $serviceId, string $emailAddress, string $message): void
    {
        $update = $this->app->db()->pdo()->prepare(
            'UPDATE mailboxes
             SET status = :status, last_error = :last_error, updated_at = NOW()
             WHERE id = :id'
        );
        $update->execute([
            'status' => 'failed',
            'last_error' => $message,
            'id' => $mailboxId,
        ]);

        $event = $this->app->db()->pdo()->prepare(
            'INSERT INTO service_events (service_id, event_type, message, created_at)
             VALUES (:service_id, :event_type, :message, NOW())'
        );
        $event->execute([
            'service_id' => $serviceId,
            'event_type' => 'mailbox_reconciled_failed',
            'message' => 'Mailbox reconciliation detected drift for ' . $emailAddress . ': ' . $message,
        ]);

        $this->app->notifications()->notifyService(
            $serviceId,
            'email.mailbox_reconciliation_failed',
            'Mailbox reconciliation detected drift',
            'Mailbox storage drift was detected for ' . $emailAddress . '.',
            [
                'email_address' => $emailAddress,
                'error' => $message,
            ]
        );

        $this->app->audit()->log(null, 'email.mailbox_reconciled_failed', 'mailbox', $mailboxId, [
            'service_id' => $serviceId,
            'email_address' => $emailAddress,
            'error' => $message,
        ]);
    }

    private function clearMailboxDrift(int $mailboxId): void
    {
        $update = $this->app->db()->pdo()->prepare(
            'UPDATE mailboxes
             SET last_error = NULL, updated_at = NOW()
             WHERE id = :id AND last_error IS NOT NULL'
        );
        $update->execute(['id' => $mailboxId]);
    }
}
