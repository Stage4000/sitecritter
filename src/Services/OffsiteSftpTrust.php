<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use RuntimeException;

/** Shared endpoint and single host-key validation for offsite traffic. */
final class OffsiteSftpTrust
{
    /** @return array{host:string,port:int,user:string,password:string,known_hosts:string} */
    public static function fromApplication(Application $app): array
    {
        return self::validate(
            trim((string) $app->config('backup.sftp_host', '')),
            (int) $app->config('backup.sftp_port', 22),
            trim((string) $app->config('backup.sftp_user', '')),
            (string) $app->config('backup.sftp_password', ''),
            (string) $app->config('backup.sftp_known_hosts', '')
        );
    }

    /** @return array{host:string,port:int,user:string,password:string,known_hosts:string} */
    public static function validate(string $host, int $port, string $user, string $password, string $pinFile): array
    {
        $ipv6 = str_starts_with($host, '[') && str_ends_with($host, ']')
            && filter_var(substr($host, 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
        if ((!$ipv6 && preg_match('/\A[a-z0-9][a-z0-9.-]{0,252}\z/iD', $host) !== 1)
            || $port < 1 || $port > 65535 || $user === '' || $password === '') {
            throw new RuntimeException('Backup offsite SFTP endpoint or credentials are incomplete.');
        }

        // Require an explicitly named, dedicated OpenSSH host-key file. A
        // different known-hosts file or trust-on-first-use is not a fallback.
        $path = trim($pinFile);
        $knownHosts = str_starts_with($path, '/') && !preg_match('/[\x00-\x1f\x7f]/', $path) ? realpath($path) : false;
        $trusted = $knownHosts !== false && is_file($knownHosts) && is_readable($knownHosts)
            ? @file_get_contents($knownHosts, false, null, 0, 16385) : false;
        if ($knownHosts === false || !is_string($trusted) || strlen($trusted) > 16384) {
            throw new RuntimeException('Configure a readable dedicated known_hosts file for the offsite SFTP server.');
        }
        $hostName = $ipv6 ? substr($host, 1, -1) : strtolower($host);
        $endpoint = $port === 22 ? $hostName : '[' . $hostName . ']:' . $port;
        $entries = [];
        foreach (explode("\n", $trusted) as $line) {
            $line = trim($line);
            if ($line !== '' && !str_starts_with($line, '#')) {
                $entries[] = $line;
            }
        }
        // A one-host file also prevents the SSH library from satisfying a
        // missing host entry with unrelated user or system trust settings.
        if (count($entries) !== 1
            || preg_match('/\A' . preg_quote($endpoint, '/') . '[ \t]+(?:ssh-[a-z0-9-]+|ecdsa-sha2-[a-z0-9-]+)[ \t]+[A-Za-z0-9+\/]+={0,2}(?:[ \t]+[^\x00-\x1f\x7f]*)?\z/D', $entries[0]) !== 1) {
            throw new RuntimeException('The offsite known_hosts file must contain one verified key for the configured endpoint.');
        }
        return ['host'=>$host, 'port'=>$port, 'user'=>$user, 'password'=>$password, 'known_hosts'=>$knownHosts];
    }
}
