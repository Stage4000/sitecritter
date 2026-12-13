<?php
// Whole-site replacement belongs exclusively on the Builder overview.
$pageChooser = ($mode ?? null) === 'create';
$replacementVersion = $pageChooser ? null : \App\Services\BuilderReplacementReview::version($website);
?>
<link rel="stylesheet" href="/assets/builder-starters.css?v=page-chooser-1">
<script src="/assets/builder-starters.js" defer></script>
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
        <?php if ($pageChooser): ?>
            <p>Preview a design in another tab or load one editable page here. Loading a page starts a new draft. Save any changes you want to keep first.</p>
        <?php else: ?>
            <p>Choose a page to open it in the editor. Your other pages stay in place. Nothing is saved until you save a draft.</p>
            <p>Adding one page leaves other pages from that design out. Before publishing, add any pages the sample links lead to, or edit those links.</p>
        <?php endif; ?>
        <div class="starter-search" hidden>
            <label for="starter-search">Find a design or page</label>
            <div class="starter-inputs">
                <input class="form-control" type="search" id="starter-search" placeholder="Try “menu” or “fitness”" maxlength="120" autocomplete="off" aria-controls="starter-results">
                <button type="button" class="btn btn-outline-secondary" data-clear-starters>Clear search</button>
            </div>
            <p role="status" data-starter-status></p>
        </div>
        <div class="starter-results" id="starter-results">
            <?php foreach ($website['available_templates'] as $starter): ?>
                <?php $templatePageOptions = array_values((array) ($starter['page_options'] ?? [])); ?>
                <article class="starter-design" aria-labelledby="starter-title-<?= (int) $starter['id'] ?>">
                    <?php require __DIR__ . '/builder-starter-art.php'; ?>
                    <div class="starter-copy">
                        <div class="starter-intro">
                            <p class="starter-category" data-starter-key><?= e($starter['category']) ?></p>
                            <h3 id="starter-title-<?= (int) $starter['id'] ?>" data-starter-key><?= e($starter['name']) ?></h3>
                            <p class="starter-description" data-starter-key><?= e($starter['description']) ?></p>
                        </div>
                        <?php if ($templatePageOptions === []): ?>
                            <p>There are no pages in this design yet.</p>
                        <?php else: ?>
                            <div class="starter-choices">
                                <a class="starter-sample" href="/templates/<?= (int) $starter['id'] ?>/preview" target="_blank" rel="noopener noreferrer"
                                   aria-label="Preview <?= e($starter['name']) ?> with sample content (opens in a new tab)">Preview with sample content <span aria-hidden="true">↗</span></a>
                                <h4>Start with one page</h4>
                                <div class="starter-pages">
                                    <?php foreach ($templatePageOptions as $option): ?>
                                        <a class="btn btn-outline-primary" data-starter-key href="/services/<?= (int) $service['id'] ?>/builder/pages/create?template_page_id=<?= (int) $option['page_id'] ?>"
                                           aria-label="<?= e($option['page_title']) ?> — start a new page from <?= e($starter['name']) ?> (<?= e($option['page_slug']) ?>)"><?= e($option['page_title']) ?></a>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php if (!$pageChooser): ?>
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
                                        Replace all pages and the theme with <?= e($starter['name']) ?>
                                    </label>
                                    <button class="btn btn-outline-danger" type="submit">Apply Site Template</button>
                                </form>
                            </details>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
        <?php if ($pageChooser): ?>
            <a class="starter-return" href="#builder-page-identity">Continue to page setup ↓</a>
        <?php else: ?>
            <a class="starter-return" href="#builder-pages">Back to pages ↑</a>
        <?php endif; ?>
    </div>
</details>
