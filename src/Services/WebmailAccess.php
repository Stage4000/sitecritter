<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;

/** Operator binding and current mailbox authority are both required. */
final readonly class WebmailAccess
{
    private function __construct(
        public int $actor,
        public int $customer,
        public int $service,
        public int $mailbox,
        public int $generation,
        public string $address,
        public string $host,
    ) {}

    private static function host(Application $app, int $service): ?string
    {
        $host = $app->config('mail.webmail_imaps_host');
        $url = $app->config('url');
        if (!is_string($url) || !str_starts_with($url, 'https://')
            || !is_string($host) || !SiteConnectionAddress::hostname($host)
            || $host !== $app->config('mail.host')
            || $service !== CustomerSupportGrants::id($app->config('mail.webmail_service_id'))) {
            return null;
        }
        return $host;
    }

    /**
     * @psalm-api Mailbox directory affordance.
     * @param array<mixed> $service
     * @param array<mixed> $mailbox
     */
    public static function offers(Application $app, array $service, array $mailbox): bool
    {
        $id = CustomerSupportGrants::id($service['id'] ?? null);
        return $id !== null && self::host($app, $id) !== null && PlatformSuperAdmin::isDirectSession()
            && !$app->auth()->inCustomerSupport() && ($app->auth()->user()['roles'] ?? null) === ['customer']
            && ($service['service_type'] ?? null) === 'email_service'
            && !MailboxStatusPolicy::serviceBlocksActivation($service)
            && ($mailbox['status'] ?? null) === 'active' && !empty($mailbox['provisioned_at'])
            && !EmailDirectorySearch::savedServiceHold($mailbox);
    }

    /** Resolve from the primary every time, including after the IMAP operation. */
    public static function current(Application $app, int $service, int $mailbox): ?self
    {
        $host = self::host($app, $service);
        if ($host === null || !PlatformSuperAdmin::isDirectSession() || $app->auth()->inCustomerSupport()) {
            return null;
        }
        $user = $app->auth()->refreshRealUser();
        if ($user === null || ($user['roles'] ?? null) !== ['customer'] || isset($user['support_mode'])
            || (isset($user['is_active']) && !$user['is_active'])
            || ($customer = CustomerSupportGrants::id($user['customer_id'] ?? null)) === null
            || ($actor = CustomerSupportGrants::id($user['id'] ?? null)) === null) {
            return null;
        }
        $pdo = $app->db()->pdo();
        $query = $pdo->prepare('SELECT m.email_address, m.native_session_generation
            FROM mailboxes m JOIN services s ON s.id=m.service_id
            WHERE s.id=? AND s.customer_id=? AND m.id=?');
        $query->execute([$service, $customer, $mailbox]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || !is_string($row['email_address'] ?? null)
            || ($generation = CustomerSupportGrants::id($row['native_session_generation'] ?? null)) === null) {
            return null;
        }
        $target = (new NativeMailboxDeliveryLookup($pdo))->recipient($row['email_address']);
        if ($target === null || $target['mailboxId'] !== $mailbox || $target['customerId'] !== $customer
            || $target['serviceId'] !== $service || $target['recipient'] !== $row['email_address']) {
            return null;
        }
        return new self($actor, $customer, $service, $mailbox, $generation, $target['recipient'], $host);
    }

    public function authenticates(Application $app, #[\SensitiveParameter] string $password): bool
    {
        $session = (new NativeMailboxDeliveryLookup($app->db()->pdo()))->authenticatedSession(
            $this->address, $password, $this->customer, $this->service, true
        );
        return ($session['sessionGenerationTag'] ?? null) === 'scmail-' . $this->mailbox . '-' . $this->generation;
    }
}
