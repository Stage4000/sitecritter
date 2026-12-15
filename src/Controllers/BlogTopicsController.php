<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Support\CsrfToken;
use App\Support\FlashMessages;
use App\Services\BlogConflict;
use App\Services\BlogTopicDirectory;
use App\Services\BlogTopicQuery;
use App\Services\BlogTopicRejected;
use App\Services\BlogTopicRejection;
use App\Services\PlatformSuperAdmin;
use DomainException;

final class BlogTopicsController
{
    public function __construct(private readonly Application $app) {}

    public function index(Request $request): Response { return $this->handle($request, 'browse'); }
    public function review(Request $request): Response { return $this->handle($request, 'review'); }
    public function confirm(Request $request): Response { return $this->handle($request, 'confirm'); }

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
        $status = 200;
        $notice = '';
        try {
            $query = BlogTopicQuery::fromInput($request->only(['topic','unclassified','q','before','topic_after']));
        } catch (BlogTopicRejected $error) {
            $query = BlogTopicQuery::fromInput([]);
            $status = 422;
            $notice = $error->reason->value . ' Showing the newest drafts so you can choose again.';
        }
        $directory = new BlogTopicDirectory($this->app);
        try {
            $context = $directory->overview($identity['customer'], $identity['service'], $query);
        } catch (DomainException) {
            return $this->unavailable(404);
        } catch (\Throwable) {
            return $this->unavailable(503);
        }
        $selection = [];
        $review = null;
        $topicAction = 'assign';
        $destination = '';
        if ($action !== 'browse' && $status === 200) {
            $rawDestination = $request->bodyInput('destination_topic');
            $destination = is_string($rawDestination) && strlen($rawDestination) <= 320 ? $rawDestination : '';
            $topicAction = $request->bodyInput('topic_action') === 'clear' ? 'clear' : 'assign';
            try {
                $csrf = $request->bodyInput('_csrf');
                if (!is_string($csrf) || !CsrfToken::verify($csrf)) {
                    $status = 419;
                    throw new BlogTopicRejected(BlogTopicRejection::SessionExpired);
                }
                $ids = $request->bodyInput('articles');
                if (!is_array($ids)) throw new BlogTopicRejected(BlogTopicRejection::BatchSize);
                $selection = BlogTopicQuery::selection($ids);
                $target = BlogTopicQuery::destination($request->bodyInput('topic_action'), $rawDestination);
                if ($action === 'review') {
                    $review = $this->app->blog()->reviewTopicChanges($identity['customer'], $identity['service'], $selection, $target);
                } else {
                    $site = PlatformSuperAdmin::id($request->bodyInput('website_id'));
                    $hash = $request->bodyInput('review_hash');
                    if ($site === null || !is_string($hash) || $request->bodyInput('confirm_topics') !== '1') {
                        throw new BlogTopicRejected(BlogTopicRejection::ConfirmReview);
                    }
                    $authorize = function () use ($request, $identity): void {
                        $fresh = $this->identity($request);
                        if ($fresh instanceof Response || $fresh !== $identity) throw new DomainException('Article account access changed.');
                    };
                    $result = $this->app->blog()->confirmTopicChanges($identity['customer'], $identity['service'], $identity['actor'],
                        $site, $selection, $target, $hash, $authorize);
                    FlashMessages::add('success', $result['changed'] . ' saved drafts organized. ' . $result['plansCancelled']
                        . ' private time plans cancelled. ' . $result['approvalsHeld'] . ' pending release approvals need review.');
                    return new Response('', 303, ['Location'=>$query->url($identity['service'],
                        ['topic'=>$target === '' ? null : $target, 'unclassified'=>$target === '' ? '1' : null,
                            'before'=>null, 'topic_after'=>null]), 'Cache-Control'=>'private, no-store']);
                }
            } catch (BlogConflict $error) {
                $status = 409;
                $notice = $error->topicOrganizationNotice();
            } catch (BlogTopicRejected $error) {
                if ($status !== 419) $status = 422;
                $notice = $error->reason->value;
            } catch (DomainException) {
                $status = 422;
                $notice = 'Topic changes could not be reviewed. Reopen the current drafts and try again.';
            } catch (\Throwable) {
                $status = 503;
                $notice = $action === 'confirm'
                    ? 'We could not confirm the changes. Keep this page open and check current saved drafts in a new tab before trying again.'
                    : 'We could not review those drafts. Open current topic organization in a new tab and check their saved versions.';
            }
            // Reauthorize before returning private data after any action or failed confirmation.
            try {
                $fresh = $this->identity($request);
                if ($fresh instanceof Response) return $fresh;
                if ($fresh !== $identity) return $this->unavailable(404);
                $current = $directory->overview($identity['customer'], $identity['service'], $query);
                if ($current['website']['id'] !== $context['website']['id']) {
                    $review = null;
                    $selection = [];
                    $status = 409;
                    $notice = 'The website changed. Review the current drafts before organizing them.';
                }
                $context = $current;
            } catch (DomainException) {
                return $this->unavailable(404);
            } catch (\Throwable) {
                return $this->unavailable(503);
            }
        }
        return $this->app->render('customer/article-topics', $context + ['query'=>$query,
            'notice'=>$notice, 'review'=>$review, 'selection'=>$selection, 'topicAction'=>$topicAction,
            'destination'=>$destination, 'actionsAllowed'=>$status !== 503 && $status !== 419,
            'workspaceSection'=>'articles', 'workspaceArticleIndex'=>false, 'message'=>null], $status)
            ->withHeaders(['Cache-Control'=>'private, no-store']);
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
        if (!in_array('customer', $roles, true) || $actor === null || $customer === null || $service === null) {
            throw new DomainException('Article topics unavailable.');
        }
        return ['actor'=>$actor, 'customer'=>$customer, 'service'=>$service];
    }

    private function unavailable(int $status): Response
    {
        return $this->app->render('customer/articles-unavailable', ['responseStatus'=>$status], $status)
            ->withHeaders(['Cache-Control'=>'private, no-store']);
    }
}
