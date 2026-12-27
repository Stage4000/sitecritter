<?php
declare(strict_types=1);
namespace App\Services;
use App\Application;
use DomainException;
use PDO;
use RuntimeException;

/**
 * Correct existing default descriptions; all file, page and release data stays separate.
 *
 * @psalm-type Context = array{service:array{id:int,name:string},website:array{id:int,name:string},canEdit:true,workspaceSection:'media'}
 * @phpstan-type Context = array{service:array{id:int,name:string},website:array{id:int,name:string},canEdit:true,workspaceSection:'media'}
 * @psalm-type AssetRow = array{id:int,website_id:int,original_name:string,stored_name:string,mime_type:string,size_bytes:string,public_path:string,alt_text:?string}
 * @psalm-type ReviewRow = array{id:int,digest:string,before:?string,value:string,name:string,path:string,available:bool,changed:bool}
 */
final class WebsiteMediaDescriptions
{
    public const MAX_ROWS=24;
    public function __construct(private readonly Application $app){}
    /** @param array<mixed> $ids
     * @return list<int> */
    public static function ids(array $ids):array
    {
        if(count($ids)>48)throw new MediaDescriptionValidation('Choose up to 24 images.');$out=[];
        foreach (array_map(self::id(...), $ids) as $id) { $out[$id] = $id; }if(count($out)>self::MAX_ROWS)throw new MediaDescriptionValidation('Choose up to 24 images.');sort($out,SORT_NUMERIC);return $out;
    }
    /** @param array<mixed> $selected
     * @return array<mixed> */
    public function workspace(int $customer,int $service,int $actor,string $search='',?int $before=null,array $selected=[],?callable $authorize=null,string $defaultDescription=''):array
    {
        $ids=self::ids($selected);
        return $this->guard($customer,$service,$actor,$authorize,function(PDO $pdo,array $context,string $lock)use($customer,$service,$actor,$search,$before,$ids,$defaultDescription):array{
            $list=(new WebsiteMedia($this->app))->workspace($customer,$service,$actor,$search,$before,$defaultDescription);
            return $context+['assets'=>$list['assets'],'selected'=>$this->captured($pdo,$context,$customer,$service,$actor,$ids,$lock),'search'=>$search,'before'=>$before,'defaultDescription'=>$defaultDescription,'nextBefore'=>$list['nextBefore']];
        });
    }
    /** @param array<mixed> $ids
     * @return array<mixed> */
    public function capture(int $customer,int $service,int $actor,array $ids,?callable $authorize=null):array
    {
        $ids=self::ids($ids);if($ids===[])throw new MediaDescriptionValidation('Choose at least one existing image.');
        return $this->guard($customer,$service,$actor,$authorize,fn(PDO $pdo,array $context,string $lock):array=>$context+['rows'=>$this->captured($pdo,$context,$customer,$service,$actor,$ids,$lock)]);
    }
    /** @param array<mixed> $input
     * @return array<mixed> */
    public function review(int $customer,int $service,int $actor,array $input,?callable $authorize=null):array
    {
        $rows=$this->input($input);
        return $this->guard($customer,$service,$actor,$authorize,function(PDO $pdo,array $context,string $lock)use($customer,$service,$actor,$rows):array{
            $review=$this->reviewRows($pdo,$context,$customer,$service,$actor,$rows,$lock);
            return $context+['rows'=>$review,'fingerprint'=>$this->fingerprint($context,array_map(static fn(array $r):array=>['id'=>$r['id'],'digest'=>$r['digest'],'before'=>$r['before']??'','value'=>$r['value']],$review))];
        });
    }
    /** Rebuild only the exact captured IDs for a safe retained-input view, never a fresh search.
     * @param array<mixed> $input
     * @return array<mixed> */
    public function retained(int $customer,int $service,int $actor,array $input,?callable $authorize=null):array
    {
        $rows=$this->input($input);
        return $this->guard($customer,$service,$actor,$authorize,function(PDO $pdo,array $context,string $lock)use($rows):array{
            $retained=[];foreach($rows as $row){$current=$this->asset($pdo,$context['website']['id'],$row['id'],$lock);$retained[]=$row+['name'=>$current['original_name']??('Image #'.$row['id']),'current'=>$current===null?null:$current['alt_text'],'verified'=>$current!==null && hash_equals($row['digest'],$this->digest($current))];}
            return $context+['rows'=>$retained];
        });
    }
    /** @param array<mixed> $input
     * @return array<mixed> */
    public function apply(int $customer,int $service,int $actor,array $input,string $fingerprint,string $key,bool $confirmed,?callable $authorize=null):array
    {
        $rows=$this->input($input);self::hash($fingerprint);self::hash($key);if(!$confirmed)throw new MediaDescriptionValidation('Confirm applying these reviewed image descriptions.');
        return $this->guard($customer,$service,$actor,$authorize,function(PDO $pdo,array $context,string $lock)use($customer,$service,$actor,$rows,$fingerprint,$key):array{
            if(!hash_equals($fingerprint,$this->fingerprint($context,$rows)))throw new MediaDescriptionConflict('The reviewed descriptions changed. Keep the original entries and compare a fresh view.');
            $request=hash('sha256',self::json([$customer,$service,$actor,$fingerprint,$rows]));$existing=$this->operationRow($pdo,$context['website']['id'],$customer,$key,$lock);
            if($existing!==null){$receipt=$this->decodeReceipt($existing,$customer,$service,$actor,$context['website']['id'])['receipt'];if(!hash_equals((string)$existing['request_hash'],$request))throw new MediaDescriptionConflict('This original request has a different payload. Check its receipt; do not replace it.');return ['receipt'=>$receipt,'replayed'=>true];}
            $review=$this->reviewRows($pdo,$context,$customer,$service,$actor,$rows,$lock);$saved=[];
            foreach($review as $row){$after=$row['changed']?($row['value']===''?null:$row['value']):$row['before'];if($row['changed']){$q=$pdo->prepare('UPDATE website_assets SET alt_text=?,updated_at=NOW() WHERE id=? AND website_id=?');$q->execute([$after,$row['id'],$context['website']['id']]);if($q->rowCount()!==1)throw new MediaDescriptionConflict('An image changed before its description could be saved.');}$current=$this->requiredAsset($pdo,$context['website']['id'],$row['id'],$lock);$saved[]=['id'=>$row['id'],'name'=>$row['name'],'before'=>$row['before'],'after'=>$after,'changed'=>$row['changed'],'afterDigest'=>$this->digest($current)];}
            $now=gmdate('Y-m-d H:i:s');$receipt=['schema'=>1,'customerId'=>$customer,'serviceId'=>$service,'websiteId'=>$context['website']['id'],'actorId'=>$actor,'recordedAt'=>$now,'rows'=>$saved];$json=self::json($receipt);
            $this->app->audit()->log($actor,'media.descriptions_recorded','website',$context['website']['id'],['service_id'=>$service,'asset_ids'=>array_column($saved,'id'),'changed'=>count(array_filter($saved,static fn(array $r):bool=>$r['changed']))]);
            $q=$pdo->prepare('INSERT INTO website_media_description_operations(website_id,service_id,customer_id,actor_user_id,operation_key_hash,request_hash,result_json,result_sha256,created_at) VALUES(?,?,?,?,?,?,?,?,?)');$q->execute([$context['website']['id'],$service,$customer,$actor,hash('sha256',$key),$request,$json,hash('sha256',$json),$now]);return ['receipt'=>$receipt,'replayed'=>false];
        });
    }
    /** @return array<mixed> */
    public function receipt(int $customer,int $service,int $actor,string $key,?callable $authorize=null):array
    {
        self::hash($key);
        return $this->guard($customer,$service,$actor,$authorize,function(PDO $pdo,array $context,string $lock)use($customer,$service,$actor,$key):array{
            $row=$this->operationRow($pdo,$context['website']['id'],$customer,$key,$lock);if($row===null)throw new DomainException('This request receipt is unavailable.');$decoded=$this->decodeReceipt($row,$customer,$service,$actor,$context['website']['id']);$comparison=[];
            foreach($decoded['comparisonRows'] as $saved){$current=$this->asset($pdo,$context['website']['id'],$saved['id'],$lock);$comparison[]=['id'=>$saved['id'],'current'=>$current['alt_text']??null,'available'=>$current!==null,'matches'=>$current!==null && hash_equals($saved['afterDigest'],$this->digest($current))];}
            return $context+['receipt'=>$decoded['receipt'],'comparison'=>$comparison];
        });
    }
    /** @param Context $context
     * @param list<int> $ids
     * @return list<array<mixed>> */
    private function captured(PDO $pdo,array $context,int $customer,int $service,int $actor,array $ids,string $lock):array
    {
        $rows=[];foreach($ids as $id){$saved=$this->requiredAsset($pdo,$context['website']['id'],$id,$lock);$reference=(new WebsiteMedia($this->app))->reference($customer,$service,$actor,$id,true);$rows[]=['id'=>$id,'name'=>$saved['original_name'],'path'=>$saved['public_path'],'available'=>$reference['available'],'before'=>$saved['alt_text'],'digest'=>$this->digest($saved),'value'=>$saved['alt_text']??''];}return $rows;
    }
    /** @param Context $context
     * @param list<array{id:int,digest:string,before:string,value:string}> $rows
     * @return list<ReviewRow> */
    private function reviewRows(PDO $pdo,array $context,int $customer,int $service,int $actor,array $rows,string $lock):array
    {
        $out=[];foreach($rows as $row){$saved=$this->requiredAsset($pdo,$context['website']['id'],$row['id'],$lock);if(!hash_equals($row['digest'],$this->digest($saved)))throw new MediaDescriptionConflict('An image or its default description changed. Keep every captured entry and compare the fresh values.');$reference=(new WebsiteMedia($this->app))->reference($customer,$service,$actor,$row['id'],true);$value=$row['value'];$before=$saved['alt_text'];$changed=$value!==($before??'');if($changed){self::description($value);$value=trim($value);$changed=$value!==($before??'');}$out[] = ['id'=>$row['id'],'digest'=>$row['digest'],'before'=>$before,'value'=>$value,'name'=>$saved['original_name'],'path'=>$saved['public_path'],'available'=>$reference['available']===true,'changed'=>$changed];}return $out;
    }
    /** @param array<mixed> $input
     * @return list<array{id:int,digest:string,before:string,value:string}> */
    private function input(array $input):array
    {
        if($input===[] || count($input)>self::MAX_ROWS)throw new MediaDescriptionValidation('Review between one and 24 image descriptions.');$out=[];
        foreach($input as $id=>$row){$id=self::id($id);if(!is_array($row)||array_diff(array_keys($row),['digest','before','value'])!==[] || !is_string($row['digest']??null)||!is_string($row['before']??null)||!is_string($row['value']??null))throw new MediaDescriptionValidation('The captured image descriptions could not be read. Keep the original form.');self::hash($row['digest']);foreach(['before','value'] as $field)if(strlen($row[$field])>($field==='value'?4096:1020) || !mb_check_encoding($row[$field],'UTF-8') || preg_match('/[\x00-\x1F\x7F]/',$row[$field]))throw new MediaDescriptionValidation('Use readable single-line image descriptions.');$out[]=['id'=>$id,'digest'=>$row['digest'],'before'=>$row['before'],'value'=>$row['value']];}
        usort($out,static fn(array $a,array $b):int=>$a['id']<=>$b['id']);return $out;
    }
    /** @template T
     * @param callable(PDO,Context,string):T $work
     * @return T */
    private function guard(int $customer,int $service,int $actor,?callable $authorize,callable $work):mixed
    {
        return MediaDescriptionTransaction::run($this->app->db()->pdo(),function(PDO $pdo,string $lock)use($customer,$service,$actor,$authorize,$work):mixed{
            if(array_key_exists(CustomerSupportGrants::SESSION_KEY,(array)($_SESSION??[])) || $this->app->auth()->inCustomerSupport())throw new MediaDescriptionAccessChanged('Open Media from your direct customer account.');
            try{PaidAccessActor::requireCurrent($pdo,$actor,$customer,$lock);}catch(DomainException $e){throw new MediaDescriptionAccessChanged('Your media permissions changed. Keep the editor open.',0,$e);}
            $q=$pdo->prepare('SELECT w.id,w.name,w.builder_enrolled,s.name AS service_name,s.service_type,p.builder_enabled FROM services s INNER JOIN websites w ON w.service_id=s.id INNER JOIN plans p ON p.id=s.plan_id WHERE s.id=? AND s.customer_id=?'.$lock);$q->execute([$service,$customer]);$site=$q->fetch(PDO::FETCH_ASSOC);
            if(!is_array($site) || !BuilderEnrollmentPolicy::allows(['service_type'=>$site['service_type'],'builder_enabled'=>$site['builder_enabled'],'website'=>['builder_enrolled'=>$site['builder_enrolled']]]))throw new DomainException('This website’s media is unavailable.');if ($authorize !== null) { $authorize(); }
            if (!is_string($site['name'] ?? null) || !is_string($site['service_name'] ?? null)) {
                throw new RuntimeException('Website metadata could not be verified.');
            }
            $context = [
                'service' => ['id' => $service, 'name' => $site['service_name']],
                'website' => ['id' => (int) $site['id'], 'name' => $site['name']],
                'canEdit' => true,
                'workspaceSection' => 'media',
            ];$result=$work($pdo,$context,$lock);if($authorize!==null)$authorize();return $result;
        });
    }
    /** @return AssetRow */
    private function requiredAsset(PDO $pdo, int $website, int $id, string $lock): array
    {
        $asset = $this->asset($pdo, $website, $id, $lock);
        if ($asset === null) {
            throw new DomainException('Choose images from this website’s Media library.');
        }
        return $asset;
    }

