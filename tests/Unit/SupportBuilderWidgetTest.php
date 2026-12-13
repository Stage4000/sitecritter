<?php
declare(strict_types=1);
use App\SupportDesk\{BuilderWidget,BuilderWidgetNotice,Schema,SupportError};

/** @return array{PDO,BuilderWidget} */
function supportBuilderFixture():array{
    $db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $db->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,customer_id INTEGER,password_hash TEXT,is_active INTEGER);
        CREATE TABLE roles(id INTEGER PRIMARY KEY,name TEXT);CREATE TABLE user_roles(user_id INTEGER,role_id INTEGER);
        CREATE TABLE plans(id INTEGER PRIMARY KEY,builder_enabled INTEGER);
        CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER,plan_id INTEGER,service_type TEXT);
        CREATE TABLE websites(id INTEGER PRIMARY KEY,service_id INTEGER,builder_enrolled INTEGER);
        CREATE TABLE domains(id INTEGER PRIMARY KEY,service_id INTEGER,customer_id INTEGER,domain_name TEXT,is_primary INTEGER);
        CREATE TABLE audit_logs(id INTEGER PRIMARY KEY,actor_user_id INTEGER,action TEXT,entity_type TEXT,entity_id INTEGER,context_json TEXT,created_at TEXT);
        INSERT INTO users VALUES(1,1,'',1),(2,2,'',1),(3,NULL,'',1),(4,1,'',1);
        INSERT INTO roles VALUES(1,'customer'),(2,'admin');INSERT INTO user_roles VALUES(1,1),(2,1),(3,2),(4,1);
        INSERT INTO plans VALUES(1,1),(2,0);INSERT INTO services VALUES(7,1,1,'website_hosting'),(8,2,1,'website_hosting'),(9,1,1,'website_hosting'),(10,1,2,'website_hosting');
        INSERT INTO websites VALUES(70,7,1),(80,8,1),(90,9,0),(100,10,1);
        INSERT INTO domains VALUES(1,7,1,'client-a.example.test',1),(2,8,2,'client-b.example.test',1);");
    $db->prepare('UPDATE users SET password_hash=?')->execute([password_hash('Synthetic builder current password',PASSWORD_DEFAULT)]);
    Schema::install($db);
    $db->exec("INSERT INTO support_workspaces VALUES(1,1,'Client A support',1,0),(2,2,'Client B support',1,0),(3,NULL,'In-house support',1,0);
        INSERT INTO support_members VALUES(1,1,'manager',1),(2,2,'manager',1),(3,3,'manager',1),(1,4,'agent',1);
        INSERT INTO support_sites VALUES(1,1,'builder-site-000001','Client A widget','https://client-a.example.test',1),
            (2,2,'builder-site-000002','Client B widget','https://client-b.example.test',1),
            (3,3,'builder-site-000003','In-house widget','https://in-house.example.test',1),
            (4,1,'builder-site-000004','Disabled A widget','https://client-a.example.test',0)");
    return [$db,new BuilderWidget($db,true,'https://support.example.test')];
}
function supportBuilderDenied(callable $action,int $status):void{
    try{$action();throw new RuntimeException('Expected support refusal.');}catch(SupportError $e){test_assert_same($status,$e->status);}
}

