<?php
declare(strict_types=1);

use App\Services\BuilderBlockStack;
use App\Services\BuilderReleaseAssets;
use App\Services\BuilderSettingsSnapshot;
use App\Services\BuilderSiteSettings;
use App\Services\BuilderTextTypography as Text;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'Inspector text specimens use only the published role rules' => static function(): void {
        foreach (array_keys(Text::ROLES) as $role) {
            $attrs = Text::attribute(['type'=>'content','text_styles'=>['heading'=>$role]], 'heading');
            test_assert_same(' data-text-style="' . $role . '" style="' . e(Text::roleStyle($role)) . '"', $attrs);
            test_assert_true(str_contains($attrs, '--sc-text-' . $role . '-size'));
        }
        foreach (['', 'Heading', 'display;', 'url(https://example.invalid)', 'body" hidden'] as $invalid) {
            test_assert_same('', Text::roleStyle($invalid));
        }
    },
    'Text styles accept the five roles independently and preserve inherited text' => static function(): void {
        test_assert_same(['display','heading','subheading','body','small'], array_keys(Text::ROLES));
        $input = [['type'=>'hero','heading'=>'Title','body'=>'Paragraph','text_styles'=>[
            'heading'=>'display','body'=>'body','subheading'=>'url(https://example.invalid)','button'=>'small']]];
        $json = json_encode($input, JSON_THROW_ON_ERROR);
        foreach ([BuilderBlockStack::parse($json, [], 'https://panel.example.invalid'), BuilderBlockStack::recover($json)] as $blocks) {
            test_assert_same(['heading'=>'display','body'=>'body'], $blocks[0]['text_styles'] ?? null);
        }
        unset($input[0]['text_styles']);
        $blocks = BuilderBlockStack::parse(json_encode($input, JSON_THROW_ON_ERROR), [], 'https://panel.example.invalid');
        test_assert_same(false, isset($blocks[0]['text_styles']));
        test_assert_same('', Text::attribute($blocks[0], 'heading'));
        $theme = new BuilderSiteSettings();
        test_assert_throws(fn()=>$theme->fromInput(['text_display_size'=>'999px']), RuntimeException::class);
        test_assert_same('', Text::siteCss(['text_display_family'=>'url(https://example.invalid)']));
    },
    'Independent text roles and their setting versions are captured by checked releases' => static function(): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $builder = $fixture->app->builder();
            $id = $builder->createPage(1, 10, ['title'=>'Role fixture','slug'=>'/role-fixture','content_mode'=>'blocks',
                'block_stack_json'=>json_encode([['type'=>'hero','heading'=>'Role title','body'=>'Role body',
                    'text_styles'=>['heading'=>'display','body'=>'body']]], JSON_THROW_ON_ERROR)], null);
            $before = BuilderSettingsSnapshot::forWebsite($builder->websiteForCustomerService(1,10)['website'],10);
            $preview = $builder->previewHtml(1,10,$id);
            test_assert_true(str_contains($preview, '<h1 data-text-style="display"'));
            test_assert_true(str_contains($preview, '<div class="content-copy" data-text-style="body"'));
            $original = $builder->buildWebsiteRelease(1,10,'https://site.customer-1.invalid','');
            $builder->updateWebsiteSettings(1,10,['website_name'=>'Synthetic Site',
                'text_display_family'=>'system-mono','text_display_size'=>'generous','text_body_size'=>'compact'],null);
            $after = BuilderSettingsSnapshot::forWebsite($builder->websiteForCustomerService(1,10)['website'],10);
            test_assert_true($after['version'] !== $before['version']);
            test_assert_same('system-mono', $after['values']['text_display_family']);
            test_assert_same('compact', $after['values']['text_body_size']);
            $next = $builder->buildWebsiteRelease(1,10,'https://site.customer-1.invalid','');
            BuilderReleaseAssets::verify($original);
            BuilderReleaseAssets::verify($next);
            test_assert_same(false,str_contains($original['files']['role-fixture/index.html'],'--sc-text-display-family:'));
            test_assert_true(str_contains($next['files']['role-fixture/index.html'],'--sc-text-display-family:ui-monospace'));
            test_assert_true(str_contains($next['files']['role-fixture/index.html'],'--sc-text-body-size:0.95rem'));
            test_assert_true($original['id'] !== $next['id']);
            $builder->updateWebsiteSettings(1,10,['website_name'=>'Synthetic Site'],null);
            $retained = BuilderSettingsSnapshot::forWebsite($builder->websiteForCustomerService(1,10)['website'],10);
            test_assert_same('system-mono', $retained['values']['text_display_family']);
        } finally {
            $fixture->cleanup();
        }
    },
];
