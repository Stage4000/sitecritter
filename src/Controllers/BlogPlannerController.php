<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Support\CsrfToken;
use App\Support\FlashMessages;
use App\Services\BlogConflict;
use App\Services\BlogEditorialPlanner;
use App\Services\BlogPlannerQuery;
use App\Services\BlogPlannerInputNotice;
use App\Services\BlogPlannerCalendar;
use App\Services\PlatformSuperAdmin;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class BlogPlannerController
{
    public function __construct(private readonly Application $app, private readonly ?DateTimeImmutable $clock = null) {}

    public function index(Request $request): Response { return $this->handle($request, 'browse'); }
    public function review(Request $request): Response { return $this->handle($request, 'review'); }
    public function move(Request $request): Response { return $this->handle($request, 'move'); }

    private function handle(Request $request, string $action): Response
    {
        try {
            $identity = $this->identity($request);
            if ($identity instanceof Response) return $identity;
        } catch (DomainException) {
            return $this->unavailable(404);
        } catch (\Throwable) {
            return $this->unavailable(503);
        }
        $now = $this->clock ?? new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $notice = '';
        $status = 200;
        try {
            $query = BlogPlannerQuery::fromInput($request->only(['month','timezone','view','q','topic','cancelled','timing','after','draft_before','day']), $now);
        } catch (DomainException $error) {
            $query = BlogPlannerQuery::fromInput([], $now);
            $notice = BlogPlannerInputNotice::browse($error);
            $status = 422;
        }
        $planner = new BlogEditorialPlanner($this->app);
        try {
            $context = $planner->overview($identity['customer'], $identity['service'], $query, $now);
        } catch (DomainException) {
            return $this->unavailable(404);
        } catch (\Throwable) {
            return $this->unavailable(503);
        }
        $selection = [];
        $shiftDays = '7';
        $review = null;
        $canConfirm = false;
        if ($action === 'browse' && $request->input('format') === 'ical' && $status === 200) {
            try {
                $download = $planner->calendar($identity['customer'], $identity['service'], $query, $now);
                $fresh = $this->identity($request);
                if ($fresh instanceof Response) return $fresh;
                if ($fresh !== $identity) return $this->unavailable(404);
                if (!$download['calendarComplete']) {
                    $notice = 'The complete month could not be exported. Use title or topic filters to choose at most '
                        . BlogEditorialPlanner::CALENDAR_LIMIT . ' plans, then try again. No partial calendar was downloaded.';
                    $status = 422;
                } else {
                    $body = BlogPlannerCalendar::render((int)$download['website']['id'], (string)$download['website']['name'],
                        $download['plans'], $now, (string)($this->app->config()['url'] ?? 'http://localhost:8000'));
                    return new Response($body, 200, ['Content-Type'=>'text/calendar; charset=utf-8',
                        'Content-Disposition'=>'attachment; filename="sitecritter-editorial-' . $query->month . '.ics"',
                        'Cache-Control'=>'private, no-store', 'X-Content-Type-Options'=>'nosniff']);
                }
            } catch (DomainException) {
                return $this->unavailable(404);
            } catch (\Throwable) {
                return $this->unavailable(503);
            }
        }
        if ($action !== 'browse' && $status === 200) {
            $rawDays = $request->bodyInput('shift_days');
            $shiftDays = is_string($rawDays) && strlen($rawDays) <= 4 ? $rawDays : '';
            try {
                $csrf = $request->bodyInput('_csrf');
                if (!is_string($csrf) || !CsrfToken::verify($csrf)) throw new DomainException('Your session expired. Reopen the planner to refresh it before reviewing plans.');
                $rawIds = $request->bodyInput('articles');
                if (!is_array($rawIds)) throw new DomainException('Choose between 1 and 20 saved plans to move.');
                $selection = BlogEditorialPlanner::selection($rawIds);
                $days = BlogEditorialPlanner::shiftDays($rawDays);
                if ($action === 'review') {
                    $review = $planner->reviewShift($identity['customer'], $identity['service'], $selection, $days, $now);
                    $canConfirm = true;
                } else {
                    $site = PlatformSuperAdmin::id($request->bodyInput('website_id'));
                    $hash = $request->bodyInput('review_hash');
                    if ($site === null || !is_string($hash) || $request->bodyInput('confirm_move') !== '1') {
                        throw new DomainException('Review the exact changes and confirm the move before continuing.');
                    }
                    $authorize = function () use ($request, $identity): void {
                        $fresh = $this->identity($request);
                        if ($fresh instanceof Response || $fresh !== $identity) throw new DomainException('Planner account access changed.');
                    };
                    $result = $planner->confirmShift($identity['customer'], $identity['service'], $identity['actor'], $site,
                        $selection, $days, $hash, $this->clock, $authorize);
                    FlashMessages::add('success', $result['moved'] . ' private plans moved. ' . $result['held']
                        . ' recorded release approvals now need a fresh review. The calendar still shows your chosen month.');
                    return new Response('', 303, ['Location'=>$query->url($identity['service'], ['after'=>null]), 'Cache-Control'=>'private, no-store']);
                }
            } catch (BlogConflict $error) {
                $notice = $error->plannerMoveNotice();
                $status = 409;
            } catch (DomainException $error) {
                $notice = BlogPlannerInputNotice::move($error);
                $status = 422;
            } catch (\Throwable) {
                $notice = $action === 'move'
                    ? 'We could not confirm the move. Keep this page open and check the current planner in a new tab before trying again.'
                    : 'The selected plans could not be reviewed. Reopen the planner and check their current saved times.';
                $status = 503;
            }
            // Do not return an earlier account/site's private state after authority changes during an action.
            try {
                $fresh = $this->identity($request);
                if ($fresh instanceof Response) return $fresh;
                if ($fresh !== $identity) return $this->unavailable(404);
                $newContext = $planner->overview($identity['customer'], $identity['service'], $query, $now);
                if ($newContext['website']['id'] !== $context['website']['id']) {
                    $review = null;
                    $selection = [];
                    $canConfirm = false;
                    $notice = 'The website changed. Review the current planner before making changes.';
                    $status = 409;
                }
                $context = $newContext;
            } catch (DomainException) {
                return $this->unavailable(404);
            } catch (\Throwable) {
                return $this->unavailable(503);
            }
        }
        $showBlockedSelection = $status === 409 && $selection !== [] && PlatformSuperAdmin::isDirectSession()
            && !$this->app->auth()->inCustomerSupport();
        return $this->app->render('customer/article-planner', $context + ['query'=>$query, 'notice'=>$notice, 'review'=>$review,
            'canConfirm'=>$canConfirm, 'plannerActionsAllowed'=>$status !== 503, 'selection'=>$selection, 'showBlockedSelection'=>$showBlockedSelection,
            'shiftDays'=>$shiftDays, 'workspaceSection'=>'articles',
            'workspaceArticleIndex'=>false, 'message'=>null, 'now'=>$now], $status)->withHeaders(['Cache-Control'=>'private, no-store']);
    }

    /** @return array{actor:int,customer:int,service:int}|Response */
    private function identity(Request $request): array|Response
    {
        $user = $this->app->auth()->refreshUser();
        if (!$user) return $this->app->redirect('/login')->withHeaders(['Cache-Control'=>'private, no-store']);
        $roles = (array)($user['roles'] ?? []);
        if (in_array('admin', $roles, true)) return $this->app->redirect('/admin')->withHeaders(['Cache-Control'=>'private, no-store']);
        $actor = PlatformSuperAdmin::id($user['id'] ?? null);
        $customer = PlatformSuperAdmin::id($user['customer_id'] ?? null);
        $service = PlatformSuperAdmin::id($request->route('id'));
        if (!in_array('customer', $roles, true) || $actor === null || $customer === null || $service === null) throw new DomainException('Planner unavailable.');
        return ['actor'=>$actor, 'customer'=>$customer, 'service'=>$service];
    }

    private function unavailable(int $status): Response
    {
        return $this->app->render('customer/articles-unavailable', ['responseStatus'=>$status], $status)->withHeaders(['Cache-Control'=>'private, no-store']);
    }
}
