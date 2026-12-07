<?php

declare(strict_types=1);

use App\Services\PrimarySslRequest;
use App\Services\SslService;

return [
    'primary SSL requests do not guess between missing, ambiguous or changed domain records' => static function (): void {
        $domains = [['id'=>11,'is_primary'=>'1'],['id'=>12,'is_primary'=>0]];
        test_assert_same(11, PrimarySslRequest::requestedDomainId($domains, null, false));
        test_assert_same(11, PrimarySslRequest::requestedDomainId($domains, '11', true));
        test_assert_throws(static fn () => PrimarySslRequest::requestedDomainId([], null, false), RuntimeException::class, 'Attach');
        test_assert_throws(static fn () => PrimarySslRequest::requestedDomainId($domains, '12', true), RuntimeException::class, 'changed');
        $domains[1]['is_primary'] = true;
        test_assert_same(['domain'=>null,'ambiguous'=>true], PrimarySslRequest::primaryRequestTarget($domains));
        test_assert_throws(static fn () => PrimarySslRequest::requestedDomainId($domains, '11', true), RuntimeException::class, 'conflicting');
        test_assert_throws(static fn () => PrimarySslRequest::requestedDomainId($domains, null, false), RuntimeException::class, 'conflicting');
        test_assert_same(12, PrimarySslRequest::requestedDomainId($domains, '12', false));
    },
    'explicit SSL requests only accept a canonical saved domain on the authorized service' => static function (): void {
        $domains = [['id'=>11,'is_primary'=>'1'],['id'=>12,'is_primary'=>0]];
        test_assert_same(12, PrimarySslRequest::requestedDomainId($domains, '12', false));
        test_assert_throws(static fn () => PrimarySslRequest::requestedDomainId($domains, '13', false), RuntimeException::class, 'not found');
        foreach ([[11], '11ignored', '0', '-11'] as $invalid) {
            test_assert_throws(static fn () => PrimarySslRequest::requestedDomainId($domains, $invalid, false), RuntimeException::class, 'valid');
        }
    },
    'customer SSL controller rechecks primary selection before invoking the queue' => static function (): void {
        $previousSession = $_SESSION ?? [];
        try {
            $_SESSION = [];
            $app = new class([]) extends \App\Application {
                public array $domainRows = [['id'=>11,'is_primary'=>1],['id'=>12,'is_primary'=>0]];
                public array $calls = [];
                public function auth(): \App\Services\AuthService {
                    return new class extends \App\Services\AuthService {
                        public function __construct() {}
                        public function user(): ?array { return ['id'=>4,'customer_id'=>7,'roles'=>['customer']]; }
                        public function hasRole(string $role): bool { return $role === 'customer'; }
                    };
                }
                public function services(): \App\Services\ServiceQueryService {
                    return new class($this->domainRows) extends \App\Services\ServiceQueryService {
                        public function __construct(private readonly array $rows) {}
                        public function forCustomer(int $customerId, int $serviceId): ?array {
                            return $customerId === 7 && $serviceId === 10 ? ['id'=>10,'domains'=>$this->rows] : null;
                        }
                    };
                }
                public function ssl(): SslService {
                    return new class($this) extends SslService {
                        public function __construct(private readonly \App\Application $fixture) {}
                        public function queueCertificateRequest(int $serviceId, int $domainId, ?int $actorUserId): int {
                            $this->fixture->calls[] = [$serviceId,$domainId,$actorUserId];
                            return 1;
                        }
                    };
                }
            };
            $app->router()->post('/services/{id}/ssl/request',[\App\Controllers\CustomerController::class,'requestSsl']);
            $post = static fn (array $body) => $app->router()->dispatch(new \App\Http\Request('POST',
                '/services/10/ssl/request', [], ['_csrf'=>csrf_token()] + $body, '', []), $app);
            $post(['domain_id'=>'12','certificate_scope'=>'primary']);
            test_assert_same([], $app->calls);
            $app->domainRows[1]['is_primary'] = 1;
            $post(['domain_id'=>'11','certificate_scope'=>'primary']);
            $post([]);
            $post(['domain_id'=>['11']]);
            test_assert_same([], $app->calls);
            $post(['domain_id'=>'12']);
            test_assert_same([[10,12,4]], $app->calls);
        } finally {
            $_SESSION = $previousSession;
        }
    },
];
