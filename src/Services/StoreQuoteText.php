<?php
declare(strict_types=1);
namespace App\Services;

/** A private copy of recorded quote terms, never a checkout or financial receipt. */
final class StoreQuoteText
{
    /** @param array{id:int|string,product_name:string,variant_name:?string,sku:string,quantity:int|string,currency:string,unit_price_minor:int|string,subtotal_minor:int|string,created_at:string} $draft */
    public static function render(array $draft): string
    {
        return implode("\n", [
            'SiteCritter saved quote ' . $draft['id'],
            'Private saved estimate - not an order or payment receipt.',
            '',
            'Item: ' . $draft['product_name'],
            'Option: ' . ($draft['variant_name'] ?? 'No option selected'),
            'Recorded SKU: ' . ($draft['sku'] !== '' ? $draft['sku'] : 'Not recorded'),
            'Quantity: ' . $draft['quantity'],
            'Estimated unit price: ' . StoreCheckoutDrafts::formatAmount($draft['unit_price_minor']) . ' ' . $draft['currency'],
            'Estimated item subtotal: ' . StoreCheckoutDrafts::formatAmount($draft['subtotal_minor']) . ' ' . $draft['currency'],
            'Saved (recorded time): ' . $draft['created_at'],
            '',
            'Item details and amounts were recorded when the quote was saved. Current products and stock may differ.',
            'Taxes, delivery and a final checkout total are not calculated here.',
            'This quote does not reserve stock or take payment.',
            '',
        ]);
    }
}
