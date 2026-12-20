<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\CustomerSupportGrants;
use App\Services\MediaDescriptionAccessChanged;
use App\Services\MediaDescriptionConflict;
use App\Services\MediaDescriptionValidation;
use App\Services\WebsiteMediaDescriptions;
use DomainException;
use Throwable;

final class MediaDescriptionsController
{
    private const HEADERS=['Cache-Control'=>'private, no-store, max-age=0','X-Content-Type-Options'=>'nosniff','Referrer-Policy'=>'no-referrer','X-Frame-Options'=>'SAMEORIGIN'];
    public function __construct(private readonly Application $app){}
    public function index(Request $request):Response{return $this->respond($request,'index');}
    public function review(Request $request):Response{return $this->respond($request,'review');}
    public function apply(Request $request):Response{return $this->respond($request,'apply');}
    public function receipt(Request $request):Response{return $this->respond($request,'receipt');}
    private function respond(Request $request,string $action):Response
    {
        $base='/dashboard';$scope=null;$input=[];$key='';$fingerprint='';$authorize=null;
        try{
            $user=$this->app->auth()->refreshUser();if($user===null)return $this->app->redirect('/login')->withHeaders(self::HEADERS);$this->direct($user);
            $customer=$this->id($user['customer_id']??null);$actor=$this->id($user['id']??null);$service=$this->id($request->route('id'));$scope=[$customer,$service,$actor];$base='/services/'.$service.'/media/descriptions';$model=new WebsiteMediaDescriptions($this->app);
            $authorize=function()use($customer,$actor):void{$fresh=$this->app->auth()->refreshUser();if($fresh===null)throw new MediaDescriptionAccessChanged('Your session changed. Keep the original editor open.');$this->direct($fresh);if((int)($fresh['customer_id']??0)!==$customer || (int)($fresh['id']??0)!==$actor)throw new MediaDescriptionAccessChanged('Your media permissions changed.');};
            if($request->method()==='POST'){
                $input=($request->bodyInput('rows')??[]);if(!is_array($input))throw new MediaDescriptionValidation('Keep the original form; the captured image rows could not be read.');$key=$this->scalar(($request->bodyInput('operation_key')??''));$fingerprint=$this->scalar(($request->bodyInput('fingerprint')??''));$csrf=$request->bodyInput('_csrf');if(!is_string($csrf)||!verify_csrf($csrf))throw new MediaDescriptionAccessChanged('Your session needs refreshing. Keep your original entries and open Media in another tab.');
            }
            if($action==='receipt'){$receiptKey=$this->scalar($request->route('operationKey'));return $this->page('media-description-receipt',$model->receipt(...[...$scope,$receiptKey,$authorize]),$base);}
            if($action==='index'){
                $post=$request->method()==='POST';$q=$post?($request->bodyInput('q')??''):$request->input('q','');if(!is_string($q))throw new MediaDescriptionValidation('Use a short image name or description to search.');$before=$post?$request->bodyInput('before'):$request->input('before');$before=$before===null||$before===''?null:$this->id($before);
                $defaultDescription=$post?($request->bodyInput('default_description')??''):$request->input('default_description','');
                if(!in_array($defaultDescription,['','blank','written'],true))throw new MediaDescriptionValidation('Choose All, Blank, or Written defaults.');
                $ids=$post?($request->bodyInput('selected')??[]):[];if(!is_array($ids))throw new MediaDescriptionValidation('Choose up to 24 existing images.');$ids=WebsiteMediaDescriptions::ids($ids);
                $remove=$post?$request->bodyInput('remove_selection'):null;
                if($remove!==null){
                    $removed=WebsiteMediaDescriptions::ids([$remove])[0]??throw new MediaDescriptionValidation('Choose a carried image to remove from this selection.');
                    if($request->bodyInput('action')!==null || $before!==null || !in_array($removed,$ids,true)){
                        throw new MediaDescriptionValidation('Choose a carried image to remove from this selection.');
                    }
                    $q=$request->bodyInput('selection_search');
                    $defaultDescription=$request->bodyInput('selection_default');
                    if(!is_string($q) || !in_array($defaultDescription,['','blank','written'],true)){
                        throw new MediaDescriptionValidation('The current image filters could not be read.');
                    }
                    $before=$this->optionalCursor($request->bodyInput('selection_before'));
                    // Authorize and capture the original selections first, then subtract one
                    // carried row from the presentation result without changing stored media.
                    $context=$model->workspace(...[...$scope,$q,$before,$ids,$authorize,$defaultDescription]);
                    $assets=$context['assets']??null;$selected=$context['selected']??null;
                    if(!is_array($assets) || !is_array($selected))throw new \RuntimeException('Cannot read current image selection.');
                    if(in_array($removed,array_column($assets,'id'),true)){
                        throw new MediaDescriptionValidation('Uncheck an image on this page to remove it from the selection.');
                    }
                    $context['selected']=array_values(array_filter($selected,static fn(mixed $row):bool=>!is_array($row) || ($row['id']??null)!==$removed));
                    return $this->page('media-descriptions',$context+['mode'=>'picker'],$base);
                }
                if($post && $request->bodyInput('action')==='edit')return $this->page('media-descriptions',$model->capture(...[...$scope,$ids,$authorize])+['mode'=>'editor'],$base);
                return $this->page('media-descriptions',$model->workspace(...[...$scope,$q,$before,$ids,$authorize,$defaultDescription])+['mode'=>'picker'],$base);
            }
            if($action==='review'){
                if($request->bodyInput('action')==='edit')return $this->page('media-descriptions',$model->retained(...[...$scope,$input,$authorize])+['mode'=>'editor','entry'=>$input,'operationKey'=>$key],$base);
                return $this->page('media-description-review',$model->review(...[...$scope,$input,$authorize])+['mode'=>'review','operationKey'=>$key],$base);
            }
            $model->apply(...[...$scope,$input,$fingerprint,$key,$request->bodyInput('confirm')==='1',$authorize]);return $this->app->redirect($base.'/receipts/'.$key,303)->withHeaders(self::HEADERS);
        }catch(MediaDescriptionAccessChanged){return $this->unavailable($base,403,'Your current account or session cannot use these images. Keep any original editor open.');}
        catch(MediaDescriptionConflict $error){$status=409;$notice=$error->getMessage();}
        catch(MediaDescriptionValidation $error){$status=422;$notice=$error->getMessage();}
        catch(DomainException){return $this->unavailable($base,404,'This image selection or website is unavailable.');}
        catch(Throwable){$status=503;$notice='We could not confirm this operation. Keep the original entries and check its receipt before retrying.';}
        if($scope!==null && $input!==[] && $authorize!==null){
            try{$context=(new WebsiteMediaDescriptions($this->app))->retained(...[...$scope,$input,$authorize]);$view=$action==='apply'?'media-description-review':'media-descriptions';return $this->page($view,$context+['mode'=>$action==='apply'?'paused':'editor','entry'=>$input,'operationKey'=>$key,'fingerprint'=>$fingerprint,'notice'=>$notice,'stale'=>$status===409],$base,$status);}
            catch(MediaDescriptionAccessChanged){return $this->unavailable($base,403,'Your media permissions changed. Keep the original editor open.');}
            catch(Throwable){return $this->unavailable($base,$status,$notice.' Use browser Back to keep entries that could not be redisplayed safely.');}
        }
        return $this->unavailable($base,$status,$notice);
    }
    /** @param array<mixed> $user */
    private function direct(array $user):void
    {
        if(!in_array('customer',(array)($user['roles']??[]),true) || in_array('admin',(array)($user['roles']??[]),true) || $this->app->auth()->inCustomerSupport() || array_key_exists(CustomerSupportGrants::SESSION_KEY,(array)($_SESSION??[])) || ($user['support_mode']??null)==='admin_switch')throw new MediaDescriptionAccessChanged('Use your direct customer Media workspace.');
    }
    /** @param array<mixed> $context */
    private function page(string $view,array $context,string $base,int $status=200):Response{return $this->app->render('customer/'.$view,$context+['basePath'=>$base,'notice'=>'','operationKey'=>bin2hex(random_bytes(32))],$status)->withHeaders(self::HEADERS);}
    private function unavailable(string $base,int $status,string $notice):Response
    {
        try{return $this->app->render('customer/media-descriptions-unavailable',['basePath'=>$base,'notice'=>$notice],$status)->withHeaders(self::HEADERS);}
        catch(Throwable){return new Response('<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Image descriptions unavailable</title><main><h1>Image descriptions unavailable</h1><p>We could not confirm the current workspace. Keep your original editor open and check the original receipt before retrying.</p><a href="/dashboard">Back to my websites</a></main></html>',503,self::HEADERS+['Content-Type'=>'text/html; charset=utf-8']);}
    }
    private function optionalCursor(mixed $value):?int{return $value===null||$value===''?null:$this->id($value);}
    private function id(mixed $id):int{if((!is_string($id)&&!is_int($id)) || !preg_match('/^[1-9][0-9]*$/D',(string)$id) || ($value=filter_var($id,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]))===false)throw new DomainException('Media unavailable.');return $value;}
    private function scalar(mixed $value):string{if(!is_string($value))throw new MediaDescriptionValidation('The original request could not be read.');return $value;}
}
