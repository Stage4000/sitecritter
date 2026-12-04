<?php
declare(strict_types=1);
namespace App\SupportDesk;
use PDO;

/** Conversation-scoped offline proof. No email lookup, user identity or immortal renewal. */
final class Recovery
{
    public const TABLES=[...Transaction::TABLES,'support_workspace_settings','support_requester_keys','support_recovery_operations'];
    private readonly \Closure $clock;
    public function __construct(private readonly PDO $db,?callable $clock=null)
    {$this->clock=$clock===null?static fn():int=>time():\Closure::fromCallable($clock);}
    /** Must share ticket creation's checked transaction. */
    public static function attach(PDO $db,int $conversation,string $proof,int $days,int $now):void
    {
        if($proof===''){return;}
        self::secret($proof);
        if(!$db->inTransaction()||$days<1||$days>30){throw new SupportError('Recovery codes are not enabled for this workspace.',409);}
        $s=$db->prepare('INSERT INTO support_requester_keys(conversation_id,proof_hash,expires_at,revoked) VALUES(?,?,?,0)');
        $s->execute([$conversation,$proof,$now+$days*86400]);
    }
    /** Creation replays must retain the same optional recovery proof as well as the message identity. */
    public static function creationMatches(PDO $db,int $conversation,string $proof):bool
    {
        $s=$db->prepare('SELECT original_creation_proof_hash FROM support_recovery_enrollments WHERE conversation_id=? ORDER BY created_at,operation_id LIMIT 1');
        $s->execute([$conversation]);$original=$s->fetchColumn();
        if($original!==false){return hash_equals((string)$original,$proof);}
        $s=$db->prepare('SELECT proof_hash FROM support_requester_keys WHERE conversation_id=?');$s->execute([$conversation]);$hash=$s->fetchColumn();
        return $hash===false?$proof==='':hash_equals((string)$hash,$proof);
    }
    /** @return array<string,int> */
    public function recover(string $site,string $creation,string $proof,string $operation,string $capability,string $replacement):array
    {
        foreach([$proof,$capability,$replacement]as$value){self::secret($value);}
        if(!preg_match('/\A[A-Za-z0-9_-]{16,64}\z/D',$creation)||!preg_match('/\A[A-Za-z0-9_-]{16,64}\z/D',$operation)) {throw new SupportError('Recovery code was not accepted.',404);}
        if($proof===$replacement||$capability===$replacement){throw new SupportError('Use fresh replacement keys.',400);}
        $digest=hash('sha256',json_encode([$site,$creation,$proof,$capability,$replacement],JSON_THROW_ON_ERROR));
        return Transaction::run($this->db,function()use($site,$creation,$proof,$operation,$capability,$replacement,$digest):array{
            $lock=$this->db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
            $s=$this->db->prepare('SELECT c.id,c.workspace_id,c.requester_hash,c.requester_expires,c.version,
                k.proof_hash,k.expires_at AS recovery_expires,k.revoked FROM support_conversations c
                JOIN support_sites s ON s.id=c.site_id AND s.workspace_id=c.workspace_id
                JOIN support_workspaces w ON w.id=c.workspace_id
                JOIN support_workspace_settings cfg ON cfg.workspace_id=w.id
                JOIN support_requester_keys k ON k.conversation_id=c.id
                WHERE s.public_key=? AND c.creation_key=? AND s.enabled=1 AND w.enabled=1 AND cfg.recovery_days>0'.$lock);
            $s->execute([$site,$creation]);$c=$s->fetch(PDO::FETCH_ASSOC);$now=($this->clock)();
            if(!$c||(int)$c['revoked']||(int)$c['recovery_expires']<=$now){throw new SupportError('Recovery code was not accepted.',404);}
            $s=$this->db->prepare('SELECT request_hash,access_expires FROM support_recovery_operations WHERE conversation_id=? AND operation_id=?'.$lock);
            $s->execute([$c['id'],$operation]);$prior=$s->fetch(PDO::FETCH_ASSOC);
            if($prior){
                if(!hash_equals((string)$prior['request_hash'],$digest)||!hash_equals((string)$c['requester_hash'],hash('sha256',$capability))
                    ||!hash_equals((string)$c['proof_hash'],hash('sha256',$replacement))) {throw new SupportError('Recovery code was not accepted.',404);}
                $expires=(int)$prior['access_expires'];
            }else{
                if(!hash_equals((string)$c['proof_hash'],hash('sha256',$proof))){throw new SupportError('Recovery code was not accepted.',404);}
                if(hash_equals((string)$c['requester_hash'],hash('sha256',$capability))){throw new SupportError('Use fresh replacement keys.',400);}
                $expires=min($now+86400,(int)$c['recovery_expires']);
                $s=$this->db->prepare('UPDATE support_conversations SET requester_hash=?,requester_expires=? WHERE id=?');$s->execute([hash('sha256',$capability),$expires,$c['id']]);
                $s=$this->db->prepare('UPDATE support_requester_keys SET proof_hash=? WHERE conversation_id=?');$s->execute([hash('sha256',$replacement),$c['id']]);
                $s=$this->db->prepare("INSERT INTO support_events(workspace_id,conversation_id,kind,message_id,actor_id,version,created_at) VALUES(?,?,'requester-recovered',NULL,NULL,?,?)");$s->execute([$c['workspace_id'],$c['id'],$c['version'],$now]);
                $s=$this->db->prepare('INSERT INTO support_recovery_operations(conversation_id,operation_id,request_hash,access_expires,created_at) VALUES(?,?,?,?,?)');$s->execute([$c['id'],$operation,$digest,$expires,$now]);
            }
            return ['conversation_id'=>(int)$c['id'],'workspace_id'=>(int)$c['workspace_id'],'access_expires'=>$expires,'recovery_expires'=>(int)$c['recovery_expires']];
        },self::TABLES);
    }
    private static function secret(string $value):void
    {if(!preg_match('/\A[a-f0-9]{64}\z/D',$value)){throw new SupportError('Recovery code was not accepted.',404);}}
}
