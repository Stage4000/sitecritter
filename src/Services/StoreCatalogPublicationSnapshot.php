<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;
use RuntimeException;

/** Exact approved catalog fields; no private inventory, SKU, quote or customer records enter output. */
final class StoreCatalogPublicationSnapshot
{
    public const MAX_BYTES = 2097152;
    public const MAX_PRODUCTS = 50;
    public const MAX_OPTIONS_PER_PRODUCT = 100;
    public const MAX_OPTIONS = 500;

    /** @param array<mixed> $snapshot */
    public static function encode(array $snapshot): string
    {
        self::validate($snapshot);
        $json = json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($json) > self::MAX_BYTES) { throw new StoreCatalogPublicationValidation('Choose fewer products. The public catalog copy is too large.'); }
        return $json;
    }

    /** @return array<mixed>|null */
    public static function decode(mixed $json, mixed $sha): ?array
    {
        if (!is_string($json) || strlen($json) > self::MAX_BYTES || !is_string($sha)
            || preg_match('/^[a-f0-9]{64}$/D', $sha) !== 1 || !hash_equals($sha, hash('sha256', $json))) { return null; }
        try {
            $value = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
            if (!is_array($value)) { return null; }
            self::validate($value);
            return $value;
        } catch (\JsonException | InvalidArgumentException) { return null; }
    }

    /** @param array<mixed> $value
     * @param list<string> $keys
     */
    private static function keys(array $value, array $keys): void
    {
        $actual = array_keys($value); sort($actual); sort($keys);
        if ($actual !== $keys) { throw new StoreCatalogPublicationValidation('The approved catalog shape could not be verified.'); }
    }

    private static function text(mixed $value, int $bytes, bool $required = false): void
    {
        if (!is_string($value) || strlen($value) > $bytes || !mb_check_encoding($value, 'UTF-8')
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value) || trim($value) !== $value || ($required && $value === '')) {
            throw new StoreCatalogPublicationValidation('The approved catalog text could not be verified.');
        }
    }

    private static function id(mixed $value): int
    {
        if (!is_int($value) || $value < 1) { throw new StoreCatalogPublicationValidation('The approved catalog identity could not be verified.'); }
        return $value;
    }

    /** @param array<mixed> $snapshot */
    private static function validate(array $snapshot): void
    {
        self::keys($snapshot, ['schema', 'site', 'products']);
        if ($snapshot['schema'] !== 1 || !is_array($snapshot['site']) || !is_array($snapshot['products'])
            || !array_is_list($snapshot['products']) || count($snapshot['products']) < 1 || count($snapshot['products']) > self::MAX_PRODUCTS) {
            throw new StoreCatalogPublicationValidation('The approved catalog could not be verified.');
        }
        self::keys($snapshot['site'], ['name', 'accent']);
        self::text($snapshot['site']['name'], 1020, true);
        if (!is_string($snapshot['site']['accent']) || preg_match('/^#(?:[a-f0-9]{3}|[a-f0-9]{6})$/D', $snapshot['site']['accent']) !== 1) {
            throw new StoreCatalogPublicationValidation('The approved catalog accent could not be verified.');
        }
        $products = []; $options = []; $total = 0;
        foreach ($snapshot['products'] as $product) {
            if (!is_array($product)) { throw new StoreCatalogPublicationValidation('The approved product could not be verified.'); }
            self::keys($product, ['id', 'name', 'description', 'currency', 'price', 'options', 'photo']);
            $id = self::id($product['id']);
            if (isset($products[$id])) { throw new StoreCatalogPublicationValidation('A product appears twice in the approved catalog.'); }
            $products[$id] = true;
            self::text($product['name'], 150, true); self::text($product['description'], 4000);
            if ($product['currency'] !== 'USD' || !is_string($product['price'])) { throw new StoreCatalogPublicationValidation('The approved USD price could not be verified.'); }
            try { $price = UsdAmount::decimal($product['price'], 'USD'); }
            catch (RuntimeException $error) { throw new StoreCatalogPublicationValidation('The approved USD price could not be verified.', 0, $error); }
            if ($price !== $product['price']) { throw new StoreCatalogPublicationValidation('The approved USD price is not canonical.'); }
            if (!is_array($product['options']) || !array_is_list($product['options']) || count($product['options']) > self::MAX_OPTIONS_PER_PRODUCT) {
                throw new StoreCatalogPublicationValidation('A product has more than 100 available options. No partial catalog was prepared.');
            }
            $total += count($product['options']);
            if ($total > self::MAX_OPTIONS) { throw new StoreCatalogPublicationValidation('Choose products with at most 500 available options in total.'); }
            foreach ($product['options'] as $option) {
                if (!is_array($option)) { throw new StoreCatalogPublicationValidation('The approved option could not be verified.'); }
                self::keys($option, ['id', 'name']); $optionId = self::id($option['id']);
                if (isset($options[$optionId])) { throw new StoreCatalogPublicationValidation('An option appears twice in the approved catalog.'); }
                $options[$optionId] = true; self::text($option['name'], 150, true);
            }
            if ($product['photo'] !== null) {
                if (!is_array($product['photo'])) { throw new StoreCatalogPublicationValidation('The approved photo could not be verified.'); }
                self::keys($product['photo'], ['sha256', 'extension', 'alt']);
                if (!is_string($product['photo']['sha256']) || preg_match('/^[a-f0-9]{64}$/D', $product['photo']['sha256']) !== 1
                    || !is_string($product['photo']['extension']) || StoreCatalogPublicationMedia::mime($product['photo']['extension']) === null) {
                    throw new StoreCatalogPublicationValidation('The approved photo reference could not be verified.');
                }
                self::text($product['photo']['alt'], 255);
            }
        }
    }
}
