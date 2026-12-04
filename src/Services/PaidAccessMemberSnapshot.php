<?php
declare(strict_types=1);
namespace App\Services;
use InvalidArgumentException;
final class PaidAccessMemberSnapshot
{
    /**
     * @param array<mixed> $data
     */
    public static function hash(array$data):string{return hash('sha256',json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));}
    public static function operation(string$value):void{if(preg_match('/\A[a-f0-9]{32}\z/D',$value)!==1){throw new InvalidArgumentException('Open a new reviewed operation.');}}
    public static function fingerprint(string$value):void{if(preg_match('/\A[a-f0-9]{64}\z/D',$value)!==1){throw new InvalidArgumentException('Open a fresh review.');}}
}
