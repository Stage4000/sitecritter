<?php
declare(strict_types=1);
namespace Tests\Support;

use App\Application;
use App\Database\Database;
use PDO;
use PDOStatement;
use RuntimeException;

/** Native transaction outcome/barrier instrumentation only; every query/result is real MariaDB. */
final class PaidAccessMemberNativePdo extends PDO
{
    public bool $beginFault=false;
    public bool $rollbackFault=false;
    public ?string $commitFault=null;
    public ?string $pausePrefix=null;
    public function beginTransaction():bool {return $this->beginFault?false:parent::beginTransaction();}
    public function commit():bool
    {
        $fault=$this->commitFault;$this->commitFault=null;
        if($fault==='before') {return false;}
        $result=parent::commit();
        if($fault==='after') {throw new RuntimeException('Synthetic unconfirmed member operation commit.');}
        return $result;
    }
    public function rollBack():bool {return $this->rollbackFault?false:parent::rollBack();}
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {
        if($this->pausePrefix!==null && str_starts_with(ltrim($query),$this->pausePrefix)) {
            $this->pausePrefix=null;echo "AUTHORIZED\n";flush();
            if(fgets(STDIN)!=="CONTINUE\n") {throw new RuntimeException('Native member continuation missing.');}
        }
        return parent::prepare($query,$options);
    }
}

/** Full real migrations are applied by the runner before seeding this isolated fixture. */
final class PaidAccessMemberNativeFixture
{
    public readonly Application $app;
    public array $portals=[];
    public array $pageIds=[];
    public const PDF="%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n% PRIVATE_SYNTHETIC_PDF \0\xF1\n%%EOF\n";

