<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/Support/StoreVariantBatchFixture.php';

/** Actual routed synthetic SQLite outputs; no production mutations or mock response states. */
function screenshot_store_variant_batch_screens():array
{
    $screens=[];
    with_store_variant_batch_fixture(static function($send,$pdo,$fixture,$app,$auth,$ids)use(&$screens):void{
        $base='/services/10/store/products/'.$ids['product'].'/variant-batches';
        $html=static function(array $response,int $expected=200):string{if($response['status']!==$expected||strlen($response['body'])<100)throw new RuntimeException('Synthetic variant batch state did not render.');return $response['body'];};
        $entry=$html($send('GET',$base.'/new'));
        $input=['_csrf'=>'store-fixture-token','action'=>'review','product_revision'=>'1','operation_key'=>hash('sha256','screenshot-variant-batch'),
            'rows'=>[['name'=>'Blue / Medium','sku'=>'SHIRT-BLUE-M'],['name'=>'Green / Large','sku'=>'SHIRT-GREEN-L']]];
        $review=$html($send('POST',$base.'/new',$input));preg_match('/name="fingerprint" value="([a-f0-9]{64})"/',$review,$match);if(!isset($match[1]))throw new RuntimeException('Synthetic batch review lacks its receipt binding.');
        $input['action']='create';$input['fingerprint']=$match[1];$input['confirm']='1';$pdo->exec('UPDATE website_store_products SET revision=2 WHERE id='.(int)$ids['product']);
        $paused=$html($send('POST',$base.'/new',$input),409);$pdo->exec('UPDATE website_store_products SET revision=1 WHERE id='.(int)$ids['product']);
        $created=$send('POST',$base.'/new',$input);if($created['status']!==303)throw new RuntimeException('Synthetic batch was not explicitly created.');$receipt=$html($send('GET',$created['headers']['Location']));
        $unavailable=$html($send('GET','/services/11/store/products/'.$ids['product'].'/variant-batches/new'),404);
        $screens=['routes'=>[
            '/services/{id}/store/products/{productId}/variant-batches/new'=>['html'=>$entry,'view'=>'customer/store-variant-batch','role'=>'customer'],
            '/services/{id}/store/products/{productId}/variant-batches/receipts/{receiptId}'=>['html'=>$receipt,'view'=>'customer/store-variant-batch-receipt','role'=>'customer'],
        ],'states'=>[
            'review'=>['html'=>$review,'view'=>'customer/store-variant-batch-review','role'=>'customer'],
            'paused'=>['html'=>$paused,'view'=>'customer/store-variant-batch','role'=>'customer'],
            'unavailable'=>['html'=>$unavailable,'view'=>'customer/store-variant-batch-unavailable','role'=>'customer'],
            'recent-receipts'=>['html'=>$html($send('GET',$base.'/new')),'view'=>'customer/store-variant-batch','role'=>'customer'],
        ],'images'=>[]];
    });
    return $screens;
}
