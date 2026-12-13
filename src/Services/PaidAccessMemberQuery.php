<?php

declare(strict_types=1);
namespace App\Services;

use App\Application;
use DomainException;
use InvalidArgumentException;
use PDO;

/**
     * Bounded owner projections. Private content and source hashes never enter public DTOs.
     */
final class PaidAccessMemberQuery
{
    private readonly PaidAccessWebsite $scope;
    public function __construct(private readonly Application $app){$this->scope=new PaidAccessWebsite($app);}
    public function lock():string{return $this->app->db()->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';}
    public function lockIfActive():string{return $this->app->db()->pdo()->inTransaction()?$this->lock():'';}
    /**
     * @param array<string,int|string|null> $params
     * @return list<array<string,mixed>>
     */
    public function rows(string$sql,array$params=[]):array{return array_values($this->scope->query($sql,$params)->fetchAll(PDO::FETCH_ASSOC));}
    /**
     * @return array{service:array{id:int},website:array{id:int,name:string},siteToken:string,portalKey:?string}
     */
    public function context(int$c,int$s,int$a,string$lock=''):array
    {
        if(min($c,$s,$a)<1){throw new InvalidArgumentException('Choose a valid member workspace.');}
        try{PaidAccessActor::requireCurrent($this->app->db()->pdo(),$a,$c,$lock);}catch(DomainException){throw new DomainException('Member workspace authority changed.',403);}
        $website=$this->scope->ownedSite($c,$s,$lock);
        $id=CustomerSupportGrants::id($website['id']??null);
        $name=$website['name']??null;
        if($id===null||!is_string($name)){throw new PaidAccessMemberConflict();}
        $portal=$this->scope->ownedPortal($id,$c,$s,$lock);
        $key=null;
        if($portal!==null){
            $storedKey=$portal['portal_key']??null;
            if(!is_string($storedKey)){throw new PaidAccessMemberConflict();}
            $key=$storedKey;
        }
        return['service'=>['id'=>$s],'website'=>['id'=>$id,'name'=>$name],
            'siteToken'=>PaidAccessMemberSnapshot::hash([$c,$s,$a,$id,$key]),'portalKey'=>$key];
    }
    /**
     * @return array{id:int,name:string,removedAt:?int}
     */
    public function member(int$website,int$id,string$lock=''):array
    {
        $row=$this->rows('SELECT id,name,revoked_at FROM paid_access_members WHERE website_id=:website AND id=:member'.$lock,['website'=>$website,'member'=>$id])[0]??null;
        if($row===null){throw new DomainException('Member unavailable on this website.',404);}
        return['id'=>(int)$row['id'],'name'=>$row['name'],'removedAt'=>$row['revoked_at']===null?null:(int)$row['revoked_at']];
    }
    /**
     * @return array{hash:?string,expires:?int}
     */
    public function code(int$website,int$member,string$lock=''):array
    {
        $row=$this->rows('SELECT code_hash,code_expires FROM paid_access_members WHERE website_id=:website AND id=:member'.$lock,['website'=>$website,'member'=>$member])[0]??null;
        if($row===null){throw new DomainException('Member unavailable on this website.',404);}
        return['hash'=>$row['code_hash'],'expires'=>$row['code_expires']===null?null:(int)$row['code_expires']];
    }
    public static function like(string$q):string{return'%'.str_replace(['!','%','_'],['!!','!%','!_'],$q).'%';}
    /**
     * @return array<string,mixed>|null
     */
    private function asset(int$website,int$id,string$lock):?array
    {
        $length=$this->app->db()->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite'?'LENGTH(CAST(content AS BLOB))':'LENGTH(content)';
        $row=$this->rows('SELECT id,label,'.$length.' AS bytes FROM paid_access_private_assets WHERE website_id=:website AND id=:asset'.$lock,['website'=>$website,'asset'=>$id])[0]??null;
        if($row===null){return null;}
        if((int)$row['bytes']>PaidAccessDownloads::MAX_PDF_BYTES||(int)$row['bytes']<1){throw new PaidAccessMemberConflict();}
        $body=$this->rows('SELECT content FROM paid_access_private_assets WHERE website_id=:website AND id=:asset'.$lock,['website'=>$website,'asset'=>$id])[0]??null;
        if($body===null||!is_string($body['content'])||strlen($body['content'])!==(int)$row['bytes']){throw new PaidAccessMemberConflict();}
        return['id'=>(int)$row['id'],'label'=>$row['label'],'bytes'=>(int)$row['bytes'],'sha256'=>hash('sha256',$body['content'])];
    }
    /**
     * The internal _binding field is removed before any render/response.
     * @return array<string,mixed>
     */
    public function resource(int$website,int$member,string$kind,int$id,int$generation,int$now,string$lock='',bool$digest=true):array
    {
        $memberRow=$this->member($website,$member,$lock);$publication=null;$attachment=null;$binding=[];
        if($kind==='page'){
            $page=$this->rows('SELECT id,generation,is_published FROM paid_access_private_pages WHERE website_id=:website AND id=:page'.$lock,['website'=>$website,'page'=>$id])[0]??null;
            if($page===null){throw new DomainException('Private page unavailable on this website.',404);}
            // Browsing only needs the title; load protected bytes solely to bind a reviewed grant.
            $publication=$this->rows('SELECT pub.revision,content.title'.($digest?',content.body':'').' FROM paid_access_private_publications pub
                JOIN paid_access_private_page_revisions content ON content.website_id=pub.website_id AND content.page_id=pub.page_id AND content.revision=pub.revision
                WHERE pub.website_id=:website AND pub.page_id=:page AND pub.generation=:generation'.$lock,['website'=>$website,'page'=>$id,'generation'=>$generation])[0]??null;
            if($publication===null){throw new PaidAccessMemberConflict();}
            $attached=$this->rows('SELECT a.asset_id FROM paid_access_private_page_attachments a WHERE a.website_id=:website AND a.page_id=:page AND a.revision=:revision'.$lock,['website'=>$website,'page'=>$id,'revision'=>(int)$publication['revision']])[0]??null;
            if($attached!==null){
                $assetId=(int)$attached['asset_id'];
                $asset=$digest?$this->asset($website,$assetId,$lock):($this->rows('SELECT id,label FROM paid_access_private_assets WHERE website_id=:website AND id=:asset'.$lock,['website'=>$website,'asset'=>$assetId])[0]??null);
                if($asset===null){throw new PaidAccessMemberConflict();}$attachment=['id'=>$assetId,'label'=>$asset['label']];$binding['attachment']=$asset;
            }
            $current=(int)$page['is_published']===1&&(int)$page['generation']===$generation;
            $grant=$this->rows('SELECT revision,expires_at,revoked_at FROM paid_access_page_grants WHERE website_id=:website AND member_id=:member AND page_id=:page AND generation=:generation'.$lock,['website'=>$website,'member'=>$member,'page'=>$id,'generation'=>$generation])[0]??null;
            if(!is_string($publication['title']??null)){throw new PaidAccessMemberConflict();}
            $title=$publication['title'];$binding['publicationRevision']=(int)$publication['revision'];
            if($digest){
                if(!is_string($publication['body']??null)){throw new PaidAccessMemberConflict();}
                $binding['bodyHash']=hash('sha256',$publication['body']);
            }
            $binding+=['currentGeneration'=>(int)$page['generation'],'published'=>(int)$page['is_published']];
        }else{
            $asset=$digest?$this->asset($website,$id,$lock):($this->rows('SELECT id,label FROM paid_access_private_assets WHERE website_id=:website AND id=:asset'.$lock,['website'=>$website,'asset'=>$id])[0]??null);
            if($asset===null){throw new DomainException('Private PDF unavailable on this website.',404);}$title=$asset['label'];$binding['asset']=$asset;$current=true;
            $grant=$this->rows('SELECT revision,expires_at,revoked_at FROM paid_access_asset_grants WHERE website_id=:website AND member_id=:member AND asset_id=:asset'.$lock,['website'=>$website,'member'=>$member,'asset'=>$id])[0]??null;
        }
        $grant=$grant===null?null:['revision'=>(int)$grant['revision'],'expiresAt'=>$grant['expires_at']===null?null:(int)$grant['expires_at'],'revokedAt'=>$grant['revoked_at']===null?null:(int)$grant['revoked_at']];
        $state=$memberRow['removedAt']!==null?'member_removed':(!$current?'historical':($grant===null?'none':($grant['revokedAt']!==null?'revoked':($grant['expiresAt']!==null&&$grant['expiresAt']<=$now?'expired':'active'))));
        $allowed=match($state){'none'=>['grant'],'expired','revoked'=>['restore'],'active'=>['revoke'],default=>[]};
        return['key'=>$kind==='page'?'page:'.$id.':'.$generation:'pdf:'.$id,'kind'=>$kind,'id'=>$id,'generation'=>$generation,'title'=>$title,
            'publicationRevision'=>$publication===null?null:(int)$publication['revision'],'attachment'=>$attachment,'grant'=>$grant,'state'=>$state,
            'suggestedAction'=>in_array($state,['none','expired','revoked'],true)?($state==='none'?'grant':'restore'):null,'allowedActions'=>$allowed,'_binding'=>$binding];
    }
    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    public static function publicResource(array$row):array{unset($row['_binding']);return$row;}
    /**
     * @return array{kind:string,id:int,generation:int}|null
     */
    public static function cursor(?string$before):?array
    {
        if($before===null){return null;}
        if(preg_match('/\A(page|pdf):([1-9][0-9]{0,18})(?::([1-9][0-9]{0,9}))?\z/D',$before,$m)!==1||($m[1]==='page')!==isset($m[3])){throw new InvalidArgumentException('Open a valid member access page.');}
        return['kind'=>$m[1],'id'=>PaidAccessMemberSelection::integer($m[2],1),'generation'=>isset($m[3])?PaidAccessMemberSelection::integer($m[3],1):0];
    }
    /**
     * @return list<array{kind:string,id:int,generation:int}>
     */
    public function candidateIds(int$website,string$search,?string$before,bool$grants,int$member=0):array
    {
        $cursor=self::cursor($before);$out=[];
        foreach(['page','pdf']as$kind){
            if($cursor!==null&&strcmp($kind,$cursor['kind'])<0){continue;}
            $params=['website'=>$website,'search'=>self::like($search)];$after='';
            if($cursor!==null&&$kind===$cursor['kind']){$params['before']=$cursor['id'];$after=' AND p.id<:before';}
            if($kind==='page'){
                if($grants){
                    $params['member']=$member;
                    if($cursor!==null&&$kind===$cursor['kind']){$params['generation']=$cursor['generation'];$after=' AND (p.id<:before OR (p.id=:same_id AND g.generation<:generation))';$params['same_id']=$cursor['id'];}
                    $sql='SELECT p.id,g.generation FROM paid_access_page_grants g JOIN paid_access_private_pages p ON p.website_id=g.website_id AND p.id=g.page_id JOIN paid_access_private_publications pub ON pub.website_id=g.website_id AND pub.page_id=g.page_id AND pub.generation=g.generation JOIN paid_access_private_page_revisions r ON r.website_id=pub.website_id AND r.page_id=pub.page_id AND r.revision=pub.revision WHERE g.website_id=:website AND g.member_id=:member AND r.title LIKE :search ESCAPE \'!\''.$after.' ORDER BY p.id DESC,g.generation DESC LIMIT 21';
                }else{$sql='SELECT p.id,p.generation FROM paid_access_private_pages p JOIN paid_access_private_publications pub ON pub.website_id=p.website_id AND pub.page_id=p.id AND pub.generation=p.generation JOIN paid_access_private_page_revisions r ON r.website_id=pub.website_id AND r.page_id=pub.page_id AND r.revision=pub.revision WHERE p.website_id=:website AND p.is_published=1 AND r.title LIKE :search ESCAPE \'!\''.$after.' ORDER BY p.id DESC LIMIT 21';}
            }else{
                $join=$grants?' JOIN paid_access_asset_grants g ON g.website_id=p.website_id AND g.asset_id=p.id AND g.member_id=:member':'';
                if($grants){$params['member']=$member;}
                $sql='SELECT p.id FROM paid_access_private_assets p'.$join.' WHERE p.website_id=:website AND p.label LIKE :search ESCAPE \'!\''.$after.' ORDER BY p.id DESC LIMIT 21';
            }
            foreach($this->rows($sql,$params)as$row){$out[]=['kind'=>$kind,'id'=>(int)$row['id'],'generation'=>$kind==='page'?(int)$row['generation']:0];}
            if(count($out)>20){break;}
        }
        return$out;
    }
}
