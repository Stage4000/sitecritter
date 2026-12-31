<?php
[$page, $options, $reviewNonce] = $scope('page', 'options', 'nonce');
if ($page !== null) {
    [$key, $selection, $style] = $options;
    $query = http_build_query(['design_sections' => $selection, 'design_style' => $style]);
    $suffix = $query === '' ? '' : '?' . $query;
    $sample = '/designs/' . $key . '/preview' . $suffix;
    $review = '/designs/' . $key . '/review' . $suffix;
    $blocks = $page['content']['sections'];
    $accent = $page['content']['theme']['accent'];
    $saved = $key . ($selection ? ':' . $selection : '') . ($style ? '~' . $style : '');
    $look = $style === null ? 'Original style'
        : (array_search($style, \App\Services\BuilderDesignStyle::PRESETS, true) ?: 'Custom style');
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <?php if ($page !== null) \App\View\DefaultLayout::renderAppearance($reviewNonce); ?>
    <title><?= e($page['title'] ?? 'Layout unavailable') ?> · SiteCritter</title>
    <link rel="stylesheet" href="/assets/design-review.css?v=3">
    <?php if ($page !== null): ?>
        <script type="module" src="/assets/design-review.js?v=protected-photos-20261231"></script>
    <?php endif; ?>
</head>
<body class="review-page">
<?php if ($page !== null): ?>
    <a class="review-skip" href="#review-actions">Skip to layout actions</a>
<?php endif; ?>
<header class="review-bar">
    <a class="review-brand" href="/" aria-label="SiteCritter home">
        <svg width="32" height="32" viewBox="0 0 32 32" aria-hidden="true">
            <rect width="32" height="32" rx="10" fill="currentColor"/>
            <path d="m11 11-5 5 5 5m10-10 5 5-5 5M18 8l-4 16" fill="none" stroke="white" stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2"/>
        </svg>
        <span>SiteCritter</span>
    </a>
    <?php if ($page !== null): ?>
        <div class="review-sizes" role="group" aria-label="Preview size" hidden>
            <button type="button" data-view="fit" aria-pressed="true">Fit</button>
            <button type="button" data-view="1200" aria-pressed="false" title="Desktop" aria-label="Desktop preview">
                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="4" width="20" height="13" rx="2"/><path d="M8 21h8m-4-4v4"/></svg>
                <span>Desktop</span>
            </button>
            <button type="button" data-view="768" aria-pressed="false" title="Tablet" aria-label="Tablet preview">
                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="2" width="16" height="20" rx="2"/><path d="M11 19h2"/></svg>
                <span>Tablet</span>
            </button>
            <button type="button" data-view="390" aria-pressed="false" title="Phone" aria-label="Phone preview">
                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="6" y="2" width="12" height="20" rx="2"/><path d="M11 19h2"/></svg>
                <span>Phone</span>
            </button>
            <button type="button" data-compare-sizes aria-pressed="false" title="Compare desktop and phone" aria-label="Compare desktop and phone" aria-controls="review-comparison">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M11 17H2V4h19v3M5 21h6m-3-4v4"/><rect x="14" y="9" width="8" height="12" rx="1.6"/></svg>
                <span>Compare</span>
            </button>
        </div>
        <button class="review-share" type="button" aria-label="Share layout" data-design-review-link aria-haspopup="dialog" hidden>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 15l6-6M10 6l2-2a5.66 5.66 0 0 1 8 8l-2 2M14 18l-2 2a5.66 5.66 0 0 1-8-8l2-2"/></svg>
            Share
        </button>
    <?php endif; ?>
</header>
<?php if ($page === null): ?>
    <main class="review-missing">
        <img alt="" width="152" src="/assets/sitecritter-guide-mascot.webp">
        <h1>This layout is unavailable</h1>
        <p>The link may be incomplete, or one of the designs may have changed. Any layout you kept in this tab is safe.</p>
        <a href="/#page-designs">Browse designs</a>
    </main>
<?php else: ?>
    <main class="review-main" data-review="<?= e($review) ?>">
        <div class="review-stage">
            <div class="review-comparison" id="review-comparison" hidden>
                <div class="review-switch" role="group" aria-label="Show one screen">
                    <button type="button" data-screen-choice="wide" aria-pressed="true" aria-label="Desktop" title="Desktop">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="13" rx="2"/><path d="M8 21h8m-4-4v4"/></svg>
                        <span>Desktop</span>
                    </button>
                    <button type="button" data-screen-choice="phone" aria-pressed="false" aria-label="Phone" title="Phone">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="6" y="2" width="12" height="20" rx="2"/><path d="M11 19h2"/></svg>
                        <span>Phone</span>
                    </button>
                </div>
                <label><span>Desktop</span>
                    <select aria-label="Desktop width" data-sample-width="wide">
                        <option value="1024">1024 px</option>
                        <option value="1200" selected>1200 px</option>
                        <option value="1440">1440 px</option>
                    </select>
                </label>
                <span class="review-linked">
                    <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M9 6H7a6 6 0 0 0 0 12h2m6 0h2a6 6 0 0 0 0-12h-2M8 12h8"/></svg>
                    Linked scrolling
                </span>
                <label><span>Phone</span>
                    <select aria-label="Phone width" data-sample-width="phone">
                        <option value="320">320 px</option>
                        <option value="390" selected>390 px</option>
                        <option value="430">430 px</option>
                    </select>
                </label>
            </div>
            <div class="review-screen">
                <iframe title="Sample website" src="<?= e($sample) ?>" sandbox="allow-same-origin" referrerpolicy="no-referrer"></iframe>
            </div>
            <div class="review-screen review-phone" hidden></div>
            <div class="review-error" role="alert" hidden>
                <p>We couldn’t verify this preview. Check your connection and try again.</p>
                <button type="button" data-retry-review>Retry preview</button>
            </div>
        </div>
        <div class="review-info">
            <div class="review-heading">
                <div class="review-eyebrow">Sample layout</div>
                <img class="review-guide" width="82" height="66" alt="" src="/assets/sitecritter-guide-mascot.webp">
                <h1><?= e($page['title']) ?></h1>
                <div class="review-meta">
                    <span><?= count($blocks) ?> sections</span>
                    <span class="review-swatch" style="--swatch:<?= e($accent) ?>"><?= e($look) ?></span>
                </div>
            </div>
            <div class="review-jump">
                <h2>On this page</h2>
                <ol>
                    <?php foreach ($blocks as $index => $block): ?>
                        <li>
                            <button type="button" data-review-section="<?= e($block['style']['layout']) ?>" disabled>
                                <span aria-hidden="true"><?= sprintf('%02d', $index + 1) ?></span>
                                <span><?= e($block['heading']) ?></span>
                            </button>
                        </li>
                    <?php endforeach; ?>
                </ol>
                <label hidden>Jump to section<select></select></label>
            </div>
            <div class="review-actions" id="review-actions" tabindex="-1">
                <p id="review-guidance" role="status">Sample content only. Nothing is published.</p>
                <button type="button" data-mix-design="review" hidden aria-haspopup="dialog">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h10m4 0h4M3 17h4m4 0h10"/><circle cx="15" cy="7" r="2.5"/><circle cx="9" cy="17" r="2.5"/></svg>
                    Customize
                </button>
                <button type="button" class="review-primary" data-use-sample="<?= e($saved) ?>" hidden>Use layout</button>
                <a class="review-continue" href="/#website-plans" hidden>Continue to SiteCritter <span aria-hidden="true">→</span></a>
                <a class="review-browse" href="/#page-designs">Browse designs on SiteCritter</a>
            </div>
        </div>
    </main>
    <dialog class="review-confirm" aria-labelledby="review-confirm-title" aria-describedby="review-confirm-detail">
        <h2 id="review-confirm-title">Replace your layout?</h2>
        <p id="review-confirm-detail">You already have a design in this tab. Replacing it changes the suggestion for your next page. Saved pages stay as they are.</p>
        <div>
            <button type="button" data-back autofocus>Cancel</button>
            <button type="button" data-replace class="review-primary">Replace layout</button>
        </div>
    </dialog>
    <?php require __DIR__ . '/partials/design-layout.php'; ?>
<?php endif; ?>
</body>
</html>
