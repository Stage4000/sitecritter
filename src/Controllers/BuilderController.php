<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\BuilderPageSubmission;
use App\Services\BuilderSettingsSubmission;
use App\Services\BuilderPageValidationException;
use App\Services\CustomerSupportGrants;
use RuntimeException;

class BuilderController
{
    public function __construct(private readonly Application $app)
    {
    }

    public function index(Request $request): Response
    {
        return $this->overview($request, false);
    }

    public function reviewLinks(Request $request): Response
    {
        return $this->overview($request, true);
    }

    private function overview(Request $request, bool $reviewLinks): Response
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

        if ($reviewLinks) {
            $csrf = $request->bodyInput('_csrf');
            if (!is_string($csrf) || !verify_csrf($csrf)) {
                flash('danger', 'Your session needs refreshing. Open Builder and check the links again.');
                return $this->app->redirect('/services/' . $request->route('id') . '/builder#link-review');
            }
            $redirects = $request->bodyInput('redirects') ?? '';
            $context['link_review_input'] = is_string($redirects) && strlen($redirects) <= 8192 && mb_check_encoding($redirects, 'UTF-8') ? $redirects : '';
            $context['link_review'] = $this->app->builder()->reviewSavedLinks($context, $redirects);
            return new Response($this->app->view()->render('customer/builder-index', $context), 200,
                ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'private, no-store']);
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
        return $this->savePageSubmission($request, 'create');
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
        return $this->savePageSubmission($request, 'edit');
    }

    private function savePageSubmission(Request $request, string $mode): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }
        $serviceId = (int) $request->route('id');
        $pageId = (int) $request->route('pageId');
        $editorUrl = '/services/' . $serviceId . '/builder/pages/' . $pageId;
        if (!verify_csrf((string) $request->input('_csrf'))) {
            flash('danger', 'Your session expired. Please try again.');
            return $this->app->redirect($mode === 'create' ? '/services/' . $serviceId . '/builder' : $editorUrl);
        }

        // Fetch this request's authorized page before retaining any submitted data.
        try {
            $context = $mode === 'create'
                ? $this->app->builder()->createPageDraftForCustomerService((int) $user['customer_id'], $serviceId)
                : $this->app->builder()->pageForCustomerService((int) $user['customer_id'], $serviceId, $pageId);
        } catch (RuntimeException) {
            flash('danger', 'Unable to open this builder page.');
            return $this->app->redirect('/services/' . $serviceId . '/builder');
        }
        $context['mode'] = $mode;
        $submission = (new BuilderPageSubmission())->read($request->all());
        if ($mode === 'edit' && !$submission['too_large'] && (!isset($submission['values']['access_revision'])
            || preg_match('/\A(?:0|[1-9][0-9]{0,18})\z/D', $submission['values']['access_revision']) !== 1)) {
            $submission['errors']['_form'] = 'This editor is missing its saved draft version. Keep your edits here and open the saved page in a new tab to compare before saving.';
        }
        if ($submission['errors'] !== []) {
            return $this->pageSubmissionFailure($context, $submission['values'], $submission['errors'], $submission['too_large'] ? 413 : 422);
        }
        try {
            if ($mode === 'create') {
                $pageId = $this->app->builder()->createPage((int) $user['customer_id'], $serviceId, $submission['values'], $this->editorActor($user));
            } else {
                $this->app->builder()->saveDraft((int) $user['customer_id'], $serviceId, $pageId, $submission['values'], $this->editorActor($user));
            }
        } catch (BuilderPageValidationException $exception) {
            return $this->pageSubmissionFailure($context, $submission['values'], $exception->errors, 422);
        } catch (RuntimeException) {
            return $this->pageSubmissionFailure($context, $submission['values'], ['_form' => 'The save could not be confirmed. Your submitted edits are below. Check the saved page before trying again.'], 503);
        }
        flash('success', $mode === 'create' ? 'Page created. Open it to start editing content.' : 'Draft saved.');
        return $this->app->redirect('/services/' . $serviceId . '/builder/pages/' . $pageId);
    }

    /**
     * @param array<mixed> $context
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function pageSubmissionFailure(array $context, array $values, array $errors, int $status): Response
    {
        $context = (new BuilderPageSubmission())->restore($context, $values, $errors);
        $context['pixabay']['enabled'] = $this->app->pixabay()->enabled();
        return new Response($this->app->view()->render('customer/builder-page-form', $context), $status, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function previewPage(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }
        $user = $this->app->auth()->refreshUser();
        if ($user === null) {
            return $this->app->redirect('/login');
        }
        $roles = (array) ($user['roles'] ?? []);
        if (in_array('admin', $roles, true)) {
            return $this->app->redirect('/admin');
        }
        $state = $request->input('access_preview', 'visitor');

        try {
            $html = $this->app->builder()->previewHtml(
                (int) $user['customer_id'],
                (int) $request->route('id'),
                (int) $request->route('pageId'),
                is_string($state) ? $state : 'visitor',
                in_array('customer', $roles, true)
            );
        } catch (RuntimeException $exception) {
            flash('danger', $exception->getMessage());

            return $this->app->redirect('/services/' . $request->route('id') . '/builder');
        }

        return new Response($html, 200, ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'private, no-store']);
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
                $this->editorActor($user)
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
        $serviceId = (int) $request->route('id');
        if (!verify_csrf((string) $request->input('_csrf'))) {
            flash('danger', 'Your session expired. Please try again.');
            return $this->app->redirect('/services/' . $serviceId . '/builder');
        }
        try {
            $context = $this->app->builder()->websiteForCustomerService((int) $user['customer_id'], $serviceId);
        } catch (RuntimeException) {
            flash('danger', 'Unable to open these website settings.');
            return $this->app->redirect('/services/' . $serviceId);
        }
        $submission = (new BuilderSettingsSubmission())->read($request->all());
        if ($submission['errors'] !== []) {
            return $this->settingsSubmissionFailure($context, $submission['values'], $submission['errors'], $submission['too_large'] ? 413 : 422);
        }
        try {
            $this->app->builder()->updateWebsiteSettings((int) $user['customer_id'], $serviceId, $submission['values'], $this->editorActor($user));
        } catch (RuntimeException) {
            return $this->settingsSubmissionFailure($context, $submission['values'], ['_form' => 'The save could not be confirmed. Review the saved settings before trying again.'], 503);
        }
        flash('success', 'Website settings updated.');
        return $this->app->redirect('/services/' . $serviceId . '/builder');
    }

    public function supportWidget(Request $request): Response
    {
        $reply = static fn (array $body, int $status = 200): Response => new Response(json_encode($body, JSON_THROW_ON_ERROR), $status,
            ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'private, no-store']);
        try {
            if (isset($_SESSION['customer_support_session']) || isset($_SESSION['admin_customer_preview'])) {
                throw new \App\SupportDesk\SupportError('Use your own customer account to configure support.', 403);
            }
            $this->app->auth()->refreshUser();
            $user = $this->requireCustomer();
            if ($user instanceof Response) { return $reply(['error' => 'Sign in with your customer account to configure support.'], 401); }
            $service = filter_var($request->route('id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($service === false) { throw new \App\SupportDesk\SupportError('Website unavailable.', 404); }
            $actor = (int) $user['id']; $customer = (int) $user['customer_id'];
            $widget = new \App\SupportDesk\BuilderWidget($this->app->db()->pdo(), $this->app->config('support_builder_enabled', false) === true,
                (string) $this->app->config('support_public_origin', ''));
            if ($request->method() === 'POST') {
                $token = $request->bodyInput('_csrf');
                if ($request->header('Origin') !== rtrim((string) $this->app->config('url'), '/') || !is_string($token) || !verify_csrf($token)) {
                    throw new \App\SupportDesk\SupportError('Session verification failed. Reload Builder before saving.', 403);
                }
                if (!str_starts_with(strtolower((string) $request->header('Content-Type')), 'application/json') || strlen($request->rawBody()) > 16384) {
                    throw new \App\SupportDesk\SupportError('Use the Builder widget settings form.', 400);
                }
                if ($request->header('X-Support-User') !== (string) $actor) { throw new \App\SupportDesk\SupportError('Account changed. Reload Builder.', 401); }
                $version = $request->bodyInput('version');
                $site = $request->bodyInput('site');
                $password = $request->bodyInput('password'); $operation = $request->bodyInput('operation');
                if (!is_int($version) || $version < 0 || !is_int($site) || $site < 0 || !is_string($password) || !is_string($operation)) {
                    throw new \App\SupportDesk\SupportError('Review the widget choice and confirm your current password.', 400);
                }
                $widget->change($customer, $service, $actor, $password, $operation, $version, $site);
            } elseif ($request->method() !== 'GET') { throw new \App\SupportDesk\SupportError('Method not allowed.', 405); }
            return $reply($widget->state($customer, $service, $actor) + ['csrf' => csrf_token()]);
        } catch (\App\SupportDesk\SupportError $error) { return $reply(['error' => $error->getMessage()], $error->status); }
        catch (\Throwable) { return $reply(['error' => 'The widget settings could not be verified. Review the saved settings before retrying.'], 503); }
    }

    /**
     * @param array<mixed> $context
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function settingsSubmissionFailure(array $context, array $values, array $errors, int $status): Response
    {
        $context['settings_input'] = $values;
        $context['settings_errors'] = $errors;
        $context['settings_unsaved'] = true;
        return new Response($this->app->view()->render('customer/builder-index', $context), $status, [
            'Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store',
        ]);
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
            $this->app->builder()->publishWebsite((int) $user['customer_id'], (int) $request->route('id'), $this->editorActor($user));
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
            $this->app->builder()->unpublishWebsite((int) $user['customer_id'], (int) $request->route('id'), $this->editorActor($user));
        } catch (RuntimeException $exception) {
            flash('danger', $exception->getMessage());

            return $this->app->redirect('/services/' . $request->route('id') . '/builder');
        }

        flash('success', 'Website unpublished.');

        return $this->app->redirect('/services/' . $request->route('id') . '/builder');
    }

    /** @param array<mixed> $effective */
    private function editorActor(array $effective): int
    {
        $auth = $this->app->auth();
        if (!$auth->inCustomerSupport()) {
            return (int) $effective['id'];
        }
        $session = CustomerSupportGrants::session();
        $real = $auth->refreshRealUser();
        $admin = CustomerSupportGrants::id($real['id'] ?? null);
        if (!$session || !$admin || $session['admin_id'] !== $admin
            || $session['customer_id'] !== CustomerSupportGrants::id($effective['customer_id'] ?? null)
            || ($effective['support_mode'] ?? null) !== 'admin_switch'
            || !in_array('admin', (array) ($real['roles'] ?? []), true)
            || !(new CustomerSupportGrants($this->app))->admit($session, $admin)) {
            throw new RuntimeException('This customer workspace is no longer authorized.');
        }
        return $admin;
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
