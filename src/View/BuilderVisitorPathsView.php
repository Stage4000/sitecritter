<?php

declare(strict_types=1);

namespace App\View;

use App\Services\BuilderVisitorPaths;
use App\Support\HtmlText;

final class BuilderVisitorPathsView
{
    /**
     * @param array<int,int> $revisions
     * @param array<int,array{path:string,revision:int}>|null $release
     */
    public static function render(mixed $paths, int $service, array $revisions, ?array $release = null): string
    {
        if (!$paths instanceof BuilderVisitorPaths || !$paths->matches($service, $revisions, $release)) {
            return '';
        }
        $pages = $paths->pages;
        unset($pages['/']);
        $missing = array_filter($pages, static fn (array $page): bool => $page['distance'] === null);
        $linked = array_diff_key($pages, $missing);
        uasort($linked, static fn (array $a, array $b): int => $a['distance'] <=> $b['distance']);
        $total = count($pages);
        $found = count($linked);
        $unlinked = count($missing);
        ob_start();
        try {
            ?>
<link rel="stylesheet" href="/assets/builder-visitor-paths.css?v=1">
<section class="visitor-paths" aria-labelledby="visitor-paths-title">
    <header>
        <svg viewBox="0 0 32 32" width="32" height="32" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true">
            <path d="M10 8 16 3l6 5v6H10zM16 14v5M6 23v-4h20v4"/>
            <rect x="2" y="23" width="8" height="6" rx="1.5"/><rect x="22" y="23" width="8" height="6" rx="1.5"/>
        </svg>
        <div>
            <h3 id="visitor-paths-title">From the homepage</h3>
            <p>Visitors can follow links to <?= $found ?> of <?= $total ?> other <?= $total === 1 ? 'page' : 'pages' ?> in this check.</p>
        </div>
    </header>
    <?php if ($missing !== []): ?>
        <details class="visitor-paths-missing">
            <summary><?= $unlinked ?> <?= $unlinked === 1 ? 'page' : 'pages' ?> without a path</summary>
            <p>Keep a campaign or thank-you page separate if you like. Hiding a page from the menu doesn’t make it private.</p>
            <p>To help visitors find it, link from a page they can reach or clear “Hide this page from the site menu”. Save the page and check again.</p>
            <ul role="list">
                <?php foreach ($missing as $path => $page): ?>
                    <li>
                        <div><strong><?= HtmlText::escape($page['title']) ?></strong><bdi dir="ltr"><?= HtmlText::escape($path) ?></bdi></div>
                        <a href="/services/<?= $service ?>/builder/pages/<?= $page['id'] ?>#builder-page-hide-navigation"
                           target="_blank" rel="noopener noreferrer">Menu setting<span class="visually-hidden"> for <?= HtmlText::escape($path) ?> (new tab)</span>
                            <svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M3 13 13 3M4 3h9v9"/></svg>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </details>
    <?php endif; ?>
    <?php if ($linked !== []): ?>
        <details>
            <summary>Explore <?= $found ?> <?= $found === 1 ? 'path' : 'paths' ?></summary>
            <p>Each page shows the previous stop on a shortest path. Links include the menu, page content, footer and redirects in this check.</p>
            <ol role="list">
                <?php foreach ($linked as $path => $page): ?>
                    <li>
                        <div><strong><?= HtmlText::escape($page['title']) ?></strong><bdi dir="ltr"><?= HtmlText::escape($path) ?></bdi></div>
                        <div class="visitor-paths-steps">
                            <strong><?= $page['distance'] ?> <?= $page['distance'] === 1 ? 'link' : 'links' ?></strong>
                            <span>From <?php if ($page['from'] === '/'): ?>homepage<?php else: ?><bdi dir="ltr"><?= HtmlText::escape($page['from']) ?></bdi><?php endif; ?></span>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
        </details>
    <?php endif; ?>
</section>
            <?php
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }
}
