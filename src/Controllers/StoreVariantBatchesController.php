<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\StoreProductConflict;
use App\Services\StoreVariantBatches;
use App\Services\StoreVariantBatchValidation;
use App\Services\StoreWritePermissionChanged;
use DomainException;
use Throwable;

final class StoreVariantBatchesController
{
    private const HEADERS=['Cache-Control'=>'private, no-store, max-age=0','Referrer-Policy'=>'no-referrer','X-Content-Type-Options'=>'nosniff'];
    public function __construct(private readonly Application $app){}
    public function workspace(Request $request):Response{return $this->respond($request,false);}
    public function receipt(Request $request):Response{return $this->respond($request,true);}
    private function respond(Request $request,bool $receipt):Response
    {
        $base='/dashboard';$input=[];$context=null;$customer=$service=$product=$actor=null;$authorize=null;$errors=[];
        try{
            $user=$this->app->auth()->refreshUser();if($user===null)return $this->app->redirect('/login')->withHeaders(self::HEADERS);
            if(in_array('admin',(array)($user['roles']??[]),true))return $this->app->redirect('/admin')->withHeaders(self::HEADERS);
            $customer=$this->id($user['customer_id']??null);$actor=$this->id($user['id']??null);$service=$this->id($request->route('id'));$product=$this->id($request->route('productId'));
            $base='/services/'.$service.'/store/products/'.$product.'/variant-batches';
            $authorize=function()use($customer,$actor):void{
                $fresh=$this->app->auth()->refreshUser();$roles=(array)($fresh['roles']??[]);
                if((int)($fresh['id']??0)!==$actor||(int)($fresh['customer_id']??0)!==$customer||!in_array('customer',$roles,true)||in_array('admin',$roles,true))throw new StoreWritePermissionChanged('Your website permissions changed.');
            };
            $model=new StoreVariantBatches($this->app);
            if($receipt){$context=$model->receipt($customer,$service,$product,$actor,$this->id($request->route('receiptId')),$authorize);return $this->page('receipt',$context,$base);}
            if($request->method()==='GET'){
                $context=$model->workspace($customer,$service,$product,$actor,$request->input('before')===null?null:$this->id($request->input('before')),$authorize);
                return $this->page('entry',$context+['rows'=>array_fill(0,5,['name'=>'','sku'=>'']),'sourceRevision'=>$context['product']['revision'],'operationKey'=>bin2hex(random_bytes(32))],$base);
            }
            foreach(['rows','product_revision','operation_key','fingerprint','confirm','action'] as $field)$input[$field]=$request->bodyInput($field);
            $token=$request->bodyInput('_csrf');if(!is_string($token)||!verify_csrf($token))throw new StoreWritePermissionChanged('Your session changed. Keep your original batch and reopen this page.');
            $action=$this->text($input['action']);$key=$this->text($input['operation_key']);$revision=$this->id($input['product_revision']);
            if($action==='lookup'){
                $outcome=$model->operation($customer,$service,$product,$actor,$key,$authorize);
                return $this->app->redirect($base.'/receipts/'.self::confirmedReceiptId($outcome),303)->withHeaders(self::HEADERS);
            }
            if($action==='create'){
                $outcome=$model->create($customer,$service,$product,$actor,$input['rows'],$revision,$key,$this->text($input['fingerprint']),$input['confirm']==='1',$authorize);
                $receiptId=self::confirmedReceiptId($outcome);
                flash('success',$outcome['replayed']?'This batch was already recorded. No additional variants were created.':'Variants added privately with zero stock and unavailable status.');
                return $this->app->redirect($base.'/receipts/'.$receiptId,303)->withHeaders(self::HEADERS);
            }
            if($action==='review')return $this->page('review',$model->review($customer,$service,$product,$actor,$input['rows'],$revision,$key,$authorize),$base);
            if(in_array($action,['edit','more'],true)){
                $retained=$this->retained($input);if($retained['incomplete'])throw new StoreVariantBatchValidation('Some values exceed the safe form limits. Keep the original source; this batch cannot be submitted partially.');
                $rows=$retained['rows'];if($action==='more'){
                    if(count($rows)>=StoreVariantBatches::MAX_ROWS)throw new StoreVariantBatchValidation('This form already has 50 rows. Review them or clear unused rows.');
                    $rows=array_merge($rows,array_fill(0,min(5,StoreVariantBatches::MAX_ROWS-count($rows)),['name'=>'','sku'=>'']));
                }
                $context=$model->workspace($customer,$service,$product,$actor,null,$authorize);
                return $this->page('entry',$context+['rows'=>$rows,'sourceRevision'=>(string)$revision,'operationKey'=>$key],$base);
            }
            throw new StoreVariantBatchValidation('Choose a batch action.');
        }catch(StoreWritePermissionChanged $error){return $this->unavailable($base,403,$error->getMessage());}
        catch(StoreVariantBatchValidation $error){$status=422;$notice=$error->getMessage();$errors=$error->errors;}
        catch(StoreProductConflict $error){$status=409;$notice=$error->getMessage();}
        catch(DomainException){$status=404;$notice='This product or batch receipt is unavailable. No completed batch was found in this account and product.';}
        catch(Throwable){$status=503;$notice='We could not confirm this batch. Keep the original request and check its receipt before retrying. Do not assume nothing was added.';}
        if($input!==[]&&$customer!==null&&$service!==null&&$product!==null&&$actor!==null){
            try{
                $context=(new StoreVariantBatches($this->app))->workspace($customer,$service,$product,$actor,null,$authorize);$retained=$this->retained($input);
                return $this->page('entry',$context+['rows'=>$retained['rows'],'sourceRevision'=>$retained['product_revision'],'operationKey'=>$retained['operation_key'],
                    'fingerprint'=>$retained['fingerprint'],'confirmed'=>$retained['confirm']==='1','notice'=>$notice,'errors'=>$errors,
                    'incomplete'=>$retained['incomplete'],'paused'=>$status!==422||$retained['incomplete'],'canRetry'=>$status===503&&$input['action']==='create'&&$retained['confirm']==='1'&&!$retained['incomplete']],$base,$status);
            }catch(StoreWritePermissionChanged){return $this->unavailable($base,403,'Your website permissions changed. Keep your original form.');}
            catch(DomainException){return $this->unavailable($base,404,'This product is unavailable to your current account. Keep your original form.');}
            catch(Throwable){return $this->unavailable($base,503,'The batch outcome or storage is unavailable. Keep the original form and check its receipt after service is restored.');}
        }
        return $this->unavailable($base,$status,$notice);
    }
    /** @param array<mixed> $data */
    private function page(string $mode,array $data,string $base,int $status=200):Response
    {
        return $this->app->render('customer/store-variant-batch'.($mode==='entry'?'':'-'.$mode),$data+['basePath'=>$base,
            'variantsPath'=>substr($base,0,-strlen('/variant-batches')).'/variants','productPath'=>substr($base,0,-strlen('/variant-batches')),
            'workspaceSection'=>'products','storeNavigationSection'=>'products','notice'=>'','errors'=>[],'paused'=>false,'incomplete'=>false,'canRetry'=>false,'fingerprint'=>'','confirmed'=>false],$status)->withHeaders(self::HEADERS);
    }
    private function unavailable(string $base,int $status,string $notice):Response
    {
        return $this->app->render('customer/store-variant-batch-unavailable',['backUrl'=>$base.'/new','notice'=>$notice],$status)->withHeaders(self::HEADERS);
    }
    /** @param array<mixed> $outcome */
    private static function confirmedReceiptId(array $outcome): int
    {
        /** @var mixed $id */
        $id = $outcome['receiptId'] ?? null;
        if (!is_int($id) || $id < 1 || $id >= PHP_INT_MAX) {
            throw new \RuntimeException('The completed batch receipt could not be verified.');
        }
        return $id;
    }

