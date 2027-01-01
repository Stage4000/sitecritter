<?php

declare(strict_types=1);

use App\Services\BuilderBlockStack;
use App\Services\BuilderPageValidationException;
use App\Services\BuilderWordingChanges;
use App\View\BuilderWordingHighlight;

$design = static fn (array $sections, int $version = 2): string =>
    json_encode(['version' => $version, 'theme' => [], 'sections' => $sections], JSON_THROW_ON_ERROR);

return [
    'Wording comparison handles repeated sections, duplicates and insertions without a cascade of false edits' => static function () use ($design): void {
        $studio = ['type' => 'content', 'heading' => 'Our studio', 'body' => 'Open every Wednesday.'];
        $hours = ['type' => 'content', 'heading' => 'Opening hours', 'body' => 'Until noon.'];
        $intro = ['type' => 'hero', 'heading' => 'Welcome'];
        $changed = array_replace($hours, ['body' => 'Until four.']);
        $result = BuilderWordingChanges::compare($design([$studio, $hours, $studio]), $design([$intro, $studio, $changed, $studio]));
        test_assert_same([1, 3], array_column($result, 'saved'));
        test_assert_same([null, 2], array_column($result, 'published'));
        test_assert_same([['path' => 'body', 'label' => 'Body text', 'published' => 'Until noon.', 'saved' => 'Until four.']], $result[1]['fields']);
        $duplicate = BuilderWordingChanges::compare($design([$hours, $hours]), $design([$changed, $hours]));
        test_assert_same([1], array_column($duplicate, 'published'));
        test_assert_same([1], array_column($duplicate, 'saved'));
        test_assert_same([], BuilderWordingChanges::compare($design([$studio, $hours]), $design([$hours, $studio])));
        $removed = BuilderWordingChanges::compare($design([$studio, $hours]), $design([$studio]));
        test_assert_same([null], array_column($removed, 'saved'));
        test_assert_same([2], array_column($removed, 'published'));
    },
    'Comparison covers repeated prices, labels, choices and every searchable block family' => static function () use ($design): void {
        $sections = [
            ['type' => 'hero', 'button' => ['label' => 'Visit us', 'url' => '/private-target']],
            ['type' => 'content', 'body' => "Line one\r\nLine two"],
            ['type' => 'features', 'items' => ['A', 'B']],
            ['type' => 'gallery', 'photo_settings' => [['caption' => 'Our studio']]],
            ['type' => 'form', 'enabled' => true, 'choice' => ['options' => ['A', 'B']], 'success_message' => 'Thanks'],
            ['type' => 'cta', 'button' => ['label' => 'Browse']],
            ['type' => 'faq', 'entries' => [['question' => 'When?', 'answer' => 'Today']]],
            ['type' => 'facts', 'facts' => [['label' => 'Teams', 'value' => '3']]],
            ['type' => 'cards', 'items' => [['heading' => 'Rentals', 'button' => ['label' => 'Hire']]]],
            ['type' => 'process', 'steps' => [['body' => 'First step']]],
            ['type' => 'testimonials', 'quotes' => [['role' => 'Artist']]],
            ['type' => 'pricing', 'plans' => [['price' => '£30'], ['price' => '£80', 'features' => ['Paper', 'Paint']]]],
        ];
        $result = BuilderWordingChanges::compare($design([]), $design($sections));
        test_assert_same(BuilderBlockStack::TYPES, array_column($result, 'kind'));
        test_assert_same(['Package 1 · Price', 'Package 2 · Price', 'Package 2 · Feature 1', 'Package 2 · Feature 2'],
            array_column($result[11]['fields'], 'label'));
        test_assert_same("Line one\nLine two", $result[1]['fields'][0]['saved']);
        test_assert_same(['Thanks', 'A', 'B'], array_column($result[4]['fields'], 'saved'));
        test_assert_true(!str_contains(json_encode($result, JSON_THROW_ON_ERROR), 'private-target'));
    },
    'Comparison excludes hidden sections, disabled forms and unsupported or restricted revisions on either side' => static function () use ($design): void {
        $content = ['type' => 'content', 'heading' => 'Public'];
        $hidden = ['type' => 'content', 'draft_only' => true, 'heading' => 'Private heading'];
        $disabled = ['type' => 'form', 'enabled' => false, 'intro' => 'Hidden form'];
        $page = $design([$hidden, $disabled, $content]);
        $result = BuilderWordingChanges::compare($design([]), $page);
        test_assert_same([3], array_column($result, 'saved'));
        test_assert_same('Public', $result[0]['heading']);
        test_assert_same([], BuilderWordingChanges::compare($design([$content], 1), $page));
        foreach (['{', $design([['type' => 'other']]), $design(array_fill(0, BuilderBlockStack::MAX_BLOCKS + 1, $content)),
            '{"version":2,"theme":{},"sections":[],"page_access":null}'] as $bad) {
            test_assert_throws(static fn () => BuilderWordingChanges::compare($bad, $page), BuilderPageValidationException::class);
            test_assert_throws(static fn () => BuilderWordingChanges::compare($page, $bad), BuilderPageValidationException::class);
        }
    },
    'Canvas edit links use DOM offsets even with emoji, with section fallback for removals and long selections' => static function (): void {
        test_assert_same('4-10', BuilderWordingHighlight::selection('🌱  autumn hours', '🌱  summer hours'));
        test_assert_same('0-5', BuilderWordingHighlight::selection('🌱芽🌱', null));
        test_assert_same(null, BuilderWordingHighlight::selection(null, 'Removed'));
        test_assert_same(null, BuilderWordingHighlight::selection(str_repeat('🌱', 121), null));
        test_assert_same('0-240', BuilderWordingHighlight::selection(str_repeat('🌱', 120), null));
    },
    'Highlighted copy preserves Unicode and whitespace, escapes both sides and leaves long paragraphs intact' => static function (): void {
        test_assert_same('Open <mark>Friday</mark> afternoon', BuilderWordingHighlight::render('Open Friday afternoon', 'Open Saturday afternoon'));
        test_assert_same('Studio <mark>&lt;img&gt;</mark> &amp; Co', BuilderWordingHighlight::render('Studio <img> & Co', 'Studio Words & Co'));
        foreach (["Café 👩‍🎨\nالمعرض", 'Before & after', " \n \t", '文字が続きます', str_repeat('<test>', 2500)] as $value) {
            $html = BuilderWordingHighlight::render($value, 'Previous text');
            test_assert_same($value, html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8'));
        }
    },
];
