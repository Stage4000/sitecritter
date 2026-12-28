<?php

declare(strict_types=1);

use App\View\BuilderPageOutline;

require_once dirname(__DIR__) . '/Support/PaidAccessFixture.php';

return [
    'Draft outlines report ordered visible section types, not contributed text, private paths or old data' => static function (): void {
        $schema = ['version' => 2, 'hide_from_navigation' => true, 'sections' => [
            ['type' => 'content', 'body' => 'Do not export this'],
            ['type' => 'pricing', 'draft_only' => true],
            ['type' => 'form', 'enabled' => false],
            ['type' => 'content', 'image_url' => 'https://images.example.test/customer.jpg'],
            ['type' => 'form', 'enabled' => true],
        ]];
        $page = [
            'current_revision_id' => '27', 'current_content_json' => json_encode($schema, JSON_THROW_ON_ERROR),
            'published_content_json' => '{"version":2,"sections":[{"type":"gallery"}]}',
        ];
        $outline = BuilderPageOutline::fromPage($page);
        test_assert_true($outline->canCopy());
        test_assert_same(['content', 'content', 'form'], $outline->sections);
        test_assert_same(['content', 'form', 'held', 'unlisted'], $outline->filters());
        test_assert_same(1, $outline->held);
        test_assert_same([1, 4, 5], $outline->positions);
        test_assert_true(!str_contains(serialize($outline), 'customer.jpg'));
        test_assert_true(!str_contains(serialize($outline), 'Do not export'));
        $page['current_content_json'] = json_encode(['version' => 1, 'sections' => [
            ['type' => 'hero', 'heading' => 'Established studio'],
            ['type' => 'content', 'body' => ''],
            ['type' => 'gallery', 'items' => []],
            ['type' => 'form', 'heading' => 'Disabled', 'enabled' => false],
        ]], JSON_THROW_ON_ERROR);
        test_assert_same(['hero'], BuilderPageOutline::fromPage($page)->filters());
        test_assert_same([], BuilderPageOutline::fromPage($page)->positions);
    },

    'Missing, protected or damaged current revisions never advertise copying or fall back to the public snapshot' => static function (): void {
        $access = ['mode' => 'members', 'offer_id' => 1, 'offer_revision' => 2, 'visitor_copy' => 'Private offer'];
        $members = ['version' => 2, 'page_access' => $access, 'sections' => [['type' => 'form', 'enabled' => true]]];
        $page = ['current_revision_id' => 27, 'current_content_json' => json_encode($members, JSON_THROW_ON_ERROR),
            'published_content_json' => '{"version":2,"sections":[{"type":"hero"}]}'];
        $outline = BuilderPageOutline::fromPage($page);
        test_assert_true(!$outline->canCopy());
        test_assert_same(['members'], $outline->filters());
        test_assert_same([], $outline->sections);
        test_assert_same([], $outline->positions);
        test_assert_true(!str_contains(serialize($outline), 'Private offer'));
        foreach ([
            ['current_revision_id' => null], ['current_revision_id' => '01'],
            ['current_content_json' => null], ['current_content_json' => '{}'], ['current_content_json' => 'bad JSON'],
            ['current_content_json' => '{"version":2,"page_access":null,"sections":[]}'],
            ['current_content_json' => '{"version":2,"sections":[{"type":"foreign"}]}'],
            ['current_content_json' => '{"version":2,"sections":[{"type":"hero"},false]}'],
        ] as $override) {
            $unknown = BuilderPageOutline::fromPage($override + $page);
            test_assert_true(!$unknown->canCopy());
            test_assert_same(['unknown'], $unknown->filters());
            test_assert_same([], $unknown->positions);
        }
    },

    'Member draft summaries reflect copy restrictions in the real Builder overview' => static function (): void {
        with_paid_access_fixture(static function (callable $send, PDO $db, object $fixture): void {
            $base = '/services/10/builder';
            $page = $base . '/pages/' . $fixture->homePageId;
            $copy = '/pages/create?copy_page_id=' . $fixture->homePageId;
            $token = ['_csrf' => 'paid-access-fixture'];
            $offer = ['name' => 'Readers', 'price' => '5.00', 'term' => 'once', 'pages' => [(string) $fixture->homePageId],
                'revision' => '0', 'create_key' => str_repeat('f', 32)];
            test_assert_same(302, $send('POST', '/services/10/paid-access/new', $offer + $token)['status']);
            test_assert_same(1, preg_match('/name="access_revision" value="([0-9]+)"/', $send('GET', $page)['body'], $revision));
            $input = ['title' => 'Notebook', 'slug' => '/', 'is_homepage' => '1',
                'hero_heading' => 'Private heading', 'hero_body' => 'Protected draft copy', 'accent_color' => '#347891',
                'access_visibility' => 'members', 'access_offer' => '1', 'access_visitor_copy' => 'Subscriber prompt',
                'access_revision' => $revision[1]];
            test_assert_same(302, $send('POST', $page, $input + $token)['status']);
            $response = $send('GET', $base);
            test_assert_same(200, $response['status']);
            test_assert_true(str_contains($response['body'], 'data-page-features="members"'));
            test_assert_true(str_contains($response['body'], 'Copying is off for protected pages.'));
            foreach ([$copy, 'Private heading', 'Protected draft copy', 'Subscriber prompt'] as $sensitive) {
                test_assert_true(!str_contains($response['body'], $sensitive));
            }
            $create = $send('GET', $base . '/pages/create');
            test_assert_same(200, $create['status']);
            test_assert_same(1, preg_match('/<ul class="visual-page-list">.*?<\\/ul>/s', $create['body'], $list));
            test_assert_true(str_contains($list[0], 'Notebook'));
            test_assert_true(str_contains($list[0], 'Members only'));
            foreach (['data-peek-page="' . $fixture->homePageId . '"', 'Private heading', 'Protected draft copy',
                'Subscriber prompt', 'Another site page', 'External page'] as $omitted) {
                test_assert_true(!str_contains($list[0], $omitted));
            }
            test_assert_true(str_contains($response['body'], $page . '/preview'));
            test_assert_true(!str_contains($send('GET', $base, [], 2)['body'], 'Notebook'));
        });
    },
];
