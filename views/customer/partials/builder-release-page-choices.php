<?php
// Keep one native checkbox per page, including rows hidden by the local filter.
$choiceOutlines = \App\View\BuilderReleaseChoices::outlines($website['pages'] ?? null);
?>
<section id="release-page-choices" class="release-choices" tabindex="-1" aria-labelledby="choice-title">
    <h3 id="choice-title">
        <svg aria-hidden="true" width="34" height="34" viewBox="0 0 36 36" fill="none">
            <rect width="36" height="36" rx="10" fill="currentColor" opacity=".1"/>
            <path d="M13 8h9l5 5v11H13zM22 8v5h5M9 13v15h13M17 17h6M17 20h4"
                  stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round"/>
        </svg>
        Choose pages
    </h3>
    <p>Leave unfinished pages out of the next release. Their drafts stay in Builder.
        A page hidden from the menu can still open by direct link.</p>
    <?php require __DIR__ . '/builder-release-page-check.php'; ?>
    <div class="choice-tools" hidden>
        <label>Search page choices
            <input type="search" class="form-control" placeholder="Title or address" autocomplete="off" aria-controls="choice-pages">
        </label>
        <label>Filter choices
            <select class="form-select" aria-controls="choice-pages">
                <option value="all">All pages</option>
                <option value="out">Left out</option>
                <option value="in">Remaining</option>
                <option value="hidden">Hidden from menu</option>
                <option value="changes">Unsaved changes</option>
            </select>
        </label>
        <button type="button" class="btn btn-outline-secondary" data-choice-clear>Clear filters</button>
    </div>
    <?php if (count($savedPages) > 6 && !$stale): ?>
        <a class="choice-jump" href="#release-check-choices">Skip to check page choices <span aria-hidden="true">↓</span></a>
    <?php endif; ?>
    <fieldset id="choice-pages"<?= $stale ? ' disabled' : '' ?>>
        <legend>Check the pages to leave out</legend>
        <p class="choice-count" data-choice-count aria-live="polite" aria-atomic="true" hidden></p>
        <p data-choice-empty hidden>No pages match these filters.</p>
        <ul class="choice-list" role="list">
            <?php foreach ($savedPages as $choicePage):
                $choiceId = $choicePage['id'];
                $choiceOutline = $choiceOutlines[$choiceId] ?? null;
                $choiceHidden = $choicePage['slug'] !== '/' && $choiceOutline?->unlisted;
                $choiceSaved = in_array($choiceId, $savedOmitted, true);
                $choiceOut = in_array($choiceId, $omitted, true);
                // A homepage switch can leave a previously excluded page at /. Let owners restore it.
                $requiredHome = $choicePage['slug'] === '/' && !$choiceSaved && !$choiceOut;
                $choicePrior = $selected_error === null ? ($selected_page_bindings[$choiceId]['path'] ?? null) : null;
                ?>
                <li data-saved="<?= (int) $choiceSaved ?>"<?= $choiceHidden ? ' data-unlisted' : '' ?>>
                    <label>
                        <input type="checkbox" name="omitted[]" value="<?= $choiceId ?>" id="release-choice-page-<?= $choiceId ?>"
                            aria-label="Leave out <?= self::escape($choicePage['title']) ?> (<?= self::escape($choicePage['slug']) ?>)"
                            aria-describedby="choice-note-<?= $choiceId ?>"<?= $choiceOut ? ' checked' : '' ?><?= $requiredHome ? ' disabled' : '' ?>>
                        <span class="choice-copy">
                            <strong><?= self::escape($choicePage['title']) ?></strong>
                            <code><?= self::escape($choicePage['slug']) ?></code>
                            <span id="choice-note-<?= $choiceId ?>" class="choice-note">
                                <?php if ($choicePage['slug'] === '/'): ?>
                                    <span>Homepage required<?= $choiceOut ? ' · Clear this checkbox to include it' : '' ?></span>
                                <?php endif; ?>
                                <?php if ($choiceHidden): ?><span>Hidden from menu</span><?php endif; ?>
                                <?php if ($choiceOutline?->members): ?><span>Members only</span>
                                <?php elseif (!$choiceOutline?->readable): ?><span>Check saved content</span><?php endif; ?>
                                <?php if ($choicePrior !== null): ?>
                                    <span>Selected release<?= $choicePrior !== $choicePage['slug'] ? ' · ' . self::escape($choicePrior) : '' ?></span>
                                <?php endif; ?>
                            </span>
                        </span>
                        <span class="choice-state">
                            <span class="choice-keep">Included</span>
                            <span class="choice-leave">Left out</span>
                            <small>Unsaved</small>
                        </span>
                    </label>
                </li>
            <?php endforeach; ?>
        </ul>
    </fieldset>
    <?php if (!$stale): ?>
        <div class="choice-actions">
            <button id="release-check-choices" class="btn btn-outline-primary" type="submit" name="action" value="check_pages" formnovalidate
                    formaction="/services/<?= $serviceId ?>/builder/releases#release-page-review">Check page choices</button>
            <button class="btn btn-outline-secondary" type="button" data-choice-reset hidden>Undo page choices</button>
        </div>
        <p>Check links without saving. To keep an old address working, add a <a href="#redirect-rules">redirect</a>.
            <strong>Save redirect draft</strong> keeps both page choices and redirects. The current release stays unchanged.</p>
    <?php endif; ?>
</section>
