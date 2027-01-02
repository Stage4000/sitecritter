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
 },
 'ubuntu26 host check stops before installation boundaries and refuses interrupted state' => static function (): void {
    $source=dirname(__DIR__,2).'/install/ubuntu-26.04/quickstart.sh';
    $root=sys_get_temp_dir().'/sc-26-check-'.bin2hex(random_bytes(7));
    test_assert_true(mkdir($root,0700));
    $fixture=<<<'BASH'
source "$1"
APP_INSTALL_PATH_DEFAULT="$2/panel"
INSTALLER_STATE_DIR="$2/state"
INSTALLER_MIGRATION_MARKER="$INSTALLER_STATE_DIR/migration-pending"
shift 2
quick_preflight() { printf 'fixture preflight checked
'; }
parse_arguments() { printf 'unexpected install parser
' >&2; exit 98; }
ensure_state_dirs() { printf 'unexpected state initialization
' >&2; exit 98; }
local_artifact_tool() { printf 'unexpected archive verification
' >&2; exit 98; }
install_packages() { printf 'unexpected package installation
' >&2; exit 98; }
quick_main "$@"
BASH;
    $run=static function(array $args) use($source,$root,$fixture):array {
        $child=proc_open(['bash','--noprofile','--norc','-c',$fixture,'quickstart-test',$source,$root,...$args],
            [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,['PATH'=>'/usr/bin:/bin']);
        test_assert_true(is_resource($child));
        fclose($pipes[0]);
        $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);
        fclose($pipes[1]);fclose($pipes[2]);
        return [proc_close($child),$out,$err];
    };
    try {
        [$code,$out,$err]=$run(['--check-host']);
        test_assert_same(0,$code,$err);
        test_assert_true(str_contains($out,'fixture preflight checked'));
        test_assert_true(str_contains($out,'have not run'));
        test_assert_true(!file_exists($root.'/state'));
        [$code,$out,$err]=$run(['--check-host','--target',str_repeat('a',40)]);
        test_assert_same(1,$code,$err);
        test_assert_same('',$out);
        test_assert_true(str_contains($err,'by itself'));
        test_assert_true(mkdir($root.'/state',0700));
        foreach (['migration-pending'=>'reviewed recovery required','initial-admin.json'=>'inspect interrupted installation'] as $marker=>$reason) {
            $path=$root.'/state/'.$marker;
            test_assert_true(symlink($root.'/not-created',$path));
            [$code,$out,$err]=$run(['--check-host']);
            test_assert_same(1,$code,$err);
            test_assert_true(str_contains($err,$reason));
            test_assert_true(!str_contains($out,'prerequisites passed'));
            test_assert_true(is_link($path));
            unlink($path);
        }
    } finally {
        foreach (glob($root.'/state/*') ?: [] as $file) { unlink($file); }
        if (is_dir($root.'/state')) rmdir($root.'/state');
        rmdir($root);
    }
 },
];
