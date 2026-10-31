<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\BlogConflict;
final class BlogController
{
    public function __construct(private readonly Application $app) {}
    public function index(Request $r):Response{return $this->handle($r,'list');}
    public function create(Request $r):Response{return $this->handle($r,'new');}
    public function edit(Request $r):Response{return $this->handle($r,'edit');}
    public function saveNew(Request $r):Response{return $this->handle($r,'save-new');}
    public function save(Request $r):Response{return $this->handle($r,'save');}
    public function preview(Request $r):Response{return $this->handle($r,'preview');}
    private function handle(Request $r,string $mode):Response
    {
        try{
            $user=$this->app->auth()->refreshUser();if(!$user){return $this->app->redirect('/login');}
            if(in_array('admin',(array)($user['roles']??[]),true)){return $this->app->redirect('/admin');}
            $service=$this->number($r->route('id'),1);$customer=(int)($user['customer_id']??0);
            $id=in_array($mode,['edit','save','preview'],true)?$this->number($r->route('articleId'),1):null;
            $before=$mode==='list'&&$r->input('before')!==null?$this->number($r->input('before'),1):null;
            $context=$this->app->blog()->workspace($customer,$service,$id,$before);
        }catch(\DomainException){return $this->app->render('customer/articles-unavailable',[],404);}
        catch(\Throwable){return $this->app->render('customer/articles-unavailable',[],503);}
        $values=(array)($context['article']['content']??[]);$revision=(int)($context['article']['revision']??0);$notice='';$status=200;$unsaved=false;
        if(in_array($mode,['save','save-new'],true)){
            $raw=$r->only(['title','slug','summary','body','seo_title','seo_description','author_name','category','asset_id','alt_text']);
            $values=array_map(static fn(mixed $v):string=>is_string($v)?$v:'',$raw);$unsaved=true;
            try{
                $csrf=$r->input('_csrf');if(!is_string($csrf)||!verify_csrf($csrf)){throw new \DomainException('Invalid session.');}
                $revision=$this->number($r->input('revision'),0);
                $saved=$this->app->blog()->saveDraft($customer,$service,$id,$raw,$revision,(int)$user['id']);
                flash('success','Article draft saved. It is not published.');return $this->app->redirect('/services/'.$service.'/articles/'.$saved);
            }catch(BlogConflict){$notice='This article changed in another tab. Your edits are below. Open the saved draft in a new tab, compare your changes, then copy them into that draft before saving.';$status=409;}
            catch(\DomainException){$notice='The draft was not saved. Check the title, web address and photo. If your session expired, reopen this page in a new tab. Your edits are still below.';$status=422;}
            catch(\Throwable){$notice='We could not confirm that the draft was saved. Keep your edits below and check the article list in a new tab before trying again.';$status=503;}
        }
        $context=array_merge($context,['values'=>$values,'revision'=>$revision,'notice'=>$notice,'unsaved'=>$unsaved,'workspaceSection'=>'articles','workspaceArticleIndex'=>$mode==='list','message'=>null,'before'=>$before]);
        return $this->app->render('customer/'.($mode==='list'?'articles-index':($mode==='preview'?'article-preview':'article-editor')),$context,$status);
    }
    private function number(mixed $value,int $minimum):int
    {
        if(!is_string($value)&&!is_int($value)){throw new \DomainException('Invalid identifier.');}
        $n=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>$minimum]]);if($n===false){throw new \DomainException('Invalid identifier.');}return $n;
    }
}
