<?php

declare(strict_types=1);

namespace App\Services;

/** Presentation only; live rows need private scope. Preview mode uses local sample anchors. */
final class ForumThreadRenderer
{
    /** @param array{id: int, title: string, locked: bool, followupComplete?: bool, category: array{id: int, name: string, archived: bool}} $thread */
    public function render(int $serviceId, array $thread, bool $preview = false, string $titleSearch = '', ?int $cursor = null, bool $fromAllThreads = false, string $lockFilter = '', string $followupFilter = ''): string
    {
        if ($serviceId < 1 || $thread['id'] < 1 || $thread['category']['id'] < 1) {
            throw new \InvalidArgumentException('A saved website, thread and category are required.');
        }
        if (!in_array($lockFilter, ['', 'locked', 'unlocked'], true)) throw new \InvalidArgumentException('Choose a thread lock status.');
        if (!in_array($followupFilter, ['', 'needs', 'done'], true)) throw new \InvalidArgumentException('Choose a thread follow-up state.');
        $path = '/services/' . $serviceId . '/forum';
        $heading = $preview ? 'h3' : 'h2';
        $threadLink = $preview ? '#sample-thread' : $path . '/threads/' . $thread['id'];
        $categoryLink = $preview ? '#sample-category' : $path . '/threads?category=' . $thread['category']['id'];
        if (!$preview && ($titleSearch !== '' || $cursor !== null || $lockFilter !== '' || $followupFilter !== '')) {
            $query = array_filter(['from' => $fromAllThreads ? 'all' : 'category',
                'q' => $titleSearch !== '' ? $titleSearch : null, 'before' => $cursor, 'lock'=>$lockFilter !== '' ? $lockFilter : null,
                'follow_up'=>$followupFilter !== '' ? $followupFilter : null],
                static fn (mixed $value): bool => $value !== null);
            $threadLink .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }
        if (!$preview && $titleSearch !== '') {
            $categoryLink .= '&q=' . rawurlencode($titleSearch);
        }
        if (!$preview && $lockFilter !== '') $categoryLink .= '&lock=' . rawurlencode($lockFilter);
        if (!$preview && $followupFilter !== '') $categoryLink .= '&follow_up=' . rawurlencode($followupFilter);
        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<li class="forum-thread" data-forum-component="thread-v1">'
            . '<div class="forum-thread__heading"><' . $heading . '><a href="' . $escape($threadLink) . '">'
            . $escape($thread['title']) . '</a></' . $heading . '><span class="forum-thread__status">'
            . ($thread['locked'] ? 'Locked' : 'Unlocked') . '</span></div>'
            . '<p class="forum-thread__category">Category: <a href="' . $escape($categoryLink) . '">'
            . $escape($thread['category']['name']) . '</a></p>'
            . (!$preview && isset($thread['followupComplete']) ? '<p class="forum-thread__note">Follow-up: '
                . ($thread['followupComplete'] ? 'Done' : 'Needed') . '</p>' : '')
            . ($thread['category']['archived'] ? '<p class="forum-thread__note">Archived category. Threads remain readable; move this thread to an active category to edit it.</p>' : '')
            . '</li>';
    }
}
