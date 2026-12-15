<?php
declare(strict_types=1);
namespace App\Services;

use App\Application;
use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/** The existing Store actor/site policy, with all batch participants pinned.
 * @phpstan-type StoreBatchScope array{website:array{id:positive-int,name:string},service:array{id:int,service_type:string},canEdit:true,product:array{id:int,revision:string,name:string,sku:string,price_usd:string,available:int}}
 * @psalm-type StoreBatchScope = array{website:array{id:positive-int,name:string},service:array{id:int,service_type:string},canEdit:true,product:array{id:int,revision:string,name:string,sku:string,price_usd:string,available:int}}
 */
final class StoreVariantBatchTransaction
{
    private const TABLES=['users','user_roles','roles','services','plans','websites','website_store_products',
        'website_store_variants','audit_logs','website_store_variant_batch_operations'];
    public function __construct(private readonly Application $app){}
    /** @template T
     * @param callable(PDO,StoreBatchScope):T $work
     * @return T */
    public function run(int $customer,int $service,int $product,int $actor,?callable $authorize,callable $work):mixed
    {
        $pdo=$this->app->db()->pdo();$driver=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if($pdo->inTransaction() || !in_array($driver,['mysql','sqlite'],true) || $pdo->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION)throw new RuntimeException('An owned Store transaction is required.');
        try{
            if(!$pdo->beginTransaction())throw new RuntimeException('The batch transaction could not begin.');
            foreach(self::TABLES as $table){$q=$pdo->query('SELECT * FROM '.$table.' LIMIT 0');if($q===false)throw new RuntimeException('Batch storage is unavailable.');$q->closeCursor();}
            $lock=$driver==='mysql'?' FOR UPDATE':'';
            if($driver==='mysql'){
                $q=$pdo->prepare('SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE=\'BASE TABLE\' AND TABLE_NAME IN ('.implode(',',array_fill(0,count(self::TABLES),'?')).')');
                $q->execute(self::TABLES);$engines=$q->fetchAll(PDO::FETCH_KEY_PAIR);
                foreach(self::TABLES as $table)if(strtolower((string)($engines[$table]??''))!=='innodb')throw new RuntimeException('Transactional batch storage is required.');
            }
            try{PaidAccessActor::requireCurrent($pdo,$actor,$customer,$lock);}catch(DomainException $error){throw new StoreWritePermissionChanged('Your website permissions changed.',0,$error);}
            $q=$pdo->prepare('SELECT w.id,w.name,w.builder_enrolled,s.service_type,p.builder_enabled FROM websites w INNER JOIN services s ON s.id=w.service_id INNER JOIN plans p ON p.id=s.plan_id WHERE s.id=? AND s.customer_id=?'.$lock);
            $q->execute([$service,$customer]);$site=$q->fetch(PDO::FETCH_ASSOC);
            if(!is_array($site) || !BuilderEnrollmentPolicy::allows($site+['website'=>$site]))throw new DomainException('This website’s products are unavailable.');
            $websiteId=(int)($site['id']??0);
            if($websiteId<1)throw new DomainException('This website’s products are unavailable.');
            $q=$pdo->prepare('SELECT id,revision,name,sku,price_usd,available FROM website_store_products WHERE website_id=? AND id=?'.$lock);
            $q->execute([$websiteId,$product]);$item=$q->fetch(PDO::FETCH_ASSOC);if(!is_array($item))throw new DomainException('Product draft unavailable.');
            if($authorize!==null)$authorize();
            $context=['website'=>['id'=>$websiteId,'name'=>(string)$site['name']],'service'=>['id'=>$service,'service_type'=>(string)$site['service_type']],'canEdit'=>true,
                'product'=>['id'=>(int)$item['id'],'revision'=>(string)$item['revision'],'name'=>(string)$item['name'],'sku'=>(string)$item['sku'],'price_usd'=>(string)$item['price_usd'],'available'=>(int)$item['available']]];
            $value=$work($pdo,$context);if(!$pdo->commit())throw new RuntimeException('The batch outcome could not be confirmed.');return $value;
        }catch(Throwable $error){if($pdo->inTransaction() && !$pdo->rollBack())throw new RuntimeException('The batch rollback could not be confirmed.',0,$error);throw $error;}
    }
}
