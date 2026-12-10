<?php

declare(strict_types=1);
namespace App\Services;

use App\Application;
use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/** Private same-site authored snapshots; insertion never writes a page. */
final class BuilderSectionLibrary
{
    public const MAX_SECTIONS = 200;
    private const MAX_SOURCE_BYTES = 6291456;
    private const TABLES = ['users','user_roles','roles','services','plans','websites','website_pages',
        'website_page_revisions','website_assets','audit_logs','website_builder_sections','website_builder_section_operations'];
    public function __construct(private readonly Application $app) {}

    /** @return array<mixed> */
    public function workspace(int $customer,int $service,int $actor,string $search='',?int $before=null,?callable $authorize=null):array
    {
        if(strlen($search)>320 || !mb_check_encoding($search,'UTF-8') || mb_strlen($search)>80 || preg_match('/[\x00-\x1F\x7F]/',$search)) {
            throw new BuilderSectionValidationException('Use a section search of 80 characters or fewer.');
        }
        return $this->guard($customer,$service,$actor,$authorize,function(PDO $pdo,array $context)use($search,$before):array {
            $sql='SELECT * FROM website_builder_sections WHERE website_id=:website';$parameters=['website'=>$context['website']['id']];
            if($search!=='') { $sql.=" AND name LIKE :search ESCAPE '!'";$parameters['search']='%'.strtr($search,['!'=>'!!','%'=>'!%','_'=>'!_']).'%'; }
            if($before!==null) { if($before<1)throw new DomainException('Section page unavailable.');$sql.=' AND id<:before';$parameters['before']=$before; }
            $query=$pdo->prepare($sql.' ORDER BY id DESC LIMIT 26');$query->execute($parameters);$rows=$query->fetchAll(PDO::FETCH_ASSOC);
            $next=null;if(count($rows)>25) { array_pop($rows);$next=(int)$rows[24]['id']; }
            return $context+['sections'=>array_map(fn(array $row):array=>$this->summary($row),$rows),
                'search'=>$search,'before'=>$before,'nextBefore'=>$next];
        });
    }

    private const MAX_REFERENCE_BYTES = 6291456;

