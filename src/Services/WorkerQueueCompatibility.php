<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

/** @psalm-api Invoked by the explicit operator CLI. */
final class WorkerQueueCompatibility
{
    /** @return list<string> */
    public static function jobTypes(string $source): array
    {
        $tokens = array_values(array_filter(token_get_all($source, TOKEN_PARSE),
            static fn (array|string $t): bool => !is_array($t) || !in_array($t[0], [T_WHITESPACE,T_COMMENT,T_DOC_COMMENT], true)));
        $text = array_map(static fn (array|string $t): string => is_array($t) ? $t[1] : $t, $tokens);
        $types = [];
        $found = false;
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_SWITCH
                || array_slice($text, $i + 1, 7) !== ['(', '$job', '[', "'type'", ']', ')', '{']) {
                continue;
            }
            if ($found) {
                throw new RuntimeException('More than one worker job dispatch was found.');
            }
            $found = true;
            $default = false;
            $depth = 1;
            for ($j = $i + 8; $j < $count && $depth > 0; $j++) {
                $t = $tokens[$j];
                if ($t === '{') { $depth++; }
                if ($t === '}') { $depth--; }
                if ($depth !== 1 || !is_array($t)) { continue; }
                if ($t[0] === T_DEFAULT) { $default = true; }
                if ($t[0] !== T_CASE) { continue; }
                $label = $tokens[$j + 1] ?? null;
                if (!is_array($label) || $label[0] !== T_CONSTANT_ENCAPSED_STRING
                    || preg_match("/\\A'([a-z][a-z0-9_]*(?:\\.[a-z][a-z0-9_]*)+)'\\z/D", $label[1], $matches) !== 1
                    || ($tokens[$j + 2] ?? null) !== ':' || isset($types[$matches[1]])) {
                    throw new RuntimeException('Worker job dispatch is not a unique literal list.');
                }
                $types[$matches[1]] = true;
            }
            if ($depth !== 0 || !$default) {
                throw new RuntimeException('Worker job dispatch is incomplete.');
            }
        }
        if ($types === []) {
            throw new RuntimeException('No supported worker job dispatch was found.');
        }
        return array_keys($types);
    }

    /**
     * @param list<string> $known
     * @param list<string> $supported
     * @return array{compatible:bool,running:int,unsupported_queued:int,unknown_queued:int,types:array<string,int>}
     */
    public static function inspect(PDO $pdo, array $known, array $supported): array
    {
        $result = $pdo->query("SELECT HEX(type) AS type_hex, status, COUNT(*) AS total FROM jobs
            WHERE status IN ('queued', 'running') GROUP BY HEX(type), status");
        if ($result === false) {
            throw new RuntimeException('Queue could not be read.');
        }
        $running = 0;
        $unsupported = 0;
        $unknown = 0;
        $types = [];
        while (($row = $result->fetch(PDO::FETCH_ASSOC)) !== false) {
            if ($row['status'] === 'running') {
                $running += (int) $row['total'];
                continue;
            }
            $type = hex2bin((string) $row['type_hex']);
            if (in_array($type, $supported, true)) { continue; }
            $unsupported += (int) $row['total'];
            if (!is_string($type) || !in_array($type, $known, true)) {
                $unknown += (int) $row['total'];
                continue;
            }
            $types[$type] = ($types[$type] ?? 0) + (int) $row['total'];
        }
        ksort($types);
        return ['compatible'=>$running === 0 && $unsupported === 0, 'running'=>$running,
            'unsupported_queued'=>$unsupported, 'unknown_queued'=>$unknown, 'types'=>$types];
    }
}
