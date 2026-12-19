<?php /** @var \App\Services\BuilderLaunchSelection $builderSelection */ ?>
<details class="health-drafts">
    <summary class="health-manual-summary">
        Compare saved pages
        <?php if ($selectionRecord['draft_differences'] !== ''): ?>
            <span><?= e($selectionRecord['draft_differences']) ?></span>
        <?php endif; ?>
    </summary>
    <p id="site-health-drafts" tabindex="-1">Page revisions are listed under their current draft titles. Review site design and redirects separately.</p>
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
            <li>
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
</details>
