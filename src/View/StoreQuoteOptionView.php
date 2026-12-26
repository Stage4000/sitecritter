<?php

declare(strict_types=1);

namespace App\View;

use App\Services\CustomerSupportGrants;
use RuntimeException;

final class StoreQuoteOptionView
{
    /**
     * A read-only page: the identity, availability and choice filters are checked by Store before rendering.
     *
     * @param array<mixed> $context
     * @param array<mixed>|null $actor
     * @param array<string,string|int> $productListContext
     */
    public static function body(
        int $serviceId, array $context, ?array $actor, string $productPath, string $quotesPath,
        ?string $quotePrefillQuantity, array $productListContext, ?string $productListReturnPath,
        string $choiceSearch, bool $choiceSearchInvalid,
    ): string {
        $service = self::row($context['service'] ?? null);
        $website = self::row($context['website'] ?? null);
        $product = self::row($context['product'] ?? null);
        $websiteName = self::label($website['name'] ?? null);
        $productName = self::label($product['name'] ?? null);
        $price = self::label($product['price_usd'] ?? null);
        $serviceType = is_string($service['service_type'] ?? null) ? $service['service_type'] : null;
        $canEdit = ($context['canEdit'] ?? false) === true;
        $before = CustomerSupportGrants::id($context['before'] ?? null);
        $nextBefore = CustomerSupportGrants::id($context['nextBefore'] ?? null);
        $variants = self::choices($context['variants'] ?? null);

        ob_start();
        try {
$quotePrefillQuery = (isset($quotePrefillQuantity) ? ['quantity' => $quotePrefillQuantity] : []) + $productListContext;
$choiceSearchQuery = ($choiceSearch === '' ? [] : ['q'=>$choiceSearch]) + $quotePrefillQuery;
$choiceFormQuery = array_filter(['choices_before'=>$before, 'choices_q'=>$choiceSearch === '' ? null : $choiceSearch], static fn ($value): bool => $value !== null) + $quotePrefillQuery;
$choiceQuery = $choiceFormQuery === [] ? '' : '?' . http_build_query($choiceFormQuery, '', '&', PHP_QUERY_RFC3986);
$newestChoices = $productPath . '/quote' . ($choiceSearchQuery === [] ? '' : '?' . http_build_query($choiceSearchQuery, '', '&', PHP_QUERY_RFC3986));
?>
<link rel="stylesheet" href="/assets/store-quote-options.css?v=1">
<div class="site-workspace store-quote-options">
    <p class="text-muted mb-1"><?= self::escape($websiteName) ?></p>
    <h1>Choose a variant for your quote</h1>
    <?= SiteNavigationView::render($serviceId, $serviceType, $actor, 'products', $canEdit, false, false, false, false, false, null, false) ?>
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a class="site-link" href="<?= self::escape($productPath) ?>">Back to product draft</a>
        <?php if (isset($productListReturnPath)): ?><a class="site-link" href="<?= self::escape($productListReturnPath) ?>">Back to product results</a><?php endif; ?>
        <a class="site-link" href="<?= self::escape($quotesPath) ?>">Checkout drafts</a>
    </div>
    <h2 class="h4 mb-1"><?= self::escape($productName) ?></h2>
    <p class="text-muted"><?= self::escape($price) ?> USD per unit</p>
    <form method="get" action="<?= self::escape($productPath . '/quote') ?>" class="card card-body mb-3" role="search" aria-label="Find quote variants">
        <?php foreach ($productListContext as $key => $value): ?>
            <input type="hidden" name="<?= self::escape($key) ?>" value="<?= self::escape((string) $value) ?>">
        <?php endforeach; ?>
        <?php if (isset($quotePrefillQuantity)): ?><input type="hidden" name="quantity" value="<?= self::escape($quotePrefillQuantity) ?>"><?php endif; ?>
        <label class="form-label" for="quote-choice-search">Find an available variant by name or SKU</label>
        <input class="form-control mb-2" style="min-height:44px" type="search" id="quote-choice-search" name="q" maxlength="80" value="<?= self::escape($choiceSearch) ?>"<?= $choiceSearchInvalid ? ' aria-invalid="true"' : '' ?>>
        <p class="small">Search saved variants marked available with positive recorded stock. Searching does not reserve stock.</p>
        <div class="d-flex flex-wrap gap-2"><button class="btn btn-outline-primary" type="submit" style="min-height:44px">Search choices</button>
            <?php if ($choiceSearch !== '' || $choiceSearchInvalid): ?><a class="site-link" href="<?= self::escape($productPath . '/quote' . ($quotePrefillQuery === [] ? '' : '?' . http_build_query($quotePrefillQuery, '', '&', PHP_QUERY_RFC3986))) ?>">Clear choice search</a><?php endif; ?>
        </div>
    </form>
    <?php if ($choiceSearchInvalid): ?><p class="alert alert-warning" role="alert">Enter a single variant name or SKU of 80 characters or fewer, without line breaks.</p><?php endif; ?>
    <?php if (!$choiceSearchInvalid && ($nextBefore !== null || $before !== null)): ?>
        <nav class="d-flex flex-wrap gap-2 mb-3" aria-label="Quote variant page shortcuts">
            <?php if ($before !== null): ?><a class="site-link" href="<?= self::escape($newestChoices) ?>">Back to newest choices</a><?php endif; ?>
            <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= self::escape($productPath . '/quote?' . http_build_query($choiceSearchQuery + ['before'=>$nextBefore], '', '&', PHP_QUERY_RFC3986)) ?>">Browse older choices</a><?php endif; ?>
        </nav>
    <?php endif; ?>
    <?php if ($variants === []): ?>
        <div class="card card-body p-4">
            <p class="fw-semibold mb-2"><?= $choiceSearch !== '' || $choiceSearchInvalid ? 'No matching available variants' : ($before === null ? 'No variants are available to quote' : 'No older variants are available to quote') ?></p>
            <?php if ($before === null): ?>
                <p class="mb-3">A variant must be available and have recorded stock to appear here.</p>
                <div><a class="site-link" href="<?= self::escape($productPath) ?>/variants">Manage variants and stock</a></div>
            <?php endif; ?>
        </div>
    <?php else: ?>

        <ul class="list-unstyled vstack gap-3">
            <?php foreach ($variants as $variant): ?>
                <li class="card">
                    <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div>
                            <a class="fw-semibold d-inline-flex align-items-center" style="min-height:44px" href="<?= self::escape($productPath) ?>/variants/<?= self::escape((string) $variant['id']) ?>/quote<?= self::escape($choiceQuery) ?>"><?= self::escape($variant['name']) ?></a>
                            <div class="small text-muted">SKU <?= self::escape($variant['sku']) ?></div>
                        </div>
                        <span>Stock on hand <?= self::escape($variant['stock_quantity']) ?></span>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if ($nextBefore !== null || $before !== null): ?>
        <nav class="d-flex flex-wrap gap-2 mt-3" aria-label="Variant choices">
            <?php if ($before !== null): ?><a class="site-link" href="<?= self::escape($newestChoices) ?>">Newest choices</a><?php endif; ?>
            <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= self::escape($productPath . '/quote?' . http_build_query($choiceSearchQuery + ['before'=>$nextBefore], '', '&', PHP_QUERY_RFC3986)) ?>">Older choices</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</div>
<?php
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    /** @return array<array-key,mixed> */
    private static function row(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    private static function label(mixed $value): string
    {
        if (is_string($value) || is_int($value) || is_float($value)) {
            return (string) $value;
        }
        throw new RuntimeException('The saved quote option details are unavailable.');
    }

    /** @return list<array{id:int,name:string,sku:string,stock_quantity:string}> */
    private static function choices(mixed $value): array
    {
        $rows = self::row($value);
        $choices = [];
        foreach (array_keys($rows) as $key) {
            $row = self::row($rows[$key]);
            $id = CustomerSupportGrants::id($row['id'] ?? null);
            if ($id === null) {
                throw new RuntimeException('The saved quote option identity is unavailable.');
            }
            $choices[] = ['id' => $id, 'name' => self::label($row['name'] ?? null),
                'sku' => self::label($row['sku'] ?? ''), 'stock_quantity' => self::label($row['stock_quantity'] ?? null)];
        }
        return $choices;
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