    /** @return AssetRow|null */
    private function asset(PDO $pdo, int $website, int $id, string $lock): ?array
    {
        $q = $pdo->prepare('SELECT id,website_id,original_name,stored_name,mime_type,size_bytes,public_path,alt_text FROM website_assets WHERE website_id=? AND id=?'.$lock);
        $q->execute([$website, $id]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }
        $description = self::storedDescription($row['alt_text'] ?? null);
        if (!is_int($row['size_bytes'] ?? null) && !is_string($row['size_bytes'] ?? null)) {
            throw new RuntimeException('Image metadata could not be verified.');
        }
        return [
            'id' => (int) $row['id'],
            'website_id' => (int) $row['website_id'],
            'original_name' => self::storedImageText($row['original_name'] ?? null),
            'stored_name' => self::storedImageText($row['stored_name'] ?? null),
            'mime_type' => self::storedImageText($row['mime_type'] ?? null),
            'size_bytes' => (string) $row['size_bytes'],
            'public_path' => self::storedImageText($row['public_path'] ?? null),
            'alt_text' => $description,
        ];
    }

    private static function storedImageText(mixed $value): string
    {
        if (!is_string($value) || strlen($value) > 2048 || !mb_check_encoding($value, 'UTF-8')) {
            throw new RuntimeException('Image metadata could not be verified.');
        }
        return $value;
    }

