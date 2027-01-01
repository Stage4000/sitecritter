<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/builder-page-form' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$photo_page_count] = $scope('photo_page_count');
    [$access_editor, $access_offers, $access_policy, $asset, $authUser] = $scope('access_editor', 'access_offers', 'access_policy', 'asset', 'authUser');
    [$alternative_address, $copied_page_revision] = $scope('alternative_address', 'copied_page_revision');
    [$block_stack, $canEdit, $category, $copied_page_id, $copied_page_title] = $scope('block_stack', 'canEdit', 'category', 'copied_page_id', 'copied_page_title');
    [$defaultOrder, $defaultPreviewViewport, $default_preview_viewport, $definition, $displayStack] = $scope('defaultOrder', 'defaultPreviewViewport', 'default_preview_viewport', 'definition', 'displayStack');
    [$draftErrors, $draft_errors, $draft_inline_paused, $draft_unsaved, $editor] = $scope('draftErrors', 'draft_errors', 'draft_inline_paused', 'draft_unsaved', 'editor');
    [$fromLegacyFields, $hasStack, $initialPreviewPreset, $isActivePreset, $label] = $scope('fromLegacyFields', 'hasStack', 'initialPreviewPreset', 'isActivePreset', 'label');
    [$mediaChoices, $message, $mode, $offer, $option] = $scope('mediaChoices', 'message', 'mode', 'offer', 'option');
    [$orderTokens, $orderedTypes, $page, $pixabay, $pixabayAction] = $scope('orderTokens', 'orderedTypes', 'page', 'pixabay', 'pixabayAction');
    [$page_destinations, $page_link_notice, $guided_homepage] = $scope('page_destinations', 'page_link_notice', 'guided_homepage');
    [$pixabayContext, $pixabayEnabled, $pixabayError, $pixabayQuery, $pixabayResults] = $scope('pixabayContext', 'pixabayEnabled', 'pixabayError', 'pixabayQuery', 'pixabayResults');
    [$preset, $previewUrl, $previewViewports, $preview_viewports, $qualityErrorCount] = $scope('preset', 'previewUrl', 'previewViewports', 'preview_viewports', 'qualityErrorCount');
    [$qualityErrors, $qualityReport, $qualityWarningCount, $qualityWarnings, $quality_report] = $scope('qualityErrors', 'qualityReport', 'qualityWarningCount', 'qualityWarnings', 'quality_report');
    [$restoreEnabled, $result, $resultUrl, $revision, $savedRevision] = $scope('restoreEnabled', 'result', 'resultUrl', 'revision', 'savedRevision');
    [$savedRevisionNumber, $searchExcluded, $sectionLabels, $sectionLibraryAllowed, $sectionLibraryPath] = $scope('savedRevisionNumber', 'searchExcluded', 'sectionLabels', 'sectionLibraryAllowed', 'sectionLibraryPath');
    [$selectedTemplatePage, $selectedTemplatePageId, $selected_template_page, $selected_template_page_id, $service] = $scope('selectedTemplatePage', 'selectedTemplatePageId', 'selected_template_page', 'selected_template_page_id', 'service');
    [$siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup] = $scope('siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup');
    [$siteNavLabel, $siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder, $siteNavSection] = $scope('siteNavLabel', 'siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection');
    [$siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems] = $scope('siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems');
    [$siteNavigationLinks, $siteNavigationSection, $startBlank, $state, $studioJson] = $scope('siteNavigationLinks', 'siteNavigationSection', 'startBlank', 'state', 'studioJson');
    [$templatePageOptions, $token, $type, $website, $workspaceArticleIndex] = $scope('templatePageOptions', 'token', 'type', 'website', 'workspaceArticleIndex');
    [$workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex] = $scope('workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex');
    [$workspaceSection] = $scope('workspaceSection');
}
?><div class="container py-4 site-workspace site-builder-editor-page builder-authoring">
<link rel="stylesheet" href="/assets/block-studio.css?v=visual-canvas-5">
    <header class="site-module-header site-builder-editor-header">
        <div>
            <p class="site-module-eyebrow">Builder · <?= e($website['name']) ?></p>
            <h1><?= $mode === 'create' ? 'Create page' : 'Edit page' ?></h1>
            <p class="site-module-description" id="builder-editor-stage-note"><?= $mode === 'create'
                ? 'Create a draft first. This does not publish a page.'
                : 'Save edits as a draft. Preview opens the last saved version in a new tab; saving here does not publish it.' ?></p>
        </div>
        <div class="site-module-actions">
            <a class="btn btn-outline-secondary" href="/services/<?= e((string) $service['id']) ?>/builder">Back to builder</a>
            <?php if ($mode === 'edit'): ?>
                <a class="btn btn-outline-primary" href="/services/<?= e((string) $service['id']) ?>/builder/pages/<?= e((string) $page['id']) ?>/preview" target="_blank" rel="noreferrer" aria-describedby="builder-editor-stage-note">Preview</a>
            <?php endif; ?>
        </div>
    </header>

    <?php
        $canEdit = true;
        $workspaceSection = 'builder';
        $workspaceBuilderEditor = true;
        require __DIR__ . '/partials/site-navigation.php';
    ?>
    <nav class="site-module-tabs builder-task-nav" aria-label="Page editing steps">
        <a href="#builder-page-identity">1. Page setup</a><a href="<?= is_array($block_stack ?? null) ? '#builder-stack-fallback' : '#section-hero' ?>" data-builder-content-link>2. Content</a><a href="#section-preview">3. Saved preview</a>
        <?php if ($mode === 'edit'): ?><a href="/services/<?= (int) $service['id'] ?>/builder/releases">4. Publish review</a><?php endif; ?>
    </nav>


    <?php
        $templatePageOptions = array_values((array) ($website['template_page_options'] ?? []));
        $selectedTemplatePageId = (int) ($selected_template_page_id ?? 0);
        $selectedTemplatePage = is_array($selected_template_page ?? null) ? $selected_template_page : null;
        $pixabayContext = is_array($pixabay ?? null) ? $pixabay : [
            'enabled' => false,
            'query' => '',
            'error' => null,
            'results' => [],
        ];
        $pixabayQuery = trim((string) ($pixabayContext['query'] ?? ''));
        $pixabayError = is_string($pixabayContext['error'] ?? null) ? $pixabayContext['error'] : null;
        $pixabayResults = array_values((array) ($pixabayContext['results'] ?? []));
        $pixabayEnabled = !empty($pixabayContext['enabled']);
        $pixabayAction = $mode === 'create'
            ? '/services/' . (string) $service['id'] . '/builder/pages/create'
            : '/services/' . (string) $service['id'] . '/builder/pages/' . (string) $page['id'];
    ?>

    <link rel="stylesheet" href="/assets/builder-page-copy.css?v=1">
    <script type="module" src="/assets/builder-page-copy.js?v=1"></script>
    <?php if ($mode === 'create' && isset($photo_page_count)): ?>
        <div class="alert alert-info" role="status">
            <strong><?= (int) $photo_page_count ?> <?= (int) $photo_page_count === 1 ? 'photo' : 'photos' ?> ready to edit.</strong>
            Check the page address, photo descriptions and crops. Save to create the draft.
        </div>
    <?php elseif ($mode === 'create' && isset($copied_page_title)): ?>
        <?php require __DIR__ . '/partials/builder-page-copy.php'; ?>
    <?php elseif ($mode === 'create' && empty($draft_unsaved) && !empty($website['available_templates'])): ?>
        <?php require __DIR__ . '/partials/builder-starters.php'; ?>
        <?php if ($selectedTemplatePage !== null): ?>
            <div class="starter-loaded" role="status">
                <div>
                    <strong><?= e((string) ($selectedTemplatePage['template_name'] ?? 'Template')) ?> · <?= e((string) ($selectedTemplatePage['page_title'] ?? 'Page')) ?></strong>
                    <p>Review the page address and homepage setting before saving this draft.</p>
                </div>
                <a class="btn btn-outline-secondary" href="/services/<?= (int) $service['id'] ?>/builder/pages/create">Start blank</a>
            </div>
        <?php endif; ?>
    <?php elseif ($mode === 'create' && empty($draft_unsaved) && $templatePageOptions !== []): ?>
        <details class="card table-card mb-4"<?= $selectedTemplatePage !== null ? ' open' : '' ?>>
            <summary class="card-body fw-semibold">Optional: start from a sample page</summary>
            <div class="card-body pt-0">
                <form method="get" action="/services/<?= e((string) $service['id']) ?>/builder/pages/create" class="row g-3 align-items-end">
                    <div class="col-md-8">
                        <label class="form-label" for="builder-template-page">Template page</label>
                        <select class="form-select" id="builder-template-page" name="template_page_id">
                            <option value="">Blank page</option>
                            <?php foreach ($templatePageOptions as $option): ?>
                                <option value="<?= e((string) $option['page_id']) ?>" <?= $selectedTemplatePageId === (int) $option['page_id'] ? 'selected' : '' ?>>
                                    <?= e((string) $option['template_name']) ?> - <?= e((string) $option['page_title']) ?> (<?= e((string) $option['page_slug']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4 d-flex gap-2">
                        <button class="btn btn-outline-primary w-100" type="submit">Load starter</button>
                        <?php if ($selectedTemplatePageId > 0): ?>
                            <a class="btn btn-outline-secondary" href="/services/<?= e((string) $service['id']) ?>/builder/pages/create">Blank</a>
                        <?php endif; ?>
                    </div>
                </form>
                <?php if ($selectedTemplatePage !== null): ?>
                    <div class="alert alert-info small mt-3 mb-0">
                        Loaded <strong><?= e((string) ($selectedTemplatePage['template_name'] ?? 'Template')) ?></strong>
                        starter page <strong><?= e((string) ($selectedTemplatePage['page_title'] ?? 'Page')) ?></strong>.
                        Review the slug and homepage setting before saving.
                    </div>
                <?php endif; ?>
            </div>
        </details>
    <?php endif; ?>

    <?php if ($mode === 'create' && empty($draft_unsaved) && empty($block_stack) && !$selectedTemplatePageId
        && !empty($website['assets']) && \App\Services\BuilderPhotoPage::activeService($service)
        && is_array($authUser) && \App\Services\BuilderPhotoPage::directCustomer($authUser)): ?>
        <?php $photoPageQuery = []; require __DIR__ . '/partials/media-page-start.php'; ?>
    <?php endif; ?>

    <?php $draftErrors = (array) ($draft_errors ?? []); ?>
    <?php if ($draftErrors !== []): ?>
        <div class="alert alert-danger" role="alert" id="builder-draft-errors" aria-labelledby="builder-draft-problem"
             tabindex="-1"<?= isset($alternative_address) ? ' autofocus' : '' ?>>
            <h2 class="h5" id="builder-draft-problem"><?= isset($alternative_address)
                ? 'That page address is taken' : 'Your changes have not been confirmed saved' ?></h2>
            <?php if (isset($alternative_address)): ?>
                <p>Your changes have not been confirmed saved. Try <code><?= e($alternative_address) ?></code> or enter your own address.</p>
                <div class="builder-address-recovery">
                    <button type="button" class="btn btn-primary" data-retry-address="<?= e($alternative_address) ?>" hidden>Use <?= e($alternative_address) ?></button>
                    <a href="#builder-page-slug" class="alert-link">Edit page address</a>
                </div>
            <?php elseif ($mode === 'create'): ?>
                <p>Check the details below before trying again. You can also <a href="/services/<?= (int) $service['id'] ?>/builder#builder-pages-heading"
                   target="_blank" rel="noopener">check saved pages in a new tab</a>.</p>
            <?php else: ?>
                <p>Review your submitted edits below. Preview still uses the last saved draft. Quality checks refresh after a successful save.</p>
            <?php endif; ?>
            <?php if ($mode === 'edit'): ?>
                <p><a href="/services/<?= e((string) $service['id']) ?>/builder/pages/<?= e((string) $page['id']) ?>" target="_blank" rel="noopener">Open saved page in a new tab to compare</a></p>
            <?php endif; ?>
            <ul class="mb-0">
                <?php foreach ($draftErrors as $message): ?>
                    <li><?= e((string) $message) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form id="builder-image-search" method="get" action="<?= e($pixabayAction) ?>">
        <?php if ($mode === 'create' && $selectedTemplatePageId > 0): ?>
            <input type="hidden" name="template_page_id" value="<?= e((string) $selectedTemplatePageId) ?>">
        <?php elseif ($mode === 'create' && isset($copied_page_id)): ?>
            <input type="hidden" name="copy_page_id" value="<?= (int) $copied_page_id ?>">
            <?php if (isset($copied_page_revision)): ?>
                <input type="hidden" name="copy_revision" value="<?= (int) $copied_page_revision ?>">
            <?php endif; ?>
        <?php endif; ?>
    </form>

    <?php $siteAccent = ($website['theme']['site_styles']['source'] ?? '') === 'site'
        ? \App\Services\BuilderSiteSettings::fullAccent($website['theme']['accent'] ?? null) : ''; ?>
    <form
        id="builder-editor-form"
        data-site-accent="<?= e($siteAccent) ?>"
        data-unsaved="<?= !empty($draft_unsaved) ? 'true' : 'false' ?>"
        <?php if (!empty($guided_homepage)): ?>data-prepared-homepage="true"<?php endif; ?>
        <?php if (isset($photo_page_count)): ?>data-prepared-photos="true"<?php endif; ?>
        data-inline-draft="<?= $mode === 'edit' ? 'true' : 'false' ?>"
        <?php if ($mode === 'edit' && empty($draft_unsaved) && !isset($access_policy)
            && ($writingOwner = \App\View\BuilderTextSearch::identity($authUser ?? null, $service, $website)) !== null): ?>
            data-writing-owner="<?= e($writingOwner) ?>"
        <?php endif; ?>
        data-draft-paused="<?= !empty($draft_inline_paused) ? 'true' : 'false' ?>"
        data-service-id="<?= e((string) $service['id']) ?>"
        data-page-id="<?= e((string) ($page['id'] ?? 0)) ?>"
        method="post"
        action="<?= $mode === 'create'
        ? '/services/' . e((string) $service['id']) . '/builder/pages'
        : '/services/' . e((string) $service['id']) . '/builder/pages/' . e((string) $page['id']) ?>">
        <?= csrf_input() ?>
        <?php if ($mode === 'edit'): ?>
            <input type="hidden" name="access_revision" value="<?= e((string) ($access_editor['access_revision'] ?? $page['current_revision_id'] ?? 0)) ?>">
        <?php endif; ?>
        <?php
            $defaultOrder = ['hero', 'content', 'features', 'gallery', 'form'];
            $orderTokens = array_values(array_filter(array_map(
                static fn (string $token): string => trim($token),
                explode(',', (string) ($editor['section_order'] ?? ''))
            )));
            if ($orderTokens === []) {
                $orderTokens = $defaultOrder;
            }
            $orderedTypes = [];
            foreach ($orderTokens as $type) {
                if (!in_array($type, $defaultOrder, true) || in_array($type, $orderedTypes, true)) {
                    continue;
                }
                $orderedTypes[] = $type;
            }
            foreach ($defaultOrder as $type) {
                if (!in_array($type, $orderedTypes, true)) {
                    $orderedTypes[] = $type;
                }
            }
            $sectionLabels = [
                'hero' => 'Hero',
                'content' => 'Content',
                'features' => 'Features',
                'gallery' => 'Gallery',
                'form' => 'Contact Form',
            ];
            $savedRevisionNumber = null;
            foreach (($page['revisions'] ?? []) as $savedRevision) {
                if ((int) ($savedRevision['id'] ?? 0) === (int) ($page['current_revision_id'] ?? 0)) { $savedRevisionNumber = (int) $savedRevision['revision_number']; break; }
            }
            $qualityReport = (array) ($quality_report ?? ['errors' => [], 'warnings' => [], 'publish_blocked' => false]);
            $qualityErrors = array_values((array) ($qualityReport['errors'] ?? []));
            $qualityWarnings = array_values((array) ($qualityReport['warnings'] ?? []));
            $qualityErrorCount = count($qualityErrors);
            $qualityWarningCount = count($qualityWarnings);
            $previewViewports = array_values(array_filter(
                (array) ($preview_viewports ?? []),
                static function (mixed $preset): bool {
                    return is_array($preset)
                        && array_key_exists('id', $preset)
                        && array_key_exists('label', $preset)
                        && array_key_exists('width', $preset)
                        && array_key_exists('height', $preset);
                }
            ));
            $defaultPreviewViewport = trim((string) ($default_preview_viewport ?? 'desktop'));
            $initialPreviewPreset = null;
            foreach ($previewViewports as $preset) {
                if ((string) $preset['id'] === $defaultPreviewViewport) {
                    $initialPreviewPreset = $preset;
                    break;
                }
            }
            if ($initialPreviewPreset === null && $previewViewports !== []) {
                $initialPreviewPreset = $previewViewports[0];
            }
        ?>
        <input type="hidden" name="section_order" id="section_order" value="<?= e(implode(',', $orderedTypes)) ?>">

<?php
$fixedHome = \App\Services\BuilderHomepageDrafts::established($website['pages'] ?? null);
$editingHome = $fixedHome !== null && $fixedHome['id'] === (int) ($page['id'] ?? 0);
?>
<section class="card card-body builder-identity mb-3" id="builder-page-identity" aria-labelledby="builder-page-identity-heading">
<h2 class="h5" id="builder-page-identity-heading">Page setup</h2>
<div class="builder-identity-fields">                        <div class="mb-3">
                            <label class="form-label" for="builder-page-title">Title</label>
                            <input class="form-control" id="builder-page-title" type="text" name="title" value="<?= e((string) $page['title']) ?>" required <?= isset($draftErrors['title']) ? 'aria-invalid="true" aria-describedby="draft-title-error"' : '' ?>>
                            <?php if (isset($draftErrors['title'])): ?>
                                <div class="invalid-feedback d-block" id="draft-title-error"><?= e((string) $draftErrors['title']) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="builder-page-slug">Page address</label>
                            <input class="form-control" id="builder-page-slug" type="text" name="slug" value="<?= e((string) $page['slug']) ?>" <?= $editingHome && $page['slug'] === '/' ? 'readonly' : 'required' ?> aria-describedby="builder-page-slug-help<?= isset($draftErrors['slug']) ? ' draft-slug-error' : '' ?>" <?= isset($draftErrors['slug']) ? 'aria-invalid="true"' : '' ?>>
                            <?php if (isset($draftErrors['slug'])): ?>
                                <div class="invalid-feedback d-block" id="draft-slug-error"><?= e((string) $draftErrors['slug']) ?></div>
                            <?php endif; ?>
                            <?php if (!$editingHome && !isset($alternative_address)): ?>
                                <div class="form-text text-danger-emphasis" role="status" data-address-warning></div>
                                <button class="copy-address" type="button" data-copy-address hidden></button>
                            <?php endif; ?>
                            <div class="form-text" id="builder-page-slug-help"><?php if ($fixedHome === null): ?>Use <code>/</code> for the homepage or <code>/about</code> for another page.<?php elseif ($editingHome): ?>This address always opens your homepage.<?php else: ?>Only the homepage uses <code>/</code>. Try a short address like <code>/about</code>.<?php endif; ?></div>
                        </div>
</div>
<div class="form-check"<?= $fixedHome !== null ? ' hidden' : '' ?>>
    <input class="form-check-input" type="checkbox" name="is_homepage" id="is_homepage" value="1"
           <?= ($fixedHome === null ? !empty($page['is_homepage']) : $editingHome) ? 'checked' : '' ?>
           <?= $fixedHome !== null ? 'disabled' : '' ?>>
    <label class="form-check-label" for="is_homepage">Set as homepage</label>
</div>
<?php if ($fixedHome !== null): ?>
    <div class="builder-home-status">
        <svg viewBox="0 0 20 20" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round">
            <path d="M1.5 9 10 2l8.5 7M4 7v10h4v-5h4v5h4V7"/>
        </svg>
        <div>
            <?= $editingHome ? 'This is your homepage.' : 'Your homepage stays at /.' ?>
            <?php if ($fixedHome['canSwitch'] && \App\View\SiteNavigationView::isDirectVisit($authUser ?? null)): ?>
                <a href="/services/<?= (int) $service['id'] ?>/builder#builder-homepage-switch"
                   target="_blank" rel="noopener">Change homepage<span class="visually-hidden"> in Builder (new tab)</span>
                    <svg width="14" height="14" viewBox="0 0 16 16" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.5">
                        <path d="M4 12l8-8M4 4h8v8"/>
                    </svg>
                </a>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>
<div class="form-check mt-2">
    <input type="hidden" name="hide_from_navigation" value="0">
    <input class="form-check-input" type="checkbox" name="hide_from_navigation" id="builder-page-hide-navigation" value="1"
           aria-describedby="builder-page-navigation-help<?= isset($draftErrors['hide_from_navigation']) ? ' builder-page-navigation-error' : '' ?>"
           <?= isset($draftErrors['hide_from_navigation']) ? 'aria-invalid="true"' : '' ?>
           <?= ($page['hide_from_navigation'] ?? '0') === '1' ? 'checked' : '' ?>>
    <label class="form-check-label" for="builder-page-hide-navigation">Hide this page from the site menu</label>
</div>
<div class="form-text" id="builder-page-navigation-help">After publishing, people can still open the page by its address. The homepage always stays in the menu.</div>
<?php if (isset($draftErrors['hide_from_navigation'])): ?>
    <div class="invalid-feedback d-block" id="builder-page-navigation-error"><?= htmlspecialchars((string) $draftErrors['hide_from_navigation'], ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>
<details class="builder-secondary"<?= isset($draftErrors['seo_title']) || isset($draftErrors['seo_description']) ? ' open' : '' ?>>
                        <summary>Search listing and page appearance</summary>
                        <?php $siteTitleSuffix = trim((string) ($website['theme']['default_seo_title'] ?? '')); ?>
                        <div class="mb-3">
                            <label class="form-label" for="builder-page-seo-title">SEO title</label>
                            <input class="form-control" id="builder-page-seo-title" type="text" name="seo_title" data-suffix="<?= e($siteTitleSuffix) ?>"
                                   aria-describedby="builder-page-seo-title-help<?= isset($draftErrors['seo_title']) ? ' draft-seo-title-error' : '' ?>"
                                   value="<?= e((string) $page['seo_title']) ?>" <?= isset($draftErrors['seo_title']) ? 'aria-invalid="true"' : '' ?>>
                            <?php if (isset($draftErrors['seo_title'])): ?>
                                <div class="invalid-feedback d-block" id="draft-seo-title-error"><?= e((string) $draftErrors['seo_title']) ?></div>
                            <?php endif; ?>
                            <?php if ($siteTitleSuffix !== ''): ?>
                                <input type="hidden" name="seo_title_default" value="site">
                                <div class="form-text" id="builder-page-seo-title-help">Leave blank to use the page title followed by <bdi><?= e($siteTitleSuffix) ?></bdi>. A custom title replaces both.</div>
                            <?php else: ?>
                                <div class="form-text" id="builder-page-seo-title-help">Leave blank to use the page title in the browser tab and search listing.</div>
                            <?php endif; ?>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="builder-page-seo-description">SEO description</label>
                            <textarea class="form-control" id="builder-page-seo-description" name="seo_description" rows="4"
                                      <?= isset($draftErrors['seo_description']) ? 'aria-invalid="true" aria-describedby="draft-seo-description-error"' : '' ?>><?= e((string) $page['seo_description']) ?></textarea>
                            <?php if (isset($draftErrors['seo_description'])): ?>
                                <div class="invalid-feedback d-block" id="draft-seo-description-error"><?= e((string) $draftErrors['seo_description']) ?></div>
                            <?php endif; ?>
                        </div>
                        <?php require __DIR__ . '/partials/builder-listing-editor.php'; ?>
                        <div class="mb-3">
                            <?php if (!empty($website['checked_release_binding']) && ($access_editor['access_visibility'] ?? '') !== 'members'): ?>
                                <?php require __DIR__ . '/partials/builder-share-settings.php'; ?>
                            <?php endif; ?>
                            <?php $searchExcluded = ($page['exclude_from_search'] ?? null) === '1'
                                || (!isset($page['exclude_from_search']) && \App\Services\BuilderPageSearchVisibility::excluded($page['current_content'] ?? null)); ?>
                            <div class="form-check">
                                <input type="hidden" name="exclude_from_search" value="0">
                                <input class="form-check-input" type="checkbox" id="builder-page-exclude-search" name="exclude_from_search" value="1"
                                       aria-describedby="builder-page-search-help<?= isset($draftErrors['exclude_from_search']) ? ' builder-page-search-error' : '' ?>"
                                       <?= isset($draftErrors['exclude_from_search']) ? 'aria-invalid="true"' : '' ?> <?= $searchExcluded ? 'checked' : '' ?>>
                                <label class="form-check-label" for="builder-page-exclude-search">Ask search engines not to list this page</label>
                            </div>
                            <div class="form-text" id="builder-page-search-help">Applies after publishing. Anyone with the address can still open the page; this does not make it private.</div>
                            <?php if (isset($draftErrors['exclude_from_search'])): ?>
                                <div class="invalid-feedback d-block" id="builder-page-search-error"><?= e((string) $draftErrors['exclude_from_search']) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="mb-3">
                            <?php
                            // Older drafts accept #rgb. A native color input needs #rrggbb or it silently submits black.
                            $pageAccent = \App\Services\BuilderSiteSettings::fullAccent($editor['accent_color'] ?? null);
                            ?>
                            <label class="form-label" for="page-accent">Accent color</label>
                            <input class="form-control form-control-color" type="color" id="page-accent" name="accent_color" value="<?= e($pageAccent) ?>">
                            <p class="form-text" data-site-color-note<?= $siteAccent === '' ? ' hidden' : '' ?>>Site styles use <strong><?= e(strtoupper($siteAccent)) ?></strong> on every page. Your page accent stays saved for later.</p>
                        </div>
</details></section>
        <div class="card table-card mb-4 builder-action-bar">
            <div class="card-body py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="builder-save-context d-flex flex-wrap align-items-center gap-2 small">
                    <span class="badge <?= !empty($draft_unsaved) ? 'text-bg-warning' : 'text-bg-secondary' ?>"
                          id="builder-save-status" role="status" aria-atomic="true"
                          data-saving-label="<?= $mode === 'create' ? 'Creating page…' : 'Saving draft…' ?>"><?= !empty($draft_unsaved) ? 'Unsaved changes' : ($mode === 'create' ? 'Page not created yet' : 'Save before leaving') ?></span>
                    <span id="builder-save-shortcut" class="text-muted" hidden>Ctrl/Cmd+S saves your draft.</span>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <?php if ($mode === 'edit'): ?>
                        <span id="builder-preview-refresh-controls" hidden>
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="builder-preview-refresh" style="min-height:44px">Refresh preview</button>
                        </span>
                    <?php endif; ?>
                    <button class="btn btn-primary btn-sm" type="submit" id="builder-save-button" style="min-height:44px"><?= $mode === 'create' ? 'Create page' : 'Save draft' ?></button>
                </div>
            </div>
        </div>

        <?php if ($mode === 'edit'): ?>
            <div id="builder-draft-feedback" class="alert site-notice" role="alert" tabindex="-1" hidden>
                <p id="builder-draft-message" data-draft-message class="mb-2"></p>
                <?php if ($initialPreviewPreset !== null): ?>
                    <a class="btn btn-outline-primary" href="#section-preview" data-saved-preview-link hidden>Check saved preview</a>
                <?php endif; ?>
                <ul data-draft-errors class="mb-2" hidden></ul>
                <div class="d-flex flex-wrap gap-2">
                    <a data-draft-sign-in class="btn btn-primary" style="min-height:44px" href="/login" target="_blank" rel="noopener noreferrer" aria-describedby="builder-draft-message" hidden>Sign in (new tab)</a>
                    <a data-draft-recovery aria-describedby="builder-draft-message" class="btn btn-outline-secondary" style="min-height:44px" href="/services/<?= e((string) $service['id']) ?>/builder/pages/<?= e((string) $page['id']) ?>" target="_blank" rel="noopener noreferrer" hidden>Open saved page in a new tab to compare</a>
                </div>
            </div>
            <p data-draft-loaded-guidance class="small text-muted" hidden>The checks and revision list below reflect the draft you opened. <a href="/services/<?= e((string) $service['id']) ?>/builder/pages/<?= e((string) $page['id']) ?>" target="_blank" rel="noopener noreferrer">Open a fresh saved copy</a> to check them again.</p>
        <?php endif; ?>

        <?php require __DIR__ . '/partials/block-studio.php'; ?>

        <?php if ($sectionLibraryAllowed): ?>
            <div class="builder-store-link">
                <a href="/services/<?= (int) $service['id'] ?>/store/publication?for=builder-link"
                   target="_blank" rel="noopener noreferrer">Get published Store link (new tab)</a>
                <span>In the visual editor, choose Edit link and then Store for a catalog or product. You can also copy the address here.</span>
            </div>
        <?php endif; ?>

        <details class="border rounded bg-body text-body px-3 mb-4" data-contact-preview-guide>
            <summary class="fw-semibold py-2" style="min-height:44px;cursor:pointer">Help: preview a contact form</summary>
            <div class="d-flex flex-column flex-sm-row align-items-start gap-2 mt-2">
                <img class="flex-shrink-0" src="/assets/sitecritter-guide-mascot.webp" width="48" height="48" alt="" loading="lazy" decoding="async">
                <div class="small">
                    <ol class="mb-2 ps-3">
                        <li>Save the draft, then check the form in <?= $mode === 'edit' && $initialPreviewPreset === null ? 'Preview at the top of this page' : 'Responsive preview' ?>. Sample entries there do not create a Messages inbox record or send an email alert.</li>
                        <li>If the page is already public, visitors still see its previously published form. Saving edits or removing the form in the draft does not change the live page until you publish.</li>
                    </ol>
                    <?php if ($mode === 'create' || ($mode === 'edit' && $initialPreviewPreset !== null)): ?>
                        <a class="d-inline-flex align-items-center mb-2" style="min-height:44px" href="#section-preview">Go to Responsive preview</a>
                    <?php endif; ?>
                </div>
            </div>
        </details>

        <div class="row g-4">
            <div class="col-lg-4">
                <?php if ($mode === 'edit' && isset($access_editor)): ?>
                    <section class="card table-card mb-4 builder-page-access" aria-labelledby="builder-access-heading">
                        <div class="card-body">
                            <h2 class="h5" id="builder-access-heading">Page access</h2>
                            <?php if ($page['published_revision_id'] !== null || (bool) $page['is_published']): ?>
                                <p class="mb-0">This page has been published. Members-only access cannot replace an earlier public copy here.</p>
                            <?php else: ?>
                                <label class="form-label" for="builder-access-visibility">Who can see this?</label>
                                <select id="builder-access-visibility" class="form-select mb-3" name="access_visibility">
                                    <option value="everyone"<?= $access_editor['access_visibility'] === 'everyone' ? ' selected' : '' ?>>Everyone</option>
                                    <option value="members"<?= $access_editor['access_visibility'] === 'members' ? ' selected' : '' ?>>Members with an offer</option>
                                </select>
                                <label class="form-label" for="builder-access-offer">Offer draft</label>
                                <select id="builder-access-offer" class="form-select" name="access_offer" style="min-height:44px"
                                    aria-describedby="builder-offer-guide"<?= isset($draftErrors['access_offer']) ? ' aria-invalid="true"' : '' ?>>
                                    <option value="">Choose a saved offer</option>
                                    <?php foreach (($access_offers ?? []) as $offer): ?>
                                        <?php $choice = \App\Services\BuilderPageAccess::choice((int) $offer['id'], (int) $offer['revision']); ?>
                                        <option value="<?= e($choice) ?>"<?= $choice === $access_editor['access_offer'] ? ' selected' : '' ?>><?= e($offer['name']) ?> · version <?= (int) $offer['revision'] ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="form-text" id="builder-offer-guide">
                                    <?php if (isset($access_policy['offer_revision'])): ?>
                                        The last save used version <?= (int) $access_policy['offer_revision'] ?> of offer #<?= (int) $access_policy['offer_id'] ?>.
                                    <?php endif; ?>
                                    <?php if (($access_offers ?? []) === []): ?>
                                        <a target="_blank" rel="noopener noreferrer" href="/services/<?= (int) $service['id'] ?>/paid-access">Open Paid access in a new tab</a>
                                        to check for an offer that includes this page.
                                    <?php else: ?>
                                        <a target="_blank" rel="noopener noreferrer" href="/services/<?= (int) $service['id'] ?>/paid-access">Review offer terms in a new tab</a>
                                        before choosing an offer. If it changes while you edit, keep this tab open and
                                        <a target="_blank" rel="noopener noreferrer" href="/services/<?= (int) $service['id'] ?>/builder/pages/<?= (int) $page['id'] ?>#builder-access-visibility">check the latest choices in a new tab</a>.
                                    <?php endif; ?>
                                </p>
                                <label class="form-label mt-2" for="builder-access-copy">Message visitors can see</label>
                                <textarea id="builder-access-copy" class="form-control" name="access_visitor_copy" rows="3" maxlength="360"><?= e($access_editor['access_visitor_copy']) ?></textarea>
                                <p class="form-text">Members-only drafts are available for owner preview. Protected publishing is unavailable.</p>
                            <?php endif; ?>
                            <?php if (($access_policy ?? null) !== null): ?>
                                <nav class="d-flex flex-wrap gap-2" aria-label="Saved page access preview">
                                    <?php foreach (['visitor' => 'Visitor', 'pending' => 'Payment pending', 'active' => 'Active member'] as $state => $label): ?>
                                        <a class="btn btn-outline-primary d-inline-flex align-items-center" style="min-height:44px" target="_blank" rel="noreferrer" href="/services/<?= (int) $service['id'] ?>/builder/pages/<?= (int) $page['id'] ?>/preview?access_preview=<?= $state ?>"><?= $label ?></a>
                                    <?php endforeach; ?>
                                </nav>
                            <?php endif; ?>
                        </div>
                    </section>
                <?php endif; ?>

                <fieldset data-builder-legacy-content class="border-0 p-0 m-0" style="min-width:0"<?= $hasStack ? ' disabled hidden' : '' ?>>
                <div class="card table-card mb-4 builder-shortcuts legacy-builder-controls">
                    <div class="card-body">
                        <h2 class="h6 text-uppercase text-muted mb-3">Editor shortcuts</h2>
                        <div class="d-grid gap-2">
                            <?php if ($mode === 'edit' && $initialPreviewPreset !== null): ?>
                                <a class="btn btn-sm btn-outline-secondary text-start" href="#section-preview">Jump to responsive preview</a>
                            <?php endif; ?>
                            <a class="btn btn-sm btn-outline-secondary text-start" href="#section-hero">Jump to hero</a>
                            <a class="btn btn-sm btn-outline-secondary text-start" href="#section-content">Jump to content</a>
                            <a class="btn btn-sm btn-outline-secondary text-start" href="#section-features">Jump to features and gallery</a>
                            <a class="btn btn-sm btn-outline-secondary text-start" href="#section-form">Jump to contact form</a>
                        </div>
                    </div>
                </div>
                </fieldset>

                <fieldset data-builder-legacy-content class="border-0 p-0 m-0" style="min-width:0"<?= $hasStack ? ' disabled hidden' : '' ?>>
                <div class="card table-card mb-4 legacy-builder-controls">
                    <div class="card-body">
                        <h2 class="h5 mb-3">Visual Section Layout</h2>
                        <p class="text-muted small mb-3">Drag blocks or use the move buttons to reorder this page. Save the draft to update preview and publish output.</p>
                        <div class="list-group" id="section-layout-list">
                            <?php foreach ($orderedTypes as $type): ?>
                                <div class="list-group-item d-flex align-items-center justify-content-between section-layout-item" draggable="true" data-section-type="<?= e($type) ?>" data-section-label="<?= e($sectionLabels[$type] ?? ucfirst($type)) ?>">
                                    <span><?= e($sectionLabels[$type] ?? ucfirst($type)) ?></span>
                                    <div class="btn-group btn-group-sm" role="group" aria-label="Move <?= e($sectionLabels[$type] ?? ucfirst($type)) ?> section">
                                        <button type="button" class="btn btn-outline-secondary" data-section-move="up" aria-label="Move <?= e($sectionLabels[$type] ?? ucfirst($type)) ?> up">Up</button>
                                        <button type="button" class="btn btn-outline-secondary" data-section-move="down" aria-label="Move <?= e($sectionLabels[$type] ?? ucfirst($type)) ?> down">Down</button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <p class="visually-hidden" id="section-order-status" role="status" aria-live="polite"></p>
                    </div>
                </div>
                </fieldset>

                <div class="card table-card mb-4">
                    <div class="card-body">
                        <h2 class="h5 mb-3">Saved draft checks</h2>
                        <p data-draft-quality-stale class="text-muted small" hidden>These checks describe the draft loaded when this editor opened. Use the fresh saved copy above to review current quality checks.</p>
                        <div data-draft-quality-report>
                        <?php if ($mode === 'create' || !empty($draft_unsaved)): ?>
                            <p class="text-muted small mb-0">Checks are available after a successful save. Unsaved content has not been checked.</p>
                        <?php else: ?>
                        <p class="small text-body-secondary">Checks for <?= $savedRevisionNumber === null ? 'the saved draft' : 'saved revision ' . $savedRevisionNumber ?> loaded when this editor opened. Saving does not publish the page.</p>
                        <?php if ($qualityErrors === [] && $qualityWarnings === []): ?>
                            <p class="site-builder-quality-ok small mb-0">No content or layout issues were reported for this saved draft. Check the saved preview before publishing.</p>
                        <?php endif; ?>
                        <?php if ($qualityErrors !== []): ?>
                            <div class="alert alert-danger py-2 small mb-3">
                                <div class="fw-semibold mb-1">Publishing is currently blocked:</div>
                                <ul class="mb-0 ps-3">
                                    <?php foreach ($qualityErrors as $message): ?>
                                        <li><?= e((string) $message) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>
                        <?php if ($qualityWarnings !== []): ?>
                            <div class="alert alert-warning py-2 small mb-0">
                                <div class="fw-semibold mb-1">Recommended improvements:</div>
                                <ul class="mb-0 ps-3">
                                    <?php foreach ($qualityWarnings as $message): ?>
                                        <li><?= e((string) $message) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>
                        <?php endif; ?>
                        </div>
                    </div>
                </div>

                <?php if ($mode === 'edit'): ?>
                    <div class="card table-card">
                        <div class="card-body">
                            <h2 class="h5 mb-3" id="builder-revision-history" tabindex="-1">Revision history</h2>
                            <?php $restoreEnabled = empty($draft_unsaved) && ($access_policy ?? null) === null && (int) ($page['current_revision_id'] ?? 0) > 0; ?>
                            <?php if ($restoreEnabled): ?>
                                <?php if (!empty($canvasHasHistory)): ?>
                                    <button type="button" data-compare-page-history hidden aria-haspopup="dialog"
                                            class="btn btn-outline-primary mb-2" style="min-height:44px">Compare saved blocks</button>
                                <?php endif; ?>
                                <p class="small text-body-secondary" data-restore-explanation>Restore an earlier design as a new draft. The page address and live site stay the same.</p>
                                <p class="small text-body-secondary" data-restore-paused hidden>
                                    This list reflects the draft you opened.
                                    <a href="/services/<?= (int) $service['id'] ?>/builder/pages/<?= (int) $page['id'] ?>#builder-revision-history"
                                       target="_blank" rel="noopener noreferrer">Open the latest history in a new tab</a> to restore a full design.
                                </p>
                            <?php endif; ?>
                            <fieldset class="vstack gap-2" data-revision-actions aria-labelledby="builder-revision-history">
                                <?php foreach ($page['revisions'] as $revision): ?>
                                    <div class="border rounded p-2 bg-body-tertiary small d-flex flex-wrap gap-2 justify-content-between align-items-center">
                                        <span>Revision <?= e((string) $revision['revision_number']) ?></span>
                                        <span class="text-muted"><?= e((string) $revision['created_at']) ?></span>
                                        <?php if ($restoreEnabled && (int) $revision['id'] !== (int) $page['current_revision_id']): ?>
                                            <a class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center" style="min-height:44px"
                                               target="_blank" rel="noopener" aria-label="Preview revision <?= e((string) $revision['revision_number']) ?> in a new tab"
                                               href="/services/<?= e((string) $service['id']) ?>/builder/pages/<?= e((string) $page['id']) ?>/preview?history_revision=<?= e((string) $revision['id']) ?>">Preview</a>
                                            <button class="btn btn-outline-secondary btn-sm" type="submit" form="builder-revision-restore-form"
                                                    name="source_revision" value="<?= e((string) $revision['id']) ?>"
                                                    aria-label="Restore revision <?= e((string) $revision['revision_number']) ?> as draft"
                                                    style="min-height:44px">Restore as draft</button>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </fieldset>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <div class="col-lg-8">
                <?php if ($mode === 'edit' && $initialPreviewPreset !== null): ?>
                    <section class="card table-card mb-4" id="section-preview" aria-labelledby="builder-preview-heading" tabindex="-1">
                        <div class="card-body">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                <h2 class="h5 mb-0" id="builder-preview-heading">Responsive preview</h2>
                                <div id="builder-preview-device-controls" hidden>
                                <div class="btn-group" role="group" aria-label="Preview viewport">
                                    <?php foreach ($previewViewports as $preset): ?>
                                        <?php
                                            $isActivePreset = (string) $preset['id'] === (string) $initialPreviewPreset['id'];
                                        ?>
                                        <button
                                            type="button"
                                            class="btn btn-outline-secondary btn-sm preview-viewport-btn<?= $isActivePreset ? ' active' : '' ?>"
                                            aria-pressed="<?= $isActivePreset ? 'true' : 'false' ?>"
                                            data-preview-id="<?= e((string) $preset['id']) ?>"
                                            data-preview-width="<?= e((string) $preset['width']) ?>"
                                            data-preview-height="<?= e((string) $preset['height']) ?>"
                                        ><?= e((string) $preset['label']) ?></button>
                                    <?php endforeach; ?>
                                </div>
                                </div>
                            </div>
                            <p class="text-muted small mb-2">This preview shows your last saved draft.<span id="builder-preview-device-guidance" hidden> Switch device sizes to check text and images.</span></p>
                            <p class="small mb-2" data-preview-warning<?= empty($draft_unsaved) ? ' hidden' : '' ?>>Unsaved edits are not included. Save your draft before reviewing it for publication.</p>
                            <div class="builder-preview-options">
                                <a href="/services/<?= (int) $service['id'] ?>/builder/pages/<?= (int) $page['id'] ?>/preview" target="_blank" rel="noopener noreferrer">Open saved draft preview (new tab)</a>
                                <button class="btn btn-outline-secondary btn-sm" type="button" id="builder-preview-zoom" hidden>Actual size</button>
                            </div>
                            <div class="builder-preview-shell">
                                <div class="builder-preview-stage" id="builder-preview-stage" style="width: <?= e((string) $initialPreviewPreset['width']) ?>px;">
                                    <iframe
                                        class="builder-preview-frame"
                                        src="/services/<?= e((string) $service['id']) ?>/builder/pages/<?= e((string) $page['id']) ?>/preview?embedded=1"
                                        loading="lazy"
                                        title="Page preview"
                                        style="height: <?= e((string) $initialPreviewPreset['height']) ?>px;"
                                    ></iframe>
                                </div>
                            </div>
                            <div class="small text-muted mt-2 mb-0" id="builder-preview-meta" role="status">
                                Viewport: <?= e((string) $initialPreviewPreset['width']) ?>px x <?= e((string) $initialPreviewPreset['height']) ?>px
                            </div>
                            <div class="builder-preview-next">
                                <p class="small mb-0">Check the whole website next. Opening review doesn’t publish anything.</p>
                                <a class="btn btn-primary" data-preview-review<?= !empty($draft_unsaved) ? ' hidden' : '' ?> href="/services/<?= (int) $service['id'] ?>/builder/releases">Review saved website</a>
                                <a class="btn btn-outline-secondary" href="#builder-page-identity">Back to editing</a>
                            </div>
                        </div>
                    </section>
                <?php elseif ($mode === 'create'): ?>
                    <div class="card table-card mb-4" id="section-preview">
                        <div class="card-body">
                            <h2 class="h5 mb-2">Responsive preview</h2>
                            <p class="text-muted small">Create your draft to see it on mobile, tablet and desktop. You can keep editing before publishing.</p>
                            <a class="btn btn-outline-primary" href="#builder-save-button">Go to Create page</a>
                        </div>
                    </div>
                <?php endif; ?>

                <fieldset data-builder-legacy-content class="border-0 p-0 m-0" style="min-width:0"<?= $hasStack ? ' disabled hidden' : '' ?>>
                <div class="card table-card mb-4 legacy-builder-controls" id="section-hero">
                    <div class="card-body">
                        <h2 class="h5 mb-3">Hero section</h2>

                        <div class="mb-3">
                            <label class="form-label" for="hero_heading">Headline</label>
                            <input
                                class="form-control"
                                type="text"
                                id="hero_heading"
                                name="hero_heading"
                                value="<?= e((string) $editor['hero_heading']) ?>"
                                data-soft-limit="72"
                                data-hard-limit="96"
                            >
                            <div class="form-text d-flex justify-content-between">
                                <span>Best under 72 characters for mobile wrapping.</span>
                                <span class="field-counter" data-counter-for="hero_heading"></span>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="hero_subheading">Subheading</label>
                            <input
                                class="form-control"
                                type="text"
                                id="hero_subheading"
                                name="hero_subheading"
                                value="<?= e((string) $editor['hero_subheading']) ?>"
                                data-soft-limit="160"
                                data-hard-limit="220"
                            >
                            <div class="form-text d-flex justify-content-between">
                                <span>Best under 160 characters for above-the-fold clarity.</span>
                                <span class="field-counter" data-counter-for="hero_subheading"></span>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="builder-hero-body">Hero body</label>
                            <textarea class="form-control" id="builder-hero-body" name="hero_body" rows="4"><?= e((string) $editor['hero_body']) ?></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="hero_image_url">Hero image URL</label>
                            <input class="form-control" type="text" id="hero_image_url" name="hero_image_url" value="<?= e((string) $editor['hero_image_url']) ?>">
                            <?php if (!isset($_SESSION[\App\Services\CustomerSupportGrants::SESSION_KEY])): ?><a class="site-link" href="/services/<?= e((string) $service['id']) ?>/media" target="_blank" rel="noopener" data-media-picker data-media-service="<?= e((string) $service['id']) ?>" data-media-input="hero_image_url">Choose or upload an image (new tab)</a><?php endif; ?>
                            <div class="form-text">Paste a media-library path like <code>/uploads/service-1/example.jpg</code> or a full URL.</div>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label" for="button_label">Button label</label>
                                <input
                                    class="form-control"
                                    type="text"
                                    id="button_label"
                                    name="button_label"
                                    value="<?= e((string) $editor['button_label']) ?>"
                                    data-soft-limit="22"
                                    data-hard-limit="26"
                                >
                                <div class="form-text d-flex justify-content-between">
                                    <span>Optional. Use a short label and add a destination.</span>
                                    <span class="field-counter" data-counter-for="button_label"></span>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="button_url">Button URL</label>
                                <input class="form-control" type="text" id="button_url" name="button_url" value="<?= e((string) $editor['button_url']) ?>">
                            </div>
                        </div>
                    </div>
                </div>
                </fieldset>

                <fieldset data-builder-legacy-content class="border-0 p-0 m-0" style="min-width:0"<?= $hasStack ? ' disabled hidden' : '' ?>>
                <div class="card table-card mb-4 legacy-builder-controls" id="section-content">
                    <div class="card-body">
                        <h2 class="h5 mb-3">Content section</h2>
                        <div class="mb-3">
                            <label class="form-label" for="builder-content-heading">Section heading</label>
                            <input class="form-control" id="builder-content-heading" type="text" name="content_heading" value="<?= e((string) $editor['content_heading']) ?>">
                        </div>
                        <div class="mb-0">
                            <label class="form-label" for="builder-content-body">Content body</label>
                            <textarea class="form-control" id="builder-content-body" name="content_body" rows="7"><?= e((string) $editor['content_body']) ?></textarea>
                        </div>
                    </div>
                </div>
                </fieldset>

                <fieldset data-builder-legacy-content class="border-0 p-0 m-0" style="min-width:0"<?= $hasStack ? ' disabled hidden' : '' ?>>
                <div class="card table-card legacy-builder-controls" id="section-features">
                    <div class="card-body">
                        <h2 class="h5 mb-3">Features and gallery</h2>
                        <div class="mb-3">
                            <label class="form-label" for="builder-features-heading">Features heading</label>
                            <input class="form-control" id="builder-features-heading" type="text" name="features_heading" value="<?= e((string) $editor['features_heading']) ?>">
                        </div>
                        <div class="mb-4">
                            <label class="form-label" for="features_items">Feature items</label>
                            <textarea class="form-control" id="features_items" name="features_items" rows="6" aria-describedby="builder-feature-items-help"><?= e((string) $editor['features_items']) ?></textarea>
                            <div class="form-text d-flex justify-content-between" id="builder-feature-items-help">
                                <span>One item per line. Best between 2 and 6 items.</span>
                                <span id="features_items_counter"></span>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="builder-gallery-heading">Gallery heading</label>
                            <input class="form-control" id="builder-gallery-heading" type="text" name="gallery_heading" value="<?= e((string) $editor['gallery_heading']) ?>">
                        </div>
                        <div class="mb-4">
                            <label class="form-label" for="gallery_images">Gallery image URLs</label>
                            <textarea class="form-control" id="gallery_images" name="gallery_images" rows="5" aria-describedby="builder-gallery-images-help"><?= e((string) $editor['gallery_images']) ?></textarea>
                            <?php if (!isset($_SESSION[\App\Services\CustomerSupportGrants::SESSION_KEY])): ?><a class="site-link" href="/services/<?= e((string) $service['id']) ?>/media" target="_blank" rel="noopener" data-media-picker data-media-service="<?= e((string) $service['id']) ?>" data-media-input="gallery_images" data-media-multiple="true">Add from Media (new tab)</a><?php endif; ?>
                            <div class="form-text" id="builder-gallery-images-help">One image path or URL per line. Upload images in the media library, then paste the stored paths here.</div>
                        </div>
                        <div class="alert alert-light border small">
                            <div class="fw-semibold mb-2">Available uploaded assets</div>
                            <?php if (!$website['assets']): ?>
                                <div class="text-muted">No assets uploaded yet.</div>
                            <?php endif; ?>
                            <?php foreach ($website['assets'] as $asset): ?>
                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 border rounded p-2 mb-2 bg-body-tertiary">
                                    <code class="text-body"><?= e($asset['public_path']) ?></code>
                                    <div class="btn-group btn-group-sm" role="group" aria-label="Asset quick actions">
                                        <button type="button" class="btn btn-outline-secondary builder-asset-btn" data-asset-action="hero" data-asset-path="<?= e($asset['public_path']) ?>">Use as hero</button>
                                        <button type="button" class="btn btn-outline-secondary builder-asset-btn" data-asset-action="gallery" data-asset-path="<?= e($asset['public_path']) ?>">Add to gallery</button>
                                        <button type="button" class="btn btn-outline-secondary builder-asset-btn" data-asset-action="copy" data-asset-path="<?= e($asset['public_path']) ?>">Copy path</button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="builder-image-search-panel border rounded p-3 site-builder-inset bg-body-tertiary">
                            <h3 class="h6 mb-2">Pixabay image search</h3>
                            <div class="row g-2 align-items-end mb-3">
                                <div class="col-md-9">
                                    <label class="form-label form-label-sm" for="pixabay_q">Search query</label>
                                    <input class="form-control form-control-sm" id="pixabay_q" name="pixabay_q" form="builder-image-search" type="search" value="<?= e($pixabayQuery) ?>" placeholder="e.g. office desk, bakery storefront">
                                </div>
                                <div class="col-md-3">
                                    <button class="btn btn-sm btn-outline-primary w-100" type="submit" form="builder-image-search">Search</button>
                                </div>
                            </div>
                            <p class="small text-muted">Search reloads this editor. Save your draft first to keep any edits.</p>

                            <?php if (!$pixabayEnabled): ?>
                                <div class="small text-muted mb-0">
                                    Image search is unavailable. You can keep editing your page and use images already in this website’s media library.
                                    <?php if (!isset($_SESSION[\App\Services\CustomerSupportGrants::SESSION_KEY])): ?>
                                        <a class="site-link mt-2" href="/services/<?= (int) $service['id'] ?>/media" target="_blank" rel="noopener noreferrer">Choose or upload an image in Media (new tab)</a>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <?php if ($pixabayError): ?>
                                <div class="alert alert-warning small py-2 mb-3"><?= e($pixabayError) ?></div>
                            <?php endif; ?>

                            <?php if ($pixabayResults !== []): ?>
                                <div class="row g-3">
                                    <?php foreach ($pixabayResults as $result): ?>
                                        <?php
                                            $resultUrl = (string) ($result['url'] ?? '');
                                            $previewUrl = trim((string) ($result['preview_url'] ?? '')) ?: $resultUrl;
                                        ?>
                                        <?php if ($resultUrl === ''): ?>
                                            <?php continue; ?>
                                        <?php endif; ?>
                                        <div class="col-md-6">
                                            <div class="border rounded p-2 h-100 d-flex flex-column gap-2">
                                                <?php if ($previewUrl !== ''): ?>
                                                    <img src="<?= e($previewUrl) ?>" alt="<?= e((string) ($result['tags'] ?? 'Pixabay image')) ?>" class="img-fluid rounded pixabay-preview-image">
                                                <?php endif; ?>
                                                <div class="small text-muted">
                                                    <div class="fw-semibold text-body"><?= e((string) ($result['tags'] ?? 'Pixabay image')) ?></div>
                                                    <div>By <?= e((string) ($result['user'] ?? 'Pixabay contributor')) ?></div>
                                                </div>
                                                <div class="btn-group btn-group-sm mt-auto" role="group" aria-label="Pixabay image quick actions">
                                                    <button type="button" class="btn btn-outline-secondary builder-asset-btn" data-asset-action="hero" data-asset-path="<?= e($resultUrl) ?>">Use as hero</button>
                                                    <button type="button" class="btn btn-outline-secondary builder-asset-btn" data-asset-action="gallery" data-asset-path="<?= e($resultUrl) ?>">Add to gallery</button>
                                                    <a class="btn btn-outline-secondary" href="<?= e((string) ($result['page_url'] ?? 'https://pixabay.com')) ?>" target="_blank" rel="noreferrer">Open</a>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php elseif ($pixabayEnabled && $pixabayQuery !== '' && !$pixabayError): ?>
                                <div class="small text-muted">No Pixabay images found for this query. Try broader search terms.</div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                </fieldset>

                <fieldset data-builder-legacy-content class="border-0 p-0 m-0" style="min-width:0"<?= $hasStack ? ' disabled hidden' : '' ?>>
                <div class="card table-card mt-4 legacy-builder-controls" id="section-form">
                    <div class="card-body">
                        <h2 class="h5 mb-3">Contact form</h2>
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" name="form_enabled" id="form_enabled" value="1" <?= $editor['form_enabled'] ? 'checked' : '' ?>>
                            <label class="form-check-label" for="form_enabled">Show contact form on this page</label>
                        </div>
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label" for="form_layout">Layout</label>
                                <select class="form-select" id="form_layout" name="form_layout" aria-describedby="form-layout-help<?= isset($draftErrors['form_layout']) ? ' form-layout-error' : '' ?>" <?= isset($draftErrors['form_layout']) ? 'aria-invalid="true"' : '' ?>>
                                    <option value="split" <?= ($editor['form_layout'] ?? 'split') !== 'stacked' ? 'selected' : '' ?>>Beside the introduction</option>
                                    <option value="stacked" <?= ($editor['form_layout'] ?? null) === 'stacked' ? 'selected' : '' ?>>Below the introduction</option>
                                </select>
                                <div class="form-text" id="form-layout-help">On narrow screens the form always appears below the introduction.</div>
                                <?php if (isset($draftErrors['form_layout'])): ?>
                                    <div class="invalid-feedback d-block" id="form-layout-error"><?= e((string) $draftErrors['form_layout']) ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="form_phone">Phone field</label>
                                <select class="form-select" id="form_phone" name="form_phone" <?= isset($draftErrors['form_phone']) ? 'aria-invalid="true" aria-describedby="form-phone-error"' : '' ?>>
                                    <option value="optional" <?= ($editor['form_phone'] ?? 'optional') !== 'hidden' ? 'selected' : '' ?>>Show as optional</option>
                                    <option value="hidden" <?= ($editor['form_phone'] ?? null) === 'hidden' ? 'selected' : '' ?>>Hide phone field</option>
                                </select>
                                <?php if (isset($draftErrors['form_phone'])): ?>
                                    <div class="invalid-feedback d-block" id="form-phone-error"><?= e((string) $draftErrors['form_phone']) ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="form_heading">Form heading</label>
                            <input class="form-control" type="text" id="form_heading" name="form_heading" value="<?= e((string) $editor['form_heading']) ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="form_intro">Intro text</label>
                            <textarea class="form-control" id="form_intro" name="form_intro" rows="4"><?= e((string) $editor['form_intro']) ?></textarea>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label" for="form_submit_label">Submit button label</label>
                                <input class="form-control" type="text" id="form_submit_label" name="form_submit_label" value="<?= e((string) $editor['form_submit_label']) ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="form_success_message">Confirmation message</label>
                                <input class="form-control" type="text" id="form_success_message" name="form_success_message" value="<?= e((string) $editor['form_success_message']) ?>">
                            </div>
                        </div>
                        <p class="form-text mt-3 mb-0">Published forms send submissions to this website’s Messages inbox. You can fill in the preview without sending anything.</p>
                        <?php if ($sectionLibraryAllowed && \App\View\SiteNavigationView::isDirectVisit($authUser ?? null)): ?>
                            <p class="form-text mb-0">Email alerts are optional.
                                <a class="d-inline-flex align-items-center" style="min-height:44px" href="/services/<?= (int) $service['id'] ?>/forms/email-settings" target="_blank" rel="noopener noreferrer">Review email alerts in a new tab</a>
                            </p>
                        <?php endif; ?>
                        <button class="btn btn-outline-primary mt-2" style="min-height:44px" type="submit"><?= $mode === 'create' ? 'Create page' : 'Save draft' ?></button>
                    </div>
                </div>
                </fieldset>
            </div>
        </div>
    </form>
    <?php if (!empty($restoreEnabled)): ?>
        <form id="builder-revision-restore-form" method="post" action="/services/<?= e((string) $service['id']) ?>/builder/pages/<?= e((string) $page['id']) ?>/revisions/restore">
            <?= csrf_input() ?>
            <input type="hidden" name="expected_revision" value="<?= e((string) $page['current_revision_id']) ?>">
        </form>
    <?php endif; ?>
</div>

<style>
    .builder-action-bar {
        position: sticky;
        top: 0.65rem;
        z-index: 20;
    }
    /* A wrapped toolbar can cover recovery steps and native page controls. */
    #builder-editor-form:not([data-save-ready]) .builder-action-bar,
    .builder-authoring [data-draft-paused="true"] .builder-action-bar {
        position: static;
    }
    .builder-authoring [data-draft-paused="true"] #builder-draft-feedback {
        padding-inline: min(1rem, 4vw);
    }
    .builder-authoring [data-draft-paused="true"] #builder-draft-feedback a {
        padding-inline: min(.75rem, 3vw);
        text-wrap: balance;
    }
    .draft-change-review::backdrop {
        background: rgb(12 12 20 / .68);
    }
    .draft-change-review {
        overscroll-behavior: contain;
        overflow-wrap: anywhere;
    }
    .draft-change-review #draft-review-title {
        flex: 1 1 8rem;
        font-size: clamp(1rem, 4.75vw, 1.2rem);
        line-height: 1.25;
    }
    .draft-change-review .draft-keep {
        display: inline-flex;
        align-items: center;
        gap: .7rem;
    }
    .draft-change-review .draft-keep::after {
        content: "";
        inline-size: .55rem;
        block-size: .55rem;
        flex-shrink: 0;
        border: solid currentColor;
        border-width: 0 2px 2px 0;
        transform: translateY(-.12rem) rotate(45deg);
    }
    .draft-change-review .draft-keep[aria-expanded=true]::after {
        transform: translateY(.12rem) rotate(225deg);
    }
    .draft-writing-panel {
        background: var(--bs-tertiary-bg);
        border: 1px solid var(--bs-border-color);
        padding: min(1rem, 3vw);
    }
    .draft-change-review .btn {
        max-inline-size: 100%;
        min-inline-size: 0;
        white-space: normal;
    }
    .draft-change-review textarea {
        white-space: pre-wrap;
        max-block-size: 37dvh;
        line-height: 1.55;
    }
    .draft-change-review :is(a,button,summary,textarea):focus-visible {
        outline: 2px solid var(--dash-action, currentColor);
        box-shadow: none;
        outline-offset: 2px;
    }
    @media (forced-colors: active) {
        .draft-change-review :is(a,button,summary,textarea):focus-visible {
            outline-color: Highlight;
        }
    }
    #builder-editor-form .builder-page-access .card-body {
        padding-inline: min(1rem, 4vw);
        overflow-wrap: anywhere;
    }
    .builder-page-access .form-select {
        min-width: 0;
        padding-inline: min(.75rem, 2vw) 1.5rem;
        background-position: right .4rem center;
        white-space: normal;
    }
    .builder-shortcuts {
        position: sticky;
        top: 5.2rem;
        z-index: 10;
    }
    .section-layout-item {
        cursor: grab;
        user-select: none;
    }
    .section-layout-item:active {
        cursor: grabbing;
    }
    .section-layout-item.dragging {
        opacity: 0.55;
    }
    .builder-authoring #section-preview { scroll-margin-top: 7rem; }
    .builder-preview-options, .builder-preview-next {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: .5rem .85rem;
    }
    .builder-preview-options { justify-content: space-between; margin-bottom: .8rem; font-size: .9rem; }
    .builder-preview-next { margin-top: 1rem; border-top: 1px solid var(--dash-edge); padding-top: 1rem; }
    .builder-preview-next p { flex: 1 0 100%; color: var(--dash-muted); }
    .builder-authoring :is(#section-preview, #builder-draft-feedback) :is(a,button):not([hidden]) {
        min-height: 44px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        max-width: 100%;
        white-space: normal;
        overflow-wrap: anywhere;
    }
    .builder-authoring [data-preview-warning] {
        color: var(--dash-warning-ink);
        background: var(--dash-warning-paper);
        padding: .75rem;
        border-radius: .5rem;
    }
    .builder-preview-shell {
        overflow-x: auto;
        background-color: var(--dash-subtle);
        background-image: radial-gradient(var(--dash-edge) 1px, transparent 1px);
        background-size: 14px 14px;
        border-radius: .85rem;
        padding-block: .85rem;
    }
    .builder-preview-stage {
        box-sizing: content-box;
        margin: 0 auto;
        border: 1px solid var(--dash-edge);
        border-radius: .55rem;
        overflow: hidden;
        background: #ffffff;
        box-shadow: 0 20px 40px rgba(15, 23, 42, 0.08);
    }
    .builder-preview-frame {
        display: block;
        width: 100%;
        height: min(72vh, 820px);
        transform-origin: top left;
        max-width: none;
        border: 0;
        background: #ffffff;
    }
    .builder-authoring #section-preview .preview-viewport-btn.active {
        color: var(--dash-on-action);
        background-color: var(--dash-action);
        border-color: var(--dash-action);
    }
    .field-counter {
        font-variant-numeric: tabular-nums;
    }
    .field-counter.is-soft {
        color: #b45309;
        font-weight: 600;
    }
    .field-counter.is-hard {
        color: #b91c1c;
        font-weight: 700;
    }
    #features_items_counter.is-over {
        color: #b45309;
        font-weight: 600;
    }
    .pixabay-preview-image {
        width: 100%;
        aspect-ratio: 4 / 3;
        object-fit: cover;
    }
    @media (max-width: 991.98px) {
        .builder-action-bar,
        .builder-shortcuts {
            position: static;
        }
    }
