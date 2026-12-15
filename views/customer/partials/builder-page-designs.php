<?php
$designs = \App\Services\BuilderPageDesigns::directory();
$createPath = '/services/' . (int) $service['id'] . '/builder/pages/create';
?>
<details class="page-designs mb-4"<?= !$website['pages'] ? ' open' : '' ?>>
    <summary id="builder-designs">
        <span>One-page designs</span>
        <span class="design-count"><?= count($designs) ?> designs</span>
    </summary>
    <div class="design-body">
        <p>Preview a complete page with your site name. Choose a design to make your own draft.</p>
        <div class="design-picker" hidden>
            <div role="group" aria-label="Show designs">
                <button type="button" data-show="all" aria-pressed="true">All designs</button>
                <button type="button" data-show="photo" aria-pressed="false">Photography</button>
                <button type="button" data-show="illustration" aria-pressed="false">Illustrations</button>
                <button type="button" data-show="picks" aria-pressed="false" disabled>Shortlist <span>0</span></button>
            </div>
            <p role="status" class="small mb-0">Shortlist designs to compare them on this page.</p>
        </div>
        <div class="design-shelf">
            <?php foreach ($designs as $designKey => $design): ?>
                <?php $designPath = $createPath . '?design=' . rawurlencode($designKey); ?>
                <article data-page-design="<?= e($designKey) ?>" data-art="<?= e($design['art']) ?>">
                    <a class="design-preview" href="<?= e($designPath) ?>&amp;design_preview=1" target="_blank" rel="noopener"
                       aria-label="Preview <?= e($design['title']) ?> (new tab)">
                        <span class="design-still" aria-hidden="true" style="--still: url('/assets/builder-demos/start-<?= e($designKey) ?>.webp')"></span>
                        <span class="design-preview-label">
                            <svg width="17" height="17" fill="none" viewBox="0 0 20 20" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                                <path d="M1 10q9-14 18 0-9 14-18 0Z"/><circle cx="10" cy="10" r="3"/>
                            </svg>
                            Preview
                        </span>
                    </a>
                    <div class="design-content">
                        <div class="design-heading">
                            <span><?= e($design['label']) ?></span>
                            <button type="button" data-pick hidden aria-pressed="false" aria-label="Shortlist <?= e($design['title']) ?>" title="Shortlist this design">
                                <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M6 4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v17l-6-4-6 4Z"/>
                                </svg>
                            </button>
                        </div>
                        <h3><?= e($design['title']) ?></h3>
                        <p><?= e($design['description']) ?></p>
                        <a class="btn btn-outline-primary" data-use-design href="<?= e($designPath) ?>#builder-page-identity"
                           aria-label="Use design <?= e($design['title']) ?>">Use design</a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</details>
<script>
(() => {
    const gallery = document.querySelector('.page-designs');
    for (const link of document.querySelectorAll('[data-show-designs]')) {
        link.addEventListener('click', () => { gallery.open = true; });
    }

    // These are temporary choices in this view. Nothing is written to a
    // customer's account, browser storage or URL when they compare designs.
    const picker = gallery.querySelector('.design-picker');
    const filters = Array.from(picker.querySelectorAll('[data-show]'));
    const shortlist = picker.querySelector('[data-show="picks"]');
    const status = picker.querySelector('[role="status"]');
    const cards = Array.from(gallery.querySelectorAll('[data-page-design]'));
    const picks = new Set();
    let filter = 'all';

    function update() {
        if (filter === 'picks' && !picks.size) filter = 'all';
        shortlist.disabled = !picks.size;
        shortlist.querySelector('span').textContent = String(picks.size);
        for (const button of filters) button.setAttribute('aria-pressed', String(button.dataset.show === filter));
        let shown = 0;
        for (const card of cards) {
            card.hidden = filter === 'picks' ? !picks.has(card) : filter !== 'all' && filter !== card.dataset.art;
            if (!card.hidden) ++shown;
        }
        gallery.dataset.show = filter;
        status.textContent = shown + (shown === 1 ? ' design shown. ' : ' designs shown. ')
            + (picks.size ? picks.size + ' shortlisted until you leave this page.' : 'Shortlist designs to compare them here.');
    }

    for (const button of filters) button.addEventListener('click', () => {
        filter = button.dataset.show;
        update();
    });
    for (const [position, card] of cards.entries()) {
        const pick = card.querySelector('[data-pick]');
        pick.hidden = false;
        pick.addEventListener('click', () => {
            const removing = picks.delete(card);
            if (!removing) picks.add(card);
            pick.setAttribute('aria-pressed', String(!removing));
            pick.title = removing ? 'Shortlist this design' : 'Remove from shortlist';
            update();
            if (card.hidden) {
                const remaining = cards.filter(item => !item.hidden);
                const next = remaining.find(item => cards.indexOf(item) > position) ?? remaining[remaining.length - 1];
                next.querySelector('[data-pick]').focus();
            } else if (removing && !picks.size) {
                pick.focus();
            }
        });
    }
    picker.hidden = false;
})();
</script>
