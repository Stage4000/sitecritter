<?php

declare(strict_types=1);

use App\Application;
use App\Services\BuilderService;

return [
    'published builder pages render configured social links and sanitize unsafe urls' => static function (): void {
        test_assert_true(class_exists(BuilderService::class), 'BuilderService class is missing.');

        $builder = new BuilderService(new Application(['url' => 'https://platform.example.test']));
        $method = new ReflectionMethod(BuilderService::class, 'renderPageHtml');
        $method->setAccessible(true);

        $html = $method->invoke(
            $builder,
            'Bright Oak Plumbing',
            [
                'id' => 5,
                'name' => 'Bright Oak Plumbing',
                'theme_json' => json_encode([
                    'footer_text' => 'Licensed and insured.',
                    'business_name' => 'Bright Oak Plumbing',
                    'social_links' => [
                        ['label' => 'Facebook', 'url' => 'https://facebook.com/brightoak'],
                        ['label' => 'Instagram', 'url' => 'https://instagram.com/brightoak'],
                    ],
                ], JSON_THROW_ON_ERROR),
            ],
            [
                'id' => 9,
                'title' => 'Home',
                'slug' => '/',
                'seo_title' => '',
                'seo_description' => '',
            ],
            [
                'theme' => ['accent' => '#198754'],
                'sections' => [
                    [
                        'type' => 'hero',
                        'heading' => 'Welcome',
                        'subheading' => 'Trusted local service.',
                        'body' => 'We help homeowners quickly.',
                        'button' => [
                            'label' => 'Request a quote',
                            'url' => 'javascript:alert(1)',
                        ],
                    ],
                    ['type' => 'content', 'heading' => 'About', 'body' => 'About body'],
                    ['type' => 'features', 'heading' => 'Highlights', 'items' => ['Fast response']],
                    ['type' => 'gallery', 'heading' => 'Gallery', 'items' => []],
                    ['type' => 'form', 'enabled' => false],
                ],
            ],
            [
                ['title' => 'Home', 'slug' => '/'],
                ['title' => 'Contact', 'slug' => '/contact'],
            ],
            false
        );

        test_assert_true(str_contains($html, 'Follow us'), 'Expected social links heading to render.');
        test_assert_true(str_contains($html, 'https://facebook.com/brightoak'), 'Expected Facebook link to render.');
        test_assert_true(str_contains($html, 'https://instagram.com/brightoak'), 'Expected Instagram link to render.');
        test_assert_true(str_contains($html, 'href="#"'), 'Expected unsafe hero button URLs to be sanitized.');
        test_assert_true(!str_contains($html, 'javascript:alert(1)'), 'Unsafe URLs should not be rendered.');
    },
    'social footer escapes labels and omits invalid links in preview and published pages' => static function (): void {
        $builder = new BuilderService(new Application(['url' => 'https://platform.example.test']));
        $method = new ReflectionMethod(BuilderService::class, 'renderPageHtml');
        $website = ['id' => 5, 'theme_json' => json_encode(['social_links' => [
            ['label' => '<script>alert("x")</script>', 'url' => 'https://example.com/?a=1&b=2'],
            ['label' => 'Unsafe', 'url' => 'javascript:alert(1)'],
            ['label' => [], 'url' => 'https://example.com'],
        ]], JSON_THROW_ON_ERROR)];
        foreach ([false, true] as $preview) {
            $html = $method->invoke($builder, 'Site', $website, ['id' => 9, 'title' => 'Home'], ['sections' => []], [], $preview);
            test_assert_true(str_contains($html, '&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;'));
            test_assert_true(str_contains($html, 'href="https://example.com/?a=1&amp;b=2" target="_blank" rel="noopener noreferrer"'));
            test_assert_true(!str_contains($html, '<script>'));
            test_assert_true(!str_contains($html, 'javascript:'));
            test_assert_true(!str_contains($html, '>Unsafe<'));
        }
        $html = $method->invoke($builder, 'Site', ['id' => 5], ['id' => 9, 'title' => 'Home'], ['sections' => []], [], false);
        test_assert_true(!str_contains($html, 'Follow us'), 'Existing sites without links must not render an empty social card.');
    },
    'hero links preserve supported destinations and reject unsafe schemes' => static function (): void {
        $builder = new BuilderService(new Application(['url' => 'https://platform.example.test']));
        $method = new ReflectionMethod(BuilderService::class, 'renderHeroSectionHtml');
        foreach (['contact', './contact', '../contact', '?page=2', '/contact', '#contact', 'mailto:hello@example.com', 'tel:+15550102000', 'https://example.com/path', 'http://example.com/path'] as $url) {
            $html = $method->invoke($builder, ['button' => ['url' => $url]], ['title' => 'Home']);
            test_assert_true(str_contains($html, 'href="' . $url . '"'), 'Supported hero URL changed: ' . $url);
        }
        foreach (['javascript:alert(1)', "java\tscript:alert(1)", 'data:text/html,test', '//evil.test', '/\\evil.test', 'https://bad host/path'] as $url) {
            $html = $method->invoke($builder, ['button' => ['url' => $url]], ['title' => 'Home']);
            test_assert_true(str_contains($html, 'href="#"'), 'Unsafe hero URL accepted: ' . $url);
        }
    },
];
