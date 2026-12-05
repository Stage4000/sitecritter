<?php

declare(strict_types=1);

use App\Services\BuilderRedirectPublication;
use App\Services\BuilderSettingsSnapshot;
use Tests\Support\BuilderSectionLibraryFixture;

require_once dirname(__DIR__) . '/Support/BuilderSectionLibraryFixture.php';

return [
    'Bound Google typography saves independent roles and uses authenticated preview and immutable checked delivery' => static function (): void {
        $root = sys_get_temp_dir() . '/sc-pilot-typography-' . bin2hex(random_bytes(8));
        $faces = [];
        foreach (['abel' => 'abel', 'inter' => 'intr'] as $id => $tag) {
            mkdir($root . '/' . $id, 0700, true);
            $body = 'wOF2' . pack('NNnnNN', 65536, 52, 1, 0, 32, 3) . str_repeat("\0", 24) . $tag;
            $digest = hash('sha256', $body);
            $name = $digest . '.woff2';
            $notice = "Testing fixture for " . $id . "\n";
            file_put_contents($root . '/' . $id . '/' . $name, $body);
            file_put_contents($root . '/' . $id . '/OFL.txt', $notice);
            file_put_contents($root . '/' . $id . '/manifest.json', json_encode([
                'version' => 2, 'family_id' => $id, 'source_commit' => str_repeat('a', 40),
                'license' => 'OFL.txt', 'license_sha256' => hash('sha256', $notice),
                'transform' => ['format' => 'woff2', 'fonttools' => '4.62.1', 'brotli' => '1.2.0', 'subset' => false],
                'faces' => [['file' => $name, 'format' => 'woff2', 'sha256' => $digest, 'source_sha256' => str_repeat('a', 64),
                    'bytes' => strlen($body), 'css_style' => 'normal', 'weight_min' => 400, 'weight_max' => 400]],
            ], JSON_THROW_ON_ERROR));
            $faces[$id] = [$name, $body];
        }
        file_put_contents($root . '/installed-fonts-v1.json', json_encode([
            'version' => 1, 'families' => array_keys($faces),
        ], JSON_THROW_ON_ERROR));
        $fixture = new BuilderSectionLibraryFixture($root);
        try {
            $builder = $fixture->app->builder();
            $publication = new BuilderRedirectPublication($fixture->app);
            $page = $fixture->source->source->contactPageId;
            $builder->saveDraft(1, 10, $page, [
                'title' => 'Typography pilot', 'slug' => '/contact', 'content_mode' => 'blocks',
                'block_stack_json' => json_encode([['type' => 'hero', 'heading' => 'Title using Abel', 'body' => 'Paragraph using Inter',
                    'text_styles' => ['heading' => 'display', 'body' => 'body']]], JSON_THROW_ON_ERROR),
            ], 1);
            $originalReview = $publication->review(1, 10);
            $original = $publication->publish(1, 10, 1, (int) $originalReview['redirect_state']['revision'], $originalReview['candidate']['id']);
            $website = $builder->websiteForCustomerService(1, 10)['website'];
            $settings = BuilderSettingsSnapshot::forWebsite($website, 10);
            $overview = $fixture->dispatch('GET', '/services/10/builder');
            test_assert_same(200, $overview['status']);
            test_assert_true(str_contains($overview['body'], 'Choose a Google font for Display'));
            test_assert_same(['abel'=>true,'inter'=>true], $builder->availableGoogleFonts($website));
            test_assert_same([], array_intersect_key($builder->textStyleChoices(['id'=>25,'service_id'=>10])['text_display_family'], ['google-abel'=>1]));
            $fields = array_replace($settings['values'], ['_csrf' => 'section-library-token',
                'settings_identity' => '1:1:' . $settings['identity'], 'settings_version' => $settings['version'],
                'text_display_family' => 'google-abel', 'text_body_family' => 'google-inter', 'text_small_family' => 'google-abel']);
            $store = $fixture->dispatch('POST', '/services/10/builder/settings', $fields);
            test_assert_same(302, $store['status']);
            $saved = BuilderSettingsSnapshot::forWebsite($builder->websiteForCustomerService(1, 10)['website'], 10);
            test_assert_same('google-abel', $saved['values']['text_display_family']);
            test_assert_same('google-inter', $saved['values']['text_body_family']);
            $path = '/services/10/builder/pages/' . $page . '/preview';
            $preview = $fixture->dispatch('GET', $path);
            test_assert_same(200, $preview['status']);
            test_assert_true(str_contains($preview['body'], '--sc-text-display-family:sc-gf-abel'));
            test_assert_true(str_contains($preview['body'], '--sc-text-body-family:sc-gf-inter'));
            test_assert_true(!str_contains($preview['body'], '--sc-text-small-family:sc-gf-'));
            foreach ($faces as [$name, $body]) {
                test_assert_true(str_contains($preview['body'], '?access_preview=visitor&preview_font=' . $name));
                $asset = $fixture->dispatch('GET', $path, query: ['preview_font' => $name]);
                test_assert_same(200, $asset['status']);
                test_assert_same('font/woff2', $asset['headers']['Content-Type']);
                test_assert_same('private, no-store', $asset['headers']['Cache-Control']);
                test_assert_same($body, $asset['body']);
                $fixture->identity->actor = 2;
                test_assert_same(404, $fixture->dispatch('GET', $path, query: ['preview_font' => $name])['status']);
                $fixture->identity->actor = 1;
                test_assert_same(404, $fixture->dispatch('GET', '/services/10/builder/pages/' . $fixture->source->source->homePageId . '/preview', query: ['preview_font' => $name])['status']);
            }
            test_assert_same(404, $fixture->dispatch('GET', $path, query: ['preview_font' => '../manifest.json'])['status']);
            $review = $publication->review(1, 10);
            $releaseId = $publication->publish(1, 10, 1, (int) $review['redirect_state']['revision'], $review['candidate']['id']);
            $delivery = $publication->selectedHttpDelivery(1, 10);
            test_assert_true(str_contains($delivery['artifact']['files']['contact/index.html'], '--sc-text-display-family:sc-gf-abel'));
            foreach ($faces as $id => [$name, $body]) {
                unlink($root . '/' . $id . '/' . $name);
                test_assert_same($body, $publication->selectedHttpDelivery(1, 10)['artifact']['files']['fonts/' . $name]);
            }
            test_assert_true(str_contains($fixture->dispatch('GET', $path)['body'], 'A selected font is unavailable'));
            test_assert_throws(fn () => $builder->buildWebsiteRelease(1, 10, 'https://site.customer-1.invalid', ''), RuntimeException::class);
            test_assert_same($releaseId, $publication->selected(1, 10)['id']);
            $revision = (int) $publication->context(1, 10)['redirect_state']['revision'];
            $publication->rollback(1, 10, 1, $revision, $original);
            $rolledBack = $publication->selectedHttpDelivery(1, 10)['artifact'];
            test_assert_same($original, $rolledBack['id']);
            foreach ($faces as [$name, $body]) test_assert_true(!isset($rolledBack['files']['fonts/' . $name]));
        } finally {
            $fixture->close();
            foreach (array_keys($faces) as $id) {
                foreach (glob($root . '/' . $id . '/*') ?: [] as $file) unlink($file);
                rmdir($root . '/' . $id);
            }
            unlink($root . '/installed-fonts-v1.json');
            rmdir($root);
        }
    },
];
