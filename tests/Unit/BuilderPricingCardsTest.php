<?php
declare(strict_types=1);

use App\Services\BuilderBlockStack;
use App\Services\BuilderPageSubmission;
use App\Services\BuilderPageValidationException;
use App\Services\BuilderQualityPolicy;
use App\Services\BuilderReleaseAssets;
use App\Services\BuilderSectionLibrary;
use Tests\Support\BuilderPricingExample;
use Tests\Support\BuilderPublicationFixture;
use Tests\Support\BuilderSectionLibraryFixture;

require_once dirname(__DIR__).'/Support/BuilderPricingExample.php';
require_once dirname(__DIR__).'/Support/BuilderPublicationFixture.php';
require_once dirname(__DIR__).'/Support/BuilderSectionLibraryFixture.php';

$pricingParse=static fn(array $blocks):array=>BuilderBlockStack::parse(json_encode($blocks,JSON_THROW_ON_ERROR),[],'https://platform.example.test');

return [
    'Pricing cards preserve authored prices features badges links and incomplete packages in canonical order' => static function() use($pricingParse):void {
        $block=$pricingParse([BuilderPricingExample::block()])[0];
        test_assert_same('pricing',$block['type']);test_assert_same('$49',$block['plans'][0]['price']);
        test_assert_same(['One session','A take-home guide',''],$block['plans'][0]['features']);
        test_assert_same(true,$block['plans'][0]['featured']);test_assert_same('Small groups',$block['plans'][0]['badge']);
        test_assert_same('Incomplete draft',$block['plans'][2]['heading']);
        test_assert_same($block,$pricingParse([$block])[0]);
        $block['plans'][0]['features']=array_fill(0,12,'Feature');test_assert_same(12,count($pricingParse([$block])[0]['plans'][0]['features']));
        test_assert_same(6,count($pricingParse([['type'=>'pricing','plans'=>array_fill(0,6,(object)[]) ]])[0]['plans']));
    },
    'Pricing cards reject oversized or malformed plans features flags text and actions before saving' => static function() use($pricingParse):void {
        foreach ([['plans'=>array_fill(0,7,[])],['plans'=>['object'=>'wrong']],['plans'=>['scalar']],
            ['plans'=>[['features'=>array_fill(0,13,'feature')]]],['plans'=>[['features'=>['key'=>'value']]]],
            ['plans'=>[['features'=>[[]]]]],['plans'=>[['price'=>[]]]],['plans'=>[['price'=>str_repeat('x',121)]]],
            ['plans'=>[['features'=>[str_repeat('x',401)]]]],['plans'=>[['featured'=>'true']]],['plans'=>[['button'=>'wrong']]],
            ['plans'=>[['button'=>['url'=>'javascript:alert(1)']]]],['plans'=>[['button'=>['url'=>'//external.test']]]],
            ['plans'=>[['body'=>"control\x01byte"]]]] as $bad) {
            test_assert_throws(fn()=>$pricingParse([['type'=>'pricing']+$bad]),BuilderPageValidationException::class);
        }
    },
    'Pricing retained validation keeps the original request and safely recovers controlled draft fields' => static function():void {
        $block=BuilderPricingExample::block();$block['plans'][0]['button']['url']='javascript:refused';
        $raw=json_encode([$block],JSON_THROW_ON_ERROR);
        $restored=(new BuilderPageSubmission())->restore(['page'=>[],'editor'=>[]],['content_mode'=>'blocks','block_stack_json'=>$raw],['slug'=>'Conflict']);
        test_assert_same($raw,$restored['block_stack_submitted_json']);
        test_assert_same('Starter <session>',$restored['block_stack'][0]['plans'][0]['heading']);
        test_assert_same('javascript:refused',$restored['block_stack'][0]['plans'][0]['button']['url']);
        test_assert_same(true,$restored['block_stack'][0]['plans'][0]['featured']);
        $recovered=BuilderBlockStack::recover('[{"type":"pricing","plans":[{"button":[],"features":["kept",{}],"price":[]}]}]');
        test_assert_same(['kept'],$recovered[0]['plans'][0]['features']);test_assert_same('',$recovered[0]['plans'][0]['price']);
    },
    'Pricing quality reports incomplete packages incomplete links and overflowing authored words' => static function() use($pricingParse):void {
        $policy=new BuilderQualityPolicy();$block=BuilderPricingExample::block();
        $quality=$policy->evaluatePage(['version'=>2,'sections'=>$pricingParse([$block])]);
        test_assert_same(false,$quality['publish_blocked']);test_assert_true(str_contains(implode(' ',$quality['warnings']),'complete its name and price'));
        $block['plans'][0]['button']['url']='';$quality=$policy->evaluatePage(['version'=>2,'sections'=>$pricingParse([$block])]);
        test_assert_true(str_contains(implode(' ',$quality['warnings']),'link label and destination'));
        $block['plans'][0]['features']=[str_repeat('x',81)];
        test_assert_same(true,$policy->evaluatePage(['version'=>2,'sections'=>$pricingParse([$block])])['publish_blocked']);
        test_assert_same(true,BuilderBlockStack::hasPublicOnlyContent($pricingParse([BuilderPricingExample::block()])));
        $block=BuilderPricingExample::block();foreach($block['plans'] as &$plan)$plan['button']=['label'=>'','url'=>''];unset($plan);
        test_assert_same(false,BuilderBlockStack::hasPublicOnlyContent($pricingParse([$block])));
        $empty=['type'=>'pricing','heading'=>'Packages','body'=>'An introduction without any complete offer.','plans'=>[['heading'=>'Unfinished package']]];
        test_assert_same(true,$policy->evaluatePage(['version'=>2,'sections'=>$pricingParse([$empty])])['publish_blocked']);
        $f=new BuilderPublicationFixture();try {
            $f->app->builder()->saveDraft(1,10,$f->source->homePageId,['title'=>'Packages','slug'=>'/','is_homepage'=>1,'content_mode'=>'blocks','block_stack_json'=>json_encode([$empty],JSON_THROW_ON_ERROR)],null);
            test_assert_same(false,str_contains($f->app->builder()->previewHtml(1,10,$f->source->homePageId),'<section class="builder-pricing"'));
            test_assert_throws(fn()=>$f->app->builder()->buildWebsiteRelease(1,10,'https://site.customer-1.invalid',''),RuntimeException::class,'quality guardrails');
            test_assert_same(null,$f->publication->review(1,10)['candidate']);
        }finally{$f->cleanup();}

    },
    'Only complete stacked comparisons opt into pricing rows in the preview and checked release' => static function (): void {
        $stacked = BuilderPricingExample::block();
        $stacked['style']['layout'] = 'stacked';
        $single = $stacked;
        $single['plans'][1]['price'] = '';
        foreach ([[[$single], 0], [[BuilderPricingExample::block()], 0], [[$stacked, $single, $stacked], 2]] as [$blocks, $count]) {
            $fixture = new BuilderPublicationFixture();
            try {
                $builder = $fixture->app->builder();
                $page = $fixture->source->homePageId;
                $builder->saveDraft(1, 10, $page, [
                    'title' => 'Packages', 'slug' => '/', 'is_homepage' => 1, 'content_mode' => 'blocks',
                    'block_stack_json' => json_encode($blocks, JSON_THROW_ON_ERROR),
                ], null);
                $preview = $builder->previewHtml(1, 10, $page);
                $release = $builder->buildWebsiteRelease(1, 10, 'https://site.customer-1.invalid', '');
                BuilderReleaseAssets::verify($release);
                foreach ([$preview, $release['files']['index.html']] as $html) {
                    test_assert_same($count, substr_count($html, 'data-price-rows=""'));
                    test_assert_same($count ? 1 : 0, substr_count($html, '@container offers'));
                    test_assert_same(false, str_contains($html, 'Incomplete draft'));
                }
            } finally {
                $fixture->cleanup();
            }
        }
    },
    'Pricing saved previews and checked artifacts escape text hide incomplete offers and keep every package through metadata saves' => static function():void {
        $f=new BuilderPublicationFixture();try {
            $b=$f->app->builder();$page=$f->source->homePageId;
            $block=BuilderPricingExample::block();$block['plans'][0]['features'][]='<script>priceAttack()</script>';
            $b->saveDraft(1,10,$page,['title'=>'Packages','slug'=>'/','is_homepage'=>1,'content_mode'=>'blocks','block_stack_json'=>json_encode([$block],JSON_THROW_ON_ERROR)],null);
            $saved=$b->pageForCustomerService(1,10,$page);$before=$saved['page']['current_content'];
            $b->saveDraft(1,10,$page,['title'=>'Updated packages','slug'=>'/','is_homepage'=>1,'access_revision'=>(string)$saved['page']['current_revision_id']],null);
            test_assert_same($before,$b->pageForCustomerService(1,10,$page)['page']['current_content']);
            $preview=$b->previewHtml(1,10,$page);
            foreach(['Starter &lt;session&gt;','$49','Contact for a quote','&lt;script&gt;priceAttack()&lt;/script&gt;','Small groups','href="/contact"','builder-price-card--featured'] as $text)test_assert_true(str_contains($preview,$text),$text);
            test_assert_same(false,str_contains($preview,'Incomplete draft'));test_assert_same(false,str_contains($preview,'<script>priceAttack'));
            $release=$b->buildWebsiteRelease(1,10,'https://site.customer-1.invalid','');BuilderReleaseAssets::verify($release);
            test_assert_true(str_contains($release['files']['index.html'],'builder-price-features'));
            test_assert_same(['.','..'],scandir($f->source->root.'/published'));
            test_assert_throws(fn()=>$b->previewHtml(2,10,$page),RuntimeException::class);
        }finally{$f->cleanup();}
    },
    'Pricing publication captures exact prices later edits cannot change selected delivery and rollback preserves the current draft' => static function():void {
        $f=new BuilderPublicationFixture();try {
            $b=$f->app->builder();$page=$f->source->homePageId;
            $save=static function(string $price)use($b,$page):void{$b->saveDraft(1,10,$page,['title'=>'Packages','slug'=>'/','is_homepage'=>1,'content_mode'=>'blocks','block_stack_json'=>json_encode([BuilderPricingExample::block($price)],JSON_THROW_ON_ERROR)],null);};
            $save('$49');$first=$f->publish();$one=$f->publication->selectedDelivery(1,10);
            $save('$79');test_assert_same($one,$f->publication->selectedDelivery(1,10));$second=$f->publish();
            test_assert_true($first!==$second);test_assert_true(str_contains($f->publication->selected(1,10)['files']['index.html'],'$79'));
            $f->publication->rollback(1,10,1,$f->revision(),$first);test_assert_same($one,$f->publication->selectedDelivery(1,10));
            test_assert_same('$79',$b->pageForCustomerService(1,10,$page)['page']['current_content']['sections'][0]['plans'][0]['price']);
        }finally{$f->cleanup();}
    },
    'Pricing links participate in checked link review and a broken package destination cannot publish' => static function():void {
        $f=new BuilderPublicationFixture();try {
            $block=BuilderPricingExample::block();$block['plans'][0]['button']['url']='/missing-package';
            $f->app->builder()->saveDraft(1,10,$f->source->homePageId,['title'=>'Packages','slug'=>'/','is_homepage'=>1,'content_mode'=>'blocks','block_stack_json'=>json_encode([$block],JSON_THROW_ON_ERROR)],null);
            $review=$f->publication->review(1,10);test_assert_same(null,$review['candidate']);test_assert_same($f->source->homePageId,$review['report']['issues'][0]['page_id']);test_assert_true($review['report']['issues'][0]['repair']!=='');
        }finally{$f->cleanup();}
    },
    'Pricing cards round trip through the existing owned reusable section library without modifying the saved page' => static function():void {
        $f=new BuilderSectionLibraryFixture();try {
            $b=$f->app->builder();$page=$f->source->source->homePageId;
            $b->saveDraft(1,10,$page,['title'=>'Packages','slug'=>'/','is_homepage'=>1,'content_mode'=>'blocks','block_stack_json'=>json_encode([BuilderPricingExample::block()],JSON_THROW_ON_ERROR)],null);
            $model=new BuilderSectionLibrary($f->app);$context=$model->captureContext(1,10,1,$page,0);
            $before=$b->pageForCustomerService(1,10,$page)['page'];
            $receipt=$model->capture(1,10,1,$page,$context['source']['currentRevisionId'],0,$context['candidate']['hash'],'Workshop packages',str_repeat('e',64),true)['receipt'];
            $loaded=$model->load(1,10,1,$receipt['sectionId'],1);
            test_assert_same($context['candidate']['block'],$loaded['section']['block']);
            test_assert_same($before,$b->pageForCustomerService(1,10,$page)['page']);
            $state=$f->snapshot();$export=json_decode((new App\Services\BuilderContentExport($f->app))->download(1,10),true,512,JSON_THROW_ON_ERROR);
            $home=array_values(array_filter($export['pages'],static fn(array $p):bool=>$p['slug']==='/'))[0];
            test_assert_same($context['candidate']['block'],$home['content']['sections'][0]);test_assert_same($state,$f->snapshot());
            test_assert_throws(fn()=>$model->load(2,10,2,$receipt['sectionId'],1),DomainException::class);
        }finally{$f->close();}
    },
];
