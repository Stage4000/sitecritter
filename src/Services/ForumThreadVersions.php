<?php
declare(strict_types=1);
namespace App\Services;

use App\Application;
use DomainException;
use InvalidArgumentException;

/** Owner-only history and explicit content-only restoration; never a publisher. */
final class ForumThreadVersions
{
    public function __construct(private readonly Application $app) {}

    /**
     * @return array<mixed> */
    public function workspace(int $customer,int $service,int $actor,int $thread,?int $revision=null,?int $before=null):array
    {
        PaidAccessActor::requireCurrent($this->app->db()->pdo(),$actor,$customer,'');
        foreach([$revision,$before] as $number) {
            if($number!==null && ($number<1 || $number>ForumThreadHistory::MAX_REVISION)) {throw new DomainException('Saved version unavailable.');}
        }
        $context=$this->app->forumThreads()->workspace($customer,$service,threadId:$thread);
        $history=new ForumThreadHistory($this->app);$current=$history->current($customer,$service,$thread);
        $threadSummary = is_array($context['thread'] ?? null) ? $context['thread'] : [];
        if ($current['revision'] !== ($threadSummary['revision'] ?? null)
            || $current['title'] !== ($threadSummary['title'] ?? null)
            || $current['body_text'] !== ($threadSummary['body'] ?? null)) {
            throw new ForumThreadConflict(ForumThreadConflictReason::OpeningHistoryChanged);
        }
        $selected=$revision===null?null:$history->find($current,$revision);
        if($revision!==null && $selected===null) {throw new DomainException('This saved version is not available in this website history.');}
        return array_replace($context,$history->listing($current,$before),['currentVersion'=>$current,'selectedVersion'=>$selected,'versionsBefore'=>$before]);
    }

    /**
     * @return array<mixed> */
    public function reviewRestore(int $customer,int $service,int $actor,int $thread,int $sourceRevision,int $expectedThread,int $expectedCategory):array
    {
        $context=$this->workspace($customer,$service,$actor,$thread,$sourceRevision);
        $this->expected($context['currentVersion'],$context['selectedVersion'],$expectedThread,$expectedCategory);
        return $context+['restoreFingerprint'=>$this->fingerprint($customer,$service,$actor,$context['currentVersion'],$context['selectedVersion'])];
    }

    /** @param (callable():void)|null $authorize
     * @return array{threadId:int,revision:int,sourceRevision:int} */
    public function restore(int $customer,int $service,int $actor,int $thread,int $sourceRevision,int $expectedThread,int $expectedCategory,
        string $fingerprint,bool $confirmed,?callable $authorize=null):array
    {
        if(!$confirmed) {throw new InvalidArgumentException('Confirm that only the earlier title and message will replace the current opening.');}
        return ForumWriteAuthority::run($this->app->db()->pdo(),$customer,$actor,function()use(
            $customer,$service,$actor,$thread,$sourceRevision,$expectedThread,$expectedCategory,$fingerprint,$authorize):array {
            if($authorize!==null) {$authorize();}
            $history=new ForumThreadHistory($this->app);$current=$history->current($customer,$service,$thread,true);
            $source=$history->find($current,$sourceRevision,true);
            if($source===null) {throw new DomainException('Saved version unavailable.');}
            $this->expected($current,$source,$expectedThread,$expectedCategory);
            if(!hash_equals($this->fingerprint($customer,$service,$actor,$current,$source),$fingerprint)) {
                throw new ForumThreadConflict(ForumThreadConflictReason::ReviewedVersionChanged);
            }
            $history->capture($current,$actor,'baseline');
            $query=$this->app->db()->pdo()->prepare('UPDATE forum_threads SET title=:title,body_text=:body,revision=revision+1
                WHERE id=:thread AND revision=:revision AND category_id=:category AND is_locked=:locked');
            $query->execute(['title'=>$source['title'],'body'=>$source['body_text'],'thread'=>$thread,'revision'=>$expectedThread,
                'category'=>$current['category_id'],'locked'=>$current['is_locked']]);
            if($query->rowCount()!==1) {throw new ForumThreadConflict(ForumThreadConflictReason::OpeningRestoreChanged);}
            $history->capture($history->current($customer,$service,$thread,true),$actor,'restored',$sourceRevision);
            return ['threadId'=>$thread,'revision'=>$expectedThread+1,'sourceRevision'=>$sourceRevision];
        },withThread:true,withHistory:true);
    }

    /** @param array<string,mixed> $current
     * @param array<string,mixed> $source */
    private function expected(array $current,array $source,int $threadRevision,int $categoryRevision):void
    {
        if($threadRevision<1 || $threadRevision>=ForumThreadHistory::MAX_REVISION || $categoryRevision<1
            || $current['revision']!==$threadRevision || $current['category_revision']!==$categoryRevision || $current['category_archived']) {
            throw new ForumThreadConflict(ForumThreadConflictReason::RestoreThreadUnavailable);
        }
        if($source['revision']>=$current['revision']) {throw new InvalidArgumentException('Choose an earlier saved version to restore.');}
    }

    /** @param array<string,mixed> $current
     * @param array<string,mixed> $source */
    private function fingerprint(int $customer,int $service,int $actor,array $current,array $source):string
    {
        return hash('sha256',json_encode([$customer,$service,$actor,$current,$source['snapshot_sha256']],JSON_THROW_ON_ERROR));
    }
}
