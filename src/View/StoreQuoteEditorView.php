<?php

declare(strict_types=1);

namespace App\View;

use App\Support\CsrfToken;
use RuntimeException;

final class StoreQuoteEditorView
{
    /**
     * @param array<mixed>|null $actor
     * @param array<string,mixed> $form
     */
    public static function body(int $serviceId, mixed $website, ?array $actor, bool $canEdit, string $productsPath, string $quotesPath, array $form): string
    {
        $websiteName = self::requiredText(is_array($website) ? ($website['name'] ?? null) : null);
        $source = self::source($form['source'] ?? null);
        $quantity = self::requiredText($form['quantity'] ?? null);
        $key = self::requiredText($form['key'] ?? null);
        $notice = self::requiredText($form['notice'] ?? null);
        $quotePath = self::requiredText($form['quotePath'] ?? null);
        $sourcePath = self::requiredText($form['sourcePath'] ?? null);
        $variantPickerPath = self::requiredText($form['variantPickerPath'] ?? null);
        $productListReturnPath = self::optionalText($form['productListReturnPath'] ?? null);
        $submittedQuantity = self::optionalText($form['submittedQuantity'] ?? null);
        $productRevision = self::integer($form['productRevision'] ?? null);
        $variantRevision = self::integer($form['variantRevision'] ?? null);
        $hasSelectedVariant = ($form['hasSelectedVariant'] ?? false) === true;
        $fromOlderChoices = ($form['fromOlderChoices'] ?? false) === true;
        $prefilledQuantity = ($form['prefilledQuantity'] ?? false) === true;
        $recovery = ($form['recovery'] ?? false) === true;
        $showQuantityError = ($form['quantityInvalid'] ?? false) === true && !$recovery && $source !== null;

        ob_start();
        try {
?>
<div class="site-workspace" data-workspace-unsaved="<?= $notice !== '' ? 'true' : 'false' ?>">
    <?= self::header($serviceId, $websiteName, $actor, $canEdit, $productsPath, $quotesPath) ?>
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a class="site-link" href="<?= self::escape($sourcePath) ?>">Back to source draft</a>
        <?php if ($productListReturnPath !== null): ?><a class="site-link" href="<?= self::escape($productListReturnPath) ?>">Back to product results</a><?php endif; ?>
        <?php if ($hasSelectedVariant || ($source !== null && $source['has_variants'] && $source['product_available'])): ?>
            <a class="site-link" href="<?= self::escape($variantPickerPath) ?>"><?= $fromOlderChoices ? 'Back to these variant choices' : 'Choose variant' ?></a>
        <?php endif; ?>
        <a class="site-link" href="<?= self::escape($quotesPath) ?>">Checkout drafts</a>
    </div>
    <?php if ($notice !== '' && !$showQuantityError): ?><p class="alert alert-warning" role="alert" id="store-quote-notice"><?= self::escape($notice) ?></p><?php endif; ?>
    <?php if ($source !== null): ?>
        <h2 class="h4"><?= self::escape($source['product_name']) ?><?php if ($source['variant_name'] !== null): ?> · <?= self::escape($source['variant_name']) ?><?php endif; ?></h2>
        <p><?= self::escape($source['price']) ?> USD per unit · SKU <?= self::escape($source['sku']) ?></p>
    <?php endif; ?>
    <?php if ($prefilledQuantity): ?><p>Quantity was prefilled. Review the current item price and availability before saving a new estimate. The original saved quote has not changed.</p><?php endif; ?>
    <?php if ($recovery): ?>
        <?php if ($submittedQuantity !== null): ?><p>Entered quantity <?= self::escape($submittedQuantity) ?></p><?php endif; ?>
    <?php elseif ($source !== null): ?>
        <form class="card card-body p-4" method="post" action="<?= self::escape($quotePath) ?>"
              data-quote-estimate data-quote-unit-price="<?= self::escape($source['price']) ?>"
              data-quote-max-quantity="<?= \App\Services\StoreProducts::MAX_STOCK_QUANTITY ?>" data-quote-max-minor="<?= PHP_INT_MAX ?>"
              data-quote-recorded-stock="<?= $source['stock_quantity'] === null ? '' : self::escape((string) $source['stock_quantity']) ?>"
              aria-labelledby="store-quote-heading"<?= $notice !== '' && !$showQuantityError ? ' aria-describedby="store-quote-notice"' : '' ?>>
            <?= CsrfToken::input() ?>
            <input type="hidden" name="operation_key" value="<?= self::escape($key) ?>">
            <input type="hidden" name="product_revision" value="<?= self::escape((string) $productRevision) ?>">
            <?php if ($variantRevision !== null): ?><input type="hidden" name="variant_revision" value="<?= self::escape((string) $variantRevision) ?>"><?php endif; ?>
            <label class="form-label fw-semibold" for="store-quote-quantity">Quantity</label>
            <input class="form-control<?= $showQuantityError ? ' is-invalid' : '' ?>" style="min-height:48px;max-width:18rem"
                id="store-quote-quantity" name="quantity" value="<?= self::escape($quantity) ?>" inputmode="numeric" maxlength="10"
                aria-describedby="store-quote-count-help<?= $showQuantityError ? ' store-quote-quantity-error' : '' ?>"<?= $showQuantityError ? ' aria-invalid="true"' : '' ?> required>
            <?php if ($showQuantityError): ?><p class="invalid-feedback d-block" role="alert" id="store-quote-quantity-error"><?= self::escape($notice) ?></p><?php endif; ?>
            <p class="form-text" id="store-quote-count-help"><?= $source['stock_quantity'] === null
                ? 'Enter the estimated number of units.'
                : 'Enter a whole number within the recorded stock of ' . self::escape((string) $source['stock_quantity']) . ' units.' ?></p>
            <p class="fw-semibold" data-quote-subtotal role="status" aria-atomic="true" hidden></p>
            <p class="small">This is an item estimate. Taxes, delivery and a final checkout total are not calculated here. Saving does not reserve stock or take payment.</p>
            <p>Save a private estimate of this item’s price and quantity.</p>
            <div><button class="btn btn-primary" type="submit" style="min-height:48px">Save quote</button></div>
        </form>
    <?php endif; ?>
</div>

<?php if (!$recovery && $source !== null): ?><script src="/assets/store-quote-estimate.js?v=2" defer></script><?php endif; ?>
<?php
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    /** @param array<mixed>|null $actor */
    private static function header(int $serviceId, string $websiteName, ?array $actor, bool $canEdit, string $productsPath, string $quotesPath): string
    {
        $roles = is_array($actor['roles'] ?? null) ? $actor['roles'] : [];
        $owner = in_array('customer', $roles, true) && !in_array('admin', $roles, true);
        $base = '/services/' . $serviceId . '/store';
        $tabs = ['products' => ['Products', $productsPath], 'estimates' => ['Estimates', $base . '/estimates'],
            'quotes' => ['Quotes', $quotesPath], 'settings' => ['Settings', $base . '/settings']];
        $navigation = SiteNavigationView::render($serviceId, null, $actor, 'products', $canEdit, false, false, false, false, false, null, false);
        ob_start();
        try {
?>
<header class="site-module-header">
    <div>
        <p class="site-module-context site-module-eyebrow text-muted mb-1">Store <span aria-hidden="true">·</span> <?= self::escape($websiteName) ?></p>
        <h1 id="store-quote-heading">Prepare checkout quote</h1>
    </div>
</header>
<?= $navigation ?>
<nav class="site-module-tabs" aria-label="Store navigation">
    <?php foreach ($tabs as $section => [$label, $url]): ?>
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

    /** @return array{product_name:string,variant_name:?string,price:string,sku:string,stock_quantity:?int,has_variants:bool,product_available:bool}|null */
    private static function source(mixed $value): ?array
    {
        if ($value === null) { return null; }
        if (!is_array($value)) { throw new RuntimeException('Saved item details are unavailable.'); }
        return [
            'product_name' => self::requiredText($value['product_name'] ?? null),
            'variant_name' => self::optionalText($value['variant_name'] ?? null),
            'price' => self::requiredText($value['price'] ?? null),
            'sku' => self::requiredText($value['sku'] ?? null),
            'stock_quantity' => self::integer($value['stock_quantity'] ?? null),
            'has_variants' => ($value['has_variants'] ?? false) === true,
            'product_available' => ($value['product_available'] ?? false) === true,
        ];
    }

    private static function integer(mixed $value): ?int
    {
        if ($value === null) { return null; }
        if (is_int($value)) { return $value; }
        if (is_string($value)) {
            $decoded = filter_var($value, FILTER_VALIDATE_INT);
            if ($decoded !== false) { return $decoded; }
        }
        throw new RuntimeException('Saved quote numbers are unavailable.');
    }

    private static function optionalText(mixed $value): ?string
    {
        return $value === null ? null : self::requiredText($value);
    }

    private static function requiredText(mixed $value): string
    {
        if (is_string($value)) { return $value; }
        throw new RuntimeException('Saved quote text is unavailable.');
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
