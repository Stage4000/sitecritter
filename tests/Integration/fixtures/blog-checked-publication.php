<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

use Tests\Support\BlogCheckedPublicationFixture;
use App\Http\Request;
use App\Http\Response;

require dirname(__DIR__, 2) . '/bootstrap.php';
require dirname(__DIR__, 2) . '/Support/BlogCheckedPublicationFixture.php';

$fixture = new BlogCheckedPublicationFixture(!in_array('--unreserved', $argv, true), in_array('--managed-uploads', $argv, true));
$_SESSION = ['_csrf_token' => 'synthetic-blog-release-review'];
$router = (require dirname(__DIR__, 3) . '/bootstrap/app.php')->router();
$route = static function (array $input) use ($fixture, $router): array {
    $fixture->actor = $input['actor'] ?? 1;
    if ($input['expire'] ?? false) {
        foreach ($_SESSION['blog_checked_release_reviews'] ?? [] as $nonce => $review) {
            $_SESSION['blog_checked_release_reviews'][$nonce]['expires'] = time() - 1;
        }
    }
    $response = $router->dispatch(new Request($input['method'] ?? 'GET', $input['path'], $input['query'] ?? [],
        $input['form'] ?? [], '', []), $fixture->app);
    return ['status' => (new ReflectionProperty(Response::class, 'status'))->getValue($response),
        'headers' => (new ReflectionProperty(Response::class, 'headers'))->getValue($response),
        'body' => (new ReflectionProperty(Response::class, 'body'))->getValue($response)];
};
$delivery = static function (BlogCheckedPublicationFixture $fixture): array {
    try {
        $builder = $fixture->builder->selectedDelivery(1, 10);
    } catch (RuntimeException|DomainException) {
        $builder = null;
    }
    try {
        $blog = $fixture->blog->selectedDelivery(1, 10);
    } catch (RuntimeException|DomainException) {
        $blog = null;
    }
    if ($blog !== null) {
        $manifest = json_decode($blog['manifestJson'], true, 512, JSON_THROW_ON_ERROR);
        if ($manifest['builder_release_id'] !== ($builder['artifact']['id'] ?? null)) {
            $blog = null;
        }
    }
    $files = ($builder['artifact']['files'] ?? []) + ($blog['files'] ?? []);
    return ['files' => (object) array_map('base64_encode', $files), 'redirects' => (object) ($builder['redirects'] ?? [])];
};
try {
    while (($line = fgets(STDIN)) !== false) {
        $input = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        $result = match ($input['op']) {
            'draft' => $fixture->app->blog()->saveDraft(1, 10, $input['article'] ?? null,
                ['title' => $input['title'], 'body' => $input['body'], 'asset_id' => $input['asset'] ?? null,
                    'author_name' => $input['author'] ?? '', 'category' => $input['topic'] ?? ''], $input['revision'], 1),
            'route' => $route($input),
            'website-settings' => $fixture->app->builder()->updateWebsiteSettings(1, 10,
                ['website_name' => $input['name'], 'accent_color' => $input['accent'], 'footer_text' => $input['footer']], 1),
            'publish-builder' => $fixture->publishBuilder(),
            'publish-due' => $fixture->blog->publishDueSchedules(new DateTimeImmutable($input['clock'])),
            'synthetic-schedule-evidence' => (static function () use ($fixture, $input): array {
                $query = $fixture->pdo->prepare('SELECT plan_version,expected_generation,release_id,status FROM website_blog_scheduled_releases WHERE article_id=?');
                $query->execute([$input['article']]);
                $saved = $query->fetch(PDO::FETCH_ASSOC);
                if ($saved === false) { throw new RuntimeException('Synthetic schedule is missing.'); }
                if (isset($input['mode'])) {
                    $values = $input['original'] ?? $saved;
                    $values = match ($input['mode']) {
                        'plan' => array_replace($values, ['plan_version' => (int) $values['plan_version'] + 1]),
                        'selection' => array_replace($values, ['expected_generation' => (int) $values['expected_generation'] + 1]),
                        'candidate' => array_replace($values, ['release_id' => str_repeat('0', 64)]),
                        'historical' => array_replace($values, ['status' => 'needs_review']),
                        'restore' => $values,
                        default => throw new RuntimeException('Unknown schedule fixture mode.'),
                    };
                    $update = $fixture->pdo->prepare('UPDATE website_blog_scheduled_releases SET plan_version=?,expected_generation=?,release_id=?,status=? WHERE article_id=?');
                    $update->execute([$values['plan_version'],$values['expected_generation'],$values['release_id'],$values['status'],$input['article']]);
                    $query->execute([$input['article']]);
                    $saved = $query->fetch(PDO::FETCH_ASSOC);
                    if ($saved === false) { throw new RuntimeException('Synthetic schedule disappeared.'); }
                }
                return $saved;
            })(),
            'set-synthetic-schedule-time' => (static function () use ($fixture, $input): bool {
                $local = ($input['past'] ?? false) === true ? '2020-05-05T10:05' : '2099-05-05T10:05';
                $due = str_replace('T', ' ', $local) . ':00';
                $plan = $fixture->pdo->prepare('UPDATE website_blog_publication_plans SET planned_at_utc=?,local_time=? WHERE article_id=?');
                $schedule = $fixture->pdo->prepare("UPDATE website_blog_scheduled_releases SET planned_at_utc=? WHERE article_id=? AND status='scheduled'");
                $fixture->pdo->beginTransaction();
                try {
                    $plan->execute([$due,$local,$input['article']]); $schedule->execute([$due,$input['article']]);
                    if ($plan->rowCount() !== 1 || $schedule->rowCount() !== 1) {
                        throw new RuntimeException('Synthetic schedule must name one saved planned release.');
                    }
                    return $fixture->pdo->commit();
                } catch (Throwable $error) {
                    $fixture->pdo->rollBack();
                    throw $error;
                }
            })(),
            'image' => $fixture->setImage(base64_decode(BlogCheckedPublicationFixture::PNG) . 'changed image in the synthetic upload store'),
            'reset-image' => $fixture->setImage(base64_decode(BlogCheckedPublicationFixture::PNG, true)),
            'remove-image' => unlink($fixture->image),
            'source-photo' => (static function () use ($fixture): array {
                $bytes = is_file($fixture->image) ? file_get_contents($fixture->image) : false;
                return ['status' => is_string($bytes) ? 200 : 404, 'mime' => 'image/png',
                    'bodyBase64' => is_string($bytes) ? base64_encode($bytes) : '',
                    'sha256' => is_string($bytes) ? hash('sha256', $bytes) : null,
                    'managedUploads' => is_link((string) $fixture->app->config('paths.uploads'))];
            })(),
            'hold' => $fixture->pdo->exec('UPDATE services SET parent_hold_service_id=10 WHERE id=10'),
            'delivery' => $delivery($fixture),
            default => throw new RuntimeException('Invalid fixture operation.'),
        };
        echo json_encode(['value' => $result], JSON_THROW_ON_ERROR), "\n";
    }
} finally {
    unset($route);
    $fixture->close();
}
