<?php

declare(strict_types=1);

use App\Services\BuilderBlockStack;
use App\Services\BuilderPageValidationException;
use App\Services\BuilderQualityPolicy;
use Tests\Support\BuilderSocialLinksFixture;

require_once dirname(__DIR__) . '/Support/BuilderSocialLinksFixture.php';

return [
    'quick facts retain bounded plain text and recover incomplete entries' => static function (): void {
        $facts = ['type' => 'facts', 'facts' => [['value' => ' 0 ', 'label' => 'Required fees'], ['value' => 'Unfinished', 'label' => '']]];
        $json = json_encode([$facts], JSON_THROW_ON_ERROR);
        $parsed = BuilderBlockStack::parse($json, [], 'https://example.test');
        test_assert_same('0', $parsed[0]['facts'][0]['value']);
        test_assert_same('Unfinished', BuilderBlockStack::recover($json)[0]['facts'][1]['value']);
        test_assert_same(false, BuilderBlockStack::hasPublicOnlyContent($parsed));
        foreach ([array_fill(0, 7, ['value' => '1']), ['not an object'], [['value' => str_repeat('a', 121)]], [['value' => []]]] as $bad) {
            $rejected = false;
            try {
                BuilderBlockStack::parse(json_encode([['type' => 'facts', 'facts' => $bad]], JSON_THROW_ON_ERROR), [], 'https://example.test');
            } catch (BuilderPageValidationException) {
                $rejected = true;
            }
            test_assert_true($rejected, 'Quick facts must enforce shape and limits.');
        }
    },
    'quick facts quality recognizes valid pairs and warns only for partly filled entries' => static function (): void {
        $policy = new BuilderQualityPolicy();
        $page = ['title' => 'Home'];
        $schema = ['version' => 2, 'sections' => [['type' => 'facts', 'heading' => 'Quick facts', 'facts' => [['value' => '', 'label' => '']]]]];
        $blank = $policy->evaluatePage($page, $schema);
        test_assert_same(true, $blank['publish_blocked']);
        test_assert_same([], $blank['warnings']);
        $schema['sections'][0]['facts'] = [['value' => '0', 'label' => 'Hidden fees'], ['value' => 'Not ready', 'label' => '']];
        $report = $policy->evaluatePage($page, $schema);
        test_assert_same(false, $report['publish_blocked']);
        test_assert_same(['Block 1: quick facts need both a value and a label to appear.'], $report['warnings']);
    },
    'quick facts save reopen preview and publish in a disposable site without empty claims' => static function (): void {
        $fixture = new BuilderSocialLinksFixture();
        try {
            $app = $fixture->application();
            $builder = $app->builder();
            $id = $fixture->homePageId;
            $facts = [
                ['type' => 'facts', 'heading' => 'At a glance', 'style' => ['tone' => 'dark', 'layout' => 'split'],
                    'facts' => [['value' => '0', 'label' => 'Hidden <fees>'], ['value' => 'Do not show', 'label' => '']]],
                ['type' => 'facts', 'facts' => [['value' => 'Tuesday', 'label' => 'Open house']]],
            ];
            $builder->saveDraft(1, 10, $id, ['title' => 'Home', 'slug' => '/', 'content_mode' => 'blocks',
                'block_stack_json' => json_encode($facts, JSON_THROW_ON_ERROR)], null);
            $context = $builder->pageForCustomerService(1, 10, $id);
            test_assert_same('Do not show', $context['block_stack'][0]['facts'][1]['value']);
            $preview = $builder->previewHtml(1, 10, $id);
            $builder->publishWebsite(1, 10, null);
            $published = file_get_contents($fixture->root . '/published/index.html');
            test_assert_true(is_string($published));
            foreach ([$preview, $published] as $html) {
                test_assert_true(str_contains($html, '<strong>0</strong><span>Hidden &lt;fees&gt;</span>'));
                test_assert_true(!str_contains($html, 'Do not show'));
                test_assert_true(strpos($html, 'At a glance') < strpos($html, 'Open house'));
                test_assert_same(2, substr_count($html, 'class="builder-facts"'));
                test_assert_true(str_contains($html, 'data-layout="split" data-tone="dark"'));
            }
        } finally {
            $fixture->cleanup();
        }
    },
];