    private static function storedDescription(mixed $value): ?string
    {
        if ($value !== null && (!is_string($value) || strlen($value) > 1020 || !mb_check_encoding($value, 'UTF-8'))) {
            throw new RuntimeException('Image description could not be verified.');
        }
        return $value;
    }

    /** @param AssetRow $asset */
    private function digest(array $asset): string
    {
        return hash('sha256', self::json([$asset['id'], $asset['website_id'], $asset['original_name'],
            $asset['stored_name'], $asset['mime_type'], $asset['size_bytes'], $asset['public_path'], $asset['alt_text']]));
    }

    /** @param Context $context
     * @param list<array{id:int,digest:string,before:string,value:string}> $rows */
    private function fingerprint(array $context,array $rows):string{return hash('sha256',self::json([1,$context['website']['id'],array_map(static fn(array $r):array=>[$r['id'],$r['digest'],$r['value']],$rows)]));}
    /** @return array<string,mixed>|null */
    private function operationRow(PDO $pdo,int $website,int $customer,string $key,string $lock):?array{$q=$pdo->prepare('SELECT * FROM website_media_description_operations WHERE website_id=? AND customer_id=? AND operation_key_hash=?'.$lock);$q->execute([$website,$customer,hash('sha256',$key)]);$r=$q->fetch(PDO::FETCH_ASSOC);return is_array($r)?$r:null;}
    /** @param array<string,mixed> $row
     * @return array{receipt:array<mixed>,comparisonRows:list<array{id:int,afterDigest:string}>} */
    private function decodeReceipt(array $row,int $customer,int $service,int $actor,int $website):array
    {
        if((int)$row['customer_id']!==$customer || (int)$row['service_id']!==$service || (int)$row['actor_user_id']!==$actor || (int)$row['website_id']!==$website)throw new DomainException('This receipt is unavailable.');if(!is_string($row['result_json']) || strlen($row['result_json'])>131072 || !is_string($row['result_sha256']) || !hash_equals($row['result_sha256'],hash('sha256',$row['result_json'])))throw new RuntimeException('Receipt integrity could not be verified.');$receipt=json_decode($row['result_json'],true,32,JSON_THROW_ON_ERROR);if(!is_array($receipt) || ($receipt['schema']??null)!==1 || !is_array($receipt['rows']??null) || count($receipt['rows'])>self::MAX_ROWS || ($receipt['customerId']??null)!==$customer || ($receipt['serviceId']??null)!==$service || ($receipt['actorId']??null)!==$actor || ($receipt['websiteId']??null)!==$website)throw new RuntimeException('Receipt binding could not be verified.');
        if(!array_is_list($receipt['rows']) || $receipt['rows']===[] || !is_string($receipt['recordedAt']??null) || !preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D',$receipt['recordedAt']) || !is_string($row['request_hash']??null) || !preg_match('/^[a-f0-9]{64}$/D',$row['request_hash']))throw new RuntimeException('Receipt fields could not be verified.');
        $time=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$receipt['recordedAt'],new \DateTimeZone('UTC'));if($time===false || $time->format('Y-m-d H:i:s')!==$receipt['recordedAt'])throw new RuntimeException('Receipt time could not be verified.');$seen=[];$comparisonRows=[];
        foreach($receipt['rows'] as $saved){if(!is_array($saved)||!is_int($saved['id']??null)||$saved['id']<1||isset($seen[$saved['id']])||!is_string($saved['name']??null)||strlen($saved['name'])>2048||!mb_check_encoding($saved['name'],'UTF-8')||!is_bool($saved['changed']??null)||!is_string($saved['afterDigest']??null)||!preg_match('/^[a-f0-9]{64}$/D',$saved['afterDigest']))throw new RuntimeException('Receipt rows could not be verified.');$seen[$saved['id']]=true;foreach(['before','after'] as $field){if(!array_key_exists($field,$saved)||($saved[$field]!==null&&(!is_string($saved[$field])||strlen($saved[$field])>1020||!mb_check_encoding($saved[$field],'UTF-8'))))throw new RuntimeException('Receipt descriptions could not be verified.');}$comparisonRows[]=['id'=>$saved['id'],'afterDigest'=>$saved['afterDigest']];}
        return ['receipt'=>$receipt,'comparisonRows'=>$comparisonRows];
    }
    private static function id(mixed $id):int{if((!is_int($id)&&!is_string($id)) || !preg_match('/^[1-9][0-9]*$/D',(string)$id) || ($value=filter_var($id,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]))===false)throw new MediaDescriptionValidation('Choose valid images from this website.');return $value;}
    private static function hash(string $hash):void{if(!preg_match('/^[a-f0-9]{64}$/D',$hash))throw new MediaDescriptionValidation('The captured request could not be read. Keep the original form.');}
    private static function description(string $value):void{if(strlen($value)>255 || !mb_check_encoding($value,'UTF-8') || preg_match('/[\x00-\x1F\x7F]/',$value))throw new MediaDescriptionValidation('Use image descriptions of 255 UTF-8 bytes or fewer. Your complete entries are retained.');}
    /** @param array<mixed> $value */
    private static function json(array $value):string{return json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);}
}
