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
        <?php $sectionLabels = \App\Services\BuilderPageDesigns::SECTION_LABELS; ?>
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
        <div class="gallery-shortlist" role="group" aria-label="Design shortlist" hidden>
            <div class="gallery-picks">
                <span data-pick-images aria-hidden="true"></span>
                <div>
                    <strong data-pick-count></strong>
                    <small data-pick-storage></small>
                </div>
            </div>
            <span data-pick-pair></span>
            <div class="gallery-pick-actions">
                <button type="button" data-show-picks aria-controls="design-results">View shortlist</button>
                <button type="button" class="site-home-button" data-compare-picks aria-haspopup="dialog" hidden>
                    Compare picks
                </button>
            </div>
        </div>
        <span class="visually-hidden" data-pick-status role="status" aria-atomic="true"></span>
        <div class="gallery-grid" id="design-results">
            <?php foreach ($startingDesigns as $key => $design): ?>
                <?php
                $sections = $design['sections'];
                $highlights = array_intersect_key($sectionLabels, array_flip($sections));
                ?>
                <article class="gallery-card">
                    <a href="/designs/<?= e($key) ?>/preview" target="_blank" rel="noopener noreferrer"
                       data-terms="<?= e(\App\Services\BuilderPageDesigns::SEARCH_TERMS[$key] ?? '') ?>"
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
                        <button type="button" data-gallery-pick aria-pressed="false" aria-label="Shortlist <?= e($design['title']) ?>" hidden>
                            <svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round"><path d="M5 5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v16l-7-5-7 5z"/></svg>
                            Shortlist
                        </button>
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
                <button type="button" data-gallery-pick aria-pressed="false" aria-label="Shortlist design" hidden>
                    <svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round"><path d="M5 5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v16l-7-5-7 5z"/></svg>
                </button>
                <button type="button" data-design-review-link aria-haspopup="dialog" aria-label="Share layout" title="Share layout" hidden disabled>
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true">
                        <path d="M9 15l6-6M10 6l2-2a5.66 5.66 0 0 1 8 8l-2 2M14 18l-2 2a5.66 5.66 0 0 1-8-8l2-2"/>
                    </svg>
                </button>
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
            <button type="button" data-mix-design="sample" aria-haspopup="dialog" hidden>Customize</button>
            <span role="status" data-gallery-note></span>
            <button type="button" class="site-home-button" data-gallery-keep>Keep &amp; see plans</button>
        </div>
    </dialog>
    <?php
        $compareDesigns = $startingDesigns;
        $compareInBuilder = false;
        require __DIR__ . '/design-comparison.php';
        require __DIR__ . '/design-layout.php';
    ?>
</section>
