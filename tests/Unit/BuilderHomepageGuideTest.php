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
            }
            $fixture->pdo->exec("UPDATE websites SET name = 'Changed in another tab' WHERE id = 20");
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
            }
            $fixture->identity->actor = 1;
            foreach (['customer_support_session' => 403, 'admin_customer_preview' => 404] as $key => $blocked) {
                $_SESSION[$key] = ['id' => 10];
                test_assert_same($blocked, homepageGuideRequest($fixture)['status']);
                unset($_SESSION[$key]);
            }
            test_assert_same(403, homepageGuideRequest($fixture, ['_csrf' => null], ['_csrf' => 'section-library-token'])['status']);
            test_assert_same(409, homepageGuideRequest($fixture, ['identity' => '2:1:10:20'])['status']);
            test_assert_same(422, homepageGuideRequest($fixture, ['operation' => 'save'])['status']);
            test_assert_same(422, homepageGuideRequest($fixture, ['design' => ['bakery']])['status']);
            test_assert_same(404, homepageGuideRequest($fixture, ['design_sections' => 'bakery.form,bakery.hero'])['status']);
            $preview = json_decode(homepageGuideRequest($fixture)['body'], true, flags: JSON_THROW_ON_ERROR);
            $open = ['operation' => 'open', 'version' => $preview['version']];
            foreach (["status = 'suspended'", "status = 'active', parent_hold_service_id = 99"] as $change) {
                $fixture->pdo->exec("UPDATE services SET $change WHERE id = 10");
                test_assert_same(404, homepageGuideRequest($fixture)['status']);
                test_assert_same(404, homepageGuideRequest($fixture, $open)['status']);
            }
            $fixture->pdo->exec("UPDATE services SET parent_hold_service_id = NULL WHERE id = 10");
            $fixture->pdo->exec("UPDATE websites SET builder_enrolled = 0 WHERE id = 20");
            test_assert_same(404, homepageGuideRequest($fixture, $open)['status']);
            $fixture->pdo->exec("UPDATE websites SET builder_enrolled = 1 WHERE id = 20");
            test_assert_same($before, $fixture->snapshot());
            $fixture->app->builder()->createPage(1, 10, ['title' => 'Home', 'hero_heading' => 'Another tab'], 1);
            $withPage = $fixture->snapshot();
            test_assert_same(409, homepageGuideRequest($fixture)['status']);
            test_assert_same($withPage, $fixture->snapshot());
        } finally {
            $fixture->close();
        }
    },
];
