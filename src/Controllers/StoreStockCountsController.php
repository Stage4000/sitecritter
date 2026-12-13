<?php

declare(strict_types=1);
namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\StoreStockCounts;
use App\Services\StoreStockCountValidation;
use App\Services\StoreProductConflict;
use App\Services\StoreWritePermissionChanged;
use DomainException;
use Throwable;

final class StoreStockCountsController
{
    public function __construct(private readonly Application $app) {}
    public function entry(Request $request):Response { return $this->respond($request,'entry'); }
    public function review(Request $request):Response { return $this->respond($request,'review'); }
    public function apply(Request $request):Response { return $this->respond($request,'apply'); }
    public function receipt(Request $request):Response { return $this->respond($request,'receipt'); }

    private function respond(Request $request,string $mode):Response
    {
        $headers=['Cache-Control'=>'private, no-store, max-age=0','Referrer-Policy'=>'no-referrer','X-Content-Type-Options'=>'nosniff'];
        $service=null;$product=null;$input=[];$search='';$stock='';$identity=null;$authorize=null;
        try {
            $user=$this->app->auth()->refreshUser();
            if($user===null) { return $this->app->redirect('/login')->withHeaders($headers); }
            if(!in_array('customer',(array)($user['roles']??[]),true) || in_array('admin',(array)($user['roles']??[]),true)) {
                return $this->unavailable(null,null,403)->withHeaders($headers);
            }
            $customer=$this->id($user['customer_id']??null);$actor=$this->id($user['id']??null);
            $service=$this->id($request->route('id'));$product=$this->id($request->route('productId'));
            $identity=[$customer,$actor];
            $authorize=function()use($customer,$actor):void {
                $fresh=$this->app->auth()->refreshUser();
                if((int)($fresh['id']??0)!==$actor || (int)($fresh['customer_id']??0)!==$customer
                    || !in_array('customer',(array)($fresh['roles']??[]),true) || in_array('admin',(array)($fresh['roles']??[]),true)) {
                    throw new StoreWritePermissionChanged('Count access changed.');
                }
            };
            $model=new StoreStockCounts($this->app);
            if($mode==='entry' && $request->input('receipt')!==null) {
                $data=$model->savedReceipt($customer,$service,$product,$actor,$this->id($request->input('receipt')),$authorize);
                $context=$this->app->storeProducts()->workspace($customer,$service);
                return $this->page($context+$data,$service,$product,'receipt',[],[],'',$search,$stock)->withHeaders($headers);
            }
            if($mode==='receipt') {
                $key=$request->route('operationKey');
                if(!is_string($key)) { throw new DomainException('Count receipt unavailable.'); }
                $data=$model->receipt($customer,$service,$product,$actor,$key,$authorize);
                $context=$this->app->storeProducts()->workspace($customer,$service);
                return $this->page($context+$data,$service,$product,'receipt',[],[],'',$search,$stock)->withHeaders($headers);
            }
            $post=$mode!=='entry';
            if($post) {
                foreach(['website_id','product_revision','rows','note','operation_key','fingerprint','confirm'] as $field) { $input[$field]=$request->bodyInput($field); }
                $csrf=$request->bodyInput('_csrf');
                if(!is_string($csrf) || !verify_csrf($csrf)) { return $this->unavailable($service,$product,403)->withHeaders($headers); }
            }
            $search=$post?($request->bodyInput('q')??''):$request->input('q','');
            $stock=$post?($request->bodyInput('stock')??''):$request->input('stock','');
            if(!is_string($search) || strlen($search)>320 || !mb_check_encoding($search,'UTF-8') || mb_strlen($search)>80 || preg_match('/[\x00-\x1F\x7F]/',$search)
                || !is_string($stock) || !in_array($stock,['','low','out','unavailable'],true)) {
                throw new StoreStockCountValidation('Choose a stock filter and a name or SKU search of 80 characters or fewer.');
            }
            if($mode==='entry' || ($mode==='review' && $request->bodyInput('action')==='edit')) {
                $receiptBefore=$request->method()==='GET' && $request->input('receipt_before')!==null?$this->id($request->input('receipt_before')):null;
                $context=$mode==='entry'
                    ?$model->workspace($customer,$service,$product,$actor,$search,$stock,$authorize,$receiptBefore)
                    :$model->capturedWorkspace($customer,$service,$product,$actor,$this->retained($input),$authorize);
                return $this->page($context,$service,$product,'entry',$this->retained($input),[],'',$search,$stock)->withHeaders($headers);
            }
            if($mode==='review') {
                $data=$model->review($customer,$service,$product,$actor,$input,$authorize);
                return $this->page($data,$service,$product,'review',$this->retained($input),[],'',$search,$stock)->withHeaders($headers);
            }
            $result=$model->apply($customer,$service,$product,$actor,$input,$authorize);
            flash('success',$result['replayed']?'These counts were already recorded. No new stock change was made.':'Reviewed stock counts recorded.');
            return $this->app->redirect($this->base($service,$product).'/receipts/'.rawurlencode($result['operationKey']))->withHeaders($headers);
        } catch(StoreWritePermissionChanged) { return $this->unavailable($service,$product,403)->withHeaders($headers); }
        catch(StoreStockCountValidation $error) { $status=422;$notice=$error->getMessage(); }
        catch(StoreProductConflict) { $status=409;$notice='Saved stock or this request changed. No new counts were confirmed. Keep your entries and compare a fresh saved view.'; }
        catch(DomainException) { return $this->unavailable($service,$product,404)->withHeaders($headers); }
        catch(Throwable) { $status=503;$notice='We could not confirm this operation. Check the receipt and saved stock before retrying. Do not start another request for these counts.'; }
        if($identity===null || $service===null || $product===null) { return $this->unavailable($service,$product,$status)->withHeaders($headers); }
        $retained=$this->retained($input);$context=[];
        try {
            $model=new StoreStockCounts($this->app);
            $safeSearch=is_string($search)?$search:'';$safeStock=is_string($stock)&&in_array($stock,['','low','out','unavailable'],true)?$stock:'';
            try { $context=$input!==[]
                ?$model->capturedWorkspace($identity[0],$service,$product,$identity[1],$retained,$authorize)
                :$model->workspace($identity[0],$service,$product,$identity[1],$safeSearch,$safeStock,$authorize); }
            catch(StoreStockCountValidation) { $context=$model->recoveryContext($identity[0],$service,$product,$identity[1],$authorize); }
        } catch(StoreWritePermissionChanged) { return $this->unavailable($service,$product,403)->withHeaders($headers); }
        catch(DomainException) { return $this->unavailable($service,$product,404)->withHeaders($headers); }
        catch(Throwable) { return $this->unavailable($service,$product,503)->withHeaders($headers); }
        return $this->page($context,$service,$product,$mode==='apply'?'paused':'entry',$retained,[],$notice,
            is_string($search)?$search:'',is_string($stock)?$stock:'',$status)->withHeaders($headers);
    }

