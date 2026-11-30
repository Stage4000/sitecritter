<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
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

    private function handle(Request $request, bool $confirm): Response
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
            $article = filter_var($request->route('articleId'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($service === false || $article === false || !$release->available($customer, $service)) {
                return $this->unavailable();
            }
            $context = $this->app->blog()->workspace($customer, $service, $article);
        } catch (DomainException) {
            return $this->unavailable();
        } catch (\Throwable) {
            return new Response('The Blog release review is temporarily unavailable.', 503, ['Cache-Control' => 'private, no-store']);
        }

        $revision = (int) $context['article']['revision'];
        $path = '/services/' . $service . '/articles/' . $article . '/release';
        $binding = [$customer, $service, $actor, $article, $revision];
        $data = ['workspaceSection' => 'articles', 'workspaceArticleIndex' => false, 'reviewPath' => $path,
            'review' => null, 'approval' => null, 'rollback' => false, 'notice' => null];

        if ($confirm) {
            $target = null;
            try {
                $csrf = $request->bodyInput('_csrf');
                if (!is_string($csrf) || !verify_csrf($csrf)) {
                    throw new BlogConflict('Your session changed. Open a fresh review before confirming.');
                }
                $nonce = $request->bodyInput('approval');
                if (!is_string($nonce) || !preg_match('/^[a-f0-9]{48}$/D', $nonce)) {
                    throw new BlogConflict('Open a fresh review before confirming.');
                }
                $approval = $_SESSION[self::REVIEWS][$nonce] ?? null;
                if (!is_array($approval) || ($approval['binding'] ?? null) !== $binding) {
                    throw new BlogConflict('This review expired or the saved draft changed. Open a fresh review before confirming.');
                }
                unset($_SESSION[self::REVIEWS][$nonce]);
                $target = $approval['rollback'] ? $approval['id'] : null;
                if ($approval['expires'] <= time()) {
                    throw new BlogConflict('This review expired. Open a fresh review before confirming.');
                }
                if ($request->bodyInput('confirm') !== '1') {
                    throw new BlogConflict('Open a fresh review and check the confirmation box.');
                }
                if ($approval['rollback']) {
                    $release->rollback($customer, $service, $actor, $approval['generation'], $approval['id']);
                    flash('success', 'Previous Blog release selected. Your editor drafts are unchanged.');
                } else {
                    $release->select($customer, $service, $actor, $article, $revision, $approval['generation'], $approval['id']);
                    flash('success', 'Checked Blog release selected.');
                }
                return new Response('', 303, ['Location' => $path, 'Cache-Control' => 'private, no-store']);
            } catch (BlogConflict|DomainException $error) {
                $data['notice'] = $error->getMessage();
                $data['freshReviewPath'] = $target === null ? $path : $path . '?previous=' . rawurlencode($target);
                return $this->screen($context + $data, 409);
            } catch (RuntimeException|JsonException) {
                $data['notice'] = 'The selection could not be confirmed. Open a fresh review to see which release is selected.';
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
            $reviews[$nonce] = ['binding' => $binding, 'expires' => $now + self::REVIEW_SECONDS,
                'generation' => $review['generation'], 'id' => $review['candidate']['id'], 'rollback' => $data['rollback']];
            $_SESSION[self::REVIEWS] = array_slice($reviews, -8, preserve_keys: true);
            $data['approval'] = $nonce;
        }
        return $this->screen($context + $data, 200);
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
