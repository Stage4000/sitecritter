<?php

declare(strict_types=1);

use App\View\BuilderPublicationView;

return [
    'Review starts at page creation and never presents missing checks as a comparison' => static function (): void {
        $context = [
            'service' => ['id' => 73],
            'website' => ['name' => 'New site', 'pages' => []],
            'redirect_state' => ['revision' => 0, 'rules_text' => '', 'omitted_json' => '[]'],
        ];
        $empty = BuilderPublicationView::body($context, null, null, null, null);
        test_assert_true(str_contains($empty, 'href="/services/73/builder/pages/create">Create your first page'));
        test_assert_true(!str_contains($empty, 'Checked release contents'));
        test_assert_true(!str_contains($empty, 'value="publish"'));

        $context['website']['pages'][] = ['id' => 4, 'slug' => '/', 'title' => 'Home'];
        $context['redirect_state']['selected_release_id'] = str_repeat('a', 64);
        $context['selected_error'] = 'Verification failed.';
        $failed = BuilderPublicationView::body($context, null, null, null, null);
        test_assert_true(str_contains($failed, 'href="#release-history">See recovery options'));
        test_assert_true(!str_contains($failed, 'Ready for your review'));
        test_assert_true(!str_contains($failed, 'Page changes vs. selection'));
        test_assert_true(!str_contains($failed, 'value="publish"'));
    },
];
