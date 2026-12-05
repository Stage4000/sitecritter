<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/BuilderMediaFixture.php';

with_builder_media_fixture(static function ($fixture): void {
    $builder = $fixture->application()->builder();
    $types = ['hero', 'content', 'features', 'gallery', 'form', 'cta', 'faq', 'facts', 'cards', 'process', 'testimonials', 'pricing'];
    $blocks = [];
    foreach ($types as $i => $type) {
        $blocks[] = ['type' => $type, 'heading' => 'Motion ' . $type, 'body' => 'Visible body',
            'items' => $type === 'gallery' ? ['https://example.test/photo.jpg'] : ($type === 'cards' ? [['heading' => 'Card', 'body' => 'Copy']] : ['Item']),
            'button' => ['label'=>'Learn more','url'=>'/'], 'enabled' => true, 'intro' => 'Visible form intro',
            'entries' => [['question' => 'Question?', 'answer' => 'Answer']],
            'facts' => [['value' => '10', 'label' => 'Years']],
            'steps' => [['heading' => 'Step', 'body' => 'Copy']],
            'quotes' => [['name' => 'Customer', 'quote' => 'Nice work']],
            'plans' => [['heading' => 'Package', 'price' => '$99', 'body' => 'Service', 'features' => ['Included']]],
            'style' => ['animation' => $i % 2 === 0 ? 'rise' : 'soft-fade']];
    }
    $blocks[] = ['type' => 'content', 'heading' => 'No motion', 'body' => 'Always static'];
    $id = $builder->createPage(1, 10, ['title' => 'Block motion', 'slug' => '/motion', 'content_mode' => 'blocks',
        'block_stack_json' => json_encode($blocks, JSON_THROW_ON_ERROR)], null);
    $page = $builder->pageForCustomerService(1, 10, $id);
    test_assert_same('rise', $page['block_stack'][0]['style']['animation']);
    $preview = $builder->previewHtml(1, 10, $id);
    $builder->publishWebsite(1, 10, null);
    echo json_encode([$preview, $fixture->publishedHtml('motion/index.html')], JSON_THROW_ON_ERROR);
});
