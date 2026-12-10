<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;
use JsonException;
use stdClass;
use ZipArchive;

/**
 * Verifies exact, bounded member bytes in an already opened first-party project ZIP.
 * This is not a native page validator, access decision, extraction, or draft writer.
 *
 * @psalm-api Internal project ZIP admission boundary.
 */
final class BuilderProjectArchive
{
    /** @var int */
    private const MAX_COMPRESSED_MEMBERS = 17825792;
    /** @var int */
    private const STREAM_CHUNK_BYTES = 8192;

    /**
     * Inspect exact archive members; editable mode also checks the full draft
     * page schema before producing a nonmutating internal import preview.
     * @return array{manifest:array<string,mixed>,manifest_sha256:string,verified_entries:int,editable_pages?:list<array{route:string,title:string,blocks:list<array<string,mixed>>}>,draft_media?:array<string,array{bytes:string,mime:string,sha256:string}>}
     */
    public static function inspect(ZipArchive $zip, bool $editable = false, bool $captureSmall = false): array
    {
        $inventory = self::inventory($zip);
        $root = $inventory['project.json'] ?? null;
        if ($root === null || $root['size'] > BuilderProjectManifest::MAX_MANIFEST_BYTES) {
            throw new DomainException('The Builder project needs one bounded project.json manifest.');
        }
        $json = self::memberBytes($zip, $root['index'], $root['size']);
        $manifest = BuilderProjectManifest::inspect($json);
        if ($captureSmall && (!$editable || count($manifest['pages']) < 1 || count($manifest['pages']) > 2 || count($manifest['assets']) > 2)) {
            throw new DomainException('The first draft import supports one or two pages and at most two distinct images.');
        }

        $declared = ['project.json'=>true];
        foreach ($manifest['pages'] as $page) { $declared[$page['file']] = true; }
        foreach ($manifest['assets'] as $asset) { $declared[$asset['file']] = true; }
        if (array_diff_key($declared, $inventory) !== [] || array_diff_key($inventory, $declared) !== []) {
            throw new DomainException('The project ZIP has missing or undeclared members.');
        }

        if ($editable && ($manifest['missing_assets'] !== [] || $manifest['missing_routes'] !== [])) {
            throw new DomainException('The Builder project has unresolved page or image references; no editable preview was produced.');
        }
        if ($editable) {
            foreach (['name','footer_text','seo_title','seo_description'] as $field) {
                BuilderProjectDraftPage::text($manifest['site'][$field]);
            }
        }
        $editablePages = [];
        foreach ($manifest['pages'] as $page) {
            $bytes = self::verifyMember($zip, $inventory, $page['file'], $page['bytes'], $page['sha256']);
            if ($editable) {
                BuilderProjectDraftPage::text($page['seo_title']);
                BuilderProjectDraftPage::text($page['seo_description']);
                $editablePages[] = ['route'=>$page['route'],'title'=>BuilderProjectDraftPage::text($page['title']),
                    'blocks'=>BuilderProjectDraftPage::inspect($bytes,$page['asset_refs'],$page['route_refs'])];
                continue;
            }
            try {
                if (!json_decode($bytes, false, 48, JSON_THROW_ON_ERROR) instanceof stdClass) {
                    throw new DomainException('A Builder project page member is not a JSON object.');
                }
            } catch (JsonException) {
                throw new DomainException('A Builder project page member is not valid JSON.');
            }
        }
        $media = [];
        foreach ($manifest['assets'] as $asset) {
            $bytes = self::verifyMember($zip, $inventory, $asset['file'], $asset['bytes'], $asset['sha256']);
            try { $mime = WebsiteMedia::imageMime($bytes); }
            catch (DomainException) { throw new DomainException('A Builder project image does not match its declared type.'); }
            if ($mime !== $asset['mime']) {
                throw new DomainException('A Builder project image does not match its declared type.');
            }
            if ($captureSmall) { $media[$asset['id']] = ['bytes'=>$bytes,'mime'=>$asset['mime'],'sha256'=>$asset['sha256']]; }
        }

        $report = ['manifest'=>$manifest,'manifest_sha256'=>hash('sha256',$json),'verified_entries'=>count($inventory)];
        if ($captureSmall) { $report['draft_media'] = $media; }
        return $editable ? $report + ['editable_pages'=>$editablePages] : $report;
    }

    /**
     * Return counts only to the private upload preview. Titles, image files,
     * paths and untrusted project content are never reflected in the response.
     *
     * @return array{pages:int,images:int,protected:int,unavailable:int,links:int}
     */
    public static function editableSummary(ZipArchive $zip): array
    {
        return self::summarizeEditable(self::inspect($zip, true));
    }

    /**
     * @param array{manifest:array<string,mixed>,editable_pages?:list<array{route:string,title:string,blocks:list<array<string,mixed>>}>,...} $inspection
     * @return array{pages:int,images:int,protected:int,unavailable:int,links:int}
     */
    public static function summarizeEditable(array $inspection): array
    {
        $manifest = $inspection['manifest'];
        $omitted = $manifest['omitted'] ?? null;
        $assets = $manifest['assets'] ?? null;
        if (!is_array($omitted) || !is_array($assets) || !isset($inspection['editable_pages'])
            || !is_int($omitted['protected_pages'] ?? null) || !is_int($omitted['unavailable_media'] ?? null)
            || !is_int($omitted['unresolved_links'] ?? null)) {
            throw new DomainException('The editable project summary could not be verified.');
        }
        return ['pages'=>count($inspection['editable_pages']),'images'=>count($assets),
            'protected'=>$omitted['protected_pages'],'unavailable'=>$omitted['unavailable_media'],'links'=>$omitted['unresolved_links']];
    }

