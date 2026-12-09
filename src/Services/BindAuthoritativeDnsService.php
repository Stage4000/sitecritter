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

        $reloadCommand = trim((string) ($this->config['bind_reload_command'] ?? 'rndc reload ' . $zoneName));
        if ($reloadCommand === '') {
            throw new RuntimeException('Configure the BIND reload command before publishing authoritative DNS.');
        }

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
            null,
            trim((string) ($this->config['soa_mname'] ?? '')),
            trim((string) ($this->config['soa_rname'] ?? ''))
        );

        $commandStdout = BindZoneFilePublication::publish($zoneFile, $zoneContent, function () use ($reloadCommand): string {
            $result = $this->executeCommand($reloadCommand);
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
        ];
    }

    /**
     * @return array{exit_code: int, stdout: string, stderr: string}
     */
    private function executeCommand(string $command): array
    {
        if ($this->commandRunner !== null) {
            $result = ($this->commandRunner)($command);

            if (!is_array($result)) {
                throw new RuntimeException('DNS command runner must return an array result.');
            }

            return [
                'exit_code' => (int) ($result['exit_code'] ?? 1),
                'stdout' => (string) ($result['stdout'] ?? ''),
                'stderr' => (string) ($result['stderr'] ?? ''),
            ];
        }

        if (!function_exists('proc_open')) {
            $stdout = [];
            $exitCode = 1;
            @exec($command . ' 2>&1', $stdout, $exitCode);

            return [
                'exit_code' => $exitCode,
                'stdout' => implode("\n", $stdout),
                'stderr' => '',
            ];
        }

        $descriptors = [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $process = @proc_open($command, $descriptors, $pipes);

        if (!is_resource($process)) {
            throw new RuntimeException('Failed to execute DNS command.');
        }

        $stdout = stream_get_contents($pipes[1]) ?: '';
        fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]) ?: '';
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        return [
            'exit_code' => $exitCode,
            'stdout' => $stdout,
            'stderr' => $stderr,
        ];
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
