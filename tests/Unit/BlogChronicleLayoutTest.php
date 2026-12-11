<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/BlogStructuredBodyFixture.php';

function blog_chronicle_seed(Tests\Support\BlogStructuredBodyFixture $fixture): void
{
    foreach ([
        ['The workshop behind every repair', 'workshop-repair', true],
        ['A field guide to choosing materials', 'materials-field-guide', false],
        ['What clients ask before we start', 'before-we-start', true],
    ] as [$title, $slug, $cover]) {
        $input = array_replace($fixture->input(), [
            'title' => $title,
            'slug' => $slug,
            'summary' => 'An original story about the decisions behind our work.',
            'asset_id' => $cover ? '1' : '',
            'alt_text' => $cover ? 'A close view of the workshop' : '',
        ]);
        test_assert_same(302, $fixture->dispatch('POST', '/services/10/articles/new', $input)['status']);
    }
}

return [
    'Chronicle is a saved, private, tenant-scoped Blog layout with mixed cover availability' => static function (): void {
        $fixture = new Tests\Support\BlogStructuredBodyFixture();
        try {
            blog_chronicle_seed($fixture);
            $path = '/services/10/builder/blog-layout';
            $saved = $fixture->dispatch('POST', $path, [
                '_csrf' => 'structured-blog-token', 'layout_identity' => '1:1:10:20',
                'revision' => '0', 'layout' => 'chronicle', 'show_details' => '1',
            ]);
            test_assert_same(303, $saved['status']);
            test_assert_same(['layout' => 'chronicle', 'showDetails' => true, 'revision' => 1],
                $fixture->app->blog()->workspace(1, 10, includeLayout: true)['blogLayout']);
            $before = $fixture->state();
            $index = $fixture->dispatch('GET', $path . '/preview');
            test_assert_same(200, $index['status']);
            test_assert_same(3, substr_count($index['body'], 'class="blog-card-copy"'));
            test_assert_same(2, substr_count($index['body'], 'class="blog-card-photo"'));
            test_assert_true(str_contains($index['body'], 'blog-index-chronicle'));
            test_assert_true(strpos($index['body'], 'What clients ask before we start') < strpos($index['body'], 'A field guide to choosing materials'));
            $article = $fixture->dispatch('GET', '/services/10/articles/1/preview');
            test_assert_true(str_contains($article['body'], 'blog-article-chronicle'));
            test_assert_true(str_contains($article['body'], 'blog-chronicle-intro'));
            test_assert_same($before, $fixture->state());
            $fixture->source->actor = 2;
            test_assert_same(404, $fixture->dispatch('GET', $path . '/preview')['status']);
        } finally { $fixture->close(); }
    },
    'Chronicle checked output preserves the exact editorial layout after later private edits' => static function (): void {
        $fixture = new Tests\Support\BlogStructuredBodyFixture();
        try {
            blog_chronicle_seed($fixture);
            $fixture->app->blog()->saveLayout(1, 10, 0, 'chronicle', true, 1);
            foreach ([1, 2] as $articleId) {
                $candidate = $fixture->source->blog->prepare(1, 10, 1, $articleId, 1);
                $fixture->source->blog->select(1, 10, 1, $articleId, 1, $candidate['generation'], $candidate['id']);
            }
            $selected = $fixture->source->blog->selectedDelivery(1, 10);
            test_assert_true($selected !== null);
            $manifest = json_decode($selected['manifestJson'], true, 512, JSON_THROW_ON_ERROR);
            test_assert_same('chronicle', $manifest['appearance']['layout']['layout']);
            test_assert_same(4, $manifest['format']);
            $index = $selected['files']['blog/index.html'];
            test_assert_true(str_contains($index, 'blog-index blog-index-chronicle'));
            test_assert_same(2, substr_count($index, 'class="blog-card-copy"'));
            test_assert_same(1, substr_count($index, 'class="blog-card-photo"'));
            test_assert_true(strpos($index, 'A field guide to choosing materials') < strpos($index, 'The workshop behind every repair'));
            test_assert_true(!str_contains($index, '/uploads/'));
            foreach ($manifest['topics'] as $path => $topic) {
                test_assert_true(str_contains($selected['files'][ltrim($path, '/') . 'index.html'], 'blog-index blog-index-chronicle'));
            }
            $article = $selected['files']['blog/workshop-repair/index.html'];
            test_assert_true(str_contains($article, '<article class="blog-article-chronicle">'));
            test_assert_true(str_contains($article, 'class="article-body-structured"'));
            test_assert_true(str_contains($article, '&lt;script&gt;private()&lt;/script&gt;'));
            $fixture->app->blog()->saveLayout(1, 10, 1, 'reading', false, 1);
            test_assert_same($selected, $fixture->source->blog->selectedDelivery(1, 10));
            test_assert_same([], $fixture->state()['jobs']);
        } finally { $fixture->close(); }
    },
];
