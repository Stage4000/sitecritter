<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/** An allowlist for approved public data, independent of mutable private rows. */
final class ForumPublicationSnapshot
{
    public const MAX_BYTES = 2097152;
    public const MAX_THREADS = 50;

    /** @param array<mixed> $snapshot */
    public static function encode(array $snapshot): string
    {
        self::validate($snapshot);
        $json = json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (strlen($json) > self::MAX_BYTES) { throw new InvalidArgumentException('Choose fewer or shorter opening messages. The public Forum snapshot is too large.'); }
        return $json;
    }

    /** @return array<mixed>|null */
    public static function decode(mixed $json, mixed $sha): ?array
    {
        if (!is_string($json) || strlen($json) > self::MAX_BYTES || !is_string($sha)
            || preg_match('/^[a-f0-9]{64}$/D', $sha) !== 1 || !hash_equals($sha, hash('sha256', $json))) { return null; }
        try {
            $value = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
            if (!is_array($value)) { return null; }
            self::validate($value);
            return $value;
        } catch (\JsonException | InvalidArgumentException) {
            return null;
        }
    }

    /** @param array<mixed> $value
     * @param list<string> $keys
     */
    private static function keys(array $value, array $keys): void
    {
        $actual = array_keys($value);
        sort($actual);
        sort($keys);
        if ($actual !== $keys) { throw new InvalidArgumentException('The public Forum snapshot could not be verified.'); }
    }

    private static function id(mixed $value): int
    {
        if (!is_int($value) || $value < 1) { throw new InvalidArgumentException('The public Forum snapshot could not be verified.'); }
        return $value;
    }

    private static function text(mixed $value, int $limit, bool $multiline = false, bool $required = true): void
    {
        if (ForumWorkspaceRules::text($value, $limit, 'The public Forum text could not be verified.', $multiline, $required) !== $value) {
            throw new InvalidArgumentException('The public Forum text could not be verified.');
        }
    }

    /** @param array<mixed> $snapshot */
    private static function validate(array $snapshot): void
    {
        self::keys($snapshot, ['schema', 'site', 'categories', 'threads']);
        if (!in_array($snapshot['schema'], [1, 2], true) || !is_array($snapshot['site']) || !is_array($snapshot['categories'])
            || !is_array($snapshot['threads']) || !array_is_list($snapshot['categories']) || !array_is_list($snapshot['threads'])
            || count($snapshot['threads']) < 1 || count($snapshot['threads']) > self::MAX_THREADS
            || count($snapshot['categories']) < 1 || count($snapshot['categories']) > self::MAX_THREADS) {
            throw new InvalidArgumentException('The public Forum snapshot could not be verified.');
        }
        self::keys($snapshot['site'], $snapshot['schema'] === 2 ? ['name', 'accent', 'fontPair'] : ['name', 'accent']);
        if ($snapshot['schema'] === 2 && (!BuilderTypography::valid($snapshot['site']['fontPair'])
            || $snapshot['site']['fontPair'] === 'original')) {
            throw new InvalidArgumentException('The public Forum typography could not be verified.');
        }
        self::text($snapshot['site']['name'], 255);
        if (!is_string($snapshot['site']['accent']) || preg_match('/^#(?:[a-f0-9]{3}|[a-f0-9]{6})$/D', $snapshot['site']['accent']) !== 1) {
            throw new InvalidArgumentException('The public Forum accent could not be verified.');
        }
        $categories = [];
        foreach ($snapshot['categories'] as $category) {
            if (!is_array($category)) { throw new InvalidArgumentException('The public Forum category could not be verified.'); }
            self::keys($category, ['id', 'name', 'description']);
            $id = self::id($category['id']);
            if (isset($categories[$id])) { throw new InvalidArgumentException('The public Forum category is repeated.'); }
            self::text($category['name'], 80);
            self::text($category['description'], 400, true, false);
            $categories[$id] = true;
        }
        $threads = [];
        $used = [];
        foreach ($snapshot['threads'] as $thread) {
            if (!is_array($thread)) { throw new InvalidArgumentException('The public Forum message could not be verified.'); }
            self::keys($thread, ['id', 'categoryId', 'title', 'body']);
            $id = self::id($thread['id']);
            $category = self::id($thread['categoryId']);
            if (isset($threads[$id]) || !isset($categories[$category])) { throw new InvalidArgumentException('The public Forum message could not be verified.'); }
            self::text($thread['title'], 120);
            self::text($thread['body'], 6000, true);
            $threads[$id] = true;
            $used[$category] = true;
        }
        if (count($used) !== count($categories)) { throw new InvalidArgumentException('The public Forum category selection could not be verified.'); }
    }
}
