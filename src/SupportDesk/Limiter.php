<?php
declare(strict_types=1);
namespace App\SupportDesk;
use PDO;
final class Limiter
{
    public function __construct(private readonly PDO $db) {}
    public function take(string $scope, int $limit, int $window=60): void
    {
        $bucket=(int)floor(time()/$window); $key=hash('sha256',$scope.':'.$bucket);
        $mysql=$this->db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql';
        $sql=$mysql
          ? 'INSERT INTO support_limits (scope_key,hits,expires_at) VALUES (?,1,?) ON DUPLICATE KEY UPDATE hits=hits+1'
          : 'INSERT INTO support_limits (scope_key,hits,expires_at) VALUES (?,1,?) ON CONFLICT(scope_key) DO UPDATE SET hits=hits+1';
        $s=$this->db->prepare($sql);$s->execute([$key,($bucket+2)*$window]);
        $s=$this->db->prepare('SELECT hits FROM support_limits WHERE scope_key=?');$s->execute([$key]);
        if ((int)$s->fetchColumn()>$limit) {throw new SupportError('Too many requests. Please wait.',429);}
    }
}
