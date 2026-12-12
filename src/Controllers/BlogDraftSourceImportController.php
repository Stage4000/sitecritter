<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\BlogDraftSourceImport;
use App\Services\BlogDraftValidation;
use App\Services\CustomerSupportGrants;
use App\Support\CsrfToken;
use App\View\ArticleSourceImportView;
use DomainException;
use Throwable;

final class BlogDraftSourceImportController
{
    public function __construct(private readonly Application $app) {}

    /** @psalm-api Registered private, non-writing preview for a new article from portable source. */
    public function preview(Request $request): Response
    {
        $private = ['Cache-Control' => 'private, no-store'];
        try {
            $auth = $this->app->auth();
            if (array_key_exists(CustomerSupportGrants::SESSION_KEY, $_SESSION ?? []) || $auth->inCustomerSupport()) {
                return new Response('Sign in directly to open an article source.', 403, $private);
            }
            $user = $auth->refreshRealUser();
            if ($user === null) { return new Response('', 302, $private + ['Location' => '/login']); }
            $roles = (array) ($user['roles'] ?? []);
            $customer = CustomerSupportGrants::id($user['customer_id'] ?? null);
            $actor = CustomerSupportGrants::id($user['id'] ?? null);
            if ($customer === null || $actor === null || !in_array('customer', $roles, true) || in_array('admin', $roles, true)) {
                return new Response('Sign in directly to open an article source.', 403, $private);
            }
            $token = $request->bodyInput('_csrf');
            if (!is_string($token) || !CsrfToken::verify($token)) {
                return new Response('Your session needs refreshing. Reopen Articles before choosing the source again.', 403, $private);
            }
            $service = CustomerSupportGrants::id($request->route('id'));
            if ($service === null) { throw new DomainException('Website articles unavailable.'); }
            $context = $this->app->blog()->workspace($customer, $service, includeTopics: true);
            $destination = $request->bodyInput('destination_slug');
            try {
                $file = $request->file('article_source');
                if ($file === null || !is_string($destination)) {
                    throw new BlogDraftValidation('Choose an article source JSON file and enter a destination web address.');
                }
                $prepared = BlogDraftSourceImport::readUpload($file, $destination);
            } catch (BlogDraftValidation $error) {
                $retry = is_string($destination) && strlen($destination) <= 150 && preg_match('/\A[a-z0-9-]*\z/D', $destination) === 1
                    ? $destination : '';
                return new Response(
                    ArticleSourceImportView::rejection($this->app, $service, $retry, $error->getMessage()),
                    422,
                    ['Content-Type' => 'text/html; charset=utf-8'] + $private,
                );
            }

            /** @var array<string,mixed> $view */
            $view = array_filter($context, is_string(...), ARRAY_FILTER_USE_KEY);
            return $this->app->render('customer/article-editor', array_merge($view, [
                'values' => $prepared['values'], 'revision' => 0, 'notice' => '', 'unsaved' => true,
                'articleSourcePhotosOmitted' => $prepared['photosOmitted'], 'articleSourcePreview' => true,
                'workspaceSection' => 'articles', 'workspaceArticleIndex' => false, 'message' => null,
            ]))->withHeaders($private);
        } catch (DomainException) {
            return $this->app->render('customer/articles-unavailable', [], 404)->withHeaders($private);
        } catch (Throwable) {
            return $this->app->render('customer/articles-unavailable', [], 503)->withHeaders($private);
        }
    }
}
