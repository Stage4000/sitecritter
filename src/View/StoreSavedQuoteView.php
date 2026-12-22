<?php
declare(strict_types=1);

namespace App\View;

use App\Application;

final class StoreSavedQuoteView
{
    /**
     * @param array<mixed> $context
     * @param array{productsPath:string,quotesPath:string,...} $links
     */
    public static function index(
        Application $app, int $serviceId, array $context, array $links,
        string $quoteListSuffix, string $quoteSearch, ?int $quoteRelatedId,
        bool $quoteSearchInvalid, bool $quoteDatesInvalid, string $quoteFromDate, string $quoteThroughDate,
    ): string {
        return DefaultLayout::renderContent($app, self::indexBody(
            $serviceId, $app->auth()->user(), $context, $links,
            $quoteListSuffix, $quoteSearch, $quoteRelatedId, $quoteSearchInvalid, $quoteDatesInvalid, $quoteFromDate, $quoteThroughDate,
        ));
    }

    /**
     * @param array<mixed>|null $actor
     * @param array<mixed> $context
     * @param array{productsPath:string,quotesPath:string,...} $links
     */
    public static function indexBody(
        int $serviceId, ?array $actor, array $context, array $links,
        string $quoteListSuffix, string $quoteSearch, ?int $quoteRelatedId,
        bool $quoteSearchInvalid, bool $quoteDatesInvalid, string $quoteFromDate, string $quoteThroughDate,
    ): string {
        $websiteName = self::websiteName($context['website'] ?? null);
        $canEdit = ($context['canEdit'] ?? false) === true;
        $productsPath = $links['productsPath'];
        $quotesPath = $links['quotesPath'];
        $before = self::integer($context['before'] ?? null);
        $after = self::integer($context['after'] ?? null);
        $nextBefore = self::integer($context['nextBefore'] ?? null);
        $nextAfter = self::integer($context['nextAfter'] ?? null);
        $quoteResultTotal = self::integer($context['quoteResultTotal'] ?? null);
        $relatedQuote = self::record($context['relatedQuote'] ?? null);
        $drafts = is_array($context['drafts'] ?? null)
            ? array_values(array_filter(array_map(self::record(...), $context['drafts']), static fn (?array $record): bool => $record !== null))
            : [];
        ob_start();
        try {
$quoteDateQuery = $quoteDatesInvalid ? [] : (($quoteFromDate === '' ? [] : ['saved_from' => $quoteFromDate]) + ($quoteThroughDate === '' ? [] : ['saved_through' => $quoteThroughDate]));
$relatedQuery = $quoteRelatedId === null ? [] : ['related' => $quoteRelatedId];
$hasQuoteSearch = $quoteSearch !== '' || $quoteSearchInvalid;
$hasQuoteDates = $quoteDateQuery !== [] || $quoteDatesInvalid;
$hasQuoteItem = $quoteRelatedId !== null;
$quoteFilterCount = (int) $hasQuoteSearch + (int) $hasQuoteDates + (int) $hasQuoteItem;
$quoteSearchQuery = ($quoteSearch === '' ? [] : ['q' => $quoteSearch]) + $quoteDateQuery + $relatedQuery;
$clearSearchPath = $quotesPath . (($quoteDateQuery + $relatedQuery) === [] ? '' : '?' . http_build_query($quoteDateQuery + $relatedQuery, '', '&', PHP_QUERY_RFC3986));
$clearDatesQuery = ($quoteSearch === '' ? [] : ['q' => $quoteSearch]) + $relatedQuery;
$clearDatesPath = $quotesPath . ($clearDatesQuery === [] ? '' : '?' . http_build_query($clearDatesQuery, '', '&', PHP_QUERY_RFC3986));
$clearRelatedQuery = ($quoteSearch === '' ? [] : ['q' => $quoteSearch]) + $quoteDateQuery;
$clearRelatedPath = $quotesPath . ($clearRelatedQuery === [] ? '' : '?' . http_build_query($clearRelatedQuery, '', '&', PHP_QUERY_RFC3986));
$newestQuotesPath = $quotesPath . ($quoteSearchQuery === [] ? '' : '?' . http_build_query($quoteSearchQuery, '', '&', PHP_QUERY_RFC3986));
?>
<div class="site-workspace store-quotes-preview" style="overflow-wrap:anywhere">
    <?= self::header($serviceId, $websiteName, $actor, $canEdit, $productsPath, $quotesPath . $quoteListSuffix, 'Saved quotes', true) ?>
    <p>Private saved estimates only — not published. Opening a quote previews its recorded item, quantity and price; checkout is not enabled.</p>
    <?php if ($relatedQuote !== null): ?>
        <section class="card card-body mb-3" aria-label="Recorded item history">
            <h2 class="h4">Same recorded item as Quote <?= self::escape((string) $relatedQuote['id']) ?></h2>
            <p><?= self::escape($relatedQuote['product_name']) ?><?php if ($relatedQuote['variant_name'] !== null): ?> · <?= self::escape($relatedQuote['variant_name']) ?><?php else: ?> · No option selected<?php endif; ?></p>
            <p>Quotes share this recorded source item, even if its name or SKU changed. Each estimate keeps its own saved terms; current availability is not confirmed here.</p>
            <div><a class="site-link" href="<?= self::escape($clearRelatedPath) ?>">Clear recorded item filter</a></div>
        </section>
    <?php endif; ?>
    <details class="site-module-help site-filter-disclosure"<?= $quoteFilterCount > 0 ? ' open' : '' ?>>
    <summary>Filter quotes</summary>
    <form method="get" action="<?= self::escape($quotesPath) ?>" class="site-filter-toolbar align-items-start mb-3" role="search" aria-label="Saved quotes">
        <?php if ($quoteRelatedId !== null): ?><input type="hidden" name="related" value="<?= self::escape((string) $quoteRelatedId) ?>"><?php endif; ?>
        <div class="site-filter-field">
            <label class="form-label fw-semibold" for="quote-search">Find a saved quote by item name or SKU</label>
            <input class="form-control" style="min-height:48px" type="search" id="quote-search" name="q" maxlength="80"
                value="<?= self::escape($quoteSearch) ?>" aria-describedby="quote-search-help"<?= $quoteSearchInvalid ? ' aria-invalid="true"' : '' ?>>
            <p class="form-text mb-0" id="quote-search-help">Search the product or variant name and SKU recorded on the quote, or a quote number such as #12.</p>
        </div>
        <div class="site-filter-field">
            <label class="form-label fw-semibold" for="quote-saved-from">Saved from</label>
            <input class="form-control" style="min-height:48px" id="quote-saved-from" type="date" name="saved_from" min="1000-01-01" max="9999-12-31" value="<?= self::escape($quoteFromDate) ?>"
                aria-describedby="quote-dates-help<?= $quoteDatesInvalid ? ' quote-dates-error' : '' ?>"<?= $quoteDatesInvalid ? ' aria-invalid="true"' : '' ?>>
        </div>
        <div class="site-filter-field">
            <label class="form-label fw-semibold" for="quote-saved-through">Saved through</label>
            <input class="form-control" style="min-height:48px" id="quote-saved-through" type="date" name="saved_through" min="1000-01-01" max="9999-12-31" value="<?= self::escape($quoteThroughDate) ?>"
                aria-describedby="quote-dates-help<?= $quoteDatesInvalid ? ' quote-dates-error' : '' ?>"<?= $quoteDatesInvalid ? ' aria-invalid="true"' : '' ?>>
        </div>
        <p class="form-text w-100 mb-2" id="quote-dates-help">Dates include the whole recorded save day. Leave either date empty for an open range; no timezone conversion is applied.</p>
        <?php if ($quoteDatesInvalid): ?><p class="alert alert-warning" role="alert" id="quote-dates-error">Enter valid saved dates (YYYY-MM-DD), with the start on or before the end.</p><?php endif; ?>
        <div class="d-flex flex-wrap align-items-center gap-3">
            <button type="submit" class="btn btn-outline-primary" style="min-height:44px">Search</button>
            <?php if ($hasQuoteSearch): ?><a class="site-link" href="<?= self::escape($clearSearchPath) ?>">Clear search</a><?php endif; ?>
            <?php if ($hasQuoteDates): ?><a class="site-link" href="<?= self::escape($clearDatesPath) ?>">Clear saved dates</a><?php endif; ?>
            <?php if ($quoteFilterCount > 1): ?><a class="site-link" href="<?= self::escape($quotesPath) ?>">Clear all quote filters</a><?php endif; ?>
        </div>
    </form>
    </details>
    <?php if (!$quoteSearchInvalid && !$quoteDatesInvalid && isset($quoteResultTotal)): ?>
        <p class="text-break" data-quote-result-summary>
            <strong><?= self::escape((string) $quoteResultTotal) ?> <?= ($quoteSearch !== '' || $quoteDateQuery !== [] || $quoteRelatedId !== null) ? 'matching saved' : 'saved' ?> <?= $quoteResultTotal === 1 ? 'quote' : 'quotes' ?></strong>
            · <?= self::escape((string) count($drafts)) ?> on this page
        </p>
    <?php endif; ?>
    <?php if ($quoteSearchInvalid || $quoteDatesInvalid): ?>
        <?php if ($quoteSearchInvalid): ?><p role="alert" class="alert alert-warning">Enter a single search of 80 characters or fewer, without line breaks.</p><?php endif; ?>
    <?php elseif ($drafts === []): ?>
        <section class="site-empty-state card card-body">
        <?php if ($quoteSearch !== '' || $quoteDateQuery !== [] || $quoteRelatedId !== null): ?>
            <h2 class="h4"><?= $after !== null ? 'No newer matching quotes' : ($before === null ? 'No matching quotes' : 'No older matching quotes') ?></h2>
            <p>Try a different item name, SKU or saved date range, or clear a filter.</p>
        <?php else: ?>
            <h2 class="h4"><?= $after !== null ? 'No newer quotes' : ($before === null ? 'No saved quotes yet' : 'No older quotes') ?></h2>
            <?php if ($before === null && $after === null): ?><p>Open a saved product or variant to prepare a private price estimate.</p><?php endif; ?>
        <?php endif; ?>
        </section>
    <?php else: ?>
        <ul class="list-unstyled vstack gap-3">
            <?php foreach ($drafts as $item): ?>
                <li class="card">
                    <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div style="min-width:0; max-width:100%">
                            <a class="fw-semibold d-inline-flex align-items-center" style="min-height:44px" href="<?= self::escape($quotesPath . '/' . (string) $item['id'] . $quoteListSuffix) ?>">Quote <?= self::escape((string) $item['id']) ?></a>
                            <p class="mb-0"><?= self::escape($item['product_name']) ?><?php if ($item['variant_name'] !== null): ?> · <?= self::escape($item['variant_name']) ?><?php endif; ?></p>
                            <p class="small mt-2 mb-0 text-break">Recorded SKU: <?= self::escape($item['sku'] !== '' ? $item['sku'] : 'Not recorded') ?> · Quantity: <?= self::escape((string) $item['quantity']) ?></p>
                            <p class="small text-muted mb-0">Saved <?= self::escape($item['created_at']) ?> (recorded time)</p>
                        </div>
                        <p class="mb-0 fw-semibold"><?= self::escape(\App\Services\StoreCheckoutDrafts::formatAmount(self::requiredAmount($item['subtotal_minor']))) ?> <?= self::escape($item['currency']) ?></p>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if (!$quoteSearchInvalid && !$quoteDatesInvalid && ($nextBefore !== null || $nextAfter !== null || $before !== null || $after !== null)): ?>
        <nav aria-label="Quote pages">
            <?php if ($before !== null || $after !== null): ?><a class="site-link" href="<?= self::escape($newestQuotesPath) ?>">Newest quotes</a><?php endif; ?>
            <?php if ($nextAfter !== null): ?><a class="site-link" href="<?= self::escape($quotesPath . '?' . http_build_query($quoteSearchQuery + ['after' => $nextAfter], '', '&', PHP_QUERY_RFC3986)) ?>">Newer quotes</a><?php endif; ?>
            <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= self::escape($quotesPath . '?' . http_build_query($quoteSearchQuery + ['before' => $nextBefore], '', '&', PHP_QUERY_RFC3986)) ?>">Older quotes</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</div>

<?php
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    /**
     * @param array<mixed> $context
     * @param array{productsPath:string,quotesPath:string,...} $links
     */
    public static function detail(
        Application $app, int $serviceId, array $context, array $links,
        string $quoteListSuffix, ?string $productListReturnPath,
    ): string {
        return DefaultLayout::renderContent($app, self::detailBody(
            $serviceId, $app->auth()->user(), $context, $links, $quoteListSuffix, $productListReturnPath,
        ));
    }

    /**
     * @param array<mixed>|null $actor
     * @param array<mixed> $context
     * @param array{productsPath:string,quotesPath:string,...} $links
     */
    public static function detailBody(
        int $serviceId, ?array $actor, array $context, array $links,
        string $quoteListSuffix, ?string $productListReturnPath,
        ?string $legacyReturnPath = null,
    ): string {
        $websiteName = self::websiteName($context['website'] ?? null);
        $canEdit = ($context['canEdit'] ?? false) === true;
        $productsPath = $links['productsPath'];
        $quotesPath = $links['quotesPath'];
        $quotesReturnPath = $legacyReturnPath ?? ($quotesPath . $quoteListSuffix);
        $draft = self::record($context['draft'] ?? null) ?? throw new \LogicException('A saved quote requires a record.');
        $currentProductId = $draft['current_product_id'];
        $currentVariantId = $draft['current_variant_id'];
        $quoteAccent = self::text($context['previewAccent'] ?? '#0d6efd');
        ob_start();
        try {
            ?>

<div class="site-workspace store-quote-preview" style="--store-quote-accent:<?= self::escape($quoteAccent) ?>">
    <?= self::header($serviceId, $websiteName, $actor, $canEdit, $productsPath, $quotesReturnPath, 'Checkout quote ' . $draft['id'], false) ?>
    <a class="site-link mb-3" href="<?= self::escape($quotesReturnPath) ?>">Back to checkout drafts</a>
    <?php if (isset($productListReturnPath)): ?>
        <a class="site-link mb-3 store-quote-preview__screen-only" href="<?= self::escape($productListReturnPath) ?>">Back to product results</a>
    <?php endif; ?>
    <p><strong>Private quote preview — not published.</strong></p>
    <p>Saved <?= self::escape($draft['created_at']) ?> (recorded time)</p>
    <p class="store-quote-preview__screen-only">Use your browser’s Print command to print this saved estimate or save it as a PDF.</p>
    <p>This is a saved item estimate, not an order or a working checkout. No stock is reserved and no payment is taken.</p>
    <div class="store-quote-preview__screen-only mb-3" data-quote-reference>
        <label class="form-label fw-semibold" for="store-quote-reference">Quote reference</label>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <input class="form-control" style="min-height:48px;max-width:12rem" id="store-quote-reference" type="text" readonly
                value="#<?= self::escape((string) $draft['id']) ?>" aria-describedby="store-quote-reference-help">
            <button class="btn btn-outline-secondary" style="min-height:48px" type="button" data-quote-reference-copy hidden>Copy quote reference</button>
        </div>
        <p class="form-text" id="store-quote-reference-help">Select this reference to copy it, then use it in this website’s checkout draft search. The estimate remains private.</p>
        <p class="small mb-0" data-quote-reference-status role="status"></p>
    </div>
    <a class="site-link mb-3" href="<?= self::escape($quotesPath . '/' . $draft['id'] . '?download=text') ?>">Download saved quote (.txt)</a>
    <div class="store-quote-preview__layout">
        <section class="store-quote-preview__panel" aria-labelledby="quote-item-heading">
            <h2 id="quote-item-heading" class="h4">Saved item</h2>
            <h3 class="h5"><?= self::escape($draft['product_name']) ?></h3>
            <?php if ($draft['variant_name'] !== null): ?><p>Option: <?= self::escape($draft['variant_name']) ?></p><?php else: ?><p>No option selected for this item.</p><?php endif; ?>
            <dl>
                <dt>SKU</dt><dd><?= self::escape($draft['sku']) ?></dd>
                <dt>Quantity</dt><dd><?= self::escape((string) $draft['quantity']) ?></dd>
                <dt>Estimated unit price</dt><dd><?= self::escape(\App\Services\StoreCheckoutDrafts::formatAmount(self::requiredAmount($draft['unit_price_minor']))) ?> <?= self::escape($draft['currency']) ?></dd>
            </dl>
            <p class="mb-0">These item details and prices were recorded when the quote was saved. Current product names, prices and stock may differ.</p>
        </section>
        <section class="store-quote-preview__panel" aria-labelledby="quote-summary-heading">
            <h2 id="quote-summary-heading" class="h4">Estimate summary</h2>
            <dl>
                <dt>Estimated subtotal</dt><dd class="store-quote-preview__subtotal"><?= self::escape(\App\Services\StoreCheckoutDrafts::formatAmount(self::requiredAmount($draft['subtotal_minor']))) ?> <?= self::escape($draft['currency']) ?></dd>
            </dl>
            <p>Taxes, delivery and a final checkout total are not calculated here.</p>
            <p class="mb-0">This preview shows one saved quote. It does not combine items into a shopper cart.</p>
        </section>
    </div>
    <a class="site-link mt-3" href="<?= self::escape($quotesPath . '?related=' . $draft['id']) ?>">Saved estimates for this recorded item</a>
    <p class="mt-3 store-quote-preview__screen-only">The decorative accent uses this website's current saved design. The estimate keeps its original saved amounts.</p>
    <?php if ($currentProductId !== null && $currentProductId > 0): ?>
        <?php
            $currentItemPath = $productsPath . '/' . $currentProductId;
            $currentItemLabel = 'Review current product draft (new tab)';
            if ($currentVariantId !== null && $currentVariantId > 0) {
                $currentItemPath .= '/variants/' . $currentVariantId;
                $currentItemLabel = 'Review current variant draft (new tab)';
            }
        ?>
        <p class="store-quote-preview__screen-only">Compare the current item in a separate tab. This saved quote keeps its original details and prices.</p>
        <a class="site-link" target="_blank" rel="noopener" href="<?= self::escape($currentItemPath) ?>"><?= self::escape($currentItemLabel) ?></a>
        <?php if ($draft['variant_name'] === null || $currentVariantId !== null && $currentVariantId > 0): ?>
            <p class="mt-3 store-quote-preview__screen-only">Prepare a new estimate using this quantity and the current item terms. Review before saving; this quote stays unchanged.</p>
            <a class="site-link" target="_blank" rel="noopener" href="<?= self::escape($currentItemPath . '/quote?quantity=' . $draft['quantity']) ?>">Prepare another estimate with this quantity (new tab)</a>
        <?php endif; ?>
    <?php else: ?>
        <p class="store-quote-preview__screen-only">The original item is not available in this website’s current drafts. You can still review this saved estimate.</p>
        <a class="site-link" href="<?= self::escape($productsPath) ?>">Review current products</a>
    <?php endif; ?>
</div>
<style>
.store-quote-preview { overflow-wrap:anywhere; }
.store-quote-preview__layout { display:grid; gap:20px; margin:20px 0; }
.store-quote-preview__panel { min-width:0; padding:24px; border:1px solid #64748b; border-inline-start:6px solid var(--store-quote-accent); border-radius:8px; color:#0f172a; background:#fff; }
.store-quote-preview__panel dt { margin-top:12px; font-weight:700; }
.store-quote-preview__panel dd { margin:0 0 12px; }
.store-quote-preview__subtotal { font-size:1.5rem; font-weight:700; }
@media(min-width:48rem) { .store-quote-preview__layout { grid-template-columns:minmax(0,2fr) minmax(0,1fr); } }
@media print {
    /* Scoped to this saved estimate; the browser's own Print command also works without JavaScript. */
    body:has(.store-quote-preview) { background:#fff !important; color:#000 !important; }
    body:has(.store-quote-preview) .site-panel-shell { display:block; }
    body:has(.store-quote-preview) .site-sidebar,
    body:has(.store-quote-preview) .site-skip-link,
    body:has(.store-quote-preview) #sitecritter-app-main > .container,
    .store-quote-preview nav,
    .store-quote-preview > a,
    .store-quote-preview__screen-only { display:none !important; }
    body:has(.store-quote-preview) #sitecritter-app-main { padding:0 !important; margin:0; min-width:0; }
    .store-quote-preview { max-width:none; padding:0; font-size:11pt; line-height:1.45; }
    .store-quote-preview, .store-quote-preview * { color:#000 !important; background:transparent !important; box-shadow:none !important; text-shadow:none !important; }
    .store-quote-preview__layout { display:block; }
    .store-quote-preview .store-quote-preview__panel { padding:12pt; margin:12pt 0; border:1px solid #000; border-radius:0; break-inside:avoid; }
    .store-quote-preview h1, .store-quote-preview h2, .store-quote-preview h3, .store-quote-preview dt { break-after:avoid; }
    .store-quote-preview dd, .store-quote-preview p { orphans:3; widows:3; }
}
</style>

<script src="/assets/store-quote-reference.js?v=1" defer></script>


            <?php
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    /** @param array<mixed>|null $actor */
    private static function header(int $serviceId, string $websiteName, ?array $actor, bool $canEdit,
        string $productsPath, string $quotesPath, string $title, bool $list): string
    {
        $roles = (array) ($actor['roles'] ?? []);
        $owner = in_array('customer', $roles, true) && !in_array('admin', $roles, true);
        $base = '/services/' . $serviceId . '/store';
        $tabs = [
            'products' => ['Products', $productsPath],
            'estimates' => ['Estimates', $base . '/estimates'],
            'quotes' => ['Quotes', $quotesPath],
            'settings' => ['Settings', $base . '/settings'],
        ];
        $nav = SiteNavigationView::render($serviceId, null, $actor, 'products', $canEdit, false, false, false, false, false, null, false);
        ob_start();
        try {
            ?>
<header class="site-module-header">
    <div>
        <p class="site-module-context site-module-eyebrow text-muted mb-1">Store <span aria-hidden="true">·</span> <?= self::escape($websiteName) ?></p>
        <h1><?= self::escape($title) ?></h1>
        <?php if ($list): ?><p class="site-module-description text-muted mb-0">Review a saved item, quantity and price, or choose a product to prepare another private quote.</p><?php endif; ?>
    </div>
    <?php if ($owner && $list): ?><a class="btn btn-primary" href="<?= self::escape($productsPath) ?>">Choose a product to quote</a><?php endif; ?>
</header>
<?= $nav ?>
<nav class="site-module-tabs<?= $list ? '' : ' store-quote-preview__screen-only' ?>" aria-label="Store navigation">
    <?php foreach ($tabs as $section => [$label,$url]): ?>
        <?php if ($section !== 'products' && !$owner) { continue; } ?>
        <a href="<?= self::escape($url) ?>"<?= $section === 'quotes' ? ' aria-current="page"' : '' ?>><?= self::escape($label) ?></a>
    <?php endforeach; ?>
</nav>
            <?php
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    /** @return array{id:int,product_name:string,variant_name:?string,sku:string,quantity:int,currency:string,unit_price_minor:int|string|null,subtotal_minor:int|string|null,created_at:string,current_product_id:?int,current_variant_id:?int}|null */
    private static function record(mixed $value): ?array
    {
        if (!is_array($value)) { return null; }
        $id = self::integer($value['id'] ?? null);
        if ($id === null) { return null; }
        return [
            'id' => $id,
            'product_name' => self::text($value['product_name'] ?? null),
            'variant_name' => is_string($value['variant_name'] ?? null) ? $value['variant_name'] : null,
            'sku' => self::text($value['sku'] ?? null),
            'quantity' => self::integer($value['quantity'] ?? null) ?? 0,
            'currency' => self::text($value['currency'] ?? null),
            'unit_price_minor' => self::projectAmount($value['unit_price_minor'] ?? null),
            'subtotal_minor' => self::projectAmount($value['subtotal_minor'] ?? null),
            'created_at' => self::text($value['created_at'] ?? null),
            'current_product_id' => self::integer($value['current_product_id'] ?? null),
            'current_variant_id' => self::integer($value['current_variant_id'] ?? null),
        ];
    }

    private static function websiteName(mixed $website): string
    {
        return is_array($website) ? self::text($website['name'] ?? null) : '';
    }

    private static function integer(mixed $value): ?int
    {
        if (is_int($value)) { return $value; }
        if (!is_string($value)) { return null; }
        $number = filter_var($value, FILTER_VALIDATE_INT);
        return $number === false ? null : $number;
    }

    private static function projectAmount(mixed $value): string|int|null
    {
        // Keep recorded minor units exact without requiring detail fields in list rows.
        return is_string($value) || is_int($value) ? $value : null;
    }

    private static function requiredAmount(string|int|null $value): string|int
    {
        return $value ?? throw new \LogicException('Saved quote amount is unavailable.');
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
