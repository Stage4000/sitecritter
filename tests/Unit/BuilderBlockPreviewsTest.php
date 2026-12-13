<?php

declare(strict_types=1);

use App\Services\BuilderAuthoredCatalog;
use App\Services\CustomerSupportGrants;
use App\View\BuilderBlockPreviews;
use Tests\Support\BuilderSectionLibraryFixture;

require_once dirname(__DIR__) . '/Support/BuilderSectionLibraryFixture.php';

return [
    'Builder preview sheets bind each local image to the original catalog ID and exact editable sample' => static function (): void {
        $root = dirname(__DIR__, 2);
        $manifest = json_decode(file_get_contents($root . '/config/builder-block-previews.json'), true, 8, JSON_THROW_ON_ERROR);
        $catalog = array_reverse(BuilderAuthoredCatalog::snapshot());
        $previews = BuilderBlockPreviews::forPicker($catalog);
        $expected = [];
        foreach ($manifest['sheets'] as $number => $sheet) {
            test_assert_same('block-layouts-' . ($number + 1) . '.webp', $sheet['file']);
            $file = $root . '/public/assets/builder-demos/' . $sheet['file'];
            test_assert_same($sheet['sha256'], hash_file('sha256', $file));
            test_assert_same([2304, 1920, IMAGETYPE_WEBP], array_slice(getimagesize($file), 0, 3));
            foreach ($sheet['designs'] as $slot => [$id, $fingerprint]) {
                test_assert_true(!isset($expected[$id]), 'Duplicate preview ' . $id);
                $expected[$id] = [$number + 1, $slot, substr($sheet['sha256'], 0, 12)];
            }
        }
        test_assert_true(count($expected) > 0);
        foreach ($previews as $i => $row) {
            test_assert_same($catalog[$i]['content'], $row['content']);
            test_assert_same($expected[$row['id']] ?? null, $row['preview_tile'] ?? null, 'Refresh sample ' . $row['id']);
            unset($expected[$row['id']]);
        }
        test_assert_same([], $expected, 'Every checked-in tile must refer to a real example');
        $changed = $catalog[0];
        $changed['content']['heading'] = 'A different sample for this layout';
        $unknown = $catalog[1];
        $unknown['id'] = 'future-design';
        test_assert_same([$changed, $unknown], BuilderBlockPreviews::forPicker([$changed, $unknown]));
    },
    'The example endpoint renders only a bundled block in the current customer site and never writes a draft' => static function (): void {
        $fixture = new BuilderSectionLibraryFixture();
        try {
            $path = '/services/10/builder/sections/examples/hero-invitation-running-start';
            $before = $fixture->snapshot();
            $response = $fixture->dispatch('GET', $path, [], ['heading' => 'Do not render this override', 'revision' => '9']);
            test_assert_same(200, $response['status']);
            test_assert_true(str_contains($response['headers']['Cache-Control'], 'no-store'));
            test_assert_true(str_contains($response['headers']['Content-Security-Policy'], "form-action 'none'"));
            test_assert_true(str_contains($response['headers']['Content-Security-Policy'], 'sandbox allow-same-origin'));
            test_assert_true(!str_contains($response['headers']['Content-Security-Policy'], 'allow-scripts'));
            test_assert_true(str_contains($response['body'], 'data-layout="hero-invitation-running-start"'));
            test_assert_true(str_contains($response['body'], 'Make room for the way you live.'));
            test_assert_true(!str_contains($response['body'], 'Do not render this override'));
            test_assert_same(404, $fixture->dispatch('GET', dirname($path) . '/missing-layout')['status']);
            test_assert_same(404, $fixture->dispatch('GET', str_replace('/10/', '/11/', $path))['status']);
            $fixture->identity->actor = 2;
            $other = $fixture->dispatch('GET', $path);
            test_assert_same(404, $other['status']);
            test_assert_true(!str_contains($other['body'], 'Synthetic Site'));
            $fixture->identity->actor = 3;
            test_assert_same(403, $fixture->dispatch('GET', $path)['status']);
            $fixture->identity->actor = null;
            test_assert_same(403, $fixture->dispatch('GET', $path)['status']);
            $fixture->identity->actor = 1;
            $_SESSION[CustomerSupportGrants::SESSION_KEY] = [];
            test_assert_same(403, $fixture->dispatch('GET', $path)['status']);
            unset($_SESSION[CustomerSupportGrants::SESSION_KEY]);
            $fixture->pdo->exec('UPDATE websites SET builder_enrolled=0 WHERE service_id=10');
            test_assert_same(404, $fixture->dispatch('GET', $path)['status']);
            test_assert_same($before, $fixture->snapshot());
        } finally {
            $fixture->close();
        }
    },
];
