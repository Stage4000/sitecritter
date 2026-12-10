<?php
declare(strict_types=1);

namespace App\Support;

use DomainException;

/** Reject ambiguous object fields after the caller has validated JSON syntax and size. */
final class UniqueJsonObjectKeys
{
    public static function requireUnique(string $json): void
    {
        $objects = [];
        $length = strlen($json);
        for ($i = 0; $i < $length; ++$i) {
            if ($json[$i] === '{') { $objects[] = []; continue; }
            if ($json[$i] === '}') { array_pop($objects); continue; }
            if ($json[$i] !== '"') { continue; }
            $start = $i++;
            while ($i < $length && $json[$i] !== '"') {
                $i += $json[$i] === '\\' ? 2 : 1;
            }
            $next = $i + 1;
            while ($next < $length && in_array($json[$next], [' ', "\t", "\r", "\n"], true)) { ++$next; }
            if ($next >= $length || $json[$next] !== ':') { continue; }
            /** @var mixed $key */
            $key = json_decode(substr($json, $start, $i - $start + 1), false, 2, JSON_THROW_ON_ERROR);
            $scope = count($objects) - 1;
            if (!is_string($key) || !isset($objects[$scope])) {
                throw new DomainException('The JSON object fields could not be checked.');
            }
            // Start with a nonnumeric byte to avoid PHP array-key coercion.
            $key = ':' . $key;
            if (isset($objects[$scope][$key])) {
                throw new DomainException('A JSON object repeats a field.');
            }
            $objects[$scope][$key] = true;
        }
    }
}
