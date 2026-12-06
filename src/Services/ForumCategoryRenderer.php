<?php

declare(strict_types=1);

namespace App\Services;

/** Presentation only; live rows need private scope. Preview mode uses local sample anchors. */
final class ForumCategoryRenderer
{
    /** @param array{id: int, name: string, description: string, archived: bool, revision: int} $category */
    public function render(int $serviceId, array $category, bool $preview = false, ?ForumCategoryFilters $filters = null): string
    {
        if ($serviceId < 1 || $category['id'] < 1) {
            throw new \InvalidArgumentException('A saved website and category are required.');
        }

        $path = '/services/' . $serviceId . '/forum';
        $name = $this->escape($category['name']);
        $status = $category['archived'] ? 'Archived' : 'Active';
        $description = $category['description'] === '' ? ''
            : '<p class="forum-category__description">' . $this->escape($category['description']) . '</p>';

        $threadLink = $preview ? '#sample-category' : $path . '/threads?category=' . $category['id'];
        $editPath = ($filters ?? ForumCategoryFilters::fromInput())->categoryUrl($serviceId, $category['id']);
        $edit = $preview ? '<span class="forum-category__note">Sample only</span>'
            : '<a href="' . $this->escape($editPath) . '" aria-label="Edit category: ' . $name . '">Edit category</a>';

        $reports = $preview ? '' : '<a href="' . $path . '/reports?category=' . $category['id']
            . '" aria-label="Review reports in ' . $name . '">Review reports</a>';

        return '<li class="forum-category" data-forum-component="category-v1">'
            . '<div class="forum-category__heading"><h3>' . $name . '</h3>'
            . '<span class="forum-category__status">' . $status . '</span></div>'
            . $description
            . ($category['archived'] ? '<p class="forum-category__note">Threads remain readable. New and edited threads are paused.</p>' : '')
            . '<div class="forum-category__actions"><a href="' . $threadLink
            . '" aria-label="View threads in ' . $name . '">View threads</a>'
            . $reports . $edit . '</div></li>';
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
