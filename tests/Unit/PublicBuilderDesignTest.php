<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\HomeController;
use App\Http\Request;
use App\Http\Response;
use App\Services\BuilderPageDesigns;

// No connection, tenant, offer, installed templates or authentication context.
$controller = new HomeController(new Application(['url' => 'https://signup.example.test']));
$preview = static function (mixed $key, array $query = []) use ($controller): array {
    $request = new Request('GET', '/designs/example/preview', $query, [], '', []);
    $request->setRouteParams(['key' => $key]);
    $response = $controller->designPreview($request);
    $read = static fn (string $field) => (new ReflectionProperty(Response::class, $field))->getValue($response);

    return [$read('status'), $read('headers'), $read('body')];
};

return [
    'public design samples render every built-in section without tenant or database context' => static function () use ($preview): void {
        $catalog = BuilderPageDesigns::directory(includeSections: true);
        $summaries = BuilderPageDesigns::directory();
        test_assert_same(array_keys($summaries), array_keys($catalog));
        test_assert_true(count($catalog) >= 13);
        foreach ($catalog as $key => $design) {
            [$status, $headers, $html] = $preview($key);
            test_assert_same(200, $status);
            test_assert_same('noindex', $headers['X-Robots-Tag']);
            test_assert_same('no-referrer', $headers['Referrer-Policy']);
            test_assert_same('private, no-store', $headers['Cache-Control']);
            foreach (["default-src 'none'", "form-action 'none'", "frame-ancestors 'self'", 'sandbox allow-same-origin'] as $rule) {
                test_assert_true(str_contains($headers['Content-Security-Policy'], $rule));
            }
            $sections = BuilderPageDesigns::page($key)['content']['sections'];
            test_assert_same(array_column($sections, 'type'), $design['sections']);
            unset($design['sections']);
            test_assert_same($summaries[$key], $design);
            preg_match_all('/<section data-builder-block data-layout="([^"]+)"/', $html, $layouts);
            test_assert_same(array_column(array_column($sections, 'style'), 'layout'), $layouts[1]);
            test_assert_same(1, substr_count($html, '<h1'));
            test_assert_true(str_contains($html, e($design['title'])));
            test_assert_same(0, preg_match('~<(?:form|script|iframe|embed|object)\b|/uploads/|/services/|_csrf~i', $html));
            preg_match_all('/<img [^>]*src="([^"]+)"/', $html, $images);
            test_assert_true(count($images[1]) > 0);
            foreach ($images[1] as $url) {
                test_assert_same(1, preg_match('~\Ahttps://signup\.example\.test/assets/builder-demos/[a-z-]+\.webp\z~', $url));
                test_assert_true(is_file(dirname(__DIR__, 2) . '/public' . parse_url($url, PHP_URL_PATH)));
            }
            test_assert_true(is_file(dirname(__DIR__, 2) . '/public/assets/builder-demos/start-' . $key . '.webp'));
        }
    },
    'public design samples reject invalid keys and attempts to substitute a site or page' => static function () use ($preview): void {
        foreach ([null, ['flowers'], 7, 'Flowers', '', '%2f', '../flowers', 'flowers/preview', '<bad>', 'missing'] as $key) {
            [$status, , $html] = $preview($key);
            test_assert_same(404, $status);
            test_assert_same('Design unavailable.', $html);
        }
        foreach (['page', 'service_id', 'template_page_id', 'design', 'access_preview'] as $param) {
            test_assert_same(404, $preview('flowers', [$param => '1'])[0]);
        }
    },
];
