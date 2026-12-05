<?php
declare(strict_types=1);

use App\Services\BuilderBlockStack;
use Tests\Support\BuilderSectionLibraryFixture;

require_once dirname(__DIR__) . '/Support/BuilderSectionLibraryFixture.php';

return [
    'Three independent catalog layouts survive save and public rendering' => static function (): void {
        $fixture = new BuilderSectionLibraryFixture();
        try {
            $samples = [
                ['type'=>'facts','heading'=>'Payment options','style'=>['layout'=>'ledger'],'facts'=>[['value'=>'Insurance','label'=>'Ask about coverage']]],
                ['type'=>'process','heading'=>'Enroll','style'=>['layout'=>'timeline'],'steps'=>[['heading'=>'Apply','body'=>'Provide the required forms.']]],
                ['type'=>'cards','heading'=>'Project scope','style'=>['layout'=>'featured-deck'],'items'=>[['heading'=>'Included work','body'=>'Review your estimate.']]],
            ];
            foreach ($samples as $sample) {
                $layout = $sample['style']['layout'];
                $parsed = BuilderBlockStack::parse(json_encode([$sample], JSON_THROW_ON_ERROR), [], 'https://platform.example.test');
                test_assert_same($layout, $parsed[0]['style']['layout']);
                $html = $fixture->app->builder()->sectionPreviewHtml(1, 10, $parsed[0]);
                test_assert_true(str_contains($html, 'data-layout="' . $layout . '"'));
                test_assert_true(str_contains($html, '.builder-' . $sample['type'] . '[data-layout="' . $layout . '"]'));
                test_assert_true(str_contains($html, $sample['heading']));
            }
            test_assert_same('stacked', BuilderBlockStack::options(['layout'=>'not-a-catalog-layout'])['layout']);
        } finally {
            $fixture->close();
        }
    },
];
