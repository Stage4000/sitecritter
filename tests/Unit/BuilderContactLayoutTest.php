<?php

declare(strict_types=1);

use App\Services\BuilderBlockStack;
use App\Services\BuilderPageValidationException;
use App\Services\FormReceipt;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'Form prompts survive recovery and restrict single-line text to the supported lengths' => static function (): void {
        $form = ['type' => 'form', 'enabled' => true, 'heading' => 'Write to us'];
        $parse = static fn (array $block): array => BuilderBlockStack::parse(json_encode([$block], JSON_THROW_ON_ERROR), [], '')[0];
        foreach (['message_label' => 80, 'message_hint' => 180] as $key => $limit) {
            $value = str_repeat('é', $limit);
            $block = $parse($form + [$key => $value]);
            test_assert_same($value, $block[$key]);
            test_assert_same($value, BuilderBlockStack::recover(json_encode([$block], JSON_THROW_ON_ERROR))[0][$key]);
            test_assert_same($parse($form), $parse($form + [$key => '  ']));
            foreach ([null, false, ['text'], $value . 'a', "two\nlines", "one\ttab"] as $bad) {
                test_assert_throws(fn () => $parse($form + [$key => $bad]), BuilderPageValidationException::class);
            }
            $other = ['type' => 'content', 'heading' => 'Address', 'body' => 'Directions', $key => 'Ignored'];
            test_assert_true(!isset($parse($other)[$key]));
            test_assert_true(!isset(BuilderBlockStack::recover(json_encode([$other], JSON_THROW_ON_ERROR))[0][$key]));
        }
    },
    'Form section previews escape prompts, associate the hint and keep older forms simple' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $builder = $fixture->app->builder();
            $form = ['type' => 'form', 'heading' => 'Write to us', 'enabled' => true];
            $legacy = $builder->sectionPreviewHtml(1, 10, $form);
            test_assert_true(str_contains($legacy, '<span>Message</span>'));
            test_assert_true(!str_contains($legacy, 'id="contact-message-hint"'));
            $html = $builder->sectionPreviewHtml(1, 10, $form + [
                'style' => ['layout' => 'section-form-contact-letter'],
                'message_label' => 'A <b>question</b>',
                'message_hint' => 'Dates & times <please>',
            ]);
            test_assert_true(str_contains($html, 'id="contact-message-label">A &lt;b&gt;question&lt;/b&gt;'));
            test_assert_true(str_contains($html, 'aria-labelledby="contact-message-label" aria-describedby="contact-message-hint"'));
            test_assert_true(str_contains($html, 'id="contact-message-hint">Dates &amp; times &lt;please&gt;'));
            test_assert_true(!str_contains($html, '<form '));
        } finally {
            $fixture->cleanup();
        }
    },
    'Only the public form receipt enables the return button script' => static function (): void {
        $note = 'Thanks <a>visitor</a>';
        $preview = FormReceipt::saved($note, true);
        $public = FormReceipt::saved($note);
        foreach ([$public, $preview] as $html) {
            test_assert_true(str_contains($html, 'Thanks &lt;a&gt;visitor&lt;/a&gt;'));
            test_assert_true(str_contains($html, 'This page does not confirm an email notification.'));
        }
        test_assert_true(!str_contains($preview, '<script'));
        test_assert_true(str_contains($public, 'window.history.back()'));
    },
];
