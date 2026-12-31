<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Support\CsrfToken;
use App\Support\FlashMessages;
use App\Services\BuilderHomepageDrafts;
use App\Services\BuilderPageSubmission;
use App\Services\BuilderSettingsSubmission;
use App\Services\BuilderPageValidationException;
use App\Services\CustomerSupportGrants;
use App\Services\WebsitePageLibrary;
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

    public function downloadContent(Request $request): Response
    {
        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
        $auth = $this->app->auth();
        if (array_key_exists(CustomerSupportGrants::SESSION_KEY, $_SESSION ?? []) || $auth->inCustomerSupport()) {
            return new Response('Sign in directly as the customer to download saved content.', 403,
                $headers + ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        $user = $auth->refreshRealUser();
        if ($user === null) { return new Response('', 302, $headers + ['Location' => '/login']); }
        $roles = (array) ($user['roles'] ?? []);
        $customer = CustomerSupportGrants::id($user['customer_id'] ?? null);
        if (!$customer || !in_array('customer', $roles, true) || in_array('admin', $roles, true)) {
            return new Response('Sign in directly as the customer to download saved content.', 403,
                $headers + ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        $service = CustomerSupportGrants::id($request->route('id'));
        if (!$service) {
            return new Response('Saved content is unavailable.', 404, $headers + ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        try {
            $body = (new \App\Services\BuilderContentExport($this->app))->download($customer, $service);
        } catch (\DomainException) {
            return new Response('Saved content is unavailable.', 404, $headers + ['Content-Type' => 'text/plain; charset=utf-8']);
        } catch (RuntimeException|\JsonException) {
            return new Response('<p>Saved content could not be downloaded. A saved page may be unreadable or exceed the download limits. No partial file was returned.</p>'
                . '<p><a href="/services/' . $service . '/builder#builder-content-download">Back to Builder</a></p>', 409,
                $headers + ['Content-Type' => 'text/html; charset=utf-8']);
        }
        return new Response($body, 200, $headers + ['Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . \App\Services\BuilderContentExport::FILENAME . '"',
            'Referrer-Policy' => 'no-referrer']);
    }

    /** @param array<mixed> $context Tenant-scoped Builder workspace, including on a rejected settings save. */
    private function publishingHeld(array $context): bool
    {
        $website = is_array($context['website'] ?? null) ? $context['website'] : [];
        $service = is_array($context['service'] ?? null) ? $context['service'] : [];
        $id = CustomerSupportGrants::id($service['id'] ?? null);
        return empty($website['checked_release_binding'])
            && ($id === null || \App\Services\BuilderService::needsReleaseReview($this->app, $id));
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
            FlashMessages::add('danger', $exception->getMessage());

            return $this->app->redirect('/services/' . $request->route('id'));
        }

        $context['checkedPublicationHeld'] = $this->publishingHeld($context);
        // Read only the saved page choices. Do not build a candidate or read
        // private release payloads just to show the owner's Pages directory.
        $site = is_array($context['website'] ?? null) ? $context['website'] : [];
        $service = is_array($context['service'] ?? null) ? $context['service'] : [];
        $websiteId = CustomerSupportGrants::id($site['id'] ?? null);
        if ($websiteId !== null && !empty($site['pages'])
            && (!empty($site['checked_release_binding']) || $context['checkedPublicationHeld'])
            && \App\Services\BuilderRedirectPublication::mayPlanPages($user, $service, $this->app->auth()->inCustomerSupport())) {
            $context['builderReleaseChoices'] = \App\View\BuilderReleaseChoices::directory(
                $site['pages'],
                (new \App\Services\BuilderRedirectPublication($this->app))->linkExclusions(
                    (int) ($user['customer_id'] ?? 0), (int) $request->route('id'), $websiteId
                )
            );
        }
        $context['builderPageSearch'] = \App\Services\DashboardServiceSearch::query($request->input('page_search'));
        $context['builderChangesOnly'] = $request->input('page_changes') === '1';
        $context['showImportForm'] = $request->input('imports') === 'check';
        $context['showImportHistory'] = $request->input('imports') === 'history';
        /** @var mixed $pageQuality */
        $pageQuality = $request->input('page_quality');
        $context['builderPageQuality'] = is_string($pageQuality) && in_array($pageQuality, ['blocked','warnings','ready'], true)
            ? $pageQuality : '';

        $context['text_style_choices'] = $this->app->builder()->textStyleChoices($context['website']);
        $context['available_google_fonts'] = array_keys($this->app->builder()->availableGoogleFonts($context['website']));
        $context['builder_starter_pages_allowed'] = (new \App\Services\BuilderStarterPages($this->app))->directOwner($user)
            && ($context['service']['status'] ?? null) === 'active'
            && !isset($context['service']['parent_service_id']) && !isset($context['service']['parent_hold_service_id']);
        $context['builder_content_export_allowed'] = !array_key_exists(CustomerSupportGrants::SESSION_KEY, $_SESSION ?? [])
            && !$this->app->auth()->inCustomerSupport()
            && in_array('customer', (array) ($user['roles'] ?? []), true)
            && !in_array('admin', (array) ($user['roles'] ?? []), true);
        $context['builder_project_export_allowed'] = $context['builder_content_export_allowed']
            && \App\Services\PlatformSuperAdmin::isDirectSession()
            && (new \App\Services\BuilderProjectSourcePreview($this->app))->downloadEnabledFor((int) $request->route('id'));

        if ($reviewLinks) {
            $csrf = $request->bodyInput('_csrf');
            if (!is_string($csrf) || !CsrfToken::verify($csrf)) {
                FlashMessages::add('danger', 'Your session needs refreshing. Open Builder and check the links again.');
                return $this->app->redirect('/services/' . $request->route('id') . '/builder#link-review');
            }
            $redirects = $request->bodyInput('redirects') ?? '';
            $context['link_review_input'] = is_string($redirects) && strlen($redirects) <= 8192 && mb_check_encoding($redirects, 'UTF-8') ? $redirects : '';
            $storeReview = (new \App\Services\BuilderStoreLinkReview($this->app))->forOwner(
                (int) ($user['customer_id'] ?? 0), (int) $request->route('id'), (int) ($user['id'] ?? 0)
            );
            $context['link_review'] = $this->app->builder()->reviewSavedLinks($context, $redirects, $storeReview);
            return new Response($this->app->view()->render('customer/builder-index', $context), 200,
                ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'private, no-store']);
        }

        return $this->app->render('customer/builder-index', $context);
    }

    public function uploadAsset(Request $request): Response
    {
        return (new MediaController($this->app))->upload($request, true);
    }

    /** @psalm-api Direct owner, read-only export check. */
    public function checkImport(Request $request): Response
    {
        $headers = ['Cache-Control'=>'private, no-store', 'Referrer-Policy'=>'no-referrer', 'X-Content-Type-Options'=>'nosniff'];
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }
        if (!\App\View\SiteNavigationView::isDirectVisit($user) || !in_array('customer', (array) ($user['roles'] ?? []), true)) {
            return new Response('Sign in directly to check an export.', 403, $headers);
        }
        $token = $request->bodyInput('_csrf');
        if (!is_string($token) || !CsrfToken::verify($token)) {
            return new Response('Refresh Builder before checking a file.', 403, $headers);
        }

        $service = (int) $request->route('id');
        try {
            $context = $this->app->builder()->websiteForCustomerService((int) $user['customer_id'], $service);
            \App\Services\BuilderService::assertLegacyOutputAllowed($this->app, $service);
        } catch (RuntimeException) {
            return new Response('Site import is unavailable.', 404, $headers);
        }
        $site = is_array($context['website'] ?? null) ? $context['website'] : [];
        if (\App\Services\BuilderImportTarget::published($site)) {
            return new Response('Site import is unavailable.', 404, $headers);
        }

        $status = 200;
        try {
            $file = $request->file('import_file');
            if ($file === null) {
                throw new RuntimeException('Choose an import file to continue.');
            }
            $report = $this->app->imports()->inspectUpload($file, empty($site['pages']));
        } catch (RuntimeException $failure) {
            $status = 422;
            $report = ['heading'=>'Check this file', 'note'=>\App\Services\BuilderImportFailureMessage::fromFailure($failure), 'paths'=>[]];
        }
        if ($request->header('Accept') === 'application/json') {
            return new Response(json_encode($report, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE), $status,
                $headers + ['Content-Type'=>'application/json; charset=utf-8']);
        }
        return new Response($this->app->view()->render('customer/builder-import-check', [
            'report'=>$report, 'serviceId'=>$service,
        ]), $status, $headers + ['Content-Type'=>'text/html; charset=utf-8']);
    }

    public function uploadImport(Request $request): Response
    {
        // Older clients may submit the button value without honoring its formaction.
        if ($request->bodyInput('check_file') !== null) {
            return $this->checkImport($request);
        }
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        if (!\App\View\SiteNavigationView::isDirectVisit($user) || !in_array('customer', (array) ($user['roles'] ?? []), true)) {
            return new Response('Sign in directly to import pages.', 403, ['Cache-Control' => 'private, no-store']);
        }
        $token = $request->bodyInput('_csrf');
        if (!is_string($token) || !CsrfToken::verify($token)) {
            FlashMessages::add('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/services/' . $request->route('id') . '/builder');
        }

        try {
            $file = $request->file('import_file');

            if ($file === null) {
                throw new RuntimeException('Choose an import file to continue.');
            }

            /** @var mixed $review */
            $review = $request->bodyInput('replace_drafts');
            $this->app->imports()->queueSiteImport(
                (int) $user['customer_id'],
                (int) $request->route('id'),
                $file,
                (int) $user['id'],
                is_string($review) ? $review : ''
            );
        } catch (RuntimeException $exception) {
            \App\Support\FlashMessages::add('danger', \App\Services\BuilderImportFailureMessage::fromFailure($exception));

            return $this->app->redirect('/services/' . $request->route('id') . '/builder');
        }

        FlashMessages::add('success', 'Import source uploaded and queued for processing.');

        return $this->app->redirect('/services/' . $request->route('id') . '/builder');
    }

    public function createPage(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        $design = $request->input('design');
        $preview = $request->input('design_preview');
        /** @var mixed $sections */
        $sections = $request->input('design_sections');
        /** @var mixed $style */
        $style = $request->input('design_style');
        $source = $request->only(['copy_page_id', 'template_page_id', 'copy_revision']);
        $copyRevision = CustomerSupportGrants::id($source['copy_revision']);
        $templatePageId = CustomerSupportGrants::id($source['template_page_id']);
        if ($design !== null || $preview !== null || $sections !== null || $style !== null) {
            $headers = ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'private, no-store',
                'Referrer-Policy' => 'no-referrer', 'X-Content-Type-Options' => 'nosniff', 'X-Robots-Tag' => 'noindex',
                'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data:; "
                    . "font-src 'self' data:; form-action 'none'; base-uri 'none'; frame-ancestors 'self'"];
            $service = CustomerSupportGrants::id($request->route('id'));
            if ($style !== null && (!is_string($style) || !is_string($design)
                || !\App\Services\BuilderDesignStyle::valid($style))) {
                return new Response('Page design unavailable.', 404, $headers);
            }
            if ($sections !== null && (!is_string($sections) || !is_string($design)
                || \App\Services\BuilderPageDesigns::selectedSections($sections) === null)) {
                return new Response('Page design unavailable.', 404, $headers);
            }
            $templatePreview = $design === null && $preview === '1' && $templatePageId !== null;
            $standalone = is_string($design) && $source['template_page_id'] === null
                && (isset(\App\Services\BuilderPageDesigns::directory()[$design])
                    || ($sections === null && $style === null && isset(\App\Services\BuilderInsidePages::DESIGNS[$design])));
            if ($service === null || (!$standalone && !$templatePreview) || $source['copy_page_id'] !== null
                || $source['copy_revision'] !== null
                || ($preview !== null && $preview !== '1')) {
                return new Response('Page design unavailable.', 404, $headers);
            }
            if ($preview === '1') {
                try {
                    $customer = (int) $user['customer_id'];
                    if ($templatePageId !== null) {
                        $html = $this->app->builder()->previewTemplatePage($customer, $service, $templatePageId);
                    } elseif (is_string($design)) {
                        $html = $this->app->builder()->previewPageDesign($customer, $service, $design, $sections, $style);
                    } else {
                        return new Response('Page design unavailable.', 404, $headers);
                    }
                    return new Response($html, 200, $headers);
                } catch (RuntimeException | \DomainException | \JsonException) {
                    return new Response('Page design unavailable.', 404, $headers);
                }
            }
        }
        $copySelected = $source['copy_page_id'] !== null;
        $templateSelected = !in_array($source['template_page_id'], [null, '', '0', 0], true);
        $copyPageId = CustomerSupportGrants::id($source['copy_page_id']);
        if (($copySelected && $copyPageId === null) || ($templateSelected && $templatePageId === null)
            || ($source['copy_revision'] !== null && (!$copySelected || $copyRevision === null))
            || ($copySelected && $templateSelected)) {
            FlashMessages::add('danger', 'Choose one available page or start with a blank page.');
            return $this->app->redirect('/services/' . (int) $request->route('id') . '/builder');
        }

        try {
            if ($copyPageId !== null) {
                $context = $this->app->builder()->copyPageDraftForCustomerService(
                    (int) $user['customer_id'], (int) $request->route('id'), $copyPageId, $copyRevision
                );
            } else {
                $context = $this->app->builder()->createPageDraftForCustomerService(
                    (int) $user['customer_id'],
                    (int) $request->route('id'),
                    $templatePageId,
                    is_string($design) ? $design : null,
                    $sections,
                    $style
                );
            }
        } catch (RuntimeException $exception) {
            FlashMessages::add('danger', $exception->getMessage());

            return $this->app->redirect('/services/' . (int) $request->route('id') . ($copySelected ? '/builder#builder-pages-heading' : ''));
        }

        $response = $this->app->render('customer/builder-page-form', array_merge(
            $context,
            ['mode' => 'create'], $this->app->builder()->editorLinkOptions($context),
            $this->pixabayContext($request)
        ));
        return $copySelected ? $response->withHeaders(['Cache-Control' => 'private, no-store']) : $response;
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
            FlashMessages::add('danger', $exception->getMessage());

            return $this->app->redirect('/services/' . $request->route('id') . '/builder');
        }

        return $this->app->render('customer/builder-page-form', array_merge(
            $context,
            ['mode' => 'edit'], $this->app->builder()->editorLinkOptions($context),
            $this->pixabayContext($request)
        ));
    }

    public function updatePage(Request $request): Response
    {
        return $this->savePageSubmission($request, 'edit');
    }

    /** @psalm-api POST route for restoring an earlier saved Builder design. */
    public function restoreRevision(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }
        $serviceId = (int) $request->route('id');
        $pageId = (int) $request->route('pageId');
        $destination = '/services/' . $serviceId . '/builder/pages/' . $pageId . '#builder-revision-history';
        $csrf = $request->bodyInput('_csrf');
        if (!is_string($csrf) || !\App\Support\CsrfToken::verify($csrf)) {
            \App\Support\FlashMessages::add('danger', 'Your session expired. Reload the editor before restoring a saved design.');
            return $this->app->redirect($destination);
        }
        $source = self::revisionId($request->bodyInput('source_revision'));
        $current = self::revisionId($request->bodyInput('expected_revision'));
        if ($source === null || $current === null) {
            \App\Support\FlashMessages::add('danger', 'Choose an earlier saved page revision.');
            return $this->app->redirect($destination);
        }

        try {
            $this->app->builder()->restoreDraftDesign((int) $user['customer_id'], $serviceId, $pageId, $source, $current, $this->editorActor($user));
            \App\Support\FlashMessages::add('success', 'Earlier design restored as a new draft. The published site did not change.');
        } catch (BuilderPageValidationException $error) {
            \App\Support\FlashMessages::add('danger', $error->errors['revision'] ?? 'That saved design could not be restored.');
        } catch (RuntimeException) {
            \App\Support\FlashMessages::add('danger', 'Restoring could not be confirmed. Reopen this page and check the saved history before trying again.');
        }

        return $this->app->redirect($destination);
    }

    private static function revisionId(mixed $value): ?int
    {
        if (!is_string($value) || preg_match('/\A[1-9][0-9]{0,18}\z/D', $value) !== 1) {
            return null;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return is_int($id) ? $id : null;
    }

    private function savePageSubmission(Request $request, string $mode): Response
    {
        $accept = $request->header('Accept');
        $json = $mode === 'edit' && is_string($accept) && str_contains(strtolower($accept), 'application/json');
        $requestId = $request->input('draft_request_id');
        $requestId = is_string($requestId) && preg_match('/\A[a-f0-9]{32}\z/D', $requestId) === 1 ? $requestId : '';
        $signedIn = $json ? $this->app->auth()->refreshUser() : null;
        $user = $this->requireCustomer('Your page changes weren’t saved. Sign in with the same account and check your saved pages before editing again.');
        if ($user instanceof Response) {
            return $json ? $this->draftJson(['ok' => false, 'message' => 'Use this website’s customer account before saving.'], $signedIn === null ? 401 : 403, $requestId) : $user;
        }
        $serviceId = (int) $request->route('id');
        $pageId = (int) $request->route('pageId');
        $editorUrl = '/services/' . $serviceId . '/builder/pages/' . $pageId;
        $csrf = $request->input('_csrf');
        if (!is_string($csrf) || !CsrfToken::verify($csrf)) {
            if ($json) return $this->draftJson(['ok' => false, 'message' => 'Your session expired. Keep your edits and open a fresh saved copy.'], 419, $requestId);
            FlashMessages::add('danger', 'Your session changed. These edits weren’t saved. Check your account and review the saved draft before editing again.');
            return $this->app->redirect($mode === 'create' ? '/services/' . $serviceId . '/builder' : $editorUrl);
        }
        if ($json && $requestId === '') return $this->draftJson(['ok' => false, 'message' => 'This save request could not be verified. Keep your edits and open a fresh saved copy.'], 400, $requestId);

        // Fetch this request's authorized page before retaining any submitted data.
        try {
            $context = $mode === 'create'
                ? $this->app->builder()->createPageDraftForCustomerService((int) $user['customer_id'], $serviceId)
                : $this->app->builder()->pageForCustomerService((int) $user['customer_id'], $serviceId, $pageId);
        } catch (RuntimeException) {
            if ($json) return $this->draftJson(['ok' => false, 'message' => 'This website editor is unavailable. Keep your edits and open a fresh saved copy.'], 404, $requestId);
            FlashMessages::add('danger', 'Unable to open this builder page.');
            return $this->app->redirect('/services/' . $serviceId . '/builder');
        }
        $context['mode'] = $mode;
        $submission = (new BuilderPageSubmission())->read($request->all());
        if ($mode === 'edit' && !$submission['too_large'] && (!isset($submission['values']['access_revision'])
            || preg_match('/\A(?:0|[1-9][0-9]{0,18})\z/D', $submission['values']['access_revision']) !== 1)) {
            $submission['errors']['_form'] = 'This editor is missing its saved draft version. Keep your edits here and open the saved page in a new tab to compare before saving.';
        }
        if ($submission['errors'] !== []) {
            if ($json) {
                if ($submission['too_large']) $submission['errors']['_form'] = 'This draft exceeds the 256 KiB editor limit. Your text remains here. Shorten it before saving.';
                return $this->draftJson(['ok' => false, 'errors' => $submission['errors']], $submission['too_large'] ? 413 : 422, $requestId);
            }
            return $this->pageSubmissionFailure($context, $submission['values'], $submission['errors'], $submission['too_large'] ? 413 : 422);
        }
        // Browsers omit a disabled checkbox. Old native forms may still
        // submit a checked one after correcting a duplicate address.
        $home = BuilderHomepageDrafts::established($context['website']['pages'] ?? null);
        $keptHome = false;
        if ($home !== null) {
            $editingHome = $mode === 'edit' && $pageId === $home['id'];
            $keptHome = !$editingHome && ($submission['values']['is_homepage'] ?? '') === '1';
            if ($json && $keptHome) {
                return $this->draftJson(['ok' => false, 'errors' => [
                    'is_homepage' => 'Use “Change the saved homepage” in Builder to move both pages together.',
                ]], 422, $requestId);
            }
            $submission['values']['is_homepage'] = $editingHome ? '1' : '';
        }
        try {
            if ($mode === 'create') {
                $pageId = $this->app->builder()->createPage((int) $user['customer_id'], $serviceId, $submission['values'], $this->editorActor($user));
            } else {
                $receipt = $this->app->builder()->saveDraft((int) $user['customer_id'], $serviceId, $pageId, $submission['values'], $this->editorActor($user));
                if ($json) return $this->draftJson(['ok' => true, 'receipt' => $receipt], 200, $requestId);
            }
        } catch (BuilderPageValidationException $exception) {
            if ($json) return $this->draftJson(['ok' => false, 'errors' => $exception->errors], $exception->conflict ? 409 : 422, $requestId);
            return $this->pageSubmissionFailure($context, $submission['values'], $exception->errors, 422, $exception->conflict);
        } catch (RuntimeException) {
            if ($json) return $this->draftJson(['ok' => false, 'message' => 'Saving could not be confirmed. Keep this copy open and compare the saved page before retrying.'], 503, $requestId);
            return $this->pageSubmissionFailure($context, $submission['values'], ['_form' => 'The save could not be confirmed. Your submitted edits are below. Check the saved page before trying again.'], 503);
        }
        // A new visual draft gets its permanent page ID here. Only a bounded
        // block number can influence the fragment of the fixed local address.
        $fragment = $mode === 'create' ? $this->canvasPositionFragment($request->input('canvas_position')) : '';
        $notice = $mode === 'create' ? 'Page created. Your changes are saved as a draft.' : 'Draft saved.';
        if ($keptHome) {
            $notice .= ' Your homepage stayed at /. To switch pages, choose “Change the saved homepage” in Builder.';
        }
        FlashMessages::add('success', $notice);
        return $this->app->redirect('/services/' . $serviceId . '/builder/pages/' . $pageId . $fragment);
    }

    private function canvasPositionFragment(mixed $position): string
    {
        return is_string($position) && preg_match('/\A(?:[1-9]|[12][0-9]|30)\z/', $position) === 1
            ? '#design-' . $position
            : '';
    }

    /** @param array<mixed> $body */
    private function draftJson(array $body, int $status, string $requestId): Response
    {
        return new Response(json_encode($body + ['request_id' => $requestId], JSON_THROW_ON_ERROR), $status,
            ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'private, no-store', 'Vary' => 'Accept']);
    }

    /**
     * @param array<mixed> $context
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function pageSubmissionFailure(array $context, array $values, array $errors, int $status, bool $paused = false): Response
    {
        $context = (new BuilderPageSubmission())->restore($context, $values, $errors);
        $context = array_merge($context, $this->app->builder()->editorLinkOptions($context));
        $context['draft_inline_paused'] = $paused || $status === 503 || isset($errors['_form']);
        $context['pixabay']['enabled'] = $this->app->pixabay()->enabled();
        return new Response($this->app->view()->render('customer/builder-page-form', $context), $status, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** @psalm-api Registered GET route for current, reviewed and historical Builder previews. */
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
        $serviceId = self::revisionId($request->route('id'));
        $pageId = self::revisionId($request->route('pageId'));
        $ownerPreview = in_array($request->input('preview_from'), ['dashboard', 'pages'], true);
        if ($ownerPreview && ($request->input('embedded') !== '1' || $request->input('reviewed_revision') === null
            || $request->input('access_preview', 'visitor') !== 'visitor' || $request->input('history_revision') !== null
            || !in_array('customer', $roles, true) || !\App\Services\PlatformSuperAdmin::isDirectSession())) {
            return new Response('', 404, ['Cache-Control' => 'private, no-store']);
        }
        if ($request->input('history_revision') !== null) {
            return $this->previewHistoricalRevision($request, (int) $user['customer_id'], in_array('customer', $roles, true), $serviceId, $pageId);
        }
        $state = $request->input('access_preview', 'visitor');
        $font = $request->input('preview_font');
        $revision = $request->input('reviewed_revision') === null
            ? null
            : filter_var($request->input('reviewed_revision'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $fontHeaders = ['Content-Type' => 'font/woff2', 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff', 'Cross-Origin-Resource-Policy' => 'same-origin'];
        if ($font !== null && (!is_string($font) || preg_match('/\A[a-f0-9]{64}\.woff2\z/D', $font) !== 1)) {
            return new Response('', 404, $fontHeaders);
        }

        $previewHeaders = ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer', 'X-Content-Type-Options' => 'nosniff', 'X-Robots-Tag' => 'noindex'];
        $embedded = $request->input('embedded') === '1';
        if ($embedded) {
            // This iframe may load automatically behind the visual editor. Enforce
            // the canvas resource policy before the browser starts fetching assets.
            $previewHeaders['Content-Security-Policy'] = "default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data:; "
                . "font-src 'self' data:; form-action 'none'; base-uri 'none'; frame-ancestors 'self'";
        }
        if ($serviceId === null || $pageId === null) {
            return $font === null
                ? new Response('The saved page preview is unavailable. Return to Builder and choose a saved page.', 404, $previewHeaders)
                : new Response('', 404, $fontHeaders);
        }
        if ($revision === false) {
            return $font === null
                ? new Response('This preview link is invalid. Reopen the release review.', 400, $previewHeaders)
                : new Response('', 404, $fontHeaders);
        }

        if ($request->input('preview_from') === 'pages'
            && !WebsitePageLibrary::canPreview($this->app->db()->pdo(), (int) $user['customer_id'], $serviceId, $pageId)) {
            // A zero-byte HTML denial can leave Firefox waiting for the embedded
            // preview timeout. Match the other missing previews without disclosing
            // the site, its owner, or the reason the page is unavailable.
            return $font === null
                ? new Response('The saved page preview is unavailable. Return to Builder and choose a saved page.', 404, $previewHeaders)
                : new Response('', 404, $fontHeaders);
        }
        try {
            $document = $this->app->builder()->previewDocument(
                (int) $user['customer_id'],
                $serviceId,
                $pageId,
                is_string($state) ? $state : 'visitor',
                in_array('customer', $roles, true),
                $revision,
                includeEditPositions: $embedded && $revision !== null && $state === 'visitor'
                    && ($ownerPreview || $request->input('preview_from') === 'websites')
                    && SiteConnectionController::canOfferWorkspace($user)
            );
        } catch (RuntimeException) {
            return $font === null
                ? new Response('The saved page preview is unavailable. Return to Builder and choose a saved page.', 404, $previewHeaders)
                : new Response('', 404, $fontHeaders);
        }

        if ($document === []) {
            if ($font !== null) return new Response('', 404, $fontHeaders);
            [$returnUrl, $returnText, $message] = match ($embedded ? $request->input('preview_from') : null) {
                'dashboard' => ['/dashboard#dashboard-recent-heading', 'Return to dashboard',
                    'This saved page changed since your dashboard was loaded.'],
                'pages' => ['/websites?view=pages', 'Return to saved pages', 'This saved page changed since your page list was loaded.'],
                'websites' => ['/websites', 'Return to Websites', 'This saved homepage changed since your website list was loaded.'],
                default => ['/services/' . $serviceId . '/builder/releases#release-saved-pages', 'Reopen the release review',
                    'This saved page changed after you opened the release review.'],
            };
            return new Response('<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
                . '<title>Saved preview changed</title><main><h1>Saved preview changed</h1>'
                . '<p>' . $message . ' Nothing was published.</p>'
                . '<p><a href="' . $returnUrl . '">' . $returnText . '</a></p></main></html>',
                409, $previewHeaders);
        }

        if ($font !== null) {
            $bytes = $document['fonts/' . $font] ?? null;
            return $bytes === null ? new Response('', 404, $fontHeaders) : new Response($bytes, 200, $fontHeaders);
        }
        $html = $document['index.html'];
        return new Response($embedded ? $this->embeddedPreviewImages($html) : $html, 200, $previewHeaders);
    }

    /** Replace the renderer's linked images with a visible explanation. The CSP enforces isolation. */
    private function embeddedPreviewImages(string $html): string
    {
        $platform = rtrim((string) $this->app->config('url'), '/') . '/';
        return preg_replace_callback(
            '~<img(?: class="[^"<>]*")? src="(https?://[^"<>]+)"[^>]*>~i',
            static function (array $image) use ($platform): string {
                if (str_starts_with($image[1], $platform)) {
                    return $image[0];
                }
                return '<span style="display:grid;place-items:center;text-align:center;padding:1rem;min-height:7rem;'
                    . 'background:#f1ecea;color:#372f31;border:1px dashed currentColor;border-radius:1rem;font:600 .95rem/1.4 system-ui">'
                    . 'External image hidden in this preview</span>';
            },
            $html
        ) ?? $html;
    }

    private function previewHistoricalRevision(Request $request, int $customerId, bool $isCustomer, ?int $serviceId, ?int $pageId): Response
    {
        $headers = ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer', 'X-Content-Type-Options' => 'nosniff', 'X-Robots-Tag' => 'noindex',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data:; "
                . "font-src 'self' data:; form-action 'none'; base-uri 'none'; frame-ancestors 'none'"];
        $revision = self::revisionId($request->input('history_revision'));
        if (!$isCustomer || $revision === null || $serviceId === null || $pageId === null || $request->input('reviewed_revision') !== null
            || $request->input('preview_font') !== null || $request->input('access_preview') !== null) {
            return new Response('The saved design preview is unavailable.', 404, $headers);
        }

        try {
            $html = $this->app->builder()->previewHistoricalDesign(
                $customerId, $serviceId, $pageId, $revision
            );
            return new Response($html, 200, $headers);
        } catch (RuntimeException) {
            return new Response('The saved design preview is unavailable. Return to the page editor and choose a saved revision.', 404, $headers);
        }
    }

    public function applyTemplate(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        if (!CsrfToken::verify((string) $request->input('_csrf'))) {
            FlashMessages::add('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/services/' . $request->route('id') . '/builder');
        }

        if ($request->bodyInput('confirm_replace') !== '1') {
            FlashMessages::add('danger', 'Confirm full page replacement before applying a site template.');

            return $this->app->redirect('/services/' . $request->route('id') . '/builder');
        }

        $version = $request->bodyInput('replacement_version');
        $templateId = CustomerSupportGrants::id($request->bodyInput('template_id'));
        if (!is_string($version) || !preg_match('/\A[a-f0-9]{64}\z/D', $version) || $templateId === null) {
            FlashMessages::add('danger', 'Review the latest pages and choose a design again. Nothing was replaced.');
            return $this->app->redirect('/services/' . (int) $request->route('id') . '/builder#builder-pages');
        }

        try {
            $this->app->builder()->applyTemplate(
                (int) $user['customer_id'],
                (int) $request->route('id'),
                $templateId,
                $this->editorActor($user),
                $version
            );
        } catch (RuntimeException $exception) {
            FlashMessages::add('danger', $exception->getMessage());

            return $this->app->redirect('/services/' . $request->route('id') . '/builder');
        }

        FlashMessages::add('success', 'Template applied. Review the pages before publishing.');

        return $this->app->redirect('/services/' . $request->route('id') . '/builder');
    }

    public function updateSettings(Request $request): Response
    {
        $accept = $request->header('Accept');
        $json = is_string($accept) && str_contains(strtolower($accept), 'application/json');
        $signedIn = $this->app->auth()->refreshUser();
        $user = $this->requireCustomer();
        if ($user instanceof Response) return $json ? $this->settingsJson(['ok'=>false, 'message'=>'Use this website’s customer account before saving.'], $signedIn === null ? 401 : 403) : $user;
        if (!in_array('customer', (array) ($user['roles'] ?? []), true) || empty($user['customer_id'])) return $this->settingsJson(['ok'=>false, 'message'=>'Website settings access is unavailable.'], 403);
        $serviceId = (int) $request->route('id');
        $csrf = $request->input('_csrf');
        if (!is_string($csrf) || !CsrfToken::verify($csrf)) {
            if ($json) return $this->settingsJson(['ok'=>false, 'message'=>'Your session expired. Keep your edits and reopen this website.'], 419);
            FlashMessages::add('danger', 'Your session expired. Please try again.');
            return $this->app->redirect('/services/' . $serviceId . '/builder');
        }
        try {
            $context = $this->app->builder()->websiteForCustomerService((int) $user['customer_id'], $serviceId);
        } catch (RuntimeException) {
            if ($json) return $this->settingsJson(['ok'=>false, 'message'=>'These website settings are unavailable. Reopen this website.'], 404);
            FlashMessages::add('danger', 'Unable to open these website settings.');
            return $this->app->redirect('/services/' . $serviceId);
        }
        $snapshot = \App\Services\BuilderSettingsSnapshot::forWebsite($context['website'], $serviceId);
        $scope = $user['id'] . ':' . $user['customer_id'] . ':' . $snapshot['identity'];
        if ($request->input('settings_identity') !== $scope) {
            return $json ? $this->settingsJson(['ok'=>false, 'message'=>'This settings form belongs to a different account or website. Reopen this website.'], 403)
                : new Response('This settings form belongs to a different account or website. Reopen this website.', 403);
        }
        $version = $request->input('settings_version');
        $context['settings_version'] = is_string($version) ? $version : '';
        $submission = (new BuilderSettingsSubmission())->read($request->all(), $this->app->builder()->textStyleChoices($context['website'], $request->all()));
        if (!is_string($version) || preg_match('/\A[a-f0-9]{64}\z/D', $version) !== 1) $submission['errors']['_form'] = 'This settings form is incomplete. Keep your edits and reload the saved settings before retrying.';
        if ($submission['errors'] !== []) {
            $status = $submission['too_large'] ? 413 : 422;
            $redactions = isset($submission['errors']['social_links'], $submission['values']['social_links']) ? ['social_links'=>$submission['values']['social_links']] : [];
            return $json ? $this->settingsJson(['ok'=>false, 'errors'=>$submission['errors'], 'redacted_fields'=>$redactions], $status)
                : $this->settingsSubmissionFailure($context, $submission['values'], $submission['errors'], $status);
        }
        try {
            $actor = $this->editorActor($user);
            $authorize = function () use ($user, $actor): void {
                $fresh = $this->app->auth()->refreshUser();
                if (!$fresh || (int) $fresh['id'] !== (int) $user['id'] || (int) ($fresh['customer_id'] ?? 0) !== (int) $user['customer_id']
                    || !in_array('customer', (array) ($fresh['roles'] ?? []), true) || in_array('admin', (array) ($fresh['roles'] ?? []), true)
                    || $this->editorActor($fresh) !== $actor) throw new \App\Services\BuilderSettingsAccessChanged('Website settings access changed.');
            };
            $saved = $this->app->builder()->updateWebsiteSettings((int) $user['customer_id'], $serviceId, $submission['values'], $actor, $version, $authorize);
            $saved['identity'] = $scope;
            if ($json) return $this->settingsJson(['ok'=>true, 'snapshot'=>$saved]);
        } catch (\App\Services\BuilderSettingsAccessChanged) {
            return $json ? $this->settingsJson(['ok'=>false, 'message'=>'Website settings access changed. Keep your edits and reopen this website.'], 403)
                : new Response('Website settings access changed. Keep your edits and reopen this website.', 403);
        } catch (\App\Services\BuilderSettingsConflict $error) {
            $current = $error->current; $current['identity'] = $scope;
            if ($json) return $this->settingsJson(['ok'=>false, 'current'=>$current], 409);
            $context['settings_version'] = $current['version']; $context['settings_comparison'] = $current;
            return $this->settingsSubmissionFailure($context, $submission['values'], ['_form'=>'These settings changed in another tab. Compare the saved settings before saving again.'], 409);
        } catch (\Throwable) {
            return $json ? $this->settingsJson(['ok'=>false, 'message'=>'Saving could not be confirmed. Your edits remain on this page. Review the saved settings before retrying.'], 503)
                : $this->settingsSubmissionFailure($context, $submission['values'], ['_form'=>'The save could not be confirmed. Review the saved settings before trying again.'], 503);
        }
        FlashMessages::add('success', 'Website settings updated.');
        return $this->app->redirect('/services/' . $serviceId . '/builder');
    }

    /** @param array<mixed> $body */
    private function settingsJson(array $body, int $status = 200): Response
    {
        return new Response(json_encode($body, JSON_THROW_ON_ERROR), $status,
            ['Content-Type'=>'application/json; charset=utf-8', 'Cache-Control'=>'no-store', 'Vary'=>'Accept']);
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
                if ($request->header('Origin') !== rtrim((string) $this->app->config('url'), '/') || !is_string($token) || !CsrfToken::verify($token)) {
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
        } catch (\App\SupportDesk\SupportError $error) {
            $notice = \App\SupportDesk\BuilderWidgetNotice::fromSupportError($error);
            return $reply(['error' => $notice->value], $notice->status());
        } catch (\Throwable) {
            $notice = \App\SupportDesk\BuilderWidgetNotice::UnverifiedSettings;
            return $reply(['error' => $notice->value], $notice->status());
        }
    }

    /**
     * @param array<mixed> $context
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function settingsSubmissionFailure(array $context, array $values, array $errors, int $status): Response
    {
        $context['text_style_choices'] = $this->app->builder()->textStyleChoices($context['website'], $values);
        $context['available_google_fonts'] = array_keys($this->app->builder()->availableGoogleFonts($context['website']));
        $context['settings_input'] = $values;
        $context['settings_errors'] = $errors;
        $context['settings_unsaved'] = true;
        $context['checkedPublicationHeld'] = $this->publishingHeld($context);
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

        if (!CsrfToken::verify((string) $request->input('_csrf'))) {
            FlashMessages::add('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/services/' . $request->route('id') . '/builder');
        }

        try {
            $this->app->builder()->publishWebsite((int) $user['customer_id'], (int) $request->route('id'), $this->editorActor($user));
        } catch (RuntimeException $exception) {
            FlashMessages::add('danger', $exception->getMessage());

            return $this->app->redirect('/services/' . $request->route('id') . '/builder');
        }

        FlashMessages::add('success', 'Website published to the hosting environment.');

        return $this->app->redirect('/services/' . $request->route('id') . '/builder');
    }

    public function unpublish(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        if (!CsrfToken::verify((string) $request->input('_csrf'))) {
            FlashMessages::add('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/services/' . $request->route('id') . '/builder');
        }

        if ($request->bodyInput('confirm_unpublish') !== '1') {
            FlashMessages::add('danger', 'Confirm that you want visitors to see the unpublished notice on the Builder homepage.');

            return $this->app->redirect('/services/' . $request->route('id') . '/builder#unpublish-homepage');
        }

        try {
            $this->app->builder()->unpublishWebsite((int) $user['customer_id'], (int) $request->route('id'), $this->editorActor($user));
        } catch (RuntimeException $exception) {
            FlashMessages::add('danger', $exception->getMessage());

            return $this->app->redirect('/services/' . $request->route('id') . '/builder');
        }

        FlashMessages::add('success', 'Website unpublished.');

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
     * @return array<mixed>|Response
     */
    private function requireCustomer(string $loginPrompt = 'Sign in to continue.'): array|Response
    {
        $user = $this->app->auth()->user();

        if (!$user) {
            FlashMessages::add('warning', $loginPrompt);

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
