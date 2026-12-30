<?php

declare(strict_types=1);

use App\Services\BuilderBlockStack;
use App\Services\BuilderPageSubmission;
use App\Services\BuilderPageValidationException;
use App\Services\BuilderQualityPolicy;

require_once dirname(__DIR__) . '/Support/BuilderMediaFixture.php';

return [
    'repeatable FAQ and CTA preserve order in editable draft public preview and published output' => static function (): void {
        with_builder_media_fixture(static function ($fixture): void {
            $builder = $fixture->application()->builder();
            $raw = json_encode([
                ['type' => 'faq', 'heading' => 'Before your visit', 'entries' => [
                    ['question' => 'How <soon>?', 'answer' => "Usually today.\n<script> is only text."],
                    ['question' => 'Unfinished question', 'answer' => ''],
                ], 'style' => ['layout' => 'split', 'tone' => 'tint', 'spacing' => 'roomy']],
                ['type' => 'cta', 'heading' => 'Start here', 'body' => 'Send a question.', 'button' => ['label' => 'Contact & ask', 'url' => '/contact']],
                ['type' => 'faq', 'heading' => 'The other questions', 'entries' => [['question' => 'Where?', 'answer' => 'At the shop.']]],
                ['type' => 'cta', 'button' => ['label' => 'Call <now>', 'url' => 'tel:+15035550123']],
            ], JSON_THROW_ON_ERROR);
            $id = $builder->createPage(1, 10, ['title' => 'Questions', 'slug' => '/questions', 'content_mode' => 'blocks', 'block_stack_json' => $raw], null);
            $stored = $builder->pageForCustomerService(1, 10, $id)['block_stack'];
            test_assert_same(['faq', 'cta', 'faq', 'cta'], array_column($stored, 'type'));
            test_assert_same('Unfinished question', $stored[0]['entries'][1]['question']);
            $preview = $builder->previewHtml(1, 10, $id);
            $builder->publishWebsite(1, 10, null);
            foreach ([$preview, $fixture->publishedHtml('questions/index.html')] as $html) {
                $main = explode('</main>', explode('<main>', $html, 2)[1], 2)[0];
                test_assert_same(2, substr_count($main, '<details>'));
                test_assert_same(1, substr_count($html, '<summary aria-controls="sc-site-links">'));
                test_assert_same(2, substr_count($html, 'class="builder-cta"'));
                test_assert_true(strpos($html, 'Before your visit') < strpos($html, 'Start here'));
                test_assert_true(strpos($html, 'Start here') < strpos($html, 'The other questions'));
                test_assert_true(str_contains($html, '<summary>How &lt;soon&gt;?</summary>'));
                test_assert_true(str_contains($html, '&lt;script&gt;'));
                test_assert_true(!str_contains($html, '<script>') && !str_contains($html, 'Unfinished question'));
                test_assert_true(str_contains($html, 'href="/contact">Contact &amp; ask'));
                test_assert_true(str_contains($html, 'href="tel:+15035550123">Call &lt;now&gt;'));
            }
        });
    },
    'CTA shares the link and member gate; FAQ is bounded and recovered losslessly within request' => static function (): void {
        foreach ([
            '[{"type":"cta","button":{"label":"Go","url":"javascript:alert(1)"}}]',
            '[{"type":"cta","button":{"label":"Go","url":"//example.test"}}]',
            '[{"type":"faq","entries":{"question":"Object","answer":"Not a list"}}]',
            '[{"type":"faq","entries":["Unsupported"]}]',
            json_encode([['type' => 'faq', 'entries' => array_fill(0, 9, ['question' => 'Q', 'answer' => 'A'])]], JSON_THROW_ON_ERROR),
        ] as $json) {
            test_assert_throws(static fn () => BuilderBlockStack::parse($json, [], 'https://platform.example.test'), BuilderPageValidationException::class);
        }
        $raw = '[{"type":"faq","entries":[{"question":"One","answer":"Keep this"}]},{"type":"cta","button":{"label":"Go","url":"/contact"}}]';
        $blocks = BuilderBlockStack::parse($raw, [], 'https://platform.example.test');
        test_assert_true(BuilderBlockStack::hasPublicOnlyContent($blocks));
        test_assert_true(!BuilderBlockStack::hasPublicOnlyContent([$blocks[0]]));
        $quality = new BuilderQualityPolicy();
        test_assert_true(!$quality->evaluatePage(['version' => 2, 'sections' => [$blocks[0]]])['publish_blocked']);
        test_assert_true(!$quality->evaluatePage(['version' => 2, 'sections' => [$blocks[1]]])['publish_blocked']);
        $incomplete = BuilderBlockStack::parse('[{"type":"faq","entries":[{"question":"One","answer":""}]}]', [], 'https://platform.example.test');
        test_assert_true($quality->evaluatePage(['version' => 2, 'sections' => $incomplete])['publish_blocked']);
        $recovery = (new BuilderPageSubmission())->restore(['page' => [], 'editor' => []], ['content_mode' => 'blocks', 'block_stack_json' => $raw], ['slug' => 'Conflict']);
        test_assert_same('Keep this', $recovery['block_stack'][0]['entries'][0]['answer']);
        test_assert_same('/contact', $recovery['block_stack'][1]['button']['url']);
    },
];
