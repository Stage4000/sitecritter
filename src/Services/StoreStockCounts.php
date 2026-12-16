<?php

declare(strict_types=1);
namespace App\Services;

use App\Application;
use DomainException;
use PDO;
use RuntimeException;

/** Explicit private counts only: no CSV import, price, availability or checkout writes.
 * @psalm-type CountIntent = array{website_id:string,product_revision:string,rows:list<array{id:int,revision:string,recorded:string,count:string}>,note:string,operation_key:string}
 * @psalm-type CountRow = array{id:int,revision:string,name:string,sku:string,before:string,count:string,delta:string,newRevision?:string}
 */
final class StoreStockCounts
{
    public const MAX_ROWS = 50;
    public const MAX_NOTE_BYTES = 2000;
    public const MAX_NOTE_CHARACTERS = 500;

    public function __construct(private readonly Application $app) {}

    /**
     * @return array<mixed> */
    public function workspace(int $customer, int $service, int $product, int $actor, string $search = '', string $stock = '', ?callable $authorize = null, ?int $receiptBefore = null): array
    {
        return $this->guard($customer, $service, $actor, $authorize, function (PDO $pdo, int $website) use ($customer, $service, $product, $search, $stock, $receiptBefore): array {
            if(!mb_check_encoding($search,'UTF-8') || mb_strlen($search,'UTF-8')>80 || preg_match('/[\x00-\x1F\x7F]/',$search)
                || !in_array($stock,['','low','out','unavailable'],true)) {
                throw new StoreStockCountValidation('Choose a stock filter and a name or SKU search of 80 characters or fewer.');
            }
            $store=$this->app->storeProducts();
            // Reuse the exact native filter predicates with two bounded pages;
            // a second older cursor proves >50 without loading a 5,000-row CSV.
            $context=$store->variantWorkspace($customer,$service,$product,null,null,true,false,$stock,$search);
            $nextBefore = $context['nextBefore'] ?? null;
            if ($nextBefore !== null) {
                if (!is_int($nextBefore) || $nextBefore < 1) {
                    throw new RuntimeException('The saved list of stock options could not be verified.');
                }
                $older=$store->variantWorkspace($customer,$service,$product,null,$nextBefore,true,false,$stock,$search);
                if($older['nextBefore']!==null) {
                    throw new StoreStockCountValidation('More than 50 options match. Narrow the name, SKU or stock filter before entering counts. No options were omitted.');
                }
                if (!is_array($context['variants'] ?? null) || !is_array($older['variants'] ?? null)) {
                    throw new RuntimeException('The saved list of stock options could not be verified.');
                }
                $context['variants']=array_merge($context['variants'],$older['variants']);
            }
            $context['nextBefore']=null;
            return $context + $this->historyRows($pdo,$website,$customer,$service,$product,$receiptBefore);
        });
    }

    /** Refreshed authorized metadata for a rejected request, without silently replacing its baseline.
     *
     * @return array<mixed>
     */
    public function recoveryContext(int $customer,int $service,int $product,int $actor,?callable $authorize=null):array
    {
        return $this->guard($customer,$service,$actor,$authorize,fn(PDO $pdo,int $website):array=>
            $this->productContext($pdo,$website,$customer,$service,$product)+$this->historyRows($pdo,$website,$customer,$service,$product,null));
    }

