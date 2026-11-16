<?php

declare(strict_types=1);

namespace App\Services;

/** Presentation only; callers must supply threads from the private website scope. */
final class ForumThreadRenderer
{
    /** @param array{id: int, title: string, locked: bool, category: array{id: int, name: string, archived: bool}} $thread */
    public function render(int $serviceId, array $thread): string
    {
        if ($serviceId < 1 || $thread['id'] < 1 || $thread['category']['id'] < 1) {
            throw new \InvalidArgumentException('A saved website, thread and category are required.');
        }
        $path = '/services/' . $serviceId . '/forum';
        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<li class="forum-thread" data-forum-component="thread-v1">'
            . '<div class="forum-thread__heading"><h2><a href="' . $path . '/threads/' . $thread['id'] . '">'
            . $escape($thread['title']) . '</a></h2><span class="forum-thread__status">'
            . ($thread['locked'] ? 'Locked' : 'Unlocked') . '</span></div>'
            . '<p class="forum-thread__category">Category: <a href="' . $path . '/threads?category=' . $thread['category']['id'] . '">'
            . $escape($thread['category']['name']) . '</a></p>'
            . ($thread['category']['archived'] ? '<p class="forum-thread__note">Archived category. Threads remain readable; move this thread to an active category to edit it.</p>' : '')
            . '</li>';
    }
}
