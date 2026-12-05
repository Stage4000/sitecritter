<?php
declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;
use RuntimeException;

/** Transaction participant for immutable, tenant-bound opening-message versions. */
final class ForumThreadHistory
{
    public const MAX_REVISION = 4294967295;
    private const KINDS = ['created','edited','locked','unlocked','moved','restored','baseline'];

    public function __construct(private readonly Application $app) {}

    /**
     * @return array<string,mixed> */
    public function current(int $customer,int $service,int $thread,bool $lock=false):array
    {
        $query=$this->app->db()->pdo()->prepare('SELECT w.id AS website_id,s.customer_id,s.id AS service_id,
            t.id AS thread_id,t.revision,t.category_id,c.revision AS category_revision,c.is_archived,t.is_locked,t.title,t.body_text'
            .ForumWorkspaceRules::SITE_JOINS.' INNER JOIN forum_categories c ON c.website_id=w.id
            INNER JOIN forum_threads t ON t.category_id=c.id WHERE '.ForumWorkspaceRules::SITE_SCOPE.' AND t.id=:thread'
            .($lock && $this->app->db()->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':''));
        $query->execute(['customer'=>$customer,'service'=>$service,'thread'=>$thread]);$row=$query->fetch(PDO::FETCH_ASSOC);
        if(!is_array($row)) {throw new ForumThreadConflict('The thread or its website changed. Open a fresh copy before continuing.');}
        return $this->content($row)+['category_archived'=>(bool)$row['is_archived']];
    }

    /** Caller owns the transaction and current actor/source locks.
     * @param array<string,mixed> $state
     * @return array<string,mixed> */
    public function capture(array $state,int $actor,string $kind,?int $source=null):array
    {
        if(!$this->app->db()->pdo()->inTransaction() || !in_array($kind,self::KINDS,true)) {throw new RuntimeException('Version recording requires an owned transaction.');}
        $state=$this->content($state);
        $prior=$this->find($state,$state['revision']);
        if($prior!==null) {
            foreach(['website_id','customer_id','service_id','thread_id','revision','category_id','is_locked','title','body_text'] as $field) {
                if($prior[$field]!==$state[$field]) {throw new RuntimeException('The saved version no longer matches this thread.');}
            }
            return $prior;
        }
        $snapshot=$state+['mutation'=>$kind,'source_revision'=>$source,'recorded_at'=>gmdate('Y-m-d H:i:s')];
        $digest=$this->digest($snapshot);
        $query=$this->app->db()->pdo()->prepare('INSERT INTO forum_thread_versions
            (website_id,customer_id,service_id,thread_id,revision,category_id,category_revision,is_locked,title,body_text,
             mutation,source_revision,actor_user_id,recorded_at,snapshot_sha256)
            VALUES (:website_id,:customer_id,:service_id,:thread_id,:revision,:category_id,:category_revision,:is_locked,:title,:body_text,
             :mutation,:source_revision,:actor,:recorded_at,:hash)');
        $query->execute($snapshot+['actor'=>$kind==='baseline'?null:$actor,'hash'=>$digest]);
        if($kind!=='baseline') {
            $this->app->audit()->log($actor,'forum.thread_version_recorded','forum_thread',$state['thread_id'],[
                'website_id'=>$state['website_id'],'revision'=>$state['revision'],'mutation'=>$kind,'source_revision'=>$source]);
        }
        return $snapshot+['snapshot_sha256'=>$digest];
    }

    /** @param array<string,mixed> $binding
     * @return array<string,mixed>|null */
    public function find(array $binding,int $revision,bool $lock=false):?array
    {
        $query=$this->app->db()->pdo()->prepare('SELECT * FROM forum_thread_versions
            WHERE website_id=:website AND customer_id=:customer AND service_id=:service AND thread_id=:thread AND revision=:revision'
            .($lock && $this->app->db()->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':''));
        $query->execute(['website'=>$binding['website_id'],'customer'=>$binding['customer_id'],'service'=>$binding['service_id'],
            'thread'=>$binding['thread_id'],'revision'=>$revision]);$row=$query->fetch(PDO::FETCH_ASSOC);
        return is_array($row)?$this->verified($row):null;
    }

    /** @param array<string,mixed> $binding
     * @return array{versions:list<array<string,mixed>>,nextBefore:?int} */
    public function listing(array $binding,?int $before):array
    {
        $sql='SELECT * FROM forum_thread_versions WHERE website_id=:website AND customer_id=:customer
            AND service_id=:service AND thread_id=:thread';
        $params=['website'=>$binding['website_id'],'customer'=>$binding['customer_id'],'service'=>$binding['service_id'],'thread'=>$binding['thread_id']];
        if($before!==null) {$sql.=' AND revision<:before';$params['before']=$before;}
        $query=$this->app->db()->pdo()->prepare($sql.' ORDER BY revision DESC LIMIT 26');$query->execute($params);
        $rows=$query->fetchAll(PDO::FETCH_ASSOC);$next=count($rows)>25?(int)$rows[24]['revision']:null;
        return ['versions'=>array_values(array_map(fn(array $row):array=>$this->verified($row),array_slice($rows,0,25))),'nextBefore'=>$next];
    }

    /** @param array<mixed> $row
     * @return array<string,mixed> */
    public function verified(array $row):array
    {
        $state=$this->content($row);
        if(!in_array($row['mutation']??null,self::KINDS,true) || !is_string($row['recorded_at']??null)
            || preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\z/D',$row['recorded_at'])!==1) {
            throw new RuntimeException('Saved version metadata could not be verified.');
        }
        $source=$row['source_revision']===null?null:$this->integer($row['source_revision'],self::MAX_REVISION);
        if(($row['mutation']==='restored')!==($source!==null)) {throw new RuntimeException('Saved version origin could not be verified.');}
        $snapshot=$state+['mutation'=>$row['mutation'],'source_revision'=>$source,'recorded_at'=>$row['recorded_at']];
        if(!is_string($row['snapshot_sha256']??null) || !hash_equals($this->digest($snapshot),$row['snapshot_sha256'])) {
            throw new RuntimeException('Saved version bytes could not be verified.');
        }
        return $snapshot+['snapshot_sha256'=>$row['snapshot_sha256']];
    }

    /** @param array<mixed> $row
     * @return array<string,mixed> */
    private function content(array $row):array
    {
        $state=[];
        foreach(['website_id','customer_id','service_id','thread_id','category_id'] as $field) {$state[$field]=$this->integer($row[$field]??null,PHP_INT_MAX);}
        foreach(['revision','category_revision'] as $field) {$state[$field]=$this->integer($row[$field]??null,self::MAX_REVISION);}
        if(!in_array($row['is_locked']??null,[0,1,'0','1'],true)) {throw new RuntimeException('Saved thread state could not be verified.');}
        $state['is_locked']=(int)$row['is_locked'];
        foreach(['title'=>120,'body_text'=>6000] as $field=>$limit) {
            $value=$row[$field]??null;
            try {$text=ForumWorkspaceRules::text($value,$limit,'Saved thread text could not be verified.',$field==='body_text');}
            catch(\InvalidArgumentException $error) {throw new RuntimeException('Saved thread text could not be verified.',0,$error);}
            if($text!==$value) {throw new RuntimeException('Saved thread text is not canonical.');}
            $state[$field]=$text;
        }
        return $state;
    }

    private function integer(mixed $value,int $maximum):int
    {
        if((!is_int($value) && !is_string($value)) || preg_match('/\A[1-9][0-9]*\z/D',(string)$value)!==1
            || ($number=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>$maximum]]))===false) {
            throw new RuntimeException('Saved version identity could not be verified.');
        }
        return $number;
    }

    /** @param array<string,mixed> $snapshot */
    private function digest(array $snapshot):string
    {
        return hash('sha256',json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
    }
}
