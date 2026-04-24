<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use RuntimeException;

class BuilderController
{
    public function __construct(private readonly Application $app)
    {
    }

    public function index(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        try {
            $context = $this->app->builder()->websiteForCustomerService((int) $user['customer_id'], (int) $request->route('id'));
        } catch (RuntimeException $exception) {
            flash('danger', $exception->getMessage());

            return $this->app->redirect('/services/' . $request->route('id'));
        }

        return $this->app->render('customer/builder-index', $context);
    }

    public function uploadAsset(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        if (!verify_csrf((string) $request->input('_csrf'))) {
            flash('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/services/' . $request->route('id') . '/builder');
        }

        try {
            $file = $request->file('asset');

            if ($file === null) {
                throw new RuntimeException('Choose an image file to upload.');
            }

            $this->app->builder()->uploadAsset(
                (int) $user['customer_id'],
                (int) $request->route('id'),
                $file,
                (string) $request->input('alt_text'),
                (int) $user['id']
            );
        } catch (RuntimeException $exception) {
            flash('danger', $exception->getMessage());

            return $this->app->redirect('/services/' . $request->route('id') . '/builder');
        }

        flash('success', 'Image uploaded to the media library.');

        return $this->app->redirect('/services/' . $request->route('id') . '/builder');
    }

    public function uploadImport(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        if (!verify_csrf((string) $request->input('_csrf'))) {
            flash('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/services/' . $request->route('id') . '/builder');
        }

        try {
            $file = $request->file('import_file');

            if ($file === null) {
                throw new RuntimeException('Choose an import file to continue.');
            }

            $this->app->imports()->queueSiteImport(
                (int) $user['customer_id'],
                (int) $request->route('id'),
                $file,
                (int) $user['id']
            );
        } catch (RuntimeException $exception) {
            flash('danger', $exception->getMessage());

            return $this->app->redirect('/services/' . $request->route('id') . '/builder');
        }

        flash('success', 'Import source uploaded and queued for processing.');

        return $this->app->redirect('/services/' . $request->route('id') . '/builder');
    }

    public function createPage(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        $templatePageId = (int) $request->input('template_page_id', 0);

        try {
            $context = $this->app->builder()->createPageDraftForCustomerService(
                (int) $user['customer_id'],
                (int) $request->route('id'),
                $templatePageId > 0 ? $templatePageId : null
            );
        } catch (RuntimeException $exception) {
            flash('danger', $exception->getMessage());

            return $this->app->redirect('/services/' . $request->route('id'));
        }

        return $this->app->render('customer/builder-page-form', array_merge(
            $context,
            ['mode' => 'create'],
            $this->pixabayContext($request)
        ));
    }

    public function storePage(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        if (!verify_csrf((string) $request->input('_csrf'))) {
            flash('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/services/' . $request->route('id') . '/builder');
        }

        try {
            $pageId = $this->app->builder()->createPage(
                (int) $user['customer_id'],
                (int) $request->route('id'),
                $request->all(),
                (int) $user['id']
            );
        } catch (RuntimeException $exception) {
            flash('danger', $exception->getMessage());

            return $this->app->redirect('/services/' . $request->route('id') . '/builder/pages/create');
        }

        flash('success', 'Page created. Open it to start editing content.');

        return $this->app->redirect('/services/' . $request->route('id') . '/builder/pages/' . $pageId);
    }

    public function editPage(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        try {
            $context = $this->app->builder()->pageForCustomerService(
                (int) $user['customer_id'],
                (int) $request->route('id'),
                (int) $request->route('pageId')
            );
        } catch (RuntimeException $exception) {
            flash('danger', $exception->getMessage());

            return $this->app->redirect('/services/' . $request->route('id') . '/builder');
        }

        return $this->app->render('customer/builder-page-form', array_merge(
            $context,
            ['mode' => 'edit'],
            $this->pixabayContext($request)
        ));
    }

    public function updatePage(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        if (!verify_csrf((string) $request->input('_csrf'))) {
            flash('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/services/' . $request->route('id') . '/builder/pages/' . $request->route('pageId'));
        }

        try {
            $this->app->builder()->saveDraft(
                (int) $user['customer_id'],
                (int) $request->route('id'),
                (int) $request->route('pageId'),
                $request->all(),
                (int) $user['id']
            );
        } catch (RuntimeException $exception) {
            flash('danger', $exception->getMessage());

            return $this->app->redirect('/services/' . $request->route('id') . '/builder/pages/' . $request->route('pageId'));
        }

        flash('success', 'Draft saved.');

        return $this->app->redirect('/services/' . $request->route('id') . '/builder/pages/' . $request->route('pageId'));
    }

