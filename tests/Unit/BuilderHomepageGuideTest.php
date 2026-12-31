<?php

declare(strict_types=1);

use App\Services\BuilderHomepagePlan;
use App\Services\BuilderPageDesigns;
use Tests\Support\BuilderSectionLibraryFixture;

require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/BuilderSectionLibraryFixture.php';

function homepageGuideFixture(): BuilderSectionLibraryFixture
{
    $fixture = new BuilderSectionLibraryFixture();
    $fixture->pdo->exec('DELETE FROM website_page_revisions; DELETE FROM website_pages');
    return $fixture;
}

function homepageGuideRequest(BuilderSectionLibraryFixture $fixture, array $changes = [], array $query = []): array
{
    $response = $fixture->dispatch('POST', '/services/10/builder/homepage/prepare', $changes + [
        '_csrf' => 'section-library-token', 'identity' => '1:1:10:20', 'design' => 'bakery',
        'operation' => 'preview', 'personalization' => '{}',
    ], $query);
    test_assert_true(str_starts_with($response['headers']['Cache-Control'], 'private, no-store'));
    return $response;
}

return [
    'Homepage guide round trips every one-page design through the typed stack without rewriting its content' => static function (): void {
        $fixture = homepageGuideFixture();
        try {
            $before = $fixture->snapshot();
            foreach (BuilderPageDesigns::directory() as $key => $design) {
                $context = $fixture->app->builder()->createPageDraftForCustomerService(1, 10, null, $key);
                $result = BuilderHomepagePlan::prepare($context, '1:1:10:20', '{}');
                $draft = $result['draft'];
                test_assert_same($context['block_stack'], $draft['block_stack'], $key);
                test_assert_same($context['editor'], $draft['editor'], $key);
                test_assert_same('Home', $draft['page']['title']);
                test_assert_same('/', $draft['page']['slug']);
                test_assert_same(1, $draft['page']['is_homepage']);
                test_assert_true(is_file(dirname(__DIR__, 2) . "/public/assets/builder-demos/start-$key.webp"));
                $response = homepageGuideRequest($fixture, ['design' => $key]);
                test_assert_same(200, $response['status'], $key);
                $preview = json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR);
                test_assert_same($result['version'], $preview['version']);
                test_assert_same(count($draft['block_stack']), $preview['count']);
                test_assert_true(str_contains($preview['html'], 'id="contact"'));
                test_assert_true(!preg_match('/<(?:script|form|iframe)\b/i', $preview['html']));
            }
            test_assert_same($before, $fixture->snapshot());
        } finally {
            $fixture->close();
        }
    },
    'Guided section edits round trip every offered field and leave all other starter data intact' => static function (): void {
        $fixture = homepageGuideFixture();
        try {
            $before = $fixture->snapshot();
            $types = [];
            foreach (array_keys(BuilderPageDesigns::directory()) as $key) {
                $request = ['design' => $key];
                $preview = json_decode(homepageGuideRequest($fixture, $request)['body'], true, flags: JSON_THROW_ON_ERROR);
                $expected = BuilderPageDesigns::page($key)['content']['sections'];
                $edits = ['source' => $preview['source']];
                foreach ($preview['sections'] as $section) {
                    $i = $section['index'];
                    $types[$section['type']] = true;
                    test_assert_same($expected[$i]['type'], $section['type']);
                    foreach ($section['fields'] as $field) {
                        $id = $field['key'];
                        test_assert_true(!isset($edits[$id]));
                        $path = explode('.', $id);
                        test_assert_same('s' . $i, array_shift($path));
                        $target = &$expected[$i];
                        foreach ($path as $part) $target = &$target[$part];
                        test_assert_same($target, $field['value']);
                        $edits[$id] = $target = 'Mølle ' . count($edits);
                        unset($target);
                    }
                }
                $request['section_edits'] = json_encode($edits, JSON_THROW_ON_ERROR);
                $changed = homepageGuideRequest($fixture, $request);
                test_assert_same(200, $changed['status'], $key);
                $response = json_decode($changed['body'], true, flags: JSON_THROW_ON_ERROR);
                test_assert_true($response['version'] !== $preview['version']);
                test_assert_same($preview['sections'], $response['sections'], 'Restore always uses original examples');
                test_assert_same(409, homepageGuideRequest($fixture, $request + [
                    'operation' => 'open', 'version' => $preview['version'],
                ])['status']);
                $open = homepageGuideRequest($fixture, $request + ['operation' => 'open', 'version' => $response['version']]);
                test_assert_same(200, $open['status']);
                test_assert_same(1, preg_match('/data-stack-input value="([^"]+)"/', $open['body'], $match));
                test_assert_same($expected, json_decode(html_entity_decode($match[1], ENT_QUOTES), true, flags: JSON_THROW_ON_ERROR), $key);
            }
            foreach (['content', 'facts', 'process', 'pricing', 'cards', 'features', 'faq', 'form'] as $kind) {
                test_assert_true(isset($types[$kind]), $kind);
            }
            test_assert_same($before, $fixture->snapshot());
        } finally {
            $fixture->close();
        }
    },
    'Guide binds repeated sections to the exact design and rejects structural edits and invalid choices' => static function (): void {
        $fixture = homepageGuideFixture();
        try {
            $before = $fixture->snapshot();
            $mix = ['design_sections' => 'bakery.hero,bakery.pricing,rooms.pricing,pilates.form'];
            $source = json_decode(homepageGuideRequest($fixture, $mix)['body'], true, flags: JSON_THROW_ON_ERROR);
            $edits = static fn(array $values): array => ['section_edits' => json_encode(
                ['source' => $source['source']] + $values, JSON_THROW_ON_ERROR
            )];
            $price = 's2.plans.0.price';
            $valid = $edits([$price => '£81 & <test>', 's3.choice.options.0' => 'Evening']);
            $changed = homepageGuideRequest($fixture, $mix + $valid);
            test_assert_same(200, $changed['status']);
            $preview = json_decode($changed['body'], true, flags: JSON_THROW_ON_ERROR);
            test_assert_true(str_contains($preview['html'], '£81 &amp; &lt;test&gt;'));
            test_assert_true(!str_contains($preview['html'], '$145'));
            test_assert_true(str_contains($preview['html'], 'Evening'));
            test_assert_same(422, homepageGuideRequest($fixture, $valid + [
                'design_sections' => 'bakery.hero,rooms.pricing,bakery.pricing,pilates.form',
            ])['status']);
            foreach (['{}', '[1]', false, ['source' => $source['source']], str_repeat(' ', 262145)] as $input) {
                test_assert_same(422, homepageGuideRequest($fixture, $mix + ['section_edits' => $input])['status']);
            }
            $later = $edits(['s1.later' => true, 's2.plans.0.price' => '£70']);
            $private = json_decode(homepageGuideRequest($fixture, $mix + $later)['body'], true, flags: JSON_THROW_ON_ERROR);
            test_assert_true(!str_contains($private['html'], 'Country sourdough'));
            test_assert_true(str_contains($private['html'], '£70'));
            $version = $private['version'];
            test_assert_same(409, homepageGuideRequest($fixture, $mix + [
                'operation' => 'open', 'version' => $version,
            ])['status']);
            $opened = homepageGuideRequest($fixture, $mix + $later + ['operation' => 'open', 'version' => $version]);
            test_assert_same(200, $opened['status']);
            test_assert_same(1, preg_match('/data-stack-input value="([^"]+)"/', $opened['body'], $match));
            $stack = json_decode(html_entity_decode($match[1], ENT_QUOTES), true, flags: JSON_THROW_ON_ERROR);
            test_assert_same(true, $stack[1]['draft_only']);
            test_assert_same('Country sourdough', $stack[1]['plans'][0]['heading']);
            foreach (['s0.later', 's3.later', 's4.later', 's1.draft_only'] as $forbidden) {
                test_assert_same(422, homepageGuideRequest($fixture, $mix + $edits([$forbidden => true]))['status']);
            }
            foreach (['s1.later', 's0.heading', 's1.style.layout', 's1.anchor', 's2.plans.0.button.url', 's1.plans.0.featured',
                's2.plans.50.price', 's3.choice.required', 's3.enabled', 's3.choice.options.5', 's3.submit_label'] as $key) {
                test_assert_same(422, homepageGuideRequest($fixture, $mix + $edits([$key => 'No']))['status'], $key);
            }
            foreach ([
                [$price, "   "], [$price, "One\nTwo"], [$price, "\0"], [$price, null], [$price, ['13']],
                [$price, str_repeat('界', 41)], ['s3.choice.options.0', 'morning FLOW'],
                ['s3.choice.options.2', 'Skip this question'], ['s3.choice.label', str_repeat('x', 101)],
            ] as [$key, $value]) {
                $rejected = homepageGuideRequest($fixture, $mix + $edits([$key => $value]));
                test_assert_same(422, $rejected['status']);
                test_assert_same($key, json_decode($rejected['body'], true, flags: JSON_THROW_ON_ERROR)['field']);
            }
            foreach ([
                0 => [0 => 'Morning flow', 3 => 'A different time'],
                1 => [0 => 'Evening', 1 => 'Evening', 2 => 'Other'],
            ] as $offending => $values) {
                $options = [];
                foreach ($values as $index => $text) $options["s3.choice.options.$index"] = $text;
                $error = homepageGuideRequest($fixture, $mix + $edits($options));
                test_assert_same(422, $error['status']);
                test_assert_same("s3.choice.options.$offending", json_decode($error['body'], true, flags: JSON_THROW_ON_ERROR)['field']);
            }
            test_assert_same(403, homepageGuideRequest($fixture, $mix + $valid + ['_csrf' => null])['status']);
            $fixture->identity->actor = 2;
            test_assert_same(404, homepageGuideRequest($fixture, $mix + $valid)['status']);
            test_assert_same($before, $fixture->snapshot());
        } finally {
            $fixture->close();
        }
    },
    'Homepage setup retains mixed sections and style through preview, handoff and stale preview rejection' => static function (): void {
        $fixture = homepageGuideFixture();
        try {
            $before = $fixture->snapshot();
            $edits = [
                'title' => 'Our studio', 'hero_heading' => 'Clay & paper <script>test</script>',
                'hero_body' => 'Join a weekend class.', 'hero_subheading' => '', 'button_label' => 'Call the studio',
                'destination' => 'phone', 'address' => '+1 (202) 555-0100', 'form_heading' => 'Ask about a class',
                'form_intro' => 'Let us know the dates.', 'form_phone' => 'optional', 'form_submit_label' => 'Ask us',
                'form_success_message' => 'We will be in touch.',
            ];
            $request = [
                'design_sections' => 'materials.hero,bakery.pricing,rooms.content,pilates.form',
                'design_style' => 'pine.frame.feature.roomy', 'personalization' => json_encode($edits, JSON_THROW_ON_ERROR),
            ];
            $response = homepageGuideRequest($fixture, $request);
            test_assert_same(200, $response['status']);
            $preview = json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR);
            test_assert_same('1:1:10:20', $preview['identity']);
            test_assert_same(4, $preview['count']);
            test_assert_true(str_contains($preview['html'], 'Clay &amp; paper &lt;script&gt;'));
            test_assert_true(!str_contains($preview['html'], '<script>test</script>'));
            $open = ['operation' => 'open', 'version' => $preview['version']] + $request;
            $check = ['operation' => 'check'] + $open;
            $checked = homepageGuideRequest($fixture, $check);
            test_assert_same(200, $checked['status']);
            test_assert_same(['identity' => '1:1:10:20', 'version' => $preview['version']],
                json_decode($checked['body'], true, flags: JSON_THROW_ON_ERROR));
            test_assert_same($before, $fixture->snapshot());
            $opened = homepageGuideRequest($fixture, $open);
            test_assert_same(200, $opened['status']);
            test_assert_true(str_contains($opened['body'], 'action="/services/10/builder/pages"'));
            test_assert_same(1, preg_match('/data-stack-input value="([^"]+)"/', $opened['body'], $match));
            $blocks = json_decode(html_entity_decode($match[1], ENT_QUOTES), true, flags: JSON_THROW_ON_ERROR);
            $original = BuilderPageDesigns::page('bakery', $request['design_sections'], $request['design_style'])['content']['sections'];
            test_assert_same(array_slice($original, 1, 2), array_slice($blocks, 1, 2));
            test_assert_same($original[3]['choice'], $blocks[3]['choice']);
            test_assert_same($original[0]['style'], $blocks[0]['style']);
            test_assert_same($edits['hero_heading'], $blocks[0]['heading']);
            test_assert_same('tel:+12025550100', $blocks[0]['button']['url']);
            test_assert_same(true, $blocks[3]['collect_phone']);
            test_assert_same($edits['form_success_message'], $blocks[3]['success_message']);
            foreach ([['version' => ''], ['version' => [$preview['version']]], ['version' => true],
                ['version' => str_repeat('0', 64)], ['design_style' => ''], ['personalization' => '{}']] as $stale) {
                test_assert_same(409, homepageGuideRequest($fixture, $stale + $open)['status']);
                test_assert_same(409, homepageGuideRequest($fixture, $stale + $check)['status']);
            }
            $fixture->pdo->exec("UPDATE websites SET name = 'Changed in another tab' WHERE id = 20");
            test_assert_same(409, homepageGuideRequest($fixture, $check)['status']);
            test_assert_same(409, homepageGuideRequest($fixture, $open)['status']);
            test_assert_same($before, $fixture->snapshot());
        } finally {
            $fixture->close();
        }
    },
    'Homepage setup rejects malformed text, untrusted destinations and arbitrary schema fields' => static function (): void {
        $fixture = homepageGuideFixture();
        try {
            $before = $fixture->snapshot();
            foreach ([
                ['hero_heading' => '   '], ['title' => "Page\nname"], ['form_heading' => ['object']],
                ['button_label' => str_repeat('é', 61)], ['form_phone' => 'required'], ['form_intro' => "\0"],
                ['button_url' => 'javascript:alert(1)'], ['address' => 'https://unrequested.invalid'],
                ['destination' => 'email', 'address' => 'mail@example.com?subject=hi'],
                ['destination' => 'phone', 'address' => '1234'],
                ['destination' => 'web', 'address' => 'http://example.com'],
                ['destination' => 'web', 'address' => 'https://user:password@example.com/'],
                ['destination' => 'web', 'address' => 'javascript:alert(1)'],
                ['block_stack' => []], ['is_homepage' => '0'], ['design' => 'pilates'],
            ] as $input) {
                $response = homepageGuideRequest($fixture, ['personalization' => json_encode($input, JSON_THROW_ON_ERROR)]);
                test_assert_same(422, $response['status']);
                test_assert_true(!str_contains($response['body'], 'password'));
            }
            foreach (['[]', null, 42, 'null', '{', str_repeat(' ', 65537)] as $payload) {
                test_assert_same(422, homepageGuideRequest($fixture, ['personalization' => $payload])['status']);
            }
            $context = $fixture->app->builder()->createPageDraftForCustomerService(1, 10, null, 'flowers');
            foreach (['email' => 'studio+events@example.org', 'web' => 'https://example.org/book?a=1&b=2'] as $type => $address) {
                $fields = json_encode(['destination' => $type, 'address' => $address], JSON_THROW_ON_ERROR);
                $draft = BuilderHomepagePlan::prepare($context, '1:1:10:20', $fields)['draft'];
                $expected = ($type === 'email' ? 'mailto:' : '') . $address;
                test_assert_same($expected, $draft['block_stack'][0]['button']['url']);
                test_assert_same($expected, $draft['editor']['button_url']);
            }
            test_assert_same($before, $fixture->snapshot());
        } finally {
            $fixture->close();
        }
    },
    'Homepage preparation is direct owner only, POST body only and limited to empty active Builder sites' => static function (): void {
        $fixture = homepageGuideFixture();
        try {
            $before = $fixture->snapshot();
            foreach ([null, 2, 3] as $actor) {
                $fixture->identity->actor = $actor;
                test_assert_same(404, homepageGuideRequest($fixture)['status']);
                test_assert_same(404, homepageGuideRequest($fixture, ['operation' => 'check'])['status']);
            }
            $fixture->identity->actor = 1;
            foreach (['customer_support_session' => 403, 'admin_customer_preview' => 404] as $key => $blocked) {
                foreach (['preview', 'check', 'open'] as $operation) {
                    // A refused request may clear expired support state. Start each operation in that mode.
                    $_SESSION[$key] = ['id' => 10];
                    test_assert_same($blocked, homepageGuideRequest($fixture, ['operation' => $operation])['status']);
                    unset($_SESSION[$key]);
                }
            }
            test_assert_same(403, homepageGuideRequest($fixture, ['_csrf' => null], ['_csrf' => 'section-library-token'])['status']);
            test_assert_same(409, homepageGuideRequest($fixture, ['identity' => '2:1:10:20'])['status']);
            test_assert_same(403, homepageGuideRequest($fixture, ['operation' => 'check', '_csrf' => null])['status']);
            test_assert_same(409, homepageGuideRequest($fixture, ['operation' => 'check', 'identity' => '2:1:10:20'])['status']);
            test_assert_same(422, homepageGuideRequest($fixture, ['operation' => 'save'])['status']);
            test_assert_same(422, homepageGuideRequest($fixture, ['design' => ['bakery']])['status']);
            test_assert_same(404, homepageGuideRequest($fixture, ['design_sections' => 'bakery.form,bakery.hero'])['status']);
            $preview = json_decode(homepageGuideRequest($fixture)['body'], true, flags: JSON_THROW_ON_ERROR);
            $open = ['operation' => 'open', 'version' => $preview['version']];
            $check = ['operation' => 'check'] + $open;
            foreach (["status = 'suspended'", "status = 'active', parent_hold_service_id = 99"] as $change) {
                $fixture->pdo->exec("UPDATE services SET $change WHERE id = 10");
                test_assert_same(404, homepageGuideRequest($fixture)['status']);
                test_assert_same(404, homepageGuideRequest($fixture, $open)['status']);
                test_assert_same(404, homepageGuideRequest($fixture, $check)['status']);
            }
            $fixture->pdo->exec("UPDATE services SET parent_hold_service_id = NULL WHERE id = 10");
            $fixture->pdo->exec("UPDATE websites SET builder_enrolled = 0 WHERE id = 20");
            test_assert_same(404, homepageGuideRequest($fixture, $open)['status']);
            test_assert_same(404, homepageGuideRequest($fixture, $check)['status']);
            $fixture->pdo->exec("UPDATE websites SET builder_enrolled = 1 WHERE id = 20");
            test_assert_same($before, $fixture->snapshot());
            $fixture->app->builder()->createPage(1, 10, ['title' => 'Home', 'hero_heading' => 'Another tab'], 1);
            $withPage = $fixture->snapshot();
            test_assert_same(409, homepageGuideRequest($fixture)['status']);
            test_assert_same(409, homepageGuideRequest($fixture, $check)['status']);
            test_assert_same(409, homepageGuideRequest($fixture, $open)['status']);
            test_assert_same($withPage, $fixture->snapshot());
        } finally {
            $fixture->close();
        }
    },
];
