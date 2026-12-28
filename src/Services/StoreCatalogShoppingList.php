<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/**
 * Calculates a visitor's reading list from one immutable approved catalog; never saves or orders it.
 *
 * @psalm-type ShoppingOption = array{id:int,name:string}
 * @psalm-type ShoppingProduct = array{id:int,name:string,price:string,options:list<ShoppingOption>,photo:null|array{sha256:string,extension:string,alt:string}}
 * @phpstan-type ShoppingOption array{id:int,name:string}
 * @phpstan-type ShoppingProduct array{id:int,name:string,price:string,options:list<ShoppingOption>,photo:null|array{sha256:string,extension:string,alt:string}}
 */
final class StoreCatalogShoppingList
{
    /**
     * @param array<mixed> $entries
     * @return list<ShoppingProduct>
     */
    public static function products(array $entries): array
    {
        if (!array_is_list($entries)) {
            throw new InvalidArgumentException('Catalog unavailable.');
        }
        return array_map(self::product(...), $entries);
    }

    /** @return ShoppingProduct */
    private static function product(mixed $entry): array
    {
        if (!is_array($entry) || !is_int($entry['id'] ?? null) || $entry['id'] < 1
            || !is_string($entry['name'] ?? null) || !is_string($entry['price'] ?? null)
            || !is_array($entry['options'] ?? null) || !array_is_list($entry['options'])
            || !array_key_exists('photo', $entry)) {
            throw new InvalidArgumentException('Catalog unavailable.');
        }
        return ['id'=>$entry['id'], 'name'=>$entry['name'], 'price'=>UsdAmount::decimal($entry['price']),
            'options'=>array_map(self::option(...), $entry['options']), 'photo'=>self::photo($entry['photo'])];
    }

    /** @return null|array{sha256:string,extension:string,alt:string} */
    private static function photo(mixed $entry): ?array
    {
        if ($entry === null) { return null; }
        if (!is_array($entry) || !is_string($entry['sha256'] ?? null)
            || preg_match('/\A[a-f0-9]{64}\z/D', $entry['sha256']) !== 1
            || !is_string($entry['extension'] ?? null) || StoreCatalogPublicationMedia::mime($entry['extension']) === null
            || !is_string($entry['alt'] ?? null)) {
            throw new InvalidArgumentException('Catalog unavailable.');
        }
        return ['sha256'=>$entry['sha256'], 'extension'=>$entry['extension'], 'alt'=>$entry['alt']];
    }

    /** @return ShoppingOption */
    private static function option(mixed $entry): array
    {
        if (!is_array($entry) || !is_int($entry['id'] ?? null) || $entry['id'] < 1 || !is_string($entry['name'] ?? null)) {
            throw new InvalidArgumentException('Catalog unavailable.');
        }
        return ['id'=>$entry['id'], 'name'=>$entry['name']];
    }

