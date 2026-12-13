<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Support\CsrfToken;
use App\Support\FlashMessages;
use App\Services\ForumReplyModeration;
use App\Services\ForumThreadConflict;
use App\Services\ForumThreadConflictReason;
use App\Services\ForumWritePermissionChanged;
use DomainException;
use InvalidArgumentException;
use Throwable;

final class ForumReplyModerationController
{
    public function __construct(private readonly Application $app) {}

    public function workspace(Request $request): Response
    {
        try {
            $user=$this->app->auth()->refreshUser();
            if ($user===null) { return $this->app->redirect('/login'); }
            $roles=(array)($user['roles']??[]);
            if (in_array('admin',$roles,true)) { return $this->app->redirect('/admin'); }
            if (!in_array('customer',$roles,true)) { throw new DomainException(); }
            $customer=$this->number($user['customer_id']??null);
            $service=$this->number($request->route('id'));
            $thread=$this->number($request->route('threadId'));
            $reply=$this->number($request->route('replyId'));
            $threadContext=$this->app->forumThreads()->workspace($customer,$service,threadId:$thread);
            $before=$request->input('before'); $before=$before===null?null:$this->number($before);
            $replyBefore=$this->replyListCursor($request->input('reply_before'), $reply);
        } catch (DomainException) { return $this->app->render('customer/forum-unavailable',[],404); }
        catch (Throwable) { return $this->app->render('customer/forum-unavailable',[],503); }

        $moderation=new ForumReplyModeration($this->app);
        $notice='';$status=200;$paused=false;$available=true;
        try { $context=$moderation->review($customer,$service,$thread,$reply,$before); }
        catch (DomainException) { return $this->app->render('customer/forum-unavailable',[],404); }
        catch (Throwable) {
            $context=$threadContext+['reply'=>null,'decisions'=>[]];
            $notice='Reply review is unavailable right now. Your saved messages are safe. Return to the replies or open this page again later.';
            $status=503;$paused=true;$available=false;
        }
        $posted=$request->method()==='POST';
        $reason=$posted?$this->retained($request->bodyInput('reason'),2000):'';
        $action=$posted?$this->retained($request->bodyInput('action'),12):(!empty($context['reply']['is_hidden'])?'restore':'hide');
        $values=['revision'=>$posted?$this->retained($request->bodyInput('revision'),10):(string)($context['reply']['revision']??0),
            'threadRevision'=>$posted?$this->retained($request->bodyInput('thread_revision'),10):(string)$context['thread']['revision'],
            'categoryRevision'=>$posted?$this->retained($request->bodyInput('category_revision'),10):(string)$context['category']['revision']];
        $repliesPath='/services/'.$service.'/forum/threads/'.$thread.'/replies';
        $visibility=match ($request->input('visibility')) {
            'visible'=>'visible',
            'hidden'=>'hidden',
            default=>null,
        };
        $reviewContext=http_build_query(['reply_before'=>$replyBefore,'visibility'=>$visibility]);
        $listContext=http_build_query(['before'=>$replyBefore,'visibility'=>$visibility]);
        $path=$repliesPath.'/'.$reply.'/moderation'.($reviewContext!==''?'?'.$reviewContext:'');
        $replyListPath=$repliesPath.($listContext!==''?'?'.$listContext:'');
        $replyOutsideFilter=$available && $visibility!==null && (!empty($context['reply']['is_hidden'])!==($visibility==='hidden'));
        if ($posted && $available) {
            try {
                $csrf=$request->bodyInput('_csrf');
                if (!is_string($csrf)||!CsrfToken::verify($csrf)) {
                    $notice='Your session changed. Open a fresh copy and compare your reason before confirming.';$status=403;$paused=true;
                } elseif (!in_array($action,['hide','restore'],true)) {
                    throw new ForumThreadConflict(ForumThreadConflictReason::ModerationActionStale);
                } else {
                    $moderation->decide($customer,$service,$this->number($user['id']??null),$thread,$reply,
                        $this->number($request->bodyInput('revision'),0),$this->number($request->bodyInput('thread_revision')),
                        $this->number($request->bodyInput('category_revision')),$action==='hide',$request->bodyInput('reason'));
                    FlashMessages::add('success',$action==='hide'?'Reply hidden. Its saved text and history were kept.':'Reply restored to the private list.');
                    return new Response('',303,['Location'=>$path,'Cache-Control'=>'private, no-store']);
                }
            } catch (ForumWritePermissionChanged) { return $this->app->render('customer/forum-unavailable',[],403); }
            catch (ForumThreadConflict $error) { $notice=$error->publicNotice();$status=409;$paused=true; }
            catch (InvalidArgumentException) { $notice='Enter a decision reason of 1 to 500 characters.';$status=422; }
            catch (DomainException) { $notice='Open a fresh copy and review this reply before confirming.';$status=409;$paused=true; }
            catch (Throwable) { $notice='Saving could not be confirmed. Keep your reason here and open a fresh copy to check the decision history.';$status=503;$paused=true; }
        }
        $data=array_merge($context,['workspaceSection'=>'forum','workspaceForumEditor'=>true,'reason'=>$reason,'action'=>$action,
            'values'=>$values,'posted'=>$posted,'paused'=>$paused,'available'=>$available,'notice'=>$notice,
            'moderationPath'=>$path,'repliesPath'=>$repliesPath,'replyListPath'=>$replyListPath,
            'replyOutsideFilter'=>$replyOutsideFilter,'returnVisibility'=>$visibility,'before'=>$before]);
        return new Response($this->app->view()->render('customer/forum-reply-decision',$data),$status,
            ['Content-Type'=>'text/html; charset=utf-8','Cache-Control'=>'private, no-store']);
    }

    private function replyListCursor(mixed $value, int $reply): ?int
    {
        // The replies list is newest-first and includes only IDs below its cursor.
        // Optional return context must never affect moderation lookup or authorization.
        if ($value===null) { return null; }
        try { $cursor=$this->number($value); }
        catch (DomainException) { return null; }
        return $cursor>$reply?$cursor:null;
    }

    private function number(mixed $value,int $minimum=1): int
    {
        if ((!is_string($value)&&!is_int($value))||!preg_match('/^(0|[1-9][0-9]*)$/D',(string)$value)
            ||filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>$minimum]])===false) { throw new DomainException(); }
        return (int)$value;
    }
    private function retained(mixed $value,int $limit): string { return is_string($value)?mb_strcut($value,0,$limit,'UTF-8'):''; }
}
