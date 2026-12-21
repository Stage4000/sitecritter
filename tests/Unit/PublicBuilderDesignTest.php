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
        test_assert_true(count($catalog) >= 16);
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
    'every starter section maps to one real preview tile and retains its typed content' => static function () use ($preview): void {
        $choices = BuilderPageDesigns::choices();
        $sheet = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/design-sections.css');
        $tiles = dirname(__DIR__, 2) . '/public/assets/design-sections.webp';
        test_assert_same('image/webp', getimagesize($tiles)['mime']);
        $all = [];
        foreach (BuilderPageDesigns::directory(true) as $key => $design) {
            $ids = array_map(static fn (string $role): string => $key . '.' . $role, $design['sections']);
            $page = BuilderPageDesigns::page($key);
            $selection = implode(',', $ids);
            test_assert_same($page, BuilderPageDesigns::page($key, $selection));
            [$status, , $html] = $preview($key, ['design_sections' => $selection]);
            test_assert_same(200, $status);
            test_assert_same($preview($key)[2], $html);
            foreach ($ids as $i => $id) {
                $all[] = $id;
                $block = $page['content']['sections'][$i];
                test_assert_same($block['heading'], $choices[$id]['heading']);
                test_assert_same($block['style']['layout'], $choices[$id]['style']['layout']);
                test_assert_same(1, substr_count($sheet, '[data-swatch="' . $id . '"]'));
            }
        }
        test_assert_same(array_keys($choices), $all);
    },
    'public section mixes accept only bounded catalog IDs with one opening and one final contact form' => static function () use ($preview): void {
        $body = array_values(array_filter(array_keys(BuilderPageDesigns::choices()),
            static fn (string $id): bool => !str_ends_with($id, '.hero') && !str_ends_with($id, '.form')));
        $maximum = \App\Services\BuilderBlockStack::MAX_BLOCKS;
        $selection = static fn (int $count): string => 'stay.hero,' . implode(',', array_slice($body, 0, $count - 2)) . ',rooms.form';
        foreach (['rooms.hero,stay.form', $selection($maximum)] as $ids) {
            [$status, $headers, $html] = $preview('stay', ['design_sections' => $ids]);
            test_assert_same(200, $status);
            test_assert_same('private, no-store', $headers['Cache-Control']);
            test_assert_same(1, substr_count($html, '<h1'));
            test_assert_same(count(explode(',', $ids)), substr_count($html, '<section data-builder-block'));
            test_assert_same(0, preg_match('~<(?:form|script|iframe|embed|object)\b|/uploads/|/services/|_csrf~i', $html));
        }
        foreach ([null, 1, [], ['surf.hero'], '', str_repeat('a', 1025), $selection($maximum + 1),
            'studio.hero', 'stay.form,rooms.hero', 'stay.hero,surf.pricing', 'stay.content,surf.form',
            'surf.hero,stay.form,surf.form', 'surf.hero,stay.hero,stay.form', 'stay.hero,rooms.content,rooms.content,stay.form',
            'stay.hero,studio.pricing,rooms.form', 'stay.hero,1.content,stay.form', 'stay.hero,../stay.faq,stay.form',
            'surf.hero, surf.faq,surf.form', 'surf.hero,stay.faq.x,stay.form', 'surf.hero,,surf.form',
            'surf.hero,https://other.example,rooms.form', 'surf.hero,<script>,rooms.form'] as $ids) {
            [$status, , $html] = $preview('surf', ['design_sections' => $ids]);
            test_assert_same(404, $status);
            test_assert_same('Design unavailable.', $html);
        }
        test_assert_same(404, $preview('stay', ['design_sections' => 'stay.hero,stay.form', 'service_id' => 10])[0]);
    },
    'sample styles require exact catalog keys, with or without a selection' => static function () use ($preview): void {
        $style = 'ruby.frame.base.roomy';
        $sections = ['design_sections' => 'flowers.hero,surf.pricing,rooms.form'];
        foreach ([['design_style' => $style], $sections + ['design_style' => $style], ['design_style' => $style] + $sections] as $query) {
            [$status, $headers, $html] = $preview('flowers', $query);
            test_assert_same(200, $status);
            test_assert_same('private, no-store', $headers['Cache-Control']);
            test_assert_true(str_contains($html, 'data-design-style="' . $style . '"'));
            test_assert_true(str_contains($html, '--accent: #b31934;'));
            test_assert_same(0, preg_match('~<(?:form|script|iframe|object)|/services/|_csrf~i', $html));
        }
        foreach ([null, [], 1, [$style], '', 'base.base.base.base', 'ruby', $style . '.base',
            'ruby.frame.roomy.base', 'base.red.base.base', 'Ruby.frame.base.roomy', ' ' . $style,
            '#ba1515.base.base.base', 'url(x).base.base.base', str_repeat('x', 1024)] as $bad) {
            test_assert_same(404, $preview('flowers', $sections + ['design_style' => $bad])[0]);
        }
        foreach (['design_sections' => [], 'site_id' => '1', 'template_page_id' => 2] as $field => $value) {
            test_assert_same(404, $preview('flowers', ['design_style' => $style, $field => $value])[0]);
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
