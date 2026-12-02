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

            public function __construct() { parent::__construct([]); }

            public function auth(): AuthService
            {
                return new class extends AuthService {
                    public function __construct() {}
                    public function user(): ?array { return ['id' => 7, 'customer_id' => 3, 'roles' => ['customer']]; }
                    public function hasRole(string $role): bool { return $role === 'customer'; }
                };
            }

            public function services(): ServiceQueryService
            {
                return new class($this) extends ServiceQueryService {
                    public function __construct(private readonly Application $fixtureApp) {}
                    public function forCustomer(int $customerId, int $serviceId): ?array
                    {
                        test_assert_same([3, 10], [$customerId, $serviceId]);
                        return $this->fixtureApp->ownedSite;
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
            test_assert_same('/services/10#domains', $app->destination);
            $check($token, '99');
            test_assert_same('/services/10#domains', $app->destination);
            $app->ownedSite = ['id' => 10, 'service_type' => 'email_service', 'domains' => [['id' => 21]]];
            $check($token, '21');
            test_assert_same('/services/10#domains', $app->destination);
            $app->ownedSite = null;
            $check($token, '21');
            test_assert_same('/services/10#domains', $app->destination);
            test_assert_same([], $app->queued);

            $app->ownedSite = $site;
            $check($token, '22');
            test_assert_same('/services/10#connected-domain-22', $app->destination);
            test_assert_same([[10, 22, 7]], $app->queued);
            $app->failQueue = true;
            $check($token, '21');
            test_assert_same('/services/10#connected-domain-21', $app->destination);
            test_assert_same([[10, 22, 7]], $app->queued);
        } finally {
            $_SESSION = $session;
        }
    },
];
