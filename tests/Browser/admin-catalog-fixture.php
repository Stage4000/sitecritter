<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require_once dirname(__DIR__).'/Support/AdminCatalogFixture.php';
set_error_handler(static function(int $level,string $message,string $file,int $line):never{throw new ErrorException($message,0,$level,$file,$line);});
$fixture=new Tests\Support\AdminCatalogFixture();
try {
    $fixture->app->router()->get('/admin/audit', [App\Controllers\AdminController::class, 'audit']);
    $fixture->app->router()->get('/templates/{id}/preview', static fn (App\Http\Request $request, App\Application $app) =>
        (new App\Controllers\TemplatePreviewController($app))->show($request));
    while (($line=fgets(STDIN))!==false) {
        $input=json_decode($line,true,512,JSON_THROW_ON_ERROR);
        if (($input['control'] ?? '') === 'rate-history') {
            // Creation uses the real catalog service. MariaDB tests cover the transactional edit.
            $fixture->app->catalog()->createProductWithPlan([
                'service_type' => 'email_service', 'product_name' => 'Studio mail', 'plan_name' => 'Mail',
                'email_accounts' => '5', 'billing_unit_amount' => '4.17',
            ] + Tests\Support\AdminCatalogFixture::product(), 1);
            $fixture->pdo->prepare("INSERT INTO audit_logs(actor_user_id,action,entity_type,entity_id,context_json,created_at)
                VALUES (1,'catalog.product_updated','product',2,?,NOW())")->execute([json_encode([
                    'plan_id'=>2, 'service_type'=>'email_service', 'billing_model'=>'email_per_inbox_month',
                    'rate_before_usd'=>'4.17', 'rate_usd'=>'6.43', 'changed_fields'=>['price'], 'note'=>'PRIVATE_NOTE',
                ], JSON_THROW_ON_ERROR)]);
            $fixture->pdo->exec('PRAGMA query_only=ON');
        }
        if (($input['control'] ?? '') === 'plan-directory') {
            // Include a shared product, a legacy flat rate and an approval-only plan.
            $fixture->pdo->exec(<<<'SQL'
                UPDATE products SET name='Studio hosting' WHERE id=1;
                INSERT INTO products (id,name,service_type,is_active) VALUES
                    (2,'Café mail','email_service',1), (3,'Domain registration','domain_service',1),
                    (4,'Community sites','website_hosting',1), (5,'Office mail','email_service',1);
                INSERT INTO plans (id,product_id,name,price_monthly,currency,storage_gb,email_accounts,builder_enabled,is_active,
                                   billing_model,billing_unit_amount,free_website_signup) VALUES
                    (10,1,'Professional','32.00','USD',50,5,1,1,NULL,NULL,0),
                    (11,2,'Team inbox','0.00','USD',15,20,0,1,'email_per_inbox_month','4.75',0),
                    (12,3,'Standard domain','0.00','USD',1,0,0,1,'domain_annual','16.50',0),
                    (13,4,'Nonprofit','0.00','USD',5,0,1,1,NULL,NULL,1),
                    (14,5,'Mail essentials','12.00','USD',10,3,0,1,NULL,NULL,0);
                SQL);
        }
        if (($input['control'] ?? '') === 'domain-rates') {
            // SQLite stores the fixture price as TEXT. Use its exact representation
            // of numeric zero for the same comparison as MariaDB's DECIMAL field.
            $fixture->pdo->exec(<<<'SQL'
                UPDATE plans SET price_monthly='0' WHERE id=12;
                CREATE TABLE annual_domain_offers (suffix TEXT PRIMARY KEY, plan_id INTEGER NOT NULL UNIQUE, renewal_amount TEXT NOT NULL);
                INSERT INTO annual_domain_offers VALUES ('studio',12,'28.75');
                PRAGMA query_only=ON;
                SQL);
        }
        if (($input['control'] ?? '') === 'starter-library') {
            $fixture->pdo->exec('DELETE FROM template_pages; DELETE FROM templates');
            $fixture->app->templates()->seedDefaults();
        }
        if (($input['control'] ?? '') === 'library-edge-cases') {
            $fixture->app->templates()->createTemplate([
                'name' => 'Café <weekend> & Co.', 'category' => 'Art studio', 'is_active' => 0,
                'description' => 'Meet an illustrator in person.',
            ] + Tests\Support\AdminCatalogFixture::template(), 1);
            $fixture->pdo->prepare('INSERT INTO templates (name, category, description, theme_json, is_active) VALUES (?, ?, ?, ?, 0)')
                ->execute([str_repeat('WideWord', 25), 'Other', '<img src=x onerror="alert(1)">', '{}']);
        }
        if (($input['control'] ?? '') === 'duplicate-templates') {
            foreach ([['Workshop', 1], ['Studio', 0]] as [$category, $active]) {
                $fixture->app->templates()->createTemplate([
                    'name' => 'Same saved design', 'category' => $category, 'is_active' => $active,
                ] + Tests\Support\AdminCatalogFixture::template(), 1);
            }
        }
        if(array_key_exists('fault',$input))$fixture->app->fault=(string)$input['fault'];
        if(array_key_exists('actor',$input))$fixture->identity->actorId=$input['actor'];
        $response=isset($input['path'])?$fixture->send((string)($input['method']??'GET'),(string)$input['path'],(array)($input['form']??[])):['state'=>$fixture->state()];
        echo json_encode($response,JSON_THROW_ON_ERROR)."\n";fflush(STDOUT);
    }
}finally{$fixture->close();}
