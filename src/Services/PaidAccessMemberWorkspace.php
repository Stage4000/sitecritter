<?php

declare(strict_types=1);
namespace App\Services;

use App\Application;
use DomainException;
use InvalidArgumentException;
use RuntimeException;

/**
     * A manual member workflow; the existing owner and protected-delivery policies remain authoritative.
 * @phpstan-import-type MemberReceipt from PaidAccessMemberReceipt
 * @phpstan-import-type MemberReceiptRow from PaidAccessMemberReceipt
 * @psalm-import-type MemberReceipt from PaidAccessMemberReceipt
 * @psalm-import-type MemberReceiptRow from PaidAccessMemberReceipt
 */
final class PaidAccessMemberWorkspace
{
    private const TABLES=['paid_access_private_assets','paid_access_asset_grants','paid_access_private_pages',
        'paid_access_private_page_revisions','paid_access_private_publications','paid_access_page_grants',
        'paid_access_private_page_attachments','paid_access_member_operations'];
    private readonly PaidAccessWebsite $scope;
    private readonly PaidAccessMemberQuery $query;
    private readonly \Closure $clock;
    public function __construct(private readonly Application $app,?callable$clock=null)
    {$this->scope=new PaidAccessWebsite($app);$this->query=new PaidAccessMemberQuery($app);$this->clock=$clock===null?static fn():int=>time():\Closure::fromCallable($clock);}
    private function now():int{return($this->clock)();}
    /**
     * @param array<mixed> $filters
     * @return array<string,mixed>
     */
    public function directory(int$c,int$s,int$a,array$filters=[],?int$before=null):array
    {
        $ctx=$this->query->context($c,$s,$a);
        $search=PaidAccessMemberSelection::search($filters['search']??'');
        $state=$filters['state']??'all';
        if(array_diff(array_keys($filters),['search','state'])!==[]||!is_string($state)
            ||!in_array($state,['all','active','removed','no-access'],true)||$before!==null&&$before<1){
            throw new InvalidArgumentException('Choose valid member filters.');
        }
        $where=match($state){'active','no-access'=>' AND m.revoked_at IS NULL','removed'=>' AND m.revoked_at IS NOT NULL',default=>''};
        $now=$this->now();
        $websiteId=$ctx['website']['id'];
        $params=['website'=>$websiteId,'asset_now'=>$now,'page_now'=>$now];
        $reference=trim($search, ' ');
        if (preg_match('/\A#[0-9]+\z/D',$reference)===1) {
            $memberId=CustomerSupportGrants::id(substr($reference,1));
            // A mistyped numeric reference must not fall back to a broader name search.
            if ($memberId===null) { $where.=' AND 1=0'; }
            else { $where.=' AND m.id=:member';$params['member']=$memberId; }
        } else {
            $where.=" AND m.name LIKE :search ESCAPE '!'";
            $params['search']=PaidAccessMemberQuery::like($search);
        }
        if($before!==null){$where.=' AND m.id<:before';$params['before']=$before;}
        // Keep the counts and the filter on the same saved access rules and one instant.
        $rows=$this->query->rows("SELECT id,name,revoked_at,access_count FROM (
            SELECT m.id,m.name,m.revoked_at,CASE WHEN m.revoked_at IS NULL THEN
                (SELECT COUNT(*) FROM paid_access_asset_grants g
                    JOIN paid_access_private_assets asset ON asset.website_id=g.website_id AND asset.id=g.asset_id
                    WHERE g.website_id=m.website_id AND g.member_id=m.id AND g.revoked_at IS NULL
                      AND (g.expires_at IS NULL OR g.expires_at>:asset_now))
                + (SELECT COUNT(*) FROM paid_access_page_grants g
                    JOIN paid_access_private_pages p ON p.website_id=g.website_id AND p.id=g.page_id AND p.generation=g.generation
                    JOIN paid_access_private_publications pub ON pub.website_id=p.website_id AND pub.page_id=p.id AND pub.generation=p.generation
                    WHERE g.website_id=m.website_id AND g.member_id=m.id AND p.is_published=1 AND g.revoked_at IS NULL
                      AND (g.expires_at IS NULL OR g.expires_at>:page_now))
                ELSE 0 END AS access_count
            FROM paid_access_members m
            WHERE m.website_id=:website".$where."
        ) AS member_rows".($state==='no-access'?' WHERE access_count=0':'').' ORDER BY id DESC LIMIT 21',$params);
        $next=count($rows)>20?(int)$rows[19]['id']:null;
        $members=[];
        foreach(array_slice($rows,0,20)as$row){
            $members[]=['id'=>(int)$row['id'],'name'=>$row['name'],
                'removedAt'=>$row['revoked_at']===null?null:(int)$row['revoked_at'],'currentAccessCount'=>(int)$row['access_count']];
        }
        // The default empty active directory is not necessarily a new site.
        // Probe only its own removed history; no names, counts or other sites'
        // records are needed to offer the recovery link.
        $hasRemovedHistory=$members===[] && $search==='' && $state==='active' && $before===null
            && $this->query->rows('SELECT 1 FROM paid_access_members WHERE website_id=:website AND revoked_at IS NOT NULL LIMIT 1',
                ['website'=>$websiteId])!==[];
        return$ctx+['search'=>$search,'state'=>$state,'before'=>$before,'nextBefore'=>$next,'members'=>$members,
            'hasRemovedHistory'=>$hasRemovedHistory];
    }
    /**
     * @return array<string,mixed>
     */
    public function detail(int$c,int$s,int$a,int$member,?string$before=null,string$search=''):array
    {
        $ctx=$this->memberContext($c,$s,$a,$member);$search=PaidAccessMemberSelection::search(trim($search, ' '));
        $websiteId=$ctx['website']['id'];
        $ids=$this->query->candidateIds($websiteId,$search,$before,true,$member);
        $next=count($ids)>20?$this->key($ids[19]):null;$pages=[];$pdfs=[];$history=[];
        foreach(array_slice($ids,0,20)as$id){$row=PaidAccessMemberQuery::publicResource($this->query->resource($websiteId,$member,$id['kind'],$id['id'],$id['generation'],$this->now(),digest:false));
            if($row['state']==='active'){if($row['kind']==='page'){$pages[]=$row;}else{$pdfs[]=$row;}}else{$history[]=$row;}}
        $code=$this->query->code($websiteId,$member);$codeState=$code['hash']===null?'absent':($code['expires']!==null&&$code['expires']>$this->now()?'current':'expired');
        return$ctx+['currentPages'=>$pages,'currentPdfs'=>$pdfs,'history'=>$history,'before'=>$before,'nextBefore'=>$next,'accessSearch'=>$search,
            'canChange'=>$ctx['member']['removedAt']===null,'canIssueCode'=>$ctx['member']['removedAt']===null,'code'=>['state'=>$codeState,'expiresAt'=>$code['expires']]];
    }
    /**
     * @return array{service:array{id:int},website:array{id:int,name:string},siteToken:string,portalKey:?string,member:array{id:int,name:string,removedAt:?int},memberToken:string}
     */
    private function memberContext(int$c,int$s,int$a,int$member,string$lock=''):array
    {
        if($member<1){throw new InvalidArgumentException('Choose a valid member.');}
        $ctx=$this->query->context($c,$s,$a,$lock);$m=$this->query->member($ctx['website']['id'],$member,$lock);
        return$ctx+['member'=>$m,'memberToken'=>PaidAccessMemberSnapshot::hash([$ctx['siteToken'],$m])];
    }
    /**
     * @param array{service:array{id:int},website:array{id:int,name:string},siteToken:string,portalKey:?string,member:array{id:int,name:string,removedAt:?int},memberToken:string} $ctx
     */
    private function active(array$ctx):void{if($ctx['member']['removedAt']!==null){throw new PaidAccessMemberConflict();}}
    /**
     * @return array<string,mixed>
     */
    public function createMember(int$c,int$s,int$a,mixed$name,string$expectedSiteToken,string$operation):array
    {
        try{$name=PaidAccessMemberWrite::name($name);}catch(DomainException$error){throw new InvalidArgumentException($error->getMessage());}
        PaidAccessMemberSnapshot::fingerprint($expectedSiteToken);PaidAccessMemberSnapshot::operation($operation);
        $request=PaidAccessMemberSnapshot::hash(['create_member',$c,$s,$a,$name,$expectedSiteToken]);
        return$this->scope->ownerWrite($c,$s,$a,self::TABLES,function(int$website,bool$portal)use($c,$s,$a,$name,$expectedSiteToken,$operation,$request):array{
            $ctx=$this->query->context($c,$s,$a,$this->query->lock());$prior=$this->operation($website,$operation);
            if($prior!==null){return$this->replay($ctx,$prior,$request);}
            if(!hash_equals($ctx['siteToken'],$expectedSiteToken)){throw new PaidAccessMemberConflict();}
            $id=(new PaidAccessMemberWrite($this->app))->create($website,$portal,$c,$s,$a,$name);
            $ctx=$this->memberContext($c,$s,$a,$id,$this->query->lock());
            return$this->record($ctx,$c,$s,$a,$operation,'create_member',$request,[]);
        });
    }
    /**
     * @param array<mixed> $changes
     * @return array<string,mixed>
     */
    public function choices(int$c,int$s,int$a,int$member,array$changes=[],string$search='',?string$before=null):array
    {
        $ctx=$this->memberContext($c,$s,$a,$member);$this->active($ctx);$changes=PaidAccessMemberSelection::normalize($changes,true);$search=PaidAccessMemberSelection::search($search);
        $ids=$this->query->candidateIds($ctx['website']['id'],$search,$before,false);$next=count($ids)>20?$this->key($ids[19]):null;$candidates=[];$selection=[];
        foreach(array_slice($ids,0,20)as$id){$candidates[]=PaidAccessMemberQuery::publicResource($this->query->resource($ctx['website']['id'],$member,$id['kind'],$id['id'],$id['generation'],$this->now(),digest:false));}
        foreach($changes as$change){
            try{$row=$this->query->resource($ctx['website']['id'],$member,$change['kind'],$change['id'],$change['generation'],$this->now(),digest:false);$issue=$this->validChange($row,$change)?null:'access_changed';$row=PaidAccessMemberQuery::publicResource($row);}
            catch(PaidAccessMemberConflict){$row=['key'=>$this->key($change),'kind'=>$change['kind'],'id'=>$change['id'],'generation'=>$change['generation'],'title'=>'Publication unavailable','publicationRevision'=>null,'attachment'=>null,'grant'=>null,'state'=>'historical','suggestedAction'=>null,'allowedActions'=>[]];$issue='publication_changed';}
            $selection[]=array_merge($row,['action'=>$change['action'],'days'=>$change['days'],'revision'=>$change['revision'],'issue'=>$issue]);
        }
        return$ctx+['candidates'=>$candidates,'selection'=>$selection,'changes'=>$changes,'search'=>$search,'before'=>$before,'nextBefore'=>$next];
    }
    /**
     * @param array<mixed> $changes
     * @return array<string,mixed>
     */
    public function review(int$c,int$s,int$a,int$member,array$changes):array
    {
        $ctx=$this->memberContext($c,$s,$a,$member);$changes=PaidAccessMemberSelection::normalize($changes);$plan=$this->plan($ctx,$changes,'');
        return$ctx+['reviewKind'=>'access','changes'=>$changes,'rows'=>$plan['rows'],'fingerprint'=>$plan['fingerprint']];
    }
    /**
     * @param array{service:array{id:int},website:array{id:int,name:string},siteToken:string,portalKey:?string,member:array{id:int,name:string,removedAt:?int},memberToken:string} $ctx
     * @param list<array{kind:string,id:int,generation:int,action:string,days:int,revision:?int}> $changes
     * @return array{rows:list<array<string,mixed>>,fingerprint:string}
     */
    private function plan(array$ctx,array$changes,string$lock):array
    {
        $this->active($ctx);$rows=[];$binding=[];
        foreach($changes as$change){$source=$this->query->resource($ctx['website']['id'],$ctx['member']['id'],$change['kind'],$change['id'],$change['generation'],$this->now(),$lock);
            if(!$this->validChange($source,$change)){throw new PaidAccessMemberConflict();}
            $binding[]=['change'=>$change,'source'=>$source];$rows[]=array_merge(PaidAccessMemberQuery::publicResource($source),['action'=>$change['action'],'days'=>$change['days'],'revision'=>$change['revision']]);}
        return['rows'=>$rows,'fingerprint'=>PaidAccessMemberSnapshot::hash([$ctx['siteToken'],$ctx['memberToken'],$binding])];
    }
    /**
     * @param array<string,mixed> $row
     * @param array<string,mixed> $change
     */
    private function validChange(array$row,array$change):bool
    {
        if(!in_array($change['action'],$row['allowedActions'],true)){return false;}
        return$change['action']==='grant'?$row['grant']===null:($row['grant']!==null&&$row['grant']['revision']===$change['revision']);
    }
    /**
     * @param array<mixed> $changes
     * @return array<string,mixed>
     */
    public function confirm(int$c,int$s,int$a,int$member,array$changes,string$fingerprint,string$operation,bool$confirmed):array
    {
        if(!$confirmed){throw new InvalidArgumentException('Confirm the reviewed access changes.');}
        $changes=PaidAccessMemberSelection::normalize($changes);PaidAccessMemberSnapshot::fingerprint($fingerprint);PaidAccessMemberSnapshot::operation($operation);
        $request=PaidAccessMemberSnapshot::hash(['access',$c,$s,$a,$member,$changes,$fingerprint]);
        return$this->scope->ownerWrite($c,$s,$a,self::TABLES,function(int$website)use($c,$s,$a,$member,$changes,$fingerprint,$operation,$request):array{
            $ctx=$this->memberContext($c,$s,$a,$member,$this->query->lock());$prior=$this->operation($website,$operation);
            if($prior!==null){return$this->replay($ctx,$prior,$request);}
            $plan=$this->plan($ctx,$changes,$this->query->lock());if(!hash_equals($fingerprint,$plan['fingerprint'])){throw new PaidAccessMemberConflict();}
            $now=$this->now();$write=new PaidAccessGrantWrite($this->app);$rows=[];
            foreach($changes as$change){
                if($change['kind']==='page'){
                    if($change['action']==='revoke'){$write->revokePage($website,$a,$change['id'],$change['generation'],$member,$change['revision'],$now);}
                    else{$write->grantPage($website,$a,$change['id'],$change['generation'],$member,$change['days'],$change['revision'],$now);}
                }else{
                    if($change['action']==='revoke'){$write->revokePdf($website,$a,$member,$change['id'],$change['revision'],$now);}
                    else{$write->grantPdf($website,$a,$member,$change['id'],$change['days'],$change['revision'],$now);}
                }
                $result=$this->query->resource($website,$member,$change['kind'],$change['id'],$change['generation'],$now,$this->query->lock());
                $revision=$result['grant']['revision']??null;$expires=$result['grant']['expiresAt']??null;$revoked=$result['grant']['revokedAt']??null;
                if(!is_int($revision)||$revision<1||($expires!==null&&!is_int($expires))||($revoked!==null&&!is_int($revoked))){
                    throw new RuntimeException('Member receipt could not be verified.');
                }
                $rows[]=['kind'=>$change['kind'],'id'=>$change['id'],'generation'=>$change['generation'],'revision'=>$revision,'expiresAt'=>$expires,'revokedAt'=>$revoked];
            }
            return$this->record($ctx,$c,$s,$a,$operation,'access',$request,$rows,$now);
        });
    }
    /**
     * @return array<string,mixed>
     */
    public function codeReview(int$c,int$s,int$a,int$member):array
    {
        $ctx=$this->memberContext($c,$s,$a,$member);$this->active($ctx);$code=$this->query->code($ctx['website']['id'],$member);
        $current=$code['hash']!==null&&$code['expires']!==null&&$code['expires']>$this->now();
        return$ctx+['reviewKind'=>'code','fingerprint'=>$this->codeFingerprint($ctx,$code),'requiresReplacement'=>$current,'codeExpiresAt'=>$code['expires']];
    }
    /**
     * @param array<string,mixed> $ctx
     * @param array<string,mixed> $code
     */
    private function codeFingerprint(array$ctx,array$code):string{return PaidAccessMemberSnapshot::hash([$ctx['memberToken'],$code]);}
    /**
     * @return array<string,mixed>
     */
    public function issueCode(int$c,int$s,int$a,int$member,string$fingerprint,string$operation,bool$replaceConfirmed):array
    {
        PaidAccessMemberSnapshot::fingerprint($fingerprint);PaidAccessMemberSnapshot::operation($operation);$request=PaidAccessMemberSnapshot::hash(['issue_code',$c,$s,$a,$member,$fingerprint,$replaceConfirmed]);
        return$this->scope->ownerWrite($c,$s,$a,self::TABLES,function(int$website)use($c,$s,$a,$member,$fingerprint,$operation,$replaceConfirmed,$request):array{
            $ctx=$this->memberContext($c,$s,$a,$member,$this->query->lock());$prior=$this->operation($website,$operation);if($prior!==null){return$this->replay($ctx,$prior,$request);}
            $this->active($ctx);$before=$this->query->code($website,$member,$this->query->lock());
            if(!hash_equals($fingerprint,$this->codeFingerprint($ctx,$before))||($before['hash']!==null&&$before['expires']>$this->now()&&!$replaceConfirmed)){throw new PaidAccessMemberConflict();}
            $now=$this->now();$code=(new PaidAccessMemberWrite($this->app))->code($website,$a,$member,$now);
            $result=$this->record($ctx,$c,$s,$a,$operation,'issue_code',$request,[],$now,hash('sha256',$code));$result['code']=$code;return$result;
        });
    }
    /**
     * @return array<string,mixed>
     */
    public function revokeReview(int$c,int$s,int$a,int$member):array{$ctx=$this->memberContext($c,$s,$a,$member);$this->active($ctx);return$ctx+['reviewKind'=>'member','fingerprint'=>$ctx['memberToken']];}
    /**
     * @return array<string,mixed>
     */
    public function revokeMember(int$c,int$s,int$a,int$member,string$fingerprint,string$operation,bool$confirmed):array
    {
        if(!$confirmed){throw new InvalidArgumentException('Confirm removal of this member’s access.');}PaidAccessMemberSnapshot::fingerprint($fingerprint);PaidAccessMemberSnapshot::operation($operation);
        $request=PaidAccessMemberSnapshot::hash(['revoke_member',$c,$s,$a,$member,$fingerprint]);
        return$this->scope->ownerWrite($c,$s,$a,self::TABLES,function(int$website)use($c,$s,$a,$member,$fingerprint,$operation,$request):array{
            $ctx=$this->memberContext($c,$s,$a,$member,$this->query->lock());$prior=$this->operation($website,$operation);if($prior!==null){return$this->replay($ctx,$prior,$request);}
            $this->active($ctx);if(!hash_equals($fingerprint,$ctx['memberToken'])){throw new PaidAccessMemberConflict();}
            (new PaidAccessMemberWrite($this->app))->revoke($website,$a,$member,$this->now());$ctx=$this->memberContext($c,$s,$a,$member,$this->query->lock());
            return$this->record($ctx,$c,$s,$a,$operation,'revoke_member',$request,[]);
        });
    }
    /**
     * @return array<string,mixed>
     */
    public function receipt(int$c,int$s,int$a,int$member,string$operation):array
    {
        PaidAccessMemberSnapshot::operation($operation);$ctx=$this->memberContext($c,$s,$a,$member);$row=$this->operation($ctx['website']['id'],$operation);
        if($row===null||$row['member_id']!==$member||$row['actor_user_id']!==$a||$row['customer_id']!==$c||$row['service_id']!==$s){throw new DomainException('Member operation unavailable.',404);}
        return$this->envelope($ctx,$row,true);
    }
    /**
     * @return array{member_id:int,actor_user_id:int,customer_id:int,service_id:int,request_hash:string,result_hash:string,result_json:string,action:string,operation_id:string,code_hash:?string}|null
     */
    private function operation(int$website,string$operation):?array
    {
        $row=$this->query->rows('SELECT * FROM paid_access_member_operations WHERE website_id=:website AND operation_id=:operation'.$this->query->lockIfActive(),['website'=>$website,'operation'=>$operation])[0]??null;
        if($row===null){return null;}
        $member=CustomerSupportGrants::id($row['member_id']??null);
        $actor=CustomerSupportGrants::id($row['actor_user_id']??null);
        $customer=CustomerSupportGrants::id($row['customer_id']??null);
        $service=CustomerSupportGrants::id($row['service_id']??null);
        $requestHash=$row['request_hash']??null;$resultHash=$row['result_hash']??null;
        $json=$row['result_json']??null;$action=$row['action']??null;$operationId=$row['operation_id']??null;
        $codeHash=$row['code_hash']??null;
        if($member===null||$actor===null||$customer===null||$service===null||!is_string($requestHash)||!is_string($resultHash)
            ||!is_string($json)||!is_string($action)||!is_string($operationId)||($codeHash!==null&&!is_string($codeHash))){
            throw new RuntimeException('Member receipt could not be verified.');
        }
        return ['member_id'=>$member,'actor_user_id'=>$actor,'customer_id'=>$customer,'service_id'=>$service,'request_hash'=>$requestHash,
            'result_hash'=>$resultHash,'result_json'=>$json,'action'=>$action,'operation_id'=>$operationId,'code_hash'=>$codeHash];
    }
    /**
     * @param array{service:array{id:int},website:array{id:int,name:string},siteToken:string,portalKey:?string}|array{service:array{id:int},website:array{id:int,name:string},siteToken:string,portalKey:?string,member:array{id:int,name:string,removedAt:?int},memberToken:string} $ctx
     * @param array{member_id:int,actor_user_id:int,customer_id:int,service_id:int,request_hash:string,result_hash:string,result_json:string,action:string,operation_id:string,code_hash:?string} $row
     * @return array<string,mixed>
     */
    private function replay(array$ctx,array$row,string$request):array
    {
        if(!hash_equals($row['request_hash'],$request)){throw new PaidAccessMemberConflict();}
        if(!isset($ctx['member'])){$ctx['member']=$this->query->member($ctx['website']['id'],$row['member_id'],$this->query->lock());$ctx['memberToken']=PaidAccessMemberSnapshot::hash([$ctx['siteToken'],$ctx['member']]);}
        return$this->envelope($ctx,$row,true);
    }
    /**
     * @param array{service:array{id:int},website:array{id:int,name:string},siteToken:string,portalKey:?string,member:array{id:int,name:string,removedAt:?int},memberToken:string} $ctx
     * @param list<MemberReceiptRow> $rows
     * @return array<string,mixed>
     */
    private function record(array$ctx,int$c,int$s,int$a,string$operation,string$action,string$request,array$rows,?int$now=null,?string$codeHash=null):array
    {
        $now??=$this->now();$receipt=['operation'=>$operation,'action'=>$action,'memberId'=>$ctx['member']['id'],'createdAt'=>$now,'codeExpiresAt'=>$action==='issue_code'?$now+PaidAccessDownloads::CODE_SECONDS:null,'rows'=>$rows];
        $json=json_encode($receipt,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);if(strlen($json)>32768){throw new InvalidArgumentException('Choose fewer access changes.');}
        $resultHash=$this->stateHash($ctx,$receipt);
        $this->scope->query('INSERT INTO paid_access_member_operations(website_id,service_id,customer_id,actor_user_id,operation_id,action,member_id,request_hash,result_hash,result_json,code_hash,created_at) VALUES(:website,:service,:customer,:actor,:operation,:action,:member,:request,:result,:json,:code,:created)',
            ['website'=>$ctx['website']['id'],'service'=>$s,'customer'=>$c,'actor'=>$a,'operation'=>$operation,'action'=>$action,'member'=>$ctx['member']['id'],'request'=>$request,'result'=>$resultHash,'json'=>$json,'code'=>$codeHash,'created'=>$now]);
        return['receipt'=>$receipt,'replayed'=>false,'current'=>true,'code'=>null,'codeState'=>$action==='issue_code'?'current':null];
    }
    /**
     * @param array{service:array{id:int},website:array{id:int,name:string},siteToken:string,portalKey:?string,member:array{id:int,name:string,removedAt:?int},memberToken:string} $ctx
     * @param MemberReceipt $receipt
     */
    private function stateHash(array$ctx,array$receipt):string
    {
        $binding=[$ctx['siteToken'],$this->query->member($ctx['website']['id'],$ctx['member']['id'])];
        if($receipt['action']==='issue_code'){$binding[]=$this->query->code($ctx['website']['id'],$ctx['member']['id']);}
        foreach($receipt['rows']as$row){$binding[]=$this->query->resource($ctx['website']['id'],$ctx['member']['id'],$row['kind'],$row['id'],$row['generation'],$this->now());}
        return PaidAccessMemberSnapshot::hash($binding);
    }
    /**
     * @param array{service:array{id:int},website:array{id:int,name:string},siteToken:string,portalKey:?string,member:array{id:int,name:string,removedAt:?int},memberToken:string} $ctx
     * @param array{member_id:int,actor_user_id:int,customer_id:int,service_id:int,request_hash:string,result_hash:string,result_json:string,action:string,operation_id:string,code_hash:?string} $row
     * @return array<string,mixed>
     */
    private function envelope(array$ctx,array$row,bool$replayed):array
    {
        $receipt=PaidAccessMemberReceipt::decode($row['result_json']);
        if($receipt['memberId']!==$ctx['member']['id']||$receipt['action']!==$row['action']||$receipt['operation']!==$row['operation_id']){throw new RuntimeException('Member receipt could not be verified.');}
        try{$current=hash_equals($row['result_hash'],$this->stateHash($ctx,$receipt));}catch(DomainException){$current=false;}
        $codeState=null;
        if($receipt['action']==='issue_code'){$code=$this->query->code($ctx['website']['id'],$ctx['member']['id']);$same=$ctx['member']['removedAt']===null&&$row['code_hash']!==null&&is_string($code['hash'])&&hash_equals($row['code_hash'],$code['hash'])&&$code['expires']===$receipt['codeExpiresAt'];$codeState=$same?($code['expires']>$this->now()?'current':'expired'):'not_current';$current=$current&&$codeState==='current';}
        return['receipt'=>$receipt,'replayed'=>$replayed,'current'=>$current,'code'=>null,'codeState'=>$codeState];
    }
    /**
     * @param array<string,mixed> $row
     */
    private function key(array$row):string{return$row['kind']==='page'?'page:'.$row['id'].':'.$row['generation']:'pdf:'.$row['id'];}
}
