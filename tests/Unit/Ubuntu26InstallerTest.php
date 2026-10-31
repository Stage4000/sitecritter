<?php
declare(strict_types=1);
use App\Installer\InstallerRenderer;
return [
 'ubuntu26 fixed FPM handler preserves loopback and rejects arbitrary backends' => static function (): void {
    $input=['quickstart'=>true,'hostname'=>'localhost','db_name'=>'sitecritter','db_user'=>'sitecritter','db_pass'=>'synthetic','mail_ip'=>'127.0.0.1','seed_admin_email'=>'admin@example.test'];
    $r=new InstallerRenderer();
    $old=$r->renderApacheVhost($input);
    test_assert_true(!str_contains($old,'SetHandler'));
    $v=$r->renderApacheVhost($input+['quickstart_php_backend'=>'fpm85']);
    test_assert_true(str_contains($v,'Listen 127.0.0.1:8080'));
    test_assert_true(str_contains($r->renderWorkerService($input+['quickstart_php_backend'=>'fpm85']), 'ExecStart=/usr/bin/php8.5 '));
    test_assert_true(str_contains($r->renderSchedulerService($input+['quickstart_php_backend'=>'fpm85']), 'ExecStart=/usr/bin/php8.5 '));
    test_assert_true(str_contains($r->renderWorkerService($input), 'ExecStart=/usr/bin/php '));
    test_assert_true(str_contains($v,'<FilesMatch "\\.php$">'));
    test_assert_true(str_contains($v,'SetHandler "proxy:unix:/run/php/php8.5-fpm.sock|fcgi://localhost/"'));
    foreach (['/tmp/arbitrary.sock','fpm83','',[],null] as $bad) {
      if ($bad === null) { continue; }
      test_assert_throws(static fn()=> $r->renderApacheVhost($input+['quickstart_php_backend'=>$bad]), RuntimeException::class);
    }
 },
 'ubuntu26 companion has distinct OS and verified artifact gates without weakening hardening' => static function (): void {
    $p=dirname(__DIR__,2);
    $s=file_get_contents($p.'/install/ubuntu-26.04/quickstart.sh');
    foreach (['VERSION_ID:-}" == 26.04','--check-quickstart26','php8.5-fpm','/usr/bin/mariadb --no-defaults','php-fpm8.5 --test','www-data:www-data','INSTALLER_QUICKSTART_PHP_BACKEND=fpm85'] as $part) { test_assert_true(str_contains($s,$part)); }
    foreach (['libapache2-mod-php','MemoryDenyWriteExecute=no','aa-disable','setenforce'] as $bad) { test_assert_true(!str_contains($s,$bad)); }
    $old=file_get_contents($p.'/install/ubuntu-24.04/quickstart.sh');
    test_assert_true(str_contains($old,'INSTALLER_QUICKSTART_PHP_BACKEND=modphp'));
 }
];
