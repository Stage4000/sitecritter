<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;
use RuntimeException;
use ZipArchive;

/**
 * First-party project archive assembler. The caller must supply one fenced,
 * already projected owner snapshot; this is never a customer download route.
 *
 * @psalm-api Internal to the draft package pipeline.
 */
final class BuilderProjectDraftPackageWriter
{
    /**
     * @param array<string,string> $members Bytes for the exact validated data/image members.
     * @return non-empty-string Native ZIP bytes. No durable file is left behind.
     */
    public static function write(string $manifest, array $members): string
    {
        $inventory = BuilderProjectManifest::inspect($manifest);
        if ($inventory['missing_routes'] !== [] || $inventory['missing_assets'] !== []) {
            throw new DomainException('A generated Builder project may not name unavailable routes or images.');
        }
        $data = ['project.json' => $manifest];
        foreach ([$inventory['pages'], $inventory['assets']] as $items) {
            foreach ($items as $item) {
                $path = $item['file'];
                $bytes = $members[$path] ?? null;
                if (!is_string($bytes) || strlen($bytes) !== $item['bytes'] || !hash_equals($item['sha256'],hash('sha256', $bytes))) {
                    throw new DomainException('The projected Builder project contents changed. Capture the saved draft again.');
                }
                $data[$path] = $bytes;
                unset($members[$path]);
            }
        }
        if ($members !== []) {
            throw new DomainException('Unexpected data cannot be added to a Builder project.');
        }

        // ZipArchive creates a sibling temporary file before replacing the
        // final archive. The containing directory must also be private.
        $directory = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'sc-project-' . bin2hex(random_bytes(16));
        if (!mkdir($directory, 0700)) {
            throw new RuntimeException('Private Builder project staging is unavailable.');
        }
        $zip = new ZipArchive();
        $path = $directory . DIRECTORY_SEPARATOR . 'draft.sitecritter';
        $open = false;
        try {
            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
                throw new RuntimeException('The Builder project could not be staged.');
            }
            $open = true;
            foreach ($data as $name => $bytes) {
                if (!$zip->addFromString($name, $bytes) || !$zip->setCompressionName($name, ZipArchive::CM_STORE)
                    || !$zip->setMtimeName($name, 946684800)) {
                    throw new RuntimeException('The Builder project could not be staged.');
                }
            }
            if (!$zip->close()) {
                throw new RuntimeException('The Builder project could not be finalized.');
            }
            $open = false;
            if ($zip->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
                throw new RuntimeException('The staged Builder project could not be verified.');
            }
            $open = true;
            BuilderProjectArchive::inspect($zip, true);
            $zip->close();
            $open = false;
            $output = file_get_contents($path, false, null, 0, BuilderProjectManifest::MAX_DECLARED_BYTES + 65536);
            if (!is_string($output) || $output === '' || strlen($output) >= BuilderProjectManifest::MAX_DECLARED_BYTES + 65536) {
                throw new RuntimeException('The verified Builder project was not readable within its size budget.');
            }
            return $output;
        } finally {
            if ($open) { $zip->close(); }
            if (is_file($path)) { unlink($path); }
            rmdir($directory);
        }
    }
}
