<?php

declare(strict_types=1);

use App\Application;
use App\Database\Database;
use App\Services\BuilderBlockStack;
use App\Services\BuilderService;
use App\Services\TemplatePreviewContent;

$templatePreviewSchema = static function (): array {
    $secret = 'PRIVATE_TEMPLATE_CANARY';
    $entry = ['heading' => $secret, 'body' => $secret, 'quote' => $secret, 'name' => $secret, 'role' => $secret,
        'image_url' => 'https://private.example.invalid/' . $secret . '/portrait.png', 'image_alt' => $secret,
        'button' => ['label' => $secret, 'url' => 'https://private.example.invalid/' . $secret],
        'question' => $secret, 'answer' => $secret, 'value' => $secret, 'label' => $secret];
    $sections = [];
    foreach (['cards', 'faq', 'hero', 'process', 'form', 'cta', 'gallery', 'facts', 'testimonials', 'features', 'content'] as $index => $type) {
        $sections[] = ['type' => $type, 'heading' => $secret, 'subheading' => $secret, 'body' => $secret,
            'intro' => $secret, 'success_message' => $secret, 'submit_label' => $secret, 'enabled' => true,
            'collect_phone' => false, 'layout' => 'stacked', 'image_url' => $entry['image_url'], 'image_alt' => $secret,
            'button' => $entry['button'], 'image_alts' => [$entry['image_url'] => $secret],
            'items' => in_array($type, ['features', 'gallery'], true) ? [$secret] : [$entry, $entry],
            'entries' => [$entry, $entry], 'facts' => [$entry, $entry], 'steps' => [$entry, $entry], 'quotes' => [$entry, $entry],
            'style' => ['layout' => $index % 2 ? 'stacked' : 'split', 'tone' => ['light', 'tint', 'dark'][$index % 3],
                'spacing' => ['compact', 'normal', 'roomy'][$index % 3], 'untrusted_css' => $secret],
            'untrusted_html' => '<script>' . $secret . '</script>'];
    }
    return ['version' => 2, 'theme' => ['accent' => '#123456', 'untrusted_html' => $secret], 'sections' => $sections];
};
$templatePreviewApp = static fn (): Application => new class(['url' => 'https://platform.example.test']) extends Application {
    public function db(): Database { throw new RuntimeException('Public template preview must never open a database.'); }
};

