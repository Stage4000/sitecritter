<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\CustomerController;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use App\Services\DomainService;
use App\Services\ServiceQueryService;

return [
    'DNS check returns to its verified domain without relaxing owned-site or session checks' => static function (): void {
        $app = new class extends Application {
            public string $destination = '';
            public ?array $ownedSite = null;
            public array $queued = [];
            public bool $failQueue = false;
            public array $viewData = [];

            public function __construct() { parent::__construct([]); }

            public function auth(): AuthService
            {
                return new class extends AuthService {
                    public function __construct() {}
                    public function user(): ?array { return ['id' => 7, 'customer_id' => 3, 'roles' => ['customer']]; }
                    public function refreshUser(): ?array { return $this->user(); }
                    public function hasRole(string $role): bool { return $role === 'customer'; }
                };
            }

            public function services(): ServiceQueryService
            {
                return new class($this) extends ServiceQueryService {
                    public function __construct(private readonly Application $fixtureApp) {}
                    public function forCustomer(int $customerId, int $serviceId): ?array
                    {
                        test_assert_same(3, $customerId);
                        return $serviceId === 10 ? $this->fixtureApp->ownedSite : ['id' => 11, 'service_type' => 'website_hosting'];
                    }
                };
            }

            public function domains(): DomainService
            {
                return new class($this) extends DomainService {
                    public function __construct(private readonly Application $fixtureApp) {}
                    public function queueDelegationCheck(int $serviceId, int $domainId, ?int $actorUserId): int
                    {
                        if ($this->fixtureApp->failQueue) {
                            throw new RuntimeException('Fixture queue unavailable.');
                        }

                        $this->fixtureApp->queued[] = [$serviceId, $domainId, $actorUserId];
                        return 1;
                    }
                };
            }

            public function backups(): \App\Services\BackupService
            {
                return new class extends \App\Services\BackupService {
                    public function __construct() {}
                    public function hasPendingManualBackup(int $serviceId, bool $lock = false): bool { return false; }
                };
            }

            public function render(string $template, array $data = [], int $status = 200): Response
            {
                $this->viewData = $data;
                return new Response('', $status);
            }

            public function redirect(string $url, int $status = 302): Response
            {
                $this->destination = $url;
                return new Response('', $status);
            }
        };
        $session = $_SESSION ?? [];
        try {
            $_SESSION = [];
            $controller = new CustomerController($app);
            $token = csrf_token();
            $check = static fn (string $csrf, string $domain) => $controller->verifyDomain(
                new Request('POST', '/services/10/domains/' . $domain . '/verify', [], ['_csrf' => $csrf], '', [], [], [
                    'id' => '10', 'domainId' => $domain,
                ])
            );
            $site = ['id' => 10, 'service_type' => 'website_hosting', 'domains' => [['id' => 21], ['id' => 22]]];
            $app->ownedSite = $site;
            $check('expired', '21');
            test_assert_same('/services/10', $app->destination);
            $check($token, '99');
            test_assert_same('/services/10', $app->destination);
            $app->ownedSite = ['id' => 10, 'service_type' => 'email_service', 'domains' => [['id' => 21]]];
            $check($token, '21');
            test_assert_same('/services/10', $app->destination);
            $app->ownedSite = null;
            $check($token, '21');
            test_assert_same('/services/10', $app->destination);
            test_assert_same([], $app->queued);

            $app->ownedSite = $site;
            $check($token, '22');
            test_assert_same('/services/10#connected-domain-22', $app->destination);
            test_assert_same([[10, 22, 7]], $app->queued);
            $open = static fn (string $id) => $controller->serviceDetail(new Request('GET', '/services/' . $id, [], [], '', [], [], ['id' => $id]));
            $open('11');
            test_assert_same(null, $app->viewData['domain_check_feedback']);
            $open('10');
            test_assert_same(22, $app->viewData['domain_check_feedback']['domain_id']);
            test_assert_same('success', $app->viewData['domain_check_feedback']['type']);
            $open('10');
            test_assert_same(null, $app->viewData['domain_check_feedback']);
            $app->failQueue = true;
            $check($token, '21');
            test_assert_same('/services/10#connected-domain-21', $app->destination);
            $open('10');
            test_assert_same(21, $app->viewData['domain_check_feedback']['domain_id']);
            test_assert_same('danger', $app->viewData['domain_check_feedback']['type']);
            test_assert_same([[10, 22, 7]], $app->queued);
            $app->ownedSite['dns_records'] = [['type'=>'TXT','value'=>'unchanged'],['type'=>'MX','value'=>'mail.example.test']];
            $controller->serviceDetail(new Request('GET','/services/10',['dns_type'=>'TXT'],[],'',[],[],['id'=>'10']));
            test_assert_same('TXT', $app->viewData['dnsRecordFilter']['type']);
            test_assert_same([['type'=>'TXT','value'=>'unchanged']], $app->viewData['dnsRecordFilter']['records']);
            test_assert_same([[10, 22, 7]], $app->queued);

        } finally {
            $_SESSION = $session;
        }
    },
];
