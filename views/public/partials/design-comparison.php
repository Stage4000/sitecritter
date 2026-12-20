<link rel="stylesheet" href="/assets/design-comparison.css?v=1">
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
                            <?php foreach ($compareDesigns as $key => $design): ?>
                                <option value="<?= e($key) ?>"><?= e($design['title']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <?php if ($compareInBuilder): ?>
                        <a class="site-home-button btn btn-primary" data-compare-keep aria-disabled="true">Use design</a>
                    <?php else: ?>
                        <button type="button" class="site-home-button" data-compare-keep disabled>
                            <span>Keep<span> &amp; see plans</span></span>
                            <svg aria-hidden="true" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="1.8"><path d="M2 8h11m-5-5 5 5-5 5"/></svg>
                        </button>
                    <?php endif; ?>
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
