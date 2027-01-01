<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use App\Services\BuilderHeroStyles\Illustration;
use App\Support\HtmlText;
use DomainException;
use PDO;
use PDOException;
use RuntimeException;

/**
 * @phpstan-import-type Report from BuilderLinkReview
 * @phpstan-import-type Artifact from BuilderReleaseCandidate
 */
class BuilderService
{
    public function __construct(private readonly Application $app)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function websiteForCustomerService(int $customerId, int $serviceId): array
    {
        $service = $this->app->services()->forCustomer($customerId, $serviceId);

        if (!$service) {
            throw new RuntimeException('Service not found.');
        }

        if (!BuilderEnrollmentPolicy::allows($service)) {
            throw new RuntimeException('This plan does not include the website builder, or this website has not explicitly enrolled.');
        }

        $website = $service['website'] ?? null;
        if (!is_array($website) || $website === []) {
            throw new RuntimeException('This service does not have a website yet.');
        }

        $website['theme'] = $this->siteSettings()->hydrateStored($website['theme_json'] ?? null);
        $website['social_links_text'] = $this->siteSettings()->socialLinksToText($website['theme']);

        $website['pages'] = $this->attachPageQualityReports($this->listPages((int) $website['id']), $serviceId);
        $website['quality_summary'] = $this->summarizePageQuality($website['pages']);
        $website['template_page_options'] = $this->app->templates()->activeTemplatePageOptions();
        $website['available_templates'] = $this->attachTemplatePageOptions(
            $this->app->templates()->activeTemplates(),
            $website['template_page_options']
        );
        $website['assets'] = $this->listAssets((int) $website['id']);
        $website['recent_submissions'] = $this->app->forms()->recentForWebsite((int) $website['id'], inboxSummary: true);
        $website['import_jobs'] = $this->app->imports()->recentForWebsite((int) $website['id']);
        /** @var mixed $bindings */
        $bindings = $this->app->config('builder.release_bindings', []);
        // Presence still holds the legacy publishing path closed, even for an
        // invalid record. The editor hint is never authority to publish.
        $website['checked_release_binding'] = isset(((array) $bindings)[$serviceId]);
        $host = is_array($bindings)
            ? BuilderReleaseDestination::host($bindings[$serviceId] ?? null, $customerId, (int) $website['id']) : null;
        $domains = is_array($service['domains'] ?? null) ? $service['domains'] : [];
        $primary = PrimarySslRequest::primaryRequestTarget(array_filter($domains, 'is_array'))['domain'];
        $website['checked_domain_missing'] = $host !== null && ($service['domains'] ?? null) === []
            && ($service['service_type'] ?? null) === 'website_hosting';
        $website['checked_preview_unavailable'] = $host === null || $primary === null
            || !BuilderReleaseDestination::matchesPrimary($primary, $customerId, $host);

        return [
            'service' => $service,
            'website' => $website,
            'support_widget_enabled' => $this->app->config('support_builder_enabled', false) === true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function pageForCustomerService(int $customerId, int $serviceId, int $pageId): array
    {
        $context = $this->websiteForCustomerService($customerId, $serviceId);
        $page = $this->fetchPage((int) $context['website']['id'], $pageId);

        if (!$page) {
            throw new RuntimeException('Page not found.');
        }

        $page['current_content'] = $page['current_content_json']
            ? json_decode((string) $page['current_content_json'], true) ?: $this->blankSchema($page['title'])
            : $this->blankSchema($page['title']);

        $page['hide_from_navigation'] = BuilderPageNavigation::hidden($page['current_content']) ? '1' : '0';
        $page['published_content'] = $page['published_content_json']
            ? json_decode((string) $page['published_content_json'], true)
            : null;
        $qualityReport = $this->quality()->evaluatePage(
            (array) $page['current_content'],
            (string) $this->app->config('paths.uploads'), $serviceId
        );
        $page['quality_report'] = $qualityReport;

        $page['revisions'] = $this->fetchRevisions($pageId);
        $policy = BuilderPageAccess::policy($page['current_content']);
        $accessEditor = ['access_visibility' => $policy === null ? 'everyone' : 'members',
            'access_offer' => $policy === null ? '' : BuilderPageAccess::choice($policy['offer_id'], $policy['offer_revision']),
            'access_visitor_copy' => $policy['visitor_copy'] ?? '',
            'access_revision' => (string) ($page['current_revision_id'] ?? 0)];
        $accessOffers = [];
        if ($page['published_revision_id'] === null && !(bool) $page['is_published']) {
            try {
                $accessOffers = (new BuilderPageAccess($this->app))->choices((int) $context['website']['id'], $pageId);
            } catch (PDOException) {
                // The page can still be edited while offer drafts cannot be loaded.
            }
        }

        return [
            'service' => $context['service'],
            'website' => $context['website'],
            'page' => $page,
            'editor' => $this->schemaToEditorFields($page['current_content']),
            'block_stack' => BuilderBlockStack::stored($page['current_content']),
            'access_editor' => $accessEditor,
            'access_policy' => $policy,
            'access_offers' => $accessOffers,
            'quality_report' => $qualityReport,
            'preview_viewports' => $this->previewViewports()->presets(),
            'default_preview_viewport' => $this->previewViewports()->defaultPresetId(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function createPageDraftForCustomerService(
        int $customerId,
        int $serviceId,
        ?int $templatePageId = null,
        ?string $designKey = null,
        ?string $designSections = null,
        ?string $designStyle = null
    ): array {
        $context = $this->websiteForCustomerService($customerId, $serviceId);
        if (($templatePageId !== null && $designKey !== null)
            || (($designSections !== null || $designStyle !== null) && $designKey === null)) {
            throw new RuntimeException('Choose one starting point for this page.');
        }
        $isFirstPage = count((array) ($context['website']['pages'] ?? [])) === 0;
        $page = $this->blankPageDraft($isFirstPage);
        if (!$isFirstPage) {
            $existingSlugs = [];
            foreach ((array) ($context['website']['pages'] ?? []) as $existingPage) {
                if (is_array($existingPage)) {
                    $existingSlugs[] = (string) ($existingPage['slug'] ?? '/');
                }
            }
            $page['slug'] = $this->templateDraft()->draftPageMetadata(
                ['title' => 'New page', 'slug' => '/new-page'], $existingSlugs, true
            )['slug'];
        }
        $editor = $this->blankEditorFields();
        $selectedTemplatePage = null;
        $selectedTemplatePageId = 0;

        if ($designKey !== null || ($templatePageId !== null && $templatePageId > 0)) {
            $templatePage = $designKey !== null
                ? self::editorDesign($context, $designKey, $designSections, $designStyle)
                : $this->app->templates()->activeTemplatePage($templatePageId);

            if ($templatePage === null) {
                throw new RuntimeException('Template page not found.');
            }

            $existingSlugs = [];

            foreach ((array) ($context['website']['pages'] ?? []) as $existingPage) {
                if (!is_array($existingPage)) {
                    continue;
                }

                $existingSlugs[] = (string) ($existingPage['slug'] ?? '/');
            }

            $metadata = $this->templateDraft()->draftPageMetadata($templatePage, $existingSlugs, !$isFirstPage);
            $content = (array) ($templatePage['content'] ?? []);
            if (!$isFirstPage && $designKey === null && is_array($context['website'])) {
                $metadata['title'] = BuilderStarterPages::draftTitle(
                    $metadata['title'], $content, BuilderStarterPages::savedTitles($context['website'])
                );
            }
            $page = array_merge($page, $metadata);
            if ($content === []) {
                $content = $this->blankSchema(trim((string) $page['title']) ?: 'Page');
            }

            $editor = $this->schemaToEditorFields($content);
            $selectedTemplatePageId = (int) $templatePage['id'];
            // Standalone designs have no entry in the database template selector.
            $selectedTemplatePage = $designKey !== null ? null : [
                'template_name' => (string) ($templatePage['template_name'] ?? 'Template'),
                'page_title' => (string) ($templatePage['title'] ?? 'Page'),
                'page_slug' => (string) ($templatePage['slug'] ?? '/'),
            ];
        }

        return [
            'service' => $context['service'],
            'website' => $context['website'],
            'page' => $page,
            'editor' => $editor,
            'block_stack' => isset($content) ? BuilderBlockStack::stored($content) : null,
            'quality_report' => [
                'errors' => [],
                'warnings' => [],
                'publish_blocked' => false,
            ],
            'selected_template_page_id' => $selectedTemplatePageId,
            'selected_template_page' => $selectedTemplatePage,
            'preview_viewports' => $this->previewViewports()->presets(),
            'default_preview_viewport' => $this->previewViewports()->defaultPresetId(),
        ];
    }

    /** Preview exactly the single draft that choosing an active template page would open. */
    public function previewTemplatePage(int $customerId, int $serviceId, int $templatePageId): string
    {
        if ($templatePageId < 1) {
            throw new RuntimeException('Template page not found.');
        }
        $draft = $this->createPageDraftForCustomerService($customerId, $serviceId, $templatePageId);
        $editor = $draft['editor'] ?? null;
        $page = $draft['page'] ?? null;
        if (!is_array($editor) || !is_array($page) || ($draft['selected_template_page_id'] ?? null) !== $templatePageId) {
            throw new RuntimeException('Template page not found.');
        }
        /** @var mixed $blocks */
        $blocks = $draft['block_stack'] ?? null;
        if (!is_array($blocks)) {
            /** @var mixed $sectionOrder */
            $sectionOrder = $editor['section_order'] ?? null;
            if ($sectionOrder !== null && !is_string($sectionOrder)) {
                throw new RuntimeException('Template page section order is unavailable.');
            }
            $blocks = BuilderEditorBlocks::fromFields($editor, $this->sectionLayout()->orderFromInput($sectionOrder));
        }
        return $this->canvasPreview(
            $customerId, $serviceId, 0, json_encode($blocks, JSON_THROW_ON_ERROR),
            (string) $page['title'], (string) $editor['accent_color'],
            ['path' => (string) $page['slug'], 'visibility' => 'visible']
        );
    }

    /**
     * Standalone examples can be homepages. Companion pages need the existing
     * site's menu, including during preview, and have no section picker.
     * @param array<mixed> $context
     * @return array{id:int,template_name:string,title:string,slug:string,content:array<mixed>}
     */
    private static function editorDesign(array $context, string $key, ?string $selection, ?string $style): array
    {
        if (!isset(BuilderInsidePages::DESIGNS[$key])) {
            return BuilderPageDesigns::page($key, $selection, $style);
        }
        if ($selection !== null || $style !== null) {
            throw new RuntimeException('Choose one starting point for this page.');
        }
        return BuilderInsidePages::page($key, self::checkedRenderingContext($context)['website']);
    }

    public function previewPageDesign(
        int $customerId,
        int $serviceId,
        string $key,
        ?string $selection = null,
        ?string $style = null
    ): string {
        $context = self::checkedRenderingContext($this->websiteForCustomerService($customerId, $serviceId));
        // Standalone design previews must honor the same service admission
        // boundary as template-page and canvas previews. A held site cannot
        // obtain a fresh design preview merely because its editor was open.
        if (($context['service']['service_type'] ?? null) !== 'website_hosting'
            || ($context['service']['status'] ?? null) !== 'active'
            || isset($context['service']['parent_hold_service_id'])) {
            throw new DomainException('Website unavailable.');
        }
        $page = self::editorDesign($context, $key, $selection, $style);
        $website = $context['website'];

        return $this->renderPageHtml(
            $this->renderSiteName($website, $context['service']), $website, $page, $page['content'], [], true,
            designStyle: $style ?? ''
        );
    }

    /**
     * Prepare an unsaved copy of a draft on this same website. Publishing and access
     * policy never carry over; the editor must explicitly save the new page.
     *
     * @return array<string, mixed>
     */
    public function copyPageDraftForCustomerService(int $customerId, int $serviceId, int $sourcePageId, ?int $expectedRevision = null): array
    {
        // The create context already has the authorized directory. Avoid
        // loading a second website, revision history and paid offer editor.
        $context = $this->createPageDraftForCustomerService($customerId, $serviceId);
        /** @var mixed $website */
        $website = $context['website'] ?? null;
        /** @var mixed $draft */
        $draft = $context['page'] ?? null;
        if (!is_array($website) || !is_array($website['pages'] ?? null) || !is_array($draft)) {
            throw new RuntimeException('The new Builder page draft could not be prepared.');
        }
        $websiteId = self::previewReferenceId($website['id'] ?? null);
        $existingSlugs = [];
        $revision = null;
        foreach ($website['pages'] as $page) {
            if (!is_array($page) || !is_string($page['slug'] ?? null)) {
                throw new RuntimeException('The saved Builder page addresses could not be verified.');
            }
            if (self::previewReferenceId($page['id'] ?? null) === $sourcePageId) {
                $revision = self::previewReferenceId($page['current_revision_id'] ?? null);
            }
            $existingSlugs[] = $page['slug'];
        }
        if ($websiteId === null || $revision === null) {
            throw new RuntimeException('Choose an available saved page on this website.');
        }
        // Read the actual saved revision, never the editor’s blank fallback.
        $sourcePage = $this->fetchPage($websiteId, $sourcePageId);
        if (($expectedRevision !== null && $revision !== $expectedRevision)
            || self::previewReferenceId($sourcePage['current_revision_id'] ?? null) !== $revision) {
            throw new RuntimeException('This saved page changed. Reopen Pages and check the latest version before copying.');
        }
        if (!is_string($sourcePage['title'] ?? null) || !is_string($sourcePage['slug'] ?? null)
            || !is_string($sourcePage['seo_title'] ?? '') || !is_string($sourcePage['seo_description'] ?? '')) {
            throw new RuntimeException('The saved Builder page could not be verified for copying.');
        }
        $schema = BuilderPageCopy::schema($sourcePage['current_content_json'] ?? null,
            (array) ($website['assets'] ?? []), (string) $this->app->config('url'));
        $settings = BuilderPageCopy::settings($schema, $serviceId);
        $metadata = $this->templateDraft()->draftPageMetadata(
            ['title' => mb_substr('Copy of ' . $sourcePage['title'], 0, 255, 'UTF-8'),
                'slug' => $sourcePage['slug'],
                // A default title follows the new name. Keep custom listings editable.
                'seo_title' => ($sourcePage['seo_title'] ?? '') === $sourcePage['title'] ? '' : ($sourcePage['seo_title'] ?? ''),
                'seo_description' => $sourcePage['seo_description'] ?? ''],
            $existingSlugs,
            true
        );
        $context['page'] = array_merge($draft, $metadata, $settings, ['is_homepage' => 0]);
        $context['editor'] = $this->schemaToEditorFields($schema);
        $context['block_stack'] = BuilderBlockStack::stored($schema);
        $context['copied_page_title'] = $sourcePage['title'];
        $context['copied_page_id'] = $sourcePageId;
        $context['copied_page_revision'] = $revision;

        return $context;
    }

    /**
     * @param array<mixed> $input
     */
    public function createPage(int $customerId, int $serviceId, array $input, ?int $actorUserId): int
    {
        if (isset($input['access_visibility']) && $input['access_visibility'] !== 'everyone') {
            throw new BuilderPageValidationException(['access_visibility' => 'Save the new page before choosing members-only access.']);
        }
        $context = $this->websiteForCustomerService($customerId, $serviceId);
        $websiteId = (int) $context['website']['id'];
        $title = trim((string) ($input['title'] ?? ''));
        $slug = $this->normalizeSlug((string) ($input['slug'] ?? ''));
        $this->app->managedContentPaths()->assertServicePages($serviceId, [['slug' => $slug]]);

        if ($title === '' || $slug === '') {
            throw new BuilderPageValidationException(['title' => 'Enter a page title.']);
        }

        // Keep the legacy starter for internal callers supplying metadata only.
        $schema = ($input['content_mode'] ?? null) === 'blocks' || array_intersect_key($input, $this->blankEditorFields()) !== []
            ? $this->submittedDraftSchema($input, $context['website'])
            : $this->blankSchema($title);
        $schema['hide_from_navigation'] = ($input['hide_from_navigation'] ?? null) === '1';
        $pdo = $this->app->db()->pdo();
        return BuilderDraftTransaction::run($pdo, function () use ($pdo, $websiteId, $customerId, $serviceId, $input, $actorUserId, $title, $slug, $schema): int {
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $this->lockBuilderPages($websiteId, $customerId, $serviceId, $lock);
            $this->assertDraftAddressAvailable($pdo, $websiteId, $slug, $lock);
            $isHomepage = $this->draftHomepage($pdo, $websiteId, $input, $slug, $lock);

            if ($isHomepage === 1) {
                $reset = $pdo->prepare(
                    'UPDATE website_pages SET is_homepage = 0 WHERE website_id = :website_id'
                );
                $reset->execute(['website_id' => $websiteId]);
            }

            return $this->insertDraftPages($pdo, $websiteId, $serviceId, $actorUserId, [
                compact('title', 'slug', 'schema', 'input', 'isHomepage'),
            ])[0];
        });
    }

    /**
     * Only the chosen page metadata crosses the browser boundary. Rebuild the
     * reviewed drafts from the locked design before inserting the first page.
     *
     * @param array<string,string> $fields
     * @return non-empty-list<int>
     */
    public function addStarterPages(int $customer, int $service, int $actor, int $template, array $fields, string $version): array
    {
        $pdo = $this->app->db()->pdo();
        return BuilderDraftTransaction::run($pdo, function () use ($pdo, $customer, $service, $actor, $template, $fields, $version): array {
            $plan = (new BuilderStarterPages($this->app))->plan($customer, $service, $actor, $template, $fields, true);
            $drafts = $plan['drafts'];
            if ($drafts === [] || $plan['errors'] !== [] || !hash_equals($plan['version'], $version)) {
                throw new BuilderPageValidationException(['selection' => 'The design, your choices or your site changed. Check the current pages and review again.'], true);
            }

            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            foreach ($drafts as $draft) {
                $this->assertDraftAddressAvailable($pdo, $plan['websiteId'], $draft['slug'], $lock);
            }
            return $this->insertDraftPages($pdo, $plan['websiteId'], $service, $actor, $drafts);
        });
    }

    /**
     * The caller holds the website and page locks inside BuilderDraftTransaction.
     *
     * @param non-empty-list<array{title:string,slug:string,schema:array<mixed>,input:array<mixed>,isHomepage:int}> $drafts
     * @return non-empty-list<int>
     */
    private function insertDraftPages(PDO $pdo, int $websiteId, int $serviceId, ?int $actorUserId, array $drafts): array
    {
        $ids = [];
        foreach ($drafts as $draft) {
            ['title' => $title, 'slug' => $slug, 'input' => $input, 'schema' => $schema, 'isHomepage' => $isHomepage] = $draft;
            $insertPage = $pdo->prepare(
                'INSERT INTO website_pages
                    (website_id, title, slug, seo_title, seo_description, is_homepage, is_published, created_at, updated_at)
                 VALUES
                    (:website_id, :title, :slug, :seo_title, :seo_description, :is_homepage, 0, NOW(), NOW())'
            );
            $insertPage->execute([
                'website_id' => $websiteId,
                'title' => $title,
                'slug' => $slug,
                'seo_title' => self::draftSearchTitle($input, $title),
                'seo_description' => trim((string) ($input['seo_description'] ?? '')) ?: null,
                'is_homepage' => $isHomepage,
            ]);

            $pageId = (int) $pdo->lastInsertId();

            if (($input['exclude_from_search'] ?? null) === '1') {
                $schema['exclude_from_search'] = true;
            }
            $schema = BuilderShareCard::apply($schema, $input, $serviceId);
            $revisionId = $this->insertRevision($pageId, 1, $schema);

            $updatePage = $pdo->prepare(
                'UPDATE website_pages
                 SET current_revision_id = :current_revision_id, updated_at = NOW()
                 WHERE id = :id'
            );
            $updatePage->execute([
                'current_revision_id' => $revisionId,
                'id' => $pageId,
            ]);

            $event = $pdo->prepare(
                'INSERT INTO service_events (service_id, event_type, message, created_at)
                 VALUES (:service_id, :event_type, :message, NOW())'
            );
            $event->execute([
                'service_id' => $serviceId,
                'event_type' => 'page_created',
                'message' => 'Builder page created: ' . $title,
            ]);

            $this->app->audit()->log($actorUserId, 'builder.page_created', 'website_page', $pageId, [
                'service_id' => $serviceId,
                'slug' => $slug,
            ]);

            $ids[] = $pageId;
        }
        return $ids;
    }

    /**
     * @param array<mixed> $input
     */
    private static function draftSearchTitle(array $input, string $title): string
    {
        // The current editor explicitly offers inheritance when a site title
        // is configured. Keep the old fallback for other forms and callers.
        $override = trim((string) ($input['seo_title'] ?? $title));
        if (($input['seo_title_default'] ?? null) === 'site' && $override === '') {
            return '';
        }
        return $override ?: $title;
    }

    /**
     * @param array<mixed> $input
     * @return array{service_id:string,page_id:string,previous_revision:string,revision:string,metadata:array{title:string,slug:string,seo_title:string,seo_description:string,share_card?:string,inherits_site_title?:true}}
     */
    public function saveDraft(int $customerId, int $serviceId, int $pageId, array $input, ?int $actorUserId): array
    {
        $context = $this->websiteForCustomerService($customerId, $serviceId);
        $websiteId = (int) $context['website']['id'];
        $page = $this->fetchPage($websiteId, $pageId);

        if (!$page) {
            throw new RuntimeException('Page not found.');
        }

        $title = trim((string) ($input['title'] ?? ''));
        $slug = $this->normalizeSlug((string) ($input['slug'] ?? ''));
        $this->app->managedContentPaths()->assertServicePages($serviceId, [['slug' => $page['slug']], ['slug' => $slug]]);

        if ($title === '' || $slug === '') {
            throw new BuilderPageValidationException(['title' => 'Enter a page title.']);
        }

        $pdo = $this->app->db()->pdo();
        $currentSchema = json_decode((string) $page['current_content_json'], true);
        if (!isset($input['form_layout'], $input['form_phone'])) {
            $currentForm = is_array($currentSchema) ? $this->sectionByType($currentSchema, 'form') : [];
            $input += [
                'form_layout' => $currentForm['layout'] ?? 'split',
                'form_phone' => FormService::collectsPhone($currentForm) ? 'optional' : 'hidden',
            ];
        }
        $schema = $this->submittedDraftSchema($input, $context['website'], is_array($currentSchema) ? $currentSchema : []);
        return BuilderDraftTransaction::run($pdo, function () use ($pdo, $page, $input, $actorUserId, $customerId, $websiteId, $serviceId, $pageId, $schema, $title, $slug): array {
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $startingPolicy = BuilderPageAccess::policy(json_decode((string) $page['current_content_json'], true));
            $verifyAccessActor = static function () use ($pdo, $actorUserId, $customerId, $lock): void {
                try {
                    PaidAccessActor::requireCurrent($pdo, (int) $actorUserId, $customerId, $lock);
                } catch (DomainException) {
                    throw new BuilderPageValidationException(['access_visibility' => 'Your website permissions changed. Open the page again.']);
                }
            };
            $actorChecked = ($input['access_visibility'] ?? null) === 'members' || $startingPolicy !== null;
            if ($actorChecked) {
                $verifyAccessActor();
            }
            $this->lockBuilderPages($websiteId, $customerId, $serviceId, $lock, $pageId);
            $current = $this->fetchPage($websiteId, $pageId);
            if ($current === null || (isset($input['access_revision']) && (string) $input['access_revision'] !== (string) ($current['current_revision_id'] ?? 0))) {
                throw new BuilderPageValidationException(['access_visibility' => 'This draft changed. Open the saved page in a new tab and compare your changes.'], true);
            }
            $this->assertDraftAddressAvailable($pdo, $websiteId, $slug, $lock, $pageId);
            $prior = BuilderPageAccess::policy(json_decode((string) $current['current_content_json'], true));
            if ($prior !== null && !$actorChecked) {
                // A legacy form must also recheck authority if another save restricted the page meanwhile.
                $verifyAccessActor();
            }
            if (!isset($input['access_revision']) && (($input['access_visibility'] ?? null) === 'members'
                || ($prior !== null && isset($input['access_visibility'])))) {
                throw new BuilderPageValidationException(['access_visibility' => 'Open the saved page again before changing access.']);
            }
            $gate = (new BuilderPageAccess($this->app))->save($input, $prior, $websiteId, $pageId,
                $current['published_revision_id'] !== null || (bool) $current['is_published'], $lock);
            if ($gate !== null) {
                $blocks = BuilderBlockStack::stored($schema);
                if ($blocks !== null ? BuilderBlockStack::hasPublicOnlyContent($blocks)
                    : (!empty($input['hero_image_url']) || !empty($input['gallery_images']) || !empty($input['form_enabled']) || !empty($input['button_url']))) {
                    throw new BuilderPageValidationException(['access_visibility' => 'Remove images, linked buttons and forms before saving a members-only draft. Remove any links in body text too.']);
                }
                $schema['page_access'] = $gate;
            }
            $schema['hide_from_navigation'] = isset($input['hide_from_navigation'])
                ? $input['hide_from_navigation'] === '1'
                : BuilderPageNavigation::hidden($current['current_content_json']);
            $revisionNumber = ((int) $current['latest_revision_number']) + 1;
            $isHomepage = $this->draftHomepage($pdo, $websiteId, $input, $slug, $lock, $current);

            if ($isHomepage === 1) {
                $reset = $pdo->prepare(
                    'UPDATE website_pages SET is_homepage = 0 WHERE website_id = :website_id'
                );
                $reset->execute(['website_id' => $websiteId]);
            }

            $excludeFromSearch = isset($input['exclude_from_search'])
                ? $input['exclude_from_search'] === '1'
                : BuilderPageSearchVisibility::excluded($current['current_content_json']);
            if ($excludeFromSearch) {
                $schema['exclude_from_search'] = true;
            }
            $schema = BuilderShareCard::apply($schema, $input, $serviceId, $current['current_content_json']);
            $revisionId = $this->insertRevision($pageId, $revisionNumber, $schema);
            $metadata = ['title' => $title, 'slug' => $slug,
                'seo_title' => self::draftSearchTitle($input, $title),
                'seo_description' => trim((string) ($input['seo_description'] ?? ''))];

            $updatePage = $pdo->prepare(
                'UPDATE website_pages
                 SET title = :title,
                     slug = :slug,
                     seo_title = :seo_title,
                     seo_description = :seo_description,
                     is_homepage = :is_homepage,
                     current_revision_id = :current_revision_id,
                     updated_at = NOW()
                 WHERE id = :id'
            );
            $updatePage->execute([
                'title' => $metadata['title'],
                'slug' => $metadata['slug'],
                'seo_title' => $metadata['seo_title'],
                'seo_description' => $metadata['seo_description'] !== '' ? $metadata['seo_description'] : null,
                'is_homepage' => $isHomepage,
                'current_revision_id' => $revisionId,
                'id' => $pageId,
            ]);

            $event = $pdo->prepare(
                'INSERT INTO service_events (service_id, event_type, message, created_at)
                 VALUES (:service_id, :event_type, :message, NOW())'
            );
            $event->execute([
                'service_id' => $serviceId,
                'event_type' => 'page_saved',
                'message' => 'Draft saved for page: ' . $title,
            ]);

            $this->app->audit()->log($actorUserId, 'builder.page_saved', 'website_page', $pageId, [
                'service_id' => $serviceId,
                'revision_id' => $revisionId,
            ]);
            if ($metadata['seo_title'] === '') {
                $metadata['inherits_site_title'] = true;
            }
            // Keep the form in sync when a removed photo falls back to text or the page becomes private.
            if (isset($input['share_card']) && $input['share_card'] !== ($schema['share_card'] ?? '')) {
                $metadata['share_card'] = BuilderShareCard::setting($schema);
            }
            // Capture this write while its page lock is held. Never acknowledge
            // a revision fetched after commit, which may belong to another save.
            return ['service_id' => (string) $serviceId, 'page_id' => (string) $pageId,
                'previous_revision' => (string) ($current['current_revision_id'] ?? 0),
                'revision' => (string) $revisionId, 'metadata' => $metadata];
        });
    }

    /**
     * Recover visual content into a new immutable draft without changing the page's
     * identity, access state, publication, or any other revision metadata.
     *
     * @psalm-api Called by the authenticated Builder revision-restore form.
     */
    public function restoreDraftDesign(int $customerId, int $serviceId, int $pageId, int $sourceRevision, int $expectedCurrent, int $actorUserId): void
    {
        if ($pageId < 1 || $sourceRevision < 1 || $expectedCurrent < 1 || $actorUserId < 1
            || $sourceRevision === $expectedCurrent) {
            throw new BuilderPageValidationException(['revision' => 'Choose an earlier saved page revision.']);
        }
        $context = $this->websiteForCustomerService($customerId, $serviceId);
        if (!isset($context['website']) || !is_array($context['website'])) {
            throw new RuntimeException('The website editor is unavailable.');
        }
        $websiteId = filter_var($context['website']['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!is_int($websiteId)) {
            throw new RuntimeException('The website editor is unavailable.');
        }
        $pdo = $this->app->db()->pdo();
        BuilderDraftTransaction::run($pdo, function () use ($pdo, $websiteId, $customerId, $serviceId, $pageId, $sourceRevision, $expectedCurrent, $actorUserId): void {
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $this->lockBuilderPages($websiteId, $customerId, $serviceId, $lock, $pageId);
            $page = $this->fetchPage($websiteId, $pageId);
            if ($page === null || (int) ($page['current_revision_id'] ?? 0) !== $expectedCurrent) {
                throw new BuilderPageValidationException(['revision' => 'The saved draft changed or is unavailable. Reopen its history before restoring.'], true);
            }

            $query = $pdo->prepare('SELECT content_json FROM website_page_revisions WHERE id = :revision AND page_id = :page' . $lock);
            $query->execute(['revision' => $sourceRevision, 'page' => $pageId]);
            $old = BuilderPageHistory::schema($query->fetchColumn());
            $current = BuilderPageHistory::schema($page['current_content_json'] ?? null);
            $restored = array_replace($current, ['version' => $old['version'], 'theme' => $old['theme'], 'sections' => $old['sections']]);

            // Restore the design only. Keep the current preference if the photo is still present.
            $restored = BuilderShareCard::apply($restored, [], $serviceId, $current);
            $id = $this->insertRevision($pageId, (int) $page['latest_revision_number'] + 1, $restored);
            $update = $pdo->prepare('UPDATE website_pages SET current_revision_id = :revision, updated_at = NOW()
                WHERE id = :page AND website_id = :website AND current_revision_id = :expected');
            $update->execute(['revision' => $id, 'page' => $pageId, 'website' => $websiteId, 'expected' => $expectedCurrent]);
            if ($update->rowCount() !== 1) {
                throw new BuilderPageValidationException(['revision' => 'The saved draft changed. Reopen its history before restoring.'], true);
            }
            $event = $pdo->prepare("INSERT INTO service_events (service_id, event_type, message, created_at)
                VALUES (:service, 'page_draft_restored', 'An earlier page design was restored as a new draft.', NOW())");
            $event->execute(['service' => $serviceId]);
            $this->app->audit()->log($actorUserId, 'builder.page_draft_restored', 'website_page', $pageId,
                ['service_id' => $serviceId, 'source_revision_id' => $sourceRevision, 'previous_revision_id' => $expectedCurrent, 'revision_id' => $id]);
        });
    }

    public function publishWebsite(int $customerId, int $serviceId, ?int $actorUserId): void
    {
        $context = $this->websiteForCustomerService($customerId, $serviceId);
        if (isset(((array) $this->app->config('builder.release_bindings', []))[$serviceId])) {
            throw new RuntimeException('This website uses checked releases. Open Redirects and publish review; legacy publication cannot bypass its checks.');
        }
        if (!is_array($context['website'] ?? null) || !is_array($context['service'] ?? null)) {
            throw new RuntimeException('The website editor is unavailable.');
        }
        $website = $context['website'];
        $service = $context['service'];
        $websiteId = PlatformSuperAdmin::id($website['id'] ?? null);
        if ($websiteId === null) {
            throw new RuntimeException('The saved website output is unavailable.');
        }
        if ($this->selectedGoogleFonts($website) !== null) {
            throw new RuntimeException('Google Fonts require checked publication. Restore the checked release binding or choose device fonts.');
        }
        $pdo = $this->app->db()->pdo();
        $pdo->beginTransaction();

        try {
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $this->lockBuilderPages($websiteId, $customerId, $serviceId, $lock);
            self::assertLegacyOutputAllowed($this->app, $serviceId);
            $pages = $this->listPages($websiteId);
            $this->app->managedContentPaths()->assertServicePages($serviceId, $pages);
            if ($pages === []) {
                throw new RuntimeException('Create at least one page before publishing.');
            }
            $export = [];
            foreach (array_map(self::legacyPublicationPage(...), $pages) as $page) {
                if ($page === null) {
                    continue;
                }
                $page['published_content'] = BuilderPageAccess::publicSchema($page['current_content_json']) ?: $this->blankSchema($page['title']);
                /** @var mixed $section */
                foreach ((array) ($page['published_content']['sections'] ?? []) as $section) {
                    if (!is_array($section)) { continue; }
                    if (BuilderPrivateProjectMedia::placements($section) !== []) {
                        throw new RuntimeException('Private project pictures require checked publication. Restore the checked release binding.');
                    }
                }
                $export[] = $page;
            }
            $publishBlockingIssues = $this->collectPublishBlockingIssues($pages);
            if ($publishBlockingIssues !== []) {
                throw new RuntimeException('Publish blocked by responsive quality guardrails. ' . implode(' ', $publishBlockingIssues));
            }

            // Preserve private-media and quality refusals before requiring a legacy output path.
            if ($export !== [] && (!is_string($website['site_path'] ?? null) || trim($website['site_path']) === '')) {
                throw new RuntimeException('The saved website output is unavailable.');
            }

            foreach ($export as $page) {
                $update = $pdo->prepare(
                    'UPDATE website_pages
                     SET published_revision_id = :revision,
                         is_published = 1,
                         updated_at = NOW()
                     WHERE id = :id AND website_id = :website_id'
                );
                $update->execute(['id' => $page['id'], 'website_id' => $websiteId, 'revision' => $page['current_revision_id']]);
            }

            $websiteUpdate = $pdo->prepare(
                'UPDATE websites
                 SET publish_status = :publish_status, published_at = NOW(), updated_at = NOW()
                 WHERE id = :id'
            );
            $websiteUpdate->execute([
                'publish_status' => 'published',
                'id' => $websiteId,
            ]);

            $event = $pdo->prepare(
                'INSERT INTO service_events (service_id, event_type, message, created_at)
                 VALUES (:service_id, :event_type, :message, NOW())'
            );
            $event->execute([
                'service_id' => $serviceId,
                'event_type' => 'website_published',
                'message' => 'Website content published.',
            ]);

            $this->app->audit()->log($actorUserId, 'builder.website_published', 'website', $websiteId, [
                'service_id' => $serviceId,
            ]);

            $pdo->commit();
        } catch (\Throwable $throwable) {
            $pdo->rollBack();
            throw $throwable;
        }

        $this->renderPublishedSite($service, $website, $export);
    }

    /**
     * @return array{id:int, current_revision_id:int, title:string, slug:string, current_content_json:string, ...}|null
     */
    private static function legacyPublicationPage(mixed $row): ?array
    {
        if (!is_array($row)) {
            throw new RuntimeException('A saved Builder page could not be verified.');
        }
        if (in_array($row['current_revision_id'] ?? null, [null, 0, '0'], true)) {
            return null;
        }
        $page = PlatformSuperAdmin::id($row['id'] ?? null);
        $revision = PlatformSuperAdmin::id($row['current_revision_id']);
        if ($page === null || $revision === null || !is_string($row['title'] ?? null)
            || !is_string($row['slug'] ?? null) || BuilderLinkReview::pagePath($row['slug']) === null
            || !is_string($row['current_content_json'] ?? null)) {
            throw new RuntimeException('A saved Builder page or revision could not be verified.');
        }
        return ['id' => $page, 'current_revision_id' => $revision, 'title' => $row['title'],
            'slug' => $row['slug'], 'current_content_json' => $row['current_content_json']] + $row;
    }

    private function lockBuilderPages(int $website, int $customer, int $service, string $lock, ?int $page = null): void
    {
        $site = $this->app->db()->prepare("SELECT w.id FROM websites w INNER JOIN services s ON s.id = w.service_id
            INNER JOIN plans p ON p.id = s.plan_id WHERE w.id = :website AND s.id = :service AND s.customer_id = :customer
            AND s.service_type = 'website_hosting' AND p.builder_enabled <> 0 AND w.builder_enrolled = 1" . $lock);
        $site->execute(['website' => $website, 'service' => $service, 'customer' => $customer]);
        if ($site->fetchColumn() === false) {
            throw new RuntimeException('The website editor is unavailable.');
        }
        $bound = $page === null ? [] : ['page' => $page];
        $rows = $this->app->db()->prepare('SELECT id FROM website_pages WHERE website_id = :website'
            . ($page === null ? '' : ' AND id = :page') . ' ORDER BY id' . $lock);
        $rows->execute(['website' => $website] + $bound);
        $rows->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * Called with the website lock held. Only the confirmed two-page switch
     * may move an established homepage. Keep legacy incomplete sites editable.
     * @param array<mixed> $input
     * @param array<mixed>|null $current
     */
    private function draftHomepage(PDO $pdo, int $website, array $input, string $slug, string $lock, ?array $current = null): int
    {
        $message = 'Use “Change the saved homepage” in Builder to move the homepage and its address together.';
        // Versioned editor saves cannot demote the root. The unversioned
        // internal API still supports moving it in two deliberate steps.
        if (($current['slug'] ?? null) === '/' && !empty($current['is_homepage'])
            && (isset($input['access_revision']) || !empty($input['is_homepage']))) {
            if ($slug !== '/') {
                throw new BuilderPageValidationException(['slug' => $message]);
            }
            // The locked native checkbox is not posted.
            return 1;
        }
        if (empty($input['is_homepage'])) {
            return 0;
        }
        $statement = $pdo->prepare("SELECT id FROM website_pages WHERE website_id = ? AND slug = '/' AND is_homepage = 1 LIMIT 1" . $lock);
        $statement->execute([$website]);
        if ($statement->fetchColumn() !== false) {
            throw new BuilderPageValidationException(['is_homepage' => $message]);
        }
        return 1;
    }

    private function assertDraftAddressAvailable(PDO $pdo, int $website, string $slug, string $lock, ?int $page = null): void
    {
        // The caller holds the website lock. A locking read observes a previous
        // request's committed address even under repeatable read.
        $statement = $pdo->prepare('SELECT id FROM website_pages WHERE website_id = :website AND slug = :slug'
            . ($page === null ? '' : ' AND id <> :page') . ' LIMIT 1' . $lock);
        $parameters = ['website' => $website, 'slug' => $slug];
        if ($page !== null) {
            $parameters['page'] = $page;
        }
        $statement->execute($parameters);
        if ($statement->fetchColumn() !== false) {
            throw new BuilderPageValidationException(['slug' => 'Another page already uses that slug.']);
        }
    }

    /**
     * @param array<mixed> $input
     * @param (callable(): void)|null $authorize
     * @return array{identity:string,version:string,values:array<string,string>}
     */
    public function updateWebsiteSettings(int $customerId, int $serviceId, array $input, ?int $actorUserId, ?string $version = null, ?callable $authorize = null): array
    {
        $context = $this->websiteForCustomerService($customerId, $serviceId);
        $website = $context['website'];
        $name = trim((string) ($input['website_name'] ?? ''));

        if ($name === '') {
            throw new RuntimeException('Website name is required.');
        }

        return BuilderSettingsTransaction::run($this->app->db()->pdo(), function () use ($website, $name, $input, $customerId, $serviceId, $actorUserId, $version, $authorize): array {
            $pdo = $this->app->db()->pdo();
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $query = $pdo->prepare("SELECT w.id, w.name, w.theme_json FROM websites w JOIN services s ON s.id=w.service_id
                JOIN plans p ON p.id=s.plan_id WHERE w.id=:website AND s.id=:service AND s.customer_id=:customer
                AND s.service_type='website_hosting' AND p.builder_enabled<>0 AND w.builder_enrolled=1" . $lock);
            $query->execute(['website'=>$website['id'], 'service'=>$serviceId, 'customer'=>$customerId]);
            $current = $query->fetch(PDO::FETCH_ASSOC);
            if (!is_array($current)) throw new BuilderSettingsAccessChanged('Website settings access changed. Reopen this website.');
            if ($authorize !== null) $authorize();
            $before = BuilderSettingsSnapshot::forWebsite($current, $serviceId);
            $beforeTheme = $this->siteSettings()->hydrateStored($current['theme_json']);
            $theme = $this->siteSettings()->fromInput($input, $beforeTheme, $this->installedGoogleChoices(array_replace($website, ['theme' => $beforeTheme]), $input));
            $themeJson = json_encode($theme, JSON_THROW_ON_ERROR);
            $after = BuilderSettingsSnapshot::forWebsite(['id'=>$current['id'], 'name'=>$name, 'theme_json'=>$themeJson], $serviceId);
            if ($version !== null) {
                if (preg_match('/\A[a-f0-9]{64}\z/D', $version) !== 1) throw new RuntimeException('Reload the website settings form.');
                if ($before['values'] === $after['values'] && $beforeTheme === $theme && $current['name'] === $name) return $before;
                if (!hash_equals($before['version'], $version)) throw new BuilderSettingsConflict($before);
            }
            $statement = $this->app->db()->pdo()->prepare(
                'UPDATE websites
                 SET name = :name, theme_json = :theme_json, updated_at = NOW()
                 WHERE id = :id'
            );
            $statement->execute([
                'name' => $name,
                'theme_json' => $themeJson,
                'id' => $website['id'],
            ]);

            $event = $this->app->db()->pdo()->prepare(
                'INSERT INTO service_events (service_id, event_type, message, created_at)
                 VALUES (:service_id, :event_type, :message, NOW())'
            );
            $event->execute([
                'service_id' => $serviceId,
                'event_type' => 'website_settings_updated',
                'message' => 'Website settings updated.',
            ]);

            $this->app->audit()->log($actorUserId, 'builder.website_settings_updated', 'website', (int) $website['id'], [
                'service_id' => $serviceId,
            ]);
            return $after;
        });
    }

    /**
     * @param array<mixed> $file
     */
    public function uploadAsset(int $customerId, int $serviceId, array $file, string $altText, ?int $actorUserId): int
    {
        // Keep the existing API; HTTP uploads and the shared workspace use one validator.
        $this->websiteForCustomerService($customerId, $serviceId);
        if ($actorUserId === null) {
            throw new DomainException('Sign in as this website’s customer before uploading an image.');
        }
        return (new WebsiteMedia($this->app))->upload($customerId, $serviceId, $actorUserId, $file, $altText)['id'];
    }

    public function applyTemplate(int $customerId, int $serviceId, int $templateId, ?int $actorUserId, ?string $reviewedVersion = null): void
    {
        $context = $this->websiteForCustomerService($customerId, $serviceId);
        if (!is_array($context['website'] ?? null)) {
            throw new RuntimeException('Saved website is not available for template replacement.');
        }
        $siteId = PlatformSuperAdmin::id($context['website']['id'] ?? null);
        if ($siteId === null) {
            throw new RuntimeException('Saved website is not available for template replacement.');
        }
        $template = self::templateReplacementRecords($this->app->templates()->templateWithPages($templateId, forReplacement: true));
        $this->app->managedContentPaths()->assertServiceReplacement($serviceId, $template['pages']);

        $reviewedVersion ??= BuilderReplacementReview::version($context['website']);
        $pdo = $this->app->db()->pdo();
        BuilderDraftTransaction::run($pdo, function () use ($pdo, $siteId, $customerId, $serviceId, $reviewedVersion, $template, $templateId, $actorUserId): void {
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $this->lockBuilderPages($siteId, $customerId, $serviceId, $lock);
            $site = $pdo->prepare('SELECT id, service_id, name, theme_json FROM websites WHERE id = ?' . $lock);
            $site->execute([$siteId]);
            $website = $site->fetch(PDO::FETCH_ASSOC);
            if (!is_array($website)) {
                throw new RuntimeException('The website editor is unavailable.');
            }
            $pages = $pdo->prepare('SELECT id, title, slug, is_homepage, current_revision_id, published_revision_id, is_published, updated_at
                FROM website_pages WHERE website_id = ? ORDER BY id' . $lock);
            $pages->execute([$siteId]);
            $website['pages'] = $pages->fetchAll(PDO::FETCH_ASSOC);
            if (!hash_equals(BuilderReplacementReview::version($website), $reviewedVersion)) {
                throw new RuntimeException('Your pages or site settings changed. Review the latest version before replacing them. Nothing was replaced.');
            }

            if (BuilderReplacementReview::hasPublicationHistory($website)) {
                throw new RuntimeException('These pages have a publishing history. Add pages from the design instead. Nothing was replaced.');
            }

            $deletePages = $pdo->prepare(
                'DELETE FROM website_pages WHERE website_id = :website_id'
            );
            $deletePages->execute(['website_id' => $siteId]);

            $updateWebsite = $pdo->prepare(
                'UPDATE websites
                 SET theme_json = :theme_json, updated_at = NOW()
                 WHERE id = :id'
            );
            $updateWebsite->execute([
                'theme_json' => json_encode(array_merge($this->defaultTheme(), $template['theme']), JSON_THROW_ON_ERROR),
                'id' => $siteId,
            ]);

            $insertPage = $pdo->prepare(
                'INSERT INTO website_pages
                    (website_id, title, slug, seo_title, seo_description, is_homepage, is_published, created_at, updated_at)
                 VALUES
                    (:website_id, :title, :slug, :seo_title, :seo_description, :is_homepage, 0, NOW(), NOW())'
            );
            $updatePage = $pdo->prepare(
                'UPDATE website_pages
                 SET current_revision_id = :current_revision_id, updated_at = NOW()
                 WHERE id = :id'
            );

            foreach ($template['pages'] as $page) {
                $insertPage->execute([
                    'website_id' => $siteId,
                    'title' => $page['title'],
                    'slug' => $page['slug'],
                    'seo_title' => $page['seo_title'],
                    'seo_description' => $page['seo_description'],
                    'is_homepage' => $page['is_homepage'],
                ]);

                $pageId = (int) $pdo->lastInsertId();
                $revisionId = $this->insertRevision($pageId, 1, $page['content']);
                $updatePage->execute([
                    'current_revision_id' => $revisionId,
                    'id' => $pageId,
                ]);
            }

            $event = $pdo->prepare(
                'INSERT INTO service_events (service_id, event_type, message, created_at)
                 VALUES (:service_id, :event_type, :message, NOW())'
            );
            $event->execute([
                'service_id' => $serviceId,
                'event_type' => 'template_applied',
                'message' => 'Template applied: ' . $template['name'],
            ]);

            $this->app->audit()->log($actorUserId, 'builder.template_applied', 'template', $templateId, [
                'service_id' => $serviceId,
                'website_id' => $siteId,
            ]);
        });
    }

    /**
     * @param array<mixed>|null $template
     * @return array{name:string,theme:array<mixed>,pages:list<array{title:string,slug:string,seo_title:string,seo_description:?string,is_homepage:int,content:array<mixed>}>}
     */
    private static function templateReplacementRecords(?array $template): array
    {
        if ($template === null || !(int) ($template['is_active'] ?? 0)) {
            throw new RuntimeException('Template not found.');
        }
        if (!is_string($template['name'] ?? null) || !is_array($template['theme'] ?? null) || !is_array($template['pages'] ?? null)) {
            throw new RuntimeException('Saved template records cannot be used for replacement.');
        }
        $pages = [];
        foreach ($template['pages'] as $page) {
            if (!is_array($page) || !is_string($page['title'] ?? null) || !is_string($page['slug'] ?? null)
                || !is_array($page['content'] ?? null) || !in_array($page['is_homepage'] ?? null, [0, 1, '0', '1'], true)) {
                throw new RuntimeException('A saved template page cannot be used for replacement.');
            }
            $pages[] = [
                'title' => $page['title'], 'slug' => $page['slug'],
                'seo_title' => is_string($page['seo_title'] ?? null) ? $page['seo_title'] : $page['title'],
                'seo_description' => is_string($page['seo_description'] ?? null) ? $page['seo_description'] : null,
                'is_homepage' => (int) $page['is_homepage'], 'content' => $page['content'],
            ];
        }
        return ['name' => $template['name'], 'theme' => $template['theme'], 'pages' => $pages];
    }

    public function unpublishWebsite(int $customerId, int $serviceId, ?int $actorUserId): void
    {
        $context = $this->websiteForCustomerService($customerId, $serviceId);
        if (isset(((array) $this->app->config('builder.release_bindings', []))[$serviceId])) {
            throw new RuntimeException('This website uses checked releases. Withdraw its selected release in Redirects and publish review.');
        }
        if (!is_array($context['website'] ?? null) || !is_string($context['website']['site_path'] ?? null)) {
            throw new RuntimeException('Builder site directory is unavailable.');
        }
        if (!is_array($context['service'] ?? null) || !is_string($context['service']['customer_name'] ?? null)) {
            throw new RuntimeException('Builder site owner is unavailable.');
        }
        $website = $context['website'];

        $pdo = $this->app->db()->pdo();
        $pdo->beginTransaction();

        try {
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $this->lockBuilderPages((int) $website['id'], $customerId, $serviceId, $lock);
            self::assertLegacyOutputAllowed($this->app, $serviceId);
            $updatePages = $pdo->prepare(
                'UPDATE website_pages
                 SET is_published = 0, updated_at = NOW()
                 WHERE website_id = :website_id'
            );
            $updatePages->execute(['website_id' => $website['id']]);

            $updateWebsite = $pdo->prepare(
                'UPDATE websites
                 SET publish_status = :publish_status, updated_at = NOW()
                 WHERE id = :id'
            );
            $updateWebsite->execute([
                'publish_status' => 'draft',
                'id' => $website['id'],
            ]);

            $event = $pdo->prepare(
                'INSERT INTO service_events (service_id, event_type, message, created_at)
                 VALUES (:service_id, :event_type, :message, NOW())'
            );
            $event->execute([
                'service_id' => $serviceId,
                'event_type' => 'website_unpublished',
                'message' => 'Website unpublished.',
            ]);

            $this->app->audit()->log($actorUserId, 'builder.website_unpublished', 'website', (int) $website['id'], [
                'service_id' => $serviceId,
            ]);

            $sitePath = rtrim($website['site_path'], '/\\');
            BuilderPublishedPageFile::writeForSlug(
                $sitePath, '/', $this->renderUnpublishedPlaceholder($context['service']['customer_name'])
            );

            $pdo->commit();
        } catch (\Throwable $throwable) {
            $pdo->rollBack();
            throw $throwable;
        }
    }

    public function previewHtml(int $customerId, int $serviceId, int $pageId, string $accessPreview = 'visitor', bool $allowAccessSimulation = false): string
    {
        return $this->previewDocument($customerId, $serviceId, $pageId, $accessPreview, $allowAccessSimulation)['index.html'];
    }

    /**
     * @psalm-api The authenticated Builder preview route serves HTML and scoped font files.
     * @return array<string,string> Empty only when the requested review revision is no longer current.
     */
    public function previewDocument(int $customerId, int $serviceId, int $pageId, string $accessPreview, bool $allowAccessSimulation, ?int $reviewedRevision = null, bool $includeEditPositions = false): array
    {
        $context = $this->pageForCustomerService($customerId, $serviceId, $pageId);
        /** @var mixed $page */
        $page = $context['page'] ?? null;
        /** @var mixed $website */
        $website = $context['website'] ?? null;
        /** @var mixed $service */
        $service = $context['service'] ?? null;
        if ($reviewedRevision !== null
            && (!is_array($page) || $reviewedRevision !== self::previewReferenceId($page['current_revision_id'] ?? null))) {
            return [];
        }
        if (!is_array($page) || !is_array($website) || !is_array($service) || !is_array($page['current_content'] ?? null)
            || ($websiteId = self::previewReferenceId($website['id'] ?? null)) === null) {
            throw new RuntimeException('The Builder preview context could not be verified.');
        }
        $website['support_component'] = $this->supportWidgetSnapshot($customerId, $serviceId, $websiteId);
        $schema = $page['current_content'];
        $gate = BuilderPageAccess::policy($schema);
        $state = '';
        $navPages = [];
        if ($gate === null) {
            /** @var mixed $navPage */
            foreach ($this->listPages($websiteId) as $navPage) {
                if (!is_array($navPage)) {
                    throw new RuntimeException('Builder preview navigation could not be verified.');
                }
                /** @var mixed $navContent */
                $navContent = $navPage['current_content_json'] ?? null;
                if ($navContent !== null && !is_string($navContent)) {
                    throw new RuntimeException('A Builder preview navigation revision could not be verified.');
                }
                if (BuilderPageAccess::policy($navContent === null ? null : json_decode($navContent, true)) === null) {
                    $navPages[] = $navPage;
                }
            }
        } else {
            if (!$allowAccessSimulation) {
                throw new RuntimeException('The members-only preview is unavailable.');
            }
            $state = match ($accessPreview) {
                'pending' => 'Payment pending',
                'active' => 'Active member',
                default => 'Visitor',
            };
            if ($state !== 'Active member') {
                $message = $state === 'Visitor' ? $gate['visitor_copy'] : 'Payment is processing. Access is unavailable while the status is pending.';
                $page = ['title' => 'Members only', 'seo_title' => 'Members only', 'seo_description' => '', 'slug' => '/'];
                $schema = ['theme' => $schema['theme'] ?? [], 'sections' => [['type' => 'hero', 'heading' => 'Members only', 'body' => $message]]];
            }
        }

        $html = $this->renderPageHtml(
            $this->renderSiteName($website, $service),
            $website,
            $page,
            $schema,
            $navPages,
            true,
            $state,
            editPositions: $includeEditPositions && $gate === null && $reviewedRevision !== null
        );
        $files = ['index.html' => $html];
        $selected = $this->selectedGoogleFonts($website);
        if ($selected === null) return $files;
        try {
            // A relative query keeps the same authenticated page URL and access state.
            $mode = match ($state) {
                'Active member' => 'active',
                'Payment pending' => 'pending',
                default => 'visitor',
            };
            $revisionQuery = $reviewedRevision === null ? '' : '&reviewed_revision=' . $reviewedRevision;
            return $selected->apply($files, '?access_preview=' . $mode . $revisionQuery . '&preview_font=');
        } catch (RuntimeException) {
            // Preview can show a fallback but checked publication must fail closed.
            $notice = '<p role="status">A selected font is unavailable. Preview is using device fonts. Choose a different font before publishing.</p>';
            return ['index.html' => str_replace('</body>', $notice . '</body>', $html)];
        }
    }

    private static function previewReferenceId(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (!is_string($value) || preg_match('/\A[1-9][0-9]*\z/D', $value) !== 1) {
            return null;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : $id;
    }


    /**
     * Read an immutable design, without selecting it as the draft or release.
     * @psalm-api Invoked by the private saved-history browser preview.
     */
    public function previewHistoricalDesign(int $customerId, int $serviceId, int $pageId, int $revisionId): string
    {
        $context = $this->pageForCustomerService($customerId, $serviceId, $pageId);
        if (!is_array($context['page'] ?? null) || !is_array($context['website'] ?? null)
            || !is_array($context['service'] ?? null) || ($context['access_policy'] ?? null) !== null) {
            throw new RuntimeException('The saved design is not available.');
        }
        $page = $context['page'];
        $current = filter_var($page['current_revision_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!is_int($current) || $revisionId < 1 || $current === $revisionId) {
            throw new RuntimeException('The saved design is not available.');
        }

        $query = $this->app->db()->prepare("SELECT r.revision_number, r.content_json FROM website_page_revisions r
            JOIN website_pages wp ON wp.id = r.page_id JOIN websites w ON w.id = wp.website_id
            JOIN services s ON s.id = w.service_id JOIN plans p ON p.id = s.plan_id
            WHERE r.id = :revision AND wp.id = :page AND wp.current_revision_id = :expected
            AND s.id = :service AND s.customer_id = :customer AND s.service_type = 'website_hosting'
            AND p.builder_enabled <> 0 AND w.builder_enrolled = 1");
        $query->execute(['revision' => $revisionId, 'page' => $pageId, 'expected' => $current, 'service' => $serviceId, 'customer' => $customerId]);
        $history = self::historicalDesignRow($query->fetch(PDO::FETCH_ASSOC));
        $website = $context['website'];
        $html = $this->renderPageHtml($this->renderSiteName($website, $context['service']), $website, $page, $history['schema'], [], true);
        $return = '/services/' . $serviceId . '/builder/pages/' . $pageId . '#builder-revision-history';
        $banner = '<aside role="note" aria-label="Private saved design" style="padding:1rem;background:#edf5ff;color:#182a43">'
            . '<strong>Private preview of revision ' . $history['number'] . '</strong><p>Uses the current page address and website settings. '
            . 'Remote resources are not loaded. Nothing was restored or published.</p><a href="' . $return . '">Back to revision history</a></aside>';
        $count = 0;
        $visible = preg_replace_callback('~<body\b[^>]*>~i', static fn (array $match): string => $match[0] . $banner, $html, 1, $count);
        if ($visible === null || $count !== 1) {
            throw new RuntimeException('The saved design preview could not be produced.');
        }
        return $visible;
    }

    /** @return array{number:int,schema:array{version:int,theme:array<mixed>,sections:list<array<mixed>>, ...}} */
    private static function historicalDesignRow(mixed $row): array
    {
        if (!is_array($row)) {
            throw new RuntimeException('The saved design is not available.');
        }
        $number = filter_var($row['revision_number'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!is_int($number)) {
            throw new RuntimeException('The saved design is not available.');
        }
        return ['number' => $number, 'schema' => BuilderPageHistory::schema($row['content_json'] ?? null)];
    }

    /** Preview unsaved shared settings against one verified saved page, without changing its draft. */
    public function previewSiteDesign(
        int $actor, int $customer, int $service, string $identity, string $version,
        BuilderSiteHeader|BuilderFooterEdit|BuilderSiteStyles $edit, int $pageId, int $revision
    ): ?string {
        $context = (new BuilderSiteDesignEditor($this->app))->preview(
            $actor, $customer, $service, $identity, $version, $edit, $pageId, $revision
        );
        if ($context === null) return null;
        $site = $context['site'];
        $site['assets'] = $this->listAssets((int) $site['id']);
        if ($edit instanceof BuilderSiteHeader && !$edit->hasLocalLogo($site)) {
            throw new \InvalidArgumentException('Choose an available logo from this website.');
        }
        return $this->renderPageHtml(
            $this->renderSiteName($site, []), $site, $context['page'], $context['schema'],
            $context['navigation'], true, canvasPage: true
        );
    }

    /**
     * Preview a single tab's typed blocks without creating a page or revision.
     * Keep frequent refreshes independent of the dashboard, templates and inbox.
     * A new page (0) cannot inherit private pictures from an existing draft.
     * @param array{path:string,visibility:'visible'|'hidden'|'members',starter?:BuilderStarterReview}|null $menu For whole-page previews and editors with a shared design.
     */
    public function canvasPreview(
        int $customer, int $service, int $pageId, string $stack, string $title, string $accent, ?array $menu = null,
        ?BuilderSiteHeader $header = null, bool $editableDesign = false, ?BuilderFooterEdit $footer = null,
        ?BuilderSiteStyles $styles = null
    ): string {
        $pdo = $this->app->db()->pdo();
        $find = $pdo->prepare(<<<'SQL'
            SELECT w.id, w.service_id, w.name, w.theme_json, wp.id AS page_id, r.content_json
              FROM services s
              JOIN plans p ON p.id = s.plan_id
              JOIN websites w ON w.service_id = s.id
              LEFT JOIN website_pages wp ON wp.website_id = w.id AND wp.id = ?
              LEFT JOIN website_page_revisions r ON r.page_id = wp.id AND r.id = wp.current_revision_id
             WHERE s.id = ? AND s.customer_id = ? AND s.service_type = 'website_hosting'
               AND s.status = 'active' AND s.parent_hold_service_id IS NULL
               AND p.builder_enabled = 1 AND w.builder_enrolled = 1
            SQL);
        $find->execute([$pageId, $service, $customer]);
        $site = $find->fetch(PDO::FETCH_ASSOC);
        if (!is_array($site) || ($pageId !== 0 && (int) $site['page_id'] !== $pageId)) {
            throw new DomainException('Website unavailable.');
        }

        /** @var mixed $current */
        $current = is_string($site['content_json']) ? json_decode($site['content_json'], true) : [];
        unset($site['content_json'], $site['page_id']);
        $assets = $pdo->prepare('SELECT website_id, public_path, alt_text FROM website_assets WHERE website_id = ?');
        $assets->execute([$site['id']]);
        $site['assets'] = $assets->fetchAll(PDO::FETCH_ASSOC);
        if ($header !== null) {
            if (!$header->hasLocalLogo($site)) {
                throw new BuilderPageValidationException(['block_stack_json' => 'Choose an available logo from this website.']);
            }
            $theme = $this->siteSettings()->hydrateStored($site['theme_json'] ?? null);
            $theme['site_header'] = $header->values();
            $site['theme_json'] = json_encode($theme, JSON_THROW_ON_ERROR);
        }
        if ($footer !== null || $styles !== null) {
            $theme = (object) $this->siteSettings()->hydrateStored($site['theme_json'] ?? null);
            $footer?->apply($theme);
            $styles?->apply($theme);
            $site['theme_json'] = json_encode($theme, JSON_THROW_ON_ERROR);
        }
        $schema = $this->submittedDraftSchema([
            'content_mode' => 'blocks', 'block_stack_json' => $stack, 'accent_color' => $accent,
        ], $site, is_array($current) ? $current : []);

        $path = trim($menu['path'] ?? '/');
        $page = [
            'id' => $pageId, 'title' => trim($title), 'seo_title' => '', 'seo_description' => '',
            'slug' => $path === '' ? '' : $this->normalizeSlug($path),
        ];
        $links = [];
        if ($menu !== null && $menu['visibility'] !== 'members'
            && is_array($current) && !array_key_exists('page_access', $current)) {
            // The open page can have unsaved section edits. Resolve its shortcuts
            // against the same blocks as the preview, keeping menu visibility separate.
            $local = array_intersect_key($schema, ['version' => true, 'sections' => true]);
            // A starter review has several proposed pages. Append the selected
            // set in insertion order rather than appending the open page twice.
            $starter = $menu['starter'] ?? null;
            $links = $this->canvasMenu((int) $site['id'], $page + ['current_content_json' => $local],
                $starter === null && $menu['visibility'] === 'visible');
            if ($starter !== null) {
                $links = [...$links, ...$starter->navigation((int) $site['id'], $page['slug'])];
            }
        }

        return $this->renderPageHtml(
            $this->renderSiteName($site, []), $site, $page, $schema, $links, true,
            canvas: $menu === null || $editableDesign, canvasPage: $menu !== null
        );
    }

    /**
     * Only the open page is unsaved. Use its existing menu position, and keep
     * private or unreadable revisions out of the surrounding navigation.
     * @param array{id:int,title:string,seo_title:string,seo_description:string,slug:string,current_content_json:array<mixed>} $page
     * @return list<array<mixed>>
     */
    private function canvasMenu(int $websiteId, array $page, bool $listed): array
    {
        $home = $page['slug'] === '/';
        $links = $home ? [$page] : [];
        /** @var mixed $saved */
        foreach ($this->listPages($websiteId) as $saved) {
            if (!is_array($saved) || !isset($saved['id'])) {
                continue;
            }
            if ((int) $saved['id'] === $page['id']) {
                if (!$home && $listed) {
                    $links[] = $page;
                }
                continue;
            }
            /** @var mixed $content */
            $content = is_string($saved['current_content_json'] ?? null)
                ? json_decode($saved['current_content_json'], true)
                : null;
            if (is_array($content) && !array_key_exists('page_access', $content)) {
                $links[] = $saved;
            }
        }
        if (!$home && $listed && $page['id'] === 0) {
            $links[] = $page;
        }
        return $links;
    }

    /**
     * @param array<mixed> $context Authorized editor workspace
     * @return array{page_destinations:array<string,string>,page_link_notice:string}
     */
    public function editorLinkOptions(array $context): array
    {
        $site = $context['website'] ?? null;
        $service = is_array($context['service'] ?? null) ? $context['service'] : [];
        if (!is_array($site) || empty($site['checked_release_binding'])) {
            return ['page_destinations' => $this->pageLinkDestinations($context), 'page_link_notice' => ''];
        }
        $customer = CustomerSupportGrants::id($service['customer_id'] ?? null);
        $serviceId = CustomerSupportGrants::id($service['id'] ?? null);
        $website = CustomerSupportGrants::id($site['id'] ?? null);
        $omitted = $customer !== null && $serviceId !== null && $website !== null
            ? (new BuilderRedirectPublication($this->app))->linkExclusions($customer, $serviceId, $website) : null;
        if ($omitted === null || !is_array($site['pages'] ?? null)) {
            return ['page_destinations' => [], 'page_link_notice' => 'unavailable'];
        }
        return ['page_destinations' => $this->pageLinkDestinations($context, $omitted),
            'page_link_notice' => $omitted === [] ? '' : 'excluded'];
    }

    /**
     * Only the page editor needs suggestions. Check just the addressed blocks
     * against the renderer, since a named but incomplete block can emit no HTML.
     *
     * @param array<mixed> $context Authorized editor context for this website.
     * @param list<int> $omitted Saved exclusions apply both to page addresses and to section targets.
     * @return array<string, string> Site-local path to display label.
     */
    public function pageLinkDestinations(array $context, array $omitted = []): array
    {
        $site = $context['website'] ?? null;
        if (!is_array($site) || !is_array($site['pages'] ?? null) || !is_array($context['page'] ?? null)) {
            return [];
        }
        $current = self::previewReferenceId($context['page']['id'] ?? null);
        $hidden = array_fill_keys($omitted, true);
        $destinations = [];
        foreach ($site['pages'] as $page) {
            if (!is_array($page) || !is_string($page['title'] ?? null) || !is_string($page['current_content_json'] ?? null)) {
                continue;
            }
            $path = BuilderPageNavigation::href($page['slug'] ?? null);
            $id = self::previewReferenceId($page['id'] ?? null);
            if ($path === null || $id === null || $id === $current || isset($hidden[$id])) {
                continue;
            }
            /** @var mixed $schema */
            $schema = json_decode($page['current_content_json'], true);
            if (!is_array($schema) || array_key_exists('page_access', $schema)) {
                continue;
            }
            $destinations[$path] = $page['title'];
            $blocks = BuilderBlockStack::stored($schema) ?? [];
            foreach (BuilderBlockStack::sectionAnchors($blocks) as $index => $anchor) {
                $block = $blocks[$index];
                $title = is_string($block['heading'] ?? null) ? trim($block['heading']) : '';
                if ($this->rendersLinkTarget($block, $page, $site)) {
                    // Link directly to the checked release's directory URL, including at the root.
                    $destinations[rtrim($path, '/') . '/#' . $anchor] = $page['title'] . ' / ' . ($title !== '' ? $title : $anchor);
                }
            }
        }
        return $destinations;
    }

    /**
     * Use the public renderer to filter incomplete blocks just as the link picker does.
     * @param array<mixed> $pages
     * @param array<mixed> $website
     * @param list<string>|null $selected
     * @return list<array{id:string,path:string,title:string,heading:string,kind:string}>
     */
    public function headerSections(array $pages, array $website, ?array $selected = null): array
    {
        return BuilderMenuSections::links($pages, $selected,
            fn (array $block, array $page): bool => $this->rendersLinkTarget($block, $page, $website));
    }

    /**
     * @param array<mixed> $block
     * @param array<mixed> $page
     * @param array<mixed> $website
     */
    private function rendersLinkTarget(array $block, array $page, array $website): bool
    {
        $heading = $block['heading'] ?? '';
        if (!is_string($heading)) return false;
        $level = ($block['type'] ?? null) === 'hero' && trim($heading) === '' ? '' : 'h2';
        return str_contains($this->renderContentSectionHtml($block, $page, $website, true, $level), '<section');
    }

    /** The library uses the real block renderer, with the current same-site theme.
     * @param array<string,mixed> $section
     */
    public function sectionPreviewHtml(int $customerId,int $serviceId,array $section):string
    {
        $context = self::checkedRenderingContext($this->websiteForCustomerService($customerId, $serviceId));
        $website = $context['website'];
        $blocks=BuilderBlockStack::parse(json_encode([$section],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),
            (array)($website['assets']??[]),(string)$this->app->config('url',''));
        $website['support_component']=null;
        return $this->renderPageHtml((string) ($website['name'] ?? ''), $website,
            ['id'=>0,'title'=>'Saved section preview','seo_title'=>'Saved section preview','seo_description'=>'','slug'=>'/'],
            ['version'=>2,'sections'=>$blocks],[],true);
    }

    /**
     * @param array<mixed> $context Owned Builder context from websiteForCustomerService.
     * @param (callable(string): (true|array{reason:string,repair:string}|null))|null $storeReview
     * @return Report
     */
    public function reviewSavedLinks(array $context, mixed $redirects, ?callable $storeReview = null): array
    {
        ['website' => $website, 'service' => $service] = self::checkedRenderingContext($context);
        $pages = $website['pages'];
        $serviceId = PlatformSuperAdmin::id($service['id'] ?? null);
        if ($serviceId === null) {
            throw new RuntimeException('A saved service is required to review links.');
        }
        $hosts = [];
        if (is_array($service['domains'] ?? null)) {
            foreach (array_filter($service['domains'], is_array(...)) as $domain) {
                if (is_string($domain['domain_name'] ?? null)) {
                    $hosts[] = strtolower(rtrim($domain['domain_name'], '.'));
                }
            }
        }
        $name = $this->renderSiteName($website, $service);
        return (new BuilderLinkReview($this->app->managedContentPaths()))->review(
            $serviceId, $pages, $hosts, $redirects,
            function (array $page, array $schema, array $navigation) use ($website, $name): string {
                return $this->renderPageHtml($name, $website, $page, $schema, $navigation, true, linkReview: true);
            },
            $storeReview
        );
    }

    /**
     * Builds an inert artifact for an explicitly supplied release origin.
     * @param list<int> $omitted
     * @return Artifact
     */
    public function buildWebsiteRelease(int $customerId, int $serviceId, string $canonicalOrigin, mixed $redirects, array $omitted = []): array
    {
        $context = self::checkedRenderingContext($this->websiteForCustomerService($customerId, $serviceId));
        $website = $context['website'];
        $websiteId = PlatformSuperAdmin::id($website['id'] ?? null);
        if ($websiteId === null) {
            throw new RuntimeException('A saved website is required to build a release.');
        }
        $website['support_component'] = $this->supportWidgetSnapshot($customerId, $serviceId, $websiteId, $canonicalOrigin);
        $name = $this->renderSiteName($website, $context['service']);
        $website['pages'] = array_values(array_filter($website['pages'], static fn (array $page): bool => !in_array((int) $page['id'], $omitted, true)));
        $blockingIssues = $this->collectPublishBlockingIssues($website['pages']);
        if ($blockingIssues !== []) {
            throw new RuntimeException('Release blocked by responsive quality guardrails. ' . implode(' ', $blockingIssues));
        }

        return (new BuilderReleaseCandidate($this->app->managedContentPaths()))->build(
            $websiteId, $serviceId, $customerId, $canonicalOrigin, $website['pages'], $redirects,
            function (array $page, array $schema, array $navigation, string $canonical) use ($website, $name): string {
                return $this->renderPageHtml($name, $website, $page, $schema, $navigation, false, canonical: $canonical);
            },
            selectedFonts: $this->selectedGoogleFonts($website),
            appearance: ['name' => $name, 'accent' => BuilderSiteSettings::accentColor($website['theme']['accent']) ?? '#0d6efd',
                'footer_text' => (string) $website['theme']['footer_text']]
        );
    }

    /**
     * @param array<mixed> $context
     * @return array{service:array<mixed>, website:array{pages:array<mixed>, theme:array<mixed>, id?:mixed, name?:mixed, assets?:mixed, ...}}
     */
    private static function checkedRenderingContext(array $context): array
    {
        if (!is_array($context['service'] ?? null) || !is_array($context['website'] ?? null)
            || !is_array($context['website']['pages'] ?? null) || !is_array($context['website']['theme'] ?? null)) {
            throw new RuntimeException('Saved website rendering context is not available.');
        }
        return ['service' => $context['service'], 'website' => $context['website']];
    }

    public function suspendPublishedSiteForService(int $serviceId, string $reason): void
    {
        $context = $this->websiteContextForService($serviceId);

        if (!$context || !$context['website']) {
            return;
        }

        if (!BuilderEnrollmentPolicy::allows($context['service'])) {
            throw new RuntimeException('Custom-site suspension requires a hosting runtime adapter.');
        }
        self::assertLegacyOutputAllowed($this->app, $serviceId);

        $website = $context['website'];
        $pages = $this->publishedPages((int) $website['id'], false);
        $this->app->managedContentPaths()->assertServicePages($serviceId, $pages);

        if (!$pages) {
            $sitePath = rtrim((string) $website['site_path'], '/\\');
            BuilderPublishedPageFile::write(
                $sitePath, $sitePath,
                $this->renderServiceSuspendedPlaceholder((string) $context['service']['customer_name'], $reason)
            );

            return;
        }

        $sitePath = rtrim((string) $website['site_path'], '/\\');
        $html = $this->renderServiceSuspendedPlaceholder((string) $context['service']['customer_name'], $reason);

        foreach ($pages as $page) {
            $slug = is_array($page) ? ($page['slug'] ?? null) : null;
            if (!is_string($slug)) {
                throw new RuntimeException('Website output requires a saved Builder page address.');
            }
            BuilderPublishedPageFile::writeForSlug($sitePath, $slug, $html);
        }
    }

    /** @psalm-api Service reactivation worker boundary in ServiceOperationsService. */
    public function restorePublishedSiteForService(int $serviceId): void
    {
        $context = $this->websiteContextForService($serviceId);

        if (!$context || !$context['website']) {
            return;
        }

        if (!BuilderEnrollmentPolicy::allows($context['service'])) {
            throw new RuntimeException('Custom-site reactivation requires a hosting runtime adapter.');
        }
        self::assertLegacyOutputAllowed($this->app, $serviceId);

        $website = $context['website'];
        $publishedPages = $this->publishedPages((int) $website['id']);

        if (!$publishedPages) {
            $sitePath = rtrim((string) $website['site_path'], '/\\');
            BuilderPublishedPageFile::write(
                $sitePath, $sitePath,
                $this->renderUnpublishedPlaceholder((string) $context['service']['customer_name'])
            );

            return;
        }

        $this->renderPublishedSite($context['service'], $website, $publishedPages);
    }

    public function syncPublishedOutputForService(int $serviceId): void
    {
        $context = $this->websiteContextForService($serviceId);

        if (!$context || !$context['website'] || !BuilderEnrollmentPolicy::allows($context['service'])) {
            return;
        }
        self::assertLegacyOutputAllowed($this->app, $serviceId);

        $status = (string) ($context['service']['status'] ?? '');

        if (in_array($status, ['suspended', 'suspending'], true)) {
            $this->suspendPublishedSiteForService(
                $serviceId,
                (string) ($context['service']['suspension_reason'] ?: 'Service is currently suspended.')
            );

            return;
        }

        $website = $context['website'];

        if ((string) ($website['publish_status'] ?? 'draft') !== 'published') {
            $sitePath = rtrim((string) $website['site_path'], '/\\');
            BuilderPublishedPageFile::write(
                $sitePath, $sitePath,
                $this->renderUnpublishedPlaceholder((string) $context['service']['customer_name'])
            );

            return;
        }

        $publishedPages = $this->publishedPages((int) $website['id']);

        if (!$publishedPages) {
            $sitePath = rtrim((string) $website['site_path'], '/\\');
            BuilderPublishedPageFile::write(
                $sitePath, $sitePath,
                $this->renderUnpublishedPlaceholder((string) $context['service']['customer_name'])
            );

            return;
        }

        $this->renderPublishedSite($context['service'], $website, $publishedPages);
    }

    /**
     * @return array<mixed>
     */
    private function listPages(int $websiteId): array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT wp.*,
                    current_rev.content_json AS current_content_json,
                    published_rev.content_json AS published_content_json,
                    COALESCE(latest.latest_revision_number, 0) AS latest_revision_number
             FROM website_pages wp
             LEFT JOIN website_page_revisions current_rev ON current_rev.id = wp.current_revision_id AND current_rev.page_id = wp.id
             LEFT JOIN website_page_revisions published_rev ON published_rev.id = wp.published_revision_id AND published_rev.page_id = wp.id
             LEFT JOIN (
                 SELECT page_id, MAX(revision_number) AS latest_revision_number
                 FROM website_page_revisions
                 GROUP BY page_id
             ) latest ON latest.page_id = wp.id
             WHERE wp.website_id = :website_id
             ORDER BY wp.is_homepage DESC, wp.id ASC'
        );
        $statement->execute(['website_id' => $websiteId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Checked releases cannot be regenerated from mutable legacy rows or incomplete legacy backups. */
    public static function assertNoCheckedBinding(Application $app, int $serviceId): void
    {
        if (self::usesCheckedReleases($app, $serviceId)) {
            throw new RuntimeException('This website uses checked releases. Legacy output or recovery is held until its complete release data and runtime are verified.');
        }
    }

    public static function assertLegacyOutputAllowed(Application $app, int $serviceId): void
    {
        self::assertNoCheckedBinding($app, $serviceId);
        if (self::needsReleaseReview($app, $serviceId)) {
            throw new RuntimeException('We couldn’t verify publishing for this website. Review the publishing setup in Builder before trying again.');
        }
    }

    /** Missing configuration alone cannot establish that this is a legacy site. */
    public static function needsReleaseReview(Application $app, int $serviceId): bool
    {
        try {
            return $app->backups()->hasCheckedReleaseHistory($serviceId);
        } catch (PDOException) {
            // Keep drafts accessible, but do not generate output from unverified rows.
            return true;
        }
    }

    public static function usesCheckedReleases(Application $app, int $serviceId): bool
    {
        return isset(((array) $app->config('builder.release_bindings', []))[$serviceId]);
    }

    /**
     * @return array<mixed>
     */
    private function listAssets(int $websiteId): array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT *
             FROM website_assets
             WHERE website_id = :website_id
             ORDER BY id DESC'
        );
        $statement->execute(['website_id' => $websiteId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<mixed>
     */
    private function fetchPage(int $websiteId, int $pageId): ?array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT wp.*,
                    current_rev.content_json AS current_content_json,
                    published_rev.content_json AS published_content_json,
                    COALESCE(latest.latest_revision_number, 0) AS latest_revision_number
             FROM website_pages wp
             LEFT JOIN website_page_revisions current_rev ON current_rev.id = wp.current_revision_id AND current_rev.page_id = wp.id
             LEFT JOIN website_page_revisions published_rev ON published_rev.id = wp.published_revision_id AND published_rev.page_id = wp.id
             LEFT JOIN (
                 SELECT page_id, MAX(revision_number) AS latest_revision_number
                 FROM website_page_revisions
                 GROUP BY page_id
             ) latest ON latest.page_id = wp.id
             WHERE wp.website_id = :website_id AND wp.id = :page_id
             LIMIT 1'
        );
        $statement->execute([
            'website_id' => $websiteId,
            'page_id' => $pageId,
        ]);

        $page = $statement->fetch(PDO::FETCH_ASSOC);

        return $page ?: null;
    }

    /**
     * @return array<mixed>
     */
    private function fetchRevisions(int $pageId): array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT id, revision_number, created_at
             FROM website_page_revisions
             WHERE page_id = :page_id
             ORDER BY revision_number DESC'
        );
        $statement->execute(['page_id' => $pageId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<mixed>
     */
    private function publishedPages(int $websiteId, bool $export = true): array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT wp.*, published_rev.content_json AS published_content_json, current_rev.content_json AS current_content_json
             FROM website_pages wp
             LEFT JOIN website_page_revisions published_rev ON published_rev.id = wp.published_revision_id AND published_rev.page_id = wp.id
             LEFT JOIN website_page_revisions current_rev ON current_rev.id = wp.current_revision_id AND current_rev.page_id = wp.id
             WHERE wp.website_id = :website_id AND wp.is_published = 1
             ORDER BY wp.is_homepage DESC, wp.id ASC'
        );
        $statement->execute(['website_id' => $websiteId]);
        $pages = $statement->fetchAll(PDO::FETCH_ASSOC);

        foreach ($pages as &$page) {
            if (!$export) {
                continue;
            }
            if ($page['current_revision_id'] !== null) {
                BuilderPageAccess::publicSchema($page['current_content_json']);
            }
            $page['published_content'] = BuilderPageAccess::publicSchema($page['published_content_json']) ?: $this->blankSchema($page['title']);
        }
        unset($page);

        return $pages;
    }

    /**
     * @param array<mixed> $schema
     */
    private function insertRevision(int $pageId, int $revisionNumber, array $schema): int
    {
        $statement = $this->app->db()->pdo()->prepare(
            'INSERT INTO website_page_revisions (page_id, revision_number, content_json, created_at)
             VALUES (:page_id, :revision_number, :content_json, NOW())'
        );
        $statement->execute([
            'page_id' => $pageId,
            'revision_number' => $revisionNumber,
            'content_json' => json_encode($schema, JSON_THROW_ON_ERROR),
        ]);

        return (int) $this->app->db()->pdo()->lastInsertId();
    }

    private function normalizeSlug(string $slug): string
    {
        $slug = strtolower(trim($slug));
        $slug = preg_replace('/[^a-z0-9\/-]+/', '-', $slug) ?? '';
        $slug = preg_replace('#/+#', '/', $slug) ?? '';
        $slug = trim($slug, '-/');

        return $slug === '' ? '/' : '/' . $slug;
    }

    /**
     * @param array<mixed> $input
     * @param array<mixed> $website
     * @param array<mixed> $current
     * @return array<mixed>
     */
    private function submittedDraftSchema(array $input, array $website, array $current = []): array
    {
        $blocks = BuilderBlockStack::stored($current);
        if (($input['content_mode'] ?? null) === 'blocks') {
            $blocks = BuilderBlockStack::parse(
                $input['block_stack_json'] ?? null,
                (array) ($website['assets'] ?? []),
                (string) $this->app->config('url'),
                (new BuilderPrivateProjectMedia($this->app))->verifiedPaths(
                    (int) ($website['id'] ?? 0), (int) ($website['service_id'] ?? 0), $blocks ?? []
                )
            );
        }
        if ($blocks === null) {
            return $this->editorFieldsToSchema($input);
        }

        // Do not silently collapse a saved stack when JS is unavailable or an older
        // editor submits metadata. Access policy is always restored server-side below.
        $theme = (array) ($current['theme'] ?? []);
        $accent = trim((string) ($input['accent_color'] ?? ($theme['accent'] ?? '')));
        $theme['accent'] = preg_match('/^#[0-9a-f]{6}$/iD', $accent) === 1 ? $accent : '#0d6efd';
        return ['version' => BuilderBlockStack::VERSION, 'theme' => $theme, 'sections' => $blocks];
    }

    /**
     * @param array<mixed> $input
     * @return array<mixed>
     */
    private function editorFieldsToSchema(array $input): array
    {
        $features = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) ($input['features_items'] ?? '')) ?: [])));
        $sectionsByType = [
            'hero' => [
                'type' => 'hero',
                'heading' => trim((string) ($input['hero_heading'] ?? '')),
                'subheading' => trim((string) ($input['hero_subheading'] ?? '')),
                'body' => trim((string) ($input['hero_body'] ?? '')),
                'image_url' => trim((string) ($input['hero_image_url'] ?? '')),
                'button' => [
                    'label' => trim((string) ($input['button_label'] ?? '')),
                    'url' => trim((string) ($input['button_url'] ?? '')),
                ],
            ],
            'content' => [
                'type' => 'content',
                'heading' => trim((string) ($input['content_heading'] ?? '')),
                'body' => trim((string) ($input['content_body'] ?? '')),
            ],
            'features' => [
                'type' => 'features',
                'heading' => trim((string) ($input['features_heading'] ?? '')),
                'items' => $features,
            ],
            'gallery' => [
                'type' => 'gallery',
                'heading' => trim((string) ($input['gallery_heading'] ?? '')),
                'items' => array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) ($input['gallery_images'] ?? '')) ?: []))),
            ],
            'form' => [
                'type' => 'form',
                'enabled' => !empty($input['form_enabled']),
                'layout' => ($input['form_layout'] ?? null) === 'stacked' ? 'stacked' : 'split',
                'collect_phone' => ($input['form_phone'] ?? null) !== 'hidden',
                'heading' => trim((string) ($input['form_heading'] ?? '')),
                'intro' => trim((string) ($input['form_intro'] ?? '')),
                'submit_label' => trim((string) ($input['form_submit_label'] ?? '')) ?: 'Send message',
                'success_message' => trim((string) ($input['form_success_message'] ?? '')) ?: 'Thanks. Your submission was received.',
            ],
        ];
        $sectionOrder = $this->sectionLayout()->orderFromInput((string) ($input['section_order'] ?? ''));
        $sections = [];

        foreach ($sectionOrder as $type) {
            if (!array_key_exists($type, $sectionsByType)) {
                continue;
            }

            $sections[] = $sectionsByType[$type];
        }

        return [
            'version' => 1,
            'theme' => [
                'accent' => trim((string) ($input['accent_color'] ?? '#0d6efd')) ?: '#0d6efd',
            ],
            'sections' => $sections,
        ];
    }

    /**
     * @param array<mixed> $schema
     * @return array<mixed>
     */
    private function schemaToEditorFields(array $schema): array
    {
        $hero = $this->sectionByType($schema, 'hero');
        $content = $this->sectionByType($schema, 'content');
        $features = $this->sectionByType($schema, 'features');
        $gallery = $this->sectionByType($schema, 'gallery');
        $form = $this->sectionByType($schema, 'form');
        $sectionOrder = $this->sectionLayout()->orderFromSchema((array) ($schema['sections'] ?? []));

        return [
            'accent_color' => $schema['theme']['accent'] ?? '#0d6efd',
            'hero_heading' => $hero['heading'] ?? '',
            'hero_subheading' => $hero['subheading'] ?? '',
            'hero_body' => $hero['body'] ?? '',
            'hero_image_url' => $hero['image_url'] ?? '',
            'button_label' => $hero['button']['label'] ?? '',
            'button_url' => $hero['button']['url'] ?? '',
            'content_heading' => $content['heading'] ?? '',
            'content_body' => $content['body'] ?? '',
            'features_heading' => $features['heading'] ?? '',
            'features_items' => implode(PHP_EOL, $features['items'] ?? []),
            'gallery_heading' => $gallery['heading'] ?? '',
            'gallery_images' => implode(PHP_EOL, $gallery['items'] ?? []),
            'form_enabled' => !empty($form['enabled']) ? '1' : '',
            'form_layout' => ($form['layout'] ?? null) === 'stacked' ? 'stacked' : 'split',
            'form_phone' => FormService::collectsPhone($form) ? 'optional' : 'hidden',
            'form_heading' => $form['heading'] ?? '',
            'form_intro' => $form['intro'] ?? '',
            'form_submit_label' => $form['submit_label'] ?? 'Send message',
            'form_success_message' => $form['success_message'] ?? 'Thanks. Your submission was received.',
            'section_order' => implode(',', $sectionOrder),
        ];
    }

    /**
     * @return array<mixed>
     */
    private function blankSchema(string $title): array
    {
        return [
            'version' => 1,
            'theme' => $this->defaultTheme(),
            'sections' => [
                [
                    'type' => 'hero',
                    'heading' => $title,
                    'subheading' => 'A simple page built inside the platform editor.',
                    'body' => 'Start with the core business message, then publish when you are ready.',
                    'image_url' => '',
                    'button' => [
                        'label' => 'Contact us',
                        'url' => '#contact',
                    ],
                ],
                [
                    'type' => 'content',
                    'heading' => 'About this page',
                    'body' => 'Use the editor to refine text, navigation, and calls to action.',
                ],
                [
                    'type' => 'features',
                    'heading' => 'Highlights',
                    'items' => ['Clear messaging', 'Simple editing', 'Fast publishing'],
                ],
                [
                    'type' => 'gallery',
                    'heading' => 'Photo gallery',
                    'items' => [],
                ],
                [
                    'type' => 'form',
                    'enabled' => true,
                    'heading' => 'Request a quote',
                    'intro' => 'Use this form to collect simple lead details directly from the live site.',
                    'submit_label' => 'Send message',
                    'success_message' => 'Thanks. Your submission was received.',
                ],
            ],
        ];
    }

    /**
     * @return array<mixed>
     */
    private function blankPageDraft(bool $isFirstPage): array
    {
        return [
            'id' => null,
            'title' => '',
            'slug' => '/',
            'seo_title' => '',
            'seo_description' => '',
            'is_homepage' => $isFirstPage ? 1 : 0,
            'is_published' => 0,
            'revisions' => [],
        ];
    }

    /**
     * @return array<mixed>
     */
    private function blankEditorFields(): array
    {
        return [
            'accent_color' => '#0d6efd',
            'hero_heading' => '',
            'hero_subheading' => '',
            'hero_body' => '',
            'hero_image_url' => '',
            'button_label' => '',
            'button_url' => '',
            'content_heading' => '',
            'content_body' => '',
            'features_heading' => '',
            'features_items' => '',
            'gallery_heading' => '',
            'gallery_images' => '',
            'form_enabled' => '1',
            'form_layout' => 'split',
            'form_phone' => 'optional',
            'form_heading' => 'Request a quote',
            'form_intro' => 'Use this form to collect simple lead details directly from the live site.',
            'form_submit_label' => 'Send message',
            'form_success_message' => 'Thanks. Your submission was received.',
            'section_order' => 'hero,content,features,gallery,form',
        ];
    }

    /**
     * @return array<mixed>
     */
    private function defaultTheme(): array
    {
        return $this->siteSettings()->defaults();
    }

    /**
     * @param array<mixed> $pages
     * @param array<mixed> $service
     * @param array<mixed> $website
     */
    private function renderPublishedSite(array $service, array $website, array $pages): void
    {
        $this->app->managedContentPaths()->assertWebsitePages((int) $website['id'], $pages);
        if (!BuilderEnrollmentPolicy::allows($service)) {
            throw new RuntimeException('Website output requires explicit builder enrollment and an eligible plan.');
        }

        if (!$pages) {
            return;
        }
        $website['support_component'] = $this->supportWidgetSnapshot((int) ($service['customer_id'] ?? 0), (int) $service['id'], (int) $website['id']);
        foreach ($pages as $page) {
            BuilderPageAccess::assertPublic($page['published_content']);
        }

        // Some lifecycle callers supply only the website row, unlike editor context.
        // Load only this website's metadata so regeneration preserves authored alt text.
        if (!isset($website['assets'])) {
            $website['assets'] = $this->listAssets((int) $website['id']);
        }

        $sitePath = rtrim((string) $website['site_path'], '/\\');

        foreach ($pages as $page) {
            $html = $this->renderPageHtml(
                $this->renderSiteName($website, $service),
                $website,
                $page,
                $page['published_content'],
                $pages,
                false
            );

            $slug = $page['slug'] ?? null;
            if (!is_string($slug)) {
                throw new RuntimeException('Website output requires a saved Builder page address.');
            }
            BuilderPublishedPageFile::writeForSlug($sitePath, $slug, $html);
        }
    }

    /** Public samples use only built-in sections and the default website theme. */
    public function publicDesignPreview(string $key, ?string $selection = null, ?string $style = null): ?string
    {
        if (!isset(BuilderPageDesigns::directory()[$key]) || ($style !== null && !BuilderDesignStyle::valid($style))
            || ($selection !== null && BuilderPageDesigns::selectedSections($selection) === null)) {
            return null;
        }
        $page = BuilderPageDesigns::page($key, $selection, $style);

        return $this->renderPageHtml(
            $page['title'], ['theme_json' => '{}'], $page, $page['content'], [], true, designStyle: $style ?? ''
        );
    }

    /** Render a catalog template without reading or changing a customer's website.
     * @param array<mixed> $template
     */
    public function templatePreview(array $template, ?int $pageId): ?string
    {
        $base = '/templates/' . (int) $template['id'] . '/preview';
        $pages = (array) ($template['pages'] ?? []);
        $page = null;
        $nav = [];
        $urls = [];
        foreach ($pages as $candidate) {
            if (!is_array($candidate) || !is_string($candidate['title'] ?? null)) {
                continue;
            }
            $id = filter_var($candidate['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!is_int($id)) {
                continue;
            }
            if (($page === null && $pageId === null) || $id === $pageId) {
                $page = $candidate;
            }
            $urls[$id] = $base . '?page=' . $id;
            $nav[] = ['previewPageId' => $id, 'title' => $candidate['title']];
        }
        if ($page === null) {
            return null;
        }

        $profile = TemplatePreviewContent::profile((string) $template['category']);
        $title = (string) $page['title'];
        $otherPages = array_diff_key($urls, [(int) $page['id'] => true]);
        $starter = TemplatePreviewContent::starter($template, $urls, (int) $page['id']);
        $schema = $starter ?? TemplatePreviewContent::schema(
            (array) ($page['content'] ?? []), $profile, $title, (bool) ($page['is_homepage'] ?? false),
            reset($otherPages) ?: ''
        );
        if ($starter !== null) {
            $profile['name'] = (string) $template['name'] . ' (Demo)';
        }
        $website = ['theme_json' => json_encode([
            'accent' => BuilderSiteSettings::accentColor($template['theme']['accent'] ?? null) ?? '#0d6efd',
            'footer_text' => 'Fictional business, shown for template preview only.',
            'business_name' => $profile['name'],
            'business_email' => 'hello@example.invalid',
        ])];

        return $this->renderPageHtml(
            $profile['name'], $website,
            ['id' => (int) $page['id'], 'title' => $title, 'seo_title' => $title . ' | Template preview', 'slug' => '/'],
            $schema, $nav, true, '', '', $base
        );
    }

    /**
     * @param array<mixed> $navPages
     * @param array<mixed> $page
     * @param array<mixed> $schema
     * @param array<mixed> $website
     */
    private function renderPageHtml(
        string $siteName,
        array $website,
        array $page,
        array $schema,
        array $navPages,
        bool $preview,
        string $accessPreview = '',
        string $canonical = '',
        string $sampleHome = '',
        bool $canvas = false,
        bool $canvasPage = false,
        bool $linkReview = false,
        ?string $designStyle = null,
        bool $editPositions = false
    ): string
    {
        $supportComponent = \App\SupportDesk\BuilderWidget::html(isset($website['support_component']) && is_array($website['support_component']) ? $website['support_component'] : null, $preview);
        $websiteTheme = $this->siteSettings()->hydrateStored($website['theme_json'] ?? null);
        $contentLanguage = htmlspecialchars(BuilderSiteSettings::documentLanguage($websiteTheme['content_language'] ?? null) ?? 'en', ENT_QUOTES, 'UTF-8');
        $metadata = $this->siteSettings()->pageMetadata($page, $websiteTheme);
        $siteAccent = ($websiteTheme['site_styles']['source'] ?? '') === 'site';
        $siteIcon = BuilderSiteIcon::tag(
            $websiteTheme['site_styles']['icon'] ?? null,
            BuilderSiteSettings::fullAccent($websiteTheme['accent'] ?? null),
            $this->accentTextColor(...)
        );
        $accent = $siteAccent
            ? BuilderSiteSettings::fullAccent($websiteTheme['accent'])
            : BuilderSiteSettings::accentColor($schema['theme']['accent'] ?? $websiteTheme['accent'] ?? null) ?? '#0d6efd';
        $accentText = $this->accentTextColor($accent);
        $title = htmlspecialchars((string) ($metadata['title'] ?: $page['title']), ENT_QUOTES, 'UTF-8');
        $description = htmlspecialchars((string) ($metadata['description'] ?? ''), ENT_QUOTES, 'UTF-8');
        $searchVisibilityTag = BuilderPageSearchVisibility::excluded($schema)
            ? "\n    <meta name=\"robots\" content=\"noindex\">" : '';
        $canonicalTag = $canonical === '' ? '' : "\n    <link rel=\"canonical\" href=\""
            . htmlspecialchars($canonical, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">';

        $footerText = htmlspecialchars((string) $websiteTheme['footer_text'], ENT_QUOTES, 'UTF-8');
        $businessName = htmlspecialchars((string) (($websiteTheme['business_name'] ?: $siteName)), ENT_QUOTES, 'UTF-8');
        $businessPhone = trim((string) ($websiteTheme['business_phone'] ?? ''));
        $businessEmail = trim((string) ($websiteTheme['business_email'] ?? ''));
        $businessAddress = trim((string) ($websiteTheme['business_address'] ?? ''));
        // Catalog previews have fictional contacts. Keep their navigation inside the sample.
        $contactLinks = $sampleHome === '';
        $businessInfoHtml = '';

        if ($businessPhone !== '' || $businessEmail !== '' || $businessAddress !== '') {
            $businessInfoItems = '';

            if ($businessPhone !== '') {
                $phone = $contactLinks ? BuilderFooterRenderer::phone($businessPhone) : HtmlText::escape($businessPhone);
                $businessInfoItems .= '<li><strong>Phone:</strong> ' . $phone . '</li>';
            }

            if ($businessEmail !== '') {
                $email = $contactLinks ? BuilderFooterRenderer::email($businessEmail) : null;
                $businessInfoItems .= '<li><strong>Email:</strong> ' . ($email ?? HtmlText::escape($businessEmail)) . '</li>';
            }

            if ($businessAddress !== '') {
                $businessInfoItems .= '<li><strong>Address:</strong> <span>' . nl2br(htmlspecialchars($businessAddress, ENT_QUOTES, 'UTF-8')) . '</span></li>';
            }

            $businessInfoHtml = <<<HTML
            <div class="business-card">
                <h2 class="business-card-title">{$businessName}</h2>
                <ul class="business-list">{$businessInfoItems}</ul>
            </div>
HTML;
        }
        $socialLinksHtml = '';

        if ($contactLinks && !empty($websiteTheme['social_links']) && is_array($websiteTheme['social_links'])) {
            $socialItems = '';

            foreach ($websiteTheme['social_links'] as $link) {
                if (!is_array($link)) {
                    continue;
                }

                $label = trim((string) ($link['label'] ?? ''));
                $url = $this->safePublicUrl((string) ($link['url'] ?? ''));

                if ($label === '' || $url === '') {
                    continue;
                }

                $socialItems .= '<li><a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener noreferrer">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</a></li>';
            }

            if ($socialItems !== '') {
                $socialLinksHtml = <<<HTML
            <div class="social-card">
                <h2 class="business-card-title">Follow us</h2>
                <ul class="business-list">{$socialItems}</ul>
            </div>
HTML;
            }
        }
        $demo = $sampleHome !== '';
        // Unchanged installed starters already carry their own layout and artwork.
        $skin = $demo && isset($schema['theme']['demo_variant']);
        $demoBody = $skin ? ' class="template-demo template-demo--' . TemplateDemoDesign::variant($schema['theme']['demo_variant'] ?? null) . '"' : '';
        $demoStyles = $skin ? TemplateDemoDesign::styles() : '';
        $fontPair = BuilderTypography::normalize($websiteTheme['font_pair']);
        $fontStyles = BuilderTypography::styles($fontPair) . BuilderTextTypography::siteCss($websiteTheme);
        $fontBody = $fontPair === 'original' ? '' : ' data-builder-typography="' . $fontPair . '"';
        $designAttributes = $designStyle === null ? '' : ' data-design-style="' . HtmlText::escape($designStyle) . '"'
            . ($siteAccent ? ' data-site-accent="' . HtmlText::escape($accent) . '"' : '');
        $previewBanner = $preview ? '<div class="preview-banner"' . $designAttributes . '>' . ($accessPreview === '' ? 'Preview mode'
            : 'Preview mode · ' . HtmlText::escape($accessPreview) . ' simulation') . '</div>' : '';
        if ($sampleHome !== '') {
            $previewBanner = '<div class="preview-banner"><strong>Template preview</strong> · Fictional sample content. Nothing is saved, sent, or published.</div>';
        }
        $orderedBlocks = BuilderBlockStack::stored($schema);
        $orderedSections = $orderedBlocks ?? $this->sectionLayout()->applyOrder(
            (array) ($schema['sections'] ?? []),
            $this->sectionLayout()->orderFromSchema((array) ($schema['sections'] ?? []))
        );
        $sectionsHtml = '';
        $pricingStylesAdded = false;
        $inlineStylesAdded = false;
        $v2 = $orderedBlocks !== null;
        $primaryHeading = false;
        // Apply the palette before layout CSS so a composition with its own
        // foreground and background can keep those two colors together.
        $blocksCss = ($v2 ? $this->blockStyles() : '') . BuilderSiteStyles::css($websiteTheme);
        if ($v2) {
            $blocksCss .= <<<'CSS'

        @media (prefers-reduced-motion: no-preference) {
            [data-builder-block][data-animation="soft-fade"] { animation: sc-block-soft-fade 340ms ease-out; }
            [data-builder-block][data-animation="rise"] { animation: sc-block-rise 340ms ease-out; }
        }
        @keyframes sc-block-soft-fade { from { opacity: .92; } to { opacity: 1; } }
        @keyframes sc-block-rise { from { transform: translateY(8px); } to { transform: translateY(0); } }
CSS;
        }

        $anchors = $v2 ? BuilderBlockStack::sectionAnchors($orderedSections) : [];
        if ($anchors !== []) {
            $blocksCss .= <<<'CSS'
            /* Keep the destination in view while earlier lazy photos acquire their height. */
            section[data-builder-block]:has(~ section[id^="section-"]:target) { overflow-anchor: none; }
            section[data-builder-block][id^="section-"] { scroll-margin-block-start: .75rem; }
            section[data-builder-block][id^="section-"]:focus-visible { outline: 3px solid currentColor; outline-offset: -4px; }
CSS;
        }
        $heroLayouts = [];
        foreach ($orderedSections as $index => $section) {
            if (!is_array($section) || ($v2 && ($section['draft_only'] ?? null) === true)) {
                continue;
            }

            if ($v2 && !$inlineStylesAdded && !empty($section['body_marks'])) {
                $blocksCss .= <<<'CSS'
            [data-builder-block] .content-copy a { color:inherit; text-decoration:underline; text-underline-offset:.16em; overflow-wrap:anywhere; }
            [data-builder-block] .content-copy a:hover { text-decoration-thickness:.14em; }
            [data-builder-block] .content-copy a:focus-visible { outline:2px solid currentColor; outline-offset:3px; }
CSS;
                $inlineStylesAdded = true;
            }

            if ($v2 && !$pricingStylesAdded && ($section['type'] ?? null) === 'pricing') {
                $blocksCss .= BuilderPricingBlock::styles();
                $pricingStylesAdded = true;
            }

            $isHero = ($section['type'] ?? null) === 'hero';
            $heading = $v2 && $isHero && trim((string) ($section['heading'] ?? '')) === '' ? '' : 'h2';
            if ($v2 && $isHero && $heading !== '' && !$primaryHeading) {
                $heading = 'h1';
                $primaryHeading = true;
            }
            $html = $this->renderContentSectionHtml($section, $page, $website, $preview, $v2 ? $heading : null, $demo, $canvas, (int) $index);
            if ($v2 && $html !== '' && ($at = strpos($html, '<section')) !== false) {
                $style = BuilderBlockStack::options((array) ($section['style'] ?? []));
                if ($isHero && str_contains($html, 'data-builder-hero-design=""')) {
                    $heroLayouts[] = $style['layout'];
                }
                $attrs = ' data-builder-block data-layout="' . $style['layout']
                    . '" data-tone="' . $style['tone'] . '" data-spacing="' . $style['spacing'] . '"';
                if (is_int($index) && isset($anchors[$index])) {
                    $attrs .= ' id="' . $anchors[$index] . '" tabindex="-1"';
                }
                if ($canvas) {
                    $attrs .= ' data-canvas-block="' . (int) $index . '"';
                }
                if ($editPositions && $preview && is_int($index)) {
                    // Visible order can skip draft-only or empty blocks. Use the original
                    // position in this saved revision, without exposing any skipped text.
                    $attrs .= ' data-edit-position="' . ($index + 1) . '"';
                }
                if ($linkReview) {
                    // Empty sections can render no HTML. Retain the public
                    // schema index for the private link check only.
                    $attrs .= ' data-link-block="' . (int) $index . '"';
                }
                if (isset($style['animation'])) {
                    $attrs .= ' data-animation="' . $style['animation'] . '"';
                }
                if (isset($style['space_top'])) {
                    $attrs .= ' data-space-top="' . $style['space_top'] . '"';
                }
                if (isset($style['space_bottom'])) {
                    $attrs .= ' data-space-bottom="' . $style['space_bottom'] . '"';
                }
                if (isset($style['illustrated']) && ($section['type'] ?? '') === 'hero') {
                    $attrs .= ' data-illustrated=""';
                }
                $html = substr_replace($html, $attrs, $at + strlen('<section'), 0);
            }
            $sectionsHtml .= $html . PHP_EOL;
        }
        if ($v2 && !$primaryHeading) {
            $sectionsHtml = '<h1 class="builder-page-title">' . HtmlText::escape((string) ($page['title'] ?? 'Page')) . '</h1>' . $sectionsHtml;
        }

        if (str_contains($sectionsHtml, 'data-builder-bootstrap-grid=""')) {
            $blocksCss .= BuilderCatalogGrid::css();
        }
        if (str_contains($sectionsHtml, 'data-builder-authored-design=""')) {
            $blocksCss .= BuilderAuthoredCatalog::css($sectionsHtml);
        }
        if (str_contains($sectionsHtml, 'data-builder-hero-design=""')) {
            $blocksCss .= BuilderHeroCatalog::css($canvas || $canvasPage ? [] : $heroLayouts);
        }
        if ($v2 && str_contains($sectionsHtml, 'data-price-rows=""')) {
            $blocksCss .= BuilderPricingBlock::rowStyles();
        }
        if (str_contains($sectionsHtml, 'class="contact-choice"')) {
            $blocksCss .= BuilderFormChoice::styles();
        }
        if ($canvas || ($v2 && str_contains($sectionsHtml, 'data-space-'))) {
            $blocksCss .= BuilderBlockSpacing::css($sectionsHtml, $canvas);
        }
        $enlarge = str_contains($sectionsHtml, 'class="gallery-zoom"');
        $viewer = $enlarge && !$preview && !$canvas && !$canvasPage && !$demo ? BuilderGalleryView::navigation() : '';
        if (str_contains($sectionsHtml, 'data-fit-photos=""') || $enlarge) {
            $blocksCss .= BuilderGalleryView::styles();
        }
        if (str_contains($sectionsHtml, ' data-compare-photos=""')) {
            $blocksCss .= BuilderGalleryComparison::layoutStyles($sectionsHtml);
            if (!$preview && !$canvas && !$canvasPage && !$demo) {
                $comparison = BuilderGalleryComparison::assets();
                $blocksCss .= $comparison['css'];
                $viewer .= $comparison['script'];
            }
        }
        if (str_contains($sectionsHtml, 'class="gallery-caption"')) {
            $blocksCss .= <<<'CSS'
            .gallery-grid > .gallery-card:has(> .gallery-caption) {
                display:grid; grid-template-rows:minmax(0,1fr) auto; min-width:0;
            }
            .gallery-grid .gallery-card > .gallery-caption {
                margin:.55em 0 .2em; text-align:start; font-size:.9em; line-height:1.45; overflow-wrap:anywhere;
            }
            CSS;
        }

        $footerHtml = '';
        if ($footerText !== '' || $businessInfoHtml !== '' || $socialLinksHtml !== '') {
            $footerCopy = $footerText !== '' ? '<div>' . $footerText . '</div>' : '';
            $footerHtml = <<<HTML
    <footer>
        <div class="shell footer-shell">
            {$footerCopy}
            {$businessInfoHtml}
            {$socialLinksHtml}
        </div>
    </footer>
HTML;
        }

        // These markers exist only inside the isolated editor. Use source
        // positions, since a hidden form or draft-only block has no output.
        $canvasHead = '';
        if ($canvas || $canvasPage) {
            $canvasHead = <<<'HTML'
    <meta http-equiv="Content-Security-Policy" content="default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data:; font-src 'self' data:; base-uri 'none'; form-action 'none'">
    <meta name="referrer" content="no-referrer">
HTML;
            $previewBanner = '';
        }
        $header = BuilderSiteHeader::stored($websiteTheme['site_header'] ?? null);
        $customHeader = !$demo && (!$canvas || $canvasPage) && $header !== null && $header->layout !== 'original';
        $footer = BuilderSiteFooter::stored($websiteTheme['site_footer'] ?? null);
        $customFooter = !$demo && (!$canvas || $canvasPage) && $footer !== null && $footer->layout !== 'original';
        if ($canvas) {
            $footerHtml = '';
            $blocksCss .= ($customHeader ? '' : 'body > header {display:none} ')
                . '[data-canvas-block] {animation:none!important;cursor:pointer}';
        }

        if ($customHeader) {
            if (!$header->hasLocalLogo($website)) {
                throw new RuntimeException('Choose an available site logo before continuing.');
            }
            $headerHtml = BuilderHeaderRenderer::html($header, $siteName, $navPages, (string) ($page['slug'] ?? ''),
                $contentLanguage, $this->assetUrl($header->logo),
                $this->headerSections($navPages, $website, array_column($header->items, 'id')));
            $blocksCss .= BuilderHeaderRenderer::styles($header, $this->accentTextColor($header->color));
        } else {
            $headerHtml = BuilderDefaultHeader::html($siteName, $navPages, $page, $contentLanguage, $sampleHome);
            $blocksCss .= BuilderDefaultHeader::styles();
        }
        if ($customFooter) {
            $footerHtml = BuilderFooterRenderer::html($footer, $siteName, $websiteTheme, $navPages);
            $blocksCss .= BuilderFooterRenderer::styles($footer, $this->accentTextColor($footer->color));
        } elseif ($footerHtml !== '' && ($businessInfoHtml !== '' || $socialLinksHtml !== '')) {
            $blocksCss .= BuilderFooterRenderer::contactStyles($accent);
        }

        return <<<HTML
<!DOCTYPE html>
<html lang="{$contentLanguage}">
<head>
    <meta charset="utf-8">{$canvasHead}
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{$title}</title>{$siteIcon}
    <meta name="description" content="{$description}">{$canonicalTag}{$searchVisibilityTag}
    <style>
        :root { --accent: {$accent}; --accent-text: {$accentText}; --bg: #f8fafc; --ink: #0f172a; --muted: #475569; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: Arial, sans-serif; background: var(--bg); color: var(--ink); }
        .preview-banner { background: #111827; color: #fff; text-align: center; padding: 0.5rem 1rem; font-size: 0.9rem; }
        header { background: #fff; border-bottom: 1px solid #e2e8f0; }
        .shell { max-width: 1080px; margin: 0 auto; padding: 0 1.25rem; overflow-wrap: anywhere; }
        nav { display: flex; justify-content: space-between; align-items: center; padding: 1rem 0; gap: 1rem; flex-wrap: wrap; }
        nav .brand { font-weight: 700; text-decoration: none; color: var(--ink); }
        nav .links { display: flex; gap: 1rem; flex-wrap: wrap; }
        nav .links a { text-decoration: none; color: var(--muted); }
        .hero { padding: 5rem 0 3rem; background: linear-gradient(180deg, #fff, #eef4ff); }
        .hero h1 { font-size: clamp(2rem, 5vw, 4rem); margin: 0 0 0.75rem; }
        .hero p.lead { color: var(--muted); font-size: 1.1rem; max-width: 48rem; }
        .hero .button { display: inline-block; margin-top: 1.5rem; background: var(--accent); color: var(--accent-text); padding: 0.85rem 1.2rem; border-radius: 0.75rem; text-decoration: none; font-weight: 700; }
        .hero-image { margin-top: 2rem; }
        .hero-image img { width: 100%; max-width: 720px; border-radius: 1rem; display: block; box-shadow: 0 18px 48px rgba(15, 23, 42, 0.14); }
        section { padding: 3rem 0; }
        section h2 { margin-top: 0; font-size: 1.8rem; }
        .content-copy, .feature-list { color: var(--muted); line-height: 1.7; }
        .feature-list { display: grid; gap: 0.75rem; padding-left: 1.2rem; }
        .gallery-grid { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); }
        .gallery-card img { width: 100%; display: block; aspect-ratio: 4 / 3; object-fit: cover; border-radius: 1rem; }
        .contact-shell { display: grid; gap: 2rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 260px), 1fr)); align-items: start; }
        .contact-shell--stacked { grid-template-columns: minmax(0, 1fr); max-width: 42rem; margin-inline: auto; }
        .contact-form { display: grid; gap: 1rem; min-width: 0; background: #fff; padding: clamp(1rem, 4vw, 1.5rem); border-radius: 1rem; box-shadow: 0 18px 48px rgba(15, 23, 42, 0.08); }
        .contact-form label { display: grid; gap: 0.35rem; color: var(--muted); font-size: 0.95rem; }
        .contact-form input, .contact-form textarea { width: 100%; min-width: 0; border: 1px solid #748399; border-radius: 0.75rem; padding: 0.85rem 0.95rem; font: inherit; }
        .contact-form button { font: inherit; overflow-wrap: anywhere; min-height: 44px; border: 1px solid currentColor; border-radius: 0.75rem; padding: 0.9rem 1.15rem; background: var(--accent); color: var(--accent-text); font-weight: 700; cursor: pointer; }
        .contact-form button:disabled { opacity: 0.72; cursor: default; }
        #contact .contact-form .message-limit { display:inline-block; max-width:100%; font-size:.85em; line-height:1.45; font-weight:400; margin-inline-start:.35em; }
        @media (max-width: 30rem) {
            #contact:not([data-builder-block]) > .shell { padding-inline: min(1.25rem, 5vw); }
            .contact-form { padding-inline: min(1rem, 4vw); }
            .contact-form :is(input, textarea, button) { padding-inline: min(.95rem, 3.5vw); }
        }
        #contact .email-help { display:none; }
        #contact input[type=email]:user-invalid + .email-help { display:block; font:inherit; font-weight:600; line-height:1.5; overflow-wrap:anywhere; border-inline-start:3px solid; padding-inline-start:.65rem; }
        .contact-form :is(input, textarea, button):focus-visible { outline: 3px solid #124a83; outline-offset: 3px; }
        .small-note { color: var(--muted); font-size: 0.9rem; }
        footer { border-top: 1px solid #e2e8f0; color: var(--muted); padding: 2rem 0 3rem; }
        {$demoStyles}
        {$blocksCss}{$fontStyles}
    </style>
</head>
<body{$demoBody}{$fontBody}>
    {$previewBanner}
{$headerHtml}
    <main>
        {$sectionsHtml}
    </main>
    {$footerHtml}
    {$supportComponent}{$viewer}
</body>
</html>
HTML;
    }

    /** @return array{site:string,support_origin:string,origin:string,enabled:bool}|null */
    private function supportWidgetSnapshot(int $customer, int $service, int $website, ?string $canonical = null): ?array
    {
        if ($this->app->config('support_builder_enabled', false) !== true) { return null; }
        return (new \App\SupportDesk\BuilderWidget($this->app->db()->pdo(), true, (string) $this->app->config('support_public_origin', '')))
            ->snapshot($customer, $service, $website, $canonical);
    }

    /**
     * @param array<mixed> $section
     * @param array<mixed> $page
     * @param array<mixed> $website
     */
    private function renderContentSectionHtml(
        array $section, array $page, array $website, bool $preview, ?string $blockHeading = null,
        bool $demo = false, bool $canvas = false, int $position = 0
    ): string
    {
        $type = strtolower(trim((string) ($section['type'] ?? '')));

        $html = match ($type) {
            'hero' => $this->renderHeroSectionHtml($section, $page, $website, $blockHeading, $demo),
            'content' => $this->renderTextSectionHtml($section, $blockHeading === null ? null : $website),
            'features' => $this->renderFeaturesSectionHtml($section, $blockHeading !== null),
            'gallery' => $this->renderGallerySectionHtml($section, $website, $demo, $blockHeading !== null, $position, $canvas),
            'form' => $this->renderFormSectionHtml($section, $page, $website, $preview, $blockHeading !== null, $canvas),
            'cta' => $blockHeading === null ? '' : $this->renderCallToActionBlock($section),
            'faq' => $blockHeading === null ? '' : $this->renderFaqBlock($section, $canvas),
            'facts' => $blockHeading === null ? '' : $this->renderFactsBlock($section, $canvas),
            'pricing' => $blockHeading === null ? '' : BuilderPricingBlock::render($section, $this->safePublicUrl(...), $canvas),
            'cards', 'process', 'testimonials' => $blockHeading === null ? '' : $this->renderStructuredBlock($section, $website, $canvas),
            default => '',
        };
        if ($blockHeading === null) return $html;
        $layout = $section['style']['layout'] ?? null;
        return BuilderCompositionCatalog::decorate(BuilderCatalogGrid::decorate($html, $type, $layout), $type, $layout);
    }

    /**
     * @param array<mixed> $section
     * @param array<mixed> $page
     * @param array<mixed> $website
     */
    private function renderHeroSectionHtml(array $section, array $page, array $website = [], ?string $blockHeading = null, bool $demo = false): string
    {
        $heading = htmlspecialchars((string) ($section['heading'] ?? $page['title']), ENT_QUOTES, 'UTF-8');
        $subheading = htmlspecialchars(trim((string) ($section['subheading'] ?? '')), ENT_QUOTES, 'UTF-8');
        $body = BuilderInlineText::render(trim((string) ($section['body'] ?? '')), $blockHeading === null ? null : ($section['body_marks'] ?? null));
        $subheadingHtml = $subheading !== '' ? '<p class="lead"' . BuilderTextTypography::attribute($section, 'subheading', $blockHeading !== null) . '>' . $subheading . '</p>' : '';
        $bodyHtml = $body !== '' ? '<div class="content-copy"' . BuilderTextTypography::attribute($section, 'body', $blockHeading !== null) . '>' . $body . '</div>' : '';
        $imageUrl = trim((string) ($section['image_url'] ?? ''));
        $imageHtml = $this->blockImageHtml($imageUrl, $website, $blockHeading !== null || $demo ? ($section['image_alt'] ?? null) : null, $section['image_focus'] ?? null);
        $button = $this->publicHeroButton($section['button'] ?? null);
        $buttonLabel = htmlspecialchars($button['label'], ENT_QUOTES, 'UTF-8');
        $buttonUrl = htmlspecialchars($button['url'], ENT_QUOTES, 'UTF-8');
        $buttonHtml = $buttonLabel !== '' && $buttonUrl !== '' ? '<a class="button" href="' . $buttonUrl . '">' . $buttonLabel . '</a>' : '';

        if ($blockHeading !== null) {
            $headingHtml = $blockHeading === '' ? '' : '<' . $blockHeading . BuilderTextTypography::attribute($section, 'heading') . '>' . $heading . '</' . $blockHeading . '>';
            if ($headingHtml === '' && $subheadingHtml === '' && $bodyHtml === '' && $buttonHtml === '' && $imageHtml === '') {
                return '';
            }
            if ($imageUrl === '' && is_array($section['style'] ?? null)) {
                $imageHtml = Illustration::render($section['style']);
            }
            return <<<HTML
        <section class="hero">
            <div class="shell">
                <div class="builder-block-copy">{$headingHtml}{$subheadingHtml}{$bodyHtml}{$buttonHtml}</div>
                {$imageHtml}
            </div>
        </section>
HTML;
        }

        return <<<HTML
        <section class="hero">
            <div class="shell">
                <h1>{$heading}</h1>
                {$subheadingHtml}
                {$bodyHtml}
                {$buttonHtml}
                {$imageHtml}
            </div>
        </section>
HTML;
    }

    /**
     * @param array<mixed> $section
     * @param array<mixed>|null $website
     */
    private function renderTextSectionHtml(array $section, ?array $website = null): string
    {
        $heading = htmlspecialchars(trim((string) ($section['heading'] ?? '')), ENT_QUOTES, 'UTF-8');
        $body = BuilderInlineText::render(trim((string) ($section['body'] ?? '')), $website === null ? null : ($section['body_marks'] ?? null));
        $image = $website === null ? '' : $this->blockImageHtml((string) ($section['image_url'] ?? ''), $website, $section['image_alt'] ?? null, $section['image_focus'] ?? null);
        if ($heading === '' && $body === '' && $image === '') {
            return '';
        }
        $headingHtml = $heading !== '' ? '<h2' . BuilderTextTypography::attribute($section, 'heading', $website !== null) . '>' . $heading . '</h2>' : '';
        $bodyHtml = $body !== '' ? '<div class="content-copy"' . BuilderTextTypography::attribute($section, 'body', $website !== null) . '>' . $body . '</div>' : '';

        if ($website !== null) {
            return <<<HTML
        <section>
            <div class="shell">
                <div class="builder-block-copy">{$headingHtml}{$bodyHtml}</div>
                {$image}
            </div>
        </section>
HTML;
        }

        return <<<HTML
        <section>
            <div class="shell">
                {$headingHtml}
                {$bodyHtml}
            </div>
        </section>
HTML;
    }

    /**
     * @param array<mixed> $section
     */
    private function renderFeaturesSectionHtml(array $section, bool $styleText = false): string
    {
        $heading = htmlspecialchars(trim((string) ($section['heading'] ?? '')), ENT_QUOTES, 'UTF-8');
        $items = '';

        foreach ((array) ($section['items'] ?? []) as $item) {
            if (is_scalar($item) && trim((string) $item) !== '') {
                $items .= '<li>' . htmlspecialchars((string) $item, ENT_QUOTES, 'UTF-8') . '</li>';
            }
        }
        if ($heading === '' && $items === '') {
            return '';
        }
        $headingHtml = $heading !== '' ? '<h2' . BuilderTextTypography::attribute($section, 'heading', $styleText) . '>' . $heading . '</h2>' : '';
        $itemsHtml = $items !== '' ? '<ul class="feature-list">' . $items . '</ul>' : '';

        return <<<HTML
        <section>
            <div class="shell">
                {$headingHtml}
                {$itemsHtml}
            </div>
        </section>
HTML;
    }

    /**
     * @param array<mixed> $section
     * @param array<mixed> $website
     */
    private function renderGallerySectionHtml(
        array $section, array $website, bool $demo, bool $styleText, int $position, bool $canvas
    ): string {
        $style = $styleText && is_array($section['style'] ?? null) ? $section['style'] : [];
        $expand = ($style['expand_photos'] ?? null) === true;
        $fit = ($style['fit_photos'] ?? null) === true;
        $viewer = '';
        $number = 0;
        $heading = htmlspecialchars(trim((string) ($section['heading'] ?? '')), ENT_QUOTES, 'UTF-8');
        $items = '';

        $images = array_filter((array) ($section['items'] ?? []), static fn(mixed $v): bool => is_string($v) && trim($v) !== '');
        foreach ($images as $index => $image) {
            ++$number;
            $src = $this->assetUrl($image);
            $photo = self::galleryPhotoEntry($section['photo_settings'] ?? null, $index);
            $alt = self::photoText($photo['alt'] ?? null)
                ?? ($demo ? self::photoText($section['image_alts'][$image] ?? null) : null)
                ?? $this->imageAlternative($image, $website);
            $focus = BuilderImageSettings::attribute($photo['focus'] ?? null);
            $caption = trim(self::photoText($photo['caption'] ?? null) ?? '');
            $photoHtml = '<img src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8')
                . '" alt="' . htmlspecialchars($alt, ENT_QUOTES, 'UTF-8') . '" loading="lazy"';
            $items .= '<div class="gallery-card">' . $photoHtml . $focus . '>';
            $captionId = '';
            if ($expand) {
                $id = 'gallery-' . ($position + 1) . '-photo-' . $number;
                $count = $number . ' of ' . count($images);
                $items .= BuilderGalleryView::trigger($id, $count, $canvas, $caption !== '');
                if (!$canvas) {
                    $captionId = ' id="' . $id . '-caption"';
                    $viewer .= BuilderGalleryView::panel($id, $count, $photoHtml . '>', $caption);
                }
            }
            if ($caption !== '') {
                $items .= '<p class="gallery-caption"' . $captionId . '>' . HtmlText::escape($caption) . '</p>';
            }
            $items .= '</div>';
        }
        if ($heading === '' && $items === '') {
            return '';
        }
        $headingHtml = $heading !== '' ? '<h2' . BuilderTextTypography::attribute($section, 'heading', $styleText) . '>' . $heading . '</h2>' : '';
        $mode = $fit ? ' data-fit-photos=""' : '';
        if (($style['compare_photos'] ?? null) === true && count($images) >= 2) {
            $mode .= ' data-compare-photos=""';
        }
        $group = !$canvas && $expand && $heading !== '' ? ' role="group" aria-label="' . $heading . '"' : '';
        $itemsHtml = $items !== '' ? '<div class="gallery-grid"' . $mode . '>' . $items . '</div>' . $viewer : '';

        return <<<HTML
        <section>
            <div class="shell"{$group}>
                {$headingHtml}
                {$itemsHtml}
            </div>
        </section>
HTML;
    }

    /**
     * @param array<mixed> $section
     * @param array<mixed> $page
     * @param array<mixed> $website
     */
    private function renderFormSectionHtml(array $section, array $page, array $website, bool $preview, bool $styleText = false, bool $canvas = false): string
    {
        if (empty($section['enabled'])) {
            return '';
        }

        $heading = htmlspecialchars((string) ($section['heading'] ?? ''), ENT_QUOTES, 'UTF-8');
        $intro = nl2br(htmlspecialchars((string) ($section['intro'] ?? ''), ENT_QUOTES, 'UTF-8'));
        $submitLabel = htmlspecialchars((string) ($section['submit_label'] ?? 'Send message'), ENT_QUOTES, 'UTF-8');
        $limits = FormService::FIELD_LIMITS;
        $messageLimit = number_format($limits['message']);
        // Native type=email allows single-label domains and leading or
        // repeated dots. Keep the same field in rehearsal and publication.
        $emailPattern = '(?=.{1,64}@)[^.@]+(?:\.[^.@]+)*@[^.@]+(?:\.[^.@]+)+';
        $emailHint = 'Use a full address. Before @, check for extra dots or more than 64 characters.';
        $layout = ($section['layout'] ?? null) === 'stacked' ? ' contact-shell--stacked' : '';
        $art = $styleText ? BuilderSectionStyles\WritingStudioForms::illustration($section['style']['layout'] ?? null) : '';
        $question = trim((string) ($section['message_label'] ?? ''));
        $label = HtmlText::escape($question === '' ? 'Message' : $question);
        $hint = trim((string) ($section['message_hint'] ?? ''));
        $labelId = $hint === '' ? '' : ' id="contact-message-label"';
        $describe = $hint === '' ? '' : ' aria-labelledby="contact-message-label" aria-describedby="contact-message-hint"';
        $help = $hint === '' ? '' : '<small id="contact-message-hint">' . HtmlText::escape($hint) . '</small>';
        $phone = '';
        if (FormService::collectsPhone($section)) {
            $phone = <<<HTML
                        <label>
                            <span>Phone (optional)</span>
                            <input type="tel" name="phone" maxlength="{$limits['phone']}" autocomplete="tel" aria-description="Optional">
                        </label>
HTML;
        }
        $retrySupport = '';
        $endpoint = $preview ? null : BuilderFormEndpoint::fromPlatformUrl(
            $this->app->config('url'),
            $website['id'] ?? null,
            $page['id'] ?? null,
        );
        if ($endpoint === null) {
            $successMessage = htmlspecialchars((string) ($section['success_message'] ?? 'Thanks. Your submission was received.'), ENT_QUOTES, 'UTF-8');
            $notice = $canvas ? '' : "<p class=\"small-note\">Sending is off in preview.</p><p class=\"small-note\">Confirmation message: {$successMessage}</p>";
            if (!$preview) {
                $notice = '<p class="small-note">This contact form is not available right now.</p>';
            }
            $open = '<div class="contact-form">';
            $close = '</div>';
            $hidden = '';
            $button = '<button type="button" disabled>' . $submitLabel . '</button>';
        } else {
            $formAction = htmlspecialchars($endpoint['action'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $notice = '';
            $open = "<form method=\"post\" action=\"{$formAction}\" class=\"contact-form\">";
            $close = '</form>';
            $hidden = '<input type="hidden" name="contact_extra" value=""><input type="hidden" name="form_attempt" value="">';
            $script = htmlspecialchars($endpoint['script'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $retrySupport = '<script src="' . $script . '" defer></script>';
            $button = '<button type="submit">' . $submitLabel . '</button>';
        }

        $choice = FormChoiceQuestion::fromSection($section);
        $questionHtml = $choice === null ? '' : BuilderFormChoice::render($choice, $endpoint === null);
        $headStyle = BuilderTextTypography::attribute($section, 'heading', $styleText);
        $introStyle = BuilderTextTypography::attribute($section, 'intro', $styleText);
        return <<<HTML
        <section id="contact">
            <div class="shell">
                <div class="contact-shell{$layout}">
                    <div>
                        {$art}<h2{$headStyle}>{$heading}</h2>
                        <div class="content-copy"{$introStyle}>{$intro}</div>
                        {$notice}
                    </div>
                    {$open}
                        {$hidden}
                        <label>
                            <span>Name</span>
                            <input type="text" name="name" maxlength="{$limits['name']}" autocomplete="name" required>
                        </label>
                        <label>
                            <span id="contact-email-label">Email</span>
                            <input type="email" name="email" maxlength="{$limits['email']}" autocomplete="email" required
                                pattern="{$emailPattern}" title="{$emailHint}" aria-labelledby="contact-email-label" aria-describedby="contact-email-help">
                            <em class="email-help" id="contact-email-help">{$emailHint}</em>
                        </label>
                        {$phone}
                        {$questionHtml}
                        <label>
                            <span><span{$labelId}>{$label}</span> <span class="message-limit" aria-hidden="true">Up to {$messageLimit} characters</span></span>
                            <textarea name="message" rows="5" maxlength="{$limits['message']}" aria-description="Use up to {$limits['message']} characters."{$describe} required></textarea>{$help}
                        </label>
                        <p class="small-note">The website owner receives the details you enter so they can reply.</p>
                        {$button}
                    {$close}
                    {$retrySupport}
                </div>
            </div>
        </section>
HTML;
    }

    /** @return array<array-key, mixed> */
    private static function galleryPhotoEntry(mixed $settings, int|string $index): array
    {
        if (is_array($settings) && is_array($settings[$index] ?? null)) {
            return $settings[$index];
        }
        return [];
    }

    private static function photoText(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    /** @param array<mixed> $website */
    private function blockImageHtml(string $imageUrl, array $website, mixed $alt, mixed $focus): string
    {
        if ($imageUrl === '') {
            return '';
        }
        $description = is_string($alt) ? $alt : $this->imageAlternative($imageUrl, $website);
        return '<div class="hero-image"><img src="' . htmlspecialchars($this->assetUrl($imageUrl), ENT_QUOTES, 'UTF-8')
            . '" alt="' . htmlspecialchars($description, ENT_QUOTES, 'UTF-8') . '"' . BuilderImageSettings::attribute($focus) . '></div>';
    }

    /** @param array<mixed> $section */
    private function renderCallToActionBlock(array $section): string
    {
        $heading = HtmlText::escape(trim((string) ($section['heading'] ?? '')));
        $body = BuilderInlineText::render(trim((string) ($section['body'] ?? '')), $section['body_marks'] ?? null);
        $label = HtmlText::escape(trim((string) ($section['button']['label'] ?? '')));
        $url = e($this->safePublicUrl((string) ($section['button']['url'] ?? '')));
        $headingHtml = $heading === '' ? '' : '<h2' . BuilderTextTypography::attribute($section, 'heading') . '>' . $heading . '</h2>';
        $bodyHtml = $body === '' ? '' : '<div class="content-copy"' . BuilderTextTypography::attribute($section, 'body') . '>' . $body . '</div>';
        $buttonHtml = $label === '' || $url === '' ? '' : '<a class="button builder-cta-button" href="' . $url . '">' . $label . '</a>';
        if ($headingHtml === '' && $bodyHtml === '' && $buttonHtml === '') {
            return '';
        }
        return <<<HTML
        <section class="builder-cta">
            <div class="shell">
                <div class="builder-block-copy">{$headingHtml}{$bodyHtml}</div>
                {$buttonHtml}
            </div>
        </section>
HTML;
    }

    /** @param array<mixed> $section */
    private function renderFaqBlock(array $section, bool $canvas): string
    {
        $heading = HtmlText::escape(trim((string) ($section['heading'] ?? '')));
        $entries = '';
        foreach ((array) ($section['entries'] ?? []) as $position => $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $question = HtmlText::escape(trim((string) ($entry['question'] ?? '')));
            $answer = nl2br(HtmlText::escape(trim((string) ($entry['answer'] ?? ''))));
            if ($question !== '' && $answer !== '') {
                $marker = $canvas ? ' data-canvas-entry="' . (int) $position . '"' : '';
                $entries .= '<details><summary' . $marker . '>' . $question . '</summary><div class="content-copy">'
                    . $answer . '</div></details>';
            }
        }
        if ($entries === '') {
            return '';
        }
        $headingHtml = $heading === '' ? '' : '<h2' . BuilderTextTypography::attribute($section, 'heading') . '>' . $heading . '</h2>';
        return <<<HTML
        <section class="builder-faq">
            <div class="shell">
                {$headingHtml}
                <div class="builder-faq-entries">{$entries}</div>
            </div>
        </section>
HTML;
    }

    /** @param array<mixed> $section */
    private function renderFactsBlock(array $section, bool $canvas): string
    {
        $heading = HtmlText::escape(trim((string) ($section['heading'] ?? '')));
        $items = '';
        foreach ((array) ($section['facts'] ?? []) as $position => $fact) {
            if (!is_array($fact)) {
                continue;
            }
            $value = HtmlText::escape(trim((string) ($fact['value'] ?? '')));
            $label = HtmlText::escape(trim((string) ($fact['label'] ?? '')));
            if ($value !== '' && $label !== '') {
                $marker = $canvas ? ' data-canvas-entry="' . (int) $position . '"' : '';
                $items .= '<li><strong' . $marker . '>' . $value . '</strong><span>' . $label . '</span></li>';
            }
        }
        if ($items === '') {
            return '';
        }
        $headingHtml = $heading === '' ? '' : '<h2' . BuilderTextTypography::attribute($section, 'heading') . '>' . $heading . '</h2>';
        return <<<HTML
        <section class="builder-facts">
            <div class="shell">
                {$headingHtml}
                <ul class="builder-fact-list" role="list">{$items}</ul>
            </div>
        </section>
HTML;
    }

    /**
     * Structured entries use normal links and images so existing link review and immutable media capture apply.
     * @param array<mixed> $section
     * @param array<mixed> $website
     */
    private function renderStructuredBlock(array $section, array $website, bool $canvas = false): string
    {
        $type = $section['type'];
        $field = match ($type) { 'cards' => 'items', 'process' => 'steps', default => 'quotes' };
        $entries = '';
        foreach (array_slice((array) ($section[$field] ?? []), 0, 6) as $position => $entry) {
            if (!is_array($entry)) { continue; }
            $first = trim((string) ($entry[$type === 'testimonials' ? 'quote' : 'heading'] ?? ''));
            $second = trim((string) ($entry[$type === 'testimonials' ? 'name' : 'body'] ?? ''));
            if ($first === '' || $second === '') { continue; }
            // Keep the outer tag intact for the Bootstrap layout decorators.
            $marker = $canvas ? ' data-canvas-entry="' . (int) $position . '"' : '';
            $image = '';
            $source = (string) ($entry['image_url'] ?? '');
            if ($source !== '' && $type !== 'process') {
                $portrait = $type === 'testimonials';
                $description = $entry['image_alt'] ?? null;
                $alt = is_string($description) ? $description : $this->imageAlternative($source, $website);
                $image = '<img class="builder-entry-image" src="' . e($this->assetUrl($source)) . '" alt="' . e($alt)
                    . '" width="' . ($portrait ? '96' : '640') . '" height="' . ($portrait ? '96' : '400') . '" loading="lazy" decoding="async"'
                    . BuilderImageSettings::attribute($entry['image_focus'] ?? null) . '>';
            }
            if ($type === 'testimonials') {
                $role = trim((string) ($entry['role'] ?? ''));
                $caption = '<strong>' . HtmlText::escape($second) . '</strong>' . ($role === '' ? '' : '<span>' . HtmlText::escape($role) . '</span>');
                $entries .= '<figure class="builder-entry">' . $image . '<blockquote' . $marker . '><p>' . nl2br(HtmlText::escape($first))
                    . '</p></blockquote><figcaption>' . $caption . '</figcaption></figure>';
            } else {
                $action = '';
                if ($type === 'cards') {
                    $label = trim((string) ($entry['button']['label'] ?? ''));
                    $url = $this->safePublicUrl((string) ($entry['button']['url'] ?? ''));
                    if ($label !== '' && $url !== '') {
                        $action = '<a class="button builder-entry-action" href="' . e($url) . '">' . e($label) . '</a>';
                    }
                }
                $tag = $type === 'process' ? 'li' : 'article';
                $entries .= '<' . $tag . ' class="builder-entry">' . $image . '<div class="builder-entry-copy"' . $marker . '><h3>' . HtmlText::escape($first)
                    . '</h3><div class="content-copy">' . nl2br(HtmlText::escape($second)) . '</div>' . $action . '</div></' . $tag . '>';
            }
        }
        if ($entries === '') { return ''; }
        $heading = trim((string) ($section['heading'] ?? ''));
        $headingHtml = $heading === '' ? '' : '<h2' . BuilderTextTypography::attribute($section, 'heading') . '>' . HtmlText::escape($heading) . '</h2>';
        $list = $type === 'process' ? '<ol class="builder-structured-list" role="list">' . $entries . '</ol>' : '<div class="builder-structured-list">' . $entries . '</div>';
        return '<section class="builder-' . $type . '"><div class="shell">' . $headingHtml . $list . '</div></section>';
    }

    private function blockStyles(): string
    {
        return BuilderCatalogLayouts::css() . <<<'CSS'
        .builder-page-title { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
        [data-builder-block] { padding-block: clamp(2rem, 6vw, 4rem); overflow-wrap: anywhere; }
        /* A layout supplies Standard. Explicit presets override its outer padding. */
        section[data-builder-block][data-spacing="compact"] { padding-block: clamp(1rem, 3vw, 2rem); }
        section[data-builder-block][data-spacing="roomy"] { padding-block: clamp(3rem, 10vw, 7rem); }
        [data-builder-block][data-tone="light"] { background: #fff; color: #172c3a; --builder-ink: #172c3a; --muted: #40596b; }
        [data-builder-block][data-tone="tint"] { background: #edf5fa; color: #172c3a; --builder-ink: #172c3a; --muted: #40596b; }
        [data-builder-block][data-tone="dark"] { background: #152a36; color: #f1f7fb; --builder-ink: #f1f7fb; --muted: #d4e2eb; }
        [data-builder-block][data-tone] :is(h1, h2, h3) { color: var(--builder-ink); }
        [data-builder-block][data-tone] :is(.lead, .content-copy, .feature-list) { color: var(--muted); }
        [data-builder-block] .contact-form { --muted: #40596b; color: #172c3a; }
        [data-builder-block] .button { color: var(--accent-text); }
        [data-builder-block] .builder-block-copy { min-width: 0; }
        .builder-cta > .shell { display: grid; gap: 1.25rem; justify-items: start; align-items: center; }
        .builder-cta .builder-cta-button { display: inline-flex; align-items: center; min-height: 44px; padding: .65rem 1.25rem; background: var(--accent); border-radius: .75rem; text-decoration: none; font-weight: 700; }
        .builder-fact-list { display: grid; gap: .75rem; list-style: none; padding: 0; margin: 0; }
        .builder-fact-list li { min-width: 0; border: 1px solid currentColor; border-radius: .9rem; padding: clamp(.85rem, 3vw, 1.5rem); }
        .builder-fact-list li strong, .builder-fact-list li span { display: block; }
        .builder-fact-list li strong { font-size: clamp(1.55rem, 5vw, 2.65rem); line-height: 1.12; }
        .builder-fact-list li span { margin-top: .45rem; }
        .builder-faq-entries { display: grid; gap: .65rem; align-items: start; }
        .builder-faq details { border: 1px solid currentColor; border-radius: .75rem; min-width: 0; padding-inline: 1rem; }
        .builder-faq summary { cursor: pointer; min-height: 44px; padding-block: .75rem; font-weight: 650; }
        .builder-faq details .content-copy { padding-block: .125rem 1rem; }
        [data-builder-block] .button:focus-visible, .builder-faq summary:focus-visible { outline: 3px solid var(--builder-ink); outline-offset: 3px; }
        .builder-structured-list { display: grid; grid-template-columns: minmax(0, 1fr); gap: clamp(1rem, 3vw, 2rem); margin: 1.5rem 0 0; padding: 0; }
        .builder-entry { min-width: 0; margin: 0; border: 1px solid currentColor; border-radius: 1rem; overflow: hidden; }
        .builder-entry-copy, .builder-testimonials .builder-entry { padding: clamp(1.25rem, 3vw, 2rem); }
        .builder-entry h3 { margin: 0 0 .75rem; font-size: 1.25rem; line-height: 1.35; }
        .builder-entry .content-copy { max-width: 65ch; }
        .builder-entry-image { display: block; width: 100%; height: auto; aspect-ratio: 8 / 5; object-fit: cover; }
        .builder-entry-action { display: inline-flex; margin-top: 1.25rem; min-height: 44px; align-items: center; max-width: 100%; white-space: normal; padding: .65rem 1.25rem; border: 1px solid transparent; border-radius: .75rem; background: var(--accent); text-decoration: none; font-weight: 700; }
        @media (max-width: 24rem) {
            /* Basic layouts keep their type size as text grows; use fluid
               phone gutters instead of spending enlarged rems on whitespace. */
            main section[data-builder-block]:is([data-layout="split"],[data-layout="stacked"]) > .shell { padding-inline: min(1.25rem, 5vw); }
        }
        .builder-process .builder-structured-list { list-style: none; counter-reset: builder-step; }
        .builder-process .builder-entry { display: flex; align-items: flex-start; gap: 1rem; padding: clamp(1.25rem, 3vw, 2rem); counter-increment: builder-step; }
        .builder-process .builder-entry::before { content: counter(builder-step, decimal-leading-zero); font-size: 1.5rem; font-weight: 700; line-height: 1.35; flex: 0 0 2ch; }
        .builder-process .builder-entry-copy { padding: 0; min-width: 0; }
        @media (max-width: 30rem) {
            .builder-process .builder-entry { flex-direction: column; gap: .75rem; }
            .builder-process .builder-entry::before { flex-basis: auto; }
            .builder-process .builder-entry-copy { width: 100%; }
        }
        .builder-testimonials .builder-entry-image { width: 4rem; height: 4rem; aspect-ratio: 1; border-radius: 50%; margin-bottom: 1.25rem; }
        .builder-testimonials blockquote { margin: 0 0 1.5rem; font-size: 1.125rem; }
        .builder-testimonials blockquote p { margin: 0; }
        .builder-testimonials figcaption { display: grid; gap: .25rem; }
        @media (min-width: 48rem) {
            [data-builder-block][data-layout="split"] .builder-structured-list { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (min-width: 72rem) {
            [data-builder-block][data-layout="split"] .builder-structured-list { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        }
        @media (min-width: 48rem) {
            [data-builder-block][data-layout="split"] > .shell:has(> .builder-block-copy):has(> .hero-image) {
                display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: center; gap: 2rem;
            }
            [data-builder-block][data-layout="split"] > .shell > .hero-image { margin-top: 0; }
            .builder-cta[data-layout="split"] > .shell:has(> .builder-cta-button) { grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); }
            .builder-facts[data-layout="split"] .builder-fact-list { grid-template-columns: repeat(auto-fit, minmax(min(100%, 13rem), 1fr)); }
            [data-builder-block][data-layout="split"] .builder-faq-entries,
            [data-builder-block][data-layout="split"] .feature-list,
            [data-builder-block][data-layout="split"] .gallery-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            [data-builder-block][data-layout="split"] .gallery-card:first-child { grid-column: 1 / -1; }
            [data-builder-block][data-layout="split"] .gallery-card:first-child img { aspect-ratio: 21 / 9; }
        }
CSS;
    }

    private function accentTextColor(string $accent): string
    {
        $luminance = BuilderPalette::luminance($accent);
        return 1.05 / ($luminance + 0.05) >= ($luminance + 0.05) / 0.05 ? '#fff' : '#000';
    }

    /**
     * @param array<mixed> $service
     * @param array<mixed> $website
     */
    private function renderSiteName(array $website, array $service): string
    {
        return trim((string) ($website['name'] ?? '')) ?: (string) ($service['customer_name'] ?? 'Website');
    }

    /**
     * The form renders only current values, never repeats the catalog in each select.
     * @param array<mixed> $website
     * @param array<mixed> $requested Optional posted values to validate, at most five roles.
     * @return array<string,array<string,string>>
     */
    public function textStyleChoices(array $website, array $requested = []): array
    {
        $available = $this->availableGoogleFonts($website);
        $requestedChoices = $requested === [] ? [] : $this->installedGoogleChoices($website, $requested);
        $choices = BuilderTextTypography::settingChoices($requestedChoices);
        foreach (BuilderTextTypography::ROLES as $role => $_label) {
            $key = 'text_' . $role . '_family';
            $value = $website['theme'][$key] ?? '';
            $id = BuilderTextTypography::googleId($value);
            if ($id === null || !is_string($value)) continue;
            $choices[$key][$value] = (BuilderGoogleFontCatalog::find($id)[0] ?? $id)
                . (isset($available[$id]) ? ' (Google Fonts)' : ' (currently unavailable)');
        }
        return $choices;
    }

    /**
     * @param array<mixed> $website
     * @return array<string,true>
     */
    public function availableGoogleFonts(array $website): array
    {
        $root = $this->googleFontRoot($website);
        return $root === null ? [] : BuilderGoogleFontAvailability::read($root);
    }

    /**
     * @param array<mixed> $website
     * @param array<mixed> $requested
     * @return array<string,string>
     */
    private function installedGoogleChoices(array $website, array $requested): array
    {
        $root = $this->googleFontRoot($website);
        if ($root === null) return [];
        $available = BuilderGoogleFontAvailability::read($root);
        $reader = new BuilderInstalledGoogleFonts($root);
        $choices = [];
        foreach (BuilderTextTypography::ROLES as $role => $_label) {
            $key = 'text_' . $role . '_family';
            $value = $requested[$key] ?? null;
            $id = BuilderTextTypography::googleId($value);
            if (!is_string($value) || $id === null || !isset($available[$id]) || isset($choices[$value])) continue;
            if (($website['theme'][$key] ?? null) === $value) continue;
            try {
                if ($reader->load($id) !== null) $choices[$value] = (BuilderGoogleFontCatalog::find($id)[0] ?? $id) . ' (Google Fonts)';
            } catch (RuntimeException) {
                // A stale index cannot authorize selecting an unverified package.
            }
        }
        return $choices;
    }

    /** @param array<mixed> $website */
    private function googleFontRoot(array $website): ?string
    {
        $root = $this->app->config('builder_google_fonts_root', '');
        $id = $this->app->config('builder_google_fonts_website', 0);
        if (!is_string($root) || $root === '' || !is_int($id) || $id < 1 || $id !== (int) $website['id']) return null;
        $bindings = $this->app->config('builder.release_bindings', []);
        $binding = is_array($bindings) ? ($bindings[(int) ($website['service_id'] ?? 0)] ?? null) : null;
        if (!is_array($binding) || ($binding['website_id'] ?? null) !== $id) return null;
        return $root;
    }

    /** @param array<mixed> $website */
    private function selectedGoogleFonts(array $website): ?BuilderReleaseSelectedFonts
    {
        $roles = [];
        foreach (BuilderTextTypography::ROLES as $role => $_label) {
            $family = BuilderTextTypography::googleId($website['theme']['text_' . $role . '_family'] ?? null);
            if ($family !== null) $roles[$role] = $family;
        }
        if ($roles === []) return null;
        $root = $this->googleFontRoot($website);
        return new BuilderReleaseSelectedFonts($root === null ? null : new BuilderInstalledGoogleFonts($root), $roles);
    }

    private function siteSettings(): BuilderSiteSettings
    {
        return new BuilderSiteSettings();
    }

    private function sectionLayout(): BuilderSectionLayoutPolicy
    {
        return new BuilderSectionLayoutPolicy();
    }

    private function quality(): BuilderQualityPolicy
    {
        return new BuilderQualityPolicy();
    }

    private function templateDraft(): BuilderTemplateDraftPolicy
    {
        return new BuilderTemplateDraftPolicy();
    }

    private function previewViewports(): BuilderPreviewViewportPolicy
    {
        return new BuilderPreviewViewportPolicy();
    }

    /**
     * @param array<mixed> $templates
     * @param array<mixed> $pageOptions
     * @return array<mixed>
     */
    private function attachTemplatePageOptions(array $templates, array $pageOptions): array
    {
        $groupedPages = [];

        foreach ($pageOptions as $pageOption) {
            if (!is_array($pageOption)) {
                continue;
            }

            $groupedPages[(int) ($pageOption['template_id'] ?? 0)][] = $pageOption;
        }

        foreach ($templates as &$template) {
            if (!is_array($template)) {
                continue;
            }

            $templateId = (int) ($template['id'] ?? 0);
            $template['page_options'] = $groupedPages[$templateId] ?? [];
            $template['page_count'] = count((array) $template['page_options']);
        }
        unset($template);

        return $templates;
    }

    /**
     * @param array<mixed> $pages
     * @return array<mixed>
     */
    private function attachPageQualityReports(array $pages, int $serviceId): array
    {
        $policy = $this->quality();
        foreach ($pages as &$page) {
            if (!is_array($page)) {
                continue;
            }

            $schema = $page['current_content_json']
                ? json_decode((string) $page['current_content_json'], true) ?: $this->blankSchema((string) ($page['title'] ?? 'Page'))
                : $this->blankSchema((string) ($page['title'] ?? 'Page'));
            $report = $policy->evaluatePage(
                (array) $schema,
                (string) $this->app->config('paths.uploads'), $serviceId
            );

            $page['quality_report'] = $report;
            $page['publish_blocked'] = $report['publish_blocked'] ? 1 : 0;
        }
        unset($page);

        return $pages;
    }

    /**
     * @param array<mixed> $pages
     * @return array{errors: int, warnings: int, blocking_pages: int}
     */
    private function summarizePageQuality(array $pages): array
    {
        $errors = 0;
        $warnings = 0;
        $blockingPages = 0;

        foreach ($pages as $page) {
            if (!is_array($page)) {
                continue;
            }

            $report = (array) ($page['quality_report'] ?? []);
            $pageErrors = count((array) ($report['errors'] ?? []));
            $pageWarnings = count((array) ($report['warnings'] ?? []));

            $errors += $pageErrors;
            $warnings += $pageWarnings;

            if ($pageErrors > 0) {
                $blockingPages++;
            }
        }

        return [
            'errors' => $errors,
            'warnings' => $warnings,
            'blocking_pages' => $blockingPages,
        ];
    }

    /**
     * @param array<mixed> $pages
     * @return list<string>
     */
    private function collectPublishBlockingIssues(array $pages): array
    {
        $messages = [];

        foreach ($pages as $page) {
            if (!is_array($page) || !(int) ($page['current_revision_id'] ?? 0)) {
                continue;
            }

            $schema = $page['current_content_json']
                ? json_decode((string) $page['current_content_json'], true) ?: $this->blankSchema((string) ($page['title'] ?? 'Page'))
                : $this->blankSchema((string) ($page['title'] ?? 'Page'));
            // Publication consumes blocking text/structure errors, not optional image warnings.
            $report = $this->quality()->evaluatePage((array) $schema);

            $errors = $report['errors'];
            if ($errors === []) {
                continue;
            }

            $messages[] = 'Page "' . (string) ($page['title'] ?? 'Untitled') . '": ' . implode(' ', $errors);
        }

        return $messages;
    }

    /** @return array{label:string,url:string} */
    private function publicHeroButton(mixed $button): array
    {
        if (!is_array($button)) {
            return ['label' => '', 'url' => ''];
        }

        /** @var mixed $url */
        $url = $button['url'] ?? null;
        /** @var mixed $label */
        $label = $button['label'] ?? 'Learn more';
        if (!is_string($url) || !is_string($label)) {
            return ['label' => '', 'url' => ''];
        }

        return ['label' => trim($label), 'url' => $this->safePublicUrl($url)];
    }

    private function safePublicUrl(string $url, string $fallback = ''): string
    {
        $url = trim($url);

        if ($url === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $url) === 1 || str_starts_with($url, '//')) {
            return $fallback;
        }

        if (str_starts_with($url, '/')
            || str_starts_with($url, '#')
            || preg_match('/^(mailto:|tel:)/i', $url) === 1
        ) {
            return $url;
        }

        if (preg_match('#^https?://#i', $url) === 1 && filter_var($url, FILTER_VALIDATE_URL) !== false) {
            return $url;
        }

        // Relative references are safe only when the first path segment has no scheme separator.
        if (preg_match('/^[^\/?#]*:/', $url) !== 1) {
            return $url;
        }

        return $fallback;
    }

    /** @param array<mixed> $website */
    private function imageAlternative(string $path, array $website): string
    {
        if (BuilderLibraryMedia::known($path)) return BuilderLibraryMedia::alternative($path);
        $websiteId = (int) ($website['id'] ?? 0);
        if ($websiteId < 1 || $path === '') {
            return '';
        }
        foreach ((array) ($website['assets'] ?? []) as $asset) {
            if (!is_array($asset) || (int) ($asset['website_id'] ?? 0) !== $websiteId
                || !is_string($asset['public_path'] ?? null) || $asset['public_path'] === '') {
                continue;
            }
            if ($this->assetUrl($asset['public_path']) === $this->assetUrl($path)) {
                // Null/empty descriptions are decorative, not an invitation to invent one.
                return is_string($asset['alt_text'] ?? null) ? trim($asset['alt_text']) : '';
            }
        }
        return '';
    }

    private function assetUrl(string $path): string
    {
        if ($path === '') {
            return '';
        }

        if (preg_match('#^https?://#i', $path) === 1) {
            return $path;
        }

        return rtrim((string) $this->app->config('url'), '/') . '/' . ltrim($path, '/');
    }

    /**
     * @param array<mixed> $schema
     * @return array<mixed>
     */
    private function sectionByType(array $schema, string $type): array
    {
        foreach (($schema['sections'] ?? []) as $section) {
            if (($section['type'] ?? null) === $type) {
                return is_array($section) ? $section : [];
            }
        }

        return [];
    }

    private function renderUnpublishedPlaceholder(string $siteName): string
    {
        $siteName = htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8');

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{$siteName}</title>
    <style>
        body { margin: 0; font-family: Arial, sans-serif; display: grid; place-items: center; min-height: 100vh; background: #0f172a; color: #e2e8f0; }
        article { padding: 2rem; max-width: 40rem; text-align: center; }
    </style>
</head>
<body>
    <article>
        <h1>{$siteName}</h1>
        <p>This website is currently unpublished. Return to the builder to publish the latest changes.</p>
    </article>
</body>
</html>
HTML;
    }

    private function renderServiceSuspendedPlaceholder(string $siteName, string $reason): string
    {
        $siteName = htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8');
        $reason = htmlspecialchars($reason, ENT_QUOTES, 'UTF-8');

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{$siteName}</title>
    <style>
        body { margin: 0; font-family: Arial, sans-serif; display: grid; place-items: center; min-height: 100vh; background: #111827; color: #f8fafc; }
        article { padding: 2rem; max-width: 42rem; text-align: center; }
        p { color: #cbd5e1; line-height: 1.7; }
    </style>
</head>
<body>
    <article>
        <h1>{$siteName}</h1>
        <p>This service is temporarily unavailable.</p>
        <p>{$reason}</p>
    </article>
</body>
</html>
HTML;
    }

    /**
     * @return array{service:array<mixed>,website:array<mixed>}|null
     */
    private function websiteContextForService(int $serviceId): ?array
    {
        $service = $this->app->services()->forAdmin($serviceId);

        $website = $service['website'] ?? null;
        if (!is_array($service) || !is_array($website) || $website === []) {
            return null;
        }

        return [
            'service' => $service,
            'website' => $website,
        ];
    }
}
