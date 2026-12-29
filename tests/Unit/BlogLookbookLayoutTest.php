<?php

declare(strict_types=1);

use App\Services\BlogLookbookLayout;
use Tests\Support\BlogStructuredBodyFixture;

require_once dirname(__DIR__) . '/Support/BlogStructuredBodyFixture.php';

return [
    'A chosen private story survives native layout save even beyond the first page, without accepting other sites or gaps' => static function (): void {
        $fixture = new BlogStructuredBodyFixture();
        try {
            $blog = $fixture->app->blog();
            for ($id = 1; $id <= 29; ++$id) {
                $blog->saveDraft(1, 10, null, [
                    'title'=>'Study ' . $id, 'slug'=>'study-' . $id, 'summary'=>'Short text ' . $id,
                    'body'=>'The whole draft stays out of layout settings.',
                ], 0, 1);
            }
            $layout = '/services/10/builder/blog-layout';
            $story = ['story'=>'3'];
            $before = $fixture->state();
            $fields = [
                '_csrf'=>'structured-blog-token', 'layout_identity'=>'1:1:10:20',
                'revision'=>'0', 'layout'=>'lookbook', 'show_details'=>'1',
            ];
            $view = $fixture->dispatch('GET', $layout, [], $story);
            test_assert_same(200, $view['status']);
            test_assert_true(str_contains($view['body'], 'action="' . $layout . '?story=3"'));
            test_assert_true(str_contains($view['body'], 'value="story" checked'));
            test_assert_true(str_contains($view['body'], 'Study 3'));
            test_assert_true(str_contains($view['body'], 'Study 2'));
            test_assert_true(!str_contains($view['body'], 'Study 29'));
            test_assert_true(!str_contains($view['body'], 'The whole draft'));
            foreach (['0', '-7', '30', '3#', (string) PHP_INT_MAX, '9999999999999999999999', ['3']] as $invalid) {
                $response = $fixture->dispatch('GET', $layout, [], ['story'=>$invalid]);
                test_assert_same(404, $response['status']);
                test_assert_true(!str_contains($response['body'], 'Study '));
                test_assert_same(404, $fixture->dispatch('POST', $layout, $fields, ['story'=>$invalid])['status']);
            }
            $fixture->source->actor = 2;
            test_assert_same(404, $fixture->dispatch('GET', $layout, [], $story)['status']);
            test_assert_same(404, $fixture->dispatch('POST', $layout, $fields, $story)['status']);
            $fixture->source->actor = 1;
            test_assert_same($before, $fixture->state());
            test_assert_same(0, (int) $fixture->pdo->query('SELECT COUNT(*) FROM website_blog_layouts')->fetchColumn());
            $saved = $fixture->dispatch('POST', $layout, $fields, $story);
            test_assert_same(303, $saved['status']);
            test_assert_same($layout . '?story=3', $saved['headers']['Location']);
            $after = $fixture->state();
            foreach (['website_articles', 'website_article_revisions', 'website_blog_release_heads', 'jobs'] as $table) {
                test_assert_same($before[$table], $after[$table]);
            }
            $conflict = $fixture->dispatch('POST', $layout, array_replace($fields, ['layout'=>'magazine']), $story);
            test_assert_same(409, $conflict['status']);
            test_assert_true(str_contains($conflict['body'], 'href="' . $layout . '?story=3" target="_blank"'));
            test_assert_same(1, (int) $fixture->pdo->query('SELECT COUNT(*) FROM website_blog_layouts')->fetchColumn());
        } finally {
            $fixture->close();
        }
    },
    'Lookbook keeps the newest reviewed story first without changing article bindings or publishing newer drafts' => static function (): void {
        $fixture = new BlogStructuredBodyFixture();
        try {
            $layout = '/services/10/builder/blog-layout';
            foreach (['Sketchbook', 'Hand built', 'First firing', 'Later edits'] as $i => $title) {
                $form = array_replace($fixture->input(), [
                    'title'=>$title, 'slug'=>strtolower(str_replace(' ', '-', $title)),
                    'summary'=>'How we made it', 'asset_id'=>$i === 1 ? '' : '1',
                    'alt_text'=>$i === 1 ? '' : 'Studio cover ' . $i,
                ]);
                test_assert_same(302, $fixture->dispatch('POST', '/services/10/articles/new', $form)['status']);
            }
            $fields = [
                '_csrf'=>'structured-blog-token', 'layout_identity'=>'1:1:10:20',
                'revision'=>'0', 'layout'=>'lookbook', 'show_details'=>'1',
            ];
            test_assert_same(303, $fixture->dispatch('POST', $layout, $fields)['status']);
            $before = $fixture->state();
            $drafts = $fixture->dispatch('GET', $layout . '/preview');
            test_assert_same(200, $drafts['status']);
            test_assert_true(str_contains($drafts['body'], 'blog-index-lookbook'));
            test_assert_true(str_contains($drafts['body'], 'Later edits'));
            test_assert_same(4, substr_count($drafts['body'], 'class="blog-lookbook-card'));
            test_assert_same(3, substr_count($drafts['body'], 'class="blog-card-photo"'));
            test_assert_same($before, $fixture->state());
            foreach ([1, 2, 3] as $id) {
                $candidate = $fixture->source->blog->prepare(1, 10, 1, $id, 1);
                $fixture->source->blog->select(1, 10, 1, $id, 1, $candidate['generation'], $candidate['id']);
            }
            $selected = $fixture->source->blog->selectedDelivery(1, 10);
            test_assert_true($selected !== null);
            $manifest = json_decode($selected['manifestJson'], true, 512, JSON_THROW_ON_ERROR);
            test_assert_same(['layout'=>'lookbook','showDetails'=>true,'revision'=>1], $manifest['appearance']['layout']);
            $files = $selected['files'];
            $topics = preg_grep('~^blog/topics/[^/]+/index\.html$~D', array_keys($files));
            test_assert_same(1, count($topics));
            foreach ([$files['blog/index.html'], $files[reset($topics)]] as $listing) {
                test_assert_same(3, substr_count($listing, 'class="blog-lookbook-card'));
                test_assert_same(2, substr_count($listing, 'class="blog-card-photo"'));
                test_assert_true(str_contains($listing, BlogLookbookLayout::styles()));
                test_assert_true(str_contains($listing, 'alt="Studio cover 2"'));
                test_assert_true(!str_contains($listing, 'Later edits'));
                test_assert_true(!str_contains($listing, '/uploads/'));
                test_assert_true(strpos($listing, 'First firing') < strpos($listing, 'Hand built'));
                test_assert_true(strpos($listing, 'Hand built') < strpos($listing, 'Sketchbook'));
            }
            test_assert_true(str_contains($files['blog/hand-built/index.html'], 'class="blog-article-lookbook"'));
            test_assert_true(str_contains($files['blog/first-firing/index.html'], 'class="blog-lookbook-intro"'));
            test_assert_true(!str_contains($files['blog/hand-built/index.html'], 'Studio cover'));
            $fixture->app->blog()->saveLayout(1, 10, 1, 'reading', false, 1);
            test_assert_same($selected, $fixture->source->blog->selectedDelivery(1, 10));
            $fixture->source->actor = 2;
            test_assert_same(404, $fixture->dispatch('GET', $layout . '/preview')['status']);
            test_assert_same(404, $fixture->dispatch('GET', $layout)['status']);
        } finally {
            $fixture->close();
        }
    },
];
