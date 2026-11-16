<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use PDO;
use PDOException;

/** Owner-only decisions. A website membership/moderator identity is not inferred. */
final class ForumReplyModeration
{
    public const LATEST = ' LEFT JOIN forum_reply_decisions d ON d.reply_id=r.id AND d.revision=(
        SELECT MAX(prior.revision) FROM forum_reply_decisions prior WHERE prior.reply_id=r.id)';
    private const REPLY_SCOPE = ' INNER JOIN forum_categories c ON c.website_id=w.id
        INNER JOIN forum_threads t ON t.category_id=c.id INNER JOIN forum_thread_replies r ON r.thread_id=t.id';

    public function __construct(private readonly Application $app) {}

    /** @return array<mixed> */
    public function review(int $customer, int $service, int $thread, int $reply, ?int $before = null): array
    {
        $context = $this->app->forumThreads()->workspace($customer, $service, threadId: $thread);
        $params = ['customer' => $customer, 'service' => $service, 'thread' => $thread, 'reply' => $reply];
        $scope = ForumWorkspaceRules::SITE_JOINS . self::REPLY_SCOPE;
        $where = ' WHERE ' . ForumWorkspaceRules::SITE_SCOPE . ' AND t.id=:thread AND r.id=:reply';
        $query = $this->app->db()->prepare('SELECT r.id,r.body_text,r.created_at,
            COALESCE(d.revision,0) AS revision,COALESCE(d.is_hidden,0) AS is_hidden' . $scope . self::LATEST . $where);
        $query->execute($params); $saved = $query->fetch(PDO::FETCH_ASSOC);
        if (!$saved) { throw new DomainException('Reply unavailable.'); }
        if ($before !== null) {
            if ($before < 1) { throw new DomainException('Decision page unavailable.'); }
            $where .= ' AND h.revision < :before'; $params['before'] = $before;
        }
        $history = $this->app->db()->prepare('SELECT h.revision,h.is_hidden,h.reason,h.created_at' . $scope
            . ' INNER JOIN forum_reply_decisions h ON h.reply_id=r.id' . $where . ' ORDER BY h.revision DESC LIMIT 26');
        $history->execute($params); $rows = $history->fetchAll(PDO::FETCH_ASSOC);
        return array_merge($context, ['reply' => $saved, 'decisions' => array_slice($rows,0,25), 'before' => $before,
            'nextBefore' => count($rows)>25 ? (int)$rows[24]['revision'] : null]);
    }

    public function decide(int $customer, int $service, int $actor, int $thread, int $reply, int $revision, int $threadRevision, int $categoryRevision, bool $hidden, mixed $reason): void
    {
        $reason = ForumWorkspaceRules::text($reason,500,'Enter a decision reason of 1 to 500 characters.',true);
        if ($revision<0 || $revision>=4294967295 || $threadRevision<1 || $categoryRevision<1) {
            throw new ForumThreadConflict('Open a fresh copy before confirming this decision.');
        }
        try {
            ForumWriteAuthority::run($this->app->db()->pdo(),$customer,$actor,function () use ($customer,$service,$actor,$thread,$reply,$revision,$threadRevision,$categoryRevision,$hidden,$reason): void {
                $query = $this->app->db()->prepare('INSERT INTO forum_reply_decisions
                    (reply_id,revision,is_hidden,reason,actor_user_id,thread_revision,category_revision)
                    SELECT r.id,COALESCE(d.revision,0)+1,:hidden,:reason,:actor,t.revision,c.revision'
                    . ForumWorkspaceRules::SITE_JOINS . self::REPLY_SCOPE . self::LATEST . ' WHERE ' . ForumWorkspaceRules::SITE_SCOPE
                    . ' AND t.id=:thread AND r.id=:reply AND t.revision=:thread_revision AND c.revision=:category_revision
                    AND COALESCE(d.revision,0)=:revision AND COALESCE(d.is_hidden,0)=:prior');
                $params=['customer'=>$customer,'service'=>$service,'actor'=>$actor,'thread'=>$thread,'reply'=>$reply,
                    'thread_revision'=>$threadRevision,'category_revision'=>$categoryRevision,'revision'=>$revision,
                    'hidden'=>(int)$hidden,'prior'=>(int)!$hidden,'reason'=>$reason];
                foreach($params as $name=>$value){$query->bindValue($name,$value,is_int($value)?PDO::PARAM_INT:PDO::PARAM_STR);}
                $query->execute();
                if ($query->rowCount()!==1) { throw new ForumThreadConflict('This reply, thread or decision changed. Open a fresh copy and review it before confirming.'); }
            },withModeration:true);
        } catch (PDOException $error) {
            $code=(int)($error->errorInfo[1]??0);
            if ($code===1062 || ($code===19 && str_contains($error->getMessage(),'UNIQUE constraint failed'))) {
                throw new ForumThreadConflict('Another decision was saved. Open a fresh copy to review the current state.');
            }
            throw $error;
        }
    }
}
