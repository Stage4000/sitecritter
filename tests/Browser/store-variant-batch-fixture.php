<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/bootstrap.php';require dirname(__DIR__).'/Support/StoreVariantBatchFixture.php';
with_store_variant_batch_fixture(static function($send,$pdo,$fixture,$app,$auth,$ids):void{
    $armed=false;echo json_encode(['ready'=>true,'ids'=>$ids],JSON_THROW_ON_ERROR)."\n";flush();
    while(($line=fgets(STDIN))!==false){
        $input=json_decode($line,true,64,JSON_THROW_ON_ERROR);$control=$input['control']??null;
        if($control!==null){
            switch($control){
                case 'source-change':$pdo->exec('UPDATE website_store_products SET revision=revision+1 WHERE id='.(int)$ids['product']);break;
                case 'lose-create-commit':$armed=true;break;
                case 'edit-product-after-batch':$pdo->exec("UPDATE website_store_products SET revision=revision+1,name='Renamed source',price_usd='99.99' WHERE id=".(int)$ids['product']);break;
                case 'edit-created':$pdo->exec("UPDATE website_store_variants SET stock_quantity=9,revision=revision+1,name='Later saved name' WHERE sku='BATCH-0'");break;
                case 'revoke-role':$pdo->exec('DELETE FROM user_roles WHERE user_id=1');break;
                default:throw new LogicException('Unknown disposable batch control.');
            }
            echo json_encode(['status'=>200,'headers'=>[],'bodyBase64'=>'','state'=>store_variant_batch_state($pdo)],JSON_THROW_ON_ERROR)."\n";flush();continue;
        }
        $form=$input['form']??[];if(isset($input['formEncoded']))parse_str($input['formEncoded'],$form);
        if($armed&&($form['action']??null)==='create'){$pdo->commitFault='after';$armed=false;}
        $result=$send($input['method']??'GET',$input['path']??'/dashboard',$form,($input['signedOut']??false)?null:($input['customer']??1),$input['roles']??['customer']);
        $result['bodyBase64']=base64_encode($result['body']);unset($result['body']);$result['state']=store_variant_batch_state($pdo);echo json_encode($result,JSON_THROW_ON_ERROR)."\n";flush();
    }
});
