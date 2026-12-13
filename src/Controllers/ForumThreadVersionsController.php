<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Support\CsrfToken;
use App\Support\FlashMessages;
use App\Services\ForumThreadConflict;
use App\Services\ForumThreadConflictReason;
use App\Services\ForumThreadHistory;
use App\Services\ForumThreadVersions;
use App\Services\ForumWritePermissionChanged;
use DomainException;
use InvalidArgumentException;
use Throwable;

final class ForumThreadVersionsController
{
    private const HEADERS=['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff','Referrer-Policy'=>'no-referrer'];
    public function __construct(private readonly Application $app) {}

    public function workspace(Request $request):Response
    {
        try {
            $user=$this->app->auth()->refreshUser();
            if($user===null) {return $this->app->redirect('/login')->withHeaders(self::HEADERS);}
            $roles=(array)($user['roles']??[]);
            if(in_array('admin',$roles,true)) {return $this->app->redirect('/admin')->withHeaders(self::HEADERS);}
            if(!in_array('customer',$roles,true)) {throw new DomainException();}
            $customer=$this->number($user['customer_id']??null,PHP_INT_MAX);$actor=$this->number($user['id']??null,PHP_INT_MAX);
            $service=$this->number($request->route('id'),PHP_INT_MAX);$thread=$this->number($request->route('threadId'),PHP_INT_MAX);
            $post=$request->method()==='POST';
            $rawVersion=$post?$request->bodyInput('source_revision'):$request->input('version');
            $version=$rawVersion===null?null:$this->number($rawVersion,ForumThreadHistory::MAX_REVISION);
            $rawBefore=$post?null:$request->input('before');
            $before=$rawBefore===null?null:$this->number($rawBefore,ForumThreadHistory::MAX_REVISION);
            $model=new ForumThreadVersions($this->app);
            $context=$model->workspace($customer,$service,$actor,$thread,$version,$before);
        } catch(ForumWritePermissionChanged) {return $this->unavailable(403);}
        catch(DomainException) {return $this->unavailable(404);}
        catch(Throwable) {return $this->unavailable(503);}

        $notice='';$status=200;$paused=false;$mode='saved';
        if($post) {
            try {
                $csrf=$request->bodyInput('_csrf');
                if(!is_string($csrf) || !CsrfToken::verify($csrf)) {
                    $status=403;$paused=true;$notice='Your session changed. Open a fresh review before restoring an opening message.';
                } else {
                    $expected=$this->number($request->bodyInput('thread_revision'),ForumThreadHistory::MAX_REVISION);
                    $category=$this->number($request->bodyInput('category_revision'),ForumThreadHistory::MAX_REVISION);
                    if($version===null) {throw new InvalidArgumentException('Choose an earlier saved version.');}
                    if($request->bodyInput('action')==='review-version') {
                        $context=$model->reviewRestore($customer,$service,$actor,$thread,$version,$expected,$category);$mode='review';
                    } elseif($request->bodyInput('action')==='restore-version') {
                        $fingerprint=$request->bodyInput('fingerprint');
                        if(!is_string($fingerprint) || preg_match('/\A[a-f0-9]{64}\z/D',$fingerprint)!==1) {throw new ForumThreadConflict(ForumThreadConflictReason::RestoreReviewStale);}
                        $authorize=function()use($actor,$customer):void {
                            $fresh=$this->app->auth()->refreshUser();$roles=(array)($fresh['roles']??[]);
                            if((int)($fresh['id']??0)!==$actor || (int)($fresh['customer_id']??0)!==$customer
                                || !in_array('customer',$roles,true) || in_array('admin',$roles,true)) {throw new ForumWritePermissionChanged('Thread access changed.');}
                        };
                        $receipt=$model->restore($customer,$service,$actor,$thread,$version,$expected,$category,$fingerprint,$request->bodyInput('confirm_restore')==='1',$authorize);
                        FlashMessages::add('success','Earlier title and message restored as version '.$receipt['revision'].'. The category, lock, replies, reports and public copy were kept.');
                        return $this->app->redirect('/services/'.$service.'/forum/threads/'.$thread.'?view=versions&version='.$receipt['revision'],303)->withHeaders(self::HEADERS);
                    } else {throw new InvalidArgumentException('Choose a version action.');}
                }
            } catch(ForumWritePermissionChanged) {return $this->unavailable(403);}
            catch(ForumThreadConflict) {$status=409;$paused=true;$notice='The thread, category or reviewed version changed. Nothing new was confirmed. Keep this version open and compare a fresh copy before reviewing again.';}
            catch(InvalidArgumentException) {$status=422;$paused=true;$notice='Confirm the reviewed title and message before restoring. Open a fresh review to check the choice.';}
            catch(DomainException) {return $this->unavailable(404);}
            catch(Throwable) {$status=503;$paused=true;$notice='The restore could not be confirmed. Check the latest saved versions in a fresh tab before trying again. Do not assume the change failed or repeat it automatically.';}
        }
        $path='/services/'.$service.'/forum/threads/'.$thread;
        $data=$context+['versionThreadPath'=>$path,'versionHistoryPath'=>$path.'?view=versions','versionMode'=>$mode,
            'versionNotice'=>$notice,'versionPaused'=>$paused,'workspaceSection'=>'forum','workspaceForumEditor'=>true];
        return $this->app->render($version===null?'customer/forum-thread-versions':'customer/forum-thread-version',$data,$status)->withHeaders(self::HEADERS);
    }

    private function number(mixed $value,int $maximum):int
    {
        if((!is_string($value) && !is_int($value)) || preg_match('/\A[1-9][0-9]*\z/D',(string)$value)!==1
            || ($id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>$maximum]]))===false) {throw new DomainException('Saved version unavailable.');}
        return $id;
    }
    private function unavailable(int $status):Response
    {
        return $this->app->render('customer/forum-unavailable',['temporary'=>$status===503,'permissionChanged'=>$status===403],$status)->withHeaders(self::HEADERS);
    }
}
