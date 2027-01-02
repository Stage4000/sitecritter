<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\CustomerSupportGrants;
use App\Services\MailboxAllowance;
use PDO;
use RuntimeException;

/** Private download routed through the existing email-service workspace. @psalm-api */
final class SavedEmailInventoryController
{
    private const LIMIT = 1000;
    private const HEADERS = [
        'Cache-Control'=>'private, no-store', 'Referrer-Policy'=>'no-referrer',
        'X-Content-Type-Options'=>'nosniff', 'X-Robots-Tag'=>'noindex, nofollow',
    ];

    public function __construct(private readonly Application $app) {}

    /** @psalm-api Entry point delegated by the service-detail route. */
    public function download(Request $request): Response
    {
        $auth = $this->app->auth();
        if ($auth->inCustomerSupport() || !\App\Services\PlatformSuperAdmin::isDirectSession()) {
            return $this->message('Sign in directly as the customer to download saved email settings.',403);
        }
        try {
            $user = $auth->refreshRealUser();
            if ($user === null) { return new Response('',302,self::HEADERS + ['Location'=>'/login']); }
            $customer = CustomerSupportGrants::id($user['customer_id'] ?? null);
            $service = CustomerSupportGrants::id($request->route('id'));
            if ($customer === null || $service === null || !SiteConnectionController::canOfferWorkspace($user)) {
                return $this->message('Saved email settings are unavailable.',404);
            }
            $pdo = $this->app->db()->pdo();
            $identity = ['customer'=>$customer,'service'=>$service];
            $scope = $pdo->prepare("SELECT e.id, e.customer_id, e.plan_id, e.purchased_mailbox_slots,
                COALESCE(h.id,e.id) AS domain_authority, p.email_accounts
                FROM services e JOIN plans p ON p.id=e.plan_id
                LEFT JOIN services h ON h.id=e.parent_service_id AND h.customer_id=e.customer_id
                    AND h.service_type='website_hosting'
                WHERE e.id=:service AND e.customer_id=:customer AND e.service_type='email_service'
                    AND (e.parent_service_id IS NULL OR h.id IS NOT NULL)");
            $scope->execute($identity);
            $bound = $scope->fetch(PDO::FETCH_ASSOC);
            if ($bound === false) { return $this->message('Saved email settings are unavailable.',404); }
            $args = $identity + ['authority'=>(int) $bound['domain_authority']];
            $mailQuery = $pdo->prepare("SELECT m.email_address,m.quota_mb,m.status,d.domain_name AS domain_binding
                FROM services e JOIN mailboxes m ON m.service_id=e.id
                LEFT JOIN domains d ON d.id=m.domain_id AND d.customer_id=e.customer_id AND d.service_id=:authority
                WHERE e.id=:service AND e.customer_id=:customer AND e.service_type='email_service'
                ORDER BY m.id LIMIT " . (self::LIMIT + 1));
            $mailQuery->execute($args);
            /** @var list<array{email_address:string,quota_mb:int|string,status:string,domain_binding:string|null}> $mailRows */
            $mailRows = $mailQuery->fetchAll(PDO::FETCH_ASSOC);
            $forwardQuery = $pdo->prepare("SELECT f.source_address,f.destination_address,f.status,d.domain_name AS domain_binding
                FROM services e JOIN mail_forwarders f ON f.service_id=e.id
                LEFT JOIN domains d ON d.id=f.domain_id AND d.customer_id=e.customer_id AND d.service_id=:authority
                WHERE e.id=:service AND e.customer_id=:customer AND e.service_type='email_service'
                ORDER BY f.id LIMIT " . (self::LIMIT + 1));
            $forwardQuery->execute($args);
            /** @var list<array{source_address:string,destination_address:string,status:string,domain_binding:string|null}> $forwardRows */
            $forwardRows = $forwardQuery->fetchAll(PDO::FETCH_ASSOC);
            if (count($mailRows) + count($forwardRows) > self::LIMIT) {
                return $this->message('There are more than 1,000 saved email records. No partial file was created.',413);
            }
            $scope->execute($identity);
            $fresh = $auth->refreshRealUser() ?? [];
            if ($scope->fetch(PDO::FETCH_ASSOC) !== $bound || !SiteConnectionController::canOfferWorkspace($fresh)
                || CustomerSupportGrants::id($fresh['customer_id'] ?? null) !== $customer
                || CustomerSupportGrants::id($fresh['id'] ?? null) !== CustomerSupportGrants::id($user['id'] ?? null)) {
                return $this->message('Saved email settings are unavailable.',404);
            }
            $allowance = MailboxAllowance::confirmed($pdo, $bound);
            if ($allowance === null) {
                return $this->message('We couldn’t confirm your inbox count. Ask support to check your email plan. No file was created.',409);
            }
            $mailboxes = [];
            foreach ($mailRows as $row) {
                if (!$this->matchesDomain($row['email_address'], $row['domain_binding'])) {
                    throw new RuntimeException();
                }
                $mailboxes[] = ['address'=>$row['email_address'], 'quota_mb'=>(int) $row['quota_mb'], 'status'=>$row['status']];
            }
            $forwarders = [];
            foreach ($forwardRows as $row) {
                if (!$this->matchesDomain($row['source_address'], $row['domain_binding'])
                    || filter_var($row['destination_address'], FILTER_VALIDATE_EMAIL) === false) {
                    throw new RuntimeException();
                }
                $forwarders[] = ['from'=>$row['source_address'], 'to'=>$row['destination_address'], 'status'=>$row['status']];
            }
            $body = json_encode(['version'=>1,'service_id'=>$service,'saved_mailbox_allowance'=>$allowance,
                'verified_live'=>false,'mailboxes'=>$mailboxes,'forwarders'=>$forwarders],
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
            return new Response($body,200,self::HEADERS + [
                'Content-Type'=>'application/json; charset=utf-8',
                'Content-Disposition'=>'attachment; filename="sitecritter-saved-email-inventory.json"',
            ]);
        } catch (\Throwable) {
            return $this->message('Saved email settings could not be downloaded. No partial file was created.',503);
        }
    }

    private function matchesDomain(string $address, ?string $domain): bool
    {
        return $domain !== null && filter_var($address, FILTER_VALIDATE_EMAIL) !== false
            && str_ends_with(strtolower($address), '@' . strtolower($domain));
    }

    private function message(string $message, int $status): Response
    {
        return new Response($message,$status,self::HEADERS + ['Content-Type'=>'text/plain; charset=utf-8']);
    }
}
