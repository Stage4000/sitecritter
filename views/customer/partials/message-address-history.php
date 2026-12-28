<style>
.site-message-detail .address-history {
    margin-block-start: 1.25rem;
    padding: 1.25rem;
    border: 1px solid var(--dash-edge);
    border-radius: .85rem;
    background: var(--dash-surface);
    scroll-margin-block-start: 6rem;
    overflow-wrap: anywhere;
}
.site-message-detail .address-history:focus-visible { outline: 2px solid var(--dash-action); outline-offset: 3px; }
.address-history header, .address-history nav, .address-history .match-data {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    justify-content: space-between;
    gap: .25rem 1rem;
}
.address-history header > div { flex: 1 1 16rem; min-inline-size: 0; }
.address-history h2 { font-size: 1.2rem; margin: 0; }
.address-history header bdi { color: var(--dash-action); font-weight: 600; }
.address-history p, .address-history .match-data { margin: .5rem 0 0; color: var(--dash-muted); font-size: .875rem; }
.address-history ol { margin: .75rem 0 0; padding: 0; list-style: none; }
.address-history li { position: relative; }
.address-history li:not(:last-child)::before {
    content: "";
    position: absolute;
    inset: 2.75rem auto -1rem 1.5rem;
    border-inline-start: 1px solid var(--dash-edge);
}
.site-message-detail .address-history .address-match {
    display: grid;
    position: relative;
    grid-template-columns: 2rem minmax(0, 1fr);
    align-items: start;
    gap: .2rem .875rem;
    padding: 1rem .5rem;
    border-radius: .625rem;
    text-decoration: none;
    color: var(--dash-ink);
}
.address-match > svg {
    grid-row: span 3;
    border-radius: 50%;
    padding: .375rem;
    background: var(--dash-subtle);
    color: var(--dash-muted);
}
.address-match .match-pending { background: var(--dash-next); color: var(--dash-action); }
.address-history .match-data { margin: 0; font-variant-numeric: tabular-nums; }
.address-history .match-data strong { color: var(--dash-ink); font-size: 1rem; }
.address-history .match-action { font-weight: 650; color: var(--dash-action); }
.address-history .address-match:is(:focus-visible,:hover) { background: var(--dash-subtle); }
.address-history .address-match:is(:focus-visible,:hover) .match-action { text-decoration: underline; }
.address-history nav { border-top: 1px solid var(--dash-edge); padding-block-start: .75rem; }
.address-history nav > a:first-child { display: inline-flex; align-items: center; min-block-size: 44px; font-size: .875rem; }
.address-history nav > div { display: flex; flex-wrap: wrap; gap: .5rem; }
@container message-detail (max-width: 23rem) {
    .site-message-detail .address-history { padding: 1rem .75rem; }
    .site-message-detail .address-history .address-match { padding: .875rem 0; gap: .5rem; }
    .address-history .address-match > svg { grid-row: auto; }
    .address-history .address-match > :is(bdi, .match-data:last-child) { grid-column: 1 / -1; }
    .address-history li::before { display: none; }
    .address-history li { border-top: 1px solid var(--dash-edge); }
    .address-history .match-data { flex-direction: column; align-items: start; }
}
@container message-detail (max-width: 15rem) {
    .site-message-detail .address-history .address-match { grid-template-columns: minmax(0, 1fr); }
    .address-history .address-match > svg { display: none; }
}
@container message-detail (max-width: 9rem) {
    .site-message-detail .address-history { margin-inline: -.25rem; padding-inline: .25rem; }
}
</style>
<section class="address-history" id="address-history" tabindex="-1" aria-labelledby="address-history-title">
    <header>
        <div>
            <h2 id="address-history-title">Other messages with this email</h2>
            <bdi><?= e($messageReplyAddress) ?></bdi>
        </div>
        <a class="btn btn-outline-secondary" href="<?= e($messageDetailPath . $messageListSuffix) ?>#message-history-link">Close history</a>
    </header>
    <?php if (!isset($addressHistory)): ?>
        <p>We couldn’t load the other messages. <a href="<?= e($historyUrl($historyBefore)) ?>">Try again</a></p>
    <?php elseif ($addressHistory->messages === []): ?>
        <p><?= isset($historyBefore) ? 'No older matches.' : 'No other messages use this exact address in this website’s inbox or archive.' ?></p>
    <?php else: ?>
        <p>Exact matches in this website’s inbox and archive, across all filters. An address can be shared.</p>
        <ol aria-label="Matching messages">
            <?php foreach ($addressHistory->messages as $match): ?>
                <?php $matchUrl = $messageWorkspacePath . '/' . $match['id'] . ($match['archived'] ? '?view=archived' : ''); ?>
                <li>
                    <a class="address-match" href="<?= e($matchUrl) ?>" target="_blank" rel="noopener noreferrer">
                        <svg class="<?= $match['reviewed'] ? '' : 'match-pending' ?>" width="100%" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" aria-hidden="true">
                            <?php if ($match['archived']): ?>
                                <path d="M3 4h18v4H3zM5 8v12h14V8m-10 4h6"/>
                            <?php else: ?>
                                <rect x="2" y="5" width="20" height="14" rx="2"/><path d="m3 6 9 7 9-7"/>
                            <?php endif; ?>
                        </svg>
                        <span class="match-data">
                            <strong><bdi><?= e($match['name']) ?></bdi></strong>
                            <span><?= e($match['received']) ?></span>
                        </span>
                        <bdi><?= e($match['preview']) ?></bdi>
                        <span class="match-data">
                            <span><?= $match['archived'] ? 'Archive' : 'Inbox' ?> · <?= $match['reviewed'] ? 'Reviewed' : 'Needs review' ?> · <bdi><?= e($match['page']) ?></bdi></span>
                            <span class="match-action">Open in new tab <span aria-hidden="true">↗</span></span>
                        </span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ol>
    <?php endif; ?>
    <?php if (isset($historyBefore) || !empty($addressHistory->messages)): ?>
        <nav aria-label="Address history pages">
            <a href="#website-message-heading">Back to original message&nbsp;<span aria-hidden="true">↑</span></a>
            <div>
                <?php if (isset($historyBefore)): ?>
                    <a class="btn btn-outline-secondary" href="<?= e($historyUrl()) ?>">Newest matches</a>
                <?php endif; ?>
                <?php if (isset($addressHistory->nextBefore)): ?>
                    <a class="btn btn-outline-secondary" href="<?= e($historyUrl($addressHistory->nextBefore)) ?>">Older matches <span aria-hidden="true">→</span></a>
                <?php endif; ?>
            </div>
        </nav>
    <?php endif; ?>
</section>
