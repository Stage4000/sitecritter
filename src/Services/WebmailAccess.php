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
     * Only the bound service may offer an inbox. Read a small window of IDs,
     * then resolve addresses from the same authority as mailbox settings.
     * A missing optional read must never block the service dashboard.
     *
     * @param list<array<string,mixed>> $services
     * @return array<int,array<int,string>> service ID to mailbox IDs and addresses
     */
    public static function dashboard(Application $app, array $services, string $search): array
    {
        $id = CustomerSupportGrants::id($app->config('mail.webmail_service_id'));
        if ($id === null) {
            return [];
        }

        foreach ($services as $service) {
            if (CustomerSupportGrants::id($service['id'] ?? null) !== $id
                || CustomerSupportGrants::id($service['email_accounts'] ?? null) === null
                || !DashboardServiceSearch::matches($service, $search)) {
                continue;
            }
            $customer = self::directoryCustomer($app, $service);
            if ($customer === null || $customer !== CustomerSupportGrants::id($service['customer_id'] ?? null)) {
                return [];
            }

            try {
                $pdo = $app->db()->pdo();
                $query = $pdo->prepare(
                    "SELECT m.id FROM mailboxes m JOIN services s ON s.id=m.service_id
                     WHERE s.customer_id=? AND s.id=? AND m.status='active' AND m.service_hold=0
                       AND m.provisioned_at IS NOT NULL
                     ORDER BY m.id DESC LIMIT 12"
                );
                if (!$query->execute([$customer, $id])) {
                    return [];
                }
                $ids = [];
                foreach ($query->fetchAll(PDO::FETCH_COLUMN) as $value) {
                    $key = CustomerSupportGrants::id($value);
                    if ($key !== null) {
                        $ids[] = $key;
                    }
                }
                $eligible = (new NativeMailboxDeliveryLookup($pdo))->directoryRecipients($customer, $id, $ids);
                $shortcuts = [];
                foreach ($ids as $key) {
                    if (isset($eligible[$key])) {
                        $shortcuts[$key] = $eligible[$key];
                        if (count($shortcuts) === 3) {
                            break;
                        }
                    }
                }
                return $shortcuts === [] ? [] : [$id => $shortcuts];
            } catch (\Throwable) {
                return [];
            }
        }
        return [];
    }

    /** @param array<mixed> $service */
    private static function directoryCustomer(Application $app, array $service): ?int
    {
        $id = CustomerSupportGrants::id($service['id'] ?? null);
        if ($id === null || self::host($app, $id) === null || !PlatformSuperAdmin::isDirectSession()
            || $app->auth()->inCustomerSupport() || ($service['service_type'] ?? null) !== 'email_service'
            || MailboxStatusPolicy::serviceBlocksActivation($service)) {
            return null;
        }
        $user = $app->auth()->user();
        if (($user['roles'] ?? null) !== ['customer'] || isset($user['support_mode'])
            || (isset($user['is_active']) && !$user['is_active'])
            || CustomerSupportGrants::id($user['id'] ?? null) === null
            || ($customer = CustomerSupportGrants::id($user['customer_id'] ?? null)) === null) {
            return null;
        }
        return $customer;
    }

    /**
     * Only a directly signed-in customer on the bound service can see a
     * shortcut. A pending directory check never grants access to the inbox.
     *
     * @psalm-api Mailbox settings view.
     * @param array<mixed> $service
     * @param array<mixed> $mailboxes
     * @return array<int,bool> Missing entries are outside the webmail offer.
     */
    public static function directory(Application $app, array $service, array $mailboxes): array
    {
        $id = CustomerSupportGrants::id($service['id'] ?? null);
        $customer = self::directoryCustomer($app, $service);
        if ($id === null || $customer === null) {
            return [];
        }
        $candidates = [];
        /** @var mixed $mailbox */
        foreach ($mailboxes as $mailbox) {
            if (is_array($mailbox) && ($mailbox['status'] ?? null) === 'active' && !empty($mailbox['provisioned_at'])
                && !EmailDirectorySearch::savedServiceHold($mailbox) && is_string($mailbox['email_address'] ?? null)
                && ($key = CustomerSupportGrants::id($mailbox['id'] ?? null)) !== null) {
                $candidates[$key] = $mailbox['email_address'];
            }
        }
        if (!$candidates) return [];
        try {
            $lookup = new NativeMailboxDeliveryLookup($app->db()->pdo());
            $eligible = $lookup->directoryRecipients($customer, $id, array_keys($candidates));
        } catch (\Throwable) {
            // A failed optional read must leave the owner's settings accessible.
            $eligible = [];
        }
        $status = [];
        foreach ($candidates as $key => $address) {
            $status[$key] = ($eligible[$key] ?? null) === $address;
        }
        return $status;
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
