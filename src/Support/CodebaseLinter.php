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
                    'success' => false,
                    'relative_path' => $relativePath,
                    'output' => 'Unable to find a bash executable for shell script linting.',
                ];
            }

            return $this->runLintCommand([$this->bashBinary, '-n', $path], $relativePath);
        }

        throw new RuntimeException('Unsupported lint target type: ' . $type);
    }

    public function run(): array
    {
        $results = [];

        foreach ($this->discoverTargets() as $target) {
            $results[] = $this->lintTarget($target);
        }

        return $results;
    }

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
        foreach (['/usr/bin/bash', '/bin/bash'] as $candidate) {
            if (is_file($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
