<?php

declare(strict_types=1);

namespace App\Services;

class BuilderTemplateDraftPolicy
{
    /**
     * @param array<mixed> $templatePage
     * @param list<string> $existingSlugs
     * @return array{title: string, slug: string, seo_title: string, seo_description: ?string, is_homepage: int}
     */
    public function draftPageMetadata(array $templatePage, array $existingSlugs, bool $websiteHasPages): array
    {
        $title = trim((string) ($templatePage['title'] ?? '')) ?: 'Untitled page';
        // The first draft becomes the homepage even if it started from a secondary page.
        $preferredSlug = $websiteHasPages ? $this->normalizeSlug((string) ($templatePage['slug'] ?? '/')) : '/';
        $slug = $this->availableSlug($preferredSlug, $existingSlugs);

        // An empty override follows the page title through creation. Copying
        // the starter name here would freeze it in the saved browser tab.
        $seoTitle = trim((string) ($templatePage['seo_title'] ?? ''));
        $seoDescription = trim((string) ($templatePage['seo_description'] ?? ''));

        return [
            'title' => $title,
            'slug' => $slug,
            'seo_title' => $seoTitle,
            'seo_description' => $seoDescription !== '' ? $seoDescription : null,
            'is_homepage' => $websiteHasPages ? 0 : 1,
        ];
    }

    /**
     * A suggestion carries no reservation. A new save rechecks the address
     * under the website lock, including any changes since this response.
     *
     * @param array<mixed> $pages
     */
    public function alternativeAddress(string $address, array $pages, int $currentPage): ?string
    {
        if (trim($address) === '') {
            return null;
        }
        $slugs = [];
        foreach ($pages as $page) {
            if (!is_array($page) || !is_string($page['slug'] ?? null)) {
                return null;
            }
            if ((int) ($page['id'] ?? 0) !== $currentPage) {
                $slugs[] = $page['slug'];
            }
        }
        $preferred = $this->normalizeSlug($address);
        $suggestion = $this->availableSlug($preferred, $slugs);
        return $suggestion === $preferred ? null : $suggestion;
    }

    /**
     * @param list<string> $existingSlugs
     */
    private function availableSlug(string $preferredSlug, array $existingSlugs): string
    {
        $taken = [];

        foreach ($existingSlugs as $slug) {
            $taken[$this->normalizeSlug($slug)] = true;
        }

        if (!isset($taken[$preferredSlug])) {
            return $preferredSlug;
        }

        $base = $preferredSlug === '/' ? '/home' : $preferredSlug;
        $suffix = 2;
        do {
            // Normalized slugs are ASCII. Keep the collision suffix inside
            // website_pages.slug even when copying a 255-character address.
            $ending = '-' . $suffix++;
            $candidate = rtrim(substr($base, 0, 255 - strlen($ending)), '-/') . $ending;
        } while (isset($taken[$candidate]));

        return $candidate;
    }

    private function normalizeSlug(string $slug): string
    {
        $slug = strtolower(trim($slug));
        $slug = preg_replace('/[^a-z0-9\/-]+/', '-', $slug) ?? '';
        $slug = preg_replace('#/+#', '/', $slug) ?? '';
        $slug = trim($slug, '-/');

        return $slug === '' ? '/' : '/' . $slug;
    }
}
