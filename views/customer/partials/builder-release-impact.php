<?php

use App\Services\BuilderReleaseImpact;

$areaTotals = array_count_values(array_merge(...array_values($changedAreas)));
?>
<section class="release-output" aria-labelledby="release-output">
    <svg class="release-map" aria-hidden="true" viewBox="0 0 100 100" width="100" height="100" fill="none">
        <path d="M9 32 52 7l39 26v40L48 95 9 70Z" fill="currentColor" opacity=".1"/>
        <rect x="24" y="17" width="59" height="75" rx="6" stroke="currentColor" stroke-dasharray="3 4"/>
        <rect x="17" y="10" width="59" height="75" rx="6" fill="var(--builder-stage-surface)" stroke="currentColor" stroke-width="1.5"/>
        <path d="M17 22h59" stroke="currentColor" opacity=".5"/>
        <path d="M24 16h1m5 0h1m5 0h1" stroke="currentColor" stroke-width="3" stroke-linecap="round"/>
        <g fill="currentColor">
            <rect x="24" y="29" width="45" height="7" rx="2" opacity="<?= isset($areaTotals['header']) ? 1 : '.25' ?>"/>
            <g opacity="<?= isset($areaTotals['content']) || isset($areaTotals['new']) ? 1 : '.25' ?>">
                <rect x="24" y="41" width="21" height="21" rx="3"/>
                <path d="M50 42h19v4H50zm0 8h16v3H50zm0 7h13v3H50z"/>
            </g>
            <rect x="24" y="67" width="45" height="10" rx="2" opacity="<?= isset($areaTotals['footer']) ? 1 : '.25' ?>"/>
            <path d="m83 7 3 8 8 3-8 3-3 8-3-8-8-3 8-3Z"/>
        </g>
    </svg>
    <div class="release-output-copy">
        <h3 id="release-output" tabindex="-1"><?= count($changedAreas) ?> <?= count($changedAreas) === 1 ? 'page differs' : 'pages differ' ?> from the selected release</h3>
        <?php if ($outputOnly): ?>
            <p><?php if ($outputOnly === count($changedAreas)): ?>No individual page edits. Shared settings and menus can change what visitors see.
                <?php else: ?><?= $outputOnly === 1 ? 'One page has' : $outputOnly . ' pages have' ?> changes beyond direct page edits. Check shared settings and menus too.<?php endif; ?></p>
        <?php endif; ?>
        <ul role="list" aria-label="Pages affected by area">
            <?php foreach (BuilderReleaseImpact::AREAS as $key => $label): ?>
                <?php if (isset($areaTotals[$key])): ?>
                    <li><?= $label ?> <span><span class="visually-hidden">on </span><?= $areaTotals[$key] ?><span class="visually-hidden"> <?= $areaTotals[$key] === 1 ? 'page' : 'pages' ?></span></span></li>
                <?php endif; ?>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php if ($canPreviewWebsite): ?>
        <button type="button" data-review-changes aria-haspopup="dialog" hidden>
            <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="10" cy="10" r="7"/><path d="m16 16 5 5M7 10h6m-3-3v6"/></svg>
            Preview changes
        </button>
        <template data-review-tour>
            <div class="wpv-tour">
                <div class="wpv-changes" role="group" aria-label="Changes since the selected release">
                    <span>Changes</span>
                    <select aria-label="Jump to change">
                        <option value="" disabled>Jump to change</option>
                    </select>
                    <button type="button" data-change-back aria-label="Previous change" title="Previous change">
                        <svg width="19" height="19" viewBox="0 0 24 24" aria-hidden="true"><path d="m15 5-7 7 7 7"/></svg>
                    </button>
                    <button type="button" data-change-next aria-label="Next change" title="Next change">
                        <svg width="19" height="19" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg>
                    </button>
                </div>
                <section class="wpv-metadata" aria-label="Reviewed page details" tabindex="0" hidden>
                    <small></small>
                    <h3></h3>
                    <p></p>
                </section>
            </div>
        </template>
    <?php endif; ?>
</section>
