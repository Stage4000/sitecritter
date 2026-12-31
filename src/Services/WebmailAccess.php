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
        public bool $canOrganize,
        public bool $canSaveDraft,
        public bool $canDownload,
    ) {}

    /**
     * Both binding formats require the same verified host. A malformed or
     * ambiguous configuration denies the entire list, including valid prefixes.
     * @return array<int,string> Approved service ID to the operator's IMAPS host
     */
    private static function bindings(Application $app): array
    {
        $host = $app->config('mail.webmail_imaps_host');
        $url = $app->config('url');
        if (!is_string($url) || !str_starts_with($url, 'https://')
            || !is_string($host) || !SiteConnectionAddress::hostname($host)
            || $host !== $app->config('mail.host')) {
            return [];
        }

        $list = $app->config('mail.webmail_service_ids', '');
        if ($list === '') {
            $single = CustomerSupportGrants::id($app->config('mail.webmail_service_id'));
            return $single === null ? [] : [$single => $host];
        }
        if (!is_string($list) || $app->config('mail.webmail_service_id', '') !== '') {
            return [];
        }
        return self::parseBindings($list, $host);
    }

    /** @return array<int,string> */
    private static function parseBindings(mixed $list, string $host): array
    {
        if (!is_string($list) || $list === '') return [];
        $bindings = [];
        foreach (explode(',', $list) as $raw) {
            $id = CustomerSupportGrants::id($raw);
            if ($id === null || isset($bindings[$id])) {
                return [];
            }
            $bindings[$id] = $host;
        }
        return $bindings;
    }

    /** Read-only approval is separate from the IMAP write permissions. */
    public function downloadContext(): string
    {
        if (!$this->canDownload) return '';
        return hash('sha256', json_encode([$this->actor, $this->customer, $this->service,
            $this->mailbox, $this->generation, $this->address, $this->host], JSON_THROW_ON_ERROR));
    }

    /** Invalidate an open tab if the mailbox, session generation or operator binding changes. */
    public function actionContext(): string
    {
        if (!$this->canOrganize) return '';
        return hash('sha256', json_encode([$this->actor, $this->customer, $this->service, $this->mailbox,
            $this->generation, $this->address, $this->host, $this->canSaveDraft], JSON_THROW_ON_ERROR));
    }

    /**
     * Show at most three recent inboxes per visible service. The full paged
     * directory remains available from each service's Saved mailboxes link.
     *
     * @param list<array<string,mixed>> $services
     * @return array<int,array<int,string>> service ID to mailbox IDs and addresses
     */
    public static function dashboard(Application $app, array $services, string $search): array
    {
        $bindings = self::bindings($app);
        if (!$bindings || ($customer = self::directoryOwner($app)) === null) {
            return [];
        }
        $visible = [];
        foreach ($services as $service) {
            $id = CustomerSupportGrants::id($service['id'] ?? null);
            if ($id !== null && isset($bindings[$id]) && self::canList($service)
                && CustomerSupportGrants::id($service['customer_id'] ?? null) === $customer
                && CustomerSupportGrants::id($service['email_accounts'] ?? null) !== null
                && DashboardServiceSearch::matches($service, $search)) {
                $visible[$id] = $id;
            }
        }
        if (!$visible) {
            return [];
        }
        try {
            $lookup = new NativeMailboxDeliveryLookup($app->db()->pdo());
            $links = [];
            foreach (array_chunk($visible, NativeMailboxDeliveryLookup::DIRECTORY_LIMIT) as $servicesPage) {
                foreach ($lookup->dashboardRecipients($customer, $servicesPage) as $id => $addresses) {
                    $links[$id] = array_slice($addresses, 0, 3, true);
                }
            }
            return $links;
        } catch (\Throwable) {
            // Optional shortcuts must never block settings or reveal partial results.
            return [];
        }
    }

    /** @param array<mixed> $service */
    private static function canList(array $service): bool
    {
        return ($service['service_type'] ?? null) === 'email_service'
            && !MailboxStatusPolicy::serviceBlocksActivation($service);
    }

    private static function directoryOwner(Application $app): ?int
    {
        if (!PlatformSuperAdmin::isDirectSession() || $app->auth()->inCustomerSupport()) {
            return null;
        }
        $user = $app->auth()->user();
        if (($user['roles'] ?? null) !== ['customer'] || isset($user['support_mode'])
            || (isset($user['is_active']) && !$user['is_active'])
            || CustomerSupportGrants::id($user['id'] ?? null) === null) {
            return null;
        }
        return CustomerSupportGrants::id($user['customer_id'] ?? null);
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
        if ($id === null || !isset(self::bindings($app)[$id]) || !self::canList($service)
            || ($customer = self::directoryOwner($app)) === null) {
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
        $bindings = self::bindings($app);
        $host = $bindings[$service] ?? null;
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
        // Grant only an explicit subset of the current reader bindings. A stale
        // service or malformed entry keeps the entire list read-only.
        $actions = self::parseBindings($app->config('mail.webmail_action_service_ids', ''), $host);
        $canOrganize = isset($actions[$service]) && !array_diff_key($actions, $bindings);
        $drafts = self::parseBindings($app->config('mail.webmail_draft_service_ids', ''), $host);
        $canSaveDraft = $canOrganize && isset($drafts[$service]) && !array_diff_key($drafts, $actions);
        $downloads = self::parseBindings($app->config('mail.webmail_download_service_ids', ''), $host);
        $canDownload = isset($downloads[$service]) && !array_diff_key($downloads, $bindings);
        return new self($actor, $customer, $service, $mailbox, $generation, $target['recipient'], $host,
            $canOrganize, $canSaveDraft, $canDownload);
    }

    public function authenticates(Application $app, #[\SensitiveParameter] string $password): bool
    {
        $session = (new NativeMailboxDeliveryLookup($app->db()->pdo()))->authenticatedSession(
            $this->address, $password, $this->customer, $this->service, true
        );
        return ($session['sessionGenerationTag'] ?? null) === 'scmail-' . $this->mailbox . '-' . $this->generation;
    }
}
