<?php
// A one-page design can supply different copy for the same catalog layout.
// Share those public examples with the editor, independently of the draft.
// Never include uploads, other pages or customer-created library sections.
$starterSamples = [];
foreach (\App\Services\BuilderPageDesigns::directory() as $starterKey => $starter) {
    $starterPage = \App\Services\BuilderPageDesigns::page($starterKey);
    $starterSamples[] = ['title' => $starter['title'], 'blocks' => $starterPage['content']['sections']];
}
$newPublicDraft = $mode === 'create' && $sectionLibraryAllowed && ($access_policy ?? null) === null;
if (($canvasHasHistory || $newPublicDraft) && \App\View\SiteNavigationView::isDirectVisit($authUser ?? null)) {
    $siteSample = \App\View\BuilderSiteExamples::editorSample($displayStack);
    if ($siteSample !== null) {
        $starterSamples[] = $siteSample;
    }
}
?>
<script type="application/json" data-starter-samples><?= json_encode($starterSamples, JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?></script>
<template data-sample-invitation>
    <div class="sample-invitation" hidden>
        <button type="button" data-sample-open="guided" aria-haspopup="dialog">
            <img alt="" width="40" height="40" src="/assets/scenes/sitecritter-guide-red-v2-512.webp">
            <span>Personalize starter text <small></small></span>
        </button>
        <button type="button" data-sample-dismiss aria-label="Dismiss starter text reminder" title="Dismiss reminder">
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><path d="M5 5l10 10M15 5L5 15"/></svg>
        </button>
    </div>
</template>
<template data-sample-dialog>
    <dialog class="sample-review" aria-labelledby="sample-heading" aria-describedby="sample-intro">
        <header class="sample-bar">
            <div class="sample-title">
                <button type="button" data-sample-close aria-label="Back to editor" title="Back to editor" autofocus>
                    <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M20 12H4m7 7-7-7 7-7"/></svg>
                </button>
                <div><small>Page content</small><h2 id="sample-heading">Personalize text</h2></div>
            </div>
            <div class="sample-switch" role="group" aria-label="Preview version">
                <button type="button" data-sample-mode="before" aria-pressed="false">Before</button>
                <button type="button" data-sample-mode="after" aria-pressed="true">After</button>
            </div>
            <div class="sample-switch" role="group" aria-label="Preview width">
                <button type="button" data-sample-size="fit" aria-pressed="true">Fit</button>
                <?php foreach ([
                    1200 => ['Desktop', 'M3 4h18v13H3zM12 17v3m-4 0h8'],
                    768 => ['Tablet', 'M5 3h14v18H5zM11 18h2'],
                    390 => ['Phone', 'M7 3h10v18H7zM11 18h2'],
                ] as $sampleWidth => [$sampleDevice, $sampleIcon]): ?>
                    <button type="button" data-sample-size="<?= $sampleWidth ?>" aria-pressed="false"
                            aria-label="<?= $sampleDevice ?>" title="<?= $sampleDevice ?> · <?= $sampleWidth ?> px">
                        <svg aria-hidden="true" viewBox="0 0 24 24"><path d="<?= $sampleIcon ?>"/></svg>
                    </button>
                <?php endforeach; ?>
            </div>
        </header>
        <div class="sample-stage">
            <div class="sample-caption">
                <span data-sample-context></span>
                <span data-sample-width></span>
            </div>
            <div class="sample-viewport">
                <div class="visual-preview" data-sample-frame></div>
                <div data-sample-loading role="status" hidden>Updating preview…</div>
                <div class="sample-unavailable" hidden>
                    <p></p>
                    <button type="button" data-sample-retry>Retry preview</button>
                </div>
            </div>
        </div>
        <section class="sample-inspector" aria-label="Starter text review">
            <div class="sample-content">
                <div class="sample-progress">
                    <div>
                        <strong data-sample-count></strong>
                        <button type="button" data-sample-priority hidden></button>
                    </div>
                    <progress aria-label="Text reviewed"></progress>
                </div>
                <div class="sample-navigation">
                    <button type="button" data-sample-prev-block aria-label="Previous block" title="Previous block">
                        <svg aria-hidden="true" viewBox="0 0 24 24"><path d="m15 5-7 7 7 7"/></svg>
                    </button>
                    <select data-sample-block aria-label="Block with starter text"></select>
                    <button type="button" data-sample-next-block aria-label="Next block" title="Next block">
                        <svg aria-hidden="true" viewBox="0 0 24 24"><path d="m9 5 7 7-7 7"/></svg>
                    </button>
                </div>
                <div class="sample-scroll">
                    <div class="sample-guide">
                        <img src="/assets/scenes/sitecritter-guide-red-v2-512.webp" width="512" height="341" alt="">
                        <div>
                            <p id="sample-intro">These words match starter examples. Change what you need and keep the rest.</p>
                        </div>
                    </div>
                    <div class="sample-group">
                        <strong data-sample-origin></strong>
                        <button type="button" data-sample-keep-block>Keep rest of block</button>
                    </div>
                    <div data-sample-fields></div>
                    <p class="sample-scope">Choose Done or Apply to keep your checks until the draft changes or you close the editor. Review photos and links separately.</p>
                </div>
            </div>
            <section class="sample-edits" data-sample-edits hidden aria-labelledby="sample-edits-title">
                <h3 id="sample-edits-title" tabindex="-1">Review edits</h3>
                <p>Choose which edits to apply. Unchecked fields keep their original text.</p>
                <ol data-sample-items></ol>
            </section>
            <footer>
                <div data-sample-actions>
                    <p data-sample-note role="status"></p>
                    <div class="sample-actions">
                        <button type="button" data-sample-next><span>Review field</span>
                            <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M4 12h16m-7-7 7 7-7 7"/></svg>
                        </button>
                        <button type="button" data-sample-problem hidden>Go to field</button>
                        <button type="button" data-sample-review hidden>Review edits</button>
                        <button type="button" class="sample-primary" data-sample-apply>Done</button>
                    </div>
                </div>
                <div data-sample-discard hidden role="group" aria-labelledby="sample-discard-label">
                    <strong id="sample-discard-label">Discard your text edits?</strong>
                    <button type="button" data-sample-continue>Keep editing</button>
                    <button type="button" data-sample-leave>Discard edits</button>
                </div>
            </footer>
        </section>
    </dialog>
</template>