    public function previewPage(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        try {
            $html = $this->app->builder()->previewHtml(
                (int) $user['customer_id'],
                (int) $request->route('id'),
                (int) $request->route('pageId')
            );
        } catch (RuntimeException $exception) {
            flash('danger', $exception->getMessage());

            return $this->app->redirect('/services/' . $request->route('id') . '/builder');
        }

        return new Response($html, 200, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    public function applyTemplate(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        if (!verify_csrf((string) $request->input('_csrf'))) {
            flash('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/services/' . $request->route('id') . '/builder');
        }

        if ((string) $request->input('confirm_replace') !== '1') {
            flash('danger', 'Confirm full page replacement before applying a site template.');

            return $this->app->redirect('/services/' . $request->route('id') . '/builder');
        }

        try {
            $this->app->builder()->applyTemplate(
                (int) $user['customer_id'],
                (int) $request->route('id'),
                (int) $request->input('template_id'),
                (int) $user['id']
            );
        } catch (RuntimeException $exception) {
            flash('danger', $exception->getMessage());

            return $this->app->redirect('/services/' . $request->route('id') . '/builder');
        }

        flash('success', 'Template applied. Review the pages before publishing.');

        return $this->app->redirect('/services/' . $request->route('id') . '/builder');
    }

    public function updateSettings(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        if (!verify_csrf((string) $request->input('_csrf'))) {
            flash('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/services/' . $request->route('id') . '/builder');
        }

        try {
            $this->app->builder()->updateWebsiteSettings(
                (int) $user['customer_id'],
                (int) $request->route('id'),
                $request->all(),
                (int) $user['id']
            );
        } catch (RuntimeException $exception) {
            flash('danger', $exception->getMessage());

            return $this->app->redirect('/services/' . $request->route('id') . '/builder');
        }

        flash('success', 'Website settings updated.');

        return $this->app->redirect('/services/' . $request->route('id') . '/builder');
    }

    public function publish(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        if (!verify_csrf((string) $request->input('_csrf'))) {
            flash('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/services/' . $request->route('id') . '/builder');
        }

        try {
            $this->app->builder()->publishWebsite((int) $user['customer_id'], (int) $request->route('id'), (int) $user['id']);
        } catch (RuntimeException $exception) {
            flash('danger', $exception->getMessage());

            return $this->app->redirect('/services/' . $request->route('id') . '/builder');
        }

        flash('success', 'Website published to the hosting environment.');

        return $this->app->redirect('/services/' . $request->route('id') . '/builder');
    }

    public function unpublish(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        if (!verify_csrf((string) $request->input('_csrf'))) {
            flash('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/services/' . $request->route('id') . '/builder');
        }

        try {
            $this->app->builder()->unpublishWebsite((int) $user['customer_id'], (int) $request->route('id'), (int) $user['id']);
        } catch (RuntimeException $exception) {
            flash('danger', $exception->getMessage());

            return $this->app->redirect('/services/' . $request->route('id') . '/builder');
        }

        flash('success', 'Website unpublished.');

        return $this->app->redirect('/services/' . $request->route('id') . '/builder');
    }

    /**
     * @return array<mixed>
     */
    private function requireCustomer(): array|Response
    {
        $user = $this->app->auth()->user();

        if (!$user) {
            flash('warning', 'Sign in to continue.');

            return $this->app->redirect('/login');
        }

        if ($this->app->auth()->hasRole('admin')) {
            return $this->app->redirect('/admin');
        }

        return $user;
    }

    /**
     * @return array{pixabay: array{enabled: bool, query: string, error: ?string, results: array<mixed>}}
     */
    private function pixabayContext(Request $request): array
    {
        $query = trim((string) $request->input('pixabay_q'));
        $pixabay = $this->app->pixabay();
        $context = [
            'enabled' => $pixabay->enabled(),
            'query' => $query,
            'error' => null,
            'results' => [],
        ];

        if ($query !== '') {
            $search = $pixabay->search($query, (int) $this->app->config('pixabay.default_per_page', 12));
            $context['error'] = $search['error'];
            $context['results'] = $search['results'];
        }

        return ['pixabay' => $context];
    }
}
