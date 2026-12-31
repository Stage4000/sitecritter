<?php

use App\View\BuilderWordingHighlight;

$comparison = $library['comparison'];
$backLabel = 'Back to saved pages';
$back = $directoryUrl($directory['position'], focusResults: false);
if ($comparison !== null) {
    $record = $comparison['page'];
    $back .= '#saved-page-' . $record['id'];
    $builder = '/services/' . $record['service'] . '/builder';
    $editor = $builder . '/pages/' . $record['id'];
    if ($library['origin'] === 'release') {
        $back = $builder . '/releases#release-page-' . $record['id'];
        $backLabel = 'Back to publish review';
    }
    $changes = $comparison['changes'];
    $count = count($changes);
    // Keep short reviews together. A full page rewrite can include thousands
    // of text fields, so only render one section at a time in long reviews.
    $paged = $count > 5 || ($count > 1 && array_sum(array_map('count', array_column($changes, 'fields'))) > 24);
    if ($paged) {
        $current = min($library['part'], $count);
        $pins = $directory['position'] + [
            'compare' => $record['id'], 'saved' => $record['revision'], 'published' => $record['published'],
            'from' => $library['origin'] === 'library' ? null : $library['origin'],
        ];
        $partUrl = static fn (int $part): string => $directoryUrl($pins + ['part' => $part], false) . '#wording-parts';
    }
}
if ($library['origin'] === 'dashboard') {
    $back = '/dashboard#dashboard-recent-heading';
    $backLabel = 'Back to dashboard';
}
?>
<div class="container site-workspace site-directory wording-review py-3">
    <link rel="stylesheet" href="/assets/website-directory.css?v=wording-1">
    <a class="directory-back" href="<?= e($back) ?>">
        <svg width="18" height="18" viewBox="0 0 20 20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 10H3m6 6-6-6 6-6"/></svg>
        <?= e($backLabel) ?>
    </a>
    <?php if ($comparison === null): ?>
        <div class="directory-empty">
            <h1>Comparison unavailable</h1>
            <p>The page may have changed or use restricted content. Refresh saved pages to check the latest version.</p>
            <a class="btn btn-primary" href="<?= e($directoryUrl(focusResults: false)) ?>">Refresh results</a>
        </div>
    <?php else: ?>
        <header>
            <div>
                <p><bdi><?= e($record['site']) ?></bdi> #<?= $record['service'] ?> · <bdi><?= e($record['title']) ?></bdi></p>
                <h1>Compare wording</h1>
            </div>
            <a class="btn btn-outline-secondary" href="<?= e($editor) ?>#builder-revision-history">Revision history</a>
        </header>
        <nav class="wording-versions" aria-label="Private previews">
            <?php foreach (['published' => 'Published', 'saved' => 'Saved'] as $side => $label):
                $preview = $side === 'published'
                    ? 'history_revision=' . $record['published']
                    : 'embedded=1&reviewed_revision=' . $record['revision'] . '&preview_from=pages';
            ?>
                <a href="<?= e($editor . '/preview?' . $preview) ?>" rel="noopener noreferrer" target="_blank">
                    <span><span class="visually-hidden">Preview </span><?= $label ?> · Revision <?= $comparison[$side . '_number'] ?><span class="visually-hidden"> · Opens in new tab</span></span>
                    <svg width="18" height="18" viewBox="0 0 20 20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M4 16 16 4M5 4h11v11"/></svg>
                </a>
            <?php endforeach; ?>
        </nav>
        <p class="wording-note">Both previews use current site settings. Neither changes the website.</p>
        <div class="wording-scope">
            <strong><?= $count === 0 ? 'No wording changes found' : $count . ($count === 1 ? ' section change' : ' section changes') ?></strong>
            <p>Hidden blocks and disabled forms are skipped. Check images and layout in the previews, then check the whole site in Publish review.</p>
        </div>
        <?php if ($paged): ?>
            <nav class="wording-parts" id="wording-parts" aria-label="Sections to review" tabindex="-1">
                <details>
                    <summary>Jump to a section · <?= $current ?> of <?= $count ?></summary>
                    <ol>
                        <?php foreach ($changes as $index => $item): ?>
                            <li>
                                <a href="<?= e($partUrl($index + 1)) ?>"<?= $current === $index + 1 ? ' aria-current="page"' : '' ?>>
                                    <bdi><?= e($item['heading'] !== '' ? $item['heading'] : ucfirst($item['kind'])) ?></bdi>
                                    <span><?= $item['saved'] === null ? 'Published only' : 'Section ' . $item['saved'] ?></span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </details>
            </nav>
        <?php endif; ?>
        <?php foreach ($changes as $index => $change):
            if ($paged && $index + 1 !== $current) continue;
            $savedPosition = $change['saved'];
            $publishedPosition = $change['published'];
            $position = match (true) {
                $savedPosition === null => 'Published section ' . $publishedPosition . ' only',
                $publishedPosition === null => 'Saved section ' . $savedPosition . ' only',
                $savedPosition === $publishedPosition => 'Section ' . $savedPosition,
                default => 'Saved section ' . $savedPosition . ' · Published section ' . $publishedPosition,
            };
            $kind = match ($change['kind']) {
                'cta' => 'Call to action', 'faq' => 'FAQ', 'content' => 'Text', 'form' => 'Contact form',
                default => ucfirst($change['kind']),
            };
        ?>
            <article class="wording-section" aria-labelledby="wording-heading-<?= $index ?>">
                <div class="wording-title">
                    <h2 id="wording-heading-<?= $index ?>">
                        <span><?= e($kind . ' · ' . $position) ?></span>
                        <?php if ($change['heading'] !== ''): ?><bdi><?= e($change['heading']) ?></bdi><?php endif; ?>
                    </h2>
                    <?php if ($savedPosition !== null): ?>
                        <a href="<?= e($editor) ?>#design-<?= $savedPosition ?>-review-<?= $record['revision'] ?>">Edit section<span class="visually-hidden"> <?= $savedPosition ?> · <?= e($kind) ?></span></a>
                    <?php endif; ?>
                </div>
                <?php foreach ($change['fields'] as $field): ?>
                    <div class="wording-field">
                        <div class="wording-label">
                            <h3><?= e($field['label']) ?></h3>
                            <?php $range = BuilderWordingHighlight::selection($field['saved'], $field['published']); ?>
                            <?php if ($savedPosition !== null && $range !== null): ?>
                                <a href="<?= e($editor . '#design-' . $savedPosition . '-find-' . $record['revision'] . '-' . $field['path'] . '-' . $range) ?>">
                                    Edit text<span class="visually-hidden"> · <?= e($field['label']) ?> · Section <?= $savedPosition ?></span>
                                </a>
                            <?php endif; ?>
                        </div>
                        <dl>
                            <?php foreach (['published' => 'Published', 'saved' => 'Saved'] as $side => $label): ?>
                                <div>
                                    <dt><?= $label ?></dt>
                                    <dd><?php if ($field[$side] === null): ?><em>No text</em><?php else: ?><bdi dir="auto"><?= BuilderWordingHighlight::render($field[$side], $field[$side === 'saved' ? 'published' : 'saved']) ?></bdi><?php endif; ?></dd>
                                </div>
                            <?php endforeach; ?>
                        </dl>
                    </div>
                <?php endforeach; ?>
            </article>
        <?php endforeach; ?>
        <?php if ($paged): ?>
            <nav class="wording-step" aria-label="Review navigation">
                <?php if ($current > 1): ?><a href="<?= e($partUrl($current - 1)) ?>">Previous change</a><?php endif; ?>
                <?php if ($current < $count): ?><a href="<?= e($partUrl($current + 1)) ?>">Next change</a><?php endif; ?>
            </nav>
        <?php endif; ?>
        <nav class="wording-next" aria-label="Continue reviewing">
            <a class="btn btn-outline-secondary" href="<?= e($editor) ?>#design">Edit page</a>
            <a class="btn btn-primary" href="<?= e($builder) ?>/releases">Publish review</a>
        </nav>
    <?php endif; ?>
</div>
