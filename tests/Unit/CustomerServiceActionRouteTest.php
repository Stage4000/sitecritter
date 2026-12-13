<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\CustomerController;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use App\Support\FlashMessages;

return [
    'customer service actions use the same validated route reference for notices and redirects' => static function (): void {
        $prior = $_SESSION ?? [];
        $_SESSION = [];
        try {
            $app = new class([]) extends Application {
                public function auth(): AuthService
                {
                    return new class ($this) extends AuthService {
                        public function user(): ?array
                        {
                            return ['id' => 1, 'customer_id' => 2, 'roles' => ['customer']];
                        }
                    };
                }
            };
            $controller = new CustomerController($app);
            $headers = new ReflectionProperty(Response::class, 'headers');
            $status = new ReflectionProperty(Response::class, 'status');
            $request = static fn (array $ids): Request => new Request('POST', '/service-action-fixture', [], [], '', [], routeParams: $ids);

            foreach (['enrollBuilder', 'attachDomain', 'searchDomain', 'registerDomain', 'renewDomain', 'syncDomain', 'verifyDomain', 'requestSsl'] as $action) {
                $missing = $controller->{$action}($request(['id' => 'not-a-service', 'domainId' => '4']));
                test_assert_same(404, $status->getValue($missing));
                test_assert_same([], $headers->getValue($missing));
                test_assert_same([], FlashMessages::consume());

                $expired = $controller->{$action}($request(['id' => '17', 'domainId' => '4']));
                test_assert_same('/services/17', $headers->getValue($expired)['Location']);
                test_assert_same([['type' => 'danger', 'message' => 'Your session expired. Please try again.']], FlashMessages::consume());
            }
            foreach (['renewDomain', 'syncDomain', 'verifyDomain'] as $action) {
                $missing = $controller->{$action}($request(['id' => '17', 'domainId' => 'not-a-domain']));
                test_assert_same(404, $status->getValue($missing));
                test_assert_same([], $headers->getValue($missing));
            }
        } finally {
            $_SESSION = $prior;
        }
    },
];
