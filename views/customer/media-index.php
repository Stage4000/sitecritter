<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/media-index' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$showImageStorage, $imageStorage] = $scope('showImageStorage', 'imageStorage');
    [$canStartPhotoPage] = $scope('canStartPhotoPage');
    [$afterImages, $defaultDescription, $imageId, $previousAfter, $searchError] = $scope('afterImages', 'defaultDescription', 'imageId', 'previousAfter', 'searchError');
    [$asset, $assets, $authUser, $beforeImages, $block] = $scope('asset', 'assets', 'authUser', 'beforeImages', 'block');
    [$builderImageUsage, $canEdit, $checkLatest, $description, $freshMedia] = $scope('builderImageUsage', 'canEdit', 'checkLatest', 'description', 'freshMedia');
    [$mediaBase, $message, $nativeProduct, $newestMedia, $nextBefore] = $scope('mediaBase', 'message', 'nativeProduct', 'newestMedia', 'nextBefore');
    [$notice, $pageQuery, $picker, $search, $service] = $scope('notice', 'pageQuery', 'picker', 'search', 'service');
    [$siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup] = $scope('siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup');
    [$siteNavLabel, $siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder, $siteNavSection] = $scope('siteNavLabel', 'siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection');
    [$siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems] = $scope('siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems');
    [$siteNavigationLinks, $siteNavigationSection, $usageBack, $usageQuery, $usedOn] = $scope('siteNavigationLinks', 'siteNavigationSection', 'usageBack', 'usageQuery', 'usedOn');
    [$placementPhoto, $usageCount, $gallery] = $scope('placementPhoto', 'usageCount', 'gallery');
    [$usageIncomplete, $usagePageCount, $usageUrl] = $scope('usageIncomplete', 'usagePageCount', 'usageUrl');
    [$website, $workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord] = $scope('website', 'workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord');
    [$workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php
$mediaBase = '/services/' . (int) $service['id'] . '/media';
$picker = !empty($picker);
$nativeProduct = $nativeProduct ?? null;
$defaultDescription = $defaultDescription ?? '';
$previousAfter = $previousAfter ?? null;
$hasCursor = isset($beforeImages) || isset($afterImages);
$filters = [];
if ($search !== '') { $filters['q'] = $search; }
if ($defaultDescription !== '') { $filters['default_description'] = $defaultDescription; }
$filtered = $filters !== [];
$reviewQuery = $filters;
if (isset($beforeImages)) { $reviewQuery['before'] = (int) $beforeImages; }
// The description worksheet only supports an exclusive upper bound. Start
// with the first visible image even after navigating toward newer matches.
if ((isset($afterImages) || isset($imageId)) && isset($assets[0]) && (int) $assets[0]['id'] < PHP_INT_MAX) {
    $reviewQuery['before'] = (int) $assets[0]['id'] + 1;
}
$descriptionLink = $mediaBase . '/descriptions' . ($reviewQuery !== [] ? '?' . http_build_query($reviewQuery, '', '&', PHP_QUERY_RFC3986) : '');
$gallery = $gallery ?? '';
$pageQuery = $filters;
if ($gallery !== '') { $pageQuery['gallery'] = $gallery; }
if ($picker) { $pageQuery['pick'] = '1'; }
if ($nativeProduct !== null) { $pageQuery['native_product'] = (int) $nativeProduct['id']; }
$freshMedia = $mediaBase . ($nativeProduct !== null ? '?native_product=' . (int) $nativeProduct['id'] : ($picker ? '?pick=1' : ''));
if ($gallery !== '') { $freshMedia .= '?gallery=' . $gallery; }
$newestMedia = $pageQuery === [] ? $mediaBase : $mediaBase . '?' . http_build_query($pageQuery, '', '&', PHP_QUERY_RFC3986);
$builderImageUsage = $builderImageUsage ?? null;
$usageQuery = $pageQuery;
if (isset($imageId)) { $usageQuery['image'] = (int) $imageId; }
if (isset($beforeImages)) { $usageQuery['before'] = (int) $beforeImages; }
if (isset($afterImages)) { $usageQuery['after'] = (int) $afterImages; }
$usageBack = $mediaBase . ($usageQuery === [] ? '' : '?' . http_build_query($usageQuery, '', '&', PHP_QUERY_RFC3986));
if ($builderImageUsage !== null) {
    if ($builderImageUsage['in_results']) { $usageBack .= '#media-image-' . (int) $builderImageUsage['image_id']; }
    $usagePageCount = count($builderImageUsage['pages']);
    $usageCount = array_sum(array_column($builderImageUsage['pages'], 'uses'));
    $usageIncomplete = $builderImageUsage['excluded'] + $builderImageUsage['unavailable'] > 0 || $builderImageUsage['truncated'];
}
?>
<section class="site-workspace media-workspace" aria-labelledby="media-heading" data-media-library data-service-id="<?= e((string) $service['id']) ?>">
    <header class="media-header">
        <div>
            <p class="text-body-secondary mb-1"><?= e((string) $website['name']) ?></p>
            <h1 id="media-heading">Media</h1>
            <?php if (!$picker && $nativeProduct === null): ?>
                <p class="media-introduction">Photos for your website, articles and products.</p>
            <?php endif; ?>
        </div>
        <img class="media-welcome-scene" src="/assets/scenes/sitecritter-media-scene-v1-640.webp" alt="" width="640" height="427" decoding="async">
    </header>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <?php if ($notice !== ''): ?><div role="alert" class="alert alert-warning"><?= e($notice) ?></div><?php endif; ?>
    <?php if ($builderImageUsage !== null): ?>
    <section class="media-uses" id="builder-image-placements" aria-labelledby="builder-image-placements-heading" tabindex="-1">
        <header class="media-uses-bar">
            <h2 id="builder-image-placements-heading" aria-label="Saved Builder uses: <?= e($builderImageUsage['image_name']) ?>">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true">
                    <path d="m12 2 10 5-10 5L2 7zM2 12l10 5 10-5M2 17l10 5 10-5"/>
                </svg>
                Saved Builder uses
            </h2>
            <a class="media-uses-close" href="<?= e($usageBack) ?>" aria-label="Close saved Builder uses"><span>Close</span>
                <svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="m3 3 10 10M3 13 13 3"/></svg>
            </a>
        </header>
        <div class="media-uses-body">
            <div class="media-uses-source">
                <div class="media-uses-identity">
                    <?php if ($builderImageUsage['available']): ?>
                        <img src="<?= e($mediaBase . '/' . (int) $builderImageUsage['image_id'] . '/image') ?>" width="160" height="120" alt="">
                    <?php endif; ?>
                    <p><?= e($builderImageUsage['image_name']) ?></p>
                </div>
                <div class="media-uses-default">
                    <h3>Library description</h3>
                    <p><?= trim((string) $builderImageUsage['description']) === '' ? 'No default description' : e($builderImageUsage['description']) ?></p>
                    <?php if (!$builderImageUsage['in_results']): ?><p class="media-uses-outside">This image is outside the current results.</p><?php endif; ?>
                    <form action="<?= e($mediaBase . '/descriptions') ?>" method="post" target="_blank" rel="noopener noreferrer" data-media-default>
                        <?= csrf_input() ?>
                        <input type="hidden" name="selected[]" value="<?= (int) $builderImageUsage['image_id'] ?>">
                        <button type="submit" name="action" value="edit">Edit default<span class="visually-hidden"> description (new tab)</span>
                            <svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3h5v5M17 3l-8 8M8 4H3v13h13v-5"/></svg>
                        </button>
                        <button type="button" data-media-refresh-uses hidden>Refresh after saving</button>
                    </form>
                </div>
                <details>
                    <summary>How descriptions work</summary>
                    <p>A block can use the library default or save its own description. Editing the default leaves each block’s custom text intact, including a blank description for a decorative image.</p>
                    <p>Open a block to change just that use. For draft-only blocks, use the page’s Edit link. Existing checked releases stay the same.</p>
                </details>
            </div>
            <div class="media-uses-results">
                <?php if ($usagePageCount > 0): ?>
                    <h3><?= $usageCount ?> <?= $usageCount === 1 ? 'use' : 'uses' ?> on <?= $usagePageCount ?> saved <?= $usagePageCount === 1 ? 'page' : 'pages' ?></h3>
                <?php endif; ?>
                <p class="media-uses-scope">Current pages and header only. Excludes published releases, older drafts, articles and products.</p>
                <?php if ($usageIncomplete): ?>
                    <p class="media-uses-note">Some saved pages could not be checked. Protected pages stay private.<?= $builderImageUsage['truncated'] ? ' Only the first 100 saved pages were checked.' : '' ?></p>
                <?php endif; ?>
                <?php if ($builderImageUsage['header_logo'] === true): ?>
                    <p class="media-uses-note"><strong>Site logo</strong> · Used in the shared header. To change it, open a Builder page and choose <strong>Header &amp; menu</strong>.</p>
                <?php elseif ($builderImageUsage['header_logo'] === null): ?>
                    <p class="media-uses-note">The saved site header could not be checked. It may still use this image.</p>
                <?php endif; ?>
                <?php if ($usagePageCount === 0 && $builderImageUsage['header_logo'] === false): ?>
                    <?php if (!$usageIncomplete): ?>
                        <p class="media-uses-note">No uses found in current saved Builder pages.</p>
                    <?php else: ?>
                        <p>No uses could be verified in the pages checked. Other saved pages might still use this image.</p>
                    <?php endif; ?>
                <?php elseif ($usagePageCount > 0): ?>
                    <ul class="media-uses-pages" role="list">
                    <?php foreach ($builderImageUsage['pages'] as $usedOn):
                        $usageUrl = '/services/' . (int) $service['id'] . '/builder/pages/' . (int) $usedOn['id'];
                    ?>
                        <li>
                            <div class="media-uses-page">
                                <div>
                                    <h4><?= e($usedOn['title']) ?></h4>
                                    <p><bdi><?= e($usedOn['route']) ?></bdi> · <?= e($usedOn['version']) ?></p>
                                </div>
                                <a href="<?= e($usageUrl) ?>">Edit <?= e($usedOn['title']) ?></a>
                            </div>
                            <ul class="media-uses-blocks" role="list">
                            <?php foreach ($usedOn['blocks'] as $block): ?>
                                <li>
                                    <div>
                                        <strong>Block <?= (int) $block['position'] ?>: <?= e($block['label']) ?> · <?= (int) $block['uses'] ?> <?= $block['uses'] === 1 ? 'use' : 'uses' ?><?= $block['draft_only'] ? ' · Draft only' : '' ?></strong>
                                        <?php foreach ($block['photos'] as $placementPhoto): ?>
                                            <p><?php if ($placementPhoto['item'] !== null): ?><?= e($placementPhoto['item']) ?> · <?php endif; ?><?= match ($placementPhoto['description']) {
                                                'default' => 'Uses library default', 'custom' => 'Custom description',
                                                'blank' => 'Blank in this block', default => 'Check description in Builder',
                                            } ?></p>
                                        <?php endforeach; ?>
                                        <?php if (count($block['photos']) < $block['uses']): ?><p>Open the page to see all uses.</p><?php endif; ?>
                                    </div>
                                    <?php if (!$block['draft_only'] && $usedOn['revision'] !== null): ?>
                                        <a class="media-uses-open" href="<?= e($usageUrl . '#design-' . (int) $block['position'] . '-review-' . (int) $usedOn['revision']) ?>">
                                            Open block<span class="visually-hidden"> <?= (int) $block['position'] ?>, <?= e($block['label']) ?> on <?= e($usedOn['title']) ?></span>
                                            <svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10h14m-6-6 6 6-6 6"/></svg>
                                        </a>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                            </ul>
                            <?php if ($usedOn['more_blocks'] > 0): ?><p class="media-uses-more"><?= (int) $usedOn['more_blocks'] ?> more <?= $usedOn['more_blocks'] === 1 ? 'block uses' : 'blocks use' ?> this photo. Open the page to see all blocks.</p><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <?php endif; ?>
    <?php if (!empty($checkLatest)): ?><a class="site-link" target="_blank" rel="noopener" href="<?= e($mediaBase) ?>">Check latest images (new tab)</a><?php endif; ?>
    <?php if ($picker): ?>
        <p data-media-picker-status role="status">Choose an image below to return it to your editor. Your other edits stay in the editor.</p>
        <noscript><p>The image chooser needs JavaScript. You can still upload here. Save your editor draft, then reopen it to see newly uploaded images.</p></noscript>
    <?php endif; ?>
    <?php if ($nativeProduct !== null): ?>
        <p>Choose a photo for <strong><?= e($nativeProduct['name']) ?></strong>. This opens its saved product draft in this tab. Save that draft to keep the photo. Save any product text before opening Media.</p>
    <?php endif; ?>
    <?php if (!empty($showImageStorage)) { require __DIR__ . '/partials/media-storage.php'; } ?>
    <div class="media-actions">
    <?php if (!$picker && $nativeProduct === null): ?>
        <div class="media-batch" hidden>
            <div class="media-batch-bar">
                <button type="button" class="btn btn-primary" data-batch-open aria-haspopup="dialog">
                    <svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" aria-hidden="true"><path d="M10 13V2m-5 5 5-5 5 5M2 12v4a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-4"/></svg>
                    <span>Upload photos</span>
                </button>
                <span data-batch-hint hidden></span>
            </div>
            <?php if (!empty($canStartPhotoPage)): ?>
                <form action="<?= e($mediaBase . '/photo-page') ?>" method="post" data-batch-page hidden>
                    <?= csrf_input() ?>
                    <input type="hidden" name="website_service" value="<?= (int) $service['id'] ?>">
                    <input type="hidden" name="title" value="Gallery">
                    <input type="hidden" name="action" value="update">
                    <span data-confirmed-photos hidden></span>
                    <button class="btn btn-outline-secondary" type="submit">Create a page with these photos</button>
                </form>
            <?php endif; ?>
            <div class="media-batch-receipt" role="status" hidden></div>
            <template data-batch-template>
                <dialog class="media-batch-dialog" aria-labelledby="batch-title">
                    <div class="media-batch-heading">
                        <div>
                            <p><?= e((string) $website['name']) ?> · Media</p>
                            <h2 id="batch-title">Upload photos</h2>
                        </div>
                        <button type="button" class="btn btn-outline-secondary" data-batch-close>Close</button>
                    </div>
                    <?php require __DIR__ . '/partials/media-photo-queue.php'; ?>
                    <div class="media-batch-footer">
                        <div>
                            <span data-batch-status role="status"></span>
                            <span class="media-space-advice" data-queue-space role="status" hidden></span>
                        </div>
                        <button type="button" class="btn btn-primary" data-batch-apply disabled>Upload photos</button>
                    </div>
                </dialog>
            </template>
        </div>
    <?php endif; ?>
    <details class="media-upload" <?= $notice !== '' ? 'open' : ($assets === [] && !$filtered && !$hasCursor ? 'open data-empty-library' : '') ?>>
        <summary>Add an image</summary>
        <form method="post" action="<?= e($mediaBase) ?>" enctype="multipart/form-data" data-media-upload data-service-id="<?= (int) $service['id'] ?>" <?= $notice !== '' && $description !== '' ? 'data-workspace-unsaved="true"' : '' ?>>
            <?= csrf_input() ?>
            <?php if ($nativeProduct !== null): ?><input type="hidden" name="native_product" value="<?= e((string) $nativeProduct['id']) ?>"><?php endif; ?>
            <p class="media-public-note"><strong>Website images are public files.</strong> Only upload images you have permission to share. Keep private documents and personal records out of this library.</p>
            <label for="media-file">Image file</label>
            <input class="form-control" id="media-file" type="file" name="asset" accept="image/jpeg,image/png,image/gif,image/webp" required aria-describedby="media-file-help media-upload-feedback media-space-file">
            <small id="media-file-help">JPG, PNG, GIF or WebP, up to 2 MB. Images stay in this website’s library.</small>
            <small class="media-space-advice" id="media-space-file" role="status" hidden></small>
            <figure class="media-upload-preview" data-media-upload-preview hidden>
                <canvas aria-hidden="true" data-media-upload-image></canvas>
                <figcaption data-media-upload-caption></figcaption>
            </figure>
            <p class="media-upload-feedback" id="media-upload-feedback" data-media-upload-feedback role="status" aria-live="polite"></p>
            <div class="media-size-choice" data-media-size-choice hidden>
                <strong>Make a web copy</strong>
                <p>Keep the original on this device. This replaces only the selected file in this form.</p>
                <label for="media-longest">Longest side in pixels</label>
                <select id="media-longest" class="form-select">
                    <option value="2400">2400</option>
                    <option value="1600">1600</option>
                </select>
                <button class="btn btn-outline-secondary" type="button">Prepare copy</button>
            </div>
            <label for="media-description">Image description (optional)</label>
            <input class="form-control" id="media-description" type="text" name="alt_text" maxlength="255" value="<?= e($description) ?>" aria-describedby="media-description-help">
            <small id="media-description-help">Describe useful details for someone who cannot see the image. You can write a different description each time you use it.</small>
            <button class="btn btn-primary" type="submit">Upload image</button>
        </form>
    </details>
    <?php if (!empty($canStartPhotoPage) && $assets !== []): ?>
        <?php
            $photoPageQuery = $filters;
            // A reused upload can be older than the first page of Media.
            $photoStartId = isset($imageId) && !empty($assets[0]['available']) && $assets[0]['id'] === $imageId
                ? $imageId : null;
            if (isset($beforeImages)) { $photoPageQuery['before'] = (int) $beforeImages; }
            if (isset($afterImages)) { $photoPageQuery['after'] = (int) $afterImages; }
            require __DIR__ . '/partials/media-page-start.php';
        ?>
    <?php endif; ?>
    <a class="media-review" href="<?= e($descriptionLink) ?>" target="_blank" rel="noopener noreferrer" aria-label="Review descriptions for existing images (new tab)"><span><span class="media-review-verb">Review </span>descriptions</span> <span aria-hidden="true">↗</span></a>
    </div>
    <?php if (!empty($searchError)): ?><p class="alert alert-warning" id="media-search-error" role="alert"><?= e($searchError) ?></p><?php endif; ?>
    <form method="get" action="<?= e($mediaBase) ?>" class="media-search" data-media-search role="search" aria-label="Website images">
        <?php if ($picker): ?><input type="hidden" name="pick" value="1"><?php endif; ?>
        <?php if ($nativeProduct !== null): ?><input type="hidden" name="native_product" value="<?= (int) $nativeProduct['id'] ?>"><?php endif; ?>
        <?php if (!$picker && $nativeProduct === null): ?>
            <input type="hidden" name="gallery" value="<?= e($gallery) ?>" <?= $gallery === '' ? 'disabled' : '' ?>>
        <?php endif; ?>
        <label for="media-search" class="visually-hidden">Search image names and descriptions</label>
        <input class="form-control" type="search" id="media-search" name="q" maxlength="120" value="<?= e($search) ?>" placeholder="Search names and descriptions" <?= !empty($searchError) ? 'aria-invalid="true" aria-describedby="media-search-error"' : '' ?>>
        <label for="media-description-filter" class="visually-hidden">Default description</label>
        <select class="form-select" id="media-description-filter" name="default_description">
            <option value="">All images</option>
            <option value="blank" <?= $defaultDescription === 'blank' ? 'selected' : '' ?>>No description</option>
            <option value="written" <?= $defaultDescription === 'written' ? 'selected' : '' ?>>With description</option>
        </select>
        <button class="btn btn-outline-secondary" type="submit" aria-label="Search images">Search</button>
    </form>
    <?php if ($assets !== [] || $filtered): ?>
        <div class="media-results" id="media-results" tabindex="-1">
            <p>
                <?php if (isset($imageId)): ?>
                    <strong>Existing library image</strong>
                <?php elseif ($assets !== []): ?>
                    <strong><?= count($assets) ?> <?= count($assets) === 1 ? 'image' : 'images' ?></strong>
                    <?= $previousAfter !== null || $nextBefore !== null ? 'on this page' : ($filtered ? 'found' : 'in this library') ?>
                <?php endif; ?>
            </p>
            <?php if ($filtered || isset($imageId)): ?>
                <a class="site-link" data-media-page-link href="<?= e($freshMedia) ?>"><?= isset($imageId) ? 'Show all images' : 'Clear search' ?></a>
            <?php endif; ?>
            <?php if (!$picker && $nativeProduct === null && $assets !== []):
                // Keep the same page, filters and optional placement report when switching views.
                $viewQuery = $usageQuery;
                unset($viewQuery['gallery']);
                if ($builderImageUsage !== null) { $viewQuery['used_in_builder'] = (int) $builderImageUsage['image_id']; }
                $viewLink = static function (string $mode, string $target = 'media-results') use ($mediaBase, $viewQuery): string {
                    if ($mode !== '') { $viewQuery['gallery'] = $mode; }
                    $query = http_build_query($viewQuery, '', '&', PHP_QUERY_RFC3986);
                    return $mediaBase . ($query === '' ? '' : '?' . $query) . '#' . $target;
                };
            ?>
                <nav class="media-view" aria-label="Image layout">
                    <a href="<?= e($viewLink('')) ?>" data-media-view="" <?= $gallery === '' ? 'aria-current="true"' : '' ?>>
                        <svg aria-hidden="true" viewBox="0 0 20 20" width="18" height="18"><path d="M2 3h5v5H2zM2 12h5v5H2zM11 4h7m-7 3h5m-5 6h7m-7 3h5"/></svg>
                        Details
                    </a>
                    <a href="<?= e($viewLink($gallery ?: 'full')) ?>" data-media-view="gallery" <?= $gallery !== '' ? 'aria-current="true"' : '' ?>>
                        <svg aria-hidden="true" viewBox="0 0 20 20" width="18" height="18"><path d="M2 2h6v6H2zM12 2h6v6h-6zM2 12h6v6H2zM12 12h6v6h-6z"/></svg>
                        Gallery
                    </a>
                </nav>
            <?php endif; ?>
        </div>
        <?php if (isset($viewLink)):
            $shapes = [
                'full' => ['Full', 'Full images'],
                'banner' => ['Banner', '16:9 center crops'],
                'square' => ['Square', '1:1 center crops'],
                'portrait' => ['Portrait', '4:5 center crops'],
            ];
        ?>
            <div class="media-framing" <?= $gallery === '' ? 'hidden' : '' ?>>
                <nav aria-label="Preview shape">
                    <?php foreach ($shapes as $mode => [$label, $hint]): ?>
                        <a href="<?= e($viewLink($mode)) ?>" data-media-view="<?= $mode ?>" data-media-hint="<?= e($hint) ?>" <?= $gallery === $mode ? 'aria-current="true"' : '' ?>><?= $label ?></a>
                    <?php endforeach; ?>
                </nav>
                <p role="status"><span><?= e($shapes[$gallery ?: 'full'][1]) ?></span> · Open a photo for the original.</p>
            </div>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ($assets !== [] && ($hasCursor || $nextBefore !== null)): ?>
        <a class="site-link visually-hidden-focusable" data-media-skip href="#media-pages">Skip to image pages</a>
    <?php endif; ?>
    <?php if ($assets === []): ?>
        <div class="media-empty">
            <?php if ($hasCursor): ?>
                <h2>No images on this page</h2>
                <p>Return to the newest images to continue browsing.</p>
            <?php elseif ($filtered): ?>
                <h2>No matching images</h2>
                <p>Try a shorter name or clear the search to see this website’s images.</p>
            <?php else: ?>
                <h2>No images here yet</h2>
                <p>Upload a photo to use in Builder, Articles or a product draft.</p>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <ul class="media-grid" <?php if ($gallery !== ''): ?>data-gallery="<?= e($gallery) ?>"<?php endif; ?> aria-label="Images on this website">
        <?php foreach ($assets as $asset): ?>
            <li class="media-card" id="media-image-<?= (int) $asset['id'] ?>" tabindex="-1">
                <?php if ($asset['available']): ?>
                    <a class="media-thumbnail" data-media-preview href="<?= e($mediaBase . '/' . (int) $asset['id'] . '/image') ?>"
                       <?php if (isset($viewLink) && $asset['alt_text'] !== ''): ?>aria-describedby="media-caption-<?= (int) $asset['id'] ?>"<?php endif; ?>
                       target="_blank" rel="noopener noreferrer" aria-label="Preview image: <?= e((string) $asset['original_name']) ?>">
                        <img src="<?= e($mediaBase . '/' . (int) $asset['id'] . '/image') ?>" alt="" width="320" height="220" loading="lazy" decoding="async">
                        <span class="media-expand" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M9 4H4v5m11-5h5v5M4 15v5h5m6 0h5v-5"/></svg>
                        </span>
                    </a>
                <?php else: ?><p class="media-preview-missing">Image preview unavailable</p><?php endif; ?>
                <h2><?= e((string) $asset['original_name']) ?></h2>
                <?php if (isset($viewLink)): ?>
                    <a class="media-photo-details" href="<?= e($viewLink('', 'media-image-' . (int) $asset['id'])) ?>" aria-label="Details for <?= e((string) $asset['original_name']) ?>">
                        <span><?= e((string) $asset['original_name']) ?></span>
                        <svg aria-hidden="true" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="m6 3 5 5-5 5"/></svg>
                    </a>
                <?php endif; ?>
                <p class="media-specs">
                    <?php if (isset($asset['format'], $asset['width'], $asset['height'])): ?>
                        <?= e($asset['format']) ?> · <?= (int) $asset['width'] ?> × <?= (int) $asset['height'] ?> px ·
                    <?php endif; ?>
                    <?= (int) $asset['size_bytes'] < 1024 ? (int) $asset['size_bytes'] . ' bytes' : e(number_format((int) $asset['size_bytes'] / 1024, 1)) . ' KB' ?>
                </p>
                <p id="media-caption-<?= (int) $asset['id'] ?>" class="media-caption<?= $asset['alt_text'] === '' ? ' media-caption-blank' : '' ?>"><?= $asset['alt_text'] === '' ? 'No default description' : e((string) $asset['alt_text']) ?></p>
                <?php if ($picker && $asset['available'] && $asset['public_path'] !== null): ?>
                    <button class="btn btn-primary" type="button" data-media-select disabled data-asset-id="<?= e((string) $asset['id']) ?>" data-asset-path="<?= e($asset['public_path']) ?>" data-asset-name="<?= e((string) $asset['original_name']) ?>" data-asset-alt="<?= e((string) $asset['alt_text']) ?>">Choose this image<span class="visually-hidden">: <?= e((string) $asset['original_name']) ?></span></button>
                <?php endif; ?>
                <?php if ($nativeProduct !== null && $asset['available'] && $asset['public_path'] !== null): ?>
                    <form method="get" action="<?= e($nativeProduct['path']) ?>" data-media-product>
                        <input type="hidden" name="photo" value="<?= e((string) $asset['id']) ?>">
                        <button class="btn btn-primary" type="submit">Use this photo<span class="visually-hidden">: <?= e((string) $asset['original_name']) ?></span></button>
                    </form>
                <?php endif; ?>
                <?php if ($asset['available'] && $asset['public_path'] !== null): ?>
                    <?php if (!$picker && $nativeProduct === null): ?>
                        <div class="media-card-tools">
                        <a class="site-link" data-media-download-link href="<?= e($mediaBase . '/' . (int) $asset['id'] . '/image?download=1') ?>" aria-label="Download image: <?= e((string) $asset['original_name']) ?>">Download image</a>
                        <a class="site-link" data-media-uses-link href="<?= e($mediaBase . '?' . http_build_query($usageQuery + ['used_in_builder' => (int) $asset['id']], '', '&', PHP_QUERY_RFC3986) . '#builder-image-placements') ?>" aria-label="Saved Builder uses: <?= e((string) $asset['original_name']) ?>">Saved Builder uses</a>
                        </div>
                    <?php endif; ?>
                    <details class="media-address"><summary>Image address</summary>
                        <p>For Builder’s image URL field, copy this address. Save any current draft before reopening an editor.</p>
                        <label class="visually-hidden" for="media-address-<?= e((string) $asset['id']) ?>">Image address for <?= e((string) $asset['original_name']) ?></label>
                        <input class="form-control" id="media-address-<?= e((string) $asset['id']) ?>" type="text" readonly value="<?= e($asset['public_path']) ?>">
                        <button class="btn btn-outline-secondary mt-2" type="button" data-media-copy hidden>Copy image address<span class="visually-hidden">: <?= e((string) $asset['original_name']) ?></span></button>
                        <p class="small mb-0 mt-2" data-media-copy-status role="status"></p>
                    </details>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if ($hasCursor || $nextBefore !== null || $previousAfter !== null): ?>
    <nav class="media-pages" id="media-pages" tabindex="-1" aria-label="Image pages">
        <?php if ($previousAfter !== null): ?><a class="site-link" data-media-page-link href="<?= e($mediaBase . '?' . http_build_query($pageQuery + ['after' => $previousAfter], '', '&', PHP_QUERY_RFC3986)) ?>">Newer images</a><?php endif; ?>
        <?php if ($nextBefore !== null): ?><a class="site-link" data-media-page-link href="<?= e($mediaBase . '?' . http_build_query($pageQuery + ['before' => $nextBefore], '', '&', PHP_QUERY_RFC3986)) ?>">Older images</a><?php endif; ?>
        <?php if ($hasCursor): ?><a class="site-link" data-media-page-link href="<?= e($newestMedia) ?>">Newest images</a><?php endif; ?>
    </nav>
    <?php endif; ?>
    <?php if ($assets !== []): ?>
        <dialog class="media-inspector" data-media-inspector aria-label="Image preview">
            <div class="media-inspector-header">
                <div class="media-stepper" data-media-stepper>
                    <button type="button" data-media-previous aria-label="Previous image">←</button>
                    <button type="button" data-media-next aria-label="Next image">→</button>
                </div>
                <span data-media-position></span>
                <button type="button" data-media-close autofocus>Close preview</button>
            </div>
            <div class="media-photo-stage" data-media-stage role="group" aria-label="Full image"></div>
            <div class="media-inspector-body">
                <div aria-live="polite" aria-atomic="true">
                    <h2 data-media-title></h2>
                    <p class="media-specs" data-media-specs></p>
                    <p data-media-caption></p>
                </div>
                <p data-media-photo-status role="status"></p>
                <div class="media-inspector-actions">
                    <?php if (!$picker && $nativeProduct === null): ?>
                        <div class="media-inspector-secondary">
                            <a data-media-inspect-download hidden>Download image</a>
                            <a data-media-inspect-uses hidden>Saved Builder uses</a>
                        </div>
                    <?php endif; ?>
                    <button class="btn btn-outline-secondary" type="button" data-media-retry hidden>Retry preview</button>
                    <button class="btn btn-outline-secondary" type="button" data-media-zoom>Actual size</button>
                    <button class="btn btn-primary" type="button" data-media-use><?= $picker ? 'Choose this image' : ($nativeProduct !== null ? 'Use this photo' : 'Get image address') ?></button>
                </div>
            </div>
        </dialog>
    <?php endif; ?>
</section>
<link rel="stylesheet" href="/assets/media-library.css?v=space-1">
<script src="/assets/media-picker.js?v=space-1" defer></script>
<?php if (!$picker && $nativeProduct === null): ?>
    <link rel="stylesheet" href="/assets/media-photo-queue.css?v=4">
    <script type="module" src="/assets/media-batch-upload.js?v=media-space-20261231"></script>
<?php endif; ?>