    /** Fresh owned labels for exactly the captured rows, independent of current filters.
     * The submitted baseline/counts remain in $entry; this never refreshes them.
     * @param array<mixed> $entry
     * @return array<mixed>
     */
    public function capturedWorkspace(int $customer,int $service,int $product,int $actor,array $entry,?callable $authorize=null):array
    {
        return $this->guard($customer,$service,$actor,$authorize,function(PDO $pdo,int $website)use($customer,$service,$product,$entry):array {
            $context=$this->productContext($pdo,$website,$customer,$service,$product);
            $variants=[];$unavailable=!empty($entry['omitted']);$rows=$entry['rows']??null;
            if(!is_array($rows) || $rows===[] || count($rows)>self::MAX_ROWS) {
                $unavailable=true;
            } else {
                $query=$pdo->prepare('SELECT id,revision,name,sku,stock_quantity,available FROM website_store_variants
                    WHERE website_id=:website AND product_id=:product AND id=:id'
                    .($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':''));
                foreach($rows as $id=>$fields) {
                    try {
                        $id=self::whole((string)$id,1,PHP_INT_MAX);
                        if(!is_array($fields) || !is_string($fields['count']??null) || strlen($fields['count'])>64) {
                            throw new StoreStockCountValidation('Captured option fields unavailable.');
                        }
                        self::whole($fields['revision']??null,1,PHP_INT_MAX-1);
                        self::whole($fields['recorded']??null,0,StoreProducts::MAX_STOCK_QUANTITY);
                        $query->execute(['website'=>$website,'product'=>$product,'id'=>$id]);$saved=$query->fetch(PDO::FETCH_ASSOC);
                        if(!is_array($saved)) { $unavailable=true;continue; }
                        if(!is_string($saved['name']) || !is_string($saved['sku'])) { $unavailable=true;continue; }
                        self::receiptText($saved['name'],150);self::receiptText($saved['sku'],64);
                        self::whole((string)$saved['revision'],1,PHP_INT_MAX-1);
                        self::whole((string)$saved['stock_quantity'],0,StoreProducts::MAX_STOCK_QUANTITY);
                        $variants[]=$saved;
                    } catch(StoreStockCountValidation) { $unavailable=true; }
                }
            }
            return $context+$this->historyRows($pdo,$website,$customer,$service,$product,null)
                +['variants'=>$variants,'capturedRowsUnavailable'=>$unavailable];
        });
    }

    /** Read-only review; no receipt or source mutation.
     * @param array<mixed> $input
     * @return array<mixed> */
    public function review(int $customer, int $service, int $product, int $actor, array $input, ?callable $authorize = null): array
    {
        return $this->guard($customer, $service, $actor, $authorize, function (PDO $pdo, int $website) use ($customer, $service, $product, $actor, $input): array {
            $context = $this->productContext($pdo, $website, $customer, $service, $product);
            $intent = self::intent($input);
            $rows = $this->sourceRows($pdo, $website, $product, $context, $intent);
            return $context + ['intent' => $intent, 'countRows' => $rows,
                'fingerprint' => $this->fingerprint($customer, $service, $product, $actor, $intent)];
        });
    }

    /**
     * @param array<mixed> $input
     * @return array{receipt:array<mixed>,replayed:bool,operationKey:string} */
    public function apply(int $customer, int $service, int $product, int $actor, array $input, ?callable $authorize = null): array
    {
        return $this->guard($customer, $service, $actor, $authorize, function (PDO $pdo, int $website) use ($customer, $service, $product, $actor, $input): array {
            $intent = self::intent($input);
            if (($input['confirm'] ?? null) !== '1') { throw new StoreStockCountValidation('Confirm the reviewed counts before applying them.'); }
            $fingerprint = $this->fingerprint($customer, $service, $product, $actor, $intent);
            if (!is_string($input['fingerprint'] ?? null) || !hash_equals($fingerprint, $input['fingerprint'])) {
                throw new StoreProductConflict('The reviewed counts could not be verified. Keep your entries and review them again.');
            }
            $keyHash = hash('sha256', $intent['operation_key']);
            $prior = $this->operation($pdo, $website, $customer, $keyHash);
            if ($prior !== null) {
                if (!hash_equals((string) $prior['request_hash'], $fingerprint) || (string) $prior['actor_user_id'] !== (string) $actor
                    || (string) $prior['service_id'] !== (string) $service || (string) $prior['product_id'] !== (string) $product) {
                    throw new StoreProductConflict('This request already recorded different counts. Open its receipt before starting another count.');
                }
                return ['receipt' => $this->verifiedReceipt($prior, $website, $customer, $service, $product), 'replayed' => true, 'operationKey' => $intent['operation_key']];
            }
            $context = $this->productContext($pdo, $website, $customer, $service, $product);
            $rows = $this->sourceRows($pdo, $website, $product, $context, $intent);
            foreach ($rows as &$row) {
                $row['newRevision'] = $row['revision'];
                if ($row['before'] === $row['count']) { continue; }
                $revision = self::whole($row['revision'], 1, PHP_INT_MAX - 1);
                $update = $pdo->prepare('UPDATE website_store_variants SET stock_quantity=:quantity,revision=revision+1,updated_at=NOW()
                    WHERE website_id=:website AND product_id=:product AND id=:id AND revision=:revision AND stock_quantity=:previous');
                $update->execute(['quantity'=>$row['count'],'website'=>$website,'product'=>$product,'id'=>$row['id'],
                    'revision'=>$row['revision'],'previous'=>$row['before']]);
                if ($update->rowCount() !== 1) { throw new StoreProductConflict('An option changed. No counts were applied. Compare a fresh saved copy.'); }
                $row['newRevision'] = (string) ($revision + 1);
                $this->app->audit()->log($actor, 'store.variant_draft_saved', 'website_store_variant', $row['id'], [
                    'website_id'=>$website,'product_id'=>$product,'revision'=>$revision+1,
                    'stock_quantity'=>(int) $row['count'],'previous_stock_quantity'=>(int) $row['before'],
                ]);
            }
            unset($row);
            $receipt = ['schema'=>1,'websiteId'=>$website,'customerId'=>$customer,'serviceId'=>$service,'productId'=>$product,
                'productName'=>$context['product']['name'],'actorId'=>$actor,'note'=>$intent['note'],'rows'=>$rows,'recordedAt'=>gmdate('Y-m-d H:i:s')];
            $json = json_encode($receipt, JSON_THROW_ON_ERROR);
            $save = $pdo->prepare('INSERT INTO website_store_stock_count_operations
                (website_id,customer_id,service_id,product_id,actor_user_id,operation_key_hash,request_hash,result_json,result_hash,created_at)
                VALUES (:website,:customer,:service,:product,:actor,:key,:request,:result,:hash,NOW())');
            $save->execute(['website'=>$website,'customer'=>$customer,'service'=>$service,'product'=>$product,'actor'=>$actor,
                'key'=>$keyHash,'request'=>$fingerprint,'result'=>$json,'hash'=>hash('sha256',$json)]);
            $saved = $this->operation($pdo, $website, $customer, $keyHash);
            if ($saved === null) { throw new RuntimeException('Count receipt was not confirmed.'); }
            return ['receipt'=>$this->verifiedReceipt($saved,$website,$customer,$service,$product),'replayed'=>false,'operationKey'=>$intent['operation_key']];
        });
    }

    /**
     * @return array<mixed> */
    public function receipt(int $customer, int $service, int $product, int $actor, string $key, ?callable $authorize = null): array
    {
        return $this->guard($customer, $service, $actor, $authorize, function (PDO $pdo, int $website) use ($customer, $service, $product, $key): array {
            self::key($key);
            $row = $this->operation($pdo, $website, $customer, hash('sha256',$key));
            if ($row === null || (string) $row['service_id'] !== (string) $service || (string) $row['product_id'] !== (string) $product) {
                throw new DomainException('Count receipt unavailable.');
            }
            return ['receipt'=>$this->verifiedReceipt($row,$website,$customer,$service,$product),'receiptId'=>(string)$row['id']];
        });
    }

    /** Numeric saved-receipt selection is distinct from the original request-key recovery URL.
     * @return array<mixed>
     */
    public function savedReceipt(int $customer,int $service,int $product,int $actor,int $id,?callable $authorize=null):array
    {
        return $this->guard($customer,$service,$actor,$authorize,function(PDO $pdo,int $website)use($customer,$service,$product,$id):array {
            if($id<1) { throw new DomainException('Count receipt unavailable.'); }
            $query=$pdo->prepare('SELECT id,website_id,customer_id,service_id,product_id,actor_user_id,request_hash,result_json,result_hash
                FROM website_store_stock_count_operations WHERE id=:id AND website_id=:website AND customer_id=:customer AND service_id=:service AND product_id=:product');
            $query->execute(['id'=>$id,'website'=>$website,'customer'=>$customer,'service'=>$service,'product'=>$product]);$row=$query->fetch(PDO::FETCH_ASSOC);
            if(!is_array($row)) { throw new DomainException('Count receipt unavailable.'); }
            return ['receipt'=>$this->verifiedReceipt($row,$website,$customer,$service,$product),'receiptId'=>(string)$row['id']];
        });
    }

    /** @return array<mixed> */
    private function historyRows(PDO $pdo,int $website,int $customer,int $service,int $product,?int $before):array
    {
        if($before!==null && $before<1) { throw new DomainException('Count receipt page unavailable.'); }
        $sql='SELECT id,website_id,customer_id,service_id,product_id,actor_user_id,request_hash,result_json,result_hash FROM website_store_stock_count_operations
            WHERE website_id=:website AND customer_id=:customer AND service_id=:service AND product_id=:product';
        $parameters=['website'=>$website,'customer'=>$customer,'service'=>$service,'product'=>$product];
        if($before!==null) { $sql.=' AND id<:before';$parameters['before']=$before; }
        $query=$pdo->prepare($sql.' ORDER BY id DESC LIMIT 26');$query->execute($parameters);$rows=$query->fetchAll(PDO::FETCH_ASSOC);
        $next=null;if(count($rows)>25) { array_pop($rows);$next=(int)$rows[24]['id']; }
        $items=[];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            try {
                $saved = $this->verifiedReceipt($row, $website, $customer, $service, $product);
                $savedRows = $saved['rows'] ?? null;
                if (!is_array($savedRows)) {
                    throw new RuntimeException('Saved count receipt could not be verified.');
                }
                $changes = 0;
                foreach ($savedRows as $savedRow) {
                    if (!is_array($savedRow)) {
                        throw new RuntimeException('Saved count receipt could not be verified.');
                    }
                    if ($savedRow['before'] !== $savedRow['count']) {
                        ++$changes;
                    }
                }
            } catch (RuntimeException | \JsonException) {
                // Retain the owned receipt's place in history, but never expose
                // unverified notes or totals or use it to recover a write.
                $items[] = ['id' => $id, 'unverified' => true];
                continue;
            }
            $items[] = ['id'=>$id,'recordedAt'=>$saved['recordedAt'],'note'=>$saved['note'],'options'=>count($savedRows),'changes'=>$changes];
        }
        return ['savedCounts'=>$items,'savedCountsBefore'=>$before,'savedCountsNextBefore'=>$next];
    }

    /**
     * @param array<mixed> $input
     * @return CountIntent */
    public static function intent(array $input): array
    {
        $website = (string) self::whole($input['website_id'] ?? null, 1, PHP_INT_MAX);
        $productRevision = (string) self::whole($input['product_revision'] ?? null, 1, PHP_INT_MAX - 1);
        $key = self::key($input['operation_key'] ?? null);
        $note = $input['note'] ?? '';
        if (!is_string($note) || strlen($note)>self::MAX_NOTE_BYTES || !mb_check_encoding($note,'UTF-8') || mb_strlen($note,'UTF-8')>self::MAX_NOTE_CHARACTERS
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$note)) {
            throw new StoreStockCountValidation('Keep the private note within 500 characters, without control characters.');
        }
        $raw = $input['rows'] ?? null;
        if (!is_array($raw) || $raw===[] || count($raw)>self::MAX_ROWS) { throw new StoreStockCountValidation('Enter counts for 1 through 50 options. Narrow the filters for a larger count.'); }
        $rows=[];
        foreach ($raw as $id=>$fields) {
            $id = self::whole((string) $id,1,PHP_INT_MAX);
            if (!is_array($fields) || array_diff(array_keys($fields),['revision','recorded','count'])!==[] || !is_string($fields['count'] ?? null)) {
                throw new StoreStockCountValidation('The option count fields could not be verified.');
            }
            $revision=(string) self::whole($fields['revision']??null,1,PHP_INT_MAX-1);
            $recorded=(string) self::whole($fields['recorded']??null,0,StoreProducts::MAX_STOCK_QUANTITY);
            if ($fields['count']==='') { continue; }
            $count=(string) self::whole($fields['count'],0,StoreProducts::MAX_STOCK_QUANTITY);
            $rows[]=['id'=>$id,'revision'=>$revision,'recorded'=>$recorded,'count'=>$count];
        }
        if ($rows===[]) { throw new StoreStockCountValidation('Enter at least one counted quantity. Zero is a valid count; blank leaves an option unchanged.'); }
        usort($rows,static fn(array $a,array $b):int=>$a['id']<=>$b['id']);
        return ['website_id'=>$website,'product_revision'=>$productRevision,'rows'=>$rows,'note'=>trim($note),'operation_key'=>$key];
    }

    /** Lock the exact product before constructing source labels/revision; no legacy writer changes.
     *
     * @return array{product:array{name:string,revision:int|string,...},...}
     */
    private function productContext(PDO $pdo, int $website, int $customer, int $service, int $product): array
    {
        $query=$pdo->prepare('SELECT id,revision,name FROM website_store_products WHERE website_id=:website AND id=:product'
            .($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':''));
        $query->execute(['website'=>$website,'product'=>$product]);$locked=$query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($locked) || !is_string($locked['name'] ?? null)
            || (!is_int($locked['revision'] ?? null) && !is_string($locked['revision'] ?? null))) {
            throw new DomainException('Count product unavailable.');
        }
        $context=$this->app->storeProducts()->workspace($customer,$service,$product);
        if (!is_array($context['product'] ?? null)) {
            throw new DomainException('Count product unavailable.');
        }
        $context['product']=array_replace($context['product'],$locked);
        return $context;
    }

    /**
     * @param array{product:array{name:string,revision:int|string,...},...} $context
     * @param CountIntent $intent
     * @return list<CountRow> */
    private function sourceRows(PDO $pdo, int $website, int $product, array $context, array $intent): array
    {
        if ((string)$website!==$intent['website_id'] || (string)$context['product']['revision']!==$intent['product_revision']) {
            throw new StoreProductConflict('This product or website changed. No counts were applied. Compare a fresh saved copy.');
        }
        $result=[];
        foreach ($intent['rows'] as $row) {
            $query=$pdo->prepare('SELECT id,revision,name,sku,stock_quantity,available FROM website_store_variants
                WHERE website_id=:website AND product_id=:product AND id=:id'.($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':''));
            $query->execute(['website'=>$website,'product'=>$product,'id'=>$row['id']]);
            $saved=$query->fetch(PDO::FETCH_ASSOC);
            if (!is_array($saved)) { throw new DomainException('Count option unavailable.'); }
            if ((string)$saved['revision']!==$row['revision'] || (string)$saved['stock_quantity']!==$row['recorded']) {
                throw new StoreProductConflict('An option changed. No counts were applied. Compare a fresh saved copy.');
            }
            if (!is_string($saved['name'] ?? null) || !is_string($saved['sku'] ?? null)
                || !mb_check_encoding($saved['name'], 'UTF-8') || !mb_check_encoding($saved['sku'], 'UTF-8')) {
                throw new RuntimeException('Saved count labels unavailable.');
            }
            $result[]=['id'=>$row['id'],'revision'=>$row['revision'],'name'=>$saved['name'],'sku'=>$saved['sku'],
                'before'=>$row['recorded'],'count'=>$row['count'],'delta'=>(string)((int)$row['count']-(int)$row['recorded'])];
        }
        return $result;
    }

    /**
     * @template T
     * @param callable(PDO,int):T $work
     * @return T */
    private function guard(int $customer,int $service,int $actor,?callable $authorize,callable $work):mixed
    {
        return $this->app->storeProducts()->stockCountWrite($customer,$service,$actor,static function(PDO $pdo,int $website)use($work,$authorize):mixed {
            if ($authorize!==null) { $authorize(); }
            return $work($pdo,$website);
        });
    }

    /**
     * @param CountIntent $intent */
    private function fingerprint(int $customer,int $service,int $product,int $actor,array $intent):string
    {
        return hash('sha256',json_encode([$customer,$service,$product,$actor,$intent],JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<mixed>|null */
    private function operation(PDO $pdo,int $website,int $customer,string $key):?array
    {
        $query=$pdo->prepare('SELECT id,website_id,customer_id,service_id,product_id,actor_user_id,request_hash,result_json,result_hash FROM website_store_stock_count_operations
            WHERE website_id=:website AND customer_id=:customer AND operation_key_hash=:key');
        $query->execute(['website'=>$website,'customer'=>$customer,'key'=>$key]);$row=$query->fetch(PDO::FETCH_ASSOC);
        return is_array($row)?$row:null;
    }

    /** Verify stored JSON before projecting it into a private HTML receipt.
     * @param array<mixed> $row
     * @return array<mixed> */
    private function verifiedReceipt(array $row,int $website,int $customer,int $service,int $product):array
    {
        $json=$row['result_json'];
        if (!is_string($json) || strlen($json)>131072 || !is_string($row['result_hash']) || !hash_equals($row['result_hash'],hash('sha256',$json))) {
            throw new RuntimeException('Saved count receipt could not be verified.');
        }
        $value=json_decode($json,true,32,JSON_THROW_ON_ERROR);
        if(!is_array($value) || array_keys($value)!==['schema','websiteId','customerId','serviceId','productId','productName','actorId','note','rows','recordedAt']
            || !is_string($row['request_hash']) || preg_match('/\A[a-f0-9]{64}\z/D',$row['request_hash'])!==1) {
            throw new RuntimeException('Saved count receipt could not be verified.');
        }
        if (($value['schema']??null)!==1 || ($value['websiteId']??null)!==$website || ($value['customerId']??null)!==$customer
            || ($value['serviceId']??null)!==$service || ($value['productId']??null)!==$product || ($value['actorId']??null)!==(int)$row['actor_user_id']
            || !is_string($value['productName']??null) || !is_string($value['note']??null) || !is_string($value['recordedAt']??null)
            || !is_array($value['rows']??null) || !array_is_list($value['rows']) || count($value['rows'])<1 || count($value['rows'])>self::MAX_ROWS) {
            throw new RuntimeException('Saved count receipt could not be verified.');
        }
        self::receiptText($value['productName'],150);self::receiptText($value['note'],self::MAX_NOTE_BYTES,self::MAX_NOTE_CHARACTERS);
        $time=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$value['recordedAt'],new \DateTimeZone('UTC'));
        if($time===false || $time->format('Y-m-d H:i:s')!==$value['recordedAt']) { throw new RuntimeException('Saved count receipt could not be verified.'); }
        $seen=[];
        try { foreach($value['rows'] as $r) {
            if(!is_array($r) || array_keys($r)!==['id','revision','name','sku','before','count','delta','newRevision'] || !is_int($r['id']??null) || isset($seen[$r['id']]) || !is_string($r['name']??null) || !is_string($r['sku']??null)) { throw new RuntimeException('Saved count receipt could not be verified.'); }
            self::receiptText($r['name'],150);self::receiptText($r['sku'],64);
            $seen[$r['id']]=true;self::whole((string)$r['id'],1,PHP_INT_MAX);
            $before=self::whole($r['before']??null,0,StoreProducts::MAX_STOCK_QUANTITY);$count=self::whole($r['count']??null,0,StoreProducts::MAX_STOCK_QUANTITY);
            $revision=self::whole($r['revision']??null,1,PHP_INT_MAX-1);
            if (($r['delta']??null)!==(string)($count-$before) || ($r['newRevision']??null)!==(string)($revision+($before===$count?0:1))) {
                throw new RuntimeException('Saved count receipt could not be verified.');
            }
        } } catch(StoreStockCountValidation $error) { throw new RuntimeException('Saved count receipt could not be verified.',0,$error); }
        return $value;
    }

    private static function receiptText(string $value,int $max,?int $characters=null):void
    {
        if(strlen($value)>$max || !mb_check_encoding($value,'UTF-8') || ($characters!==null && mb_strlen($value,'UTF-8')>$characters) || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$value)) {
            throw new RuntimeException('Saved count receipt could not be verified.');
        }
    }

    private static function whole(mixed $value,int $min,int $max):int
    {
        if(!is_string($value) || preg_match('/\A(?:0|[1-9][0-9]*)\z/D',$value)!==1) { throw new StoreStockCountValidation('Use whole counted units and valid saved option revisions. Zero is allowed; negative, fractional or missing counts are not.'); }
        $n=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]);
        if($n===false) { throw new StoreStockCountValidation('Counted units must be from 0 through 2,147,483,647 and saved revisions must be valid.'); }
        return $n;
    }

    private static function key(mixed $key):string
    {
        if(!is_string($key) || preg_match('/\A[a-f0-9]{64}\z/D',$key)!==1) { throw new StoreStockCountValidation('Open a fresh count form to obtain a valid request reference.'); }
        return $key;
    }
}
