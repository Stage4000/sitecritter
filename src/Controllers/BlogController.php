<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\BlogCheckedPublication;
use App\Services\BlogConflict;
final class BlogController
{
    public function __construct(private readonly Application $app, private readonly ?\DateTimeImmutable $timePreviewClock = null) {}
    public function index(Request $r):Response{return $this->handle($r,'list');}
    public function create(Request $r):Response{return $this->handle($r,'new');}
    public function edit(Request $r):Response{return $this->handle($r,'edit');}
    public function saveNew(Request $r):Response{return $this->handle($r,'save-new');}
    public function save(Request $r):Response{return $this->handle($r,'save');}
    public function preview(Request $r):Response{return $this->handle($r,'preview');}
    public function layout(Request $request): Response
    {
        return $this->layoutAction($request, 'settings');
    }

    public function saveLayout(Request $request): Response
    {
        return $this->layoutAction($request, 'save');
    }

    public function previewIndex(Request $request): Response
    {
        return $this->layoutAction($request, 'preview');
    }

    private function layoutAction(Request $request, string $mode): Response
    {
        $workspace = ['workspaceSection' => 'builder', 'workspaceBuilderEditor' => true];
        try {
            $user = $this->app->auth()->refreshUser();
            if (!$user) {
                return $this->app->redirect('/login');
            }
            if (in_array('admin', (array) ($user['roles'] ?? []), true)) {
                return $this->app->redirect('/admin');
            }
            if (!in_array('customer', (array) ($user['roles'] ?? []), true)) {
                throw new \DomainException('Blog layout unavailable.');
            }
            $service = $this->number($request->route('id'), 1);
            $customer = (int) ($user['customer_id'] ?? 0);
            if ($mode === 'preview') {
                $cursor = $request->input('before');
                $before = $cursor === null ? null : $this->number($cursor, 1);
                $topic = $this->requestedTopic($request);
                $context = $this->app->blog()->workspace($customer, $service, before: $before, includeLayout: true, topic: $topic);
                return $this->app->render('customer/blog-index-preview', $context + $workspace + ['before' => $before, 'topic' => $topic]);
            }
            $context = $this->app->blog()->workspace($customer, $service, includeLayout: true);
        } catch (\DomainException) {
            return $this->app->render('customer/articles-unavailable', [], 404);
        } catch (\Throwable) {
            return $this->app->render('customer/articles-unavailable', [], 503);
        }

        $context += $workspace;

        $status = 200;
        $notice = '';
        $savePaused = false;
        if ($mode === 'save') {
            $layout = $request->input('layout');
            $details = $request->input('show_details', '0');
            $validOptions = is_string($layout) && in_array($layout, ['reading', 'feature'], true)
                && in_array($details, ['0', '1'], true);
            if ($validOptions) {
                $context['blogLayout']['layout'] = $layout;
                $context['blogLayout']['showDetails'] = $details === '1';
            }
            $csrf = $request->input('_csrf');
            try {
                if (!is_string($csrf) || !verify_csrf($csrf)) {
                    $notice = 'Your session expired. Reopen the saved layout before trying again.';
                    $status = 403;
                    $savePaused = true;
                } elseif (!$validOptions) {
                    $notice = 'Choose a layout from the list, then save your changes.';
                    $status = 422;
                } else {
                    $revision = $this->number($request->input('revision'), 0);
                    $this->app->blog()->saveLayout($customer, $service, $revision, $layout, $details === '1', (int) $user['id']);
                    flash('success', 'Blog layout saved. Open an article preview to see it.');
                    return $this->app->redirect('/services/' . $service . '/builder/blog-layout', 303);
                }
            } catch (BlogConflict) {
                $notice = 'The saved layout changed. Open the latest layout before saving again.';
                $status = 409;
                $savePaused = true;
            } catch (\DomainException) {
                $notice = 'This layout could not be saved. Reopen the saved layout and check your choices.';
                $status = 422;
                $savePaused = true;
            } catch (\Throwable) {
                $notice = 'We could not confirm the save. Open the saved layout before trying again.';
                $status = 503;
                $savePaused = true;
            }
        }
        return $this->app->render('customer/blog-layout', $context + [
            'notice' => $notice,
            'savePaused' => $savePaused,
        ], $status);
    }