</style>

<script>
    (function () {
        const list = document.getElementById('section-layout-list');
        const input = document.getElementById('section_order');
        if (!list || !input) {
            return;
        }

        let dragging = null;
        const announcement = document.getElementById('section-order-status');

        const syncOrder = () => {
            const items = Array.from(list.querySelectorAll('[data-section-type]'));
            const order = items
                .map((item) => item.getAttribute('data-section-type'))
                .filter((value) => typeof value === 'string' && value.length > 0);
            const value = order.join(',');
            if (input.value !== value) {
                input.value = value;
                input.dispatchEvent(new Event('input', { bubbles: true }));
            }
            items.forEach((item, index) => {
                item.querySelectorAll('[data-section-move]').forEach((button) => {
                    button.disabled = button.getAttribute('data-section-move') === 'up'
                        ? index === 0
                        : index === items.length - 1;
                });
            });
        };

        const announcePosition = (item) => {
            if (announcement) {
                const items = Array.from(list.querySelectorAll('[data-section-type]'));
                announcement.textContent = item.getAttribute('data-section-label')
                    + ' moved to position ' + (items.indexOf(item) + 1) + ' of ' + items.length + '.';
            }
        };

        const getDropTarget = (container, y) => {
            const items = [...container.querySelectorAll('.section-layout-item:not(.dragging)')];
            let closest = null;
            let closestOffset = Number.NEGATIVE_INFINITY;

            items.forEach((item) => {
                const box = item.getBoundingClientRect();
                const offset = y - box.top - box.height / 2;
                if (offset < 0 && offset > closestOffset) {
                    closestOffset = offset;
                    closest = item;
                }
            });

            return closest;
        };

        list.querySelectorAll('.section-layout-item').forEach((item) => {
            item.querySelectorAll('[data-section-move]').forEach((button) => {
                button.addEventListener('click', () => {
                    const items = Array.from(list.querySelectorAll('[data-section-type]'));
                    const index = items.indexOf(item);
                    const moveUp = button.getAttribute('data-section-move') === 'up';
                    const target = items[index + (moveUp ? -1 : 1)];
                    if (!target) {
                        return;
                    }
                    if (moveUp) {
                        list.insertBefore(item, target);
                    } else {
                        list.insertBefore(target, item);
                    }
                    syncOrder();
                    announcePosition(item);
                    // Keep keyboard focus on an enabled control at either end.
                    const controls = Array.from(item.querySelectorAll('[data-section-move]'));
                    const focusTarget = button.disabled ? controls.find((control) => !control.disabled) : button;
                    if (focusTarget) {
                        focusTarget.focus();
                    }
                });
            });
            item.addEventListener('dragstart', () => {
                dragging = item;
                item.classList.add('dragging');
            });

            item.addEventListener('dragend', () => {
                item.classList.remove('dragging');
                dragging = null;
                syncOrder();
                announcePosition(item);
            });
        });

        list.addEventListener('dragover', (event) => {
            event.preventDefault();
            if (!dragging) {
                return;
            }

            const after = getDropTarget(list, event.clientY);
            if (!after) {
                list.appendChild(dragging);
                return;
            }

            if (after !== dragging) {
                list.insertBefore(dragging, after);
            }
        });

        syncOrder();
    })();

    (function () {
        const stage = document.getElementById('builder-preview-stage');
        const meta = document.getElementById('builder-preview-meta');
        const frame = stage?.querySelector('iframe');
        const controls = document.getElementById('builder-preview-device-controls');
        const guidance = document.getElementById('builder-preview-device-guidance');
        const buttons = Array.from(controls?.querySelectorAll('.preview-viewport-btn') || []);

        if (!stage || !meta || !frame || !controls || buttons.length === 0) {
            return;
        }

        const shell = stage.parentElement;
        const zoom = document.getElementById('builder-preview-zoom');
        let actualSize = false;
        let selected = buttons.find(button => button.classList.contains('active')) || buttons[0];
        const applyPreset = (button) => {
            const currentFrame = stage.querySelector('iframe');
            const width = Number.parseInt(button.getAttribute('data-preview-width') || '0', 10);
            const height = Number.parseInt(button.getAttribute('data-preview-height') || '0', 10);

            if (!currentFrame || !Number.isFinite(width) || width < 1 || !Number.isFinite(height) || height < 1) {
                return;
            }

            selected = button;
            const available = Math.max(1, shell.clientWidth - 2);
            if (available >= width) actualSize = false;
            const scale = actualSize || !zoom ? 1 : Math.min(1, available / width);
            stage.style.width = Math.floor(width * scale) + 'px';
            stage.style.height = Math.ceil(height * scale) + 'px';
            currentFrame.style.width = width + 'px';
            currentFrame.style.height = height + 'px';
            currentFrame.style.transform = 'scale(' + scale + ')';
            if (zoom) {
                zoom.hidden = available >= width;
                zoom.textContent = actualSize ? 'Fit to panel' : 'Actual size';
            }
            const dimensions = 'Viewport: ' + width + 'px x ' + height + 'px';
            if (meta.textContent !== dimensions) meta.textContent = dimensions;

            buttons.forEach((item) => {
                item.classList.toggle('active', item === button);
                item.setAttribute('aria-pressed', String(item === button));
            });
        };

        buttons.forEach((button) => {
            button.addEventListener('click', () => {
                actualSize = false;
                shell.scrollLeft = 0;
                applyPreset(button);
            });
        });

        zoom?.addEventListener('click', () => {
            actualSize = !actualSize;
            shell.scrollLeft = 0;
            applyPreset(selected);
        });
        applyPreset(selected);
        if (window.ResizeObserver) {
            // Scaling the preview also changes the shell's height. React only
            // to width changes and write the new size outside observer delivery.
            let width = shell.clientWidth;
            const observer = new ResizeObserver(() => {
                if (shell.clientWidth === width) return;
                width = shell.clientWidth;
                requestAnimationFrame(() => applyPreset(selected));
            });
            observer.observe(shell);
        } else {
            window.addEventListener('resize', () => applyPreset(selected));
        }
        controls.hidden = false;
        if (guidance) guidance.hidden = false;
    })();

    (function () {
        const form = document.getElementById('builder-editor-form');
        const saveStatus = document.getElementById('builder-save-status');
        const saveButton = document.getElementById('builder-save-button');
        const refreshControls = document.getElementById('builder-preview-refresh-controls');
        const refreshButton = document.getElementById('builder-preview-refresh');
        const previewFrame = document.querySelector('.builder-preview-frame');
        const heroImageInput = document.getElementById('hero_image_url');
        const galleryInput = document.getElementById('gallery_images');
        const featureItems = document.getElementById('features_items');

        if (!form) {
            return;
        }

        const prepared = form.dataset?.preparedHomepage === 'true' || form.dataset?.preparedPhotos === 'true';
        let dirty = prepared || form.dataset?.unsaved === 'true';
        let submitting = false;
        const editingControls = Array.from(form.querySelectorAll('input, textarea, select'));

        const setSaveState = (state) => {
            if (!saveStatus) {
                return;
            }

            if (state === 'dirty') {
                saveStatus.className = 'badge text-bg-warning';
                saveStatus.textContent = 'Unsaved changes';
                const warning = form.querySelector('[data-preview-warning]');
                const review = form.querySelector('[data-preview-review]');
                if (warning) warning.hidden = false;
                if (review) review.hidden = true;
                return;
            }

            if (state === 'saving') {
                saveStatus.className = 'badge text-bg-info';
                saveStatus.textContent = saveStatus.dataset.savingLabel;
            }
        };

        const markDirty = () => {
            if (form.dataset?.inlineActive === 'true' || submitting) {
                return;
            }

            // Hand edits made during an enhancement download to its own guard.
            if (form.dataset) form.dataset.unsaved = 'true';
            if (!dirty) {
                dirty = true;
                setSaveState('dirty');
            }
        };

        if (dirty) {
            setSaveState('dirty');
        }

        // Guard personalized text immediately. Let the deferred studio handle #design
        // before flagging these fields as edited in its save indicator.
        if (prepared) document.addEventListener('DOMContentLoaded', markDirty, {once: true});
        form.addEventListener('builder:block-change', markDirty);

        // Section order is a hidden field changed by drag and move controls.
        const sectionOrderInput = document.getElementById('section_order');
        if (sectionOrderInput) {
            sectionOrderInput.addEventListener('input', markDirty);
        }

        editingControls.forEach((control) => {
            if (!(control instanceof HTMLInputElement || control instanceof HTMLTextAreaElement || control instanceof HTMLSelectElement)) {
                return;
            }

            // Discovery fields never change a page. Insertion dispatches builder:block-change.
            if (control.type === 'hidden' || control.form !== form || control.closest('[data-palette], [data-outline-search]')) {
                return;
            }

            control.addEventListener('input', markDirty);
            control.addEventListener('change', markDirty);
        });

        form.addEventListener('submit', () => {
            if (form.dataset?.inlineActive === 'true') return;
            submitting = true;
            dirty = false;
            setSaveState('saving');

            if (saveButton) {
                saveButton.setAttribute('disabled', 'disabled');
            }
        });

        window.addEventListener('beforeunload', (event) => {
            if (form.dataset?.inlineActive === 'true' || !dirty || submitting) {
                return;
            }

            event.preventDefault();
            event.returnValue = '';
        });

        document.addEventListener('keydown', (event) => {
            if (!(event.ctrlKey || event.metaKey)) {
                return;
            }

            if (event.key.toLowerCase() !== 's') {
                return;
            }

            if (event.defaultPrevented) return;
            event.preventDefault();

            // A dialog owns its own shortcuts. Focus can temporarily fall back to
            // the body when a focused control disappears or becomes disabled.
            if (!submitting && !document.querySelector('dialog:modal')) {
                form.requestSubmit();
            }
        });

        // Only promise live edit tracking and keyboard saving once both are wired.
        if (saveStatus && !dirty && form.dataset?.inlineDraft === 'true') {
            saveStatus.textContent = 'All changes saved';
        }
        const shortcut = document.getElementById('builder-save-shortcut');
        if (shortcut) shortcut.hidden = false;
        if (form.dataset) form.dataset.saveReady = 'true';

        if (refreshControls && refreshButton && previewFrame instanceof HTMLIFrameElement) {
            const refreshPreview = (revision) => {
                const current = document.querySelector('.builder-preview-frame');
                if (!(current instanceof HTMLIFrameElement)) return;
                const next = current.cloneNode(false);
                if (!(next instanceof HTMLIFrameElement)) return;
                const source = previewFrame.getAttribute('src');
                next.src = revision ? source + '&reviewed_revision=' + encodeURIComponent(revision) : source;
                next.loading = revision ? 'lazy' : 'eager';
                current.replaceWith(next);
            };
            refreshButton.addEventListener('click', () => refreshPreview());
            form.addEventListener('builder:draft-saved', event => refreshPreview(event.detail.revision));
            refreshControls.hidden = false;
        }

        const counterTargets = [
            { inputId: 'hero_heading', soft: 72, hard: 96 },
            { inputId: 'hero_subheading', soft: 160, hard: 220 },
            { inputId: 'button_label', soft: 22, hard: 26 },
        ];

        const updateCounter = (target) => {
            const input = document.getElementById(target.inputId);
            const counter = document.querySelector('[data-counter-for="' + target.inputId + '"]');

            if (!(input instanceof HTMLInputElement) || !(counter instanceof HTMLElement)) {
                return;
            }

            const length = input.value.trim().length;
            counter.classList.remove('is-soft', 'is-hard');
            counter.textContent = length + ' chars';

            if (length > target.hard) {
                counter.classList.add('is-hard');
                return;
            }

            if (length > target.soft) {
                counter.classList.add('is-soft');
            }
        };

        counterTargets.forEach((target) => {
            const input = document.getElementById(target.inputId);
            if (!(input instanceof HTMLInputElement)) {
                return;
            }

            input.addEventListener('input', () => updateCounter(target));
            updateCounter(target);
        });

        const featureCounter = document.getElementById('features_items_counter');
        if (featureItems instanceof HTMLTextAreaElement && featureCounter instanceof HTMLElement) {
            const updateFeatures = () => {
                const lines = featureItems.value
                    .split(/\r\n|\r|\n/)
                    .map((line) => line.trim())
                    .filter((line) => line.length > 0);

                featureCounter.textContent = lines.length + ' items';
                featureCounter.classList.toggle('is-over', lines.length > 6);
            };

            featureItems.addEventListener('input', updateFeatures);
            updateFeatures();
        }

        const assetButtons = Array.from(document.querySelectorAll('.builder-asset-btn'));
        const appendGalleryPath = (path) => {
            if (!(galleryInput instanceof HTMLTextAreaElement)) {
                return;
            }

            const lines = galleryInput.value
                .split(/\r\n|\r|\n/)
                .map((line) => line.trim())
                .filter((line) => line.length > 0);

            if (!lines.includes(path)) {
                lines.push(path);
                galleryInput.value = lines.join('\n');
                galleryInput.dispatchEvent(new Event('input', { bubbles: true }));
            }
        };

        assetButtons.forEach((button) => {
            if (!(button instanceof HTMLButtonElement)) {
                return;
            }

            button.addEventListener('click', async () => {
                const action = button.getAttribute('data-asset-action') || '';
                const path = button.getAttribute('data-asset-path') || '';

                if (path === '') {
                    return;
                }

                if (action === 'hero' && heroImageInput instanceof HTMLInputElement) {
                    heroImageInput.value = path;
                    heroImageInput.dispatchEvent(new Event('input', { bubbles: true }));
                    heroImageInput.focus();
                    return;
                }

                if (action === 'gallery') {
                    appendGalleryPath(path);
                    if (galleryInput instanceof HTMLTextAreaElement) {
                        galleryInput.focus();
                    }
                    return;
                }

                if (action === 'copy') {
                    if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                        try {
                            await navigator.clipboard.writeText(path);
                            const original = button.textContent;
                            button.textContent = 'Copied';
                            setTimeout(() => {
                                button.textContent = original;
                            }, 900);
                        } catch (error) {
                            // Ignore clipboard permission errors and leave manual copy available.
                        }
                    }
                }
            });
        });
    })();
</script>

<script src="/assets/media-picker.js?v=2" defer></script>
<?php if ($mode === 'edit'): ?>
    <?php require __DIR__ . '/partials/builder-writing-rescue.php'; ?>
    <script src="/assets/builder-draft-save.js?v=compare-writing-1" defer></script>
<?php endif; ?>
