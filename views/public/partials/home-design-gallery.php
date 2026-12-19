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
        <?php $sectionLabels = ['pricing' => 'Pricing', 'faq' => 'FAQ', 'process' => 'How it works', 'facts' => 'Key facts', 'features' => 'Features', 'cards' => 'Service cards']; ?>
        <div class="gallery-filter" hidden>
            <label class="gallery-search">
                <span class="visually-hidden">Search designs</span>
                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
                <input type="search" placeholder="Search by business or goal" maxlength="120" autocomplete="off" aria-controls="design-results">
            </label>
            <div>
                <label for="design-section">Includes</label>
                <select id="design-section" aria-controls="design-results">
                    <option value="">Any section</option>
                    <?php foreach ($sectionLabels as $type => $label): ?>
                        <option value="<?= e($type) ?>"><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="design-artwork">Artwork</label>
                <select id="design-artwork" aria-controls="design-results">
                    <option value="all">All designs</option>
                    <option value="photo">Photography</option>
                    <option value="illustration">Illustrations</option>
                </select>
            </div>
            <button type="button" data-gallery-clear>Clear filters</button>
            <span role="status" aria-atomic="true"></span>
        </div>
        <div class="gallery-grid" id="design-results">
            <?php foreach ($startingDesigns as $key => $design): ?>
                <?php
                $sections = $design['sections'];
                $highlights = array_intersect_key($sectionLabels, array_flip($sections));
                ?>
                <article class="gallery-card">
                    <a href="/designs/<?= e($key) ?>/preview" target="_blank" rel="noopener noreferrer"
                       data-start-design="<?= e($key) ?>" data-art="<?= e($design['art']) ?>" data-sections="<?= e(implode(' ', $sections)) ?>">
                        <img src="/assets/builder-demos/start-<?= e($key) ?>.webp" width="800" height="500"
                             alt="" loading="lazy" decoding="async">
                        <span class="gallery-caption">
                            <span>
                                <small><?= e($design['label']) ?></small>
                                <strong><?= e($design['title']) ?></strong>
                            </span>
                            <span class="gallery-arrow" aria-hidden="true">↗</span>
                        </span>
                        <span class="gallery-description"><?= e($design['description']) ?></span>
                        <span class="visually-hidden" data-gallery-action>Preview in a new tab</span>
                    </a>
                    <footer>
                        <span><?= e(implode(' · ', [count($sections) . ' sections', ...array_values($highlights)])) ?></span>
                        <button type="button" data-gallery-compare aria-haspopup="dialog" aria-label="Compare <?= e($design['title']) ?>" hidden>
                            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><rect x="3" y="4" width="7" height="16" rx="1.5"/><rect x="14" y="4" width="7" height="16" rx="1.5"/></svg>
                            Compare
                        </button>
                    </footer>
                </article>
            <?php endforeach; ?>
        </div>
        <p class="gallery-empty" hidden>No designs match those filters. Try another search or clear the filters to see every design.</p>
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
            <button type="button" data-compare-open aria-haspopup="dialog"><svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><rect x="3" y="4" width="7" height="16" rx="1.5"/><rect x="14" y="4" width="7" height="16" rx="1.5"/></svg> Compare</button>
            <span role="status" data-gallery-note></span>
            <button type="button" class="site-home-button" data-gallery-keep>Keep &amp; see plans</button>
        </div>
    </dialog>
    <dialog class="gallery-comparison" aria-labelledby="gallery-compare-title">
        <header>
            <h3 id="gallery-compare-title">Compare<span> designs</span></h3>
            <div class="compare-sizes" role="group" aria-label="Preview both designs">
                <button type="button" data-compare-size="fit" aria-pressed="true">Fit</button>
                <button type="button" data-compare-size="1200" aria-pressed="false">Desktop</button>
                <button type="button" data-compare-size="390" aria-pressed="false">Phone</button>
            </div>
            <label>
                <span class="visually-hidden">Jump to a shared section</span>
                <select data-compare-jump>
                    <option value="">Jump to…</option>
                    <option value="hero">Page top</option>
                    <option value="content">Story</option>
                    <?php foreach ($sectionLabels as $type => $label): ?>
                        <option value="<?= e($type) ?>"><?= e($label) ?></option>
                    <?php endforeach; ?>
                    <option value="form">Contact form</option>
                </select>
            </label>
            <button type="button" data-compare-close aria-label="Close comparison" autofocus>×</button>
        </header>
        <div class="compare-switch" role="group" aria-label="Design to show">
            <?php foreach (['A', 'B'] as $side): ?>
                <button type="button" data-compare-switch="<?= e($side) ?>" aria-pressed="<?= $side === 'A' ? 'true' : 'false' ?>">
                    <b><?= e($side) ?></b><span></span>
                </button>
            <?php endforeach; ?>
        </div>
        <div class="compare-pair">
            <?php foreach (['A', 'B'] as $side): ?>
                <section data-compare-side="<?= e($side) ?>" aria-label="Design <?= e($side) ?>">
                    <div class="compare-picker">
                        <label>
                            <b aria-hidden="true"><?= e($side) ?></b>
                            <select aria-label="Choose design <?= e($side) ?>">
                                <?php foreach ($startingDesigns as $key => $design): ?>
                                    <option value="<?= e($key) ?>"><?= e($design['title']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <button type="button" class="site-home-button" data-compare-keep disabled>
                            <span>Keep<span> &amp; see plans</span></span>
                            <svg aria-hidden="true" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="1.8"><path d="M2 8h11m-5-5 5 5-5 5"/></svg>
                        </button>
                    </div>
                    <div class="gallery-stage">
                        <div data-gallery-frame></div>
                        <div class="gallery-notice" hidden>
                            <span role="status"></span>
                            <button type="button" data-compare-retry>Retry preview</button>
                        </div>
                    </div>
                </section>
            <?php endforeach; ?>
        </div>
        <p role="status" data-compare-note></p>
    </dialog>
</section>
