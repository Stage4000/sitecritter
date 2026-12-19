<section class="home-gallery" id="page-designs" tabindex="-1" aria-labelledby="designs-title">
    <div class="gallery-heading">
        <div>
            <p class="site-home-eyebrow">One-page designs</p>
            <h2 id="designs-title">Start with a complete page.</h2>
            <p>Preview every section before signup. <a href="#builder-sample">Try a design in the sample editor</a></p>
        </div>
        <button type="button" data-gallery-toggle aria-controls="design-shelf" aria-expanded="false" hidden>
            <span>View all <?= count($startingDesigns) ?> designs</span>
            <span hidden>Featured only</span>
            <svg aria-hidden="true" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 5l6 6 6-6"/></svg>
        </button>
    </div>
    <div id="design-shelf">
        <div class="gallery-filter" hidden>
            <div>
                <label for="design-artwork">Artwork</label>
                <select id="design-artwork">
                    <option value="all">All designs</option>
                    <option value="photo">Photography</option>
                    <option value="illustration">Illustrations</option>
                </select>
            </div>
            <span role="status"></span>
        </div>
        <div class="gallery-grid">
            <?php foreach ($startingDesigns as $key => $design): ?>
                <a href="/designs/<?= e($key) ?>/preview" target="_blank" rel="noopener noreferrer"
                   data-start-design="<?= e($key) ?>" data-art="<?= e($design['art']) ?>">
                    <img src="/assets/builder-demos/start-<?= e($key) ?>.webp" width="800" height="500"
                         alt="" loading="lazy" decoding="async">
                    <span class="gallery-caption">
                        <span>
                            <small><?= e($design['label']) ?></small>
                            <strong><?= e($design['title']) ?></strong>
                        </span>
                        <span class="gallery-arrow" aria-hidden="true">↗</span>
                    </span>
                    <span class="visually-hidden" data-gallery-action>Preview in a new tab</span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
    <dialog class="gallery-viewer" aria-labelledby="gallery-preview-title">
        <div class="gallery-bar">
            <div aria-live="polite" aria-atomic="true">
                <small><span data-gallery-label></span><bdi data-gallery-position></bdi></small>
                <h3 id="gallery-preview-title"></h3>
            </div>
            <div class="gallery-nav">
                <button type="button" data-gallery-step="-1" aria-label="Previous design">←</button>
                <button type="button" data-gallery-step="1" aria-label="Next design">→</button>
                <button type="button" data-gallery-close aria-label="Close preview" autofocus>×</button>
            </div>
        </div>
        <div class="gallery-stage">
            <div data-gallery-frame></div>
            <div class="gallery-notice" hidden>
                <span role="status"></span>
                <button type="button" data-gallery-retry>Retry preview</button>
            </div>
        </div>
        <div class="gallery-controls">
            <button type="button" data-gallery-phone aria-pressed="false">
                <svg aria-hidden="true" width="16" height="20" viewBox="0 0 16 20" fill="none" stroke="currentColor" stroke-width="1.6">
                    <rect x="2" y="1" width="12" height="18" rx="2"/><path d="M6 16h4"/>
                </svg>Phone preview
            </button>
            <span role="status" data-gallery-note></span>
            <button type="button" class="site-home-button" data-gallery-keep>Keep &amp; see plans</button>
        </div>
    </dialog>
</section>
