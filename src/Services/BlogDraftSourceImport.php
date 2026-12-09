<?php

declare(strict_types=1);

namespace App\Services;

use JsonException;

/** Portable authored values only; a source file never grants media or publication authority.
 * @psalm-api Invoked by the authorized new-article import preview.
 */
final class BlogDraftSourceImport
{
    public const MAX_BYTES = 131072;

    /** @param array<mixed> $file
     * @return array{values:array<string,mixed>,photosOmitted:int}
     */
    public static function readUpload(array $file, string $destination): array
    {
        $temporary = is_string($file['tmp_name'] ?? null) ? $file['tmp_name'] : '';
        $path = ($file['error'] ?? null) === UPLOAD_ERR_OK ? self::canonicalUpload($temporary) : null;
        if ($path === null) {
            throw new BlogDraftValidation('Choose a SiteCritter article source JSON file up to 128 KB.');
        }
        $json = @file_get_contents($path, false, null, 0, self::MAX_BYTES + 1);
        if (!is_string($json)) { throw new BlogDraftValidation('The article source could not be read. Choose it again.'); }

        return self::prepare($json, $destination);
    }

    /** @return array{values:array<string,mixed>,photosOmitted:int} */
    public static function prepare(string $json, string $destination): array
    {
        if ($json === '' || strlen($json) > self::MAX_BYTES) {
            throw new BlogDraftValidation('Choose a SiteCritter article source JSON file up to 128 KB.');
        }
        $slug = trim($destination);
        if (strlen($slug) > 150 || preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/D', $slug) !== 1) {
            throw new BlogDraftValidation('Enter the destination web address ending using lowercase letters, numbers and hyphens.');
        }
        try {
            $source = json_decode($json, true, 24, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new BlogDraftValidation('This file is not a readable SiteCritter article source JSON export.');
        }
        if (!is_array($source) || ($source['schema'] ?? null) !== 'sitecritter.article' || ($source['version'] ?? null) !== 1
            || ($source['image_files_included'] ?? null) !== false || ($source['publication_state_included'] ?? null) !== false
            || !is_int($source['revision'] ?? null) || $source['revision'] < 1 || !is_array($source['content'] ?? null)) {
            throw new BlogDraftValidation('Use a version 1 SiteCritter article source export, not a backup or a published-site archive.');
        }
        $content = $source['content'];
        $values = self::textValues($content);
        $asset = $content['asset_id'] ?? null;
        if (!array_key_exists('asset_id', $content) || ($asset !== null && (!is_int($asset) || $asset < 1))) {
            throw new BlogDraftValidation('The article’s authored fields could not be verified.');
        }
        $photos = $asset === null ? 0 : 1;
        $body = BlogArticleBody::normalize($content['body']);
        if (is_array($body)) {
            $textBlocks = [];
            foreach ($body['blocks'] as $block) {
                if (($block['type'] ?? null) === 'image') { ++$photos; continue; }
                $textBlocks[] = $block;
            }
            $body = ['format' => 1, 'blocks' => $textBlocks];
        }

        // IDs, old slugs and photo descriptions are not portable associations.
        $values['slug'] = $slug;
        $values['body'] = $body;
        $values['asset_id'] = null;
        $values['alt_text'] = '';
        return ['values' => $values, 'photosOmitted' => $photos];
    }

    /** @param array<mixed> $content
     * @return array<string,string>
     */
    private static function textValues(array $content): array
    {
        $values = [];
        $limits = ['title' => 200, 'slug' => 150, 'summary' => 500, 'seo_title' => 200, 'seo_description' => 500,
            'author_name' => 120, 'category' => 80, 'alt_text' => 255];
        if (count($content) !== count($limits) + 2 || !array_key_exists('body', $content)) {
            throw new BlogDraftValidation('The article’s authored fields could not be verified.');
        }
        foreach ($limits as $key => $limit) {
            $value = $content[$key] ?? null;
            if (!is_string($value) || strlen($value) > $limit
                || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value) !== 0) {
                throw new BlogDraftValidation('The article’s authored text is invalid or exceeds its field limits.');
            }
            $values[$key] = $value;
        }
        if (trim($values['title']) === '') { throw new BlogDraftValidation('The article source has no title.'); }
        return $values;
    }

    /** PHP verifies upload provenance; only a real, local, non-symlink upload path is returned.
     * @psalm-taint-escape file
     * @psalm-taint-escape ssrf
     * @psalm-taint-escape url_component
     * @psalm-taint-escape url_path
     */
    private static function canonicalUpload(string $temporary): ?string
    {
        if ($temporary === '' || !is_uploaded_file($temporary) || is_link($temporary) || realpath($temporary) !== $temporary) {
            return null;
        }
        return $temporary;
    }
}
