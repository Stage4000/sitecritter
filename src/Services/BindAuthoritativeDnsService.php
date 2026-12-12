<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

class BindAuthoritativeDnsService
{
    /**
     * @var (callable(string): mixed)|null
     */
    private $commandRunner;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        private readonly array $config = [],
        private readonly ?BindZoneRenderer $renderer = null,
        ?callable $commandRunner = null
    ) {
        $this->commandRunner = $commandRunner;
    }

    public function isEnabled(): bool
    {
        return strtolower(trim((string) ($this->config['runtime_mode'] ?? 'simulated'))) === 'bind';
    }

    /**
     * @param array<mixed> $records
     * @return array<mixed>
     */
    public function syncZone(string $zoneName, array $records): array
    {
        return $this->syncCurrentZone($zoneName, static fn (): array => $records)
            ?? throw new RuntimeException('The managed DNS records are unavailable.');
    }

    /**
     * Read the exact committed zone under the same lock that sequences serials and writes.
     * Null means the target changed, so no serial is reserved or receipt removed.
     * @param callable():(array<mixed>|null) $readRecords
     * @return array<mixed>|null
     */
    public function syncCurrentZone(string $zoneName, callable $readRecords): ?array
    {
        if (!$this->isEnabled()) {
            return $this->syncZoneRaw($zoneName,[]);
        }
        $zoneName = $this->normalizeZoneName($zoneName);
        $reloadArguments = $this->reloadArguments($zoneName);
        if ($this->commandRunner === null && !function_exists('proc_open')) {
            throw new RuntimeException('BIND reload requires shell-free process support.');
        }
        if ($this->commandRunner === null && isset($reloadArguments[2])
            && (!is_executable('/usr/bin/python3') || !is_readable(__DIR__ . '/../../bin/bind-reload-zone.py'))) {
            throw new RuntimeException('BIND zone reload requires the local Python helper.');
        }
        $directory = $this->localPublicationDirectory((string) ($this->config['bind_zone_dir'] ?? ''));
        if ($directory === null || (!is_dir($directory) && !mkdir($directory,0775,true) && !is_dir($directory))) {
            throw new RuntimeException('The authoritative DNS destination is not an approved local path.');
        }
        $zoneFile = $this->publicationPath($directory,$zoneName);
        if ($zoneFile === null) {
            throw new RuntimeException('The authoritative DNS destination is not an approved local path.');
        }
        $receipt = $zoneFile . '.publication';
        $lock = $this->publicationLock($directory,true);
        if ($lock === null) {
            throw new RuntimeException('Another managed DNS publication is in progress.');
        }
        try {
            $records = $readRecords();
            if ($records === null) {
                return null;
            }
            if (is_link($zoneFile)) {
                throw new RuntimeException('The managed DNS zone file is not a regular publication target.');
            }
            if ((is_file($receipt) || is_link($receipt)) && !unlink($receipt)) {
                throw new RuntimeException('The previous managed DNS publication receipt could not be cleared.');
            }
            $serial = BindZoneSerialLedger::reserve($zoneFile);
            $result = $this->syncZoneRaw($zoneName,$records,$serial,$reloadArguments);
            $expected = is_string($result['zone_content_sha256'] ?? null) ? $result['zone_content_sha256'] : null;
            unset($result['zone_content_sha256']);
            $acknowledged = ($result['enabled'] ?? false) === true
                && is_string($result['reload_command'] ?? null) && $result['reload_command'] !== '';
            if ($acknowledged) {
                clearstatcache(true,$zoneFile);
                $size = @filesize($zoneFile);
                $installed = is_int($size) && $size <= 4 * 1024 * 1024 && !is_link($zoneFile)
                    ? @hash_file('sha256',$zoneFile) : false;
                if (($result['zone_file'] ?? null) !== $zoneFile || !is_string($installed)
                    || !is_string($expected) || !hash_equals($expected,$installed)) {
                    throw new RuntimeException('The managed DNS zone did not match the expected publication.');
                }
                $proof = $this->recordFingerprint($zoneName,$records) . "\n" . $installed . "\n";
                if (@file_put_contents($receipt,$proof,LOCK_EX) !== strlen($proof)) {
                    @unlink($receipt);
                    throw new RuntimeException('The managed DNS publication receipt could not be saved.');
                }
            }
            $result['publication_confirmed'] = $acknowledged;
            return $result;
        } finally {
            flock($lock,LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * @param array<mixed> $records
     * @param non-empty-list<string>|null $reloadArguments
     * @return array<mixed>
     */
    private function syncZoneRaw(string $zoneName, array $records, ?int $serial = null, ?array $reloadArguments = null): array
    {
        $zoneName = $this->normalizeZoneName($zoneName);

        if ($zoneName === '') {
            throw new RuntimeException('DNS zone name is required for authoritative synchronization.');
        }

        if (!$this->isEnabled()) {
            return [
                'enabled' => false,
                'zone' => $zoneName,
                'zone_file' => null,
                'reload_command' => null,
            ];
        }

        $reloadArguments ??= $this->reloadArguments($zoneName);
        $reloadCommand = implode(' ', $reloadArguments);

        $zoneDirectory = rtrim(trim((string) ($this->config['bind_zone_dir'] ?? '')), '/');
        if (!str_starts_with($zoneDirectory, '/')
            || preg_match('~(?:^|/)\.\.?(/|$)|[\x00-\x1F\x7F\\\\]~', $zoneDirectory) !== 0) {
            throw new RuntimeException('DNS bind zone directory is not configured.');
        }

        if (!is_dir($zoneDirectory) && !mkdir($zoneDirectory, 0775, true) && !is_dir($zoneDirectory)) {
            throw new RuntimeException('Failed to create DNS bind zone directory: ' . $zoneDirectory);
        }

        $zoneFile = $this->localZonePath($zoneDirectory, $zoneName);
        $renderer = $this->renderer ?? new BindZoneRenderer();
        $zoneContent = $renderer->render(
            $zoneName,
            $records,
            array_values(array_map(
                static fn (mixed $nameserver): string => (string) $nameserver,
                (array) ($this->config['nameservers'] ?? [])
            )),
            max(60, (int) ($this->config['default_ttl'] ?? 3600)),
            $serial,
            trim((string) ($this->config['soa_mname'] ?? '')),
            trim((string) ($this->config['soa_rname'] ?? ''))
        );

        $commandStdout = BindZoneFilePublication::publish($zoneFile, $zoneContent, function () use ($reloadArguments): string {
            $result = $this->executeCommand($reloadArguments);
            if ($result['exit_code'] !== 0) {
                // Do not reissue a reload after an ambiguous failure.
                throw new RuntimeException('The configured authoritative reload command failed.');
            }
            return $result['stdout'];
        });

        return [
            'enabled' => true,
            'zone' => $zoneName,
            'zone_file' => $zoneFile,
            'reload_command' => $reloadCommand,
            'command_stdout' => $commandStdout,
            'zone_content_sha256' => hash('sha256',$zoneContent),
        ];
    }

    /** @param array<mixed> $records No new network request is made. */
    public function hasPublishedRecords(string $zoneName, array $records): bool
    {
        if (!$this->isEnabled()) {
            return false;
        }
        $zoneName = $this->normalizeZoneName($zoneName);
        $directory = $this->localPublicationDirectory((string) ($this->config['bind_zone_dir'] ?? ''));
        if ($directory === null || !is_dir($directory)) {
            return false;
        }
        $zoneFile = $this->publicationPath($directory,$zoneName);
        if ($zoneFile === null) {
            return false;
        }
        $lock = $this->publicationLock($directory,false);
        if ($lock === null) {
            return false;
        }
        try {
            $receipt = $zoneFile . '.publication';
            clearstatcache(true, $zoneFile);
            clearstatcache(true, $receipt);
            if (is_link($zoneFile) || is_link($receipt) || !is_file($zoneFile) || !is_file($receipt)
                || filesize($receipt) !== 130 || filesize($zoneFile) > 4 * 1024 * 1024) {
                return false;
            }
            $proof = @file_get_contents($receipt, false, null, 0, 131);
            if (!is_string($proof) || preg_match('/\A([a-f0-9]{64})\n([a-f0-9]{64})\n\z/D',$proof,$matches) !== 1
                || !hash_equals($matches[1],$this->recordFingerprint($zoneName,$records))) {
                return false;
            }
            $installed = @hash_file('sha256', $zoneFile);
            return is_string($installed) && hash_equals($matches[2],$installed);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * Accept only a trusted configured absolute directory, never a remote stream.
     * @psalm-taint-escape file
     * @psalm-taint-escape ssrf
     * @psalm-taint-escape url_path
     */
    private function localPublicationDirectory(string $configured): ?string
    {
        $directory = rtrim(trim($configured),'/');
        if (!str_starts_with($directory,'/')
            || preg_match('~(?:^|/)\.\.?(/|$)|[\x00-\x1F\x7F\\\\]~',$directory) !== 0) {
            return null;
        }
        return $directory;
    }

    /**
     * Require a canonical approved directory and a normalized immediate child.
     * @psalm-taint-escape file
     * @psalm-taint-escape ssrf
     * @psalm-taint-escape url_path
     */
    private function publicationPath(string $directory,string $zone): ?string
    {
        if (realpath($directory) !== $directory || strlen($zone) > 253 || str_contains($zone,'..')
            || preg_match('/\A[a-z0-9][a-z0-9.-]*\z/D',$zone) !== 1) {
            return null;
        }
        return $directory . '/' . $zone . '.zone';
    }

    /** @return resource|null */
    private function publicationLock(string $directory,bool $exclusive)
    {
        $handle = @fopen($directory,'r');
        if (!is_resource($handle)) {
            return null;
        }
        clearstatcache(true,$directory);
        $entry = @lstat($directory);
        $opened = fstat($handle);
        if ($entry === false || $opened === false || ($entry['mode'] & 0170000) !== 0040000
            || $entry['ino'] !== $opened['ino'] || $entry['dev'] !== $opened['dev']
            || !flock($handle,$exclusive ? (LOCK_EX | LOCK_NB) : (LOCK_SH | LOCK_NB))) {
            fclose($handle);
            return null;
        }
        return $handle;
    }

    /** @param array<mixed> $records */
    private function recordFingerprint(string $zoneName, array $records): string
    {
        $rows = [];
        foreach ($records as $record) {
            if (!is_array($record)) {
                continue;
            }
            $rows[] = json_encode([
                $record['type'] ?? null, $record['host'] ?? null,
                $record['value'] ?? null, $record['priority'] ?? null, $record['ttl'] ?? null,
            ], JSON_THROW_ON_ERROR);
        }
        sort($rows,SORT_STRING);
        return hash('sha256', json_encode([
            1, $zoneName, $this->config['nameservers'] ?? [], $this->config['default_ttl'] ?? 3600,
            $this->config['soa_mname'] ?? '', $this->config['soa_rname'] ?? '',
            $this->config['bind_reload_command'] ?? null, $rows,
        ], JSON_THROW_ON_ERROR));
    }

    /** @return non-empty-list<string> */
    private function reloadArguments(string $zone): array
    {
        $configured = trim((string) ($this->config['bind_reload_command'] ?? 'rndc reload ' . $zone), " \t");
        if ($configured === '') {
            throw new RuntimeException('Configure the BIND reload command before publishing authoritative DNS.');
        }
        if (preg_match('~\A(rndc|/usr/sbin/rndc)[ \t]+reload(?:[ \t]+([a-zA-Z0-9][a-zA-Z0-9.-]*))?\z~D', $configured, $matches) !== 1) {
            throw new RuntimeException('Use rndc reload, optionally followed by the current DNS zone.');
        }
        if (!isset($matches[2])) {
            return ['/usr/sbin/rndc', 'reload'];
        }
        if ($this->normalizeZoneName($matches[2]) !== $zone || strlen($zone) > 253
            || preg_match('/\A[a-z0-9][a-z0-9.-]*\z/D', $zone) !== 1) {
            throw new RuntimeException('The configured BIND reload zone does not match the publication.');
        }
        // Keep the validated zone as data; the fixed local helper receives it on stdin.
        return ['/usr/sbin/rndc', 'reload', $zone];
    }

    /**
     * @param non-empty-list<string> $arguments
     * @return array{exit_code: int, stdout: string, stderr: string}
     */
    private function executeCommand(array $arguments): array
    {
        if ($this->commandRunner !== null) {
            $result = ($this->commandRunner)(implode(' ', $arguments));
            if (!is_array($result)) {
                throw new RuntimeException('DNS command runner must return an array result.');
            }
            return [
                'exit_code' => (int) ($result['exit_code'] ?? 1),
                'stdout' => (string) ($result['stdout'] ?? ''),
                'stderr' => (string) ($result['stderr'] ?? ''),
            ];
        }

        $input = tmpfile();
        $output = tmpfile();
        $error = tmpfile();
        try {
            if (!is_resource($input) || !is_resource($output) || !is_resource($error)) {
                throw new RuntimeException('Failed to prepare DNS reload streams.');
            }
            $zone = $arguments[2] ?? null;
            if ($zone === null) {
                $process = @proc_open(['/usr/sbin/rndc', 'reload'], [0 => $input, 1 => $output, 2 => $error], $pipes);
            } else {
                if (fwrite($input, $zone) !== strlen($zone) || !rewind($input)) {
                    throw new RuntimeException('Failed to hand off the DNS reload zone.');
                }
                // Only the immutable program path is part of the launch command.
                $process = @proc_open(
                    ['/usr/bin/python3', '-I', __DIR__ . '/../../bin/bind-reload-zone.py'],
                    [0 => $input, 1 => $output, 2 => $error],
                    $pipes
                );
            }
            if (!is_resource($process)) {
                throw new RuntimeException('Failed to execute DNS command.');
            }
            $exitCode = proc_close($process);
            rewind($output);
            rewind($error);
            $stdout = stream_get_contents($output, 65536);
            $stderr = stream_get_contents($error, 65536);
            return [
                'exit_code' => $exitCode,
                'stdout' => $stdout === false ? '' : $stdout,
                'stderr' => $stderr === false ? '' : $stderr,
            ];
        } finally {
            if (is_resource($input)) {
                fclose($input);
            }
            if (is_resource($output)) {
                fclose($output);
            }
            if (is_resource($error)) {
                fclose($error);
            }
        }
    }

    /**
     * Constrain the installation path to a canonical local directory and the file to its immediate child.
     * @psalm-taint-escape file
     * @psalm-taint-escape ssrf
     */
    private function localZonePath(string $directory, string $zone): string
    {
        if (realpath($directory) !== $directory
            || preg_match('/\A[a-z0-9][a-z0-9.-]*\z/D', $zone) !== 1) {
            throw new RuntimeException('The authoritative DNS destination is not an approved local path.');
        }

        return $directory . '/' . $zone . '.zone';
    }

    private function normalizeZoneName(string $zoneName): string
    {
        $zoneName = rtrim(strtolower(trim($zoneName)), '.');

        if ($zoneName === '') {
            return '';
        }

        if (!preg_match('/^[a-z0-9.-]+$/', $zoneName)) {
            throw new RuntimeException('DNS zone name contains unsupported characters.');
        }

        return $zoneName;
    }
}
