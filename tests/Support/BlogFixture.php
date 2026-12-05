<?php
declare(strict_types=1);
require_once __DIR__.'/BuilderSocialLinksFixture.php';
function blog_fixture():array
{
 $fixture=new Tests\Support\BuilderSocialLinksFixture();$app=$fixture->application();$pdo=$app->db()->pdo();
 if ($pdo instanceof \Pdo\Sqlite) {
  $pdo->createFunction('NOW',static fn():string=>'2026-01-01 00:00:00');
 } else {
  $pdo->sqliteCreateFunction('NOW',static fn():string=>'2026-01-01 00:00:00');
 }
 $pdo->exec(<<<'SQL'
    ALTER TABLE users ADD COLUMN customer_id INTEGER REFERENCES customers(id);
    ALTER TABLE users ADD COLUMN is_active INTEGER NOT NULL DEFAULT 1;
    CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT NOT NULL UNIQUE);
    CREATE TABLE user_roles (
        user_id INTEGER REFERENCES users(id), role_id INTEGER REFERENCES roles(id), PRIMARY KEY (user_id, role_id)
    );
    INSERT INTO users (id, name, customer_id) VALUES (1, 'Synthetic Blog owner', 1), (2, 'Other Blog owner', 2);
    INSERT INTO roles VALUES (1, 'customer'), (2, 'admin');
    INSERT INTO user_roles VALUES (1, 1), (2, 1);
    SQL);
 $sql=file_get_contents(dirname(__DIR__,2).'/migrations/025_website_articles.sql');$sql=str_replace(['BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY','BIGINT UNSIGNED','LONGTEXT',' ENGINE=InnoDB'],['INTEGER PRIMARY KEY AUTOINCREMENT','INTEGER','TEXT',''],$sql);$sql=preg_replace('/ INDEX idx_articles_website \(website_id,id\),\R/','',$sql);$sql=str_replace('UNIQUE KEY uq_article_revision','UNIQUE',$sql);$pdo->exec($sql);
 $layouts = file_get_contents(dirname(__DIR__, 2) . '/migrations/033_website_blog_layouts.sql');
 $pdo->exec(str_replace(['BIGINT UNSIGNED', 'TINYINT(1)', ' ENGINE=InnoDB'], ['INTEGER', 'INTEGER', ''], $layouts));
 $plans = file_get_contents(dirname(__DIR__, 2) . '/migrations/049_blog_publication_plans.sql');
 $pdo->exec(str_replace(['BIGINT UNSIGNED', 'TINYINT(1)', ' ENGINE=InnoDB'], ['INTEGER', 'INTEGER', ''], $plans));
 $pdo->exec("ALTER TABLE website_assets ADD COLUMN original_name TEXT; ALTER TABLE website_assets ADD COLUMN public_path TEXT;INSERT INTO website_assets(id,website_id,original_name,public_path) VALUES(1,20,'Photo','/uploads/service-10/photo.jpg'),(2,999,'Foreign','/uploads/service-10/foreign.jpg'),(3,20,'Unsafe','//external.test/x.jpg');");return [$fixture,$app,$pdo];
}
