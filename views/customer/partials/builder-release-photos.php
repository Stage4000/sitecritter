<?php $pageTitles = array_column($savedPages, 'title', 'id'); ?>
<section class="site-builder-release-stage release-photos" aria-labelledby="release-photos">
    <h2 id="release-photos" tabindex="-1">Largest images in this release</h2>
    <p role="alert">The saved pages exceed the six-megabyte snapshot limit. Reduce the total by at least
        <strong><?= number_format($photoReview->reduceKB) ?> KB</strong> with smaller files.</p>
    <p>A shared image counts once. Replace it everywhere it appears. Cropping alone keeps the original file size.</p>
    <p>Open a photo and choose <strong>Make a smaller copy</strong> if available. You can reuse the copy on other pages from Media.</p>
    <div class="release-photo-grid">
        <?php foreach ($photoReview->photos as $photo):
            $places = count($photo['uses']); ?>
            <div class="release-photo">
                <h3><?= $photo['bytes'] < 1000 ? number_format($photo['bytes']) . ' bytes' : number_format($photo['bytes'] / 1000, 1) . ' KB' ?></h3>
                <span><?= $photo['total'] > $places ? 'First ' . $places . ' of ' . $photo['total'] . ' locations' : ($places === 1 ? 'One location' : $places . ' locations') ?></span>
                <?php foreach ($photo['uses'] as $i => $use):
                    $pageId = $use['page'];
                    $block = $use['block'];
                    $target = $block !== null && $block > 0
                        ? '-' . $block . '-review-' . $linkRevisions[$pageId] . '-photo-' . $use['image'] : ''; ?>
                    <?php if ($i === 2): ?><details><summary>Show <?= $places - 2 ?> more</summary><?php endif; ?>
                    <a target="_blank" rel="noopener noreferrer" href="<?= self::escape($basePath) ?>/pages/<?= $pageId ?>#design<?= self::escape($target) ?>">
                        <?php if ($block === 0): ?>
                            <strong>Site logo</strong><span>Edit the header</span>
                        <?php else: ?>
                            <strong dir="auto"><?= self::escape($pageTitles[$pageId]) ?></strong>
                            <span><?= $block === null ? 'Edit page' : 'Block ' . $block . ' · Image ' . $use['image'] ?></span>
                        <?php endif; ?>
                        <span class="visually-hidden"> (new tab)</span>
                    </a>
                <?php endforeach; ?>
                <?php if ($places > 2): ?></details><?php endif; ?>
                <?php if ($photo['total'] > $places): ?>
                    <p>Recheck after saving to see more locations.</p>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="release-photo-return">
        <p>Edits open in a new tab. Save each page, then return here.</p>
        <button class="btn btn-outline-secondary" type="submit" name="action" value="recheck" form="release-edit" formnovalidate
            formaction="<?= self::escape($basePath) ?>/releases#builder-review-result">Recheck release size</button>
    </div>
</section>
