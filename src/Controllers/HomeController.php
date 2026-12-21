<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\PublicPlanComparison;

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
        ]);
    }

    public function designPreview(Request $request): Response
    {
        /** @var mixed $key */
        $key = $request->route('key');
        $query = $request->all();
        $html = null;
        if (is_string($key) && array_diff_key($query, ['design_sections' => true, 'design_style' => true]) === []
            && (!array_key_exists('design_sections', $query) || is_string($query['design_sections']))
            && (!array_key_exists('design_style', $query) || is_string($query['design_style']))) {
            $html = $this->app->builder()->publicDesignPreview(
                $key, $query['design_sections'] ?? null, $query['design_style'] ?? null
            );
        }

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
