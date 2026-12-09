<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use PDO;
use PDOException;
use PDOStatement;

final class ForumThreadService
{
    private const PAGE_SIZE = 25;
    private const MAX_REVISION = 4294967295;

    public function __construct(private readonly Application $app)
    {
    }

    /** @return array<string, mixed> */
    public function workspace(int $customerId, int $serviceId, ?int $categoryId = null, ?int $threadId = null, ?int $before = null, string $titleSearch = '', string $lockFilter = '', string $followupFilter = ''): array
    {
        if (!in_array($lockFilter, ['', 'locked', 'unlocked'], true)) throw new DomainException('Choose a thread lock status.');
        if (!in_array($followupFilter, ['', 'needs', 'done'], true)) throw new DomainException('Choose a follow-up state.');
        $params = ['service' => $serviceId, 'customer' => $customerId];
        $categories = ' LEFT JOIN forum_categories c ON c.website_id = w.id';
        if ($categoryId !== null) {
            $categories .= ' AND c.id = :category';
            $params['category'] = $categoryId;
        }
        $threads = ' LEFT JOIN forum_threads t ON t.category_id = c.id';
        if ($threadId !== null) {
            $threads .= ' AND t.id = :thread';
            $params['thread'] = $threadId;
        } elseif ($before !== null) {
            $threads .= ' AND t.id < :before';
            $params['before'] = $before;
        }

        if ($threadId === null && $titleSearch !== '') {
            $threads .= " AND LOWER(t.title) LIKE LOWER(:title_search) ESCAPE '!'";
            $params['title_search'] = '%' . strtr($titleSearch, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        }

        if ($threadId === null && $lockFilter !== '') {
            $threads .= ' AND t.is_locked = :lock_filter';
            $params['lock_filter'] = $lockFilter === 'locked' ? 1 : 0;
        }

        if ($threadId === null && $followupFilter !== '') {
            $threads .= $followupFilter === 'done' ? ' AND t.followup_completed_at IS NOT NULL' : ' AND t.followup_completed_at IS NULL';
        }

        $body = $threadId === null ? '' : ', t.body_text';
        $rows = $this->query(
            'SELECT w.name AS website_name, w.theme_json, c.id AS category_id, c.name AS category_name, c.revision AS category_revision,
                    c.is_archived, t.id, t.title, t.is_locked, t.revision, t.followup_completed_at, t.followup_revision' . $body
            . ForumWorkspaceRules::SITE_JOINS . $categories . $threads . ' WHERE ' . ForumWorkspaceRules::SITE_SCOPE
            . ' ORDER BY t.id DESC LIMIT ' . (self::PAGE_SIZE + 1),
            $params
        )->fetchAll(PDO::FETCH_ASSOC);

        if ($rows === [] || ($categoryId !== null && $rows[0]['category_id'] === null) || ($threadId !== null && $rows[0]['id'] === null)) {
            throw new DomainException('Forum thread unavailable.');
        }

        $items = [];
        foreach ($rows as $row) {
            if ($row['id'] === null) {
                break;
            }
            $items[] = [
                'id' => (int) $row['id'], 'title' => (string) $row['title'], 'locked' => (bool) $row['is_locked'],
                'revision' => (int) $row['revision'], 'category' => $this->category($row),
                'followupComplete' => $row['followup_completed_at'] !== null, 'followupRevision' => (int) $row['followup_revision'],
            ];
        }
        $hasOlder = count($items) > self::PAGE_SIZE;
        if ($hasOlder) {
            array_pop($items);
        }

        return [
            'website' => ['name' => (string) $rows[0]['website_name']],
            'forumAccent' => ForumWorkspaceRules::themeAccent($rows[0]['theme_json']),
            'service' => ['id' => $serviceId], 'canEdit' => true,
            'category' => $categoryId === null && $threadId === null ? null : $this->category($rows[0]),
            'thread' => $threadId === null ? null : $items[0] + ['body' => (string) $rows[0]['body_text']],
            'threads' => $items, 'before' => $before, 'nextBefore' => $hasOlder ? $items[self::PAGE_SIZE - 1]['id'] : null,
        ];
    }

    public function create(int $customerId, int $serviceId, int $actorId, int $categoryId, int $categoryRevision, mixed $title, mixed $body, mixed $createKey): int
    {
        if (!is_string($createKey) || preg_match('/^[a-f0-9]{32}$/D', $createKey) !== 1) {
            throw new ForumThreadConflict('Open a fresh copy of the form before creating a thread.');
        }
        $content = $this->content($title, $body);
        $pdo = $this->app->db()->pdo();
        try {
            $params = $content + ['service' => $serviceId, 'customer' => $customerId, 'category' => $categoryId,
                'category_revision' => $categoryRevision, 'create_key' => $createKey];
            return ForumWriteAuthority::run($pdo, $customerId, $actorId, function () use ($pdo, $params, $customerId, $serviceId, $actorId): int {
                $changed = $this->query(
                    'INSERT INTO forum_threads (category_id, title, body_text, create_key)
                     SELECT c.id, :title, :body, :create_key' . ForumWorkspaceRules::SITE_JOINS . '
                     INNER JOIN forum_categories c ON c.website_id = w.id WHERE ' . ForumWorkspaceRules::SITE_SCOPE . '
                     AND c.id = :category AND c.revision = :category_revision AND c.is_archived = 0',
                    $params
                )->rowCount();
                $this->checkChanged($changed);
                $id=(int)$pdo->lastInsertId();
                $history=new ForumThreadHistory($this->app);
                $state=$history->current($customerId,$serviceId,$id,true);
                if($state['category_revision']!==$params['category_revision']) {throw new ForumThreadConflict('The category changed. Open a fresh copy.');}
                $history->capture($state,$actorId,'created');
                return $id;
            }, withThread: true, withHistory: true);
        } catch (PDOException $error) {
            $code = (int) ($error->errorInfo[1] ?? 0);
            if ($code === 1062 || ($code === 19 && str_contains($error->getMessage(), 'UNIQUE constraint failed: forum_threads.create_key'))) {
                throw new ForumThreadConflict('This form has already been used. Check the thread list before starting another thread.');
            }
            throw $error;
        }
    }

    public function save(int $customerId, int $serviceId, int $actorId, int $threadId, int $revision, int $categoryRevision, mixed $title, mixed $body): void
    {
        $this->update($customerId, $serviceId, $actorId, $threadId, $revision, $categoryRevision,
            'title = :title, body_text = :body', $this->content($title, $body));
    }

    public function setLocked(int $customerId, int $serviceId, int $actorId, int $threadId, int $revision, int $categoryRevision, bool $locked): void
    {
        $this->update($customerId, $serviceId, $actorId, $threadId, $revision, $categoryRevision, 'is_locked = :locked', ['locked' => (int) $locked]);
    }

    public function setFollowup(int $customer, int $service, int $actor, int $thread, int $revision,
        int $categoryRevision, int $followupRevision, bool $done): void
    {
        if ($revision < 1 || $categoryRevision < 1 || $followupRevision < 0 || $followupRevision >= self::MAX_REVISION) {
            throw new ForumThreadConflict('Open a fresh thread before changing its follow-up state.');
        }
        $params=['service'=>$service,'customer'=>$customer,'thread'=>$thread,'revision'=>$revision,
            'category_revision'=>$categoryRevision,'followup_revision'=>$followupRevision];
        ForumWriteAuthority::run($this->app->db()->pdo(), $customer, $actor, function () use ($params,$actor,$thread,$service,$done): void {
            $stamp=$done ? 'CURRENT_TIMESTAMP' : 'NULL';
            $prior=$done ? 'IS NULL' : 'IS NOT NULL';
            $rows=$this->query('UPDATE forum_threads SET followup_completed_at=' . $stamp . ', followup_revision=followup_revision+1
                WHERE id=:thread AND revision=:revision AND followup_revision=:followup_revision AND followup_completed_at ' . $prior
                . ' AND EXISTS (SELECT 1' . ForumWorkspaceRules::SITE_JOINS . '
                    INNER JOIN forum_categories c ON c.website_id=w.id WHERE ' . ForumWorkspaceRules::SITE_SCOPE . '
                    AND c.id=forum_threads.category_id AND c.revision=:category_revision AND c.is_archived=0)', $params)->rowCount();
            if ($rows !== 1) { throw new ForumThreadConflict('The thread or its follow-up state changed. Open a fresh copy.'); }
            $this->app->audit()->log($actor,$done ? 'forum.thread_followup_completed' : 'forum.thread_followup_reopened',
                'forum_thread',$thread,['service_id'=>$service,'followup_revision'=>$params['followup_revision']+1]);
        }, withThread:true, withAudit:true);
    }

    public function move(int $customerId, int $serviceId, int $actorId, int $threadId, int $revision, int $categoryRevision, int $targetId, int $targetRevision): void
    {
        // Category membership is the thread's website binding. An archived source can be moved to an active destination.
        $this->update($customerId, $serviceId, $actorId, $threadId, $revision, $categoryRevision, 'category_id = :destination', [
            'destination' => $targetId, 'target' => $targetId, 'target_revision' => $targetRevision,
        ], ' AND EXISTS (SELECT 1 FROM forum_categories dest WHERE dest.website_id = c.website_id
            AND dest.id = :target AND dest.revision = :target_revision AND dest.is_archived = 0 AND dest.id <> c.id)');
    }

    /** @param array<string, int|string> $extra */
    private function update(int $customerId, int $serviceId, int $actorId, int $threadId, int $revision, int $categoryRevision, string $fields, array $extra, string $categoryCondition = ' AND c.is_archived = 0'): void
    {
        if ($revision < 1 || $revision >= self::MAX_REVISION || $categoryRevision < 1) {
            throw new ForumThreadConflict('Open the thread again before making a change.');
        }
        $params = $extra + ['service' => $serviceId, 'customer' => $customerId, 'thread' => $threadId, 'revision' => $revision, 'category_revision' => $categoryRevision];
        ForumWriteAuthority::run($this->app->db()->pdo(), $customerId, $actorId, function () use ($fields, $categoryCondition, $params, $customerId, $serviceId, $threadId, $actorId): void {
            $history=new ForumThreadHistory($this->app);
            $history->capture($history->current($customerId,$serviceId,$threadId,true),$actorId,'baseline');
            $changed = $this->query(
                'UPDATE forum_threads SET ' . $fields . ', revision = revision + 1
                 WHERE id = :thread AND revision = :revision AND EXISTS (SELECT 1' . ForumWorkspaceRules::SITE_JOINS . '
                 INNER JOIN forum_categories c ON c.website_id = w.id WHERE ' . ForumWorkspaceRules::SITE_SCOPE . '
                 AND c.id = forum_threads.category_id AND c.revision = :category_revision' . $categoryCondition . ')',
                $params
            )->rowCount();
            $this->checkChanged($changed);
            $kind=isset($params['destination'])?'moved':(isset($params['locked'])?($params['locked']?'locked':'unlocked'):'edited');
            $history->capture($history->current($customerId,$serviceId,$threadId,true),$actorId,$kind);
        }, withThread: true, withHistory: true);
    }

    private function checkChanged(int $changed): void
    {
        if ($changed !== 1) {
            throw new ForumThreadConflict('The thread or its category changed. Open a fresh copy before trying again.');
        }
    }

    /** @return array{title: string, body: string} */
    private function content(mixed $title, mixed $body): array
    {
        return [
            'title' => ForumWorkspaceRules::text($title, 120, 'Enter a thread title of 1 to 120 characters.'),
            'body' => ForumWorkspaceRules::text($body, 6000, 'Enter a message of 1 to 6,000 characters.', true),
        ];
    }

    /** @param array<mixed> $row
     * @return array{id: int, name: string, revision: int, archived: bool}
     */
    private function category(array $row): array
    {
        return [
            'id' => (int) $row['category_id'], 'name' => (string) $row['category_name'],
            'revision' => (int) $row['category_revision'], 'archived' => (bool) $row['is_archived'],
        ];
    }

    /** @param array<string, int|string> $params */
    private function query(string $sql, array $params): PDOStatement
    {
        $statement = $this->app->db()->prepare($sql);
        $statement->execute($params);

        return $statement;
    }
}
