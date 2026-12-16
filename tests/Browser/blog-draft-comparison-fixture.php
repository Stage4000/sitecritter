<?php

declare(strict_types=1);

use App\Http\Request;
use App\Http\Response;
use Tests\Support\BlogCheckedPublicationFixture;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/BlogCheckedPublicationFixture.php';

$_SESSION = ['_csrf_token' => 'synthetic-article-library'];
$fixture = new BlogCheckedPublicationFixture();
try {
    $router = (require dirname(__DIR__, 2) . '/bootstrap/app.php')->router();
    $blog = $fixture->app->blog();
    $fixture->pdo->exec("UPDATE websites SET name='On the Sound' WHERE id=20");
    $covers = [32 => 'stay-hero', 31 => 'table-detail', 29 => 'table-hero'];
    $record = $fixture->pdo->prepare('INSERT INTO website_assets(id,website_id,original_name,public_path) VALUES(?,20,?,?)');
    foreach ($covers as $id => $image) {
        $record->execute([$id, "$image.webp", "/uploads/service-10/$image.webp"]);
    }
    for ($n = 1; $n <= 32; $n++) {
        [$title, $summary] = match ($n) {
            1 => ['A year at the fish market', 'Four seasons on the waterfront.'],
            2 => ['Timber houses of the islands', 'The craft of building for wind and salt.'],
            29 => ['A table by the water', 'Six places to eat outside as the nights get longer.'],
            30 => ['Inside the sail loft', 'Meet the family behind three generations of sailmaking.'],
            31 => ['Dining on the outer islands', 'Foraged greens and the season’s last heirloom tomatoes.'],
            32 => ['A cabin in the pines', 'A weekend retreat built from reclaimed cedar.'],
            default => ["Field notes from pier $n", 'Stories from both sides of the harbor.'],
        };
        $draft = ['title' => $title, 'summary' => $summary, 'slug' => "story-$n", 'body' => 'Private synthetic copy.',
            'category' => $n === 31 || $n === 2 ? 'Island life' : ($n === 30 ? 'People' : 'Field notes')];
        if ($n === 32 || $n === 29) {
            $draft += ['asset_id' => $n, 'alt_text' => $title];
        }
        $article = $blog->saveDraft(1, 10, null, $draft, 0, 1);
        if (in_array($n, [1, 2, 30, 31], true)) {
            $candidate = $fixture->blog->prepare(1, 10, 1, $article, 1);
            $fixture->blog->select(1, 10, 1, $article, 1, $candidate['generation'], $candidate['id']);
            if ($n === 2 || $n === 31) {
                $draft['body'] = 'Edited after selection.';
                if ($n === 31) {
                    $draft += ['asset_id' => $n, 'alt_text' => $title];
                }
                $blog->saveDraft(1, 10, $article, $draft, 1, 1);
            }
        }
    }

    $fixture->pdo->exec("INSERT INTO website_blog_publication_plans
        (article_id,article_revision,plan_version,local_time,timezone,planned_at_utc,cancelled)
        VALUES (29,1,1,'2099-01-02T12:30','UTC','2099-01-02 12:30:00',0)");
    $fixture->pdo->exec('PRAGMA query_only=ON');
    $path = (string) parse_url($argv[1], PHP_URL_PATH);
    parse_str((string) parse_url($argv[1], PHP_URL_QUERY), $query);
    $response = $router->dispatch(new Request('GET', $path, $query, [], '', []), $fixture->app);
    echo json_encode([
        'status' => (new ReflectionProperty(Response::class, 'status'))->getValue($response),
        'body' => (new ReflectionProperty(Response::class, 'body'))->getValue($response),
    ], JSON_THROW_ON_ERROR);
} finally {
    $fixture->close();
}