    /** Export only authored names and stored blocks, never account or operation metadata.
     * @return string Complete JSON document, or no document on any failure. */
    public function download(int $customer,int $service,int $actor,?callable $authorize=null):string
    {
        return $this->guard($customer,$service,$actor,$authorize,function(PDO $pdo,array $context):string {
            if (!is_array($context['website'] ?? null) || !is_int($context['website']['id'] ?? null) || $context['website']['id'] < 1) {
                throw new RuntimeException('This website library is unavailable.');
            }
            $website = $context['website']['id'];
            $list = $pdo->prepare('SELECT id FROM website_builder_sections WHERE website_id=? ORDER BY id ASC LIMIT 201');
            $list->execute([$website]);
            $ids = $list->fetchAll(PDO::FETCH_COLUMN);
            $list->closeCursor();
            if (count($ids) > self::MAX_SECTIONS) {
                throw new BuilderSectionConflict('The section download exceeds the library limit. No partial file was returned.');
            }

            $bytes = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
                ? 'OCTET_LENGTH(block_json)' : 'LENGTH(CAST(block_json AS BLOB))';
            $statement = $pdo->prepare('SELECT name,block_sha256,
                CASE WHEN '.$bytes.'<='.BuilderPageSubmission::MAX_BYTES.' THEN block_json ELSE NULL END AS block_json
                FROM website_builder_sections WHERE website_id=? AND id=?');
            $body = '{"schema":1,"kind":"sitecritter-section-reference","sections":[';
            $end = ']}';
            foreach ($ids as $index => $id) {
                $statement->execute([$website,$id]);
                $row = $statement->fetch(PDO::FETCH_ASSOC);
                $statement->closeCursor();
                if (!is_array($row) || !is_string($row['name'] ?? null)) {
                    throw new RuntimeException('Saved section could not be verified.');
                }
                $entry = self::json(['name'=>self::validateName($row['name']),'block'=>$this->storedBlock($row)]);
                $separator = $index === 0 ? '' : ',';
                if (strlen($body) + strlen($separator) + strlen($entry) + strlen($end) > self::MAX_REFERENCE_BYTES) {
                    throw new BuilderSectionConflict('The section download exceeds 6 MiB. No partial file was returned.');
                }
                $body .= $separator . $entry;
            }
            return $body . $end;
        });
    }

    /** @return array<mixed> */
    public function captureContext(int $customer,int $service,int $actor,?int $page=null,?int $position=null,?int $pageBefore=null,?callable $authorize=null):array
    {
        return $this->guard($customer,$service,$actor,$authorize,function(PDO $pdo,array $context)use($customer,$service,$actor,$page,$position,$pageBefore):array {
            $byteLength = self::sourceByteLength($pdo);
            $sql='SELECT p.id,p.title,p.current_revision_id AS currentRevisionId,r.revision_number AS revisionNumber,
                CASE WHEN r.content_json IS NOT NULL AND '.$byteLength.'<='.self::MAX_SOURCE_BYTES.' THEN 1 ELSE 0 END AS within_limit
                FROM website_pages p INNER JOIN website_page_revisions r ON r.id=p.current_revision_id AND r.page_id=p.id
                WHERE p.website_id=:website';
            $parameters=['website'=>$context['website']['id']];
            if($pageBefore!==null) { if($pageBefore<1)throw new DomainException('Saved page unavailable.');$sql.=' AND p.id<:before';$parameters['before']=$pageBefore; }
            $query=$pdo->prepare($sql.' ORDER BY p.id DESC LIMIT 26');$query->execute($parameters);$pages=$query->fetchAll(PDO::FETCH_ASSOC);
            $next=null;if(count($pages)>25) { array_pop($pages);$next=(int)$pages[24]['id']; }
            // Fetch and inspect one bounded immutable revision at a time. The
            // page list must not buffer every page's complete JSON.
            $content=$pdo->prepare('SELECT r.content_json FROM website_page_revisions r
                WHERE r.id=? AND r.page_id=? AND '.$byteLength.'<='.self::MAX_SOURCE_BYTES);
            foreach($pages as &$choice) {
                $choice['eligible']=false;$choice['issue']='Save this page using the block editor first.';
                $withinLimit=(int)$choice['within_limit']===1;
                unset($choice['within_limit']);
                if(!$withinLimit) { $choice['issue']='This saved page is too large to inspect.'; continue; }
                try {
                    $content->execute([$choice['currentRevisionId'],$choice['id']]);
                    try {
                        $eligibility=self::sourceEligibility($content->fetchColumn());
                    } finally { $content->closeCursor(); }
                    $choice=array_replace($choice,$eligibility);
                }catch(Throwable) { $choice['issue']='This saved page could not be verified.'; }
            }
            unset($choice);
            $source=null;$blocks=[];$candidate=null;
            if($page!==null) {
                $saved=$this->source($pdo,(int)$context['website']['id'],$page);$source=$saved['source'];
                foreach($saved['blocks'] as $index=>$raw) {
                    $block=$this->canonicalBlock($pdo,$context,$customer,$service,$actor,$raw,false);
                    $hash=hash('sha256',self::json($block));
                    $blocks[]=['position'=>$index,'type'=>$block['type'],'heading'=>$block['heading'],'hash'=>$hash];
                    if($position===$index) { $block=$this->canonicalBlock($pdo,$context,$customer,$service,$actor,$raw,true);
                        $candidate=['block'=>$block,'hash'=>$hash,'position'=>$index,'type'=>$block['type'],'heading'=>$block['heading'],
                            'suggestedName'=>self::suggestedName($block['heading'],$block['type'])]; }
                }
                if($position!==null && $candidate===null)throw new BuilderSectionConflict('This saved section changed. Choose it again from the saved page.');
            }
            return $context+['sourcePages'=>$pages,'pageBefore'=>$pageBefore,'nextPageBefore'=>$next,'source'=>$source,'blocks'=>$blocks,'candidate'=>$candidate];
        });
    }

    /** @return array{receipt:array<mixed>,replayed:bool} */
    public function capture(int $customer,int $service,int $actor,int $page,int $sourceRevision,int $position,string $expectedHash,string $name,string $key,bool $confirmed,?callable $authorize=null):array
    {
        $name=self::validateName($name);self::key($key);self::digest($expectedHash);
        if(!$confirmed)throw new BuilderSectionValidationException('Confirm saving this reviewed section.');
        if($page<1 || $sourceRevision<1 || $position<0 || $position>=BuilderBlockStack::MAX_BLOCKS)throw new BuilderSectionValidationException('Choose a saved page section.');
        $intent=['capture',$page,$sourceRevision,$position,$expectedHash,$name];
        return $this->mutate($customer,$service,$actor,$key,$intent,$authorize,function(PDO $pdo,array $context)use($customer,$service,$actor,$page,$sourceRevision,$position,$expectedHash,$name):array {
            $saved=$this->source($pdo,(int)$context['website']['id'],$page);
            if((int)$saved['source']['currentRevisionId']!==$sourceRevision || !isset($saved['blocks'][$position]))throw new BuilderSectionConflict('The saved page changed. Keep the name and review its current section before saving.');
            $block=$this->canonicalBlock($pdo,$context,$customer,$service,$actor,$saved['blocks'][$position],true);$json=self::json($block);
            if(!hash_equals($expectedHash,hash('sha256',$json)))throw new BuilderSectionConflict('The saved section changed. Review it again.');
            $count=$pdo->prepare('SELECT COUNT(*) FROM website_builder_sections WHERE website_id=?');$count->execute([$context['website']['id']]);
            if((int)$count->fetchColumn()>=self::MAX_SECTIONS)throw new BuilderSectionValidationException('This website has 200 saved sections. Delete an unused library entry before saving another; page copies are unaffected.');
            $now=gmdate('Y-m-d H:i:s');$insert=$pdo->prepare('INSERT INTO website_builder_sections
                (website_id,revision,name,block_json,block_sha256,source_page_id,source_revision_id,source_revision_number,source_position,source_title,created_by_user_id,created_at,updated_at)
                VALUES(?,1,?,?,?,?,?,?,?,?,?,?,?)');
            $insert->execute([$context['website']['id'],$name,$json,$expectedHash,$page,$sourceRevision,$saved['source']['revisionNumber'],$position,$saved['source']['title'],$actor,$now,$now]);
            $id=(int)$pdo->lastInsertId();$this->audit($actor,'captured',$id,(int)$context['website']['id'],'1');
            return $this->receipt('capture',$context,$customer,$service,$actor,$id,'1',$name,false);
        });
    }

    /** @return array<mixed> */
    public function load(int $customer,int $service,int $actor,int $id,?int $revision=null,?callable $authorize=null):array
    {
        return $this->guard($customer,$service,$actor,$authorize,function(PDO $pdo,array $context)use($customer,$service,$actor,$id,$revision):array {
            $row=$this->row($pdo,(int)$context['website']['id'],$id);
            if($revision!==null && (string)$row['revision']!==(string)$revision)throw new BuilderSectionConflict('This library entry changed. Keep the page editor open and reload the section choice.');
            $block=$this->canonicalBlock($pdo,$context,$customer,$service,$actor,$this->storedBlock($row),true);
            return $context+['section'=>$this->summary($row)+['block'=>$block]];
        });
    }

    /** Management remains possible when referenced media is unavailable.
     * @return array<mixed> */
    public function manage(int $customer,int $service,int $actor,int $id,?callable $authorize=null):array
    {
        return $this->guard($customer,$service,$actor,$authorize,function(PDO $pdo,array $context)use($customer,$service,$actor,$id):array {
            $row=$this->row($pdo,(int)$context['website']['id'],$id);$block=$this->storedBlock($row);$available=true;$notice='';
            try { $block=$this->canonicalBlock($pdo,$context,$customer,$service,$actor,$block,true); }
            catch(BuilderSectionValidationException $error) { $available=false;$notice=$error->getMessage(); }
            return $context+['section'=>$this->summary($row)+['block'=>$block,'available'=>$available,'availabilityNotice'=>$notice]];
        });
    }

    /** @return array{receipt:array<mixed>,replayed:bool} */
    public function rename(int $customer,int $service,int $actor,int $id,int $revision,string $name,string $key,?callable $authorize=null):array
    {
        $name=self::validateName($name);self::key($key);
        return $this->mutate($customer,$service,$actor,$key,['rename',$id,$revision,$name],$authorize,function(PDO $pdo,array $context)use($customer,$service,$actor,$id,$revision,$name):array {
            $row=$this->row($pdo,(int)$context['website']['id'],$id);
            if($revision<1 || (string)$row['revision']!==(string)$revision || $revision>=PHP_INT_MAX-1)throw new BuilderSectionConflict('The library entry changed. Compare its current name before trying again.');
            $unchanged=$row['name']===$name;$next=$revision;
            if(!$unchanged) {
                $query=$pdo->prepare('UPDATE website_builder_sections SET name=?,revision=revision+1,updated_at=? WHERE id=? AND website_id=? AND revision=?');
                $query->execute([$name,gmdate('Y-m-d H:i:s'),$id,$context['website']['id'],$revision]);
                if($query->rowCount()!==1)throw new BuilderSectionConflict('The library entry changed. No name change was confirmed.');
                ++$next;$this->audit($actor,'renamed',$id,(int)$context['website']['id'],(string)$next);
            }
            return $this->receipt('rename',$context,$customer,$service,$actor,$id,(string)$next,$name,$unchanged);
        });
    }

    /** @return array{receipt:array<mixed>,replayed:bool} */
    public function delete(int $customer,int $service,int $actor,int $id,int $revision,string $key,bool $confirmed,?callable $authorize=null):array
    {
        self::key($key);if(!$confirmed)throw new BuilderSectionValidationException('Confirm deleting only this library entry. Existing page copies stay unchanged.');
        return $this->mutate($customer,$service,$actor,$key,['delete',$id,$revision],$authorize,function(PDO $pdo,array $context)use($customer,$service,$actor,$id,$revision):array {
            $row=$this->row($pdo,(int)$context['website']['id'],$id);
            if($revision<1 || (string)$row['revision']!==(string)$revision)throw new BuilderSectionConflict('The library entry changed. Review it before deleting.');
            $query=$pdo->prepare('DELETE FROM website_builder_sections WHERE id=? AND website_id=? AND revision=?');$query->execute([$id,$context['website']['id'],$revision]);
            if($query->rowCount()!==1)throw new BuilderSectionConflict('The library entry changed. No deletion was confirmed.');
            $this->audit($actor,'deleted',$id,(int)$context['website']['id'],(string)$revision);
            return $this->receipt('delete',$context,$customer,$service,$actor,$id,(string)$revision,(string)$row['name'],false);
        });
    }

    /** @return array<mixed> */
    public function operation(int $customer,int $service,int $actor,string $key,?callable $authorize=null):array
    {
        self::key($key);
        return $this->guard($customer,$service,$actor,$authorize,function(PDO $pdo,array $context)use($customer,$service,$actor,$key):array {
            $row=$this->operationRow($pdo,(int)$context['website']['id'],$customer,$key);
            if($row===null)throw new DomainException('No completed operation was found for this request. Keep the original form and compare My sections before retrying.');
            return $this->verifiedReceipt($row,(int)$context['website']['id'],$customer,$service,$actor);
        });
    }

    /** @param list<mixed> $intent
     * @param callable(PDO,array<mixed>):array<mixed> $work
     * @return array{receipt:array<mixed>,replayed:bool} */
    private function mutate(int $customer,int $service,int $actor,string $key,array $intent,?callable $authorize,callable $work):array
    {
        return $this->guard($customer,$service,$actor,$authorize,function(PDO $pdo,array $context)use($customer,$service,$actor,$key,$intent,$work):array {
            $hash=hash('sha256',self::json([$customer,$service,$actor,$intent]));
            $prior=$this->operationRow($pdo,(int)$context['website']['id'],$customer,$key);
            if($prior!==null) {
                if(!hash_equals((string)$prior['request_hash'],$hash))throw new BuilderSectionConflict('This request already recorded a different library action. Check its receipt first.');
                return ['receipt'=>$this->verifiedReceipt($prior,(int)$context['website']['id'],$customer,$service,$actor),'replayed'=>true];
            }
            $receipt=$work($pdo,$context);$json=self::json($receipt);
            $query=$pdo->prepare('INSERT INTO website_builder_section_operations
                (website_id,service_id,customer_id,actor_user_id,operation_key_hash,request_hash,result_json,result_sha256,created_at) VALUES(?,?,?,?,?,?,?,?,?)');
            $query->execute([$context['website']['id'],$service,$customer,$actor,hash('sha256',$key),$hash,$json,hash('sha256',$json),$receipt['recordedAt']]);
            return ['receipt'=>$receipt,'replayed'=>false];
        });
    }

    /** @template T
     * @param callable(PDO,array<mixed>):T $work
     * @return T */
    private function guard(int $customer,int $service,int $actor,?callable $authorize,callable $work):mixed
    {
        $pdo=$this->app->db()->pdo();$driver=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if($pdo->inTransaction() || !in_array($driver,['mysql','sqlite'],true) || $pdo->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION)throw new RuntimeException('An owned transactional connection is required.');
        if(!$pdo->beginTransaction())throw new RuntimeException('The library transaction could not begin.');
        try {
            $lock=$driver==='mysql'?' FOR UPDATE':'';
            foreach(self::TABLES as $table) { $query=$pdo->query('SELECT * FROM '.$table.' LIMIT 0'.$lock);if($query===false)throw new RuntimeException('Library storage unavailable.');$query->closeCursor(); }
            if($driver==='mysql') {
                $query=$pdo->prepare('SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE=\'BASE TABLE\' AND TABLE_NAME IN ('.implode(',',array_fill(0,count(self::TABLES),'?')).')');
                $query->execute(self::TABLES);$engines=$query->fetchAll(PDO::FETCH_KEY_PAIR);
                foreach(self::TABLES as $table)if(strtolower((string)($engines[$table]??''))!=='innodb')throw new RuntimeException('Transactional library storage is required.');
            }
            try { PaidAccessActor::requireCurrent($pdo,$actor,$customer,$lock); }catch(DomainException $error) { throw new BuilderSectionAccessChanged('Your library access changed.',0,$error); }
            $roles=$pdo->prepare('SELECT r.name FROM user_roles ur INNER JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=?'.($lock===''?'':' LOCK IN SHARE MODE'));
            $roles->execute([$actor]);
            if(array_intersect($roles->fetchAll(PDO::FETCH_COLUMN),['admin','support','support_agent'])!==[])throw new BuilderSectionAccessChanged('Use your direct customer account for My sections.');
            $query=$pdo->prepare('SELECT w.id,w.name,w.theme_json FROM services s INNER JOIN plans p ON p.id=s.plan_id INNER JOIN websites w ON w.service_id=s.id
                WHERE s.id=:service AND s.customer_id=:customer AND s.service_type=\'website_hosting\' AND p.builder_enabled=1 AND w.builder_enrolled=1'.$lock);
            $query->execute(['service'=>$service,'customer'=>$customer]);$site=$query->fetch(PDO::FETCH_ASSOC);
            if(!is_array($site))throw new DomainException('This website library is unavailable.');
            if($authorize!==null)$authorize();
            $context=['service'=>['id'=>$service],'website'=>['id'=>(int)$site['id'],'name'=>(string)$site['name'],'theme_json'=>$site['theme_json']],'canEdit'=>true];
            $value=$work($pdo,$context);if(!$pdo->commit())throw new RuntimeException('The library operation could not be confirmed.');return $value;
        }catch(Throwable $error) { if($pdo->inTransaction() && !$pdo->rollBack())throw new RuntimeException('The library rollback could not be confirmed.',0,$error);throw $error; }
    }

    /** @return array{source:array<mixed>,blocks:list<array<mixed>>} */
    private function source(PDO $pdo,int $website,int $page):array
    {
        $query=$pdo->prepare('SELECT p.id,p.title,p.current_revision_id,r.revision_number,
            CASE WHEN '.self::sourceByteLength($pdo).'<='.self::MAX_SOURCE_BYTES.' THEN r.content_json ELSE NULL END AS content_json
            FROM website_pages p INNER JOIN website_page_revisions r ON r.id=p.current_revision_id AND r.page_id=p.id
            WHERE p.website_id=? AND p.id=?'.$this->lock($pdo));
        $query->execute([$website,$page]);$row=$query->fetch(PDO::FETCH_ASSOC);if(!is_array($row))throw new DomainException('Saved page unavailable.');
        if(!is_string($row['content_json']) || strlen($row['content_json'])>self::MAX_SOURCE_BYTES)throw new RuntimeException('Saved page could not be verified.');
        $schema=json_decode($row['content_json'],true,32,JSON_THROW_ON_ERROR);
        if(!is_array($schema))throw new RuntimeException('Saved page could not be verified.');
        if(BuilderPageAccess::policy($schema)!==null)throw new BuilderSectionValidationException('Members-only pages cannot be saved into a reusable public section.');
        $rawBlocks=$schema['sections']??null;
        if(($schema['version']??null)!==2 || !is_array($rawBlocks) || !array_is_list($rawBlocks) || count($rawBlocks)>BuilderBlockStack::MAX_BLOCKS)throw new BuilderSectionValidationException('Save this page with the block editor before choosing a reusable section.');
        $blocks=[];foreach($rawBlocks as $block) { if(!is_array($block))throw new RuntimeException('Saved section could not be verified.');$blocks[]=$block; }
        return ['source'=>['id'=>(int)$row['id'],'title'=>(string)$row['title'],'currentRevisionId'=>(int)$row['current_revision_id'],'revisionNumber'=>(int)$row['revision_number']], 'blocks'=>$blocks];
    }

    /** @return array{eligible:bool,issue:string} */
    private static function sourceEligibility(mixed $raw): array
    {
        /** @var mixed $schema */
        $schema=is_string($raw)?json_decode($raw,true,32,JSON_THROW_ON_ERROR):null;
        if (is_array($schema) && BuilderPageAccess::policy($schema)!==null) {
            return ['eligible'=>false,'issue'=>'Members-only pages are not reusable public sections.'];
        }
        $sections=is_array($schema)?BuilderBlockStack::stored($schema):null;
        $eligible=$sections!==null && $sections!==[] && count($sections)<=BuilderBlockStack::MAX_BLOCKS;
        return ['eligible'=>$eligible,'issue'=>$eligible?'':'Save this page using the block editor first.'];
    }

    private static function sourceByteLength(PDO $pdo): string
    {
        return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'
            ? 'OCTET_LENGTH(r.content_json)' : 'LENGTH(CAST(r.content_json AS BLOB))';
    }

    /** @param array<mixed> $context
     * @param array<mixed> $raw
     * @return array<string,mixed> */
    private function canonicalBlock(PDO $pdo,array $context,int $customer,int $service,int $actor,array $raw,bool $checkFiles):array
    {
        $query=$pdo->prepare('SELECT id,public_path FROM website_assets WHERE website_id=?'.$this->lock($pdo));$query->execute([$context['website']['id']]);$assets=$query->fetchAll(PDO::FETCH_ASSOC);
        if(!is_string($this->app->config('url')) || !parse_url($this->app->config('url'),PHP_URL_HOST))throw new RuntimeException('The platform address could not be verified.');
        try { $blocks=BuilderBlockStack::parse(self::json([$raw]),$assets,(string)$this->app->config('url','')); }
        catch(BuilderPageValidationException $error) { throw new BuilderSectionValidationException('This section contains an invalid or unavailable photo, link, or field. Keep the editor open and review the saved page.',0,$error); }
        if(count($blocks)!==1)throw new RuntimeException('Saved section could not be verified.');$block=$blocks[0];
        if($checkFiles) {
            $paths=[];self::imagePaths($block,$paths);$platform=rtrim((string)$this->app->config('url',''),'/');
            foreach(array_unique($paths) as $path) {
                if($path==='')continue;
                $relative=$platform!=='' && str_starts_with($path,$platform.'/uploads/')?substr($path,strlen($platform)):$path;
                if(!str_starts_with($relative,'/uploads/'))continue; // Existing HTTPS references are preserved, never fetched here.
                $asset=null;foreach($assets as $candidate)if($candidate['public_path']===$relative) { $asset=$candidate;break; }
                if($asset===null)throw new BuilderSectionValidationException('A saved photo is no longer in this website’s Media library. Keep your choice and select another section.');
                $reference=(new WebsiteMedia($this->app))->reference($customer,$service,$actor,(int)$asset['id'],true);
                if(!$reference['available'])throw new BuilderSectionValidationException('A saved photo is unavailable. Keep the editor open and check this website’s Media library.');
            }
        }
        return $block;
    }

    /** @param array<mixed> $value
     * @param list<string> $paths */
    private static function imagePaths(array $value,array &$paths):void
    {
        if(isset($value['image_url']) && is_string($value['image_url']))$paths[]=$value['image_url'];
        if(($value['type']??null)==='gallery')foreach((array)($value['items']??[]) as $image) {
            if(is_string($image))$paths[]=$image;elseif(is_array($image) && is_string($image['url']??null))$paths[]=$image['url'];
        }
        foreach($value as $child)if(is_array($child))foreach($child as $item)if(is_array($item))self::imagePaths($item,$paths);
    }

    /** @return array<mixed> */
    private function row(PDO $pdo,int $website,int $id):array
    {
        if($id<1)throw new DomainException('Saved section unavailable.');$query=$pdo->prepare('SELECT * FROM website_builder_sections WHERE website_id=? AND id=?'.$this->lock($pdo));
        $query->execute([$website,$id]);$row=$query->fetch(PDO::FETCH_ASSOC);if(!is_array($row))throw new DomainException('Saved section unavailable.');$this->storedBlock($row);return $row;
    }

    /** @param array<mixed> $row
     * @return array<string,mixed> */
    private function storedBlock(array $row):array
    {
        $json=$row['block_json']??null;$hash=$row['block_sha256']??null;
        if(!is_string($json) || strlen($json)>BuilderPageSubmission::MAX_BYTES || !is_string($hash) || !hash_equals($hash,hash('sha256',$json)))throw new RuntimeException('Saved section could not be verified.');
        $block=json_decode($json,true,16,JSON_THROW_ON_ERROR);if(!is_array($block) || !is_string($block['type']??null) || !is_string($block['heading']??null))throw new RuntimeException('Saved section could not be verified.');return $block;
    }

    /** @param array<mixed> $row
     * @return array<mixed> */
    private function summary(array $row):array
    {
        $block=$this->storedBlock($row);self::validateName((string)$row['name']);
        return ['id'=>(int)$row['id'],'revision'=>(string)$row['revision'],'name'=>(string)$row['name'],'type'=>$block['type'],'heading'=>$block['heading'],
            'sourcePageId'=>(int)$row['source_page_id'],'sourceRevisionId'=>(int)$row['source_revision_id'],'sourceRevisionNumber'=>(int)$row['source_revision_number'],
            'sourcePosition'=>(int)$row['source_position'],'sourceTitle'=>(string)$row['source_title'],'createdAt'=>(string)$row['created_at'],'updatedAt'=>(string)$row['updated_at'],'blockHash'=>(string)$row['block_sha256']];
    }

    /** @return array<mixed>|null */
    private function operationRow(PDO $pdo,int $website,int $customer,string $key):?array
    {
        $query=$pdo->prepare('SELECT * FROM website_builder_section_operations WHERE website_id=? AND customer_id=? AND operation_key_hash=?');
        $query->execute([$website,$customer,hash('sha256',$key)]);$row=$query->fetch(PDO::FETCH_ASSOC);return is_array($row)?$row:null;
    }

    /** @param array<mixed> $context
     * @return array<mixed> */
    private function receipt(string $action,array $context,int $customer,int $service,int $actor,int $id,string $revision,string $name,bool $unchanged):array
    {
        return ['schema'=>1,'action'=>$action,'sectionId'=>$id,'revision'=>$revision,'name'=>$name,'unchanged'=>$unchanged,'recordedAt'=>gmdate('Y-m-d H:i:s'),
            'websiteId'=>(int)$context['website']['id'],'serviceId'=>$service,'customerId'=>$customer,'actorId'=>$actor];
    }

    /** @param array<mixed> $row
     * @return array<mixed> */
    private function verifiedReceipt(array $row,int $website,int $customer,int $service,int $actor):array
    {
        $json=$row['result_json']??null;$hash=$row['result_sha256']??null;
        if(!is_string($json) || strlen($json)>8192 || !is_string($hash) || !hash_equals($hash,hash('sha256',$json)))throw new RuntimeException('Library receipt could not be verified.');
        $value=json_decode($json,true,16,JSON_THROW_ON_ERROR);
        if(!is_array($value) || array_keys($value)!==['schema','action','sectionId','revision','name','unchanged','recordedAt','websiteId','serviceId','customerId','actorId']
            || $value['schema']!==1 || !in_array($value['action'],['capture','rename','delete'],true) || !is_int($value['sectionId']) || $value['sectionId']<1
            || !is_string($value['revision']) || !preg_match('/\A[1-9][0-9]*\z/D',$value['revision']) || !is_bool($value['unchanged']) || !is_string($value['name'])
            || $value['websiteId']!==$website || $value['customerId']!==$customer || $value['serviceId']!==$service || $value['actorId']!==$actor
            || (int)$row['service_id']!==$service || (int)$row['actor_user_id']!==$actor)throw new RuntimeException('Library receipt could not be verified.');
        self::validateName($value['name']);$time=is_string($value['recordedAt'])?\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$value['recordedAt'],new \DateTimeZone('UTC')):false;
        if($time===false || $time->format('Y-m-d H:i:s')!==$value['recordedAt'])throw new RuntimeException('Library receipt could not be verified.');return $value;
    }

    private function audit(int $actor,string $action,int $id,int $website,string $revision):void
    {
        $this->app->audit()->log($actor,'builder.section_'.$action,'website_builder_section',$id,['website_id'=>$website,'revision'=>$revision]);
    }
    private function lock(PDO $pdo):string { return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':''; }
    /** Only the generated suggestion is shortened; authored block copy stays intact. */
    private static function suggestedName(string $heading,string $type):string
    {
        $singleLine=trim((string)preg_replace('/[\x00-\x1F\x7F]+/u',' ',$heading));
        if($singleLine==='')$singleLine=ucfirst($type).' section';
        return self::validateName(trim(mb_substr($singleLine,0,100,'UTF-8')));
    }
    public static function validateName(string $name):string
    {
        if(strlen($name)>400 || !mb_check_encoding($name,'UTF-8') || mb_strlen($name,'UTF-8')>100 || preg_match('/[\x00-\x1F\x7F]/',$name) || trim($name)==='')throw new BuilderSectionValidationException('Give the section a name of 1 to 100 characters.');return trim($name);
    }
    private static function key(string $key):void { if(preg_match('/\A[a-f0-9]{64}\z/D',$key)!==1)throw new BuilderSectionValidationException('Keep the original form or open a fresh library action.'); }
    private static function digest(string $hash):void { if(preg_match('/\A[a-f0-9]{64}\z/D',$hash)!==1)throw new BuilderSectionValidationException('Choose the saved section again.'); }
    /** @param mixed $value */
    private static function json(mixed $value):string { return json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR); }
}
