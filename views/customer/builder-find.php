<?php
use App\View\BuilderPageOutline;
use App\View\BuilderPageVersion;

[$builderPath, $identity, $notice, $result, $responseStatus] = $scope('builderPath', 'identity', 'notice', 'result', 'responseStatus');
[$phrase, $sensitive, $whole, $continued, $prices] = $scope('phrase', 'sensitive', 'whole', 'continued', 'prices');
?>
<link rel="stylesheet" href="/assets/builder-find.css?v=saved-prices-2">
<div class="container py-4 site-workspace builder-words">
    <a class="builder-words-back" href="<?= e($builderPath ?? '/websites') ?>">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 12H4m7-7-7 7 7 7"/></svg>
        <?= $builderPath ? 'Website Builder' : 'My websites' ?>
    </a>
    <header<?= $prices ? ' class="builder-price-head"' : '' ?>>
        <?php if (isset($result)): ?>
            <p class="builder-words-site"><bdi><?= e($result['site']) ?></bdi></p>
        <?php endif; ?>
        <h1><?= $prices ? 'Review prices' : 'Find website text' ?></h1>
        <?php if (isset($notice)): ?>
            <p role="alert"><?= e($notice) ?></p>
            <?php if ($builderPath): ?>
                <a href="<?= e($builderPath) ?>#builder-word-query" class="btn btn-primary">Back to search</a>
            <?php elseif ($responseStatus === 403): ?>
                <a href="/login" class="btn btn-outline-secondary">Sign in</a>
            <?php endif; ?>
        <?php elseif ($prices): ?>
            <p class="builder-words-help">Saved pricing cards, excluding members-only pages and draft-only blocks. Editing this text won’t change store prices or billing.</p>
            <form method="post" action="<?= e($builderPath) ?>/find" class="builder-price-tools">
                <?= csrf_input() ?>
                <input type="hidden" name="identity" value="<?= e($identity) ?>">
                <button class="btn btn-outline-secondary" type="submit" name="review" value="prices">
                    <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M20 10a8 8 0 1 0-1 7M20 4v6h-6"/>
                    </svg>
                    Refresh prices
                </button>
                <a href="<?= e($builderPath) ?>#builder-word-query">Find other text</a>
            </form>
        <?php else: ?>
            <?php
            $searchBase = $builderPath;
            $searchIdentity = $identity;
            require __DIR__ . '/partials/builder-find-form.php';
            ?>
            <p id="builder-word-help">Search saved page blocks, business details and default search listings. Members-only pages, draft-only blocks, image descriptions and unsaved edits stay out.</p>
        <?php endif; ?>
    </header>
    <?php if (isset($result)): ?>
    <?php
    $settingCount = count($result['settings']);
    $pageCount = count($result['pages']);
    $fieldCount = array_sum(array_map('count', array_column($result['pages'], 'hits')));
    $more = $result['next'] !== '';
    $incomplete = 0;
    $firstIncomplete = null;
    if ($prices) {
        foreach ($result['pages'] as $group) {
            foreach ($group['hits'] as $index => $row) {
                if ($row['card']['name'] === '' || $row['card']['price'] === '') {
                    ++$incomplete;
                    $firstIncomplete ??= [(int) $group['id'], $index];
                }
            }
        }
    }
    $findOptions = '-page-' . (int) $sensitive . (int) $whole;
    ?>
    <section aria-labelledby="builder-words-heading">
        <div class="builder-words-summary">
            <h2 id="builder-words-heading" tabindex="-1">
                <?php if ($prices && !$pageCount): ?>
                    <?= $continued || $more || $result['skipped'] ? 'No pricing cards in these pages' : 'No saved pricing cards' ?>
                <?php elseif ($prices): ?>
                    <?= $fieldCount ?> <?= $fieldCount === 1 ? 'card' : 'cards' ?> on <?= $pageCount ?> <?= $pageCount === 1 ? 'page' : 'pages' ?>
                <?php elseif ($settingCount): ?>
                    <?= $settingCount ?> site <?= $settingCount === 1 ? 'setting' : 'settings' ?>
                    <?php if ($pageCount): ?>
                        and <?= $fieldCount ?> page <?= $fieldCount === 1 ? 'field' : 'fields' ?>
                    <?php endif; ?>
                <?php elseif (!$pageCount): ?>
                    <?= $more || $continued || $result['skipped'] ? 'No matches in these pages' : 'No matching text' ?>
                <?php else: ?>
                    <?= (int) $fieldCount ?> <?= $fieldCount === 1 ? 'field' : 'fields' ?> on <?= $pageCount ?> <?= $pageCount === 1 ? 'page' : 'pages' ?>
                <?php endif; ?>
            </h2>
            <p><?= (int) $result['checked'] ?> <?= $result['checked'] === 1 ? 'page' : 'pages' ?> searched<?= $continued || $more ? ' in this group' : '' ?></p>
        </div>
        <?php if ($result['skipped']): ?>
            <p class="builder-words-skipped"><?= (int) $result['skipped'] ?> <?= $result['skipped'] === 1 ? 'page was' : 'pages were' ?> skipped because of restricted access or an unreadable draft. <a href="<?= e($builderPath) ?>#builder-pages-heading">Review pages</a></p>
        <?php endif; ?>
        <?php if ($prices && $pageCount): ?>
            <?php if ($incomplete): ?>
                <a class="builder-price-jump" href="#first-incomplete-price">
                    <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                        <circle cx="12" cy="12" r="9"/><path d="M12 7v6m0 4v-.3"/>
                    </svg>
                    <?= $incomplete ?> incomplete <?= $incomplete === 1 ? 'card' : 'cards' ?><?= $more || $continued ? ' in this group' : '' ?> · Go to first
                </a>
            <?php endif; ?>
            <p class="builder-words-help">Open a card in a new tab. Save the draft, then refresh prices here. Publish when you’re ready.</p>
        <?php elseif ($pageCount): ?>
            <p class="builder-words-help">Open a field to edit its first match. <span data-find-on-page hidden>To review all occurrences, use Find &amp; replace on that page. </span> Editors open in a new tab.</p>
        <?php endif; ?>
        <?php if ($settingCount): ?>
            <article aria-labelledby="found-site-settings">
                <header>
                    <h3 id="found-site-settings">Site settings</h3>
                    <span>Shared across pages</span>
                </header>
                <ul class="list-unstyled m-0">
                    <?php foreach ($result['settings'] as $hit): ?>
                        <li>
                            <a target="_blank" rel="noopener noreferrer" href="<?= e($builderPath . $hit['target']) ?>">
                                <strong class="builder-word-label"><?= e($hit['label']) ?></strong>
                                <bdi><?= e($hit['before']) ?><mark><?= e($hit['match']) ?></mark><?= e($hit['after']) ?></bdi>
                                <span class="builder-word-edit">Edit<span class="visually-hidden"> site setting (new tab)</span>
                                    <svg width="16" height="16" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" fill="none" aria-hidden="true"><path d="M5 19 19 5M6 5h13v13"/></svg>
                                </span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </article>
        <?php endif; ?>
        <?php foreach ($result['pages'] as $found): ?>
            <article aria-labelledby="found-page-<?= (int) $found['id'] ?>">
                <header>
                    <div>
                        <h3 id="found-page-<?= (int) $found['id'] ?>" dir="auto"><?= e($found['title']) ?></h3>
                        <bdi dir="ltr"><?= e($found['slug']) ?></bdi>
                    </div>
                    <div class="builder-word-page-tools">
                        <span><?= e(BuilderPageVersion::fromPage($found)->value) ?></span>
                        <?php if (!$prices): ?>
                            <a target="_blank" rel="noopener noreferrer" class="btn btn-outline-secondary" data-find-on-page hidden
                               href="<?= e($builderPath) ?>/pages/<?= (int) $found['id'] . e($found['hits'][0]['target'] . $findOptions) ?>">
                                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 7h17l-4-4m5 14H4l4 4"/></svg>
                                Find &amp; replace<span class="visually-hidden"> on <?= e($found['title']) ?> (new tab)</span>
                            </a>
                        <?php endif; ?>
                    </div>
                </header>
                <ul class="list-unstyled m-0">
                    <?php foreach ($found['hits'] as $index => $hit): ?>
                        <li>
                            <a target="_blank" rel="noopener noreferrer"
                               <?php if ($firstIncomplete === [(int) $found['id'], $index]): ?>id="first-incomplete-price"<?php endif; ?>
                               href="<?= e($builderPath) ?>/pages/<?= (int) $found['id'] . e($hit['target']) ?>">
                                <?php if ($prices): ?>
                                    <span class="builder-word-label builder-price-position">
                                        <strong>Block <?= (int) $hit['block'] ?></strong>
                                        <span><?= e($hit['label']) ?></span>
                                    </span>
                                    <span class="builder-price-pair">
                                        <strong><bdi><?= e($hit['card']['name'] === '' ? 'Missing name' : $hit['card']['name']) ?></bdi></strong>
                                        <span><bdi><?= e($hit['card']['price'] === '' ? 'Missing price' : $hit['card']['price']) ?></bdi>
                                            <?php if ($hit['card']['note'] !== ''): ?>
                                                <small><bdi><?= e($hit['card']['note']) ?></bdi></small>
                                            <?php endif; ?>
                                        </span>
                                        <?php if ($hit['card']['price'] === '' || $hit['card']['name'] === ''): ?>
                                            <small class="builder-price-incomplete">Add a <?= $hit['card']['price'] === '' ? 'price' : 'name' ?> in settings to show this card to visitors.</small>
                                        <?php endif; ?>
                                    </span>
                                <?php else: ?>
                                    <span class="builder-word-label">
                                        <strong><?= (int) $hit['block'] ?>. <?= e(BuilderPageOutline::SECTIONS[$hit['kind']]) ?></strong>
                                        <?= e($hit['label']) ?>
                                    </span>
                                    <bdi><?= e($hit['before']) ?><mark><?= e($hit['match']) ?></mark><?= e($hit['after']) ?></bdi>
                                <?php endif; ?>
                                <span class="builder-word-edit">Edit<span class="visually-hidden"> on <?= e($found['title']) ?> (new tab)</span>
                                    <svg width="16" height="16" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" fill="none" aria-hidden="true"><path d="M5 19 19 5M6 5h13v13"/></svg>
                                </span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </article>
        <?php endforeach; ?>
        <?php if ($more): ?>
            <form method="post" action="<?= e($builderPath) ?>/find#builder-words-heading" class="builder-word-next">
                <?= csrf_input() ?>
                <input type="hidden" name="identity" value="<?= e($identity) ?>">
                <?php if ($prices): ?>
                <input type="hidden" name="review" value="prices">
                <?php else: ?>
                <input type="hidden" name="phrase" value="<?= e($phrase) ?>">
                <input type="hidden" name="sensitive" value="<?= (int) $sensitive ?>">
                <input type="hidden" name="whole" value="<?= (int) $whole ?>">
                <?php endif; ?>
                <input type="hidden" name="cursor" value="<?= e($result['next']) ?>">
                <?php if ($prices): ?>
                <p>More saved pages or pricing cards remain.</p>
                <button class="btn btn-primary" type="submit">Continue review</button>
                <?php else: ?>
                <p>More saved text remains to check for “<bdi><?= e($phrase) ?></bdi>”.</p>
                <button class="btn btn-primary" type="submit">Continue search</button>
                <?php endif; ?>
            </form>
        <?php elseif ($prices && !$pageCount): ?>
            <div class="builder-words-empty">
                <p>To show offers here, add a Pricing cards block to a page, fill in a name and price, then save your draft. For prices written in paragraphs, use Find other text.</p>
                <a href="<?= e($builderPath) ?>#builder-pages-heading" class="btn btn-outline-secondary">Go to pages</a>
            </div>
        <?php elseif (!$pageCount && !$settingCount): ?>
            <div class="builder-words-empty">
                <p>Try fewer words or check the spelling. Looking for a page name or address?</p>
                <a href="<?= e($builderPath) ?>#builder-page-filter" class="btn btn-outline-secondary">Find a page</a>
            </div>
        <?php endif; ?>
        <?php if (!$prices && ($pageCount || $settingCount || $continued)): ?>
            <a class="builder-words-again" href="#builder-word-query"><?= $continued ? 'Search again from the beginning' : 'Refine search' ?></a>
        <?php endif; ?>
    </section>
    <script defer src="/assets/builder-find.js?v=saved-text-1"></script>
    <?php endif; ?>
</div>
