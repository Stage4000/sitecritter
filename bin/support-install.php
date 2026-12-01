<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404);exit; }
if (($argv[1]??'')!=='--install-schema') {
    fwrite(STDERR,"Usage: php bin/support-install.php --install-schema\nCreates support tables only; does not enable workspaces, add members or modify existing authentication.\n");exit(2);
}
$app=require dirname(__DIR__).'/bootstrap/app.php';
App\SupportDesk\Schema::install($app->db()->pdo());
echo "Support tables installed. No workspace or site has been enabled.\n";
