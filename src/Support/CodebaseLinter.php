<?php

declare(strict_types=1);

namespace App\Support;

use FilesystemIterator;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

class CodebaseLinter
{
    private readonly string $rootPath;

    private readonly string $phpBinary;

    private readonly ?string $bashBinary;

    public function __construct(string $rootPath, ?string $phpBinary = null, ?string $bashBinary = null)
    {
        $this->rootPath = rtrim($rootPath, '/\\');
        $this->phpBinary = $phpBinary ?: PHP_BINARY;
        $this->bashBinary = $bashBinary ?? $this->detectBashBinary();
    }

    /**
     * @return list<array{type:'php'|'shell',path:string,relative_path:string}>
     */
    public function discoverTargets(): array
    {
        $targets = [];
        $directory = new RecursiveDirectoryIterator($this->rootPath, FilesystemIterator::SKIP_DOTS);
        $filter = new RecursiveCallbackFilterIterator(
            $directory,
            static function (SplFileInfo $current): bool {
                return !$current->isDir() || $current->getFilename() !== '.git';
            }
        );
        $iterator = new RecursiveIteratorIterator($filter);

        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }

            $path = $file->getPathname();
            $relativePath = ltrim(substr($path, strlen($this->rootPath)), '/\\');
            $relativePath = str_replace('\\', '/', $relativePath);
            $extension = strtolower($file->getExtension());

            if ($extension === 'php') {
                $targets[] = [
                    'type' => 'php',
                    'path' => $path,
                    'relative_path' => $relativePath,
                ];
                continue;
            }

            if ($extension === 'sh') {
                $targets[] = [
                    'type' => 'shell',
                    'path' => $path,
                    'relative_path' => $relativePath,
                ];
            }
        }

        usort(
            $targets,
            static fn (array $left, array $right): int => strcmp($left['relative_path'], $right['relative_path'])
        );

        return $targets;
    }

    /**
     * @param array<mixed> $target
     * @return array<mixed>
     */
    public function lintTarget(array $target): array
    {
        $type = (string) ($target['type'] ?? '');
        $path = (string) ($target['path'] ?? '');
        $relativePath = (string) ($target['relative_path'] ?? basename($path));

        if ($type === 'php') {
            return $this->runLintCommand([$this->phpBinary, '-l', $path], $relativePath);
        }

        if ($type === 'shell') {
            if ($this->bashBinary === null) {
                return [
                    'success' => true,
                    'relative_path' => $relativePath,
                    'output' => 'Skipped shell lint because no bash executable is available in this environment.',
                ];
            }

            return $this->runLintCommand([$this->bashBinary, '-n', $path], $relativePath);
        }

        throw new RuntimeException('Unsupported lint target type: ' . $type);
    }

    /**
     * @return array<mixed>
     */
    public function run(): array
    {
        $targets = $this->discoverTargets();
        if (PHP_VERSION_ID < 80300 || $this->phpBinary !== PHP_BINARY) {
            return array_map($this->lintTarget(...), $targets);
        }

        // PHP 8.3+ syntax-checks multiple files per process. Preserve the
        // individual command and diagnostic for every file on a failed or
        // incomplete batch, and never infer a pass from exit status alone.
        $phpTargets = array_filter($targets, static fn (array $target): bool => $target['type'] === 'php');
        $batchResults = [];
        foreach (array_chunk($phpTargets, 48, true) as $chunk) {
            $paths = array_values(array_map(static fn (array $target): string => $target['path'], $chunk));
            if (array_sum(array_map(strlen(...), $paths)) > 12000) {
                continue; // Bound command length, including on Windows.
            }
            $expected = array_map(static fn (string $path): string => 'No syntax errors detected in ' . $path, $paths);
            $batch = $this->runLintCommand([$this->phpBinary, '-l', ...$paths], 'PHP lint batch');
            $lines = preg_split('/\r?\n/', (string) $batch['output']);
            if (!$batch['success'] || $lines !== $expected) {
                continue;
            }
            foreach ($chunk as $key => $target) {
                $batchResults[$key] = ['success'=>true, 'relative_path'=>$target['relative_path'],
                    'output'=>'No syntax errors detected in ' . $target['path']];
            }
        }

        $results = [];
        foreach ($targets as $key => $target) {
            $results[] = $batchResults[$key] ?? $this->lintTarget($target);
        }
        return $results;
    }

    /**
     * @param list<string> $command
     * @return array<mixed>
     */
    private function runLintCommand(array $command, string $relativePath): array
    {
        $process = proc_open(
            $command,
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes
        );

        if (!is_resource($process)) {
            throw new RuntimeException('Unable to start lint command for ' . $relativePath . '.');
        }

        fclose($pipes[0]);

        $stdout = stream_get_contents($pipes[1]);
        if ($stdout === false) {
            $stdout = 'Unable to read standard output from lint command.';
        }
        fclose($pipes[1]);

        $stderr = stream_get_contents($pipes[2]);
        if ($stderr === false) {
            $stderr = 'Unable to read standard error from lint command.';
        }
        fclose($pipes[2]);

        $status = proc_close($process);
        $output = trim((string) $stdout . (string) $stderr);

        return [
            'success' => $status === 0,
            'relative_path' => $relativePath,
            'output' => $output,
        ];
    }

    private function detectBashBinary(): ?string
    {
        $candidates = [
            '/usr/bin/bash',
            '/bin/bash',
            'C:\\Program Files\\Git\\bin\\bash.exe',
            'C:\\Program Files\\Git\\usr\\bin\\bash.exe',
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }

        $whereOutput = shell_exec('where bash 2>NUL');
        if (is_string($whereOutput) && trim($whereOutput) !== '') {
            $lines = preg_split('/\r\n|\n|\r/', trim($whereOutput)) ?: [];

            foreach ($lines as $line) {
                $candidate = trim($line);

                if ($candidate !== '' && is_file($candidate)) {
                    return $candidate;
                }
            }
        }

        return null;
    }
}
