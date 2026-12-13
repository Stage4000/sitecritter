<?php

declare(strict_types=1);

namespace App\Services;

final class BuilderReplacementReview
{
    /** @param array<mixed> $website */
    public static function version(array $website): string
    {
        if (!is_array($website['pages'] ?? null)) {
            throw new \RuntimeException('The saved page list is unavailable for template replacement.');
        }
        $pages = [];
        foreach (array_keys($website['pages']) as $key) {
            if (!is_array($website['pages'][$key])) {
                throw new \RuntimeException('A saved page is unavailable for template replacement.');
            }
            $page = $website['pages'][$key];
            $pages[(int) $page['id']] = [
                (string) $page['title'], (string) $page['slug'], (int) $page['is_homepage'],
                (int) $page['current_revision_id'], (int) $page['published_revision_id'],
                (int) $page['is_published'], (string) $page['updated_at'],
            ];
        }
        ksort($pages, SORT_NUMERIC);

        return hash('sha256', json_encode([
            (int) $website['id'], (int) $website['service_id'], (string) $website['name'],
            hash('sha256', (string) $website['theme_json']), $pages,
        ], JSON_THROW_ON_ERROR));
    }
}
