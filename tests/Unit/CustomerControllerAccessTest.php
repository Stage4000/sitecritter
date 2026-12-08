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
                    'updateMailboxStatus', 'updateMailboxResponder', 'createForwarder', 'updateForwarderStatus', 'updateForwarderDestination'] as $method) {
                    $app->destination = '';
                    $controller->{$method}($request);
                    test_assert_same(in_array('admin', $identity['roles'] ?? [], true) ? '/admin' : '/login', $app->destination, $method);
                }
            }
            // A valid customer reaches the existing CSRF guard rather than the role denial.
            $auth->current = ['id' => 1, 'customer_id' => 1, 'roles' => ['customer']];
            $controller->createOrder($request);
            test_assert_same('/catalog', $app->destination);
            foreach (['createMailbox' => 'business-email', 'updateMailboxPassword' => 'business-email',
                'updateMailboxStatus' => 'business-email', 'updateMailboxResponder' => 'business-email',
                'createForwarder' => 'forwarders', 'updateForwarderStatus' => 'forwarders', 'updateForwarderDestination' => 'forwarders'] as $method => $section) {
                $controller->{$method}($request);
                test_assert_same('/services/10#' . $section, $app->destination, $method);
                test_assert_same($section, $_SESSION['customer_mail_feedback']['section']);
                test_assert_same('danger', $_SESSION['customer_mail_feedback']['type']);
                test_assert_same(1, $_SESSION['customer_mail_feedback']['customer_id']);
                test_assert_same(10, $_SESSION['customer_mail_feedback']['service_id']);
            }
        } finally {
            $_SESSION = $session;
        }
    },
    'mail action feedback follows the owning section once after redirect' => static function (): void {
        $auth = new class extends App\Services\AuthService {
            public function __construct() {}
            public function user(): ?array { return ['id' => 7, 'customer_id' => 3, 'roles' => ['customer']]; }
            public function refreshUser(): ?array { return $this->user(); }
            public function hasRole(string $role): bool { return $role === 'customer'; }
        };
        $app = new class($auth) extends App\Application {
            public string $destination = '';
            public array $viewData = [];
            public function __construct(private readonly App\Services\AuthService $identity) { parent::__construct([]); }
            public function auth(): App\Services\AuthService { return $this->identity; }
            public function redirect(string $url, int $status = 302): App\Http\Response {
                $this->destination = $url;
                return new App\Http\Response('', $status);
            }
            public function email(): App\Services\EmailService {
                return new class extends App\Services\EmailService {
                    public function __construct() {}
                    public function updateMailboxStatus(int $customerId, int $serviceId, int $mailboxId, string $status, ?int $actorUserId): void {
                        test_assert_same([3, 10, 42, 'active', 7], [$customerId, $serviceId, $mailboxId, $status, $actorUserId]);
                    }
                    public function updateAutoresponder(int $customerId, int $serviceId, int $mailboxId, array $input, ?int $actorUserId): void {
                        test_assert_same([3, 10, 42, 7], [$customerId, $serviceId, $mailboxId, $actorUserId]);
                    }
                    public function setForwarderPaused(int $customerId, int $serviceId, int $forwarderId, bool $paused, int $actorUserId): void {
                        test_assert_same([3,10,43,true,7], [$customerId,$serviceId,$forwarderId,$paused,$actorUserId]);
                    }
                    public function createForwarder(int $customerId, int $serviceId, array $input, ?int $actorUserId): int {
                        test_assert_same([3, 10, 7], [$customerId, $serviceId, $actorUserId]);
                        return 1;
                    }
                };
            }
            public function services(): App\Services\ServiceQueryService {
                return new class extends App\Services\ServiceQueryService {
                    public function __construct() {}
                    public function forCustomer(int $customerId, int $serviceId): ?array {
                        return ['id' => $serviceId, 'service_type' => 'email_service', 'status' => 'active'];
                    }
                };
            }
            public function backups(): App\Services\BackupService {
                return new class extends App\Services\BackupService {
                    public function __construct() {}
                    public function hasPendingManualBackup(int $serviceId, bool $lock = false): bool { return false; }
                };
            }
            public function render(string $template, array $data = [], int $status = 200): App\Http\Response {
                $this->viewData = $data;
                return new App\Http\Response('', $status);
            }
        };
        $controller = new App\Controllers\CustomerController($app);
        $session = $_SESSION ?? [];
        try {
            $_SESSION = [];
            $post = new App\Http\Request('POST', '/services/10/forwarders', [], ['_csrf' => csrf_token()], '', [], [], ['id' => '10']);
            $controller->createForwarder($post);
            test_assert_same('/services/10#forwarders', $app->destination);

            test_assert_same('/services/10#forwarders', $app->destination);
            $other = new App\Http\Request('GET', '/services/11', [], [], '', [], [], ['id' => '11']);
            $controller->serviceDetail($other);
            test_assert_same(null, $app->viewData['mail_action_feedback']);
            $target = new App\Http\Request('GET', '/services/10', [], [], '', [], [], ['id' => '10']);
            $controller->serviceDetail($target);
            test_assert_same(['section' => 'forwarders', 'type' => 'success', 'message' => 'Forwarder created.'], $app->viewData['mail_action_feedback']);
            $controller->serviceDetail($target);
            test_assert_same(null, $app->viewData['mail_action_feedback']);
            $mailRoute = ['id' => '10', 'mailboxId' => '42'];
            $mailPath = '/services/10/mailboxes/42/responder';
            $mailFilters = ['mailbox_search' => 'Billing & accounts', 'forwarder_search' => 'orders@', 'return_to' => 'https://example.invalid'];
            $controller->updateMailboxResponder(new App\Http\Request('POST', $mailPath, [], $mailFilters + ['_csrf' => csrf_token()], '', [], [], $mailRoute));
            test_assert_same('/services/10?mailbox_search=Billing%20%26%20accounts&forwarder_search=orders%40#mailbox-address-42', $app->destination);
            $controller->serviceDetail($other);
            test_assert_same(null, $app->viewData['mail_action_feedback']);
            $controller->serviceDetail($target);
            test_assert_same(['section' => 'business-email', 'type' => 'success', 'message' => 'Autoresponder settings updated.', 'mailbox_id' => 42], $app->viewData['mail_action_feedback']);
            $controller->updateMailboxResponder(new App\Http\Request('POST', $mailPath, [], $mailFilters + ['_csrf' => 'wrong'], '', [], [], $mailRoute));
            test_assert_same('/services/10?mailbox_search=Billing%20%26%20accounts&forwarder_search=orders%40#business-email', $app->destination);
            test_assert_true(!isset($_SESSION['customer_mail_feedback']['mailbox_id']));
            $stateFilters = $mailFilters + ['mailbox_state' => 'suspended'];
            $controller->updateMailboxResponder(new App\Http\Request('POST', $mailPath, [], $stateFilters + ['_csrf' => csrf_token()], '', [], [], $mailRoute));
            test_assert_same('/services/10?mailbox_search=Billing%20%26%20accounts&forwarder_search=orders%40&mailbox_state=suspended#mailbox-address-42', $app->destination);
            $statusBody = $stateFilters + ['status' => 'active'];
            $statusPath = '/services/10/mailboxes/42/status';
            $controller->updateMailboxStatus(new App\Http\Request('POST', $statusPath, [], $statusBody + ['_csrf' => 'wrong'], '', [], [], $mailRoute));
            test_assert_same('/services/10?mailbox_search=Billing%20%26%20accounts&forwarder_search=orders%40&mailbox_state=suspended#business-email', $app->destination);
            $controller->updateMailboxStatus(new App\Http\Request('POST', $statusPath, [], $statusBody + ['_csrf' => csrf_token()], '', [], [], $mailRoute));
            test_assert_same('/services/10?mailbox_search=Billing%20%26%20accounts&forwarder_search=orders%40#mailbox-address-42', $app->destination);
            $controller->updateMailboxResponder(new App\Http\Request('POST', $mailPath, [],
                $mailFilters + ['mailbox_page'=>'2','_csrf'=>csrf_token()], '', [], [], $mailRoute));
            test_assert_same('/services/10?mailbox_search=Billing%20%26%20accounts&forwarder_search=orders%40&mailbox_page=2#mailbox-address-42', $app->destination);
            $forwarderPost = new App\Http\Request('POST', '/services/10/forwarders/43/status', [], [
                '_csrf'=>$_SESSION['_csrf_token'], 'forwarder_action'=>'pause',
                'forwarder_search'=>'sales@', 'mailbox_search'=>'accounts', 'return_to'=>'https://unrelated.invalid',
            ], '', [], [], ['id'=>'10','forwarderId'=>'43']);
            $controller->updateForwarderStatus($forwarderPost);
            test_assert_same('/services/10?mailbox_search=accounts&forwarder_search=sales%40#forwarder-address-43', $app->destination);
            test_assert_same('Forwarder paused.', $_SESSION['customer_mail_feedback']['message']);
        } finally {
            $_SESSION = $session;
        }
    },
];
