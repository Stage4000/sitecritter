<?php

declare(strict_types=1);

use App\Services\BuilderBlockStack;
use App\Services\BuilderPhotoPage;
use App\Services\BuilderPageValidationException;
use App\Services\CustomerSupportGrants;

return [
    'Photo pages keep order across native searches and only move or remove an exact selected id' => static function (): void {
        test_assert_same([9, 5, 12, 8], BuilderPhotoPage::order(['9', '5'], ['12', '8'], 'search'));
        test_assert_same([12, 9, 8], BuilderPhotoPage::order(['9', '12', '8'], [], 'earlier:12'));
        test_assert_same([9, 8, 12], BuilderPhotoPage::order(['9', '12', '8'], null, 'later:12'));
        test_assert_same([9, 8], BuilderPhotoPage::order(['9', '12', '8'], null, 'remove:12'));
        test_assert_same([], BuilderPhotoPage::order(null, null, 'start'));
        test_assert_same([12], BuilderPhotoPage::order(['12'], null, 'earlier:12'));
        foreach ([[['12'], ['12'], 'open'], [null, ['0'], 'search'], [['1'], null, 'remove:2'],
                  [null, ['1' => '9'], 'update'], [['01'], null, 'open'], [null, [['1']], 'open'],
                  [null, ['1'], 'later:+1'], ['1', null, 'search'], [[], range(1, 25), 'open']] as [$kept, $added, $action]) {
            test_assert_throws(static fn () => BuilderPhotoPage::order($kept, $added, $action), DomainException::class, 'Choose');
        }
    },
    'Photo page entry points require a direct customer outside staff sessions' => static function (): void {
        $saved = $_SESSION ?? null;
        $owner = ['roles' => ['customer']];
        try {
            $_SESSION = [];
            test_assert_same(true, BuilderPhotoPage::directCustomer($owner));
            foreach (['admin', 'support', 'support_agent'] as $role) {
                test_assert_same(false, BuilderPhotoPage::directCustomer(['roles' => ['customer', $role]]));
            }
            test_assert_same(false, BuilderPhotoPage::directCustomer(['support_mode' => 'admin_switch'] + $owner));
            test_assert_same(false, BuilderPhotoPage::directCustomer([]));
            $_SESSION[CustomerSupportGrants::SESSION_KEY] = null;
            test_assert_same(false, BuilderPhotoPage::directCustomer($owner));
        } finally {
            if ($saved === null) { unset($_SESSION); } else { $_SESSION = $saved; }
        }
    },
    'Photo buttons use only current choices and never keep arbitrary or stale links' => static function (): void {
        $choices = ['/contact' => 'Contact', '/visit/#hours' => 'Visit / Hours'];
        test_assert_same([null, ''], BuilderPhotoPage::nextStep($choices, '', ''));
        test_assert_same([['label' => 'Contact', 'url' => '/contact'], ''], BuilderPhotoPage::nextStep($choices, '/contact', ''));
        test_assert_same([['label' => 'When to visit', 'url' => '/visit/#hours'], ''],
            BuilderPhotoPage::nextStep($choices, '/visit/#hours', '  When to visit  '));
        foreach (['/hidden', '/contact#private', '//other.example.test', 'https://other.example.test', ''] as $url) {
            [$button, $issue] = BuilderPhotoPage::nextStep($choices, $url, 'Visit');
            test_assert_same(null, $button);
            test_assert_same(true, $issue !== '');
        }
        test_assert_same(null, BuilderPhotoPage::nextStep($choices, '/contact', str_repeat('a', 121))[0]);
    },
    'Photo pages use the ordinary homepage policy and never replace an existing address' => static function (): void {
        $photo = ['id' => 2, 'public_path' => '/uploads/service-10/' . str_repeat('a', 24) . '.png', 'caption' => '', 'alternative' => ''];
        $draft = ['website' => ['assets' => [$photo]], 'page' => ['id' => null, 'slug' => '/new-page']];
        $prepare = static fn (array $context, string $name) => BuilderPhotoPage::prepare(
            $context, [$photo], $name, '', 'grid', 'https://site.example.invalid'
        );
        $first = $prepare($draft, 'Studio');
        test_assert_same('/', $first['page']['slug']);
        test_assert_same(1, $first['page']['is_homepage']);
        test_assert_same(['hero', 'gallery'], array_column($first['block_stack'], 'type'));
        test_assert_same('stacked', $first['block_stack'][1]['style']['layout']);
        test_assert_same(false, isset($first['block_stack'][1]['photo_settings']));
        $draft['website']['pages'] = [['slug' => '/'], ['slug' => '/studio'], ['slug' => '/studio-2'], ['slug' => '/gallery']];
        $next = $prepare($draft, 'Studio');
        test_assert_same('/studio-3', $next['page']['slug']);
        test_assert_same(0, $next['page']['is_homepage']);
        $translated = $prepare($draft, '新しい作品');
        test_assert_same('新しい作品', $translated['block_stack'][0]['heading']);
        test_assert_same('/gallery-2', $translated['page']['slug']);
        $draft['page']['id'] = 12;
        test_assert_throws(static fn () => $prepare($draft, 'Studio'), DomainException::class, 'new page');
    },
    'Photo pages revalidate every file against the target website and the typed gallery limit' => static function (): void {
        $photo = ['id' => 2, 'public_path' => '/uploads/service-10/' . str_repeat('a', 24) . '.png', 'caption' => '', 'alternative' => ''];
        $prepare = static fn (array $items) => BuilderPhotoPage::prepare(
            ['website' => ['assets' => [$photo]], 'page' => ['id' => null]], $items, 'Gallery', '', 'full', 'https://site.example.invalid'
        );
        test_assert_throws(static fn () => $prepare([]), DomainException::class, 'new page');
        test_assert_throws(static fn () => $prepare([$photo, $photo]), DomainException::class, 'different photos');
        $tooMany = array_fill(0, BuilderBlockStack::MAX_ITEMS + 1, $photo);
        test_assert_throws(static fn () => $prepare($tooMany), DomainException::class, 'new page');
        $other = ['public_path' => str_replace('service-10', 'service-11', $photo['public_path'])] + $photo;
        try {
            $prepare([$other]);
            throw new RuntimeException('Unowned photo was accepted.');
        } catch (BuilderPageValidationException) {
            test_assert_same(1, count($prepare([$photo])['block_stack'][1]['items']));
        }
    },
];
