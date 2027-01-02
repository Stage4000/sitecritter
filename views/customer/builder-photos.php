<?php
use App\Services\BuilderSavedPhotos;
use App\View\BuilderPageVersion;

[$builderPath, $identity, $notice, $result, $filter, $continued] = $scope('builderPath', 'identity', 'notice', 'result', 'filter', 'continued');
[$byPhoto, $cursor, $responseStatus] = $scope('byPhoto', 'cursor', 'responseStatus');
$filters = BuilderSavedPhotos::FILTERS;
?>
<link rel="stylesheet" href="/assets/builder-find.css?v=saved-text-1">
<link rel="stylesheet" href="/assets/builder-photos.css?v=uses-1">
<div class="container py-4 site-workspace builder-words photo-review">
    <a class="builder-words-back" href="<?= e($builderPath ?? '/websites') ?>">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 12H4m7-7-7 7 7 7"/></svg>
        <?= $builderPath ? 'Website Builder' : 'My websites' ?>
    </a>
    <header>
        <?php if (isset($result)): ?>
            <p class="builder-words-site"><bdi><?= e($result['site']) ?></bdi></p>
        <?php endif; ?>
        <h1>Photo descriptions</h1>
        <?php if (isset($notice)): ?>
            <p role="alert"><?= e($notice) ?></p>
        <?php else: ?>
            <p>Describe what each photo adds to this page for someone using a screen reader. Leave it blank if it’s purely decorative.</p>
        <?php endif; ?>
        <?php if (!$builderPath): ?>
            <?php if ($responseStatus === 403): ?><a href="/login" class="btn btn-outline-secondary">Sign in</a><?php endif; ?>
        <?php else: ?>
        <form method="post" action="<?= e($builderPath) ?>/find" id="photo-filters" class="photo-filters" aria-label="Review saved photos from the beginning">
            <?= csrf_input() ?>
            <input type="hidden" name="identity" value="<?= e($identity) ?>">
            <?php if ($byPhoto): ?><input type="hidden" name="group" value="photo"><?php endif; ?>
            <?php foreach ($filters as $key => $title): ?>
                <button type="submit" name="photos" value="<?= e($key) ?>" aria-pressed="<?= $filter === $key ? 'true' : 'false' ?>">
                    <?php if ($filter === $key): ?>
                        <svg width="17" height="17" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 10 5 5 9-10"/></svg>
                    <?php endif; ?>
                    <?= e($title) ?>
                </button>
            <?php endforeach; ?>
        </form>
        <p class="builder-words-help">A default can be empty. Open the photo to check its text in context.</p>
        <?php endif; ?>
    </header>
    <?php if (isset($result)):
        $uses = array_sum(array_map('count', array_column($result['pages'], 'hits')));
        $more = $result['next'] !== '';
        $group = $continued || $more;
    ?>
    <section aria-labelledby="photo-review-results">
        <div class="builder-words-summary">
            <h2 id="photo-review-results" tabindex="-1"><?= (int) $uses ?> <?= $uses === 1 ? 'use' : 'uses' ?><?= $group ? ' in this group' : '' ?> · <?= e($filters[$filter]) ?></h2>
            <p><?= (int) $result['checked'] ?> <?= $result['checked'] === 1 ? 'page' : 'pages' ?> checked<?= $group ? ' in this group' : '' ?></p>
        </div>
        <?php if ($result['skipped']): ?>
            <p class="builder-words-skipped"><?= (int) $result['skipped'] ?> <?= $result['skipped'] === 1 ? 'page was' : 'pages were' ?> skipped. Members-only, classic and unreadable pages need separate review. <a href="<?= e($builderPath) ?>#builder-pages-heading">Review pages</a></p>
        <?php endif; ?>
        <?php if ($uses): ?>
            <form method="post" action="<?= e($builderPath) ?>/find#photo-review-results" class="photo-order">
                <?= csrf_input() ?>
                <input type="hidden" name="identity" value="<?= e($identity) ?>">
                <input type="hidden" name="photos" value="<?= e($filter) ?>">
                <input type="hidden" name="cursor" value="<?= e($cursor) ?>">
                <button class="btn btn-outline-secondary" name="group" value="<?= $byPhoto ? 'page' : 'photo' ?>" aria-describedby="photo-order-help">
                    <?php if ($byPhoto): ?>
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 5h3m3 0h12M3 12h3m3 0h12M3 19h3m3 0h12"/></svg>
                        Group by page
                    <?php else: ?>
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
                        Group by photo
                    <?php endif; ?>
                </button>
                <p id="photo-order-help" class="builder-words-help"><?= $byPhoto
                    ? 'Grouped by matching source in these results. Open any use to review the actual crop and text.'
                    : 'Compare repeated uses in these results. Grouping loads available local photos.' ?></p>
            </form>
        <?php endif; ?>
        <p class="builder-words-help">Saved blocks only. Draft-only blocks and unsaved edits stay out. Each use opens in a new tab.</p>
        <noscript><p class="builder-words-help">You can review this list without JavaScript. Turn it on to jump to the photo in the visual editor.</p></noscript>
        <?php if ($byPhoto): ?>
            <div class="photo-sources">
                <?php foreach ($result['groups'] as $i => $picture):
                    $amount = count($picture['uses']);
                    $locations = [];
                    foreach ($picture['uses'] as $entry) {
                        $locations[$entry['page']['id']][] = $entry;
                    }
                ?>
                    <article aria-labelledby="photo-source-<?= (int) $i ?>">
                        <header>
                            <?php if ($picture['preview'] !== null): ?>
                                <img alt="" width="240" height="160" src="<?= e($picture['preview']) ?>" loading="lazy" decoding="async" referrerpolicy="no-referrer">
                            <?php endif; ?>
                            <div>
                                <h3 id="photo-source-<?= (int) $i ?>">Photo <?= (int) $i + 1 ?></h3>
                                <span><?= (int) $amount ?> <?= $amount === 1 ? 'use' : 'uses' ?> here</span>
                                <?php if ($picture['preview'] === null): ?><span>Preview in editor</span><?php endif; ?>
                            </div>
                        </header>
                        <?php foreach ($locations as $entries):
                            $page = $entries[0]['page'];
                        ?>
                            <div class="photo-page">
                                <h4 dir="auto"><?= e($page['title']) ?></h4>
                                <bdi dir="ltr"><?= e($page['slug']) ?></bdi>
                                <span><?= e(BuilderPageVersion::fromPage($page)->value) ?></span>
                            </div>
                            <ul class="list-unstyled m-0">
                                <?php foreach ($entries as ['use' => $use]): ?>
                                    <?php require __DIR__ . '/partials/builder-photo-use.php'; ?>
                                <?php endforeach; ?>
                            </ul>
                        <?php endforeach; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
        <?php foreach ($result['pages'] as $page): ?>
            <article aria-labelledby="photo-page-<?= (int) $page['id'] ?>">
                <header>
                    <div>
                        <h3 id="photo-page-<?= (int) $page['id'] ?>" dir="auto"><?= e($page['title']) ?></h3>
                        <bdi dir="ltr"><?= e($page['slug']) ?></bdi>
                    </div>
                    <div class="builder-word-page-tools"><span><?= e(BuilderPageVersion::fromPage($page)->value) ?></span></div>
                </header>
                <ul class="list-unstyled m-0">
                    <?php foreach ($page['hits'] as $use): ?>
                        <?php require __DIR__ . '/partials/builder-photo-use.php'; ?>
                    <?php endforeach; ?>
                </ul>
            </article>
        <?php endforeach; ?>
        <?php endif; ?>
        <form method="post" action="<?= e($builderPath) ?>/find#photo-review-results" class="builder-word-next">
            <?= csrf_input() ?>
            <input type="hidden" name="identity" value="<?= e($identity) ?>">
            <?php if ($byPhoto): ?><input type="hidden" name="group" value="photo"><?php endif; ?>
            <?php if ($more): ?>
                <input type="hidden" name="cursor" value="<?= e($result['next']) ?>">
                <p>More of this website remains to check.</p>
                <button class="btn btn-primary" type="submit" name="photos" value="<?= e($filter) ?>">Continue review</button>
                <button class="btn btn-outline-secondary" type="submit" form="photo-filters" name="photos" value="<?= e($filter) ?>">Recheck from start</button>
            <?php elseif ($filter !== 'all' && $uses === 0): ?>
                <p>No more matches for this filter.</p>
                <button class="btn btn-outline-secondary" type="submit" name="photos" value="all">Show all photos</button>
            <?php elseif ($continued): ?>
                <p>End of the saved pages.</p>
                <button class="btn btn-outline-secondary" type="submit" name="photos" value="<?= e($filter) ?>">Start again</button>
            <?php elseif ($uses): ?>
                <p>Saved an edit? Recheck before opening another photo on the same page.</p>
                <button class="btn btn-outline-secondary" type="submit" name="photos" value="<?= e($filter) ?>">Recheck saved photos</button>
            <?php else: ?>
                <p>No photo uses found in the blocks checked. Add a photo to a block and save the page to review it here.</p>
                <a class="btn btn-outline-secondary" href="<?= e($builderPath) ?>#builder-pages-heading">Go to pages</a>
            <?php endif; ?>
        </form>
    </section>
    <?php endif; ?>
</div>
