<?php

declare(strict_types=1);

use App\Services\BuilderBlockStack;
use App\Services\BuilderInlineText;
use App\Services\BuilderPageValidationException;
use App\Services\BuilderReleaseAssets;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'An inline phrase quotes Unicode body text and survives recovery without changing the paragraph' => static function (): void {
        $body = "🪴 A café & garden.\n来てね <b>";
        $marks = [
            ['start'=>4, 'text'=>'café', 'bold'=>true, 'href'=>'/open?a=1&b=2'],
            ['start'=>8, 'text'=>' & garden', 'italic'=>true, 'href'=>'/open?a=1&b=2'],
            ['start'=>19, 'text'=>'来てね', 'bold'=>true, 'italic'=>true],
        ];
        $raw = json_encode([['type'=>'content', 'body'=>"  $body\n", 'body_marks'=>$marks]], JSON_THROW_ON_ERROR);
        $blocks = BuilderBlockStack::parse($raw, [], 'https://platform.example.test');
        test_assert_same($body, $blocks[0]['body']);
        test_assert_same($marks, $blocks[0]['body_marks']);
        test_assert_same($marks, BuilderBlockStack::recover($raw)[0]['body_marks']);
        test_assert_true(BuilderBlockStack::hasPublicOnlyContent($blocks));
        test_assert_same(false, BuilderBlockStack::hasPublicOnlyContent([['type'=>'content', 'body_marks'=>[$marks[2]]]]));
        test_assert_same('🪴 A <a href="/open?a=1&amp;b=2"><strong>café</strong><em> &amp; garden</em></a>.<br />'
            . "\n" . '<strong><em>来てね</em></strong> &lt;b&gt;', BuilderInlineText::render($body, $marks));
        test_assert_same(nl2br(e($body)), BuilderInlineText::render($body, []));
    },
    'Invalid formatting never retargets a link, restores rejected fields or turns text into markup' => static function (): void {
        $run = ['start'=>0, 'text'=>'Visit', 'bold'=>true];
        $body = 'Visit <script>';
        $bad = [true, null, 'x', [null], [$run, $run], [$run, ['start'=>1, 'text'=>'is', 'italic'=>true]],
            [$run + ['onclick'=>'x']], [['start'=>0, 'text'=>'Visit']], [['bold'=>1] + $run], [['italic'=>false] + $run],
            [['text'=>''] + $run], [['text'=>'Hello'] + $run], [['start'=>'0'] + $run], [['start'=>-1] + $run],
            [['start'=>9999] + $run], [$run + ['href'=>null]], [['text'=>['Visit']] + $run]];
        foreach (['', '//other.example', "https://example.test/\nx", 'https://me:pass@example.test', '/\\example.test',
            'JaVaScript:alert(1)', 'data:text/html,x', 'file:///tmp', 'not a link', '#unknown', '/" onload="x',
            'mailto:x@example.test?bcc=other@example.test', 'mailto:x@example.test?subject=Hi%0d%0aBcc:test',
            'tel:123?x', '/' . str_repeat('a', 2048)] as $href) {
            $bad[] = [$run + ['href'=>$href]];
        }
        foreach ($bad as $marks) {
            $json = json_encode([['type'=>'hero', 'body'=>$body, 'body_marks'=>$marks]], JSON_THROW_ON_ERROR);
            test_assert_throws(fn()=>BuilderBlockStack::parse($json, [], ''), BuilderPageValidationException::class);
            test_assert_same(false, isset(BuilderBlockStack::recover($json)[0]['body_marks']));
            test_assert_same(e($body), BuilderInlineText::render($body, $marks));
        }
        $json = json_encode([['type'=>'pricing', 'body'=>$body, 'body_marks'=>[$run]]], JSON_THROW_ON_ERROR);
        test_assert_throws(fn()=>BuilderBlockStack::parse($json, [], ''), BuilderPageValidationException::class);
        $many = [];
        foreach (range(0, 64) as $i) {
            $many[] = ['start'=>$i, 'text'=>'a', 'bold'=>true];
        }
        test_assert_same(null, BuilderInlineText::runs(str_repeat('a', 65), $many));
        array_pop($many);
        test_assert_same($many, BuilderInlineText::runs(str_repeat('a', 64), $many));
    },
    'A styled link needs a visible label across its contiguous runs' => static function (): void {
        $space = ['start'=>1, 'text'=>" \u{200B}", 'href'=>'/open'];
        $word = ['start'=>3, 'text'=>'Go', 'bold'=>true, 'href'=>'/open'];
        $text = "A \u{200B}Go";
        test_assert_same(null, BuilderInlineText::runs($text, [$space]));
        test_assert_same(null, BuilderInlineText::runs($text, [$space, ['href'=>'/other'] + $word]));
        test_assert_same([$space, $word], BuilderInlineText::runs($text, [$space, $word]));
        test_assert_same(null, BuilderInlineText::runs("A \u{200B} Go", [$space, ['start'=>4] + $word]));
    },
    'Destinations are escaped and cannot introduce custom HTML or attributes' => static function (): void {
        foreach (['/', '/visit/#section-a', '#section-times', '#contact', 'https://example.test', 'tel:+12345',
            'mailto:hello@example.test?subject=Hi%20there&body=one%0D%0Atwo', '/?q="x"&y=1'] as $href) {
            test_assert_same('<a href="' . e($href) . '">Visit</a>',
                BuilderInlineText::render('Visit', [['start'=>0, 'text'=>'Visit', 'href'=>$href]]));
        }
    },
    'Inline styles and links use the same markup in draft previews and verified visitor releases' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $builder = $fixture->app->builder();
            $blocks = [];
            foreach (['hero', 'content', 'cta'] as $type) {
                $blocks[] = ['type'=>$type, 'body'=>'Open our studio', 'text_styles'=>['body'=>'small'],
                    'body_marks'=>[['start'=>5, 'text'=>'our studio', 'italic'=>true, 'href'=>'/']]];
            }
            $blocks[] = ['type'=>'content', 'body'=>'Private example', 'draft_only'=>true,
                'body_marks'=>[['start'=>0, 'text'=>'Private', 'href'=>'/missing']]];
            $id = $builder->createPage(1, 10, ['title'=>'Visits', 'slug'=>'/visits', 'content_mode'=>'blocks',
                'block_stack_json'=>json_encode($blocks, JSON_THROW_ON_ERROR)], null);
            $release = $builder->buildWebsiteRelease(1, 10, 'https://site.customer-1.invalid', '');
            BuilderReleaseAssets::verify($release);
            foreach ([$builder->previewHtml(1, 10, $id), $release['files']['visits/index.html']] as $html) {
                test_assert_same(3, substr_count($html, 'Open <a href="/"><em>our studio</em></a>'));
                test_assert_same(3, substr_count($html, 'class="content-copy" data-text-style="small"'));
                test_assert_same(false, str_contains($html, 'Private example'));
                test_assert_same(false, str_contains($html, '/missing'));
                test_assert_same(false, str_contains($html, 'body_marks'));
            }
        } finally {
            $fixture->cleanup();
        }
    },
];