return [
    'Builder widget admits only its defined notice and matching status' => static function(): void {
        foreach ([
            [422,'Current password was not accepted.'],
            [409,'Widget settings changed. Reload current settings before saving again.'],
            [400,'Use one exact HTTPS origin, with no path, wildcard or credentials.'],
            [429,'Too many requests. Please wait.'],
        ] as [$status,$message]) {
            $notice = BuilderWidgetNotice::fromSupportError(new SupportError($message,$status));
            test_assert_same($message,$notice->value);
            test_assert_same($status,$notice->status());
        }
        foreach ([
            new SupportError('Synthetic internal storage diagnostic.',403),
            new SupportError('Current password was not accepted.',500),
        ] as $error) {
            $notice = BuilderWidgetNotice::fromSupportError($error);
            test_assert_same(503,$notice->status());
            test_assert_same('The widget settings could not be verified. Review the saved settings before retrying.',$notice->value);
        }
    },
    'Builder widget binding requires owned enrollment explicit manager exact origin and current password' => static function():void{
        [$db,$widget]=supportBuilderFixture();$pw='Synthetic builder current password';
        $state=$widget->state(1,7,1);test_assert_same([1,4],array_column($state['choices'],'id'));test_assert_same(0,$state['version']);
        supportBuilderDenied(fn()=>$widget->change(1,7,1,'wrong','builder-widget-op01',0,1),422);
        supportBuilderDenied(fn()=>$widget->change(1,7,4,$pw,'builder-widget-op02',0,1),403);
        supportBuilderDenied(fn()=>$widget->change(1,7,1,$pw,'builder-widget-op03',0,2),403);
        supportBuilderDenied(fn()=>$widget->state(1,7,3),403);supportBuilderDenied(fn()=>$widget->state(2,7,2),404);
        foreach([9,10]as$service)supportBuilderDenied(fn()=>$widget->state(1,$service,1),404);
        $result=$widget->change(1,7,1,$pw,'builder-widget-success01',0,1);test_assert_same(1,$result['version']);
        test_assert_same($result,$widget->change(1,7,1,$pw,'builder-widget-success01',0,1));
        test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM support_builder_operations')->fetchColumn());
        supportBuilderDenied(fn()=>$widget->change(1,7,1,$pw,'builder-widget-success01',0,4),409);
        supportBuilderDenied(fn()=>$widget->change(1,7,1,$pw,'builder-widget-stale001',0,4),409);
        $stored=implode(' ',array_column($db->query('SELECT context_json FROM audit_logs')->fetchAll(PDO::FETCH_ASSOC),'context_json'));test_assert_true(!str_contains($stored,$pw));
    },
    'Builder owner can remove a widget after manager revocation but moved inactive and switched actors cannot configure it' => static function():void{
        [$db,$widget]=supportBuilderFixture();$pw='Synthetic builder current password';$before=$_SESSION??[];
        try{
            $widget->change(1,7,1,$pw,'builder-widget-revoke01',0,1);$db->exec("UPDATE support_members SET role='agent' WHERE user_id=1");
            test_assert_same(-1,$widget->state(1,7,1)['selected']);$off=$widget->change(1,7,1,$pw,'builder-widget-remove01',1,0);test_assert_same(2,$off['version']);
            foreach(['customer_support_session','admin_customer_preview']as$key){$_SESSION[$key]=['fixture'=>true];supportBuilderDenied(fn()=>$widget->state(1,7,1),403);unset($_SESSION[$key]);}
            $db->exec('UPDATE users SET customer_id=2 WHERE id=1');supportBuilderDenied(fn()=>$widget->change(1,7,1,$pw,'builder-widget-remove01',1,0),403);
            $db->exec('UPDATE users SET customer_id=1,is_active=0 WHERE id=1');supportBuilderDenied(fn()=>$widget->state(1,7,1),403);
        }finally{$_SESSION=$before;}
    },
    'Builder widget capture is explicit immutable origin-bound and preview never starts an embedded conversation' => static function():void{
        [$db,$widget]=supportBuilderFixture();$widget->change(1,7,1,'Synthetic builder current password','builder-widget-render01',0,1);
        $snapshot=$widget->snapshot(1,7,70,'https://client-a.example.test');$html=BuilderWidget::html($snapshot,false);
        test_assert_true(str_contains($html,'https://support.example.test/support/embed.js'));test_assert_true(str_contains($html,'data-site="builder-site-000001"'));
        $preview=BuilderWidget::html($snapshot,true);test_assert_true(str_contains($preview,'Preview widget in a new tab'));test_assert_true(!str_contains($preview,'<script'));
        $db->exec('UPDATE support_sites SET enabled=0 WHERE id=1');test_assert_same('',BuilderWidget::html($widget->snapshot(1,7,70),false));test_assert_same($html,BuilderWidget::html($snapshot,false));
        $db->exec('UPDATE support_workspaces SET customer_id=2 WHERE id=1');test_assert_same(null,$widget->snapshot(1,7,70));
        test_assert_same(null,$widget->snapshot(1,7,70,'https://different.example.test'));
        $off=new BuilderWidget(new PDO('sqlite::memory:'),false,'');test_assert_same(null,$off->snapshot(1,7,70));supportBuilderDenied(fn()=>$off->state(1,7,1),503);
    },
    'Builder widget refuses ambiguous foreign or missing domain bindings without reassigning support ownership' => static function():void{
        [$db,$widget]=supportBuilderFixture();$pw='Synthetic builder current password';
        $db->exec('UPDATE domains SET customer_id=2 WHERE id=1');supportBuilderDenied(fn()=>$widget->change(1,7,1,$pw,'builder-widget-domain01',0,1),409);
        $db->exec("UPDATE domains SET customer_id=1 WHERE id=1;INSERT INTO domains VALUES(3,7,1,'alias.example.test',1)");supportBuilderDenied(fn()=>$widget->state(1,7,1),404);
        test_assert_same(null,$widget->snapshot(1,7,70)); // Unconfigured component cannot break an existing preview.
        $db->exec('DELETE FROM domains WHERE service_id=7');test_assert_same(null,$widget->state(1,7,1)['origin']);supportBuilderDenied(fn()=>$widget->change(1,7,1,$pw,'builder-widget-domain02',0,1),409);
        test_assert_same(0,(int)$db->query('SELECT COUNT(*) FROM support_builder_widgets')->fetchColumn());
    },
    'Builder widget audit failures roll back binding and retry receipt and never take an ambient transaction' => static function():void{
        [$db,$widget]=supportBuilderFixture();$db->exec("CREATE TRIGGER fail_widget_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'Synthetic widget audit failure');END");
        test_assert_throws(fn()=>$widget->change(1,7,1,'Synthetic builder current password','builder-widget-audit001',0,1),PDOException::class);
        foreach(['support_builder_widgets','support_builder_operations','audit_logs']as$table)test_assert_same(0,(int)$db->query('SELECT COUNT(*) FROM '.$table)->fetchColumn());
        $db->exec('DROP TRIGGER fail_widget_audit');$db->beginTransaction();
        test_assert_throws(fn()=>$widget->change(1,7,1,'Synthetic builder current password','builder-widget-ambient1',0,1),RuntimeException::class);test_assert_true($db->inTransaction());
        test_assert_same(null,$widget->snapshot(1,7,70));test_assert_true($db->inTransaction());$db->rollBack();
    },
    'Actual Builder checked releases capture widget markup and reject a stale review while keeping prior bytes immutable' => static function():void{
        require_once dirname(__DIR__).'/Support/BuilderPublicationFixture.php';
        $fixture=new Tests\Support\BuilderPublicationFixture();
        try{
            $config=$fixture->app->config();$config['support_builder_enabled']=true;$config['support_public_origin']='https://support.example.test';
            $app=new App\Application($config);$db=$app->db()->pdo();$db->sqliteCreateFunction('NOW',static fn():string=>'2026-12-01 00:00:00');
            $db->exec('ALTER TABLE users ADD COLUMN password_hash TEXT');$db->prepare('UPDATE users SET password_hash=?')->execute([password_hash('Synthetic builder current password',PASSWORD_DEFAULT)]);
            Schema::install($db);$db->exec("INSERT INTO support_workspaces VALUES(1,1,'Fixture team',1,0);INSERT INTO support_members VALUES(1,1,'manager',1);
                INSERT INTO support_sites VALUES(1,1,'builder-release-0001','Fixture widget','https://site.customer-1.invalid',1)");
            $widget=new BuilderWidget($db,true,'https://support.example.test');$publication=new App\Services\BuilderRedirectPublication($app);
            $without=$publication->review(1,10)['candidate'];test_assert_true(is_array($without));
            $widget->change(1,10,1,'Synthetic builder current password','builder-release-bind01',0,1);
            $with=$publication->review(1,10)['candidate'];test_assert_true($with['id']!==$without['id']);
            test_assert_true(str_contains($with['files']['index.html'],'data-site="builder-release-0001"'));
            test_assert_true(str_contains($app->builder()->previewHtml(1,10,$fixture->source->homePageId),'Support widget preview'));
            test_assert_throws(fn()=>$publication->publish(1,10,1,0,$without['id']),RuntimeException::class,'changed');
            $selected=$publication->publish(1,10,1,0,$with['id']);$frozen=$publication->selected(1,10);
            $widget->change(1,10,1,'Synthetic builder current password','builder-release-off001',1,0);
            $fresh=$publication->review(1,10)['candidate'];test_assert_true($fresh['id']!==$selected);test_assert_true(!str_contains($fresh['files']['index.html'],'/support/embed.js'));
            test_assert_same($frozen,$publication->selected(1,10));test_assert_same([],glob($fixture->source->root.'/published/*'));
        }finally{$fixture->cleanup();}
    },
];