return [
    'Template samples preserve all eleven v2 block types order styles and bounded entry structure while scrubbing authored values' => static function () use ($templatePreviewSchema): void {
        $schema = $templatePreviewSchema();
        $before = $schema;
        $sample = TemplatePreviewContent::schema($schema, TemplatePreviewContent::profile('consulting'), 'Public page', true, '/templates/12/preview?page=34');
        test_assert_same(2, $sample['version']);
        test_assert_same(array_column($schema['sections'], 'type'), array_column($sample['sections'], 'type'));
        foreach ($sample['sections'] as $index => $section) {
            test_assert_same(BuilderBlockStack::options($schema['sections'][$index]['style']), $section['style']);
        }
        foreach (['cards' => 'items', 'process' => 'steps', 'testimonials' => 'quotes', 'faq' => 'entries', 'facts' => 'facts'] as $type => $field) {
            $block = $sample['sections'][array_search($type, array_column($sample['sections'], 'type'), true)];
            test_assert_same(2, count($block[$field]));
        }
        $json = json_encode($sample, JSON_THROW_ON_ERROR);
        test_assert_true(!str_contains($json, 'PRIVATE_TEMPLATE_CANARY') && !str_contains($json, 'private.example.invalid'));
        test_assert_true(str_contains($json, 'Fictional example:') && str_contains($json, 'not a customer endorsement'));
        test_assert_same($before, $schema);
    },
    'Actual public template previews render structured blocks styles local art and inert forms without database access or authored disclosures' => static function () use ($templatePreviewSchema, $templatePreviewApp): void {
        $schema = $templatePreviewSchema();
        $before = $schema;
        $html = (new BuilderService($templatePreviewApp()))->templatePreview(['id' => 12, 'category' => 'consulting', 'theme' => ['accent' => '#123456'],
            'pages' => [['id' => 33, 'title' => 'Public page', 'is_homepage' => true, 'content' => $schema],
                ['id' => 34, 'title' => 'Other public page', 'content' => $schema]]], 33);
        test_assert_true(is_string($html));
        test_assert_true(str_contains($html, 'Fictional sample content. Nothing is saved, sent, or published.'));
        test_assert_true(!str_contains($html, 'PRIVATE_TEMPLATE_CANARY') && !str_contains($html, 'private.example.invalid'));
        foreach (['cards', 'process', 'testimonials', 'cta', 'faq', 'facts'] as $type) {
            test_assert_true(str_contains($html, 'class="builder-' . $type . '"'), $type . ' must appear in the actual demo.');
        }
        $document = new DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $sections = $xpath->query('//main/section[@data-builder-block]');
        test_assert_same(11, $sections->length);
        foreach ($sections as $index => $section) {
            $style = BuilderBlockStack::options($schema['sections'][$index]['style']);
            foreach ($style as $key => $value) { test_assert_same($value, $section->getAttribute('data-' . $key)); }
        }
        foreach ($document->getElementsByTagName('img') as $image) {
            test_assert_true(str_starts_with($image->getAttribute('src'), 'https://platform.example.test/assets/builder-demos/advisory-'));
        }
        test_assert_same(0, $document->getElementsByTagName('form')->length);
        test_assert_same(0, $xpath->query('//button[@type="submit"]')->length);
        test_assert_same(1, $xpath->query('//button[@type="button" and @disabled]')->length);
        test_assert_true(str_contains($html, 'href="/templates/12/preview?page=34"'));
        test_assert_true(str_contains($html, 'not a customer endorsement'));
        test_assert_same($before, $schema);
    },
    'Legacy five-block fictional sample output remains exactly compatible with the reviewed baseline' => static function (): void {
        $sections = [];
        foreach (['hero', 'content', 'features', 'gallery', 'form'] as $type) {
            $sections[] = ['type' => $type, 'heading' => 'PRIVATE', 'body' => 'PRIVATE', 'style' => ['tone' => 'dark'],
                'enabled' => true, 'collect_phone' => false];
        }
        $sample = TemplatePreviewContent::schema(['version' => 1, 'theme' => ['accent' => '#123456'], 'sections' => $sections],
            TemplatePreviewContent::profile('consulting'), 'Public page', true, '/templates/12/preview?page=34');
        // Captured from the exact main helper before this change, not from a second mapper.
        test_assert_same('fb00cd84952554a4fbca2651e5729b1d217bae75167ad329c7a5aaaff49facb3',
            hash('sha256', json_encode($sample, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)));
        test_assert_true(!array_key_exists('version', $sample));
    },
    'Legacy and malformed schemas never gain v2-only layout semantics that the applied renderer does not support' => static function (): void {
        $profile = TemplatePreviewContent::profile('consulting');
        foreach ([[], ['version' => 1], ['version' => '2'], ['version' => 2.0], ['version' => []]] as $metadata) {
            $sample = TemplatePreviewContent::schema($metadata + ['sections' => [['type' => 'cards', 'items' => [['heading' => 'PRIVATE']]]]],
                $profile, 'Public page', true, '');
            test_assert_true(!array_key_exists('version', $sample));
            test_assert_same(['hero', 'gallery'], array_column($sample['sections'], 'type'));
        }
        foreach (['not an array', ['named' => ['type' => 'cards']], new stdClass()] as $sections) {
            $sample = TemplatePreviewContent::schema(['version' => 2, 'sections' => $sections], $profile, 'Public page', true, '');
            test_assert_true(!array_key_exists('version', $sample));
            test_assert_same(['hero', 'gallery'], array_column($sample['sections'], 'type'));
        }
        $sample = TemplatePreviewContent::schema(['version' => 2, 'sections' => [['type' => 'CARDS'], ['type' => ' cards ']]],
            $profile, 'Public page', true, '');
        test_assert_same(['hero', 'gallery'], array_column($sample['sections'], 'type'));
    },
    'Public v2 sample bounds preserve all thirty blocks without a supplementary image displacing source content' => static function (): void {
        $profile = TemplatePreviewContent::profile('consulting');
        foreach ([29, 30, 31] as $count) {
            $blocks = array_fill(0, $count, ['type' => 'process', 'steps' => array_fill(0, 9, ['body' => 'PRIVATE'])]);
            $sample = TemplatePreviewContent::schema(['version' => 2, 'sections' => $blocks], $profile, 'Public page', true, '');
            test_assert_same(30, count($sample['sections']));
            test_assert_same(min($count, 30), count(array_filter($sample['sections'], static fn (array $block): bool => $block['type'] === 'process')));
            foreach ($sample['sections'] as $block) {
                if ($block['type'] === 'process') { test_assert_same(6, count($block['steps'])); }
            }
        }
        $sample = TemplatePreviewContent::schema(['version' => 2, 'sections' => [
            ['type' => 'faq', 'entries' => array_fill(0, 12, [])], ['type' => 'facts', 'facts' => array_fill(0, 12, [])],
            ['type' => 'testimonials', 'quotes' => []], ['type' => 'cards', 'items' => []],
        ]], $profile, 'Public page', true, '');
        test_assert_same(8, count($sample['sections'][0]['entries']));
        test_assert_same(6, count($sample['sections'][1]['facts']));
        test_assert_same([], $sample['sections'][2]['quotes']);
        test_assert_same([], $sample['sections'][3]['items']);
    },
    'Malformed nested values styles accents and action URLs are normalized without passing authored fields into samples' => static function (): void {
        $profile = TemplatePreviewContent::profile('consulting');
        $schema = ['version' => 2, 'theme' => ['accent' => ['PRIVATE']], 'sections' => [
            null, 'PRIVATE', ['type' => ['PRIVATE']], ['type' => 'unknown', 'body' => 'PRIVATE'],
            ['type' => 'cards', 'items' => ['PRIVATE'], 'style' => ['tone' => ['PRIVATE'], 'layout' => 'PRIVATE', 'spacing' => 'PRIVATE']],
            ['type' => 'faq', 'entries' => new stdClass()], ['type' => 'facts', 'facts' => ['named' => 'PRIVATE']],
            ['type' => 'testimonials', 'quotes' => null, 'style' => 'PRIVATE'],
        ]];
        $sample = TemplatePreviewContent::schema($schema, $profile, 'Public page', true, 'javascript:PRIVATE');
        test_assert_same(2, $sample['version']);
        test_assert_same(null, $sample['theme']['accent']);
        test_assert_true(!str_contains(json_encode($sample, JSON_THROW_ON_ERROR), 'PRIVATE'));
        test_assert_same(BuilderBlockStack::options([]), $sample['sections'][0]['style']);
        foreach (['javascript:PRIVATE', '//private.invalid', 'https://private.invalid', '/templates/12/preview?page=34&private=1'] as $next) {
            $output = TemplatePreviewContent::schema(['version' => 2, 'sections' => [['type' => 'hero'], ['type' => 'cta'],
                ['type' => 'cards', 'items' => [['button' => ['url' => 'PRIVATE']]]]]], $profile, 'Public page', true, $next);
            foreach ($output['sections'] as $block) {
                if (isset($block['button'])) { test_assert_same('', $block['button']['url']); }
                if ($block['type'] === 'cards') { test_assert_same('', $block['items'][0]['button']['url']); }
            }
        }
    },
];
