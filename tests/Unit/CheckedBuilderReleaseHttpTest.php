<?php

declare(strict_types=1);

use App\Application;
use App\Database\Database;
use App\Hosting\CheckedBuilderReleaseHttp;
use App\Http\Response;
use App\Services\BuilderRedirectPublication;
use App\Services\ManagedPathRegistry;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'admitted checked release HTTP responds with exact current bytes and safe request semantics' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $handler = new CheckedBuilderReleaseHttp($fixture->publication);
            $inspect = static function (Response $response): array {
                $status = new ReflectionProperty(Response::class, 'status');
                $headers = new ReflectionProperty(Response::class, 'headers');
                $body = new ReflectionProperty(Response::class, 'body');
                return [$status->getValue($response), $headers->getValue($response), $body->getValue($response)];
            };
            $host = 'site.customer-1.invalid';
            $request = static fn (string $target, string $method = 'GET'): array => $inspect($handler->respond(1, 10, $host, $method, $target));
            $reject = static function (array $response, int $status = 404): void {
                test_assert_same($status, $response[0]);
                test_assert_same('no-store', $response[1]['Cache-Control']);
                test_assert_true(!isset($response[1]['Location']));
                test_assert_same('', $response[2]);
            };
            $reject($request('/'));
            $fixture->publication->save(1, 10, 1, $fixture->revision(), '/old/ -> /contact', []);
            $original = $fixture->publish();
            $artifact = $fixture->publication->selected(1, 10);
            [$status, $headers, $html] = $request('/contact/?r=1');
            test_assert_same(200, $status);
            test_assert_same($artifact['files']['contact/index.html'], $html);
            test_assert_same(['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff',
                'Content-Type' => 'text/html; charset=UTF-8', 'Content-Length' => (string) strlen($html)], $headers);
            test_assert_same([200, $headers, ''], $request('/contact/', 'HEAD'));
            test_assert_same($artifact['files']['sitemap.xml'], $request('/sitemap.xml')[2]);
            test_assert_same('https://' . $host . '/contact/?r=1', $request('/contact?r=1')[1]['Location']);
            $expected = 'https://' . $host . '/contact/?ref=summer%20guide&view=compact';
            test_assert_same($expected, $request('/contact?ref=summer%20guide&view=compact')[1]['Location']);
            test_assert_same($expected, $request('/contact?ref=summer%20guide&view=compact', 'HEAD')[1]['Location']);

            foreach (['/old', '/old/?r=1'] as $source) {
                [$status, $headers, $body] = $request($source);
                test_assert_same(308, $status);
                test_assert_same('https://' . $host . '/contact/', $headers['Location']);
                test_assert_same('no-store', $headers['Cache-Control']);
                test_assert_same('', $body);
            }
            foreach (['/legacy.html', '/index.php', '/contact/index.html', '/old//', '//old', '/%6Fld/', '/old%2f',
                '/a/../old', '/old#fragment', " /old", "https://$host/old"] as $invalid) {
                $reject($request($invalid));
            }
            $reject($request('/old/', 'POST'), 405);
            test_assert_same('GET, HEAD', $request('/old/', 'OPTIONS')[1]['Allow']);
            $reject($inspect($handler->respond(1, 10, 'other.customer-2.invalid', 'GET', '/old/')));
            $reject($inspect($handler->respond(2, 10, $host, 'GET', '/old/')));

            $fixture->rename();
            $fixture->publication->save(1, 10, 1, $fixture->revision(), "/old -> /reach\n/contact/ -> /reach", []);
            test_assert_same($html, $request('/contact/')[2]);
            $fixture->publish();
            test_assert_same('https://' . $host . '/reach/', $request('/contact/')[1]['Location']);
            $fixture->publication->withdraw(1, 10, 1, $fixture->revision());
            foreach (['/', '/old/', '/sitemap.xml', '/reach/'] as $route) {
                $reject($request($route));
            }
            $fixture->publication->rollback(1, 10, 1, $fixture->revision(), $original);
            test_assert_same($html, $request('/contact/')[2]);
            $reject($request('/reach/'));
            $pdo = $fixture->app->db()->pdo();
            $pdo->exec("UPDATE domains SET status = 'pending_dns' WHERE service_id = 10");
            $reject($request('/old/'));
            $pdo->exec("UPDATE domains SET status = 'dns_ready' WHERE service_id = 10");
            $q = $pdo->prepare("UPDATE website_builder_releases SET payload_json = '{}' WHERE id = :id");
            $q->execute(['id' => $original]);
            $reject($request('/contact/'));
            $reject($request('/old/'));
        } finally {
            $source = $fixture->source;
            unset($fixture, $handler, $request, $pdo, $q);
            gc_collect_cycles();
            $source->cleanup();
        }
    },
    'checked release delivery is independent of editor data and rejects an oversized record before decoding' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $fixture->publication->save(1, 10, 1, $fixture->revision(), '/old -> /contact', []);
            $id = $fixture->publish();
            $original = $fixture->publication->selectedHttpDelivery(1, 10);
            $pdo = $fixture->app->db()->pdo();
            $pdo->exec("UPDATE website_redirect_drafts SET rules_text = 'unsaved text', omitted_json = 'invalid',
                revision = revision + 1 WHERE website_id = 20");
            $pdo->exec('DROP TABLE website_pages; DROP TABLE website_page_revisions; DROP TABLE website_assets;
                DROP TABLE website_form_submissions; DROP TABLE templates; DROP TABLE template_pages; DROP TABLE import_jobs');
            test_assert_same($original, $fixture->publication->selectedHttpDelivery(1, 10));

            $tooLarge = $pdo->prepare('UPDATE website_builder_releases SET payload_json = zeroblob(18874369)
                WHERE website_id = 20 AND id = :id');
            $tooLarge->execute(['id' => $id]);
            test_assert_throws(fn () => $fixture->publication->selectedHttpDelivery(1, 10), RuntimeException::class, 'size bound');
        } finally {
            $source = $fixture->source;
            unset($fixture, $pdo, $tooLarge);
            gc_collect_cycles();
            $source->cleanup();
        }
    },
    'checked release delivery rechecks its complete site profile and selection revision' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $first = $fixture->publish();
            $fixture->rename();
            $second = $fixture->publish();
            $rollback = static fn (string $id) => $fixture->publication->rollback(1, 10, 1, $fixture->revision(), $id);
            $rollback($first);
            $registry = new class implements ManagedPathRegistry {
                public ?Closure $afterRead = null;
                public function rootsForService(int $serviceId, int $customerId): array
                {
                    if ($this->afterRead !== null) {
                        $change = $this->afterRead;
                        $this->afterRead = null;
                        $change();
                    }
                    return [];
                }
            };
            $app = new class ($fixture->app, $registry) extends Application {
                public function __construct(private readonly Application $source, ManagedPathRegistry $registry)
                {
                    parent::__construct($source->config(), managedPathRegistry: $registry);
                }
                public function db(): Database { return $this->source->db(); }
            };
            $publication = new BuilderRedirectPublication($app);
            $read = static fn () => $publication->selectedHttpDelivery(1, 10);
            test_assert_same($first, $read()['artifact']['id']);
            $registry->afterRead = static fn () => $rollback($second);
            test_assert_throws($read, RuntimeException::class, 'authority changed');
            test_assert_same($second, $read()['artifact']['id']);
            $registry->afterRead = static function () use ($rollback, $first, $second): void {
                $rollback($first);
                $rollback($second);
            };
            test_assert_throws($read, RuntimeException::class, 'authority changed');
            test_assert_same($second, $read()['artifact']['id']);

            $pdo = $app->db()->pdo();
            foreach ([
                ["UPDATE customers SET status = 'suspended' WHERE id = 1", "UPDATE customers SET status = 'active' WHERE id = 1"],
                ['UPDATE websites SET builder_enrolled = 0 WHERE id = 20', 'UPDATE websites SET builder_enrolled = 1 WHERE id = 20'],
                ['UPDATE plans SET builder_enabled = 0 WHERE id = 1', 'UPDATE plans SET builder_enabled = 1 WHERE id = 1'],
                ['UPDATE services SET customer_id = 2 WHERE id = 10', 'UPDATE services SET customer_id = 1 WHERE id = 10'],
                ['UPDATE services SET parent_hold_service_id = 99 WHERE id = 10', 'UPDATE services SET parent_hold_service_id = NULL WHERE id = 10'],
                ["UPDATE services SET suspension_reason = 'manual hold' WHERE id = 10", 'UPDATE services SET suspension_reason = NULL WHERE id = 10'],
                ["UPDATE domains SET domain_name = 'other.customer-2.invalid' WHERE id = 1", "UPDATE domains SET domain_name = 'site.customer-1.invalid' WHERE id = 1"],
                ["UPDATE websites SET publish_status = 'draft' WHERE id = 20", "UPDATE websites SET publish_status = 'published' WHERE id = 20"],
            ] as [$revoke, $restore]) {
                $registry->afterRead = static fn () => $pdo->exec($revoke);
                test_assert_throws($read, RuntimeException::class, 'delivery');
                test_assert_throws($read, RuntimeException::class);
                $pdo->exec($restore);
                test_assert_same($second, $read()['artifact']['id']);
            }
            $selected = $read();
            $pdo->beginTransaction();
            test_assert_same($selected, $publication->selectedDelivery(1, 10));
            test_assert_throws($read, RuntimeException::class, 'fresh primary reads');
            test_assert_true($pdo->inTransaction());
            $pdo->rollBack();
        } finally {
            $source = $fixture->source;
            unset($fixture, $pdo, $app, $registry, $publication, $read, $rollback);
            gc_collect_cycles();
            $source->cleanup();
        }
    },
];
