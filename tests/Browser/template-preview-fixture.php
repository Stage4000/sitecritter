<?php

declare(strict_types=1);

// CLI-only pure rendering fixture: no environment configuration, database, files or listener.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/bootstrap.php';

use App\Application;
use App\Database\Database;
use App\Services\BuilderService;
use App\Services\TemplatePreviewContent;

$input = json_decode(stream_get_contents(STDIN), true, 32, JSON_THROW_ON_ERROR);
$category = $input['category'] ?? 'consulting';
$tone = $input['tone'] ?? 'dark';
$mode = $input['mode'] ?? 'demo';
$accent = $input['accent'] ?? '#123456';
if (!in_array($category, ['automotive', 'lodging', 'consulting', 'restaurant', 'portfolio'], true)
    || !in_array($tone, ['light', 'tint', 'dark'], true) || !in_array($mode, ['demo', 'normal'], true)
    || !in_array($accent, ['#123456', '#ffffff', '#ffff00'], true)) {
    throw new InvalidArgumentException('Unsupported synthetic preview context.');
}
$app = new class(['url' => 'https://platform.example.test']) extends Application {
    public function db(): Database
    {
        throw new RuntimeException('Template browser fixture must never access a database.');
    }
};
$secret = 'PRIVATE_TEMPLATE_CANARY';
$entry = ['heading' => $secret, 'body' => $secret, 'quote' => $secret, 'name' => $secret, 'role' => $secret,
    'image_url' => 'https://private.example.invalid/' . $secret . '/photo.png', 'image_alt' => $secret,
    'button' => ['label' => $secret, 'url' => 'https://private.example.invalid/' . $secret],
    'question' => $secret, 'answer' => $secret, 'value' => $secret, 'label' => $secret];
$types = ['cards', 'faq', 'hero', 'process', 'form', 'cta', 'gallery', 'facts', 'testimonials', 'features', 'content'];
$sections = [];
foreach ($types as $index => $type) {
    $sections[] = ['type' => $type, 'heading' => $secret, 'subheading' => $secret, 'body' => $secret,
        'intro' => $secret, 'success_message' => $secret, 'submit_label' => $secret, 'enabled' => true,
        'collect_phone' => false, 'image_url' => $entry['image_url'], 'image_alt' => $secret, 'button' => $entry['button'],
        'image_alts' => [$entry['image_url'] => $secret],
        'items' => in_array($type, ['features', 'gallery'], true) ? [$secret] : [$entry, $entry],
        'entries' => [$entry, $entry], 'facts' => [$entry, $entry], 'steps' => [$entry, $entry], 'quotes' => [$entry, $entry],
        'style' => ['tone' => $tone, 'layout' => $index % 2 ? 'stacked' : 'split', 'spacing' => ['compact', 'normal', 'roomy'][$index % 3]],
        'untrusted_html' => '<script>' . $secret . '</script>'];
}
$schema = ['version' => 2, 'theme' => ['accent' => $accent], 'sections' => $sections];
$template = ['id' => 12, 'category' => $category, 'theme' => ['accent' => $accent], 'pages' => [
    ['id' => 33, 'title' => 'Public page', 'is_homepage' => true, 'content' => $schema],
    ['id' => 34, 'title' => 'Other public page', 'is_homepage' => false, 'content' => array_replace($schema, [
        'sections' => array_values(array_filter($sections, static fn (array $block): bool => in_array($block['type'], ['cards', 'process', 'testimonials'], true))),
    ])],
]];
$before = json_encode($template, JSON_THROW_ON_ERROR);
$builder = new BuilderService($app);
$pages = [];
foreach ($template['pages'] as $page) {
    if ($mode === 'demo') {
        $html = $builder->templatePreview($template, $page['id']);
    } else {
        // Exercise the same shared renderer without demo skins, using only synthetic public copy.
        // This is pure rendering evidence, not a controller/session/publication acceptance fixture.
        $sample = TemplatePreviewContent::schema($page['content'], TemplatePreviewContent::profile($category), $page['title'],
            $page['is_homepage'], '/templates/12/preview?page=' . ($page['id'] === 33 ? 34 : 33));
        $render = new ReflectionMethod(BuilderService::class, 'renderPageHtml');
        $html = $render->invoke($builder, 'Synthetic public site', ['theme_json' => json_encode([
            'accent' => $accent, 'business_email' => 'hello@example.invalid',
        ], JSON_THROW_ON_ERROR)], ['title' => $page['title'], 'slug' => '/'], $sample,
            [['title' => 'Public page', 'slug' => '/templates/12/preview?page=33'],
                ['title' => 'Other public page', 'slug' => '/templates/12/preview?page=34']], true);
    }
    if (!is_string($html)) {
        throw new RuntimeException('Actual renderer did not return HTML.');
    }
    $pages[(string) $page['id']] = ['bodyBase64' => base64_encode($html), 'sha256' => hash('sha256', $html)];
}
echo json_encode(['pages' => $pages, 'inputUnchanged' => $before === json_encode($template, JSON_THROW_ON_ERROR),
    'inputTypes' => $types, 'styles' => array_column($sections, 'style'), 'mode' => $mode,
    'scope' => 'Pure actual Builder rendering; database adapter throws; no controller, session or publication claims.'], JSON_THROW_ON_ERROR) . "\n";
