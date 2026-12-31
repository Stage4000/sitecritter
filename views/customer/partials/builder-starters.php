<?php
// Whole-site replacement belongs exclusively on the Builder overview.
$pageChooser = ($mode ?? null) === 'create';
$keepPages = !$pageChooser && \App\Services\BuilderReplacementReview::hasPublicationHistory($website);
$replacementVersion = $pageChooser || $keepPages ? null : \App\Services\BuilderReplacementReview::version($website);
?>
<link rel="stylesheet" href="/assets/builder-starters.css?v=complete-sites-1">
<script src="/assets/builder-starters.js?v=confirm-3" defer></script>
<details class="starter-gallery mb-4" data-starter-gallery<?= !$pageChooser && !$website['pages'] ? ' open' : '' ?>>
    <summary id="builder-starters">
        <?php if ($pageChooser): ?>
            <span class="starter-art-stack" aria-hidden="true">
                <?php foreach (array_slice($website['available_templates'], 0, 3) as $starter): ?>
                    <?php require __DIR__ . '/builder-starter-art.php'; ?>
                <?php endforeach; ?>
            </span>
            <span>Choose a page design</span>
        <?php else: ?>
            <span>Page starters</span>
        <?php endif; ?>
        <span class="starter-total"><?= count($website['available_templates']) ?> <?= count($website['available_templates']) === 1 ? 'design' : 'designs' ?></span>
    </summary>
    <div class="starter-body">
        <p class="starter-guidance">
            <?php if ($pageChooser): ?>
                Preview sample pages in a new tab. Choosing a page opens a new draft here, so save any edits you want to keep first.
            <?php else: ?>
                Preview sample pages in a new tab, or choose a title to start an editable draft. Your other pages stay in place.
            <?php endif; ?>
        </p>
        <?php if ($keepPages): ?>
            <div class="starter-loaded" data-starter-history>
                <div>
                    <strong>Refresh your design one page at a time</strong>
                    <p>We keep previously published pages so your contact forms and earlier releases keep working.</p>
                </div>
                <?php if (($directSiteVisit ?? false) && !empty($homepageTargets)): ?>
                    <a class="d-inline-flex align-items-center" href="#builder-homepage-switch">Change the saved homepage</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <div class="starter-search" hidden>
            <div class="starter-inputs">
                <div class="starter-field">
                    <label for="starter-search" class="starter-query-label">Find a design or page</label>
                    <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                        <circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/>
                    </svg>
                    <input class="form-control" type="search" id="starter-search" placeholder="Find a design or page" maxlength="120" autocomplete="off" aria-controls="starter-results">
                </div>
                <button type="button" class="btn btn-outline-secondary" data-clear-starters hidden>Clear search</button>
                <button type="button" class="btn btn-outline-secondary" data-show-shortlist aria-controls="starter-results" hidden></button>
            </div>
            <p role="status" data-starter-status></p>
        </div>
        <div class="starter-results" id="starter-results">
            <?php foreach ($website['available_templates'] as $starter): ?>
                <?php $templatePageOptions = array_values((array) ($starter['page_options'] ?? [])); ?>
                <article class="starter-design" id="starter-set-<?= (int) $starter['id'] ?>" tabindex="-1" aria-labelledby="starter-title-<?= (int) $starter['id'] ?>">
                    <div class="starter-cover">
                        <?php require __DIR__ . '/builder-starter-art.php'; ?>
                        <?php if ($templatePageOptions !== []): ?>
                            <div class="starter-cover-actions">
                                <a class="starter-sample" href="/templates/<?= (int) $starter['id'] ?>/preview" target="_blank" rel="noopener noreferrer"
                                   aria-label="Preview site <?= e($starter['name']) ?> with sample content (opens in a new tab)">Preview site <span aria-hidden="true">↗</span></a>
                                <button type="button" hidden data-shortlist-design aria-pressed="false"
                                        aria-label="Shortlist <?= e($starter['name']) ?>" title="Shortlist this design while you browse">
                                    <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round">
                                        <path d="M5 3h14v18l-7-5-7 5Z"/>
                                    </svg>
                                    Shortlist
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="starter-copy">
                        <div class="starter-intro">
                            <p class="starter-category" data-starter-key><?= e($starter['category']) ?></p>
                            <h3 id="starter-title-<?= (int) $starter['id'] ?>" data-starter-key><?= e($starter['name']) ?></h3>
                            <p class="starter-description" data-starter-key><?= e($starter['description']) ?></p>
                            <?php if ($templatePageOptions !== []): ?>
                                <button class="starter-compare" type="button" hidden aria-controls="starter-results">View shortlist</button>
                            <?php endif; ?>
                        </div>
                        <?php if ($templatePageOptions === []): ?>
                            <p>There are no pages in this design yet.</p>
                        <?php else: ?>
                            <div class="starter-choices">
                                <?php if (!$pageChooser && ($builder_starter_pages_allowed ?? false) && $website['pages'] && count($templatePageOptions) > 1 && count($templatePageOptions) <= 100): ?>
                                    <a class="btn btn-outline-primary d-flex justify-content-center align-items-center gap-2 my-2"
                                       style="min-height:44px" href="/services/<?= (int) $service['id'] ?>/builder/templates/<?= (int) $starter['id'] ?>/add">
                                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                            <rect x="7" y="3" width="14" height="14" rx="2"/><path d="M3 7v12a2 2 0 0 0 2 2h12M11 10h6m-3-3v6"/>
                                        </svg>
                                        <span>Choose pages to add<span class="visually-hidden"> from <?= e($starter['name']) ?></span></span>
                                    </a>
                                <?php endif; ?>
                                <h4>Start with one page</h4>
                                <ul class="starter-pages">
                                    <?php foreach ($templatePageOptions as $option): ?>
                                        <li data-starter-page="<?= e($option['page_slug']) ?>">
                                            <a class="starter-edit" href="/services/<?= (int) $service['id'] ?>/builder/pages/create?template_page_id=<?= (int) $option['page_id'] ?>"
                                               aria-label="<?= e($option['page_title']) ?> — start a new page from <?= e($starter['name']) ?> (<?= e($option['page_slug']) ?>)">
                                                <span data-starter-key><?= e($option['page_title']) ?></span>
                                                <span aria-hidden="true">→</span>
                                            </a>
                                            <a class="starter-preview" href="/templates/<?= (int) $starter['id'] ?>/preview?page=<?= (int) $option['page_id'] ?>" target="_blank" rel="noopener noreferrer"
                                               aria-label="Preview <?= e($option['page_title']) ?> from <?= e($starter['name']) ?> (<?= e($option['page_slug']) ?>, opens in a new tab)">Preview <span aria-hidden="true">↗</span></a>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                            <?php if (!$pageChooser && !$keepPages): ?>
                            <details class="starter-replace" name="builder-replacement">
                                <summary><?= $website['pages'] ? 'Replace all pages' : 'Use the full design' ?><span class="visually-hidden"> with <?= e($starter['name']) ?></span></summary>
                                <form method="post" action="/services/<?= (int) $service['id'] ?>/builder/templates/apply" autocomplete="off">
                                    <?= csrf_input() ?>
                                    <input type="hidden" name="template_id" value="<?= (int) $starter['id'] ?>">
                                    <input type="hidden" name="replacement_version" value="<?= e($replacementVersion) ?>">
                                    <p id="starter-effect-<?= (int) $starter['id'] ?>">
                                        <?php if ($website['pages']): ?>
                                            This deletes all existing Builder pages on <strong><?= e($website['name']) ?></strong> (currently <?= count($website['pages']) ?>) and replaces the site theme.
                                        <?php else: ?>
                                            This sets the theme for <strong><?= e($website['name']) ?></strong>. There are no saved pages to replace.
                                        <?php endif; ?>
                                        You’ll get <?= count($templatePageOptions) ?> new <?= count($templatePageOptions) === 1 ? 'draft' : 'drafts' ?>. Review them before publishing.
                                    </p>
                                    <label>
                                        <input type="checkbox" name="confirm_replace" value="1" required aria-describedby="starter-effect-<?= (int) $starter['id'] ?>">
                                        <?= $website['pages'] ? 'Replace all pages and the theme with' : 'Create the draft pages and use the theme from' ?> <?= e($starter['name']) ?>
                                    </label>
                                    <button class="btn <?= $website['pages'] ? 'btn-outline-danger' : 'btn-primary' ?>" type="submit">Apply Site Template</button>
                                </form>
                            </details>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
        <p class="starter-link-note">Adding one page leaves other pages from that design out. Before publishing, add any pages the sample links lead to, or edit those links.</p>
        <?php if ($pageChooser): ?>
            <a class="starter-return" href="#builder-page-identity">Continue to page setup ↓</a>
        <?php else: ?>
            <a class="starter-return" href="#builder-pages">Back to pages ↑</a>
        <?php endif; ?>
    </div>
</details>