    /**
     * @param list<ShoppingProduct> $products validated public snapshot only
     * @return array{quantities:array<int,int>,options:array<int,int>,problemIds:list<int>,lines:list<array{id:int,name:string,quantity:int,option:?string,amount:string}>,subtotal:?string}
     */
    public static function calculate(array $products, mixed $rawQuantities, mixed $rawOptions, mixed $remove = null): array
    {
        $byId = [];
        foreach ($products as $entry) {
            $byId[$entry['id']] = true;
        }
        $quantities = self::numbers($rawQuantities, $byId, 2);
        $options = self::numbers($rawOptions, $byId, 19);
        // This only changes this calculation. Keep the public revision and
        // validate every submitted ID and quantity before removing a line.
        $omit = null;
        if ($remove !== null) {
            if (!is_string($remove) || preg_match('/\A[1-9][0-9]{0,18}\z/D', $remove) !== 1
                || ($omit = filter_var($remove, FILTER_VALIDATE_INT)) === false
                || !isset($byId[$omit]) || !is_array($rawQuantities) || !isset($rawQuantities[$omit])) {
                throw new InvalidArgumentException('Choose an item on this list to remove.');
            }
        }
        $problemIds = [];
        $lines = [];
        $subtotal = 0;
        foreach ($products as $product) {
            $id = $product['id'];
            $quantity = $quantities[$id] ?? 0;
            $option = $options[$id] ?? 0;
            if ($option !== 0 && $product['options'] === []) {
                throw new InvalidArgumentException('Use only the options shown for each product.');
            }
            $optionName = null;
            if ($product['options'] !== []) {
                foreach ($product['options'] as $available) {
                    if ($available['id'] === $option) {
                        $optionName = $available['name'];
                        break;
                    }
                }
            }
            if ($id === $omit && ($option === 0 || $optionName !== null)) {
                unset($quantities[$id], $options[$id]);
                continue;
            }
            if (($option !== 0 && $optionName === null) || ($quantity !== 0 && $product['options'] !== [] && $optionName === null)) {
                $problemIds[] = $id;
                unset($options[$id]);
                continue;
            }
            if ($quantity === 0) {
                continue;
            }
            // Approved variants inherit the approved product price. Validate the
            // chosen option first, and never fetch a newer private draft price.
            [$dollars, $cents] = explode('.', UsdAmount::decimal($product['price']));
            // A nonnegative decimal(10,2) times at most 99 × 50 fits 64-bit integer cents.
            $line = ((int)$dollars * 100 + (int)$cents) * $quantity;
            $subtotal += $line;
            $lines[] = ['id'=>$id, 'name'=>$product['name'], 'quantity'=>$quantity, 'option'=>$optionName, 'amount'=>self::decimal($line)];
        }
        return ['quantities'=>$quantities, 'options'=>$options, 'problemIds'=>$problemIds,
            'lines'=>$problemIds === [] ? $lines : [],
            'subtotal'=>$lines !== [] && $problemIds === [] ? self::decimal($subtotal) : null];
    }

    /**
     * @param array<int,true> $byId
     * @return array<int,int>
     */
    private static function numbers(mixed $raw, array $byId, int $digits): array
    {
        if ($raw === null) {
            return [];
        }
        if (!is_array($raw) || count($raw) > count($byId)) {
            throw new InvalidArgumentException('Use only products listed in this catalog.');
        }
        $values = [];
        foreach (array_keys($raw) as $id) {
            if (!is_int($id) || !isset($byId[$id]) || !is_string($raw[$id])) {
                throw new InvalidArgumentException('Use only products listed in this catalog.');
            }
            $value = $raw[$id];
            if ($value === '' || $value === '0') {
                continue;
            }
            if (preg_match('/\A[1-9][0-9]{0,' . ($digits - 1) . '}\z/D', $value) !== 1
                || ($number = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]])) === false) {
                throw new InvalidArgumentException('Use whole quantities from 1 to 99 and options from this catalog.');
            }
            $values[$id] = $number;
        }
        return $values;
    }

    /** @param list<array{id:int,name:string,quantity:int,option:?string,amount:string}> $lines */
    public static function estimateText(string $site, array $lines, string $subtotal): string
    {
        $lineText = static fn(string $value): string => trim(preg_replace('/[\x00-\x1f\x7f]+/', ' ', $value) ?? '');
        $text = ['Shopping estimate', 'Catalog: ' . $lineText($site), ''];
        foreach ($lines as $line) {
            $text[] = 'Item: ' . $lineText($line['name']);
            $text[] = 'Quantity: ' . $line['quantity'];
            if ($line['option'] !== null) {
                $text[] = 'Option: ' . $lineText($line['option']);
            }
            $text[] = 'Amount: ' . $line['amount'] . ' USD';
            $text[] = '';
        }
        $text[] = 'Merchandise subtotal: ' . $subtotal . ' USD';
        $text[] = 'Estimate only. No order was placed or stock reserved. Tax and delivery are not included.';
        return implode("\n", $text) . "\n";
    }

    private static function decimal(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string)($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
