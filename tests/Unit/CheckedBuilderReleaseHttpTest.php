<?php

declare(strict_types=1);

use App\Hosting\CheckedBuilderReleaseHttp;
use App\Http\Response;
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
];
