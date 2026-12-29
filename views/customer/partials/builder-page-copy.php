<?php
$copyStructured = is_array($block_stack ?? null);
$copyBlocks = $copyStructured ? $block_stack : [];
$draftBlockCount = count(array_filter($copyBlocks, static fn (array $block): bool => !empty($block['draft_only'])));
$copyHasForm = $copyStructured ? in_array('form', array_column($copyBlocks, 'type'), true) : !empty($editor['form_enabled']);
?>
<section id="builder-copy" data-builder-copy-guide tabindex="-1" aria-labelledby="builder-copy-heading">
    <div class="copy-intro">
        <svg class="copy-art" viewBox="0 0 100 88" width="86" height="76" aria-hidden="true" fill="none"
             stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="51" cy="43" r="39" fill="currentColor" fill-opacity=".09" stroke="none"/>
            <g transform="rotate(-12 35 37)">
                <rect x="10" y="11" width="51" height="56" rx="6" fill="var(--bs-body-bg)"/>
                <path d="M10 23h51M17 17h1m5 0h1M18 33h23M18 41h14M18 49h16"/>
            </g>
            <g transform="rotate(7 64 49)">
                <rect x="38" y="21" width="51" height="56" rx="6" fill="var(--bs-body-bg)"/>
                <rect x="44" y="27" width="39" height="23" rx="3" fill="currentColor" fill-opacity=".13" stroke="none"/>
                <path d="M46 46l10-10 7 7 5-4 9 8M46 57h23M46 64h13"/>
                <circle cx="72" cy="34" r="2.5" fill="currentColor" stroke="none"/>
            </g>
            <path d="M78 5v10m-5-5h10M14 73v8m-4-4h8"/>
        </svg>
        <div>
            <p class="copy-kicker">Unsaved copy</p>
            <h2 id="builder-copy-heading">Start from <bdi><?= e((string) $copied_page_title) ?></bdi></h2>
            <p>Give this page a new name and address. Your original and the live site stay as they are.</p>
        </div>
        <a href="#builder-page-title" class="btn btn-primary">Rename page</a>
    </div>
    <details>
        <summary>
            Review copy<?php if ($copyStructured): ?> · <?= count($copyBlocks) ?> <?= count($copyBlocks) === 1 ? 'block' : 'blocks' ?><?= $draftBlockCount ? ' · ' . $draftBlockCount . ' draft only' : '' ?><?php endif; ?>
        </summary>
        <ul>
            <li><a href="#builder-page-hide-navigation">Original menu setting</a> · <?= ($page['hide_from_navigation'] ?? '') === '1' ? 'Hidden from the menu' : 'Shown in the menu' ?>.
                Anyone with the address can visit after publication.</li>
            <li><a href="#builder-page-seo-title">Original search setting</a> · <?= ($page['exclude_from_search'] ?? '') === '1' ? 'Asks search engines to skip this page.' : 'Search engines can list this page.' ?>
                Check the new listing and link preview. Review which pages to publish separately.</li>
            <li><a href="<?= $copyStructured ? '#builder-stack-fallback' : '#section-hero' ?>" data-copy-content>Page content</a> ·
                Check links and images.<?php if ($copyHasForm): ?> Review the form and its confirmation message.<?php endif; ?>
                <?php if ($draftBlockCount): ?>Draft-only blocks stay out of the published page.<?php endif; ?></li>
        </ul>
    </details>
</section>
