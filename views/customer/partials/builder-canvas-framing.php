<template data-images-framing-dialog>
    <dialog class="photo-framing" aria-labelledby="framing-title">
        <header>
            <div>
                <h2 id="framing-title">Compare crops</h2>
                <bdi data-framing-name></bdi>
            </div>
            <button type="button" data-framing-close aria-label="Close crop comparison" autofocus>
                <svg width="22" height="22" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m6 6 12 12M6 18 18 6"/></svg>
            </button>
        </header>
        <div class="framing-work">
            <section data-framing-source aria-label="Original photo"></section>
            <section class="framing-results" aria-label="Photo in your layout">
                <?php foreach ([1200 => 'Desktop', 390 => 'Phone'] as $width => $device): ?>
                    <figure>
                        <figcaption>
                            <svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round">
                                <?php if ($width === 1200): ?>
                                    <rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8m-4-4v4"/>
                                <?php else: ?>
                                    <rect x="5" y="2" width="14" height="20" rx="2"/><path d="M11 18h2"/>
                                <?php endif; ?>
                            </svg>
                            <strong><?= e($device) ?></strong> <span><?= $width ?> px</span>
                            <small data-framing-fit></small>
                            <button type="button" data-framing-guide aria-label="Guide for <?= e(strtolower($device)) ?> crop on original" title="Outline the visible area on the original photo" aria-pressed="false" hidden>
                                <svg aria-hidden="true" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round">
                                    <path d="M2 6V2h4m4 0h4v4m0 4v4h-4m-4 0H2v-4"/>
                                </svg>
                                <span>Guide</span>
                            </button>
                        </figcaption>
                        <div class="framing-window" data-framing-size="<?= $width ?>"></div>
                    </figure>
                <?php endforeach; ?>
            </section>
        </div>
        <footer>
            <p role="status" aria-atomic="true" data-framing-status>Preparing both views…</p>
            <button type="button" class="studio-button" data-framing-retry hidden>Retry</button>
            <button type="button" class="studio-button" data-framing-cancel>Cancel</button>
            <button type="button" class="studio-button studio-primary" data-framing-use disabled>Use focus</button>
        </footer>
    </dialog>
</template>
