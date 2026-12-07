<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/** Calculates a visitor's reading list from one immutable approved catalog; never saves or orders it. */
final class StoreCatalogShoppingList
{
    /**
     * @param list<array<string,mixed>> $products validated public snapshot only
     * @return array{quantities:array<int,int>,options:array<int,int>,problemIds:list<int>,lines:list<array{name:string,quantity:int,option:?string,amount:string}>,subtotal:?string}
     */
    public static function calculate(array $products, mixed $rawQuantities, mixed $rawOptions): array
    {
        $byId = array_column($products, null, 'id');
        $quantities = self::numbers($rawQuantities, $byId, 2);
        $options = self::numbers($rawOptions, $byId, 19);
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
            $lines[] = ['name'=>$product['name'], 'quantity'=>$quantity, 'option'=>$optionName, 'amount'=>self::decimal($line)];
        }
        return ['quantities'=>$quantities, 'options'=>$options, 'problemIds'=>$problemIds,
            'lines'=>$problemIds === [] ? $lines : [],
            'subtotal'=>$lines !== [] && $problemIds === [] ? self::decimal($subtotal) : null];
    }

    /**
     * @param array<int,array<string,mixed>> $byId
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
        foreach ($raw as $id => $value) {
            if (!is_int($id) || !isset($byId[$id]) || !is_string($value)) {
                throw new InvalidArgumentException('Use only products listed in this catalog.');
            }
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

    private static function decimal(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string)($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
