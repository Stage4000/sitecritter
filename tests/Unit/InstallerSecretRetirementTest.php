<?php
declare(strict_types=1);
use App\Installer\InitialCatalog;
use App\Installer\InstallerConfig;
use App\Installer\InstallerRenderer;
return [
 'all installer render paths discard plaintext account seed input' => static function (): void {
  $input=['hostname'=>'localhost','db_name'=>'test','db_user'=>'test','db_pass'=>'syntheticDB','mail_ip'=>'127.0.0.1','seed_admin_email'=>'admin@example.test','seed_admin_password'=>'SENTINEL-ADMIN-PASSWORD','seed_customer_password'=>'SENTINEL-CUSTOMER-PASSWORD'];
  $c=(new InstallerConfig())->normalize($input);
  test_assert_same('', $c['seed_admin_password']); test_assert_same('', $c['seed_customer_password']);
  foreach ([false,true] as $quick) {
   $env=(new InstallerRenderer())->renderEnv($input+['quickstart'=>$quick]);
   test_assert_true(!str_contains($env,'SEED_')); test_assert_true(!str_contains($env,'SENTINEL-'));
  }
 },
 'catalog seeding is repeatable and never creates or resets accounts' => static function (): void {
  $pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
  $pdo->exec("CREATE TABLE products (name TEXT); CREATE TABLE users (name TEXT); INSERT INTO users VALUES ('existing-account');");
  $templates=0;
  $create=static function(array $p, mixed $actor) use($pdo):void { test_assert_same(null,$actor);$q=$pdo->prepare('INSERT INTO products VALUES (?)');$q->execute([$p['product_name']]); };
  $seed=static function() use(&$templates):void { ++$templates; };
  InitialCatalog::seed($pdo,$create,$seed); InitialCatalog::seed($pdo,$create,$seed);
  test_assert_same(3,(int)$pdo->query('SELECT COUNT(*) FROM products')->fetchColumn());
  test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn());
  test_assert_same('existing-account',$pdo->query('SELECT name FROM users')->fetchColumn());test_assert_same(2,$templates);
 },
 'legacy standalone seed cannot manufacture default accounts' => static function():void {
  $root=dirname(__DIR__,2);$seed=file_get_contents($root.'/bin/seed.php');
  test_assert_true(str_contains($seed,'seed-catalog.php'));
  foreach (['ChangeMe','password_hash','createUser','SEED_ADMIN_PASSWORD'] as $bad) { test_assert_true(!str_contains($seed,$bad)); }
  $script=file_get_contents($root.'/install/ubuntu-24.04/bootstrap.sh');
  test_assert_true(!str_contains($script,'bin/seed.php'));
  test_assert_true(!str_contains($script,'CREATE DATABASE IF NOT EXISTS'));
  test_assert_true(str_contains($script,'collect_initial_identity'));
 }
];
