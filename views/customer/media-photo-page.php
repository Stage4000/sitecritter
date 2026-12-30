<?php
if (($template ?? null) === 'customer/media-photo-page' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$service, $photoError, $website, $assets, $chosenPhotos] = $scope('service', 'photoError', 'website', 'assets', 'chosenPhotos');
    [$search, $defaultDescription, $beforeImages, $afterImages] = $scope('search', 'defaultDescription', 'beforeImages', 'afterImages');
    [$page_destinations, $photoDestination, $photoButton, $photoLinkIssue] = $scope('page_destinations', 'photoDestination', 'photoButton', 'photoLinkIssue');
    [$pageTitle, $pageIntro, $photoLayout, $notice] = $scope('pageTitle', 'pageIntro', 'photoLayout', 'notice');
    [$previousAfter, $nextBefore] = $scope('previousAfter', 'nextBefore');
}
$mediaBase = '/services/' . (int) $service['id'] . '/media';
$url = $mediaBase . '/photo-page';
if (isset($photoError)): ?>
    <h1>Create a photo page</h1>
    <p role="alert" class="alert alert-warning"><?= e($photoError) ?></p>
    <a class="btn btn-outline-secondary" href="<?= e($mediaBase) ?>">Return to Media</a>
<?php return; endif;
$selected = array_column($chosenPhotos, 'id');
$count = count($selected);
$max = \App\Services\BuilderBlockStack::MAX_ITEMS;
$filtered = $search !== '' || $defaultDescription !== '' || isset($beforeImages) || isset($afterImages);
?>
<link rel="stylesheet" href="/assets/media-photo-page.css?v=1">
<section class="site-workspace photo-page" aria-labelledby="photo-page-title">
    <header class="photo-heading">
        <div><a href="<?= e($mediaBase) ?>">← Media</a> <span aria-hidden="true">/</span> <bdi><?= e((string) $website['name']) ?></bdi></div>
        <h1 id="photo-page-title">Create a photo page</h1>
        <p>Pick up to <?= $max ?> photos. Arrange them here, then fine-tune the page in Builder.</p>
    </header>
    <?php if ($notice !== ''): ?>
        <p class="alert alert-warning" role="alert" tabindex="-1" data-photo-notice><?= e($notice) ?></p>
    <?php endif; ?>
    <form action="<?= e($url) ?>" data-photo-page data-limit="<?= $max ?>" method="post">
        <?= csrf_input() ?>
        <input type="hidden" name="website_service" value="<?= (int) $service['id'] ?>">
        <?php if (isset($beforeImages)): ?><input type="hidden" name="before" value="<?= (int) $beforeImages ?>"><?php endif; ?>
        <?php if (isset($afterImages)): ?><input type="hidden" name="after" value="<?= (int) $afterImages ?>"><?php endif; ?>
        <section class="photo-library" id="library" tabindex="-1" aria-labelledby="library-title">
            <div class="photo-section-title">
                <h2 id="library-title">Your library</h2>
                <a href="#selection">Review selection <span data-count><?= $count ?></span> ↓</a>
            </div>
            <div class="photo-search">
                <label>Find photos
                    <input type="search" name="q" maxlength="120" class="form-control" placeholder="Name or description" value="<?= e($search) ?>">
                </label>
                <label>Default description
                    <select name="default_description" class="form-select">
                        <?php foreach (['' => 'Any', 'written' => 'Written', 'blank' => 'Missing'] as $key => $text): ?>
                            <option value="<?= e($key) ?>" <?= $defaultDescription === $key ? 'selected' : '' ?>><?= e($text) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button class="btn btn-outline-secondary" type="submit" name="action" value="search">Search</button>
            </div>
            <div class="photo-results">
                <span><?= count($assets) ?> <?= count($assets) === 1 ? 'image' : 'images' ?> on this page</span>
                <?php if ($filtered): ?>
                    <button type="submit" class="btn btn-link" name="action" value="clear">Show all photos</button>
                <?php endif; ?>
            </div>
            <?php if (!$assets): ?>
                <div class="photo-no-results">
                    <h3><?= $filtered ? 'No photos found' : 'Your library is empty' ?></h3>
                    <?php if ($filtered): ?><p>Try another name or clear the filters. Your selection stays with you.</p>
                    <?php else: ?><a href="<?= e($mediaBase) ?>">Upload a photo in Media</a><?php endif; ?>
                </div>
            <?php else: ?>
                <div class="photo-cards">
                    <?php foreach ($assets as $asset):
                        $id = (int) $asset['id'];
                        $available = $asset['available'] && $asset['public_path'] !== null;
                        $index = array_search($id, $selected, true);
                        $filename = (string) $asset['original_name'];
                        ?>
                        <label class="photo-card">
                            <?php if ($available): ?>
                                <input type="checkbox" data-choice value="<?= $id ?>" aria-label="<?= e($filename) ?>"
                                       aria-describedby="photo-description-<?= $id ?>" <?= $index === false ? 'name="add[]"' : 'checked disabled' ?>>
                                <span class="photo-thumb">
                                    <img alt="" loading="lazy" decoding="async" src="<?= e($mediaBase . '/' . $id . '/image') ?>">
                                    <span aria-hidden="true" data-rank><?= $index === false ? '' : $index + 1 ?></span>
                                </span>
                            <?php else: ?><span class="photo-thumb">Unavailable</span><?php endif; ?>
                            <bdi title="<?= e($filename) ?>" data-source-name><?= e($filename) ?></bdi>
                            <span data-source-alt id="photo-description-<?= $id ?>"><?= e($asset['alt_text'] === '' ? 'No description' : $asset['alt_text']) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <div class="photo-paging">
                    <?php if (isset($previousAfter)): ?><button class="btn btn-outline-secondary" type="submit" name="action" value="newer:<?= (int) $previousAfter ?>">Newer photos</button><?php endif; ?>
                    <?php if (isset($nextBefore)): ?><button class="btn btn-outline-secondary" type="submit" name="action" value="older:<?= (int) $nextBefore ?>">Older photos</button><?php endif; ?>
                    <button class="btn btn-secondary" type="submit" name="action" value="update" formaction="<?= e($url) ?>#selection" data-update>Add checked photos</button>
                </div>
            <?php endif; ?>
        </section>
        <section class="photo-review" id="selection" tabindex="-1" aria-labelledby="selection-title">
            <div class="photo-section-title">
                <h2 id="selection-title">Your page</h2>
                <span class="photo-counter"><span data-count><?= $count ?></span> / <?= $max ?></span>
            </div>
            <label>Page title<input class="form-control" name="title" type="text" maxlength="150" value="<?= e($pageTitle) ?>"></label>
            <details class="photo-intro" <?= $pageIntro !== '' ? 'open' : '' ?>>
                <summary>Introduction <span>(optional)</span></summary>
                <label><span class="visually-hidden">Page introduction</span><textarea name="intro" class="form-control" maxlength="1000" rows="3"><?= e($pageIntro) ?></textarea></label>
            </details>
            <fieldset class="photo-layouts">
                <legend>Gallery layout</legend>
                <div>
                    <?php foreach (\App\Services\BuilderPhotoPage::LAYOUTS as $key => [$label, $detail]): ?>
                        <label>
                            <input type="radio" name="layout" value="<?= e($key) ?>" <?= $key === $photoLayout ? 'checked' : '' ?>>
                            <span>
                                <canvas width="288" height="180" data-sample="<?= e($key) ?>" aria-hidden="true" hidden></canvas>
                                <svg width="48" height="30" aria-hidden="true" viewBox="0 0 48 30" fill="currentColor">
                                    <path d="<?= e(['grid' => 'M0 0h22v13H0zm26 0h22v13H26zM0 17h22v13H0zm26 0h22v13H26z',
                                        'lead' => 'M0 0h48v17H0zM0 20h14v10H0zm17 0h14v10H17zm17 0h14v10H34z',
                                        'story' => 'M0 0h26v30H0zM30 0h18v13H30zm0 17h18v13H30z',
                                        'full' => 'M0 5h12v20H0zM15 9h18v12H15zM36 5h12v20H36z'][$key]) ?>"/>
                                </svg>
                                <span><?= e($label) ?><small><?= e($detail) ?></small></span>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
            <p class="photo-hint" data-sample-hint hidden>Samples use your first few photos. Check the final crops in Builder.</p>
            <?php if ($page_destinations || $photoLinkIssue !== ''): ?>
                <details class="photo-next" <?= $photoDestination !== '' || $photoLinkIssue !== '' ? 'open' : '' ?>>
                    <summary>Button after gallery <span>(optional)</span></summary>
                    <p class="photo-hint">Give visitors a next step on this website.</p>
                    <label for="photo-destination">Button destination</label>
                    <select class="form-select" name="destination" id="photo-destination">
                        <option value="">No button</option>
                        <?php foreach ($page_destinations as $path => $title): ?>
                            <option value="<?= e($path) ?>" <?= $path === $photoDestination ? 'selected' : '' ?>><?= e($title . ' · ' . $path) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <label>Button text
                        <input type="text" name="button_label" class="form-control" maxlength="120"
                               value="<?= e($photoButton) ?>" placeholder="Use the page title">
                    </label>
                    <?php if ($photoLinkIssue !== ''): ?><p class="text-danger-emphasis"><?= e($photoLinkIssue) ?></p><?php endif; ?>
                </details>
            <?php endif; ?>
            <h3>Photo order</h3>
            <p class="photo-hint">Captions and alt text here apply only to this page. They won’t change your library.</p>
            <div class="photo-empty" data-empty <?= $count ? 'hidden' : '' ?>>
                <strong>Choose your first photo</strong>
                <span>It will appear here.</span>
            </div>
            <ol class="photo-selections" data-list>
                <?php foreach ($chosenPhotos as $position => $chosen): ?>
                    <?php require __DIR__ . '/partials/media-page-photo.php'; ?>
                <?php endforeach; ?>
            </ol>
            <template data-row><?php $chosen = null; $position = 0; require __DIR__ . '/partials/media-page-photo.php'; ?></template>
            <p class="photo-hint" data-limit-hint <?= $count < $max ? 'hidden' : '' ?>>All <?= $max ?> places are filled. Remove a photo to choose another.</p>
            <div class="photo-removed" data-removed hidden>
                <p><bdi data-removed-name></bdi> removed.</p>
                <button class="btn btn-outline-secondary" type="button" data-restore>Undo removal</button>
            </div>
            <span class="visually-hidden" role="status" data-status></span>
            <a href="#library" class="photo-back">↑ Back to photos</a>
        </section>
        <div class="photo-handoff">
            <a href="#selection">Arrange photos <span data-count><?= $count ?></span></a>
            <p class="photo-hint">Save your draft in Builder. Publishing is a separate step.</p>
            <button type="submit" name="action" value="open" class="btn btn-primary" formaction="<?= e($url) ?>#design">Open in Builder <span aria-hidden="true">→</span></button>
        </div>
    </form>
</section>
<script src="/assets/media-photo-page.js?v=1" defer></script>
