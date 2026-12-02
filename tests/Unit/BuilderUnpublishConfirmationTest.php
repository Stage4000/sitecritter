<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\BuilderController;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use App\Services\BuilderService;

return [
    'builder homepage unpublish requires a form-body acknowledgement and preserves the audit actor' => static function (): void {
        $app = new class extends Application {
            public array $calls = [];
            public string $destination = '';

            public function __construct() { parent::__construct([]); }

            public function auth(): AuthService
            {
                return new class extends AuthService {
                    public function __construct() {}
                    public function user(): ?array { return ['id' => 7, 'customer_id' => 3, 'roles' => ['customer']]; }
                    public function hasRole(string $role): bool { return $role === 'customer'; }
                    public function inCustomerSupport(): bool { return false; }
                };
            }

            public function builder(): BuilderService
            {
                return new class(function (int $customer, int $service, ?int $actor): void {
                    $this->calls[] = [$customer, $service, $actor];
                }) extends BuilderService {
                    public function __construct(private readonly Closure $record) {}
                    public function unpublishWebsite(int $customerId, int $serviceId, ?int $actorUserId): void
                    {
                        ($this->record)($customerId, $serviceId, $actorUserId);
                    }
                };
            }

            public function redirect(string $url, int $status = 302): Response
            {
                $this->destination = $url;
                return new Response('', $status);
            }
        };
        $previous = $_SESSION ?? [];
        try {
            $_SESSION = [];
            $builder = new BuilderController($app);
            $csrf = csrf_token();
            $post = static fn (array $body, array $query = []) => $builder->unpublish(new Request(
                'POST', '/services/317/builder/unpublish', $query, $body, '', [], [], ['id' => '317']
            ));
            foreach ([[], ['confirm_unpublish' => ['1']], ['confirm_unpublish' => '0']] as $missing) {
                $post(['_csrf' => $csrf] + $missing, ['confirm_unpublish' => '1']);
                test_assert_same('/services/317/builder#unpublish-homepage', $app->destination);
            }
            $post(['_csrf' => 'expired', 'confirm_unpublish' => '1']);
            test_assert_same('/services/317/builder', $app->destination);
            test_assert_same([], $app->calls);
            $post(['_csrf' => $csrf, 'confirm_unpublish' => '1']);
            test_assert_same([[3, 317, 7]], $app->calls);
            test_assert_same('/services/317/builder', $app->destination);
        } finally {
            $_SESSION = $previous;
        }
    },
];
