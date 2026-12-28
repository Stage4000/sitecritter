<?php /** @var \App\Services\BuilderLaunchSelection $builderSelection */ ?>
<details class="health-drafts">
    <summary class="health-manual-summary">
        Compare saved pages
        <?php if ($selectionRecord['draft_differences'] !== ''): ?>
            <span><?= e($selectionRecord['draft_differences']) ?></span>
        <?php endif; ?>
    </summary>
    <p id="site-health-drafts" tabindex="-1">Page revisions are listed under their current draft titles. Review site design and redirects separately.</p>
    <?php if (count($builderSelection->pages) > 4):
        $draftGroups = [
            'all' => ['All pages', count($builderSelection->pages)],
            'changed' => ['Different draft', $builderSelection->changed],
            'outside' => ['Outside selection', count($builderSelection->pages) - $builderSelection->selected],
            'same' => ['Same revision', $builderSelection->selected - $builderSelection->changed],
        ];
    ?>
        <div class="health-page-filters" hidden>
            <fieldset>
                <legend class="visually-hidden">Compare with the selected release</legend>
                <?php foreach ($draftGroups as $groupKey => [$groupLabel, $groupCount]): ?>
                    <?php if ($groupCount > 0): ?>
                        <label>
                            <input type="radio" name="saved-page-state" value="<?= e($groupKey) ?>"
                                autocomplete="off"<?= $groupKey === 'all' ? ' checked' : '' ?>>
                            <?= e($groupLabel) ?> <span><?= $groupCount ?></span>
                        </label>
                    <?php endif; ?>
                <?php endforeach; ?>
            </fieldset>
            <label class="health-page-search">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                     stroke-linecap="round" stroke-width="2" aria-hidden="true"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
                <span class="visually-hidden">Find a draft by title</span>
                <input type="search" autocomplete="off" spellcheck="false" maxlength="180" placeholder="Find a draft by title">
            </label>
            <button type="button" disabled>Reset<span class="visually-hidden"> filters</span></button>
            <p role="status" aria-atomic="true"></p>
        </div>
    <?php endif; ?>
    <ul class="list-unstyled mb-0">
        <?php foreach ($builderSelection->pages as $draftPage):
            $draftTitle = trim($draftPage['title']) === '' ? 'Untitled page' : $draftPage['title'];
            $draftUrl = '/services/' . (int) $service['id'] . '/builder/pages/' . $draftPage['id'];
            $draftState = match ($draftPage['state']) {
                'same' => 'Same revision',
                'changed' => 'Different draft',
                'outside' => 'Outside selection',
            };
        ?>
            <li data-draft-state="<?= e($draftPage['state']) ?>">
                <div class="health-page-label">
                    <strong><bdi><?= e($draftTitle) ?></bdi></strong>
                    <span<?= $draftPage['state'] === 'same' ? '' : ' class="health-selection-diff"' ?>><?= e($draftState) ?></span>
                </div>
                <div class="health-page-actions">
                    <a class="health-next" href="<?= e($draftUrl) ?>/preview?reviewed_revision=<?= $draftPage['revision'] ?>"
                       target="_blank" rel="noopener noreferrer">Preview draft<span class="visually-hidden"> for <?= e($draftTitle) ?> (new tab)</span>
                        <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2" stroke-linejoin="round" stroke-linecap="round"><path d="M14 4h6v6m0-6L9 15M9 5H4v15h15v-5"/></svg>
                    </a>
                    <a class="health-next" href="<?= e($draftUrl) ?>#design">Edit draft<span class="visually-hidden"> for <?= e($draftTitle) ?></span></a>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php if (count($builderSelection->pages) > 4): ?>
        <a class="health-next" href="#site-health-drafts">Back to page comparison</a>
        <script data-health-pages>
        (() => {
            const panel = document.currentScript.closest('.health-drafts');
            const filters = panel.querySelector('.health-page-filters');
            const search = filters.querySelector('input[type="search"]');
            const reset = filters.querySelector('button');
            const status = filters.querySelector('[role="status"]');
            const fold = text => text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
            const pages = Array.from(panel.querySelectorAll('[data-draft-state]'), row => ({
                row, title: fold(row.querySelector('bdi').textContent)
            }));
            const guidance = {
                all: '',
                changed: 'Saved edits differ from the selected release.',
                outside: 'The selected release excludes these drafts.',
                same: 'Saved revisions match the selected release.'
            };

            function filter() {
                const state = filters.querySelector('input:checked').value;
                const words = fold(search.value.trim()).split(/\s+/);
                let count = 0;
                for (const { row, title } of pages) {
                    row.hidden = (state !== 'all' && state !== row.dataset.draftState)
                        || !words.every(word => title.includes(word));
                    if (!row.hidden) count++;
                }
                reset.disabled = state === 'all' && !search.value;
                status.textContent = count
                    ? (count + ' of ' + pages.length + ' pages. ' + guidance[state]).trim()
                    : 'No matching pages. Try another title or reset filters.';
            }

            filters.querySelector('fieldset').addEventListener('change', filter);
            search.addEventListener('input', filter);
            reset.addEventListener('click', () => {
                filters.querySelector('[value="all"]').checked = true;
                search.value = '';
                search.focus();
                filter();
            });
            filter();
            filters.hidden = false;
        })();
        </script>
    <?php endif; ?>
</details>
