<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;
use PDOException;

/** Private owner replies only; membership and public participation are not enabled. */
final class ForumReplyService
{
    public function __construct(private readonly Application $app) {}

    /** @return array{replies: list<array<string, mixed>>, nextBefore: ?int} */
    public function listing(int $customer, int $service, int $thread, ?int $before = null, string $visibility = 'all'): array
    {
        $this->app->forumThreads()->workspace($customer, $service, threadId: $thread);
        if (!in_array($visibility, ['all', 'visible', 'hidden'], true)) {
            throw new \DomainException('Reply filter unavailable.');
        }
        $params = ['customer' => $customer, 'service' => $service, 'thread' => $thread];
        $cursor = '';
        if ($before !== null) {
            if ($before < 1) { throw new \DomainException('Reply page unavailable.'); }
            $cursor = ' AND r.id < :before'; $params['before'] = $before;
        }
        $visibilityClause = match ($visibility) {
            'visible' => ' AND COALESCE(d.is_hidden,0)=0',
            'hidden' => ' AND COALESCE(d.is_hidden,0)=1',
            default => '',
        };
        $query = $this->app->db()->prepare('SELECT r.id, r.body_text, r.created_at,COALESCE(d.is_hidden,0) AS is_hidden'
            . ForumWorkspaceRules::SITE_JOINS . ' INNER JOIN forum_categories c ON c.website_id=w.id
            INNER JOIN forum_threads t ON t.category_id=c.id INNER JOIN forum_thread_replies r ON r.thread_id=t.id'
            . ForumReplyModeration::LATEST . ' WHERE ' . ForumWorkspaceRules::SITE_SCOPE . ' AND t.id=:thread' . $visibilityClause . $cursor . ' ORDER BY r.id DESC LIMIT 26');
        $query->execute($params);
        $rows = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rows[] = ['id' => (int) $row['id'], 'body_text' => $row['is_hidden'] ? '' : (string) $row['body_text'], 'is_hidden' => (bool)$row['is_hidden'], 'created_at' => (string) $row['created_at']];
        }
        return ['replies' => array_slice($rows, 0, 25), 'nextBefore' => count($rows) > 25 ? (int) $rows[24]['id'] : null];
    }

    public function add(int $customer, int $service, int $actor, int $thread, int $threadRevision, int $categoryRevision, mixed $body, mixed $key): int
    {
        $body = ForumWorkspaceRules::text($body, 6000, 'Enter a reply of 1 to 6,000 characters.', true);
        if ($threadRevision < 1 || $categoryRevision < 1 || !is_string($key) || preg_match('/^[a-f0-9]{32}$/D', $key) !== 1) {
            throw new ForumThreadConflict('Open a fresh copy before adding a reply.');
        }
        $pdo = $this->app->db()->pdo();
        try {
            return ForumWriteAuthority::run($pdo, $customer, $actor, function () use ($pdo, $customer, $service, $actor, $thread, $threadRevision, $categoryRevision, $body, $key): int {
                $query = $pdo->prepare('INSERT INTO forum_thread_replies
                    (thread_id,thread_revision,category_revision,create_key,body_text,actor_user_id)
                    SELECT t.id,t.revision,c.revision,:create_key,:body,:actor' . ForumWorkspaceRules::SITE_JOINS . '
                    INNER JOIN forum_categories c ON c.website_id=w.id INNER JOIN forum_threads t ON t.category_id=c.id
                    WHERE ' . ForumWorkspaceRules::SITE_SCOPE . ' AND t.id=:thread AND t.revision=:thread_revision
                    AND c.revision=:category_revision AND c.is_archived=0 AND t.is_locked=0');
                $query->execute(['customer' => $customer, 'service' => $service, 'actor' => $actor, 'thread' => $thread,
                    'thread_revision' => $threadRevision, 'category_revision' => $categoryRevision, 'body' => $body, 'create_key' => $key]);
                if ($query->rowCount() !== 1) {
                    throw new ForumThreadConflict('The thread or category changed, was locked or was archived. Open a fresh copy to review it.');
                }
                return (int) $pdo->lastInsertId();
            }, withThread: true, withReplies: true);
        } catch (PDOException $error) {
            $code = (int) ($error->errorInfo[1] ?? 0);
            if ($code === 1062 || ($code === 19 && str_contains($error->getMessage(), 'UNIQUE constraint failed: forum_thread_replies.create_key'))) {
                throw new ForumThreadConflict('This reply form has already been used. Open a fresh copy to check the saved replies.');
            }
            throw $error;
        }
    }
}
