<?php
declare(strict_types=1);

namespace App\Hosting;

/** Generates native configuration only; it never provisions an account or starts FPM. */
final class PhpFpmPoolConfig
{
    public function render(RuntimeTarget $target): string
    {
        $target->assertConfigurationSafe();
        $jail = dirname($target->publicPath);
        $identity = 'scsite_' . $target->serviceId;
        $pool = 'sitecritter_' . $target->serviceId;
        $fingerprint = $target->fingerprint();
        // No user input, credentials, environment interpolation, includes or
        // customer-controlled INI directives enter the output.
        return <<<INI
; Source configuration only. Not installed or accepted as an isolated runtime.
; Service {$target->serviceId}, customer {$target->customerId}, target {$fingerprint}
[{$pool}]
user = {$identity}
group = {$identity}
listen = /run/sitecritter-fpm/{$identity}.sock
listen.owner = www-data
listen.group = www-data
listen.mode = 0600
pm = ondemand
pm.max_children = 2
pm.process_idle_timeout = 10s
pm.max_requests = 500
request_terminate_timeout = 60s
request_terminate_timeout_track_finished = yes
rlimit_core = 0
chroot = {$jail}
chdir = /public
clear_env = yes
catch_workers_output = no
security.limit_extensions = .php
php_admin_value[memory_limit] = 128M
php_admin_value[open_basedir] = /public:/data
php_admin_value[upload_tmp_dir] = /data/tmp
php_admin_value[sys_temp_dir] = /data/tmp
php_admin_value[session.save_path] = /data/sessions
php_admin_value[session.save_handler] = files
php_admin_value[error_log] = /data/php-error.log
php_admin_value[cgi.fix_pathinfo] = 0
php_admin_value[opcache.file_cache] = ""
php_admin_flag[opcache.enable] = off
php_admin_flag[display_errors] = off
php_admin_flag[log_errors] = on
php_admin_flag[expose_php] = off
php_admin_flag[allow_url_include] = off

INI;
    }
}
