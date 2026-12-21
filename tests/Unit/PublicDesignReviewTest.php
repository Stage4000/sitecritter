<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\HomeController;
use App\Http\Request;
use App\Http\Response;
use App\Services\BuilderPageDesigns;

// A shared sample must be readable without an identity, a service or a database.
$controller = new HomeController(new Application(['paths' => ['views' => dirname(__DIR__, 2) . '/views']]));
$review = static function (mixed $key, array $query = []) use ($controller): array {
    $request = new Request('GET', '/designs/example/review', $query, [], '', []);
    $request->setRouteParams(['key' => $key]);
    $response = $controller->designReview($request);
    $read = static fn (string $field) => (new ReflectionProperty(Response::class, $field))->getValue($response);

    return [$read('status'), $read('headers'), $read('body')];
};

return [
    'layout review shows the exact catalog outline in an isolated read-only sample' => static function () use ($review): void {
        $seen = [];
        foreach (BuilderPageDesigns::directory() as $key => $design) {
            [$status, $headers, $html] = $review($key);
            test_assert_same(200, $status);
            test_assert_same('noindex', $headers['X-Robots-Tag']);
            test_assert_same('no-referrer', $headers['Referrer-Policy']);
            test_assert_same('private, no-store', $headers['Cache-Control']);
            $policy = $headers['Content-Security-Policy'];
            foreach (["default-src 'none'", "frame-src 'self'", "frame-ancestors 'none'", "form-action 'none'", "base-uri 'none'"] as $rule) {
                test_assert_true(str_contains($policy, $rule));
            }
            test_assert_same(1, preg_match("/script-src 'self' 'nonce-([^']+)'/", $policy, $match));
            test_assert_true(!isset($seen[$match[1]]));
            $seen[$match[1]] = true;
            preg_match_all('/<script(?![^>]*\bsrc=)[^>]*>/', $html, $scripts);
            test_assert_true(count($scripts[0]) > 0);
            foreach ($scripts[0] as $script) {
                test_assert_true(str_contains($script, 'nonce="' . $match[1] . '"'));
            }
            test_assert_same(1, substr_count($html, '<iframe '));
            test_assert_true(str_contains($html, 'src="/designs/' . $key . '/preview" sandbox="allow-same-origin" referrerpolicy="no-referrer"'));
            test_assert_true(str_contains($html, 'data-use-sample="' . $key . '" hidden'));
            test_assert_true(str_contains($html, '<h1>' . e($design['title']) . '</h1>'));
            test_assert_same(0, preg_match('~<(?:form|object|embed)\b|/uploads/|/services/|_csrf|/checkout~i', $html));
            $sections = BuilderPageDesigns::page($key)['content']['sections'];
            preg_match_all('/data-review-section="([^"]+)"/', $html, $layouts);
            test_assert_same(array_column(array_column($sections, 'style'), 'layout'), $layouts[1]);
            foreach ($sections as $section) {
                test_assert_true(str_contains($html, '<span>' . e($section['heading']) . '</span>'));
            }
        }
    },
    'layout review preserves mixed sections and style without touching the visitor session' => static function () use ($review): void {
        $prior = $_SESSION ?? null;
        try {
            $_SESSION = ['user_id' => 981, 'flash' => ['success' => 'Private review test message']];
            $before = $_SESSION;
            $sections = 'bakery.hero,surf.pricing,vinyl.facts,stay.content,flowers.form';
            $style = 'pine.bands.editorial.roomy';
            [$status, , $html] = $review('bakery', ['design_style' => $style, 'design_sections' => $sections]);
            test_assert_same(200, $status);
            test_assert_same($before, $_SESSION);
            test_assert_true(!str_contains($html, 'Private review test message'));
            $suffix = '?design_sections=' . rawurlencode($sections) . '&amp;design_style=' . $style;
            test_assert_true(str_contains($html, 'data-review="/designs/bakery/review' . $suffix . '"'));
            test_assert_true(str_contains($html, 'src="/designs/bakery/preview' . $suffix . '"'));
            test_assert_true(str_contains($html, 'data-use-sample="bakery:' . $sections . '~' . $style . '"'));
            test_assert_true(str_contains($html, '>Botanical</span>'));
        } finally {
            if ($prior === null) {
                unset($_SESSION);
            } else {
                $_SESSION = $prior;
            }
        }
    },
    'layout review rejects stale and private inputs without reflecting them or substituting defaults' => static function () use ($review): void {
        $secret = 'PRIVATE-VALUE';
        foreach ([
            [$secret, []], [null, []], [['flowers'], []],
            ['flowers', ['plan' => '22']], ['flowers', ['token' => $secret]],
            ['flowers', ['service' => '9']], ['flowers', ['next' => '/' . $secret]],
            ['flowers', ['design_sections' => ['flowers.hero', 'flowers.form']]],
            ['flowers', ['design_style' => ['pine.bands.editorial.roomy']]],
            ['flowers', ['design_style' => '']], ['flowers', ['design_style' => $secret]],
            ['flowers', ['design_sections' => '']], ['flowers', ['design_sections' => 'flowers.hero']],
            ['flowers', ['design_sections' => 'flowers.form,flowers.hero']],
            ['flowers', ['design_sections' => 'flowers.hero,surf.pricing,surf.pricing,flowers.form']],
            ['flowers', ['design_sections' => 'flowers.hero,retired.facts,flowers.form']],
            ['flowers', ['design_sections' => 'flowers.hero,flowers.form,stay.content']],
        ] as [$key, $query]) {
            [$status, $headers, $html] = $review($key, $query);
            test_assert_same(404, $status);
            test_assert_same('private, no-store', $headers['Cache-Control']);
            test_assert_true(str_contains($html, 'href="/#page-designs"'));
            foreach ([$secret, '<iframe', '<script', 'data-use-sample', 'data-design-review-link'] as $forbidden) {
                test_assert_true(!str_contains($html, $forbidden));
            }
        }
    },
];
