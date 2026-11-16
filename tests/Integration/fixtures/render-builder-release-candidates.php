<?php

declare(strict_types=1);

use Tests\Support\BuilderSocialLinksFixture;

require dirname(__DIR__, 2) . '/bootstrap.php';
require dirname(__DIR__, 2) . '/Support/BuilderSocialLinksFixture.php';

$fixture = new BuilderSocialLinksFixture();
try {
    $app = $fixture->application();
    $pdo = $app->db()->pdo();
    $builder = $app->builder();
    $origin = 'https://site.customer-1.invalid';

    // Bind the disposable Builder site to the native admission fixture's service/customer pair.
    $pdo->exec('UPDATE services SET id=1 WHERE id=10');
    $pdo->exec('UPDATE websites SET service_id=1 WHERE id=20');
    $pages = [
        [
            'id' => $fixture->homePageId, 'title' => 'Release fixture home', 'slug' => '/', 'is_homepage' => 1,
            'hero_heading' => 'Release fixture home', 'hero_body' => 'Welcome to this sample site.',
        ],
        [
            'id' => $fixture->contactPageId, 'title' => 'Previous contact destination', 'slug' => '/contact',
            'hero_heading' => 'Previous contact destination', 'hero_body' => 'Find the sample office at this address.',
        ],
    ];
    foreach ($pages as $page) {
        $builder->saveDraft(1, 1, $page['id'], $page, null);
    }
    $about = [
        'title' => 'Previous about copy', 'slug' => '/about',
        'hero_heading' => 'Previous about copy', 'hero_body' => 'This is the original revision of the About page.',
    ];
    $aboutPageId = $builder->createPage(1, 1, $about, null);

    $changes = $pdo->query('SELECT total_changes()')->fetchColumn();
    $previous = $builder->buildWebsiteRelease(1, 1, $origin, '/old -> /contact');
    test_assert_same($changes, $pdo->query('SELECT total_changes()')->fetchColumn());
    $builder->saveDraft(1, 1, $aboutPageId, [
        'title' => 'Next about destination', 'slug' => '/about',
        'hero_heading' => 'Next about destination', 'hero_body' => 'This revision uses the updated About page.',
    ], null);
    $changes = $pdo->query('SELECT total_changes()')->fetchColumn();
    $next = $builder->buildWebsiteRelease(1, 1, $origin, "/old -> /about\n/earlier -> /old");
    test_assert_same($changes, $pdo->query('SELECT total_changes()')->fetchColumn());
    test_assert_same([], glob($fixture->root . '/published/*'));
    test_assert_true($previous['id'] !== $next['id']);

    $payload = json_encode(['previous' => $previous, 'next' => $next], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
} finally {
    unset($builder, $pdo, $app);
    gc_collect_cycles();
    $fixture->cleanup();
}

fwrite(STDOUT, $payload . "\n");
