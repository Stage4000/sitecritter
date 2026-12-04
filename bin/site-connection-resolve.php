<?php

declare(strict_types=1);

// Fixed child entry point: no app bootstrap, environment config, database or host writes.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$args = $argv ?? [];
$hostname = $args[1] ?? '';
if (count($args) !== 2 || strlen($hostname) > 253
    || preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}\z/D', $hostname) !== 1) { exit(2); }
$addresses = []; $seen = []; $queue = [[$hostname, []]]; $ok = true;
while ($queue !== []) {
    [$name, $ancestors] = array_shift($queue);
    if (in_array($name, $ancestors, true)) { $ok = false; break; }
    if (isset($seen[$name])) { continue; }
    if (count($seen) >= 5) { $ok = false; break; }
    $seen[$name] = true;
    $records = @dns_get_record($name, DNS_A | DNS_AAAA | DNS_CNAME);
    if (!is_array($records)) { $ok = false; break; }
    foreach ($records as $record) {
        $address = $record['type'] === 'A' ? ($record['ip'] ?? null) : ($record['type'] === 'AAAA' ? ($record['ipv6'] ?? null) : null);
        if (is_string($address)) { $addresses[$address] = $address; }
        if (($record['type'] ?? null) === 'CNAME' && is_string($record['target'] ?? null)) {
            $target = strtolower(rtrim($record['target'], '.'));
            if (strlen($target) <= 253 && preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}\z/D', $target) === 1) { $queue[] = [$target, [...$ancestors, $name]]; }
        }
        if (count($addresses) > 8) { break 2; }
    }
}
echo json_encode(['ok' => $ok, 'addresses' => array_values($addresses)], JSON_THROW_ON_ERROR);