    /** @return array<string,array{index:int,size:int}> */
    private static function inventory(ZipArchive $zip): array
    {
        if ($zip->numFiles < 1 || $zip->numFiles > 1 + BuilderProjectManifest::MAX_PAGES + BuilderProjectManifest::MAX_ASSETS
            || self::hasComment($zip->getArchiveComment())) {
            throw new DomainException('The Builder project ZIP has an unsupported member count or archive comment.');
        }
        $inventory = [];
        $uncompressed = 0;
        $compressed = 0;
        for ($index = 0; $index < $zip->numFiles; ++$index) {
            $stat = self::memberStat($zip->statIndex($index));
            $name = $stat['name'];
            if (!self::memberName($name) || isset($inventory[$name])) {
                throw new DomainException('The Builder project ZIP has an unsupported or duplicate member name.');
            }
            if ($stat['encryption'] !== ZipArchive::EM_NONE
                || !in_array($stat['method'], [ZipArchive::CM_STORE, ZipArchive::CM_DEFLATE], true)
                || !self::regularEntry($zip, $index) || self::hasComment($zip->getCommentIndex($index))) {
                throw new DomainException('The Builder project ZIP contains an unsupported encrypted, special or commented member.');
            }
            $cap = match (true) {
                $name === 'project.json' => BuilderProjectManifest::MAX_MANIFEST_BYTES,
                str_starts_with($name, 'pages/') => BuilderProjectManifest::MAX_PAGE_BYTES,
                default => BuilderProjectManifest::MAX_ASSET_BYTES,
            };
            if ($stat['size'] < 1 || $stat['size'] > $cap || $stat['compressed'] < 1
                || $stat['compressed'] > self::MAX_COMPRESSED_MEMBERS) {
                throw new DomainException('A Builder project archive member is out of bounds.');
            }
            $uncompressed += $stat['size'];
            $compressed += $stat['compressed'];
            if ($uncompressed > BuilderProjectManifest::MAX_DECLARED_BYTES || $compressed > self::MAX_COMPRESSED_MEMBERS) {
                throw new DomainException('The Builder project ZIP exceeds its total member byte limit.');
            }
            $inventory[$name] = ['index'=>$index,'size'=>$stat['size']];
        }

        return $inventory;
    }

    /** @return array{name:string,size:int,compressed:int,method:int,encryption:int} */
    private static function memberStat(mixed $raw): array
    {
        if (!is_array($raw) || !is_string($raw['name'] ?? null) || !is_int($raw['size'] ?? null)
            || !is_int($raw['comp_size'] ?? null) || !is_int($raw['comp_method'] ?? null)
            || !is_int($raw['encryption_method'] ?? null)) {
            throw new DomainException('The Builder project archive member metadata could not be verified.');
        }
        return ['name'=>$raw['name'],'size'=>$raw['size'],'compressed'=>$raw['comp_size'],
            'method'=>$raw['comp_method'],'encryption'=>$raw['encryption_method']];
    }

    private static function memberName(string $name): bool
    {
        return strlen($name) <= 64
            && preg_match('~\A(?:project\.json|pages/[a-z][a-z0-9]*(?:-[a-z0-9]+)*\.json|media/[a-z][a-z0-9]*(?:-[a-z0-9]+)*\.(?:jpg|png|gif|webp))\z~D', $name) === 1;
    }

    private static function hasComment(string|false $comment): bool
    {
        return is_string($comment) && $comment !== '';
    }

    private static function regularEntry(ZipArchive $zip, int $index): bool
    {
        $system = 0;
        $attributes = 0;
        if (!$zip->getExternalAttributesIndex($index, $system, $attributes) || ($attributes & 0x10) !== 0) {
            return false;
        }
        // Explicit Unix file types may identify links or device entries even when
        // their names look like a valid JSON/image member. Never extract them.
        return $system !== ZipArchive::OPSYS_UNIX || in_array(($attributes >> 16) & 0170000, [0, 0100000], true);
    }

    /** @param array<string,array{index:int,size:int}> $inventory */
    private static function verifyMember(ZipArchive $zip, array $inventory, string $file, int $bytes, string $sha256): string
    {
        $entry = $inventory[$file] ?? null;
        if ($entry === null || $entry['size'] !== $bytes) {
            throw new DomainException('A Builder project member does not match its declared byte count.');
        }
        $body = self::memberBytes($zip, $entry['index'], $bytes);
        if (!hash_equals($sha256, hash('sha256', $body))) {
            throw new DomainException('A Builder project member does not match its declared digest.');
        }
        return $body;
    }

    private static function memberBytes(ZipArchive $zip, int $index, int $expected): string
    {
        $handle = $zip->getStreamIndex($index);
        if (!is_resource($handle)) { throw new DomainException('A Builder project member could not be read.'); }
        $body = '';
        try {
            while (!feof($handle) && strlen($body) <= $expected) {
                $remaining = $expected - strlen($body) + 1;
                if ($remaining < 1) { break; }
                $chunk = fread($handle, min(self::STREAM_CHUNK_BYTES, $remaining));
                if ($chunk === false || $chunk === '') { break; }
                $body .= $chunk;
            }
            if (strlen($body) !== $expected || !feof($handle)) {
                throw new DomainException('A Builder project member could not be read within its exact byte limit.');
            }
        } finally {
            fclose($handle);
        }
        return $body;
    }
}