    /** Known, bounded request-only recovery, never a session draft.
     * @param array<mixed> $input
     * @return array<mixed> */
    private function retained(array $input):array
    {
        $out=[];$retainedRows=[];$omitted=false;
        foreach(['website_id','product_revision','operation_key','fingerprint','confirm','note'] as $field) {
            $v=$input[$field]??null;
            if($v===null) { continue; }
            $max=$field==='note'?4096:128;
            if(!is_string($v) || strlen($v)>$max || !mb_check_encoding($v,'UTF-8') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$v)) { $omitted=true;continue; }
            $out[$field]=$v;
        }
        if($input!==[]) { foreach(['website_id','product_revision','operation_key'] as $field) { if(!is_string($input[$field]??null)) { $omitted=true; } } }
        $rows=$input['rows']??[];
        if(!is_array($rows) || count($rows)>StoreStockCounts::MAX_ROWS) { $omitted=true; }
        else foreach($rows as $id=>$fields) {
            if(preg_match('/\A[1-9][0-9]{0,18}\z/D',(string)$id)!==1 || !is_array($fields)) { $omitted=true;continue; }
            foreach(['revision','recorded','count'] as $field) {
                $v=$fields[$field]??null;
                if(!is_string($v) || strlen($v)>64 || !mb_check_encoding($v,'UTF-8') || preg_match('/[\x00-\x1F\x7F]/',$v)) { $omitted=true;continue; }
                $retainedRows[$id][$field]=$v;
            }
        }
        if($retainedRows!==[]) { $out['rows']=$retainedRows; }
        if($omitted) { $out['omitted']=true; }
        return $out;
    }

    /**
     * @param array<mixed> $context
     * @param array<mixed> $entry
     * @param array<mixed> $extra */
    private function page(array $context,int $service,int $product,string $mode,array $entry,array $extra,string $notice,string $search,string $stock,int $status=200):Response
    {
        return $this->app->render('customer/store-stock-count',$context+$extra+['countMode'=>$mode,'entry'=>$entry,'notice'=>$notice,'workspaceSection'=>'products',
            'countBase'=>$this->base($service,$product),'variantsPath'=>'/services/'.$service.'/store/products/'.$product.'/variants',
            'productPath'=>'/services/'.$service.'/store/products/'.$product,'countSearch'=>$search,'countStock'=>$stock],$status);
    }

    private function unavailable(?int $service,?int $product,int $status):Response
    {
        return $this->app->render('customer/store-stock-count-unavailable',['backUrl'=>$service===null?'/dashboard':($product===null?'/services/'.$service:'/services/'.$service.'/store/products/'.$product.'/variants'),'status'=>$status],$status);
    }
    private function base(int $service,int $product):string { return '/services/'.$service.'/store/products/'.$product.'/stock-count'; }
    private function id(mixed $v):int
    {
        if((!is_int($v)&&!is_string($v)) || preg_match('/\A[1-9][0-9]*\z/D',(string)$v)!==1
            || ($n=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]))===false) { throw new DomainException('Count scope unavailable.'); }
        return $n;
    }
}
