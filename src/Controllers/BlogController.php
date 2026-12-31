<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\BlogCheckedPublication;
use App\Services\BlogConflict;
use App\Services\BlogDraftFilter;
use App\Services\BlogService;
use App\Services\BlogLayoutConflict;
use App\Services\BlogLayoutSnapshot;
use App\Support\CsrfToken;
use App\Support\FlashMessages;
final class BlogController
{
    public function __construct(private readonly Application $app, private readonly ?\DateTimeImmutable $timePreviewClock = null) {}
    public function index(Request $r):Response
    {
        if ($r->input('view') === 'approvals') return (new BlogApprovalsController($this->app, $this->timePreviewClock))->index($r);
        return $this->handle($r,'list');
    }
    public function create(Request $r):Response{return $this->handle($r,'new');}
    public function edit(Request $r):Response{return $this->handle($r,'edit');}
    public function saveNew(Request $r):Response{return $this->handle($r,'save-new');}
    public function save(Request $r):Response{return $this->handle($r,'save');}
    public function preview(Request $r):Response{return $this->handle($r,'preview');}
    public function download(Request $request): Response
    {
        $headers = ['Cache-Control'=>'private, no-store', 'X-Content-Type-Options'=>'nosniff'];
        try {
            $user = $this->app->auth()->refreshUser();
            // A browser honoring the download attribute could otherwise save
            // a redirected sign-in or admin page in place of the article.
            if ($request->input('format') === 'json'
                && ($user === null || in_array('admin', (array) ($user['roles'] ?? []), true))) {
                return new Response('Article source unavailable.', $user === null ? 401 : 404, $headers);
            }
            if ($user === null) return $this->app->redirect('/login')->withHeaders($headers);
            $roles = (array) ($user['roles'] ?? []);
            if (in_array('admin', $roles, true)) return $this->app->redirect('/admin')->withHeaders($headers);
            if (!in_array('customer', $roles, true)) throw new \DomainException('Article unavailable.');
            $service = $this->number($request->route('id'), 1);
            $article = $this->number($request->route('articleId'), 1);
            $customer = (int) ($user['customer_id'] ?? 0);
            /** @var mixed $requestedVersion */
            $requestedVersion = $request->route('version');
            $sourceRevision = $requestedVersion === null ? null : $this->number($requestedVersion, 1);
            $context = $sourceRevision === null ? $this->app->blog()->workspace($customer, $service, $article)
                : $this->app->blog()->version($customer, $service, $article, $sourceRevision);
            /** @var mixed $savedArticle */
            $savedArticle = $context['article'] ?? null;
            if (!is_array($savedArticle) || ($savedArticle['id'] ?? null) !== $article
                || !is_int($savedArticle['revision'] ?? null) || $savedArticle['revision'] < 1
                || ($sourceRevision !== null && $savedArticle['revision'] !== $sourceRevision)
                || !is_array($savedArticle['content'] ?? null)) {
                throw new \DomainException('Saved article source unavailable.');
            }
            $revision = $savedArticle['revision'];
            $format = $request->input('format', 'text');
            if ($format !== 'text' && $format !== 'json') {
                throw new \DomainException('Article source unavailable.');
            }
            $text = $format === 'json' ? \App\Services\BlogDraftSource::render($savedArticle['content'], $revision)
                : \App\Services\BlogDraftText::render($savedArticle['content'], $revision);
        } catch (\DomainException) {
            return $this->app->render('customer/articles-unavailable', [], 404)->withHeaders($headers);
        } catch (\Throwable) {
            return $this->app->render('customer/articles-unavailable', [], 503)->withHeaders($headers);
        }
        return new Response($text, 200, $headers + ['Content-Type'=>($format==='json'?'application/json':'text/plain').'; charset=utf-8',
            'Content-Disposition'=>'attachment; filename="article-'.$article.'-version-'.$revision.($format==='json'?'.json':'.txt').'"']);
    }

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
        $json = $mode === 'save' && $this->acceptsJson($request);
        try {
            $user = $this->app->auth()->refreshUser();
            if ($user === null || $user === []) return $json ? $this->layoutJson(['ok'=>false,'message'=>'Sign in before saving this layout.'],401) : $this->app->redirect('/login');
            $roles = (array)($user['roles']??[]);
            if (in_array('admin',$roles,true)) return $json ? $this->layoutJson(['ok'=>false,'message'=>'Use this website’s customer account.'],403) : $this->app->redirect('/admin');
            if (!in_array('customer',$roles,true)) throw new \DomainException('Blog layout unavailable.');
            $actor = $this->number($user['id']??null,1);
            $service = $this->number($request->route('id'),1);
            $customer = $this->number($user['customer_id']??null,1);
            if ($mode === 'preview') {
                $before = $this->optionalIdentifier($request->input('before'));
                $topic = $this->requestedTopic($request);
                $context = $this->app->blog()->workspace($customer,$service,before:$before,includeLayout:true,topic:$topic);
                return $this->app->render('customer/blog-index-preview',$context+$workspace+['before'=>$before,'topic'=>$topic]);
            }
            // The normal list cursor is exclusive. Begin the sketch at the
            // requested saved story so even older drafts work in one scoped read.
            $story = $this->optionalIdentifier($request->input('story'));
            $before = $story !== null && $story < PHP_INT_MAX ? $story + 1 : null;
            $context = $this->app->blog()->workspace($customer, $service, before:$before, includeLayout:true);
            if ($story !== null && ($context['articles'][0]['id'] ?? null) !== $story) {
                throw new \DomainException('Story unavailable for this Blog.');
            }
            $context['layoutStory'] = $story;
            $website = $this->layoutWebsiteId($context['website'] ?? null);
            $savedLayout = $this->savedLayoutValues($context['blogLayout'] ?? null);
            $identity = BlogLayoutSnapshot::identity($actor,$customer,$service,$website);
            $snapshot = BlogLayoutSnapshot::scoped(BlogLayoutSnapshot::receipt($savedLayout),$identity);
        } catch (\DomainException) {
            return $json ? $this->layoutJson(['ok'=>false,'message'=>'This Blog layout is unavailable. Reopen this website.'],404) : $this->app->render('customer/articles-unavailable',[],404);
        } catch (\Throwable) {
            return $json ? $this->layoutJson(['ok'=>false,'message'=>'The saved layout could not be opened. Keep your choices and review a fresh copy.'],503) : $this->app->render('customer/articles-unavailable',[],503);
        }
        $context += $workspace;
        $revision = $snapshot['revision'];
        $status = 200; $notice = ''; $savePaused = false; $current = null;
        if ($mode === 'save') {
            if ($request->bodyInput('layout_identity') !== $identity) {
                return $json ? $this->layoutJson(['ok'=>false,'message'=>'This form belongs to a different account or website. Keep your choices and reopen the layout.'],403)
                    : new Response('This form belongs to a different account or website. Reopen the layout.',403);
            }
            $layout = self::text($request->bodyInput('layout'));
            $details = self::text($request->bodyInput('show_details') ?? '0');
            $valid = $layout !== null && BlogLayoutSnapshot::supported($layout) && in_array($details,['0','1'],true);
            if ($valid) {
                $context['blogLayout'] = array_replace($savedLayout, ['layout'=>$layout, 'showDetails'=>$details === '1']);
            }
            $attempted = false;
            try {
                if (!self::validFormToken($request->bodyInput('_csrf'))) {
                    if ($json) return $this->layoutJson(['ok'=>false,'message'=>'Your session needs refreshing. Keep your choices and review a fresh copy.'],419);
                    $notice = 'Your session needs refreshing. Keep this copy open while you compare with a fresh layout.';
                    $status = 403; $savePaused = true;
                } elseif (!$valid) {
                    if ($json) return $this->layoutJson(['ok'=>false,'errors'=>['choices'=>'Choose a layout and whether to show author and topic, then save again.']],422);
                    $notice = 'Choose a layout from the list, then save your changes.'; $status = 422;
                } else {
                    $rawRevision = $request->bodyInput('revision');
                    if ((!is_string($rawRevision) && !is_int($rawRevision)) || !preg_match('/^(0|[1-9][0-9]*)$/D',(string)$rawRevision)) throw new \DomainException('Invalid layout revision.');
                    $expected = $this->number($rawRevision,0); $revision = (string)$expected;
                    $authorize = function () use ($actor,$customer):void {
                        $fresh = $this->app->auth()->refreshUser();
                        if ((int)($fresh['id']??0)!==$actor || (int)($fresh['customer_id']??0)!==$customer
                            || !in_array('customer',(array)($fresh['roles']??[]),true) || in_array('admin',(array)($fresh['roles']??[]),true)) {
                            throw new \DomainException('Blog layout access changed.');
                        }
                    };
                    $attempted = true;
                    $receipt = $this->app->blog()->saveLayout($customer,$service,$expected,$layout,$details==='1',$actor,$website,$authorize);
                    if ($json) return $this->layoutJson(['ok'=>true,'snapshot'=>BlogLayoutSnapshot::scoped($receipt,$identity)]);
                    FlashMessages::add('success','Blog layout saved. Open an article preview to see it.');
                    $path = '/services/' . $service . '/builder/blog-layout';
                    return $this->app->redirect($story === null ? $path : $path . '?story=' . $story, 303);
                }
            } catch (BlogLayoutConflict $conflict) {
                $current = BlogLayoutSnapshot::scoped($conflict->current,$identity);
                if ($json) return $this->layoutJson(['ok'=>false,'current'=>$current,'message'=>'The saved layout changed. Compare a fresh copy before saving again.'],409);
                $notice = 'The saved layout changed. Keep your choices below and compare a fresh copy before making another change.';
                $status = 409; $savePaused = true;
            } catch (\DomainException) {
                $status = $attempted ? 403 : 422;
                if ($json) return $this->layoutJson(['ok'=>false,'message'=>'This layout could not be verified. Keep your choices and review a fresh copy.'],$status);
                $notice = 'This layout could not be verified. Keep your choices and review a fresh copy.'; $savePaused = true;
            } catch (\Throwable) {
                if ($json) return $this->layoutJson(['ok'=>false,'message'=>'Saving could not be confirmed. Keep your choices and compare a fresh copy before making another change.'],503);
                $notice = 'We could not confirm the save. Keep this copy open while you compare the saved layout.'; $status = 503; $savePaused = true;
            }
        }
        return $this->app->render('customer/blog-layout',$context+[
            'notice'=>$notice,'savePaused'=>$savePaused,'layoutSnapshot'=>$snapshot,'layoutRevision'=>$revision,'currentLayoutSnapshot'=>$current,
        ],$status);
    }

    private function layoutWebsiteId(mixed $website): int
    {
        if (!is_array($website) || !is_int($website['id'] ?? null) || $website['id'] < 1) {
            throw new \RuntimeException('Saved Blog website is invalid.');
        }
        return $website['id'];
    }

    /** @return array{layout:string,showDetails:bool,revision:int} */
    private function savedLayoutValues(mixed $stored): array
    {
        if (!is_array($stored) || !is_string($stored['layout'] ?? null) || !BlogLayoutSnapshot::supported($stored['layout'])
            || !is_bool($stored['showDetails'] ?? null) || !is_int($stored['revision'] ?? null) || $stored['revision'] < 0) {
            throw new \RuntimeException('Stored Blog layout is invalid.');
        }
        return ['layout'=>$stored['layout'], 'showDetails'=>$stored['showDetails'], 'revision'=>$stored['revision']];
    }

    /** @param array<mixed> $body */
    private function layoutJson(array $body,int $status=200): Response
    {
        return new Response(json_encode($body,JSON_THROW_ON_ERROR),$status,
            ['Content-Type'=>'application/json; charset=utf-8','Cache-Control'=>'no-store','Vary'=>'Accept']);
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
            if ($user === null || $user === []) {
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
            $article = $write
                ? $this->number($request->route('articleId'), 1)
                : $this->optionalIdentifier($request->input('article'));
            $context = $this->app->blog()->workspace($customer, $service, $article, includePlan: true);
        } catch (\DomainException) {
            return $this->app->render('customer/articles-unavailable', [], 404);
        } catch (\Throwable) {
            return $this->app->render('customer/articles-unavailable', [], 503);
        }

        $localTime = self::boundedText($write ? $request->bodyInput('local_time') : $request->input('local_time'), 32);
        $timezone = self::boundedText($write ? $request->bodyInput('timezone') : $request->input('timezone'), 100);
        $notice = '';
        $result = null;
        $status = 200;
        $now = $this->timePreviewClock ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $plannerReturn = \App\Services\BlogPlannerQuery::returnContext($request->only([
            'planner_month','planner_timezone','planner_view','planner_q','planner_topic','planner_day','planner_cancelled','planner_timing',
        ]), $now);
        if ($write && $article !== null) {
            try {
                if (!self::validFormToken($request->bodyInput('_csrf'))) {
                    throw new \DomainException('Reopen this page to refresh your session, then try again.');
                }
                $version = $this->number($request->bodyInput('plan_version'), 0);
                $action = self::text($request->bodyInput('action'));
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
                $returnState = $plannerReturn === null ? '' : '&' . http_build_query($plannerReturn->handoff(), '', '&', PHP_QUERY_RFC3986);
                return $this->app->redirect('/services/' . $service . '/articles/time-preview?article=' . $article . $returnState, 303);
            } catch (BlogConflict $error) {
                $notice = $error->publicationPlanNotice();
                $status = 409;
            } catch (\DomainException $error) {
                $notice = \App\Services\BlogPublicationInputNotice::save($error);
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
                $notice = \App\Services\BlogPublicationInputNotice::preview($error);
                $status = 422;
            }
        }
        $zones = array_values(array_filter(
            \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC),
            static fn (string $zone): bool => $zone === 'UTC' || str_contains($zone, '/')
        ));
        $plan = self::arrayOrEmpty($context['publicationPlan'] ?? null);
        $articleSnapshot = self::arrayOrEmpty($context['article'] ?? null);
        $planUtc = self::text($plan['utc'] ?? null);
        $releaseReviewPath = null;
        if ($article !== null && ($plan['cancelled'] ?? null) === false
            && $this->sameSavedRevision($plan['articleRevision'] ?? null, $articleSnapshot['revision'] ?? null)
            && (new BlogCheckedPublication($this->app))->available($customer, $service)) {
            $releaseReviewPath = '/services/' . $service . '/articles/' . $article . '/release';
        }
        // The rendering boundary consumes named values only.
        /** @var array<string,mixed> $viewContext */
        $viewContext = array_filter($context, static fn (int|string $key): bool => is_string($key), ARRAY_FILTER_USE_KEY);
        return $this->app->render('customer/article-time-preview', $viewContext + [
            'localTime' => $localTime, 'timezone' => $timezone, 'timezones' => $zones,
            'timeResult' => $result, 'notice' => $notice,
            'recordedOffset' => \App\Services\BlogPublicationTimePreview::recordedOffsetSeconds($plan['localTime'] ?? null, $planUtc),
            'planElapsed' => $planUtc !== null && $planUtc <= $now->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            'planActionsAllowed' => $status !== 503,
            'releaseReviewPath' => $releaseReviewPath,
            'plannerReturnPath' => $plannerReturn?->url($service), 'plannerHandoff' => $plannerReturn?->handoff() ?? [],
            'workspaceSection' => 'articles',
            'workspaceArticleIndex' => false, 'message' => null,
        ], $status);
    }

    public function version(Request $r):Response{return $this->versionAction($r,false);}
    public function restore(Request $r):Response{return $this->versionAction($r,true);}
    private function versionAction(Request $r,bool $restoring):Response
    {
        try{
            $user=$this->app->auth()->refreshUser();if($user===null||$user===[]){return $this->app->redirect('/login');}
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
                $csrf=$r->bodyInput('_csrf');if(!is_string($csrf)||!CsrfToken::verify($csrf)||$r->input('confirm_restore')!=='1'){throw new \DomainException('Confirmation required.');}
                $expected=$this->number($r->input('current_revision'),1);
                $this->app->blog()->restoreDraft($customer,$service,$id,$source,$expected,(int)$user['id']);
                FlashMessages::add('success','Saved version restored as a new private draft. Your previous draft is still in saved versions.');
                return $this->app->redirect('/services/'.$service.'/articles/'.$id);
            }catch(BlogConflict){$notice='Your current draft changed in another tab. Nothing was restored. Open the current draft and review it before opening this saved version again.';$status=409;$canRestore=false;}
            catch(\DomainException){$notice='This version could not be restored. Confirm the choice, refresh your session if needed, and check that its photo is still available.';$status=422;}
            catch(\Throwable){$notice='We could not confirm whether restoration finished. Check the current draft and saved versions before trying again.';$status=503;$canRestore=false;}
        }
        return $this->app->render('customer/article-version',array_merge($context,['notice'=>$notice,'canRestore'=>$canRestore,'workspaceSection'=>'articles','workspaceArticleIndex'=>false,'message'=>null]),$status);
    }
    private function handle(Request $r,string $mode):Response
    {
        if ($mode==='save' && $this->acceptsJson($r)) {
            return $this->saveInlineDraft($r);
        }
        try{
            $user=$this->app->auth()->refreshUser();if($user===null||$user===[]){return $this->app->redirect('/login');}
            if(in_array('admin',(array)($user['roles']??[]),true)){return $this->app->redirect('/admin');}
            if (!in_array('customer', (array) ($user['roles'] ?? []), true)) {
                throw new \DomainException('Website articles unavailable.');
            }
            $service=$this->number($r->route('id'),1);$customer=(int)($user['customer_id']??0);
            $id=in_array($mode,['edit','save','preview'],true)?$this->number($r->route('articleId'),1):null;
            $before=$mode==='list'&&$r->input('before')!==null?$this->number($r->input('before'),1):null;
            $titleSearch = $mode === 'list' ? BlogService::titleSearch($r->input('q', '')) : '';
            $titleSearchInvalid = $titleSearch === null;
            $titleSearch = $titleSearch ?? '';
            $topic = $mode === 'list' ? $this->requestedTopic($r) : null;
            $topic = $topic === '' ? null : $topic;
            $releaseFilter = null;
            $filterInvalid = false;
            if ($mode === 'list' && !$titleSearchInvalid) {
                try {
                    $releaseFilter = BlogDraftFilter::requested($r->input('check_release'), $r->input('release_filter'));
                } catch (\InvalidArgumentException) {
                    $filterInvalid = true;
                }
            }
            $context = $this->app->blog()->workspace($customer, $service, $id, $before,
                includeLayout: $mode === 'preview', topic: $topic, includeTopics: in_array($mode, ['list','new','edit','save','save-new'], true),
                titleSearch: $titleSearch, releaseFilter: $releaseFilter);
            if ($mode === 'new' && ($r->input('from_article') !== null || $r->input('from_version') !== null)) {
                $sourceId = $this->number($r->input('from_article'), 1);
                $sourceVersion = $this->number($r->input('from_version'), 1);
                $source = $this->app->blog()->version($customer, $service, $sourceId, $sourceVersion);
                /** @var mixed $sourceArticle */
                $sourceArticle = $source['article'] ?? null;
                /** @var mixed $coverUnavailable */
                $coverUnavailable = $source['sourceCoverUnavailable'] ?? null;
                /** @var mixed $inlineUnavailable */
                $inlineUnavailable = $source['sourceInlinePhotosUnavailable'] ?? null;
                if (!is_array($sourceArticle) || ($sourceArticle['id'] ?? null) !== $sourceId
                    || ($sourceArticle['revision'] ?? null) !== $sourceVersion
                    || !is_array($sourceArticle['content'] ?? null) || !is_string($sourceArticle['content']['title'] ?? null)
                    || !is_bool($coverUnavailable) || !is_bool($inlineUnavailable)) {
                    throw new \RuntimeException('The saved article copy could not be verified.');
                }
                $copied = $sourceArticle['content'];
                $sourceTitle = $copied['title'];
                $copied['title'] = 'Copy of ' . mb_strcut($sourceTitle, 0, 192, 'UTF-8');
                $copied['slug'] = '';
                if ($coverUnavailable) {
                    $copied['asset_id'] = null;
                    $copied['alt_text'] = '';
                }
                $context['draftCopyValues'] = $copied;
                $context['draftCopySource'] = ['id'=>$sourceId, 'revision'=>$sourceVersion,
                    'title'=>$sourceTitle, 'photoOmitted'=>$coverUnavailable, 'inlinePhotosUnavailable'=>$inlineUnavailable];
            }
            $context['versionHistoryOpen'] = $mode === 'edit' && $r->input('versions') === 'latest';
            if ($mode === 'edit' && $id !== null && $r->input('versions_before') !== null) {
                $context = array_replace($context, $this->app->blog()->savedVersions($customer, $service, $id,
                    $this->number($r->input('versions_before'), 1)));
            }
            if ($mode === 'list' && ($context['selectedBlogState'] ?? '') === 'builder-changed') {
                $publication = new BlogCheckedPublication($this->app);
                $context['canReviewAfterChange'] = $publication->canGuideOwner($user)
                    && \App\Services\BuilderService::usesCheckedReleases($this->app, $service);
            }
            if ($mode === 'list') { $context['articlePlans'] = $this->app->blog()->publicationPlansForDrafts($customer, $service, array_column($context['articles'], 'id')); }
        }catch(\DomainException){return $this->app->render('customer/articles-unavailable',[],404);}
        catch(\Throwable){return $this->app->render('customer/articles-unavailable',[],503);}
        $draftListContext = '';
        if ($id !== null && in_array($mode, ['edit', 'preview', 'save'], true)) {
            $returnQuery = $this->articleListReturnQuery($r, $id);
            $listPath = '/services/' . $service . '/articles';
            if ($returnQuery !== null) {
                $encoded = http_build_query($returnQuery, '', '&', PHP_QUERY_RFC3986);
                $listPath .= ($encoded === '' ? '' : '?' . $encoded) . '#article-draft-' . $id;
                $draftListContext = '?from_drafts=1' . ($encoded === '' ? '' : '&' . $encoded);
            }
            $context['articleListReturnPath'] = $listPath;
            $context['articleDraftListContext'] = $draftListContext;
        }
        if ($mode === 'preview' && $id !== null) {
            $context['releaseReviewAvailable'] = (new BlogCheckedPublication($this->app))->available($customer, $service);
            /** @var mixed $plannerSection */
            $plannerSection = $r->input('planner_from');
            if (is_string($plannerSection) && in_array($plannerSection, ['plans', 'drafts'], true)) {
                $return = \App\Services\BlogPlannerQuery::returnContext($r->only([
                    'planner_month','planner_timezone','planner_view','planner_q','planner_topic','planner_day',
                    'planner_cancelled','planner_timing','planner_after','planner_draft_before',
                ]), $this->timePreviewClock ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC')), includePaging: true);
                if ($return !== null) {
                    $context['articlePlannerReturnPath'] = $return->url($service) . '#planner-' . $plannerSection;
                }
            }
        }
        $values=(array)($context['draftCopyValues']??$context['article']['content']??[]);$revision=(int)($context['article']['revision']??0);$notice=$titleSearchInvalid?'Use up to 80 characters on one line to search saved article titles or summaries. Showing drafts without the search.':'';$status=$titleSearchInvalid?422:200;$unsaved=isset($context['draftCopySource']);$recoveryRequired=false;
        if ($filterInvalid) {
            $notice = 'That release filter is unavailable. Showing drafts without a release comparison.';
            $status = 422;
        }
        if(in_array($mode,['save','save-new'],true)){
            $raw=[];foreach(['title','slug','summary','body','seo_title','seo_description','author_name','category','asset_id','alt_text','body_mode','body_blocks','body_action','body_undo'] as $field)$raw[$field]=$r->bodyInput($field);
            $raw['body_mode']=$raw['body_mode']??'plain';$raw['body']=$raw['body']??'';
            $raw['body_blocks']=$raw['body_blocks']??[];$raw['body_undo']=$raw['body_undo']??'';
            $values=array_map(static fn(mixed $v):string=>is_string($v)?$v:'',$raw);$unsaved=true;
            try {$values['body_blocks']=\App\Services\BlogBodyComposer::rows($raw['body_blocks']);$values['body_undo']=\App\Services\BlogBodyComposer::undo($raw['body_undo']);}
            catch(\DomainException) {$values['body_blocks']=[];$values['bodyInvalid']=true;}
            if(!is_string($raw['body_mode']) || !in_array($raw['body_mode'],['plain','structured'],true) || ($raw['body_mode']==='plain'&&!is_string($raw['body'])))$values['bodyInvalid']=true;
            $expectedRevision=null;
            try{
                $expectedRevision=$this->number($r->bodyInput('revision'),0);
                $revision=$expectedRevision;
                $csrf=$r->bodyInput('_csrf');if(!is_string($csrf)||!CsrfToken::verify($csrf)){throw new \DomainException('Invalid session.');}
                if(!empty($values['bodyInvalid']))throw new \DomainException('The article body could not be retained.');
                if(is_string($raw['body_action'])&&$raw['body_action']!=='') {
                    $values=array_replace($values,\App\Services\BlogBodyComposer::compose($raw,$raw['body_action']));
                    $notice='Your article sections changed on this page. Nothing was saved or published. Choose Save draft to keep them.';
                } else {
                    if(is_array($context['article']['content']['body']??null)&&$raw['body_mode']!=='structured')throw new BlogConflict('Open the structured article editor to keep every section.');
                    $raw['body']=\App\Services\BlogArticleBody::fromInput($raw);
                    $saved=$this->app->blog()->saveDraft($customer,$service,$id,$raw,$revision,(int)$user['id']);
                    \App\Support\FlashMessages::add('success', 'Article draft saved. It is not published.');
                    return $this->app->redirect('/services/' . $service . '/articles/' . $saved . $draftListContext);
                }
            }catch(BlogConflict){
                $notice=$id===null
                    ? 'The draft version could not be verified. Check your article list before copying over your edits.'
                    : 'This article changed in another tab. Compare your edits below with the latest saved draft, then copy over the edits you want to keep.';
                $status=409;
                $recoveryRequired=true;
            }catch(\App\Services\BlogDraftValidation $error){
                $notice=\App\Services\BlogDraftSaveNotice::forValidation($error);$status=422;$recoveryRequired=false;
            }catch(\DomainException){
                $recoveryRequired=$expectedRevision===null||!empty($values['bodyInvalid']);
                $notice=$recoveryRequired
                    ? (!empty($values['bodyInvalid'])?'This body could not be safely retained. Keep the original tab or use browser Back to recover it, then compare the saved draft. No replacement body was saved.':'The draft version could not be verified. Review what was saved before copying over your edits.')
                    : 'The draft was not saved. Check the title, web address and photo. If your session expired, reopen this page in a new tab. Your edits are still below.';
                $status=422;
            }catch(\Throwable){
                $notice='We could not confirm that the draft was saved. Check what was saved before copying over your edits.';
                $status=503;
                $recoveryRequired=true;
            }
        }
        $context=array_merge($context,['values'=>$values,'revision'=>$revision,'notice'=>$notice,'unsaved'=>$unsaved,'recoveryRequired'=>$recoveryRequired,'workspaceSection'=>'articles','workspaceArticleIndex'=>$mode==='list','message'=>null,'before'=>$before,'topic'=>$topic,'titleSearch'=>$titleSearch,
            'draftIdentity'=>(int)$user['id'].':'.$customer.':'.$service.':'.(int)$context['website']['id'].':'.($id??0)]);
        $response = $this->app->render('customer/'.($mode==='list'?'articles-index':($mode==='preview'?'article-preview':'article-editor')),$context,$status);
        return $releaseFilter !== null || $filterInvalid || isset($context['draftCopySource'])
            ? $response->withHeaders(['Cache-Control'=>'private, no-store']) : $response;
    }

    private function saveInlineDraft(Request $request): Response
    {
        $nonce=self::text($request->bodyInput('draft_request_id')) ?? '';
        $nonce=preg_match('/^[a-f0-9]{32}$/D',$nonce) === 1 ? $nonce : '';
        $reply=static fn(array $body,int $status=200):Response=>new Response(
            json_encode($body+['request_id'=>$nonce],JSON_THROW_ON_ERROR),$status,
            ['Content-Type'=>'application/json; charset=utf-8','Cache-Control'=>'private, no-store','Vary'=>'Accept']);
        try {
            $user=$this->app->auth()->refreshUser();
            if ($user === null || $user === []) return $reply(['ok'=>false,'message'=>'Sign in before saving this article.'],401);
            $roles=(array)($user['roles']??[]);
            if (!in_array('customer',$roles,true) || in_array('admin',$roles,true)) {
                return $reply(['ok'=>false,'message'=>'Use this website’s customer account.'],403);
            }
            $actor=$this->number($user['id']??null,1);$customer=$this->number($user['customer_id']??null,1);
            $service=$this->number($request->route('id'),1);$article=$this->number($request->route('articleId'),1);
            $context=$this->app->blog()->workspace($customer,$service,$article);
            $website=(int)$context['website']['id'];$identity=$actor.':'.$customer.':'.$service.':'.$website.':'.$article;
            if ($request->bodyInput('draft_identity')!==$identity) return $reply(['ok'=>false,'message'=>'This form belongs to a different account or website. Open a fresh saved copy.'],403);
        } catch (\DomainException) {
            return $reply(['ok'=>false,'message'=>'This article is unavailable. Keep your edits and reopen the website.'],404);
        } catch (\Throwable) {
            return $reply(['ok'=>false,'message'=>'The saved article could not be opened. Keep your edits and compare a fresh copy.'],503);
        }
        $csrf=$request->bodyInput('_csrf');
        if (!is_string($csrf) || !CsrfToken::verify($csrf)) return $reply(['ok'=>false,'message'=>'Your session needs refreshing. Keep your edits and compare a fresh copy.'],419);
        $version=$request->bodyInput('revision');
        if ($nonce==='' || !is_string($version) || !preg_match('/^[1-9][0-9]*$/D',$version)) return $reply(['ok'=>false,'message'=>'The draft version could not be verified. Open a fresh saved copy.'],409);
        $raw = [];
        try {
            $expected=$this->number($version,1);
            foreach (['title','slug','summary','body','seo_title','seo_description','author_name','category','asset_id','alt_text'] as $field) $raw[$field]=$request->bodyInput($field)??'';
            $authorize=function()use($actor,$customer):void {
                $fresh=$this->app->auth()->refreshUser();$roles=(array)($fresh['roles']??[]);
                if ((int)($fresh['id']??0)!==$actor || (int)($fresh['customer_id']??0)!==$customer
                    || !in_array('customer',$roles,true) || in_array('admin',$roles,true)) throw new \DomainException('Article access changed.');
            };
            if(is_array($context['article']['content']['body']??null))throw new BlogConflict('Use the structured article editor to keep every section.');
            $receipt=$this->app->blog()->saveDraftWithReceipt($customer,$service,$article,$raw,$expected,$actor,$website,$authorize);
            return $reply(['ok'=>true,'identity'=>$identity,'receipt'=>$receipt]);
        } catch (BlogConflict) {
            return $reply(['ok'=>false,'message'=>'This article changed in another save. Compare a fresh saved copy before saving again.'],409);
        } catch (\App\Services\BlogDraftValidation $error) {
            $rejected = ['ok'=>false,'errors'=>['draft'=>\App\Services\BlogDraftSaveNotice::forValidation($error)]];
            if ($error->getMessage() === \App\Services\BlogDraftValidation::ADDRESS) {
                $rejected['field'] = 'slug';
            } elseif ($error->getMessage() === \App\Services\BlogDraftValidation::INVALID_TEXT) {
                $over = \App\Services\BlogDraftValidation::overLimit($raw);
                $first = array_key_first($over);
                if ($first !== null) {
                    $rejected['field'] = $first;
                    $rejected['errors']['draft'] = sprintf(
                        '%s uses %d of %d bytes. Shorten this field before saving.',
                        \App\Services\BlogDraftSaveNotice::label($first),
                        $over[$first],
                        \App\Services\BlogDraftValidation::BYTE_LIMITS[$first]
                    );
                }
            }
            return $reply($rejected,422);
        } catch (\DomainException) {
            return $reply(['ok'=>false,'message'=>'This draft could not be verified. Keep your edits and compare a fresh copy.'],403);
        } catch (\Throwable) {
            return $reply(['ok'=>false,'message'=>'Saving could not be confirmed. Keep your edits and compare a fresh saved copy.'],503);
        }
    }

    /** @return array<string, int|string>|null */
    private function articleListReturnQuery(Request $request, int $article): ?array
    {
        if ($request->input('from_drafts') !== '1') {
            return null;
        }

        $query = [];
        try {
            $topic = $this->requestedTopic($request);
            if ($topic !== null) {
                // Match the exact topic bounds enforced by BlogService for draft lists.
                if ($topic === '' || $topic !== trim($topic) || strlen($topic) > 80 || preg_match('//u', $topic) !== 1
                    || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $topic)
                ) {
                    return null;
                }
                $query['topic'] = $topic;
            }
            $titleSearch = BlogService::titleSearch($request->input('q', ''));
            if ($titleSearch === null) { return null; }
            if ($titleSearch !== '') { $query['q'] = $titleSearch; }
            if ($request->input('check_release') === '1') { $query['check_release'] = '1'; }
            $before = $this->optionalIdentifier($request->input('before'));
            if ($before !== null) {
                $query['before'] = $before;
                if ($article >= $query['before']) {
                    return null;
                }
            }
            $filter = BlogDraftFilter::requested($query['check_release'] ?? null, $request->input('release_filter'));
            if ($filter !== null) {
                $query += $filter->query();
            }
        } catch (\DomainException|\InvalidArgumentException) {
            return null;
        }

        return $query;
    }

    private function requestedTopic(Request $request): ?string
    {
        $topic = $request->input('topic');
        if ($topic !== null && !is_string($topic)) {
            throw new \DomainException('Invalid topic.');
        }
        return $topic;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    private static function boundedText(mixed $value, int $limit): string
    {
        return is_string($value) && strlen($value) <= $limit ? $value : '';
    }

    private function acceptsJson(Request $request): bool
    {
        $accept = self::text($request->header('Accept'));
        return $accept !== null && str_contains(strtolower($accept), 'application/json');
    }

    private static function validFormToken(mixed $token): bool
    {
        return is_string($token) && CsrfToken::verify($token);
    }

    private function optionalIdentifier(mixed $value): ?int
    {
        return $value === null ? null : $this->number($value, 1);
    }

    /** @return array<mixed> */
    private static function arrayOrEmpty(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    private function sameSavedRevision(mixed $planned, mixed $saved): bool
    {
        if (!is_int($planned)) return false;
        try {
            return $planned === $this->number($saved, 1);
        } catch (\DomainException) {
            return false;
        }
    }

    private function number(mixed $value,int $minimum):int
    {
        if(!is_string($value)&&!is_int($value)){throw new \DomainException('Invalid identifier.');}
        $n=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>$minimum]]);if($n===false){throw new \DomainException('Invalid identifier.');}return $n;
    }
}
