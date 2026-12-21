<?php
$builder = '/services/' . (int) $service['id'] . '/builder';
$inboxReturn = $messageListUrl($messageFolder, $messageAttention, $before);
?>
<style>
.site-form-pages { container-type: inline-size; color: var(--dash-ink); }
.site-form-pages :is(a, summary) { min-block-size: 44px; text-underline-offset: .2em; }
.site-form-pages .form-pages-back { display: inline-flex; gap: .5rem; align-items: center; font-size: .9rem; font-weight: 600; scroll-margin-block-start: 5rem; margin-bottom: .5rem; border-radius: .4rem; }
.site-form-pages .form-pages-panel { border: 1px solid var(--dash-edge); border-radius: 1rem; background: var(--dash-surface); }
.site-form-pages .form-pages-intro {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: .75rem;
    background: linear-gradient(108deg, var(--dash-surface) 40%, var(--dash-next));
    border-radius: 1rem 1rem 0 0;
}
.site-form-pages .form-pages-intro svg { flex: none; color: var(--dash-action); }
.site-form-pages :is(.form-pages-intro, .form-page-row, .form-pages-empty) { padding: clamp(1rem, 3cqi, 1.65rem); }
.site-form-pages h2 { margin: 0 0 .4rem; font-size: 1.4rem; font-weight: 650; letter-spacing: -.025em; }
.site-form-pages p { color: var(--dash-muted); font-size: .9rem; max-inline-size: 62ch; margin: 0; }
.site-form-pages .form-pages-list { list-style: none; margin: 0; padding: 0; }
.site-form-pages .form-page-row, .site-form-pages .form-pages-empty { border-top: 1px solid var(--dash-edge); }
.site-form-pages .form-page-row { display: grid; align-items: center; gap: .9rem 1.25rem; overflow-wrap: anywhere; }
.site-form-pages .form-page-name { display: flex; align-items: center; gap: .85rem; min-width: 0; }
.site-form-pages .form-page-name svg { flex: none; width: 44px; height: 48px; padding: .65rem; border-radius: .65rem; color: var(--dash-action); background: var(--dash-next); }
.site-form-pages .form-page-name h3 { font-size: 1.05rem; margin: 0 0 .15rem; font-weight: 650; }
.site-form-pages .form-page-name bdi { font-size: .875rem; color: var(--dash-muted); }
.site-form-pages .form-page-counts { display: flex; align-items: center; flex-wrap: wrap; gap: 0 .6rem; margin-top: .25rem; font-size: .825rem; color: var(--dash-muted); }
.site-form-pages .form-page-counts strong { font-variant-numeric: tabular-nums; color: var(--dash-ink); }
.site-form-pages .form-page-versions { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: .25rem .65rem; margin: 0; }
.site-form-pages .form-page-versions dt { font-size: .8rem; color: var(--dash-muted); font-weight: 500; }
.site-form-pages .form-page-versions dd { margin: .25rem 0 0; font-weight: 650; font-size: .875rem; }
.site-form-pages .form-page-state { display: inline-flex; gap: .4rem; align-items: center; }
.site-form-pages .form-page-state::before { content: ""; flex: none; border: 1.5px solid currentColor; width: .55rem; height: .55rem; border-radius: 50%; }
.site-form-pages .form-page-enabled { color: var(--dash-success-ink); }
.site-form-pages .form-page-enabled::before { background: currentColor; }
.site-form-pages .form-page-paused { color: var(--dash-warning-ink); }
.site-form-pages .form-page-paused::before { width: .45rem; border: 0; border-inline: 2px solid currentColor; border-radius: 0; }
.site-form-pages .form-page-actions { display: flex; gap: .5rem; align-items: center; flex-wrap: wrap; }
.site-form-pages .form-page-actions a { flex: 1 1 auto; font-size: .875rem; padding-inline: .7rem; }
.site-form-pages .form-pages-footer { display: flex; gap: .5rem 1.2rem; flex-wrap: wrap; align-items: center; margin-top: .75rem; }
.site-form-pages .form-pages-footer a { display: inline-flex; align-items: center; font-size: .9rem; }
.site-form-pages .form-pages-footer a:last-child { margin-inline-start: auto; }
@container (min-width: 35rem) {
    .site-form-pages .form-page-row { grid-template-columns: minmax(0, 1fr) minmax(14rem, .9fr); }
    .site-form-pages .form-page-actions { grid-column: 1 / -1; }
    .site-form-pages .form-page-actions a { flex: none; }
}
@container (min-width: 44rem) {
    .site-form-pages .form-page-row { grid-template-columns: minmax(0, 1fr) minmax(14rem, .95fr) auto; }
    .site-form-pages .form-page-actions { grid-column: auto; }
}
@container (max-width: 31rem) {
    .site-form-pages .form-pages-intro { position: relative; }
    .site-form-pages .form-pages-intro h2 { padding-inline-end: 4.65rem; margin-bottom: .65rem; }
    .site-form-pages .form-pages-intro svg { width: 4.25rem; height: auto; position: absolute; inset: .75rem 1rem auto auto; }
}
@container (max-width: 14rem) {
    .site-form-pages :is(.form-pages-intro, .form-page-row, .form-pages-empty) { padding: .45rem; }
    .site-form-pages .form-pages-intro h2 { font-size: 1.15rem; padding: 0; }
    .site-form-pages :is(.form-pages-intro, .form-page-name) svg { display: none; }
    .site-form-pages .form-page-versions { grid-template-columns: minmax(0, 1fr); }
    .site-form-pages .form-page-versions dt { margin: 0; }
    .site-form-pages .form-page-actions .btn { padding-inline: .25rem; }
    .site-form-pages .form-pages-footer a:last-child { margin-inline-start: 0; }
}
</style>
<section class="site-form-pages" aria-labelledby="form-pages-heading">
    <a class="form-pages-back" id="form-pages" href="<?= e($inboxReturn) ?>"><span aria-hidden="true">←</span> Back to messages</a>
    <?php if (!empty($messageNotice)): ?><p class="alert alert-warning" role="alert"><?= e($messageNotice) ?></p><?php endif; ?>
    <div class="form-pages-panel">
        <div class="form-pages-intro">
            <div>
                <h2 id="form-pages-heading">Form pages</h2>
                <p><?= $inboxFilterCount > 0 || $messageArchiveView
                    ? 'Page totals include all messages. Opening messages keeps your folder and other filters.'
                    : 'Edit a contact form or see messages from just that page.' ?></p>
            </div>
            <svg aria-hidden="true" width="140" height="78" viewBox="0 0 140 78" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="90" cy="35" r="30" fill="currentColor" opacity=".09" stroke="none"/>
                <path d="M49 35c21 5 19-24 39-19 12 3 10 15 24 18" stroke-dasharray="3 5"/>
                <path d="m116 11 3 6 6 3-6 3-3 6-3-6-6-3 6-3zM9 50v10m-5-5h10"/>
                <g transform="rotate(-9 39 39)">
                    <rect x="18" y="9" width="44" height="56" rx="5" fill="var(--dash-surface)"/>
                    <path d="M18 20h44M25 15h1m5 0h1M26 29h26M26 36h14"/>
                    <rect x="26" y="45" width="18" height="9" rx="2" fill="currentColor"/>
                </g>
                <g transform="rotate(8 99 52)">
                    <rect x="75" y="36" width="49" height="33" rx="5" fill="var(--dash-surface)"/>
                    <path d="m77 39 22 17 23-17m-44 27 13-13m30 13-13-13"/>
                </g>
            </svg>
        </div>
        <?php if ($formSources->pages): ?>
            <ul class="form-pages-list" role="list">
                <?php foreach ($formSources->pages as $source): ?>
                    <li class="form-page-row">
                        <div class="form-page-name">
                            <svg width="24" height="28" viewBox="0 0 24 28" fill="none" stroke="currentColor" stroke-linejoin="round" stroke-linecap="round" stroke-width="1.8" aria-hidden="true">
                                <path d="M4 2h11l6 6v18H4zM15 2v7h6M8 14h9M8 19h6"/>
                            </svg>
                            <div>
                                <h3 dir="auto"><?= e($source['title']) ?></h3>
                                <bdi dir="ltr"><?= e($source['path']) ?></bdi>
                                <?php $totals = $formSources->totals[$source['id']] ?? null; ?>
                                <?php if ($totals): ?>
                                    <div class="form-page-counts">
                                        <span>Inbox <strong><?= $totals['inbox'] ?></strong></span>
                                        <span>Archive <strong><?= $totals['archive'] ?></strong></span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <dl class="form-page-versions">
                            <?php foreach (['draft' => 'Saved draft', 'published' => 'Published'] as $key => $label): ?>
                                <?php $state = $source[$key]; ?>
                                <div>
                                    <dt><?= $label ?></dt>
                                    <dd><span class="form-page-state<?= $state === null ? '' : ($state ? ' form-page-enabled' : ' form-page-paused') ?>">
                                        <?= match (true) {
                                            $key === 'published' && $source['version'] === \App\View\BuilderPageVersion::Draft => 'Unpublished',
                                            $state === null => 'No form',
                                            $state => 'Enabled',
                                            default => 'Paused',
                                        } ?>
                                    </span></dd>
                                </div>
                            <?php endforeach; ?>
                        </dl>
                        <div class="form-page-actions">
                            <a class="btn btn-outline-secondary" href="<?= e($source['edit']) ?>"><?= $source['position'] ? 'Edit form' : 'Edit page' ?><span class="visually-hidden"> on <?= e($source['title']) ?></span></a>
                            <a class="btn btn-outline-primary" href="<?= e($messageListUrl($messageFolder, $messageAttention, source: $source['id'])) ?>">Messages<span class="visually-hidden"> from <?= e($source['title']) ?></span></a>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="form-pages-empty"><?= $formPageStart > 1 || $formSources->next || $formSources->incomplete
                ? 'No forms to show in this group of pages.' : 'Add a Contact form block to a page in Builder, then preview it before publishing.' ?></p>
        <?php endif; ?>
    </div>
    <?php if ($formSources->incomplete): ?><p class="mt-2">Some pages could not be checked. Review them in Builder.</p><?php endif; ?>
    <div class="form-pages-footer">
        <a href="<?= e($builder) ?>">Open Builder</a>
        <a href="<?= e($builder . '/releases') ?>">Publish review</a>
        <?php if ($formPageStart > 1): ?><a href="<?= e($formPageUrl()) ?>">First pages</a><?php endif; ?>
        <?php if ($formSources->next): ?><a href="<?= e($formPageUrl($formSources->next)) ?>">Check next pages <span aria-hidden="true">&nbsp;→</span></a><?php endif; ?>
    </div>
</section>
