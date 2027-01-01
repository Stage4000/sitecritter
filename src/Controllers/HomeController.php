<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\BuilderPageDesigns;
use App\Services\PublicPlanComparison;
use App\Services\PublicLearningLibrary;
use App\Services\PublicSupportContact;

class HomeController
{
    public function __construct(private readonly Application $app)
    {
    }

    public function index(Request $request): Response
    {
        $user = $this->app->auth()->user();

        if ($user) {
            return $this->app->auth()->hasRole('admin')
                ? $this->app->redirect('/admin')
                : $this->app->redirect('/dashboard');
        }

        return $this->app->render('home', [
            'comparison' => PublicPlanComparison::fromPlans($this->app->catalog()->listPlans()),
            'publicSupportContact' => PublicSupportContact::fromConfiguration($this->app->config('public_support_email')),
        ]);
    }

    public function learning(Request $request): Response
    {
        $articles = PublicLearningLibrary::articles();
        $key = $request->route('key');
        $title = 'Field notes';
        if ($key !== null) {
            if (!is_string($key) || !isset($articles[$key])) {
                return $this->app->render('errors/404', [], 404);
            }
            $title = $articles[$key]['title'];
        }

        return $this->app->render('public/learning', [
            'articles' => $articles,
            'articleKey' => $key,
            'articleTitle' => $title,
        ]);
    }

    /** @return array{string, ?string, ?string}|null */
    private function designOptions(Request $request): ?array
    {
        /** @var mixed $key */
        $key = $request->route('key');
        $query = $request->all();
        if (is_string($key) && array_diff_key($query, ['design_sections' => true, 'design_style' => true]) === []
            && (!array_key_exists('design_sections', $query) || is_string($query['design_sections']))
            && (!array_key_exists('design_style', $query) || is_string($query['design_style']))) {
            return [$key, $query['design_sections'] ?? null, $query['design_style'] ?? null];
        }

        return null;
    }

    // A public review has no website context, even when opened by a signed-in owner.
    // Resolve the exact same catalog choices as the sandboxed sample and Builder.
    public function designReview(Request $request): Response
    {
        $options = $this->designOptions($request);
        $page = null;
        if ($options !== null) {
            try {
                $page = BuilderPageDesigns::page(...$options);
            } catch (\RuntimeException) {
                // A retired section or preset cannot silently fall back to a different design.
            }
        }

        $nonce = base64_encode(random_bytes(18));
        $html = $this->app->view()->renderStandalone('public/design-review', [
            'page' => $page,
            'options' => $page === null ? null : $options,
            'nonce' => $nonce,
        ]);
        return new Response($html, $page === null ? 404 : 200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Content-Security-Policy' => "default-src 'none'; frame-src 'self'; img-src 'self'; font-src 'self'; "
                . "script-src 'self' 'nonce-" . $nonce . "'; style-src 'self' 'unsafe-inline'; "
                . "base-uri 'none'; form-action 'none'; frame-ancestors 'none'",
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex',
            'Referrer-Policy' => 'no-referrer',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function designPreview(Request $request): Response
    {
        $options = $this->designOptions($request);
        $html = $options === null ? null : $this->app->builder()->publicDesignPreview(...$options);

        return new Response($html ?? 'Design unavailable.', $html === null ? 404 : 200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data:; "
                . "font-src 'self' data:; base-uri 'none'; form-action 'none'; frame-ancestors 'self'; sandbox allow-same-origin",
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex',
            'Referrer-Policy' => 'no-referrer',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
