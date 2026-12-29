<?php
use App\View\BuilderSiteExamples;

$starterPages = $listingOwner && ($website['publish_status'] ?? '') === 'draft' && empty($website['published_at'])
    ? BuilderSiteExamples::hints($website) : [];
if ($starterPages === []) {
    return;
}
?>
<link rel="stylesheet" href="/assets/builder-site-examples.css?v=1">
<details class="site-examples" open>
    <summary>
        <span class="examples-mark" aria-hidden="true">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round">
                <path d="M15 5l4 4m-5-3 3-3a2.8 2.8 0 0 1 4 4L9 19l-6 2 2-6 9-9Z"/>
                <path d="M3 6h6M6 3v6m10 9h5m-2.5-2.5v5"/>
            </svg>
        </span>
        <span>Make it yours <small><?= count($starterPages) ?> <?= count($starterPages) === 1 ? 'page has' : 'pages have' ?> example text</small></span>
        <svg class="examples-toggle" aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m6 9 6 6 6-6"/></svg>
    </summary>
    <div>
        <p>Review the sample wording before publishing. Keep what fits and change the rest.</p>
        <ul role="list" aria-label="Pages with starter text">
            <?php foreach ($starterPages as $starterId => $starterHint):
                $starterPath = '/services/' . (int) $service['id'] . '/builder/pages/' . $starterId; ?>
                <li>
                    <svg class="examples-page" width="46" height="38" viewBox="0 0 46 38" fill="none" stroke="currentColor"
                         stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="1" y="1" width="44" height="36" rx="4"/>
                        <path d="M1 8h44M6 4.5h1m3 0h1M34 4.5h6"/>
                        <?php if (in_array('form confirmation', $starterHint['topics'], true) || in_array('form instructions', $starterHint['topics'], true)): ?>
                            <path d="M7 15h10M7 19h8M7 23h7M21 14h18v4H21zm0 8h18v4H21zM21 31h8"/>
                        <?php elseif (in_array('steps', $starterHint['topics'], true)): ?>
                            <path d="M6 14h17M6 19h9v7H6zm12.5 0h9v7h-9zM31 19h9v7h-9zM6 30h6m6.5 0h6m6.5 0h6"/>
                        <?php else: ?>
                            <path d="M6 16h11M6 20h9M6 27h6M21 14h19v17H21zM21 29l8-8 5 4 6-6"/>
                        <?php endif; ?>
                    </svg>
                    <h2><bdi><?= e($starterHint['title']) ?></bdi></h2>
                    <p><?= $starterHint['topics'] !== [] ? e(ucfirst(implode(', ', $starterHint['topics']))) : 'Search listing' ?></p>
                    <div>
                        <?php if ($starterHint['topics'] !== []): ?>
                            <a class="examples-edit" href="<?= e($starterPath) ?>#design-<?= $starterHint['block'] ?>-samples-<?= $starterHint['revision'] ?>">
                                Personalize<span class="visually-hidden"> on <?= e($starterHint['title']) ?></span>
                            </a>
                        <?php endif; ?>
                        <?php if ($starterHint['search'] !== null): ?>
                            <a href="<?= e($starterPath) ?>#builder-page-seo-<?= e($starterHint['search']) ?>">
                                Search listing<span class="visually-hidden"> for <?= e($starterHint['title']) ?></span>
                            </a>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
</details>