    public function timePreview(Request $request): Response
    {
        return $this->publicationTime($request, false);
    }

    public function savePublicationPlan(Request $request): Response
    {
        return $this->publicationTime($request, true);
    }

    private function publicationTime(Request $request, bool $write): Response
    {
        try {
            $user = $this->app->auth()->refreshUser();
            if (!$user) {
                return $this->app->redirect('/login');
            }
            if (in_array('admin', (array) ($user['roles'] ?? []), true)) {
                return $this->app->redirect('/admin');
            }
            if (!in_array('customer', (array) ($user['roles'] ?? []), true)) {
                throw new \DomainException('Article workspace unavailable.');
            }
            $service = $this->number($request->route('id'), 1);
            $customer = (int) ($user['customer_id'] ?? 0);
            $requestedArticle = $write ? $request->route('articleId') : $request->input('article');
            $article = $requestedArticle === null && !$write ? null : $this->number($requestedArticle, 1);
            $context = $this->app->blog()->workspace($customer, $service, $article, includePlan: true);
        } catch (\DomainException) {
            return $this->app->render('customer/articles-unavailable', [], 404);
        } catch (\Throwable) {
            return $this->app->render('customer/articles-unavailable', [], 503);
        }

        $rawTime = $write ? $request->bodyInput('local_time') : $request->input('local_time', '');
        $rawZone = $write ? $request->bodyInput('timezone') : $request->input('timezone', '');
        $localTime = is_string($rawTime) && strlen($rawTime) <= 32 ? $rawTime : '';
        $timezone = is_string($rawZone) && strlen($rawZone) <= 100 ? $rawZone : '';
        $notice = '';
        $result = null;
        $status = 200;
        $now = $this->timePreviewClock ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        if ($write && $article !== null) {
            try {
                $csrf = $request->bodyInput('_csrf');
                if (!is_string($csrf) || !verify_csrf($csrf)) {
                    throw new \DomainException('Reopen this page to refresh your session, then try again.');
                }
                $version = $this->number($request->bodyInput('plan_version'), 0);
                $action = $request->bodyInput('action');
                if ($action === 'cancel') {
                    $this->app->blog()->cancelPublicationPlan($customer, $service, $article, $version, (int) $user['id']);
                } elseif ($action === 'save') {
                    $revision = $this->number($request->bodyInput('article_revision'), 1);
                    $utc = $request->bodyInput('checked_utc');
                    if (!is_string($utc) || strlen($utc) !== 20) {
                        throw new \DomainException('Check the time again before saving your plan.');
                    }
                    $this->app->blog()->savePublicationPlan($customer, $service, $article, $revision, $version,
                        ['localTime' => $localTime, 'timezone' => $timezone, 'checkedUtc' => $utc], (int) $user['id'], $this->timePreviewClock);
                } else {
                    throw new \DomainException('Choose whether to save or cancel the publication plan.');
                }
                return $this->app->redirect('/services/' . $service . '/articles/time-preview?article=' . $article, 303);
            } catch (BlogConflict $error) {
                $notice = $error->getMessage();
                $status = 409;
            } catch (\DomainException $error) {
                $notice = $error->getMessage();
                $status = 422;
            } catch (\Throwable) {
                $notice = 'We could not confirm the change. Reopen the plan to check what was saved before trying again.';
                $status = 503;
            }
            if ($status === 409) {
                try {
                    $context = $this->app->blog()->workspace($customer, $service, $article, includePlan: true);
                } catch (\DomainException) {
                    return $this->app->render('customer/articles-unavailable', [], 404);
                } catch (\Throwable) {
                    return $this->app->render('customer/articles-unavailable', [], 503);
                }
            }
        } elseif ($request->input('check') !== null) {
            try {
                $result = (new \App\Services\BlogPublicationTimePreview())->check(
                    $localTime, $timezone, $now
                );
            } catch (\DomainException $error) {
                $notice = $error->getMessage() . ' Correct the fields below, then check again.';
                $status = 422;
            }
        }
        $zones = array_values(array_filter(
            \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC),
            static fn (string $zone): bool => $zone === 'UTC' || str_contains($zone, '/')
        ));
        $plan = $context['publicationPlan'] ?? null;
        $planUtc = $plan['utc'] ?? null;
        $releaseReviewPath = null;
        if ($article !== null && $plan !== null && !$plan['cancelled']
            && $plan['articleRevision'] === (int) $context['article']['revision']
            && (new BlogCheckedPublication($this->app))->available($customer, $service)) {
            $releaseReviewPath = '/services/' . $service . '/articles/' . $article . '/release';
        }
        return $this->app->render('customer/article-time-preview', $context + [
            'localTime' => $localTime, 'timezone' => $timezone, 'timezones' => $zones,
            'timeResult' => $result, 'notice' => $notice,
            'planElapsed' => is_string($planUtc) && $planUtc <= $now->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            'planActionsAllowed' => $status !== 503,
            'releaseReviewPath' => $releaseReviewPath,
            'workspaceSection' => 'articles',
            'workspaceArticleIndex' => false, 'message' => null,
        ], $status);
    }

    public function version(Request $r):Response{return $this->versionAction($r,false);}
    public function restore(Request $r):Response{return $this->versionAction($r,true);}
    private function versionAction(Request $r,bool $restoring):Response
    {
        try{
            $user=$this->app->auth()->refreshUser();if(!$user){return $this->app->redirect('/login');}
            if(in_array('admin',(array)($user['roles']??[]),true)){return $this->app->redirect('/admin');}
            if (!in_array('customer', (array) ($user['roles'] ?? []), true)) {
                throw new \DomainException('Website articles unavailable.');
            }
            $service=$this->number($r->route('id'),1);$id=$this->number($r->route('articleId'),1);$source=$this->number($r->route('version'),1);$customer=(int)($user['customer_id']??0);
            $context=$this->app->blog()->version($customer,$service,$id,$source);
        }catch(\DomainException){return $this->app->render('customer/articles-unavailable',[],404);}
        catch(\Throwable){return $this->app->render('customer/articles-unavailable',[],503);}
        $notice='';$status=200;$canRestore=true;
        if($restoring){
            try{
                $csrf=$r->input('_csrf');if(!is_string($csrf)||!verify_csrf($csrf)||$r->input('confirm_restore')!=='1'){throw new \DomainException('Confirmation required.');}
                $expected=$this->number($r->input('current_revision'),1);
                $this->app->blog()->restoreDraft($customer,$service,$id,$source,$expected,(int)$user['id']);
                flash('success','Saved version restored as a new private draft. Your previous draft is still in saved versions.');
                return $this->app->redirect('/services/'.$service.'/articles/'.$id);
            }catch(BlogConflict){$notice='Your current draft changed in another tab. Nothing was restored. Open the current draft and review it before opening this saved version again.';$status=409;$canRestore=false;}
            catch(\DomainException){$notice='This version could not be restored. Confirm the choice, refresh your session if needed, and check that its photo is still available.';$status=422;}
            catch(\Throwable){$notice='We could not confirm whether restoration finished. Check the current draft and saved versions before trying again.';$status=503;$canRestore=false;}
        }
        return $this->app->render('customer/article-version',array_merge($context,['notice'=>$notice,'canRestore'=>$canRestore,'workspaceSection'=>'articles','workspaceArticleIndex'=>false,'message'=>null]),$status);
    }
    private function handle(Request $r,string $mode):Response
    {
        try{
            $user=$this->app->auth()->refreshUser();if(!$user){return $this->app->redirect('/login');}
            if(in_array('admin',(array)($user['roles']??[]),true)){return $this->app->redirect('/admin');}
            if (!in_array('customer', (array) ($user['roles'] ?? []), true)) {
                throw new \DomainException('Website articles unavailable.');
            }
            $service=$this->number($r->route('id'),1);$customer=(int)($user['customer_id']??0);
            $id=in_array($mode,['edit','save','preview'],true)?$this->number($r->route('articleId'),1):null;
            $before=$mode==='list'&&$r->input('before')!==null?$this->number($r->input('before'),1):null;
            $topic = $mode === 'list' ? $this->requestedTopic($r) : null;
            $topic = $topic === '' ? null : $topic;
            $context = $this->app->blog()->workspace($customer, $service, $id, $before,
                includeLayout: $mode === 'preview', topic: $topic, includeTopics: $mode === 'list');
        }catch(\DomainException){return $this->app->render('customer/articles-unavailable',[],404);}
        catch(\Throwable){return $this->app->render('customer/articles-unavailable',[],503);}
        if ($mode === 'preview') {
            $context['releaseReviewAvailable'] = (new BlogCheckedPublication($this->app))->available($customer, $service);
        }
        $values=(array)($context['article']['content']??[]);$revision=(int)($context['article']['revision']??0);$notice='';$status=200;$unsaved=false;$recoveryRequired=false;
        if(in_array($mode,['save','save-new'],true)){
            $raw=$r->only(['title','slug','summary','body','seo_title','seo_description','author_name','category','asset_id','alt_text']);
            $values=array_map(static fn(mixed $v):string=>is_string($v)?$v:'',$raw);$unsaved=true;
            $expectedRevision=null;
            try{
                $expectedRevision=$this->number($r->input('revision'),0);
                $revision=$expectedRevision;
                $csrf=$r->input('_csrf');if(!is_string($csrf)||!verify_csrf($csrf)){throw new \DomainException('Invalid session.');}
                $saved=$this->app->blog()->saveDraft($customer,$service,$id,$raw,$revision,(int)$user['id']);
                flash('success','Article draft saved. It is not published.');return $this->app->redirect('/services/'.$service.'/articles/'.$saved);
            }catch(BlogConflict){
                $notice=$id===null
                    ? 'The draft version could not be verified. Check your article list before copying over your edits.'
                    : 'This article changed in another tab. Compare your edits below with the latest saved draft, then copy over the edits you want to keep.';
                $status=409;
                $recoveryRequired=true;
            }catch(\DomainException){
                $recoveryRequired=$expectedRevision===null;
                $notice=$recoveryRequired
                    ? 'The draft version could not be verified. Review what was saved before copying over your edits.'
                    : 'The draft was not saved. Check the title, web address and photo. If your session expired, reopen this page in a new tab. Your edits are still below.';
                $status=422;
            }catch(\Throwable){
                $notice='We could not confirm that the draft was saved. Check what was saved before copying over your edits.';
                $status=503;
                $recoveryRequired=true;
            }
        }
        $context=array_merge($context,['values'=>$values,'revision'=>$revision,'notice'=>$notice,'unsaved'=>$unsaved,'recoveryRequired'=>$recoveryRequired,'workspaceSection'=>'articles','workspaceArticleIndex'=>$mode==='list','message'=>null,'before'=>$before,'topic'=>$topic]);
        return $this->app->render('customer/'.($mode==='list'?'articles-index':($mode==='preview'?'article-preview':'article-editor')),$context,$status);
    }

    private function requestedTopic(Request $request): ?string
    {
        $topic = $request->input('topic');
        if ($topic !== null && !is_string($topic)) {
            throw new \DomainException('Invalid topic.');
        }
        return $topic;
    }

    private function number(mixed $value,int $minimum):int
    {
        if(!is_string($value)&&!is_int($value)){throw new \DomainException('Invalid identifier.');}
        $n=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>$minimum]]);if($n===false){throw new \DomainException('Invalid identifier.');}return $n;
    }
}
