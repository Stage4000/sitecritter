<?php

declare(strict_types=1);

return [
    'customer controller denies noncustomer identities before reads or mutations' => static function (): void {
        $auth = new class extends App\Services\AuthService {
            public ?array $current = null;
            public function __construct() {}
            public function user(): ?array { return $this->current; }
            public function hasRole(string $role): bool { return in_array($role, $this->current['roles'] ?? [], true); }
        };
        $app = new class($auth) extends App\Application {
            public string $destination = '';
            public function __construct(private readonly App\Services\AuthService $identity) { parent::__construct([]); }
            public function auth(): App\Services\AuthService { return $this->identity; }
            public function redirect(string $url, int $status = 302): App\Http\Response {
                $this->destination = $url;
                return new App\Http\Response('', $status);
            }
        };
        $controller = new App\Controllers\CustomerController($app);
        $request = new App\Http\Request('POST', '/services/10', [], [], '', [], [], ['id' => '10']);
        $session = $_SESSION ?? [];
        try {
            $_SESSION = [];
            foreach ([null,
                ['id' => 1, 'customer_id' => 1, 'roles' => []],
                ['id' => 1, 'customer_id' => 1, 'roles' => ['member']],
                ['id' => 1, 'customer_id' => 1, 'roles' => ['staff']],
                ['id' => 1, 'customer_id' => null, 'roles' => ['customer']],
                ['id' => 1, 'customer_id' => 1, 'roles' => ['admin', 'customer']],
            ] as $identity) {
                $auth->current = $identity;
                foreach (['dashboard', 'catalog', 'createOrder', 'startStripeCheckout', 'enrollBuilder',
                    'attachDomain', 'searchDomain', 'registerDomain', 'renewDomain', 'syncDomain',
                    'verifyDomain', 'requestSsl', 'createMailbox', 'updateMailboxPassword',
                    'updateMailboxStatus', 'updateMailboxResponder', 'createForwarder'] as $method) {
                    $app->destination = '';
                    $controller->{$method}($request);
                    test_assert_same(in_array('admin', $identity['roles'] ?? [], true) ? '/admin' : '/login', $app->destination, $method);
                }
            }
            // A valid customer reaches the existing CSRF guard rather than the role denial.
            $auth->current = ['id' => 1, 'customer_id' => 1, 'roles' => ['customer']];
            $controller->createOrder($request);
            test_assert_same('/catalog', $app->destination);
        } finally {
            $_SESSION = $session;
        }
    },
];
