<?php

declare(strict_types=1);

namespace App\Services;

use Throwable;

/** A separately bounded OS DNS lookup; only a trusted executable and fixed local child script may be injected. */
final class SiteConnectionResolver
{
    public function __construct(private readonly ?string $child = null, private readonly ?string $php = null) {}

    /** @return array{state:string,reason:string,addresses:list<string>} */
    public function resolve(string $hostname): array
    {
        $failure = static fn (string $reason): array => ['state' => 'unavailable', 'reason' => $reason, 'addresses' => []];
        if (!SiteConnectionAddress::hostname($hostname)) { return $failure('dns_error'); }
        if (!function_exists('proc_open')) { return $failure('dns_unavailable'); }
        $process = @proc_open([$this->php ?? PHP_BINDIR . '/php', $this->child ?? dirname(__DIR__, 2) . '/bin/site-connection-resolve.php', $hostname],
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) { return $failure('dns_unavailable'); }
        fclose($pipes[0]); stream_set_blocking($pipes[1], false); stream_set_blocking($pipes[2], false);
        $stdout = ''; $stderr = ''; $deadline = hrtime(true) + 3000000000; $exit = -1;
        try {
            do {
                $stdout .= stream_get_contents($pipes[1], 4097 - strlen($stdout));
                $stderr .= stream_get_contents($pipes[2], 1025 - strlen($stderr));
                if (strlen($stdout) > 4096 || strlen($stderr) > 1024) { return $failure('dns_error'); }
                $status = proc_get_status($process);
                if (!$status['running']) {
                    $exit = $status['exitcode'];
                    $stdout .= stream_get_contents($pipes[1], 4097 - strlen($stdout));
                    $stderr .= stream_get_contents($pipes[2], 1025 - strlen($stderr));
                    break;
                }
                if (hrtime(true) >= $deadline) { return $failure('dns_timeout'); }
                $read = [$pipes[1], $pipes[2]]; $write = null; $except = null;
                @stream_select($read, $write, $except, 0, 20000);
            } while (true);
        } finally {
            $status = proc_get_status($process);
            if ($status['running']) { proc_terminate($process, 9); }
            fclose($pipes[1]); fclose($pipes[2]); proc_close($process);
        }
        if ($exit !== 0 || $stderr !== '' || strlen($stdout) > 4096) { return $failure('dns_error'); }
        try { $result = json_decode($stdout, true, 8, JSON_THROW_ON_ERROR); }
        catch (Throwable) { return $failure('dns_error'); }
        if (!is_array($result) || array_keys($result) !== ['ok', 'addresses'] || !is_bool($result['ok'])
            || !$result['ok'] || !is_array($result['addresses']) || !array_is_list($result['addresses'])) { return $failure('dns_error'); }
        $addresses = [];
        foreach ($result['addresses'] as $address) {
            if (!is_string($address) || ($canonical = SiteConnectionAddress::canonical($address)) === null) { return $failure('dns_error'); }
            $addresses[$canonical] = $canonical;
        }
        $addresses = array_values($addresses);
        if (count($addresses) > 8) { return ['state' => 'failed', 'reason' => 'too_many_addresses', 'addresses' => []]; }
        if ($addresses === []) { return ['state' => 'failed', 'reason' => 'no_addresses', 'addresses' => []]; }
        foreach ($addresses as $address) {
            if (!SiteConnectionAddress::isPublic($address)) { return ['state' => 'failed', 'reason' => 'unsafe_address', 'addresses' => []]; }
        }
        usort($addresses, static fn (string $left, string $right): int =>
            (str_contains($left, ':') <=> str_contains($right, ':')) ?: strcmp($left, $right));
        return ['state' => 'passed', 'reason' => 'public_addresses', 'addresses' => $addresses];
    }
}