    public function __construct(public readonly PDO $pdo,bool $seed=true)
    {
        $this->app=new class($pdo) extends Application {
            private readonly Database $connection;
            public function __construct(PDO $pdo)
            {
                parent::__construct(['name'=>'Synthetic member workspace','url'=>'https://panel.example.invalid',
                    'paths'=>['views'=>dirname(__DIR__,2).'/views'],'customer_support_enabled'=>false]);
                $this->connection=new class($pdo) extends Database {
                    public function __construct(private readonly PDO $connection) {parent::__construct([]);}
                    public function pdo():PDO {return $this->connection;}
                };
            }
            public function db():Database {return $this->connection;}
        };
        if($seed) {$this->seed();}
    }
    public function newLegacyMember(string $name='Synthetic additional reader'):int
    {
        $this->app->paidAccessDownloads()->createMember(1,10,1,$name);
        return (int)$this->pdo->query('SELECT MAX(id) FROM paid_access_members WHERE website_id=20')->fetchColumn();
    }
    public function rows(string $table):array
    {
        $order=match($table) {
            'paid_access_member_portals'=>'website_id',
            'paid_access_members','paid_access_private_assets','paid_access_private_pages','audit_logs'=>'id',
            'paid_access_asset_grants'=>'website_id,member_id,asset_id',
            'paid_access_private_page_revisions'=>'website_id,page_id,revision',
            'paid_access_private_publications'=>'website_id,page_id,generation',
            'paid_access_page_grants'=>'website_id,page_id,generation,member_id',
            'paid_access_private_page_attachments'=>'website_id,page_id,revision',
            'paid_access_member_operations'=>'website_id,operation_id',
            default=>throw new RuntimeException('Unexpected native member fixture table.'),
        };
        return $this->pdo->query('SELECT * FROM '.$table.' ORDER BY '.$order)->fetchAll(PDO::FETCH_ASSOC);
    }
    public function state():array
    {
        $state=[];
        foreach(['paid_access_member_portals','paid_access_members','paid_access_private_assets','paid_access_asset_grants',
            'paid_access_private_pages','paid_access_private_page_revisions','paid_access_private_publications',
            'paid_access_page_grants','paid_access_private_page_attachments','paid_access_member_operations','audit_logs'] as $table) {
            // Hash exact BLOB bytes too; PDF payloads intentionally need not be valid UTF-8.
            $state[$table]=hash('sha256',serialize($this->rows($table)));
        }
        return $state;
    }
    private function seed():void
    {
        $this->pdo->exec("INSERT INTO customers(id,name,billing_email,status,created_at,updated_at) VALUES(1,'Synthetic member owner','owner@example.invalid','active',NOW(),NOW()),(2,'Foreign member owner','foreign@example.invalid','active',NOW(),NOW());
            INSERT INTO users(id,customer_id,name,email,password_hash,is_active,created_at,updated_at) VALUES
            (1,1,'Synthetic owner','owner@example.invalid','unused',1,NOW(),NOW()),(2,2,'Foreign owner','foreign@example.invalid','unused',1,NOW(),NOW()),
            (3,1,'Second owner','second@example.invalid','unused',1,NOW(),NOW()),(4,1,'Inactive owner','inactive@example.invalid','unused',0,NOW(),NOW()),
            (5,1,'Mixed support owner','support@example.invalid','unused',1,NOW(),NOW()),(6,1,'Mixed admin owner','admin@example.invalid','unused',1,NOW(),NOW());
            INSERT INTO roles(id,name) VALUES(1,'customer'),(2,'admin'),(3,'support');
            INSERT INTO user_roles VALUES(1,1,NOW()),(2,1,NOW()),(3,1,NOW()),(4,1,NOW()),(5,1,NOW()),(5,3,NOW()),(6,1,NOW()),(6,2,NOW());
            INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Synthetic manual access','website_hosting',NOW(),NOW());
            INSERT INTO plans(id,product_id,name,price_monthly,builder_enabled,created_at,updated_at) VALUES(1,1,'Enrolled hosting',0,1,NOW(),NOW()),(2,1,'Builder disabled',0,0,NOW(),NOW());
            INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES
            (10,1,1,'Synthetic member site','website_hosting','active','paid',NOW(),NOW()),(11,1,1,'Other owned site','website_hosting','active','paid',NOW(),NOW()),(12,2,1,'Foreign site','website_hosting','active','paid',NOW(),NOW());
            INSERT INTO websites(id,service_id,name,theme_json,site_path,builder_enrolled,created_at,updated_at) VALUES
            (20,10,'Member <studio>','{}','fixture-only',1,NOW(),NOW()),(21,11,'Other owned studio','{}','fixture-only',1,NOW(),NOW()),(22,12,'Foreign studio','{}','fixture-only',1,NOW(),NOW());
            ALTER TABLE paid_access_members AUTO_INCREMENT=100;
            ALTER TABLE paid_access_private_assets AUTO_INCREMENT=100;
            ALTER TABLE paid_access_private_pages AUTO_INCREMENT=100;");
        $downloads=$this->app->paidAccessDownloads();$pages=$this->app->paidAccessPages();
        $downloads->createMember(1,10,1,'Synthetic seed reader');
        $downloads->createMember(1,11,1,'Same customer other website');
        $downloads->createMember(2,12,2,'Foreign website reader');
        foreach([[1,10],[1,11],[2,12]] as [$customer,$service]) {$this->portals[$service]=$downloads->workspace($customer,$service)['portalKey'];}
        $downloads->addPdf(1,10,1,'Standalone <PDF>',self::PDF);
        $downloads->addPdf(1,10,1,'Published attachment',self::PDF.'% attachment fixture');
        $downloads->addPdf(1,11,1,'Other owned PDF',self::PDF);
        $downloads->addPdf(2,12,2,'Foreign PDF',self::PDF);
        $page=$pages->save(1,10,1,null,0,bin2hex(random_bytes(16)),'Approved <lesson>','PRIVATE_APPROVED_LESSON',101);
        $pages->publish(1,10,1,$page,1,0,true);$this->pageIds['attached']=$page;
        $pages->save(1,10,1,$page,1,null,'PRIVATE_NEW_DRAFT_TITLE','PRIVATE_NEW_DRAFT_BODY',100);
        $page=$pages->save(1,10,1,null,0,bin2hex(random_bytes(16)),'Second published lesson','PRIVATE_SECOND_LESSON');
        $pages->publish(1,10,1,$page,1,0,true);$this->pageIds['second']=$page;
        $this->pageIds['draft']=$pages->save(1,10,1,null,0,bin2hex(random_bytes(16)),'PRIVATE_UNPUBLISHED_LESSON','PRIVATE_UNPUBLISHED_BODY');
        foreach([[1,11,1,'sameCustomer'],[2,12,2,'foreign']] as [$customer,$service,$actor,$key]) {
            $page=$pages->save($customer,$service,$actor,null,0,bin2hex(random_bytes(16)),'PRIVATE_OTHER_WEBSITE_TITLE','PRIVATE_OTHER_WEBSITE_BODY');
            $pages->publish($customer,$service,$actor,$page,1,0,true);$this->pageIds[$key]=$page;
        }
        $this->pdo->exec('ALTER TABLE audit_logs AUTO_INCREMENT=9000');
    }
}
