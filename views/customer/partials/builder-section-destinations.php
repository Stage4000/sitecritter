<?php
$placement = $section['destinations'];
$detail = $basePath . '/' . (int) $section['id'];
$pageList = $detail . '?place=' . $section['revision'];
$bookmark = '#design-use-' . (int) $section['id'] . '-' . $section['revision'] . '-';
$sectionType = $section['type'];
$cue = $section['cue'];
?>
<section class="section-destinations" aria-labelledby="choose-page">
    <div class="destination-heading">
        <div>
            <h2 id="choose-page" tabindex="-1">Where should this section go?</h2>
            <p>Preview a copy on a saved page or start fresh. You can move it before adding it to the draft.</p>
        </div>
        <a class="section-link" href="<?= e($sectionBack . '/pages/create' . $bookmark . '0') ?>">
            <svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M8 1v14M1 8h14"/></svg>
            Start a new page
        </a>
    </div>
    <div class="destination-workspace">
        <div class="section-card destination-source">
            <?php require __DIR__ . '/builder-section-cue.php'; ?>
            <p>Saved from <strong><bdi><?= e($section['sourceTitle']) ?></bdi></strong></p>
            <p class="section-muted">Block <?= (int) $section['sourcePosition'] + 1 ?> · Revision <?= (int) $section['sourceRevisionNumber'] ?></p>
            <a class="section-link" href="<?= e($detail) ?>">Back to section</a>
        </div>
        <div class="section-card">
            <form method="get" action="<?= e($detail . '#choose-page') ?>" class="destination-search" role="search">
                <input type="hidden" name="place" value="<?= e($section['revision']) ?>">
                <label for="destination-title">Find a page by title</label>
                <div>
                    <input type="search" class="form-control" id="destination-title" name="title" maxlength="80" value="<?= e($placement['title']) ?>">
                    <button type="submit" class="btn btn-outline-primary">Search pages</button>
                    <?php if ($placement['title'] !== ''): ?>
                        <a href="<?= e($pageList . '#choose-page') ?>" class="section-link">Clear search</a>
                    <?php endif; ?>
                </div>
            </form>
            <noscript><p>Previewing and adding a copy requires JavaScript. You can still open pages and manage your library.</p></noscript>
            <?php if (!$placement['choices']): ?>
                <p role="status"><?= $placement['before'] !== null ? 'No older pages here.' : ($placement['title'] === '' ? 'No saved pages yet.' : 'No matching pages. Try part of the title.') ?></p>
            <?php else: ?>
                <ul class="destination-list" aria-label="Pages on this website">
                    <?php foreach ($placement['choices'] as $choice):
                        $edit = $sectionBack . '/pages/' . $choice['id'];
                        $label = 'destination-' . $choice['id'];
                    ?>
                        <li>
                            <div class="destination-page">
                                <svg width="22" height="26" viewBox="0 0 22 26" fill="none" stroke="currentColor" stroke-linejoin="round" stroke-linecap="round" stroke-width="1.6" aria-hidden="true">
                                    <path d="M4 2h9l6 6v14a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2ZM13 2v7h6M7 14h7M7 18h5"/>
                                </svg>
                                <div id="<?= e($label) ?>">
                                    <strong><bdi><?= e($choice['title']) ?></bdi></strong>
                                    <span class="section-muted">
                                        <bdi><?= e($choice['path']) ?></bdi>
                                        <?php if ($choice['blocks'] !== null): ?>
                                            · <?= (int) $choice['blocks'] ?> <?= $choice['blocks'] === 1 ? 'block' : 'blocks' ?>
                                        <?php endif; ?>
                                        <?php if ($choice['id'] === $section['sourcePageId']): ?> · Original page<?php endif; ?>
                                    </span>
                                </div>
                                <?php if ($choice['issue'] !== ''): ?>
                                    <span class="destination-reason" id="reason-<?= $choice['id'] ?>"><?= e($choice['issue']) ?></span>
                                <?php endif; ?>
                            </div>
                            <?php if ($choice['issue'] === ''): ?>
                                <a class="section-link" href="<?= e($edit . $bookmark . $choice['revision']) ?>"
                                   aria-labelledby="place-<?= $choice['id'] ?> <?= e($label) ?>">
                                    <span id="place-<?= $choice['id'] ?>"><span class="destination-preview">Preview on page</span><span class="destination-open">Open page</span></span>
                                    <svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m7 4 6 6-6 6"/></svg>
                                </a>
                            <?php else: ?>
                                <a class="section-link" href="<?= e($edit) ?>" aria-describedby="reason-<?= $choice['id'] ?>"
                                   aria-labelledby="open-<?= $choice['id'] ?> <?= e($label) ?>">
                                    <span id="open-<?= $choice['id'] ?>">Open page</span>
                                </a>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php if ($placement['before'] !== null || $placement['next'] !== null): ?>
                <?php $filteredPages = $pageList . '&title=' . rawurlencode($placement['title']); ?>
                <nav class="section-actions" aria-label="More page results">
                    <?php if ($placement['before'] !== null): ?>
                        <a class="section-link" href="<?= e($filteredPages . '#choose-page') ?>">First results</a>
                    <?php endif; ?>
                    <?php if ($placement['next'] !== null): ?>
                        <a class="section-link" href="<?= e($filteredPages . '&before=' . $placement['next'] . '#choose-page') ?>">Older pages</a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        </div>
    </div>
</section>
