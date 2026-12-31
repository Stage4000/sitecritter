<?php
declare(strict_types=1);
require_once __DIR__.'/BuilderSocialLinksFixture.php';
function forms_delivery_fixture(mixed $enabled=true, bool $bound=true, bool $recordOnly=false):array
{
    $fixture=new Tests\Support\BuilderSocialLinksFixture();$base=$fixture->application();
    $config=$base->config();$config['forms_delivery']=['enabled'=>$enabled,'transport'=>'mail','from_address'=>'sender@example.test'];
    if ($recordOnly) {
        $config['forms_delivery']['transport'] = 'log';
    }
    if ($bound) {
        $config['forms_delivery']['outbound'] = ['domain' => 'example.test', 'ipv4' => '192.0.2.36'];
    }
    $app=new App\Application($config);$pdo=$app->db()->pdo();
    if($pdo instanceof \Pdo\Sqlite){$pdo->createFunction('NOW',static fn():string=>'2026-01-01 00:00:00');}
    else{$pdo->sqliteCreateFunction('NOW',static fn():string=>'2026-01-01 00:00:00');}
    $pdo->exec('ALTER TABLE website_form_submissions ADD COLUMN submitted_name TEXT; ALTER TABLE website_form_submissions ADD COLUMN submitted_email TEXT; ALTER TABLE website_form_submissions ADD COLUMN submitted_phone TEXT; ALTER TABLE website_form_submissions ADD COLUMN submitted_message TEXT; ALTER TABLE website_form_submissions ADD COLUMN ip_address TEXT; ALTER TABLE website_form_submissions ADD COLUMN user_agent TEXT; ALTER TABLE website_form_submissions ADD COLUMN created_at TEXT;');
    $pdo->prepare('UPDATE website_page_revisions SET content_json=:raw WHERE page_id=:page')->execute(['raw'=>'{"sections":[{"type":"form","enabled":true}]}','page'=>$fixture->contactPageId]);$pdo->exec("UPDATE websites SET publish_status='published';UPDATE website_pages SET is_published=1,published_revision_id=current_revision_id");
    return [$fixture,$app,$pdo,new App\Http\Request('POST','/forms/submit',[],['name'=>"Visitor\r\nBcc: hidden@example.test",'email'=>'visitor@example.test','message'=>'Synthetic message'],'',[])];
}
function forms_delivery_queued(App\Application $app,Tests\Support\BuilderSocialLinksFixture $fixture,App\Http\Request $request):array
{
    $app->formDelivery()->saveSettings(1,10,'recipient@example.test',true,0);
    $app->forms()->submit(20,$fixture->contactPageId,$request);
    $job=$app->queue()->claimNext('synthetic-forms-worker');test_assert_true(is_array($job));return $job;
}

/** Add current customer-role rows only for HTTP settings tests. */
function forms_settings_actors(PDO $pdo): void
{
    $pdo->exec("ALTER TABLE users ADD COLUMN customer_id INTEGER;
        ALTER TABLE users ADD COLUMN is_active INTEGER NOT NULL DEFAULT 1;
        CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT);
        CREATE TABLE user_roles (user_id INTEGER, role_id INTEGER, PRIMARY KEY (user_id, role_id));
        INSERT INTO users (id,name,customer_id) VALUES (1,'Owner',1),(2,'Another customer',2);
        INSERT INTO roles VALUES (1,'customer'),(2,'admin'); INSERT INTO user_roles VALUES (1,1),(2,1);");
}
