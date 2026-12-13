<?php
declare(strict_types=1);
namespace App\Services;

use App\Application;
use DomainException;
use PDO;
use RuntimeException;

/** Creates new zero-stock unavailable options; never edits existing inventory.
 * @phpstan-import-type StoreBatchScope from StoreVariantBatchTransaction
 * @psalm-import-type StoreBatchScope from StoreVariantBatchTransaction
 */
final class StoreVariantBatches
{
    public const MAX_ROWS=50;
    public function __construct(private readonly Application $app){}
    /** @return array<mixed> */
    public function workspace(int $customer,int $service,int $product,int $actor,?int $before=null,?callable $authorize=null):array
    {
        if($before!==null && $before<1)throw new DomainException('Receipt page unavailable.');
        return $this->transaction()->run($customer,$service,$product,$actor,$authorize,function(PDO $pdo,array $context)use($customer,$service,$product,$actor,$before):array{
            $sql='SELECT * FROM website_store_variant_batch_operations WHERE website_id=? AND customer_id=? AND service_id=? AND product_id=? AND actor_user_id=?';$params=[$context['website']['id'],$customer,$service,$product,$actor];
            if($before!==null){$sql.=' AND id<?';$params[]=$before;}$q=$pdo->prepare($sql.' ORDER BY id DESC LIMIT 26');$q->execute($params);$records=$q->fetchAll(PDO::FETCH_ASSOC);$next=null;
            if(count($records)>25){array_pop($records);$next=(int)$records[24]['id'];}
            $receipts=[];foreach($records as $record){$value=$this->verified($record,$customer,$service,$product,$actor,$context['website']['id']);$receipts[]=['id'=>$value['receiptId'],'count'=>count($value['receipt']['rows']),'createdAt'=>$value['receipt']['createdAt']];}
            return $context+['recentReceipts'=>$receipts,'before'=>$before,'nextBefore'=>$next];
        });
    }
    /** @return array<mixed> */
    public function review(int $customer,int $service,int $product,int $actor,mixed $rows,int $revision,string $key,?callable $authorize=null):array
    {
        $rows=$this->rows($rows);self::key($key);
        return $this->transaction()->run($customer,$service,$product,$actor,$authorize,function(PDO $pdo,array $context)use($customer,$service,$product,$actor,$rows,$revision,$key):array{
            $this->source($context,$revision);$this->unique($pdo,$context['website']['id'],$rows);
            return $context+['rows'=>$rows,'sourceRevision'=>(string)$revision,'operationKey'=>$key,
                'fingerprint'=>$this->fingerprint($context,$customer,$service,$product,$actor,$revision,$rows,$key)];
        });
    }
    /** @return array{receiptId:int,receipt:array<mixed>,replayed:bool} */
    public function create(int $customer,int $service,int $product,int $actor,mixed $rows,int $revision,string $key,string $fingerprint,bool $confirmed,?callable $authorize=null):array
    {
        $rows=$this->rows($rows);self::key($key);
        if(!$confirmed)throw new StoreVariantBatchValidation('Confirm adding all reviewed variants.');
        if(preg_match('/\A[a-f0-9]{64}\z/D',$fingerprint)!==1)throw new StoreProductConflict('Open a fresh review of this batch.');
        return $this->transaction()->run($customer,$service,$product,$actor,$authorize,function(PDO $pdo,array $context)use($customer,$service,$product,$actor,$rows,$revision,$key,$fingerprint):array{
            $request=hash('sha256',self::json([$customer,$service,$product,$actor,$revision,$rows,$fingerprint]));
            $prior=$this->byKey($pdo,$context['website']['id'],$customer,$key);
            if($prior!==null){if(!hash_equals((string)$prior['request_hash'],$request))throw new StoreProductConflict('This request already recorded a different batch. Check its receipt first.');return $this->verified($prior,$customer,$service,$product,$actor,$context['website']['id'])+['replayed'=>true];}
            $this->source($context,$revision);
            if(!hash_equals($this->fingerprint($context,$customer,$service,$product,$actor,$revision,$rows,$key),$fingerprint))throw new StoreProductConflict('The reviewed product or rows changed. Keep this batch and review a fresh copy.');
            $this->unique($pdo,$context['website']['id'],$rows);$saved=[];$now=gmdate('Y-m-d H:i:s');
            $q=$pdo->prepare('INSERT INTO website_store_variants(website_id,product_id,revision,name,sku,stock_quantity,available,created_at,updated_at) VALUES(?,?,1,?,?,0,0,?,?)');
            foreach($rows as $row){$q->execute([$context['website']['id'],$product,$row['name'],$row['sku'],$now,$now]);$id=(int)$pdo->lastInsertId();
                $this->app->audit()->log($actor,'store.variant_draft_saved','website_store_variant',$id,['website_id'=>$context['website']['id'],'product_id'=>$product,'revision'=>1,'stock_quantity'=>0,'previous_stock_quantity'=>null]);
                $saved[]=['id'=>$id,'name'=>$row['name'],'sku'=>$row['sku'],'revision'=>'1','stockQuantity'=>'0','available'=>false];
            }
            $receipt=['schema'=>1,'websiteId'=>$context['website']['id'],'customerId'=>$customer,'serviceId'=>$service,'productId'=>$product,'actorId'=>$actor,
                'sourceRevision'=>(string)$revision,'createdAt'=>$now,'rows'=>$saved];$json=self::json($receipt);
            $q=$pdo->prepare('INSERT INTO website_store_variant_batch_operations(website_id,customer_id,service_id,product_id,actor_user_id,operation_key_hash,request_hash,receipt_json,receipt_sha256,created_at) VALUES(?,?,?,?,?,?,?,?,?,?)');
            $q->execute([$context['website']['id'],$customer,$service,$product,$actor,hash('sha256',$key),$request,$json,hash('sha256',$json),$now]);
            return ['receiptId'=>(int)$pdo->lastInsertId(),'receipt'=>$receipt,'replayed'=>false];
        });
    }
    /** @return array{receiptId:int,receipt:array<mixed>,website:array{id:positive-int,name:string},
     * service:array{id:int,service_type:string},canEdit:true,
     * product:array{id:int,revision:string,name:string,sku:string,price_usd:string,available:int}} */
    public function receipt(int $customer,int $service,int $product,int $actor,int $id,?callable $authorize=null):array
    {
        return $this->transaction()->run($customer,$service,$product,$actor,$authorize,function(PDO $pdo,array $context)use($customer,$service,$product,$actor,$id):array{
            $q=$pdo->prepare('SELECT * FROM website_store_variant_batch_operations WHERE id=? AND website_id=? AND customer_id=? AND service_id=? AND product_id=? AND actor_user_id=?');
            $q->execute([$id,$context['website']['id'],$customer,$service,$product,$actor]);$row=$q->fetch(PDO::FETCH_ASSOC);if(!is_array($row))throw new DomainException('Batch receipt unavailable.');
            return $context+$this->verified($row,$customer,$service,$product,$actor,$context['website']['id']);
        });
    }
    /** @return array{receiptId:int,receipt:array<mixed>} */
    public function operation(int $customer,int $service,int $product,int $actor,string $key,?callable $authorize=null):array
    {
        self::key($key);
        return $this->transaction()->run($customer,$service,$product,$actor,$authorize,function(PDO $pdo,array $context)use($customer,$service,$product,$actor,$key):array{
            $row=$this->byKey($pdo,$context['website']['id'],$customer,$key);if($row===null)throw new DomainException('No completed batch was found. Keep the original request and compare saved variants before retrying.');
            return $this->verified($row,$customer,$service,$product,$actor,$context['website']['id']);
        });
    }
    /** @return list<array{name:string,sku:string}> */
    public function rows(mixed $input):array
    {
        if(!is_array($input) || !array_is_list($input) || count($input)>self::MAX_ROWS)throw new StoreVariantBatchValidation('Use at most 50 variant rows. No partial batch was accepted.');
        $rows=[];$errors=[];$skus=[];
        foreach($input as $index=>$row){
            if(!is_array($row) || array_diff(array_keys($row),['name','sku'])!==[]){$errors['rows.'.$index]='Enter a name and SKU for this row.';continue;}
            $name=$row['name']??null;$sku=$row['sku']??null;
            if(is_string($name)&&is_string($sku)&&trim($name)===''&&trim($sku)==='')continue;
            if(!is_string($name)||strlen($name)>150||!mb_check_encoding($name,'UTF-8')||preg_match('/[\x00-\x1F\x7F]/',$name)||trim($name)==='')$errors['rows.'.$index.'.name']='Enter a shorter variant name without line breaks.';
            if(!is_string($sku)||strlen($sku)>64||preg_match('/\A[A-Z0-9][A-Z0-9_-]*\z/D',strtoupper(trim($sku)))!==1)$errors['rows.'.$index.'.sku']='Use a unique SKU of up to 64 letters, numbers, dashes or underscores.';
            if(isset($errors['rows.'.$index.'.name'])||isset($errors['rows.'.$index.'.sku']))continue;
            $sku=strtoupper(trim($sku));if(isset($skus[$sku]))$errors['rows.'.$index.'.sku']='Another row uses this SKU.';$skus[$sku]=true;$rows[]=['name'=>trim($name),'sku'=>$sku];
        }
        if($errors!==[])throw new StoreVariantBatchValidation('Correct the highlighted variant rows. Nothing was added.',$errors);
        if($rows===[])throw new StoreVariantBatchValidation('Enter at least one variant name and SKU.');return $rows;
    }
    /** @param list<array{name:string,sku:string}> $rows */
    private function unique(PDO $pdo,int $website,array $rows):void
    {
        $lock=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
        foreach($rows as $row)foreach(['website_store_products','website_store_variants'] as $table){$q=$pdo->prepare('SELECT id FROM '.$table.' WHERE website_id=? AND sku=?'.$lock);$q->execute([$website,$row['sku']]);if($q->fetchColumn()!==false)throw new StoreProductConflict('A product or variant now uses one of these SKUs. Keep every row and choose unused codes before reviewing again.');}
    }
    /** @param StoreBatchScope $context */
    private function source(array $context,int $revision):void
    {
        if($revision<1 || $revision>=PHP_INT_MAX || $context['product']['revision']!==(string)$revision)throw new StoreProductConflict('The product changed. Keep your variant rows and compare its saved details in a new tab before starting a fresh review.');
    }
    /** @param StoreBatchScope $context
     * @param list<array{name:string,sku:string}> $rows */
    private function fingerprint(array $context,int $customer,int $service,int $product,int $actor,int $revision,array $rows,string $key):string
    {
        return hash('sha256',self::json([$customer,$service,$product,$actor,$context['website']['id'],$context['product'],$revision,$rows,hash('sha256',$key)]));
    }
    /** @return array<mixed>|null */
    private function byKey(PDO $pdo,int $website,int $customer,string $key):?array
    {
        $q=$pdo->prepare('SELECT * FROM website_store_variant_batch_operations WHERE website_id=? AND customer_id=? AND operation_key_hash=?');$q->execute([$website,$customer,hash('sha256',$key)]);$row=$q->fetch(PDO::FETCH_ASSOC);return is_array($row)?$row:null;
    }
    /** @param array<mixed> $row
     * @return array{receiptId:int,receipt:array{rows:list<mixed>,createdAt:string,...}} */
    private function verified(array $row,int $customer,int $service,int $product,int $actor,int $website):array
    {
        $json=$row['receipt_json']??null;$sha=$row['receipt_sha256']??null;
        if(!is_string($json)||strlen($json)>32768||!is_string($sha)||!hash_equals(hash('sha256',$json),$sha))throw new RuntimeException('The batch receipt could not be verified.');
        $value=json_decode($json,true,16,JSON_THROW_ON_ERROR);
        if(!is_array($value)||array_keys($value)!==['schema','websiteId','customerId','serviceId','productId','actorId','sourceRevision','createdAt','rows']||$value['schema']!==1)throw new RuntimeException('The batch receipt could not be verified.');
        foreach(['websiteId'=>[$website,'website_id'],'customerId'=>[$customer,'customer_id'],'serviceId'=>[$service,'service_id'],'productId'=>[$product,'product_id'],'actorId'=>[$actor,'actor_user_id']] as $field=>[$expected,$column])if($value[$field]!==$expected||(int)$row[$column]!==$expected)throw new DomainException('Batch receipt unavailable.');
        if(!is_string($value['sourceRevision'])||preg_match('/\A[1-9][0-9]*\z/D',$value['sourceRevision'])!==1||filter_var($value['sourceRevision'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>PHP_INT_MAX-1]])===false||!is_array($value['rows'])||!array_is_list($value['rows'])||count($value['rows'])<1||count($value['rows'])>self::MAX_ROWS)throw new RuntimeException('The batch receipt could not be verified.');
        $names=[];$ids=[];foreach($value['rows'] as $item){if(!is_array($item)||array_keys($item)!==['id','name','sku','revision','stockQuantity','available']||!is_int($item['id'])||$item['id']<1||isset($ids[$item['id']])||$item['revision']!=='1'||$item['stockQuantity']!=='0'||$item['available']!==false)throw new RuntimeException('The batch receipt could not be verified.');$ids[$item['id']]=true;$names[]=['name'=>$item['name'],'sku'=>$item['sku']];}
        try{$canonical=$this->rows($names);}catch(StoreVariantBatchValidation $error){throw new RuntimeException('The batch receipt could not be verified.',0,$error);}
        if($canonical!==$names)throw new RuntimeException('The batch receipt could not be verified.');
        if(!is_string($value['createdAt']))throw new RuntimeException('The batch receipt could not be verified.');
        $time=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$value['createdAt'],new \DateTimeZone('UTC'));
        if($time===false||$time->format('Y-m-d H:i:s')!==$value['createdAt']||$row['created_at']!==$value['createdAt'])throw new RuntimeException('The batch receipt could not be verified.');
        return ['receiptId'=>(int)$row['id'],'receipt'=>$value];
    }
    private function transaction():StoreVariantBatchTransaction{return new StoreVariantBatchTransaction($this->app);}
    private static function key(string $key):void{if(preg_match('/\A[a-f0-9]{64}\z/D',$key)!==1)throw new StoreVariantBatchValidation('Keep the original batch request or open a fresh form.');}
    private static function json(mixed $value):string{return json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);}
}