    private function id(mixed $value):int
    {
        if((!is_string($value)&&!is_int($value))||preg_match('/\A[1-9][0-9]*\z/D',(string)$value)!==1||($id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>PHP_INT_MAX-1]]))===false)throw new StoreVariantBatchValidation('Use the original saved product and batch references.');return $id;
    }
    private function text(mixed $value):string{if(!is_string($value))throw new StoreVariantBatchValidation('Keep the original form and check its fields.');return $value;}
    /** @param array<mixed> $input
     * @return array{rows:list<array{name:string,sku:string}>,incomplete:bool,product_revision:string,operation_key:string,fingerprint:string,confirm:string} */
    private function retained(array $input):array
    {
        $result=['rows'=>[],'incomplete'=>false,'product_revision'=>'','operation_key'=>'','fingerprint'=>'','confirm'=>''];
        foreach(['product_revision','operation_key','fingerprint','confirm'] as $field){$value=$input[$field]??null;if($value===null&&in_array($field,['fingerprint','confirm'],true))continue;if(is_string($value)&&strlen($value)<=128&&mb_check_encoding($value,'UTF-8')&&!preg_match('/[\x00-\x1F\x7F]/',$value))$result[$field]=$value;else $result['incomplete']=true;}
        $rows=$input['rows']??null;if(!is_array($rows)||!array_is_list($rows)){$result['incomplete']=true;return $result;}
        if(count($rows)>50)$result['incomplete']=true;
        foreach(array_slice($rows,0,50) as $row){$safe=['name'=>'','sku'=>''];if(!is_array($row)){$result['incomplete']=true;$result['rows'][]=$safe;continue;}
            foreach(['name','sku'] as $field){$value=$row[$field]??null;if(is_string($value)&&strlen($value)<=2048&&mb_check_encoding($value,'UTF-8')&&!preg_match('/[\x00-\x1F\x7F]/',$value))$safe[$field]=$value;else $result['incomplete']=true;}$result['rows'][]=$safe;
        }return $result;
    }
}
