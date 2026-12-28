<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Support\CsrfToken;
use App\Support\FlashMessages;
use App\Services\BlogCheckedPublication;
use App\Services\BlogConflict;
use DomainException;
use JsonException;
use RuntimeException;

final class BlogReleaseController
{
    private const REVIEWS = 'blog_checked_release_reviews';
    private const REVIEW_SECONDS = 900;

    public function __construct(private readonly Application $app) {}

    public function show(Request $request): Response
    {
        return $this->handle($request, false);
    }

    public function confirm(Request $request): Response
    {
        return $this->handle($request, true);
    }

    /** @psalm-api Registered GET website change review. */
    public function websiteChange(Request $request): Response
    {
        return $this->handle($request, false, true);
    }

    /** @psalm-api Registered POST website change confirmation. */
    public function keepArticles(Request $request): Response
    {
        return $this->handle($request, true, true);
    }

    private function handle(Request $request, bool $confirm, bool $keep = false): Response
    {
        $release = new BlogCheckedPublication($this->app);
        try {
            $user = $this->app->auth()->refreshUser();
            if ($user === null) {
                return $this->app->redirect('/login');
            }
            if (in_array('admin', (array) ($user['roles'] ?? []), true)) {
                return $this->app->redirect('/admin');
            }
            if (!in_array('customer', (array) ($user['roles'] ?? []), true)) {
                return $this->unavailable();
            }
            $customer = (int) $user['customer_id'];
            $actor = (int) $user['id'];
            $service = filter_var($request->route('id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($keep && !$release->canGuideOwner($user)) {
                return $this->unavailable();
            }
            $article = $keep ? null : filter_var($request->route('articleId'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($service === false || $article === false || !$release->available($customer, $service)) {
                return $this->unavailable();
            }
            $context = $this->app->blog()->workspace($customer, $service, $article);
        } catch (DomainException) {
            return $this->unavailable();
        } catch (\Throwable) {
            return new Response('The Blog release review is temporarily unavailable.', 503, ['Cache-Control' => 'private, no-store']);
        }

        if ($article === null) {
            return $this->reviewWebsiteChange($request, $confirm, $release, $customer, $service, $actor, $context);
        }
        if(!$confirm && $request->input('photo')!==null) {
            $headers=['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff','Referrer-Policy'=>'no-referrer'];
            try {
                $filename=$request->input('photo');$expected=$request->input('preview_release');$previous=$request->input('previous');$rawRevision=$request->input('revision');
                if(!is_string($filename)||!is_string($expected)||($previous!==null&&!is_string($previous))||!is_string($rawRevision)
                    ||$rawRevision!==(string)$context['article']['revision'])throw new DomainException('Reviewed photo unavailable.');
                $photo=$release->previewMedia($customer,$service,$actor,$article,(int)$rawRevision,$expected,$filename,$previous);
                return new Response($photo['bytes'],200,$headers+['Content-Type'=>$photo['mime'],'Content-Length'=>(string)strlen($photo['bytes'])]);
            }catch(BlogConflict|DomainException) {return new Response('',404,$headers);}
            catch(\Throwable) {return new Response('',503,$headers);}
        }
        $revision = (int) $context['article']['revision'];
        $path = '/services/' . $service . '/articles/' . $article . '/release';
        $binding = [$customer, $service, $actor, $article, $revision];
        $data = ['workspaceSection' => 'articles', 'workspaceArticleIndex' => false, 'reviewPath' => $path,
            'review' => null, 'approval' => null, 'scheduleApproval' => null, 'rollback' => false, 'notice' => null];

        if ($confirm) {
            $target = null;
            $action = $request->bodyInput('release_action') ?? 'select';
            try {
                $approval = self::takeApproval($request, $binding);
                $target = $approval['rollback'] ? $approval['id'] : null;
                if ($approval['expires'] <= time()) {
                    throw new BlogConflict('This review expired. Open a fresh review before confirming.');
                }
                if ($request->bodyInput('confirm') !== '1') {
                    throw new BlogConflict('Open a fresh review and check the confirmation box.');
                }
                if ($approval['action'] === 'keep' || $approval['action'] !== $action) {
                    throw new BlogConflict('Open a fresh review and confirm the action you want to take.');
                }
                if ($action === 'schedule') {
                    $plan = self::storedPlan($approval['plan']);
                    if ($approval['rollback'] || $plan === null) {
                        throw new BlogConflict('Save a future publication time and open a fresh release review to schedule it.');
                    }
                    $release->schedule($customer, $service, $actor, $article, $revision, $approval['generation'],
                        $approval['id'], $plan);
                    FlashMessages::add('success', 'Blog release scheduled.');
                } elseif ($approval['rollback']) {
                    $release->rollback($customer, $service, $actor, $approval['generation'], $approval['id']);
                    FlashMessages::add('success', 'Previous Blog release selected. Your editor drafts are unchanged.');
                } else {
                    $release->select($customer, $service, $actor, $article, $revision, $approval['generation'], $approval['id']);
                    FlashMessages::add('success', 'Checked Blog release selected.');
                }
                return new Response('', 303, ['Location' => $path, 'Cache-Control' => 'private, no-store']);
            } catch (BlogConflict|DomainException $error) {
                $data['notice'] = $error->getMessage();
                $data['freshReviewPath'] = $target === null ? $path : $path . '?previous=' . rawurlencode($target);
                return $this->screen($context + $data, 409);
            } catch (RuntimeException|JsonException) {
                $data['notice'] = $action === 'schedule'
                    ? 'The schedule could not be confirmed. Open a fresh review to check the schedule before trying again.'
                    : 'The selection could not be confirmed. Open a fresh review to see which release is selected.';
                return $this->screen($context + $data, 503);
            }
        }

        $target = $request->input('previous');
        if ($target !== null && (!is_string($target) || !preg_match('/^[a-f0-9]{64}$/D', $target))) {
            return $this->unavailable();
        }
        try {
            $review = $release->ownerReview($customer, $service, $actor, $article, $revision, $target);
        } catch (RuntimeException|DomainException) {
            return $this->unavailable();
        }
        $data['review'] = $review;
        $data['rollback'] = $target !== null;
        if ($review['candidate'] !== null && $review['candidate']['id'] !== $review['current']) {
            $now = time();
            $reviews = array_filter((array) ($_SESSION[self::REVIEWS] ?? []), static fn (array $item): bool => $item['expires'] > $now);
            $nonce = bin2hex(random_bytes(24));
            $approval = ['binding' => $binding, 'expires' => $now + self::REVIEW_SECONDS,
                'generation' => $review['generation'], 'id' => $review['candidate']['id'], 'rollback' => $data['rollback']];
            $reviews[$nonce] = $approval + ['action' => 'select'];
            $data['approval'] = $nonce;
            if ($review['schedulePlan'] !== null) {
                $scheduleNonce = bin2hex(random_bytes(24));
                $reviews[$scheduleNonce] = $approval + ['action' => 'schedule', 'plan' => $review['schedulePlan']];
                $data['scheduleApproval'] = $scheduleNonce;
            }
            $_SESSION[self::REVIEWS] = array_slice($reviews, -8, preserve_keys: true);
        }
        return $this->screen($context + $data, 200);
    }

    /**
     * Site-level approvals have a different binding from article reviews.
     * @param array<mixed> $context
     */
    private function reviewWebsiteChange(Request $request, bool $confirm, BlogCheckedPublication $release,
        int $customer, int $service, int $actor, array $context): Response
    {
        $binding = [$customer, $service, $actor];
        $data = ['workspaceSection' => 'articles', 'workspaceArticleIndex' => false,
            'approval' => null, 'candidate' => null, 'notice' => null];
        $status = 200;
        try {
            if ($confirm) {
                $approval = self::takeApproval($request, $binding);
                if ($approval['action'] !== 'keep' || $approval['rollback'] || $approval['expires'] <= time()
                    || $request->bodyInput('release_action') !== 'keep' || $request->bodyInput('confirm') !== '1') {
                    throw new BlogConflict('Review the website change again and confirm you want to keep the selected articles.');
                }
                $release->confirmWebsiteChange($customer, $service, $actor, $approval['generation'], $approval['id']);
                FlashMessages::add('success', 'Blog release selected with the same articles and photos. Your saved drafts are unchanged.');
                return new Response('', 303, ['Cache-Control' => 'private, no-store',
                    'Location' => '/services/' . $service . '/articles?check_release=1#article-selected-release']);
            }
            $review = $release->reviewWebsiteChange($customer, $service, $actor);
            $data['candidate'] = $review['candidate'];
            $now = time();
            $reviews = array_filter((array) ($_SESSION[self::REVIEWS] ?? []), static fn (array $item): bool => $item['expires'] > $now);
            $nonce = bin2hex(random_bytes(24));
            $reviews[$nonce] = ['binding' => $binding, 'expires' => $now + self::REVIEW_SECONDS,
                'generation' => $review['generation'], 'id' => $review['candidate']['id'], 'rollback' => false, 'action' => 'keep'];
            $_SESSION[self::REVIEWS] = array_slice($reviews, -8, preserve_keys: true);
            $data['approval'] = $nonce;
        } catch (BlogConflict $error) {
            $status = 409;
            $data['notice'] = $error->getMessage();
        } catch (DomainException) {
            return $this->unavailable();
        } catch (RuntimeException|JsonException) {
            $status = 503;
            $data['notice'] = 'The Blog selection could not be confirmed. Check the selected release before trying again.';
        }
        return new Response($this->app->view()->render('customer/blog-website-change', $context + $data), $status,
            ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'private, no-store']);
    }

    /**
     * @param list<int> $binding
     * @return array{expires:int,generation:int,id:string,rollback:bool,action:string,plan:mixed}
     */
    private static function takeApproval(Request $request, array $binding): array
    {
        $csrf = $request->bodyInput('_csrf');
        if (!is_string($csrf) || !CsrfToken::verify($csrf)) {
            throw new BlogConflict('Your session changed. Open a fresh review before confirming.');
        }
        $nonce = $request->bodyInput('approval');
        if (!is_string($nonce) || !preg_match('/^[a-f0-9]{48}$/D', $nonce)) {
            throw new BlogConflict('Open a fresh review before confirming.');
        }
        $reviews = (array) ($_SESSION[self::REVIEWS] ?? []);
        $approval = self::storedApproval($reviews[$nonce] ?? null, $binding);
        if ($approval === null) {
            throw new BlogConflict('This review expired or the saved draft changed. Open a fresh review before confirming.');
        }
        unset($reviews[$nonce]);
        $_SESSION[self::REVIEWS] = $reviews;
        return $approval;
    }

    /**
     * @param list<int> $binding
     * @return array{expires:int,generation:int,id:string,rollback:bool,action:string,plan:mixed}|null
     */
    private static function storedApproval(mixed $record, array $binding): ?array
    {
        if (!is_array($record) || ($record['binding'] ?? null) !== $binding
            || !is_int($record['expires'] ?? null) || !is_int($record['generation'] ?? null)
            || !is_string($record['id'] ?? null) || !is_bool($record['rollback'] ?? null)
            || !is_string($record['action'] ?? 'select')
            || !in_array($record['action'] ?? 'select', ['select', 'schedule', 'keep'], true)) {
            return null;
        }
        return ['expires' => $record['expires'], 'generation' => $record['generation'], 'id' => $record['id'],
            'rollback' => $record['rollback'], 'action' => (string) ($record['action'] ?? 'select'),
            'plan' => $record['plan'] ?? null];
    }

    /** @return array{version:int,utc:string}|null */
    private static function storedPlan(mixed $plan): ?array
    {
        if (!is_array($plan) || !is_int($plan['version'] ?? null) || !is_string($plan['utc'] ?? null)) {
            return null;
        }
        return ['version' => $plan['version'], 'utc' => $plan['utc']];
    }

    /** @param array<string,mixed> $data */
    private function screen(array $data, int $status): Response
    {
        return new Response($this->app->view()->render('customer/blog-release-review', $data), $status,
            ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'private, no-store']);
    }

    private function unavailable(): Response
    {
        return new Response('Blog release review unavailable.', 404, ['Cache-Control' => 'private, no-store']);
    }
}
